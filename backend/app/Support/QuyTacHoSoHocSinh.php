<?php

namespace App\Support;

use App\Models\HocSinh;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class QuyTacHoSoHocSinh
{
    public const QUAN_HE = ['nguoiDung', 'heDuHocMongMuon', 'nganhMongMuon', 'khuVucMongMuon'];

    public const BAT_BUOC_HOAN_TAT = ['ho_ten', 'ngay_sinh', 'gioi_tinh', 'cccd', 'so_dien_thoai', 'dia_chi', 'nguoi_lien_he', 'so_dien_thoai_nguoi_lien_he'];

    public const DANH_MUC = ['he_du_hoc_mong_muon_id' => 'he_du_hoc', 'nganh_mong_muon_id' => 'nganh_hoc', 'khu_vuc_mong_muon_id' => 'khu_vuc'];

    // Student-owned declarations only. Dossier workflow data is managed separately in ho_so_du_hoc.
    public static function rules(?int $hocSinhId = null): array
    {
        return [
            'ho_ten' => ['required', 'string', 'max:255'],
            'so_dien_thoai' => ['nullable', 'string', 'max:20'],
            'ngay_sinh' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:today'],
            'gioi_tinh' => ['nullable', Rule::in(['NAM', 'NU', 'KHAC', 'KHONG_CUNG_CAP'])],
            'dia_chi' => ['nullable', 'string', 'max:255'],
            'cccd' => ['nullable', 'string', 'max:20', Rule::unique('hoc_sinh', 'cccd')->ignore($hocSinhId)],
            'nguoi_lien_he' => ['nullable', 'string', 'max:255'],
            'so_dien_thoai_nguoi_lien_he' => ['nullable', 'string', 'max:20'],
            'truong_da_tot_nghiep' => ['nullable', 'string', 'max:255'],
            'nam_tot_nghiep' => ['nullable', 'integer', 'between:1,65535'],
            'diem_trung_binh' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'thang_diem_gpa' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:100'],
            'trinh_do_tieng_han' => ['nullable', 'string', 'max:255'],
            'trinh_do_topik' => ['nullable', 'integer', 'between:0,6'],
            'khoang_trong_hoc_tap' => ['nullable', 'integer', 'between:0,65535'],
            'thoi_diem_khai_bao' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'he_du_hoc_mong_muon_id' => ['nullable', 'integer', Rule::exists('he_du_hoc', 'id')],
            'nganh_mong_muon_id' => ['nullable', 'integer', Rule::exists('nganh_hoc', 'id')],
            'khu_vuc_mong_muon_id' => ['nullable', 'integer', Rule::exists('khu_vuc', 'id')],
            'ghi_chu_nguyen_vong' => ['nullable', 'string', 'max:16000'],
        ];
    }

    public static function hoanTatRules(int $hocSinhId): array
    {
        $rules = self::rules($hocSinhId);
        foreach (self::BAT_BUOC_HOAN_TAT as $field) {
            array_unshift($rules[$field], 'required');
        }

        return $rules;
    }

    public static function kiemTraPhienBan(HocSinh $hocSinh, int $phienBan): void
    {
        if ($hocSinh->phien_ban_ho_so !== $phienBan) {
            throw new HttpResponseException(response()->json([
                'success' => false,
                'message' => 'Hồ sơ đã thay đổi. Vui lòng tải lại dữ liệu trước khi tiếp tục.',
                'errors' => null,
            ], 409));
        }
    }
}
