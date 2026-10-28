<?php

namespace App\Http\Controllers;

use App\Http\Resources\YeuCauGiayToTruongResource;
use App\Models\YeuCauGiayToTruong;
use App\Support\GiayToBoSung;
use App\Support\QuyenDangKyTruong;
use App\Support\XuLyYeuCauGiayTo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GiayToBoSungController extends Controller
{
    public function index(Request $request, string $hoSo)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'dang_ky_id' => ['sometimes', 'integer', 'min:1'], 'yeu_cau_id'=>['sometimes','integer','min:1'], 'bo_sung' => ['sometimes', 'boolean']]);
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $ready = GiayToBoSung::ready();
        // Older checklists remain readable, even before the additive migration is approved.
        $query = YeuCauGiayToTruong::whereHas('dangKyTruong', fn ($q) => $q->where('ho_so_du_hoc_id', $file->id))
            ->with(['phienBanDuocChon', 'dangKyTruong.chuongTrinhTruong.truong'])->withMax('lichSu', 'id');
        if ($request->has('dang_ky_id')) {
            $file->dangKyTruong()->findOrFail($request->integer('dang_ky_id'));
            $query->where('dang_ky_truong_id', $request->integer('dang_ky_id'));
        }
        if ($request->boolean('bo_sung')) $ready ? $query->whereNotNull('ngay_yeu_cau_bo_sung') : $query->whereRaw('1 = 0');
        if ($request->has('yeu_cau_id')) {
            $query->whereKey($request->integer('yeu_cau_id'));
            abort_unless((clone $query)->exists(),404);
        }
        if ($ready) $query->orderByRaw("CASE WHEN ngay_yeu_cau_bo_sung IS NOT NULL AND gui_bo_sung_luc IS NULL AND trang_thai <> 'NOT_REQUIRED' THEN 0 ELSE 1 END")
            ->orderByRaw('han_bo_sung IS NULL')->orderBy('han_bo_sung');
        $page = $query->orderByDesc('id')->paginate(10);
        $registrations = $file->dangKyTruong()->with('chuongTrinhTruong.truong')->whereNotNull('ngay_nop')
            ->where('ngay_nop', '<=', now())->whereIn('trang_thai', ['DA_NOP', 'CHO_PHONG_VAN', 'DAU'])->get()
            ->filter(fn ($r) => !$r->ket_thuc_theo_duoi_luc);
        return response()->json(['success' => true, 'data' => ['san_sang' => $ready,
            'can_tao' => $ready && $file->trang_thai === 'DANG_XU_LY' && in_array($request->user()->role, ['ADMIN', 'STAFF'], true),
            'ho_so' => $file->only(['id', 'trang_thai']),
            'truong_da_nop' => $registrations->map(fn ($r) => ['id' => $r->id, 'ten_truong' => $r->chuongTrinhTruong->truong->ten_truong,
                'chuong_trinh' => $r->chuongTrinhTruong->ten_chuong_trinh, 'ngay_nop' => $r->ngay_nop?->toISOString()])->values(),
            'items' => $page->getCollection()->map(fn ($doc) => [...(new YeuCauGiayToTruongResource($doc))->resolve($request),
                'ten_truong' => $doc->dangKyTruong->chuongTrinhTruong->truong->ten_truong,
                'tinh_trang_bo_sung' => $doc->ngay_yeu_cau_bo_sung ? GiayToBoSung::status($doc) : 'Giấy tờ đã lưu trước đây']),
            'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]]);
    }

    public function store(Request $request, string $hoSo)
    {
        GiayToBoSung::requireReady();
        abort_unless(in_array($request->user()->role, ['ADMIN', 'STAFF'], true), 403);
        $rules = ['dang_ky_truong_id' => ['required', 'integer', 'min:1'],
            'ma_yeu_cau' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/D'],
            'ten_yeu_cau' => ['required', 'string', 'max:255'], 'mo_ta' => ['required', 'string', 'max:4000'],
            'ngay_yeu_cau_bo_sung' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'han_bo_sung' => ['nullable', 'date_format:Y-m-d\TH:i:sP', 'after_or_equal:ngay_yeu_cau_bo_sung'],
            'nguon_tai_lieu' => ['required', Rule::in(['CHUNG', 'RIENG'])],
            'loai_giay_to_id' => $request->input('nguon_tai_lieu') === 'CHUNG' ? ['required', 'integer', 'min:1'] : ['missing'],
            'yeu_cau_ban_giay' => ['required', 'boolean']];
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $key) $rules[$key] = ['missing'];
        $data = $request->validate($rules);
        if (trim($data['mo_ta']) === '') throw \Illuminate\Validation\ValidationException::withMessages(['mo_ta' => 'Cần nội dung trường yêu cầu bổ sung.']);
        $doc = XuLyYeuCauGiayTo::metadata($request->user(), $hoSo, (string)$data['dang_ky_truong_id'], null, $data);
        return response()->json(['success' => true, 'data' => new YeuCauGiayToTruongResource($doc)], 201);
    }

    public function send(Request $request, string $hoSo, string $yeuCau)
    {
        abort_unless(in_array($request->user()->role, ['ADMIN', 'STAFF'], true), 403);
        $rules = ['phien_ban_cap_nhat' => ['required', 'integer', 'min:1'], 'ma_chong_trung' => ['required', 'uuid'],
            'gui_luc' => ['required', 'date_format:Y-m-d\TH:i:sP'], 'xac_nhan_da_gui' => ['required', 'accepted']];
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $key) $rules[$key] = ['missing'];
        $doc = GiayToBoSung::send($request->user(), $hoSo, $yeuCau, $request->validate($rules));
        return response()->json(['success' => true, 'message' => 'Đã ghi nhận gửi bổ sung. Bước 04 đã được cập nhật.',
            'data' => new YeuCauGiayToTruongResource($doc)]);
    }
}
