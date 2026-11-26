<?php

namespace App\Support;

use App\Models\NguoiDung;
use App\Models\ThongBao;
use App\Models\YeuCauGiayToTruong;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class GiayToBoSung
{
    public const FIELDS = ['ngay_yeu_cau_bo_sung', 'han_bo_sung', 'gui_bo_sung_luc'];

    public static function ready(): bool
    {
        return Schema::hasColumns('yeu_cau_giay_to_truong', self::FIELDS);
    }

    public static function requireReady(): void
    {
        abort_unless(self::ready(), 503, 'Chức năng bổ sung giấy tờ chưa sẵn sàng.');
    }

    public static function requireSubmitted($registration): void
    {
        if (!$registration->ngay_nop || $registration->ngay_nop->isFuture()
            || !in_array($registration->trang_thai, ['DA_NOP', 'CHO_PHONG_VAN', 'DAU'], true)
            || $registration->ket_thuc_theo_duoi_luc) {
            QuyenDangKyTruong::loi('Chỉ bổ sung cho đăng ký đã nộp hợp lệ, còn tiếp tục xử lý.');
        }
    }

    public static function status(YeuCauGiayToTruong $doc): string
    {
        if ($doc->gui_bo_sung_luc) return 'Đã gửi bổ sung';
        return match ($doc->trang_thai) {
            'COMPLETED' => 'Đã chuẩn bị xong',
            'SUBMITTED', 'PROCESSING' => 'Đang xử lý',
            'NOT_REQUIRED' => 'Được miễn',
            default => 'Chờ bổ sung',
        };
    }

    public static function publish($file, $doc, $event, NguoiDung $actor): ?int
    {
        if (!$doc->ngay_yeu_cau_bo_sung) return null;
        $title = match ($event->su_kien) {
            'TAO' => 'Trường yêu cầu bổ sung giấy tờ',
            'TU_CHOI', 'YEU_CAU_BO_SUNG' => 'Giấy tờ bổ sung cần sửa hoặc nộp lại',
            'DUYET' => 'Giấy tờ bổ sung đã chuẩn bị xong',
            'TAI_LEN' => $actor->role === 'STUDENT' ? 'Có giấy tờ bổ sung chờ kiểm tra' : null,
            'SUA' => $doc->gui_bo_sung_luc ? 'Đã gửi bổ sung cho trường' : null,
            default => null,
        };
        if (!$title) return null;
        $recipientId = $event->su_kien === 'TAI_LEN' ? $file->nhanVien?->nguoi_dung_id : $file->hocSinh?->nguoi_dung_id;
        $recipient = NguoiDung::whereKey($recipientId)->where('trang_thai', 'HOAT_DONG')->first();
        if (!$recipient || !QuyenDangKyTruong::hoSo($recipient)->whereKey($file->id)->exists()) return null;
        // This runs once under the same dossier lock and transaction as the history write.
        $notice = ThongBao::create(['nguoi_nhan_id' => $recipient->id, 'ho_so_du_hoc_id' => $file->id,
            'tieu_de' => $title, 'noi_dung' => $doc->dangKyTruong->chuongTrinhTruong->truong->ten_truong.' · '.$doc->ten_yeu_cau
                .': '.($event->noi_dung_cong_khai ?: $doc->mo_ta), 'da_doc' => false]);
        return $notice->id;
    }

    public static function send(NguoiDung $user, string $hoSo, string $id, array $data): YeuCauGiayToTruong
    {
        self::requireReady();
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        return DB::transaction(function () use ($user, $hoSo, $id, $data) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $doc = YeuCauGiayToTruong::whereHas('dangKyTruong', fn ($q) => $q->where('ho_so_du_hoc_id', $file->id))
                ->whereNotNull('ngay_yeu_cau_bo_sung')->whereKey($id)->lockForUpdate()->firstOrFail();
            $registration = $file->dangKyTruong()->whereKey($doc->dang_ky_truong_id)->lockForUpdate()->firstOrFail();
            $sent = CarbonImmutable::parse($data['gui_luc'])->utc();
            $receipt = ['schema_version' => 1, 'ma_chong_trung' => $data['ma_chong_trung'],
                'phien_ban_cap_nhat' => (int) $data['phien_ban_cap_nhat'], 'gui_luc' => $sent->toISOString(),
                'xac_nhan_da_gui' => true];
            if ($doc->gui_bo_sung_luc) {
                // A locking read sees committed evidence under MariaDB REPEATABLE READ.
                // Missing/ambiguous evidence is a conflict, never permission to send again.
                $events = $doc->suKienGui()->limit(2)->lockForUpdate()->get();
                $event = $events->first();
                if ($events->count() !== 1 || (int) $event->nguoi_thuc_hien_id !== $user->id
                    || ($event->sau['_meta']['gui_bo_sung'] ?? null) !== $receipt
                    || $doc->gui_bo_sung_luc->toISOString() !== $receipt['gui_luc']) {
                    QuyenDangKyTruong::loi('Yêu cầu đã gửi bổ sung; không ghi trùng hoặc sửa bằng chứng.');
                }
                $doc->setRelation('suKienGui', $event);
                $doc->setAttribute('lich_su_max_id', $doc->lichSu()->orderByDesc('id')->lockForUpdate()->first()->id);
                return $doc->load('phienBanDuocChon');
            }
            self::requireSubmitted($registration);
            if ($sent->isFuture() || $sent->lt($doc->ngay_yeu_cau_bo_sung) || $sent->lt($registration->ngay_nop)) {
                throw ValidationException::withMessages(['gui_luc' => 'Ngày gửi phải từ ngày yêu cầu/ngày nộp đến hiện tại.']);
            }
            return XuLyYeuCauGiayTo::write($user, $hoSo, (string)$registration->id, $id, $data,
                function ($doc, $file) use ($sent) {
                    $version = XuLyYeuCauGiayTo::selected($file, $doc);
                    $prefix = $doc->nguon_tai_lieu === 'CHUNG' ? 'giay-to/'.($version?->giay_to_ho_so_id) : 'yeu-cau-truong/'.$doc->id;
                    if ($doc->trang_thai !== 'COMPLETED' || !$version || $version->trang_thai_duyet !== 'CHAP_NHAN'
                        || !RaSoatNopTruong::validFile($version, $prefix)
                        || ($doc->yeu_cau_ban_giay && ($doc->trang_thai_ban_giay !== 'DA_NHAN' || !$doc->ngay_nhan_ban_giay || !$doc->nguoi_nhan_ban_giay_id))) {
                        QuyenDangKyTruong::loi('Giấy tờ chưa chuẩn bị đầy đủ và hợp lệ để xác nhận gửi.');
                    }
                    $doc->gui_bo_sung_luc = $sent;
                    // Existing immutable history is the single delivery event, also projected into B04.
                    return 'SUA';
                }, ['gui_bo_sung' => $receipt]);
        }, 3);
    }

    public static function registrationHistory($registration, $request): array
    {
        $base = DB::table('lich_su_dang_ky_truong')->where('dang_ky_truong_id', $registration->id)
            ->whereIn('su_kien', \App\Models\LichSuDangKyTruong::LEGACY_VIEW_EVENTS)
            ->selectRaw("id, created_at, 'registration' as source");
        $sent = DB::table('lich_su_yeu_cau_giay_to as h')->join('yeu_cau_giay_to_truong as d', 'd.id', '=', 'h.yeu_cau_giay_to_truong_id')
            ->where('d.dang_ky_truong_id', $registration->id)->whereNotNull('d.ngay_yeu_cau_bo_sung')
            ->where('h.su_kien', 'SUA')
            ->whereNotNull('h.sau->gui_bo_sung_luc')->whereNull('h.truoc->gui_bo_sung_luc')
            ->selectRaw("h.id, h.created_at, 'supplement' as source");
        $page = DB::query()->fromSub($base->unionAll($sent), 'history')->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));
        $events = \App\Models\LichSuDangKyTruong::whereIn('id', $page->getCollection()->where('source', 'registration')->pluck('id'))
            ->with(['nguoiThucHien.nhanVien', 'nguoiThucHien.hocSinh'])->get()->keyBy('id');
        $deliveries = \App\Models\LichSuYeuCauGiayTo::whereIn('id', $page->getCollection()->where('source', 'supplement')->pluck('id'))->get()->keyBy('id');
        $internal = $request->user()->role !== 'STUDENT';
        return ['items' => $page->getCollection()->map(function ($entry) use ($events, $deliveries, $internal, $registration) {
            if ($entry->source === 'supplement') {
                $event = $deliveries[$entry->id];
                return ['id' => 'bo-sung-'.$event->id, 'su_kien' => 'GUI_BO_SUNG', 'created_at' => $event->created_at?->toISOString(),
                    'gui_bo_sung_luc' => $event->sau['gui_bo_sung_luc'],
                    'noi_dung' => 'Đã gửi bổ sung '.$event->sau['ten_yeu_cau'].' cho '.$registration->chuongTrinhTruong->truong->ten_truong.'.',
                    'nguoi_thuc_hien' => $internal ? NhatKyHoSo::actor(NguoiDung::with(['nhanVien', 'hocSinh'])->find($event->nguoi_thuc_hien_id)) : 'HP'];
            }
            $event = $events[$entry->id];
            return [...$event->only(['id', 'su_kien', 'trang_thai_truoc', 'trang_thai_sau', 'created_at']),
                'su_kien' => $event->legacyEvent(),
                'ngay_phong_van' => $event->ngay_phong_van?->toISOString(), 'ngay_nop_thuc_te' => $event->ngay_nop_thuc_te?->toISOString(),
                'ngay_ket_qua' => $event->ngay_ket_qua?->toISOString(), 'noi_dung_ket_qua' => $event->noi_dung_ket_qua,
                'nguoi_thuc_hien' => $internal ? NhatKyHoSo::actor($event->nguoiThucHien) : 'HP',
                ...($internal ? $event->only(['ly_do', 'nguoi_thuc_hien_id']) : [])];
        }), 'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]];
    }
}
