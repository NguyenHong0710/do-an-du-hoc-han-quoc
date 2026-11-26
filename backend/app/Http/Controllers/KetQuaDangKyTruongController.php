<?php

namespace App\Http\Controllers;

use App\Http\Resources\DangKyTruongResource;
use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Support\CapNhatKetQuaTruong;
use App\Support\QuyenDangKyTruong;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KetQuaDangKyTruongController extends Controller
{
    public function update(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        $snapshot = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $snapshot->dangKyTruong()->findOrFail($dangKy);
        $dateRules = ['date_format:Y-m-d\TH:i:sP'];
        $rules = [
            'trang_thai_hien_tai' => ['required', Rule::in(['DA_NOP', 'CHO_PHONG_VAN'])],
            'trang_thai' => ['required', Rule::in(['CHO_PHONG_VAN', 'DAU', 'TRUOT'])],
            'ngay_phong_van' => $request->input('trang_thai') === 'CHO_PHONG_VAN' ? ['required', ...$dateRules] : ['missing'],
            'ngay_ket_qua' => in_array($request->input('trang_thai'), ['DAU', 'TRUOT'], true) ? ['required', ...$dateRules] : ['missing'],
            'noi_dung_ket_qua' => in_array($request->input('trang_thai'), ['DAU', 'TRUOT'], true) ? ['required', 'string', 'max:4000'] : ['missing'],
        ];
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }
        $data = $request->validate($rules, ['missing' => 'Không được gửi :attribute qua thao tác này.']);
        $registration = DB::transaction(function () use ($request, $snapshot, $dangKy, $data) {
            HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();
            $file = HoSoDuHoc::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
            $row = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();
            \App\Support\QuyTrinhTruong::guardLegacyWrite($file, $row);
            CapNhatKetQuaTruong::apply($row, $request->user(), $data);

            return $row;
        }, 3);

        return response()->json(['success' => true, 'message' => 'Đã ghi nhận trạng thái và kết quả đăng ký.',
            'data' => new DangKyTruongResource($registration->load(['chuongTrinhTruong.truong', 'chuongTrinhTruong.heDuHoc']))]);
    }
}
