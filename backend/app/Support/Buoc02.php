<?php

namespace App\Support;

use App\Http\Resources\DangKyTruongResource;
use App\Models\ChuongTrinhTruong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;

class Buoc02
{
    public const CODE = 'TU_VAN_CHON_TRUONG';
    public const FIELDS = ['thu_tu_uu_tien', 'trang_thai_phe_duyet', 'nguoi_xet_duyet_id', 'xet_duyet_luc', 'phan_hoi_phe_duyet', 'ket_thuc_theo_duoi_luc'];

    public static function ready(): bool
    {
        return RequestSchema::remember(__METHOD__, fn () => RequestSchema::hasColumns('dang_ky_truong', self::FIELDS)
            && RequestSchema::hasColumns('lich_su_tien_do_ho_so', ['su_kien', 'chi_tiet_truoc', 'chi_tiet_sau'])
            && RequestSchema::hasColumn('tien_do_ho_so', 'phien_ban'));
    }

    public static function requireReady(): void
    {
        if (!self::ready()) QuyenDangKyTruong::loi('Bước 02 đang chờ triển khai cấu trúc dữ liệu. Chưa thể ghi lựa chọn hoặc lần nộp mới.', 503);
    }

    public static function reception(HoSoDuHoc $file): bool
    {
        $step = $file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', 'TIEP_NHAN_HO_SO'))->sharedLock()->first();
        if ($step && ($completedAt = ThanhToanHp::receptionCompletedAt($file))) {
            $tree = TinhTienDoHoSo::calculate(\App\Models\GiaiDoanHoSo::orderBy('id')->get(),
                $file->tienDoHoSo()->get(), collect(), false, false, receptionCompletedAt: $completedAt);
            return $tree['items'][0]['du_lieu_hop_le'] && $tree['items'][0]['trang_thai_hieu_luc'] === 'COMPLETED';
        }
        return $step && $step->trang_thai === 'COMPLETED' && $step->ngay_bat_dau && $step->ngay_hoan_thanh
            && $step->ngay_bat_dau->lte($step->ngay_hoan_thanh) && !$step->ngay_hoan_thanh->isFuture();
    }

    public static function requireReception(HoSoDuHoc $file): void
    {
        if (!self::reception($file)) QuyenDangKyTruong::loi('Cần hoàn thành tiếp nhận hồ sơ trước khi lựa chọn và phê duyệt trường.');
    }

    public static function stage(HoSoDuHoc $file)
    {
        return $file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', self::CODE))->sharedLock()->first();
    }

    public static function occupied(HoSoDuHoc $file): array
    {
        // A locking read sees the latest committed rows after waiting for the dossier
        // lock, even if InnoDB established a REPEATABLE READ snapshot before the wait.
        // Used for the processing count only; this never limits submissions.
        return $file->dangKyTruong()->with('chuongTrinhTruong')->sharedLock()->get()->filter(function ($r) {
            if ($r->ket_thuc_theo_duoi_luc) return false;
            if (in_array($r->trang_thai, ['DAU', 'TRUOT'], true) && $r->ngay_nop && $r->ngay_ket_qua && $r->ngay_ket_qua->gte($r->ngay_nop) && !$r->ngay_ket_qua->isFuture()) return false;
            return $r->ngay_nop !== null || in_array($r->trang_thai, ['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'], true);
        })->map(fn ($r) => (int) $r->chuongTrinhTruong->truong_id)->unique()->values()->all();
    }

    public static function state(HoSoDuHoc $file): string
    {
        $rows = $file->dangKyTruong()->where('trang_thai', '<>', 'RUT')->whereNull('ket_thuc_theo_duoi_luc')->sharedLock()->get()
            ->filter(fn ($r) => $r->trang_thai_phe_duyet !== 'DA_BO');
        if ($rows->isEmpty()) return 'NOT_STARTED';
        $pending = $rows->contains(fn ($r) => in_array($r->trang_thai_phe_duyet, ['NHAP','CHO_DUYET'], true) || ($r->trang_thai_phe_duyet === null && !$r->ngay_nop));
        return !$pending && $rows->contains(fn ($r) => $r->trang_thai_phe_duyet === 'DA_DUYET' && $r->nguoi_xet_duyet_id && $r->xet_duyet_luc && $r->thu_tu_uu_tien) ? 'COMPLETED' : 'PROCESSING';
    }

    public static function read(NguoiDung $user, string $id): array
    {
        return DB::transaction(function () use ($user, $id) {
            $file = QuyenDangKyTruong::hoSo($user)->whereKey($id)->sharedLock()->firstOrFail();
            if (!self::ready()) return ['san_sang' => false];
            $stage = self::stage($file);
            $rows = $file->dangKyTruong()->with(['chuongTrinhTruong.truong','chuongTrinhTruong.heDuHoc'])->withMax('lichSu','id')
                ->orderByRaw('thu_tu_uu_tien IS NULL')->orderBy('thu_tu_uu_tien')->orderBy('id')->get();
            $can = $stage && $file->trang_thai === 'DANG_XU_LY';
            return ['san_sang' => true, 'phien_ban' => (int) ($stage?->phien_ban ?? 0), 'trang_thai' => self::state($file),
                'da_tiep_nhan' => self::reception($file), 'can_sua' => (bool) $can, 'can_duyet' => $can && $user->role !== 'STUDENT',
                'so_hoat_dong' => $stage?->lichSu()->where('su_kien','like','B02_%')->count() ?? 0,
                'items' => $rows->map(fn ($r) => [...(new DangKyTruongResource($r))->resolve(),
                    'thu_tu_uu_tien' => $r->thu_tu_uu_tien, 'trang_thai_phe_duyet' => $r->trang_thai_phe_duyet,
                    'xet_duyet_luc' => $r->xet_duyet_luc?->toISOString(), 'phan_hoi_phe_duyet' => $r->phan_hoi_phe_duyet,
                    'ket_thuc_theo_duoi_luc' => $r->ket_thuc_theo_duoi_luc?->toISOString(),
                    'da_nop' => $r->ngay_nop !== null || $r->trang_thai !== 'CHUAN_BI' && $r->trang_thai !== 'RUT',
                ])->all()];
        });
    }

    private static function snapshot(HoSoDuHoc $file): array
    {
        return ['items' => $file->dangKyTruong()->orderBy('id')->sharedLock()->get()->map(fn ($r) => array_intersect_key($r->attributesToArray(), array_flip(['id','chuong_trinh_truong_id',...self::FIELDS])))->all()];
    }

    private static function validProgram(int $id)
    {
        $p = ChuongTrinhTruong::whereKey($id)->sharedLock()->firstOrFail();
        $s = $p->truong()->sharedLock()->firstOrFail();
        if ($p->trang_thai !== 'CONG_KHAI' || $s->trang_thai !== 'CONG_KHAI'
            || $p->heDuHoc()->value('trang_thai') !== 'HOAT_DONG' || $s->khuVuc()->value('trang_thai') !== 'HOAT_DONG'
            || $p->nganhHoc()->where('trang_thai','<>','HOAT_DONG')->exists()
            || $p->han_nop_ho_so && $p->han_nop_ho_so->format('Y-m-d') < now('Asia/Ho_Chi_Minh')->toDateString()) {
            QuyenDangKyTruong::loi('Trường/chương trình không còn nhận lựa chọn. Hãy kiểm tra kỳ nhập học và hạn nộp.');
        }
        return $p;
    }

    public static function act(NguoiDung $user, string $id, array $data): void
    {
        self::requireReady();
        DB::transaction(function () use ($user, $id, $data) {
            $file = QuyenGiayTo::lockFile($user, $id);
            $stage = self::stage($file);
            if (!$stage) QuyenDangKyTruong::loi('Hồ sơ thiếu Bước 02; không tự tạo tiến độ thay thế.');
            $latest = $stage->lichSu()->orderByDesc('phien_ban')->lockForUpdate()->first();
            if ((int) $stage->phien_ban !== (int) $data['phien_ban'] || (int) ($latest?->phien_ban ?? 0) !== (int) $stage->phien_ban) QuyenDangKyTruong::loi('Danh sách đã thay đổi. Hãy tải lại trước khi thao tác.');
            $action = $data['thao_tac'];
            $reason = trim($data['ly_do'] ?? '');
            if (in_array($action, ['DUYET','TU_CHOI','DUNG_THEO_DUOI'], true)) abort_if($user->role === 'STUDENT', 403);
            if ($action !== 'DUNG_THEO_DUOI') self::requireReception($file);
            $before = self::snapshot($file);
            $progressBefore = CapNhatTienDoHoSo::snapshot($stage);
            $rows = $file->dangKyTruong()->orderBy('id')->lockForUpdate()->get();
            if ($action === 'LUU') {
                $ids = array_map('intval', $data['chuong_trinh_ids']);
                foreach ($rows as $r) {
                    $position = array_search($r->chuong_trinh_truong_id, $ids, true);
                    $submitted = $r->ngay_nop !== null || !in_array($r->trang_thai, ['CHUAN_BI','RUT'], true);
                    if ($submitted && $r->thu_tu_uu_tien !== null && ($position === false || $position + 1 !== $r->thu_tu_uu_tien)) QuyenDangKyTruong::loi('Không đổi hoặc bỏ ưu tiên của trường đã nộp.');
                    if ($submitted && $r->thu_tu_uu_tien === null && $position !== false) QuyenDangKyTruong::loi('Đăng ký cũ đã nộp được giữ trong lịch sử, không đưa ngược vào danh sách ưu tiên.');
                    if (!$submitted && $r->trang_thai_phe_duyet === 'DA_DUYET' && $position === false && $reason === '') QuyenDangKyTruong::loi('Cần lý do bỏ hoặc thay lựa chọn đã duyệt.');
                }
                // Release ranks only inside the dossier transaction; UNIQUE also protects direct concurrent writes.
                $file->dangKyTruong()->whereNotNull('thu_tu_uu_tien')->update(['thu_tu_uu_tien' => null]);
                foreach ($ids as $index => $program) {
                    $r = $rows->firstWhere('chuong_trinh_truong_id', $program);
                    // Keep the locked rank of an already submitted choice, including one
                    // no longer pursued. It must not prevent editing later choices.
                    if ($r && ($r->trang_thai === 'RUT' || $r->ket_thuc_theo_duoi_luc)
                        && !($r->ngay_nop && $r->thu_tu_uu_tien === $index + 1)) QuyenDangKyTruong::loi('Đăng ký đã rút/ngừng theo đuổi chỉ dùng để tra cứu.');
                    if (!$r) {
                        self::validProgram($program);
                        $r = $file->dangKyTruong()->create(['chuong_trinh_truong_id'=>$program,'trang_thai'=>'CHUAN_BI','nguoi_tao_id'=>$user->id,'nguoi_cap_nhat_id'=>$user->id]);
                        $r->lichSu()->create(['su_kien'=>'TAO','trang_thai_truoc'=>null,'trang_thai_sau'=>'CHUAN_BI','nguoi_thuc_hien_id'=>$user->id]);
                    }
                    // Ordering is not a change of school/programme/intake. Keep approvals
                    // and their evidence when the same programme is only moved.
                    $changed = !$r->ngay_nop && in_array($r->trang_thai_phe_duyet, [null,'NHAP','TU_CHOI','DA_BO'], true);
                    if ($changed) {
                        self::validProgram($program);
                        $r->forceFill(['trang_thai_phe_duyet'=>'CHO_DUYET','nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null,'phan_hoi_phe_duyet'=>null]);
                    }
                    // force dirty even when rank equals the pre-update in-memory value.
                    $r->setRawAttributes([...$r->getAttributes(), 'thu_tu_uu_tien'=>null]);
                    $r->syncOriginalAttribute('thu_tu_uu_tien');
                    $r->forceFill(['thu_tu_uu_tien'=>$index+1,'nguoi_cap_nhat_id'=>$user->id])->save();
                }
                foreach ($rows as $r) if (!in_array($r->chuong_trinh_truong_id,$ids,true) && $r->trang_thai === 'CHUAN_BI' && !$r->ngay_nop && !$r->ket_thuc_theo_duoi_luc && ($r->thu_tu_uu_tien !== null || $r->trang_thai_phe_duyet !== null)) {
                    $r->forceFill(['thu_tu_uu_tien'=>null,'trang_thai_phe_duyet'=>'DA_BO','nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null,'phan_hoi_phe_duyet'=>null,'nguoi_cap_nhat_id'=>$user->id])->save();
                }
            } elseif ($action === 'GUI_DUYET') {
                $drafts = $rows->filter(fn ($r) => $r->thu_tu_uu_tien && in_array($r->trang_thai_phe_duyet,['NHAP','TU_CHOI'],true) && !$r->ngay_nop && $r->trang_thai === 'CHUAN_BI');
                // Older clients may still send this immediately after LUU. No duplicate history.
                if ($drafts->isEmpty() && $rows->contains(fn ($r) => $r->trang_thai_phe_duyet === 'CHO_DUYET')) return;
                if ($drafts->isEmpty()) QuyenDangKyTruong::loi('Không có lựa chọn cần gửi duyệt.');
                foreach ($drafts as $r) {
                    self::validProgram($r->chuong_trinh_truong_id);
                    $r->forceFill(['trang_thai_phe_duyet'=>'CHO_DUYET','nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null,'phan_hoi_phe_duyet'=>null])->save();
                }
            } else {
                $r = $rows->firstWhere('id',(int)$data['dang_ky_id']);
                abort_unless($r,404);
                if ($action === 'DUNG_THEO_DUOI') {
                    if (QuyTrinhTruong::ready() && QuyTrinhTruong::official($file)?->id === $r->id) QuyenDangKyTruong::loi('Không ngừng theo đuổi trường chính thức. Đổi lựa chọn trước khi tiếp tục.');
                    if ($reason === '' || !$r->ngay_nop || !in_array($r->trang_thai,['DA_NOP','CHO_PHONG_VAN'],true) || $r->ket_thuc_theo_duoi_luc) QuyenDangKyTruong::loi('Chỉ ngừng theo đuổi đăng ký đang chờ kết quả, có ngày nộp và lý do.');
                    $r->forceFill(['ket_thuc_theo_duoi_luc'=>now()])->save();
                } else {
                    if ($r->trang_thai_phe_duyet !== 'CHO_DUYET' || $r->ngay_nop || $r->trang_thai !== 'CHUAN_BI' || !$r->thu_tu_uu_tien) QuyenDangKyTruong::loi('Lựa chọn không còn chờ xét duyệt.');
                    self::validProgram($r->chuong_trinh_truong_id);
                    $feedback = trim($data['phan_hoi'] ?? '');
                    if ($action === 'TU_CHOI' && $feedback === '') QuyenDangKyTruong::loi('Cần phản hồi lý do từ chối cho học viên.');
                    $r->forceFill(['trang_thai_phe_duyet'=>$action === 'DUYET'?'DA_DUYET':'TU_CHOI','nguoi_xet_duyet_id'=>$user->id,'xet_duyet_luc'=>now(),'phan_hoi_phe_duyet'=>$feedback ?: null])->save();
                }
            }
            $after = self::snapshot($file);
            if ($before === $after) QuyenDangKyTruong::loi('Thông tin không thay đổi.');
            $state = self::state($file);
            $stage->trang_thai = $state;
            if ($state !== 'NOT_STARTED' && !$stage->ngay_bat_dau) $stage->ngay_bat_dau = now();
            $stage->ngay_hoan_thanh = $state === 'COMPLETED' ? ($progressBefore['trang_thai'] === 'COMPLETED' && $latest?->su_kien ? $stage->ngay_hoan_thanh : now()) : null;
            $stage->ly_do_khong_ap_dung = null;
            $stage->nguoi_cap_nhat_id = $user->id;
            $stage->phien_ban++;
            $stage->save();
            $history = ['ho_so_du_hoc_id'=>$file->id,'phien_ban'=>$stage->phien_ban,'nguoi_cap_nhat_id'=>$user->id,
                'su_kien'=>'B02_'.$action,'chi_tiet_truoc'=>$before,'chi_tiet_sau'=>$after,'ly_do_thay_doi'=>$reason ?: 'Cập nhật theo lựa chọn và xét duyệt Bước 02.'];
            foreach (['truoc'=>$progressBefore,'sau'=>CapNhatTienDoHoSo::snapshot($stage)] as $side=>$values) foreach ($values as $key=>$value) $history[$key.'_'.$side]=$value;
            // Server-generated evidence must survive a worker caching the old columns.
            $event = $stage->lichSu()->make();
            $event->forceFill($history)->save();
        }, 3);
    }
}
