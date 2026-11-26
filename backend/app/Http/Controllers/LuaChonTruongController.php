<?php

namespace App\Http\Controllers;

use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Models\LichSuChonTruong;
use App\Support\QuyenDangKyTruong;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LuaChonTruongController extends Controller
{
    public function show(Request $request, string $hoSo): JsonResponse
    {
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100'], 'kem_lich_su' => ['sometimes', 'boolean']]);

        return DB::transaction(function () use ($request, $hoSo, $filters) {
            // Serialize this combined view with selection writers; avoid mixed versions.
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $latest = $file->lichSuChonTruong()->orderByDesc('id')->first();
            if (isset($filters['kem_lich_su']) && ! $filters['kem_lich_su']) {
                return response()->json(['success' => true, 'message' => 'Lựa chọn trường chính thức.',
                    'data' => [...$this->state($file, $latest), 'items' => [], 'pagination' => null]]);
            }
            $page = $file->lichSuChonTruong()->with(['chuongTrinhTruoc', 'chuongTrinhSau'])->orderByDesc('id')->paginate($filters['per_page'] ?? 15);
            $internal = $request->user()->role !== 'STUDENT';

            return response()->json(['success' => true, 'message' => 'Lựa chọn trường chính thức và lịch sử.', 'data' => [
                ...$this->state($file, $latest),
                'items' => $page->getCollection()->map(fn ($event) => [
                    ...$event->only(['id', 'su_kien', 'dang_ky_truong_id', 'chuong_trinh_truoc_id', 'chuong_trinh_sau_id', 'created_at']),
                    'chuong_trinh_truoc' => $event->chuongTrinhTruoc?->ten_chuong_trinh,
                    'chuong_trinh_sau' => $event->chuongTrinhSau?->ten_chuong_trinh,
                    ...($internal ? $event->only(['ly_do', 'nguoi_thuc_hien_id']) : []),
                ]),
                'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            ]]);
        });
    }

    public function update(Request $request, string $hoSo): JsonResponse
    {
        $snapshot = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $rules = ['dang_ky_truong_id' => ['present', 'nullable', 'integer', 'min:1'],
            'phien_ban_lua_chon' => ['required', 'integer', 'min:0'],
            'chuong_trinh_hien_tai_id' => ['present', 'nullable', 'integer', 'min:1'],
            'ly_do' => ['nullable', 'string', 'max:4000']];
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }
        $data = $request->validate($rules, ['missing' => 'Không được gửi :attribute qua thao tác này.']);

        if (\App\Support\QuyTrinhTruong::ready()) return $this->selectTuition($request, $hoSo, $data);

        return DB::transaction(function () use ($request, $snapshot, $data) {
            HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();
            $file = HoSoDuHoc::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
            if ($request->user()->role !== 'ADMIN' && !\App\Support\QuyTrinhTruong::ready()) {
                QuyenDangKyTruong::loi('Chỉ ADMIN được chọn trường chính thức.', 403);
            }
            if (\App\Support\QuyTrinhTruong::legacyReview($file)) QuyenDangKyTruong::loi('Cần đối chiếu các mốc cũ với trường trước khi đổi lựa chọn.');
            if (\App\Support\QuyTrinhTruong::choiceLocked($file)) QuyenDangKyTruong::loi('Đã xác nhận nộp học phí; trường chính thức đã khóa.');
            $latest = $file->lichSuChonTruong()->orderByDesc('id')->lockForUpdate()->first();
            $old = $file->chuong_trinh_truong_id;
            $expected = $data['chuong_trinh_hien_tai_id'] === null ? null : (int) $data['chuong_trinh_hien_tai_id'];
            // History ID is monotonic, including A -> B -> A and choose -> clear.
            if ((int) $data['phien_ban_lua_chon'] !== ($latest?->id ?? 0) || $old !== $expected) {
                QuyenDangKyTruong::loi('Lựa chọn trường đã thay đổi. Hãy tải lại trước khi chọn hoặc đổi.');
            }
            $reason = trim($data['ly_do'] ?? '');
            $row = $data['dang_ky_truong_id'] === null ? null : $file->dangKyTruong()->whereKey($data['dang_ky_truong_id'])->lockForUpdate()->firstOrFail();
            if ($row && (\App\Support\QuyTrinhTruong::ready() ? !\App\Support\QuyTrinhTruong::eligible($row) : ($row->trang_thai !== 'DAU' || ! $row->ngay_nop || ! $row->ngay_ket_qua
                || $row->ngay_ket_qua->lt($row->ngay_nop) || $row->ngay_ket_qua->isFuture()))) {
                throw ValidationException::withMessages(['dang_ky_truong_id' => 'Chỉ chọn trường đã nộp và đã trúng tuyển hoặc nhận Invoice hợp lệ trong hồ sơ này.']);
            }
            $next = $row?->chuong_trinh_truong_id;
            if (($next === null && $old === null) || ($next === $old && $latest && $latest->chuong_trinh_sau_id === $old)) {
                QuyenDangKyTruong::loi('Lựa chọn không thay đổi. Không tạo thêm lịch sử.');
            }
            // Legacy links are never silently promoted; replacing or confirming them needs a reason.
            if ($old !== null && $reason === '') {
                throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do khi đổi, bỏ hoặc xác nhận lại liên kết trường cũ.']);
            }
            $event = $next === null ? 'BO' : ($old !== null && $old !== $next ? 'DOI' : 'CHON');
            $file->chuong_trinh_truong_id = $next;
            $file->save();
            $history = $file->lichSuChonTruong()->create(['dang_ky_truong_id' => $row?->id,
                'chuong_trinh_truoc_id' => $old, 'chuong_trinh_sau_id' => $next, 'su_kien' => $event,
                'nguoi_thuc_hien_id' => $request->user()->id, 'ly_do' => $reason === '' ? null : $reason]);

            return response()->json(['success' => true, 'message' => $next === null ? 'Đã bỏ lựa chọn trường chính thức.' : 'Đã lưu lựa chọn trường chính thức.',
                'data' => $this->state($file, $history)]);
        }, 3);
    }

    private function selectTuition(Request $request, string $hoSo, array $data): JsonResponse
    {
        return DB::transaction(function () use ($request,$hoSo,$data) {
            $file=\App\Support\QuyenGiayTo::lockFile($request->user(),$hoSo);
            if (\App\Support\QuyTrinhTruong::legacyReview($file)) QuyenDangKyTruong::loi('Cần đối chiếu mốc cũ trước khi chọn trường đóng học phí.');
            if (\App\Support\QuyTrinhTruong::choiceLocked($file)) QuyenDangKyTruong::loi('Đã xác nhận học phí; trường chính thức đã khóa.');
            $latest=$file->lichSuChonTruong()->latest('id')->lockForUpdate()->first();
            $expected=$data['chuong_trinh_hien_tai_id']===null?null:(int)$data['chuong_trinh_hien_tai_id'];
            if ((int)$data['phien_ban_lua_chon']!==($latest?->id??0) || $file->chuong_trinh_truong_id!==$expected) QuyenDangKyTruong::loi('Lựa chọn trường đã thay đổi. Hãy tải lại trước khi chọn hoặc đổi.');
            $row=$data['dang_ky_truong_id']===null?null:$file->dangKyTruong()->whereKey($data['dang_ky_truong_id'])->lockForUpdate()->firstOrFail();
            if ($row && !\App\Support\QuyTrinhTruong::eligible($row)) throw ValidationException::withMessages(['dang_ky_truong_id'=>'Chỉ chọn trường đã đậu và nhận Invoice hợp lệ tại Bước 06.']);
            $old=$latest?$latest->chuong_trinh_sau_id:$file->chuong_trinh_truong_id;
            $next=$row?->chuong_trinh_truong_id;
            if ($next===$old && (!$row || $latest?->dang_ky_truong_id===$row->id)) QuyenDangKyTruong::loi('Lựa chọn không thay đổi.');
            $reason=trim($data['ly_do']??'');
            if ($old!==null && $reason==='') throw ValidationException::withMessages(['ly_do'=>'Nhập lý do đổi trường để lưu lại lịch sử.']);
            // Do not change the dossier's official program until tuition is confirmed.
            $history=$file->lichSuChonTruong()->create(['dang_ky_truong_id'=>$row?->id,'chuong_trinh_truoc_id'=>$old,'chuong_trinh_sau_id'=>$next,
                'su_kien'=>$next===null?'BO':($old!==null?'DOI':'CHON'),'nguoi_thuc_hien_id'=>$request->user()->id,'ly_do'=>$reason?:null]);
            return response()->json(['success'=>true,'message'=>'Đã lưu trường chọn đóng học phí.','data'=>$this->state($file,$history)]);
        },3);
    }

    private function state(HoSoDuHoc $file, ?LichSuChonTruong $latest): array
    {
        if (\App\Support\QuyTrinhTruong::ready()) {
            $official=\App\Support\QuyTrinhTruong::official($file);
            $selected=\App\Support\QuyTrinhTruong::selected($file);
            return ['quy_trinh_truong'=>true,'khoa_truong'=>\App\Support\QuyTrinhTruong::choiceLocked($file),'phien_ban_lua_chon'=>$latest?->id??0,
                'chuong_trinh_hien_tai_id'=>$file->chuong_trinh_truong_id,'chuong_trinh_hien_tai'=>$file->chuongTrinhTruong?->only(['id','ten_chuong_trinh','ma_chuong_trinh']),
                'dang_ky_chinh_thuc_id'=>$official?->id,'dang_chon_id'=>$selected?->id,'can_ra_soat_lien_ket_cu'=>$file->chuong_trinh_truong_id!==null && !$selected && !$official];
        }
        $registration = $latest?->dangKyTruong;
        $confirmed = $latest && $registration && $registration->ho_so_du_hoc_id === $file->id
            && (\App\Support\QuyTrinhTruong::ready() ? \App\Support\QuyTrinhTruong::eligible($registration) : $registration->trang_thai === 'DAU') && $registration->chuong_trinh_truong_id === $file->chuong_trinh_truong_id
            && $latest->chuong_trinh_sau_id === $file->chuong_trinh_truong_id;

        return ['khoa_truong' => \App\Support\QuyTrinhTruong::choiceLocked($file), 'phien_ban_lua_chon' => $latest?->id ?? 0,
            'chuong_trinh_hien_tai_id' => $file->chuong_trinh_truong_id,
            'chuong_trinh_hien_tai' => $file->chuongTrinhTruong?->only(['id', 'ten_chuong_trinh', 'ma_chuong_trinh']),
            'dang_ky_chinh_thuc_id' => $confirmed ? $registration->id : null,
            'can_ra_soat_lien_ket_cu' => $file->chuong_trinh_truong_id !== null && ! $confirmed];
    }
}
