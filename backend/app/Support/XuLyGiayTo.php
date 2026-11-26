<?php

namespace App\Support;

use App\Models\GiayToHoSo;
use App\Models\NguoiDung;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class XuLyGiayTo
{
    public const DISK = 'ho_so_private';

    public static function write(NguoiDung $user, string $hoSo, string $giayTo, array $data, callable $operation, bool $notify = true): GiayToHoSo
    {
        return DB::transaction(function () use ($user, $hoSo, $giayTo, $data, $operation, $notify) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $doc = $file->giayToHoSo()->whereKey($giayTo)->lockForUpdate()->firstOrFail();
            if (array_key_exists('yeu_cau_nop', $doc->getAttributes())) TiepNhanGiayTo::requireReady();
            QuyenGiayTo::revision($doc, (int) $data['phien_ban_cap_nhat']);
            if ($doc->duong_dan_file !== null) {
                QuyenDangKyTruong::loi('Giấy tờ có file cũ cần rà soát trước khi sử dụng C1.');
            }
            $before = $doc->only(['trang_thai', 'trang_thai_ban_giay', 'ngay_nhan_ban_giay']);
            $event = $operation($doc, $file);
            // Every digital-document change requires a new human review. Receiving a
            // paper copy does not alter approval of the digital file.
            if ($event !== 'BAN_GIAY' && ($file->chot_giay_to_luc !== null || $file->nguoi_chot_giay_to_id !== null)) {
                $file->chot_giay_to_luc = null;
                $file->nguoi_chot_giay_to_id = null;
                $file->save();
            }
            $doc->nguoi_cap_nhat_id = $user->id;
            $doc->save();
            $history = $doc->lichSu()->create([
                'phien_ban_giay_to_id' => $doc->phien_ban_hien_tai_id, 'su_kien' => $event,
                'trang_thai_truoc' => $before['trang_thai'], 'trang_thai_sau' => $doc->trang_thai,
                'ban_giay_truoc' => $before['trang_thai_ban_giay'], 'ban_giay_sau' => $doc->trang_thai_ban_giay,
                'ngay_nhan_truoc' => $before['ngay_nhan_ban_giay'], 'ngay_nhan_sau' => $doc->ngay_nhan_ban_giay,
                'noi_dung_cong_khai' => trim($data['noi_dung'] ?? '') ?: null,
                'ghi_chu_noi_bo' => trim($data['ghi_chu_noi_bo'] ?? '') ?: null, 'nguoi_thuc_hien_id' => $user->id,
            ]);
            if ($event === 'DUYET') $history = TiepNhanGiayTo::requestPaperAfterApproval($doc, $user, $data) ?? $history;
            $doc->setAttribute('lich_su_max_id', $history->id);
            if ($notify) ThongBaoGiayTo::publish($file, $doc, $history, $user);

            return $doc->load(['loaiGiayTo', 'phienBanHienTai']);
        }, 3);
    }

    public static function managerUploadBlockReason($file, GiayToHoSo $doc): ?string
    {
        if ($file->trang_thai !== 'DANG_XU_LY') return 'Hồ sơ hiện chỉ được xem.';
        if ($doc->yeu_cau_nop !== true || $doc->trang_thai === 'NOT_REQUIRED') return 'Giấy tờ chưa được chọn trong danh sách cần nộp.';
        if ($doc->duong_dan_file !== null) return 'File cũ cần được rà soát trước khi tải phiên bản mới.';
        $workflow = QuyTrinhBuoc03::review($file);
        if (!$workflow['san_sang']) return 'Chức năng giấy tờ đang chờ cập nhật.';
        $item = collect($workflow['items'])->firstWhere('id', $doc->id);
        if ($workflow['hoan_thanh'] || ($item['hoan_thanh'] ?? false)) return 'Giấy tờ đã hoàn thành; không tải phiên bản mới để mở lại quy trình.';
        return null;
    }

    private static function requireManagerUpload(NguoiDung $user, $file, GiayToHoSo $doc): void
    {
        // Preserve the legacy upload API when the Step 03 schema is not available.
        if (!QuyTrinhBuoc03::ready()) return;
        if (in_array($user->role, ['ADMIN', 'STAFF'], true) && ($reason = self::managerUploadBlockReason($file, $doc))) QuyenDangKyTruong::loi($reason);
    }

    public static function upload(NguoiDung $user, string $hoSo, string $giayTo, array $data, UploadedFile|array $upload): GiayToHoSo
    {
        // Authorize before writing bytes; write() repeats the checks under locks.
        $file = QuyenDangKyTruong::hoSo($user)->findOrFail($hoSo);
        $doc = $file->giayToHoSo()->findOrFail($giayTo);
        if (array_key_exists('yeu_cau_nop', $doc->getAttributes())) TiepNhanGiayTo::requireReady();
        ChecklistGiayTo::requireSelected($doc);
        if ($user->role === 'STUDENT' && TiepNhanGiayTo::ready() && !TiepNhanGiayTo::requested($doc) && $doc->trang_thai !== 'NEEDS_SUPPLEMENT') QuyenDangKyTruong::loi('HP chưa gửi yêu cầu nộp cho giấy tờ này.', 409);
        if ($file->trang_thai !== 'DANG_XU_LY' || $doc->trang_thai === 'NOT_REQUIRED') {
            QuyenDangKyTruong::loi('Hồ sơ phải đang xử lý và giấy tờ không được miễn.');
        }

        self::requireManagerUpload($user, $file, $doc);

        return BoScan::store(is_array($upload) ? $upload : [$upload], 'giay-to/'.$doc->id,
            fn ($metadata) => self::saveUpload($user, $hoSo, $giayTo, $data, $metadata));
    }

    public static function saveUpload(NguoiDung $user, string $hoSo, string $giayTo, array $data, array $metadata, bool $notify = true): GiayToHoSo
    {
        return self::write($user, $hoSo, $giayTo, $data, function ($doc, $file) use ($metadata, $user) {
            self::requireManagerUpload($user, $file, $doc);
            ChecklistGiayTo::requireSelected($doc);
            if ($doc->trang_thai === 'NOT_REQUIRED') QuyenDangKyTruong::loi('Giấy tờ đã được miễn. Hãy tải lại.');
            $last = $doc->phienBan()->orderByDesc('so_phien_ban')->lockForUpdate()->first();
            $version = $doc->phienBan()->create([...$metadata, 'so_phien_ban' => ($last?->so_phien_ban ?? 0) + 1,
                'nguoi_tai_len_id' => $user->id]);
            $doc->phien_ban_hien_tai_id = $version->id;
            $doc->trang_thai = 'SUBMITTED'; $doc->ngay_nop = now(); $doc->noi_dung_yeu_cau_bo_sung = null;
            return 'TAI_LEN';
        }, $notify);
    }

    public static function act(NguoiDung $user, string $hoSo, string $giayTo, array $data, bool $notify = true): GiayToHoSo
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);

        return self::write($user, $hoSo, $giayTo, $data, function ($doc, $file) use ($user, $data) {
            $action = $data['thao_tac'];
            if (TiepNhanGiayTo::ready() && in_array($action, ['MIEN','BO_MIEN','BAN_GIAY','XU_LY'], true)) QuyenDangKyTruong::loi('Dùng danh sách giấy tờ và tiếp nhận tại Bước 03; thao tác cũ không còn áp dụng.');
            if (!in_array($action, ['MIEN', 'BO_MIEN'], true)) ChecklistGiayTo::requireSelected($doc);
            $reason = trim($data['noi_dung'] ?? '');
            if (in_array($action, ['TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN'], true) && $reason === '') {
                throw ValidationException::withMessages(['noi_dung' => 'Bắt buộc nhập nội dung cho học sinh xem.']);
            }
            $version = $doc->phien_ban_hien_tai_id ? $doc->phienBan()->whereKey($doc->phien_ban_hien_tai_id)->lockForUpdate()->firstOrFail() : null;
            if (in_array($action, ['XU_LY', 'DUYET', 'TU_CHOI'], true)) {
                if (! $version || $version->id !== (int) $data['phien_ban_giay_to_id'] || $version->trang_thai_duyet !== 'CHO_DUYET'
                    || ! in_array($doc->trang_thai, ['SUBMITTED', 'PROCESSING'], true)) {
                    QuyenDangKyTruong::loi('Không thể duyệt/xử lý phiên bản cũ hoặc đã có kết quả. Hãy tải lại.');
                }
                if ($action === 'XU_LY') {
                    if ($doc->trang_thai === 'PROCESSING') {
                        QuyenDangKyTruong::loi('Giấy tờ đã đang xử lý.');
                    }
                    $doc->trang_thai = 'PROCESSING';
                } else {
                    if ($version->disk !== self::DISK || ! Storage::disk(self::DISK)->exists($version->duong_dan_file)
                        || ($version->mime_type === BoScan::MIME && !BoScan::files($version,'giay-to/'.$doc->id,true))) {
                        QuyenDangKyTruong::loi('Không tìm thấy file để duyệt; cần rà soát dữ liệu.');
                    }
                    $version->trang_thai_duyet = $action === 'DUYET' ? 'CHAP_NHAN' : 'TU_CHOI';
                    $version->nguoi_duyet_id = $user->id;
                    $version->duyet_luc = now();
                    $version->ly_do_tu_choi = $action === 'TU_CHOI' ? $reason : null;
                    $version->save();
                    $doc->trang_thai = $action === 'DUYET' ? 'COMPLETED' : 'NEEDS_SUPPLEMENT';
                    $doc->noi_dung_yeu_cau_bo_sung = $action === 'TU_CHOI' ? $reason : null;
                }
            } elseif ($action === 'YEU_CAU_BO_SUNG') {
                if ($doc->trang_thai === 'NOT_REQUIRED') {
                    QuyenDangKyTruong::loi('Hãy bỏ miễn trước khi yêu cầu bổ sung.');
                }
                $doc->trang_thai = 'NEEDS_SUPPLEMENT';
                $doc->noi_dung_yeu_cau_bo_sung = $reason;
            } elseif (in_array($action, ['MIEN', 'BO_MIEN'], true)) {
                if (($action === 'MIEN') === ($doc->trang_thai === 'NOT_REQUIRED')) {
                    QuyenDangKyTruong::loi('Trạng thái miễn yêu cầu đã thay đổi hoặc thao tác không thay đổi dữ liệu.');
                }
                if ($action === 'MIEN') {
                    if (array_key_exists('yeu_cau_nop', $doc->getAttributes())) $doc->yeu_cau_nop = false;
                    $doc->trang_thai = 'NOT_REQUIRED';
                    $doc->ly_do_khong_yeu_cau = $reason;
                    // Keep an outstanding supplement so lifting the exemption cannot bypass it.
                } else {
                    if (array_key_exists('yeu_cau_nop', $doc->getAttributes())) $doc->yeu_cau_nop = true;
                    $doc->trang_thai = $doc->noi_dung_yeu_cau_bo_sung ? 'NEEDS_SUPPLEMENT' : match ($version?->trang_thai_duyet) {
                        'CHAP_NHAN' => 'COMPLETED', 'TU_CHOI' => 'NEEDS_SUPPLEMENT', 'CHO_DUYET' => 'SUBMITTED', default => 'NOT_SUBMITTED',
                    };
                    if ($doc->trang_thai === 'NEEDS_SUPPLEMENT' && ! $doc->noi_dung_yeu_cau_bo_sung) {
                        $doc->noi_dung_yeu_cau_bo_sung = $version->ly_do_tu_choi;
                    }
                    $doc->ly_do_khong_yeu_cau = null;
                }
            } elseif ($action === 'BAN_GIAY') {
                if (QuyTrinhBuoc03::ready()) {
                    QuyenDangKyTruong::loi('Hãy cập nhật số bản theo từng loại bản tại Bước 03. Trạng thái nhận bản giấy cũ chỉ dùng để tra cứu.');
                }
                $next = $data['trang_thai_ban_giay'];
                if ($next === $doc->trang_thai_ban_giay) {
                    QuyenDangKyTruong::loi('Trạng thái bản giấy không thay đổi.');
                }
                if ($doc->trang_thai_ban_giay === 'DA_NHAN' && $reason === '') {
                    throw ValidationException::withMessages(['noi_dung' => 'Đính chính đã nhận bản giấy bắt buộc có lý do.']);
                }
                $doc->trang_thai_ban_giay = $next;
                $doc->ngay_nhan_ban_giay = $next === 'DA_NHAN' ? now() : null;
                $doc->nguoi_nhan_ban_giay_id = $next === 'DA_NHAN' ? $user->id : null;
            }

            return $action;
        }, $notify);
    }
}
