<?php

namespace App\Support;

use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Models\PhienBanGiayTo;
use App\Models\YeuCauGiayToTruong;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class XuLyYeuCauGiayTo
{
    public static function write(NguoiDung $user, string $hoSo, string $dangKy, ?string $id, array $data, callable $operation, array $historyMetadata = []): YeuCauGiayToTruong
    {
        return DB::transaction(function () use ($user, $hoSo, $dangKy, $id, $data, $operation, $historyMetadata) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $registration = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();
            $doc = $id ? $registration->yeuCauGiayTo()->whereKey($id)->lockForUpdate()->firstOrFail()
                : new YeuCauGiayToTruong(['dang_ky_truong_id' => $registration->id, 'nguoi_tao_id' => $user->id,
                    'trang_thai' => 'NOT_SUBMITTED', 'trang_thai_ban_giay' => 'CHUA_XAC_NHAN']);
            if ($id) {
                QuyenGiayTo::revision($doc, (int) $data['phien_ban_cap_nhat']);
                if ($doc->gui_bo_sung_luc) QuyenDangKyTruong::loi('Yêu cầu đã gửi bổ sung, chỉ được xem. Tạo yêu cầu mới nếu trường cần thêm giấy tờ.');
                if ($doc->ngay_yeu_cau_bo_sung) GiayToBoSung::requireSubmitted($registration);
            }
            $before = $id ? $doc->only(YeuCauGiayToTruong::PUBLIC_FIELDS) : null;
            $oldNote = $doc->ghi_chu_noi_bo;
            $event = $operation($doc, $file);
            $doc->nguoi_cap_nhat_id = $user->id;
            $doc->save();
            $history = $doc->lichSu()->make(['su_kien' => $event, 'truoc' => $before,
                // Only server-built metadata is stored here; public API snapshots use PUBLIC_FIELDS.
                'sau' => [...$doc->only(YeuCauGiayToTruong::PUBLIC_FIELDS), ...($historyMetadata ? ['_meta' => $historyMetadata] : [])],
                'phien_ban_truoc_id' => $before['phien_ban_duoc_chon_id'] ?? null, 'phien_ban_sau_id' => $doc->phien_ban_duoc_chon_id,
                'noi_dung_cong_khai' => trim($data['noi_dung'] ?? '') ?: null,
                'ghi_chu_noi_bo' => trim($data['ghi_chu_noi_bo'] ?? '') ?: null,
                'ghi_chu_noi_bo_truoc' => $oldNote, 'ghi_chu_noi_bo_sau' => $doc->ghi_chu_noi_bo,
                'nguoi_thuc_hien_id' => $user->id]);
            $noticeId = GiayToBoSung::publish($file, $doc, $history, $user);
            if ($noticeId) {
                $after=$history->sau;
                $after['_meta']['thong_bao_id']=$noticeId;
                $history->sau=$after;
            }
            $history->save(); // Append once; history remains immutable.
            $doc->setAttribute('lich_su_max_id', $history->id);

            return $doc->load('phienBanDuocChon');
        }, 3);
    }

    public static function metadata(NguoiDung $user, string $hoSo, string $dangKy, ?string $id, array $data): YeuCauGiayToTruong
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);

        return self::write($user, $hoSo, $dangKy, $id, $data, function ($doc, $file) use ($id, $data) {
            if (trim($data['ten_yeu_cau']) === '') {
                throw ValidationException::withMessages(['ten_yeu_cau' => 'Tên yêu cầu không được rỗng.']);
            }
            $duplicate = YeuCauGiayToTruong::where('dang_ky_truong_id', $doc->dang_ky_truong_id)->where('ma_yeu_cau', $data['ma_yeu_cau']);
            if ($id) {
                $duplicate->whereKeyNot($id);
            }
            if ($duplicate->lockForUpdate()->first()) {
                QuyenDangKyTruong::loi('Mã yêu cầu đã tồn tại trong đăng ký này.');
            }
            if (! $id) {
                if (isset($data['ngay_yeu_cau_bo_sung'])) {
                    GiayToBoSung::requireReady();
                    $registration = $doc->dangKyTruong;
                    GiayToBoSung::requireSubmitted($registration);
                    $requested = \Carbon\CarbonImmutable::parse($data['ngay_yeu_cau_bo_sung'])->utc();
                    if ($requested->isFuture() || $requested->lt($registration->ngay_nop)) {
                        throw ValidationException::withMessages(['ngay_yeu_cau_bo_sung' => 'Ngày yêu cầu phải từ ngày nộp hồ sơ đến hiện tại.']);
                    }
                    $doc->ngay_yeu_cau_bo_sung = $requested;
                    $doc->han_bo_sung = isset($data['han_bo_sung']) ? \Carbon\CarbonImmutable::parse($data['han_bo_sung'])->utc() : null;
                }
                $doc->nguon_tai_lieu = $data['nguon_tai_lieu'];
                $doc->loai_giay_to_id = $data['loai_giay_to_id'] ?? null;
                if ($doc->nguon_tai_lieu === 'CHUNG' && ! $file->giayToHoSo()->where('loai_giay_to_id', $doc->loai_giay_to_id)->exists()) {
                    throw ValidationException::withMessages(['loai_giay_to_id' => 'Loại giấy tờ không có trong bộ hồ sơ này.']);
                }
            }
            $doc->fill(['ma_yeu_cau' => $data['ma_yeu_cau'], 'ten_yeu_cau' => trim($data['ten_yeu_cau']),
                'mo_ta' => trim($data['mo_ta'] ?? '') ?: null, 'yeu_cau_ban_giay' => (bool) $data['yeu_cau_ban_giay'],
                'ghi_chu_noi_bo' => trim($data['ghi_chu_noi_bo'] ?? '') ?: null]);
            if ($id && $doc->isDirty(['ten_yeu_cau', 'mo_ta', 'yeu_cau_ban_giay'])) {
                // Changed requirements need an explicit new file selection/review, never inherit acceptance.
                $doc->phien_ban_duoc_chon_id = null;
                $doc->trang_thai = 'NOT_SUBMITTED';
                $doc->noi_dung_yeu_cau_bo_sung = null;
                $doc->ly_do_khong_yeu_cau = null;
            }
            if ($doc->isDirty('yeu_cau_ban_giay')) {
                if ($doc->trang_thai_ban_giay === 'DA_NHAN' && trim($data['noi_dung'] ?? '') === '') {
                    throw ValidationException::withMessages(['noi_dung' => 'Thay đổi yêu cầu bản giấy đã nhận phải có lý do.']);
                }
                $doc->trang_thai_ban_giay = 'CHUA_XAC_NHAN';
                $doc->ngay_nhan_ban_giay = null;
                $doc->nguoi_nhan_ban_giay_id = null;
            }

            return $id ? 'SUA' : 'TAO';
        });
    }

    public static function commonVersions(HoSoDuHoc $file, YeuCauGiayToTruong $doc)
    {
        return PhienBanGiayTo::whereHas('giayToHoSo', fn ($q) => $q->where('ho_so_du_hoc_id', $file->id)->where('loai_giay_to_id', $doc->loai_giay_to_id));
    }

    public static function selected(HoSoDuHoc $file, YeuCauGiayToTruong $doc): ?PhienBanGiayTo
    {
        if (! $doc->phien_ban_duoc_chon_id) {
            return null;
        }
        $query = $doc->nguon_tai_lieu === 'CHUNG' ? self::commonVersions($file, $doc) : $doc->phienBan();

        return $query->whereKey($doc->phien_ban_duoc_chon_id)->lockForUpdate()->firstOrFail();
    }

    public static function act(NguoiDung $user, string $hoSo, string $dangKy, string $id, array $data): YeuCauGiayToTruong
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);

        return self::write($user, $hoSo, $dangKy, $id, $data, function ($doc, $file) use ($user, $data) {
            $action = $data['thao_tac'];
            $reason = trim($data['noi_dung'] ?? '');
            if (in_array($action, ['TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN'], true) && $reason === '') {
                throw ValidationException::withMessages(['noi_dung' => 'Bắt buộc nhập lý do cho học sinh xem.']);
            }
            $version = self::selected($file, $doc);
            if ($action === 'CHON_PHIEN_BAN') {
                if ($doc->nguon_tai_lieu !== 'CHUNG' || $doc->trang_thai === 'NOT_REQUIRED') {
                    QuyenDangKyTruong::loi('Chỉ chọn phiên bản cho yêu cầu giấy tờ chung không được miễn.');
                }
                $chosen = self::commonVersions($file, $doc)->whereKey($data['phien_ban_giay_to_id'])->lockForUpdate()->firstOrFail();
                if ($chosen->id === $doc->phien_ban_duoc_chon_id && $doc->trang_thai !== 'NEEDS_SUPPLEMENT') {
                    QuyenDangKyTruong::loi('Phiên bản này đang được chọn.');
                }
                if ($chosen->id === $doc->phien_ban_duoc_chon_id && $reason === '') {
                    throw ValidationException::withMessages(['noi_dung' => 'Gửi lại cùng phiên bản sau yêu cầu bổ sung phải có lý do.']);
                }
                $doc->phien_ban_duoc_chon_id = $chosen->id;
                $doc->trang_thai = 'SUBMITTED';
                $doc->noi_dung_yeu_cau_bo_sung = null;
            } elseif (in_array($action, ['XU_LY', 'DUYET', 'TU_CHOI'], true)) {
                if (! $version || $version->id !== (int) $data['phien_ban_giay_to_id'] || ! in_array($doc->trang_thai, ['SUBMITTED', 'PROCESSING'], true)
                    || ($doc->nguon_tai_lieu === 'RIENG' && $version->trang_thai_duyet !== 'CHO_DUYET')) {
                    QuyenDangKyTruong::loi('Phiên bản/trạng thái đã đổi hoặc đã có kết quả. Hãy tải lại.');
                }
                if ($action === 'XU_LY') {
                    if ($doc->trang_thai === 'PROCESSING') {
                        QuyenDangKyTruong::loi('Yêu cầu đã đang kiểm tra.');
                    }
                    $doc->trang_thai = 'PROCESSING';
                } else {
                    $prefix = $doc->nguon_tai_lieu === 'CHUNG' ? 'giay-to/'.$version->giay_to_ho_so_id : 'yeu-cau-truong/'.$doc->id;
                    if (! FileGiayTo::validPath($version, $prefix) || ! Storage::disk(FileGiayTo::DISK)->exists($version->duong_dan_file)) {
                        QuyenDangKyTruong::loi('Không tìm thấy file hợp lệ để đánh giá.');
                    }
                    if ($action === 'DUYET' && $doc->nguon_tai_lieu === 'CHUNG' && $version->trang_thai_duyet !== 'CHAP_NHAN') {
                        QuyenDangKyTruong::loi('Phiên bản chung chưa được chấp nhận ở cấp hồ sơ; không thể duyệt đạt yêu cầu trường.');
                    }
                    if ($doc->nguon_tai_lieu === 'RIENG') {
                        $version->trang_thai_duyet = $action === 'DUYET' ? 'CHAP_NHAN' : 'TU_CHOI';
                        $version->nguoi_duyet_id = $user->id;
                        $version->duyet_luc = now();
                        $version->ly_do_tu_choi = $action === 'TU_CHOI' ? $reason : null;
                        $version->save();
                    }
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
                    QuyenDangKyTruong::loi('Trạng thái miễn không phù hợp.');
                }
                if ($action === 'MIEN') {
                    $doc->trang_thai = 'NOT_REQUIRED';
                    $doc->ly_do_khong_yeu_cau = $reason;
                } else {
                    // Lifting exemption requires fresh assessment; a past result is never silently restored.
                    $doc->trang_thai = 'NEEDS_SUPPLEMENT';
                    $doc->noi_dung_yeu_cau_bo_sung = $reason;
                    $doc->ly_do_khong_yeu_cau = null;
                }
            } elseif ($action === 'BAN_GIAY') {
                if (! $doc->yeu_cau_ban_giay || $data['trang_thai_ban_giay'] === $doc->trang_thai_ban_giay) {
                    QuyenDangKyTruong::loi('Yêu cầu không cần bản giấy hoặc trạng thái không thay đổi.');
                }
                if ($doc->trang_thai_ban_giay === 'DA_NHAN' && $reason === '') {
                    throw ValidationException::withMessages(['noi_dung' => 'Đính chính đã nhận bản giấy phải có lý do.']);
                }
                $doc->trang_thai_ban_giay = $data['trang_thai_ban_giay'];
                $doc->ngay_nhan_ban_giay = $doc->trang_thai_ban_giay === 'DA_NHAN' ? now() : null;
                $doc->nguoi_nhan_ban_giay_id = $doc->trang_thai_ban_giay === 'DA_NHAN' ? $user->id : null;
            }

            return $action;
        });
    }

    public static function upload(NguoiDung $user, string $hoSo, string $dangKy, string $id, array $data, UploadedFile|array $upload): YeuCauGiayToTruong
    {
        $file = QuyenDangKyTruong::hoSo($user)->findOrFail($hoSo);
        $doc = $file->dangKyTruong()->findOrFail($dangKy)->yeuCauGiayTo()->findOrFail($id);
        if ($file->trang_thai !== 'DANG_XU_LY' || $doc->nguon_tai_lieu !== 'RIENG' || $doc->trang_thai === 'NOT_REQUIRED') {
            QuyenDangKyTruong::loi('Chỉ tải tài liệu riêng không được miễn cho hồ sơ đang xử lý.');
        }

        return BoScan::store(is_array($upload) ? $upload : [$upload], 'yeu-cau-truong/'.$doc->id, fn ($metadata) => self::write($user, $hoSo, $dangKy, $id, $data, function ($doc) use ($user, $metadata) {
            if ($doc->nguon_tai_lieu !== 'RIENG' || $doc->trang_thai === 'NOT_REQUIRED') {
                QuyenDangKyTruong::loi('Yêu cầu đã thay đổi. Hãy tải lại.');
            }
            $last = $doc->phienBan()->orderByDesc('so_phien_ban')->lockForUpdate()->first();
            $version = $doc->phienBan()->create([...$metadata, 'giay_to_ho_so_id' => null,
                'so_phien_ban' => ($last?->so_phien_ban ?? 0) + 1, 'nguoi_tai_len_id' => $user->id]);
            $doc->phien_ban_duoc_chon_id = $version->id;
            $doc->trang_thai = 'SUBMITTED';
            $doc->noi_dung_yeu_cau_bo_sung = null;

            return 'TAI_LEN';
        }));
    }
}
