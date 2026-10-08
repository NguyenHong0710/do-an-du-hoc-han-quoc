<?php

namespace App\Http\Requests;

use App\Support\QuyTacHoSoHocSinh;
use Illuminate\Foundation\Http\FormRequest;

class LuuHoSoCaNhanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'STUDENT';
    }

    public function rules(): array
    {
        $hocSinh = $this->user()->hocSinh()->firstOrFail();
        $rules = QuyTacHoSoHocSinh::rules($hocSinh->id);
        array_unshift($rules['ho_ten'], 'sometimes');
        $rules['phien_ban_hien_tai'] = ['required', 'integer', 'min:0'];
        foreach (['id', 'hoc_sinh_id', 'nguoi_dung_id', 'nguoi_dung', 'email', 'password', 'password_confirmation', 'role', 'trang_thai', 'cho_phep_chinh_sua', 'hoan_tat_luc', 'phien_ban_ho_so'] as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'required' => 'Vui lòng nhập :attribute.',
            'missing' => 'Không được gửi trường :attribute qua hồ sơ cá nhân.',
            'string' => 'Trường :attribute phải là chuỗi.',
            'max' => 'Trường :attribute vượt giới hạn :max.',
            'min' => 'Trường :attribute phải từ :min trở lên.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'numeric' => 'Trường :attribute phải là số.',
            'decimal' => 'Trường :attribute có tối đa hai chữ số thập phân.',
            'between' => 'Trường :attribute phải từ :min đến :max.',
            'gt' => 'Trường :attribute phải lớn hơn :value.',
            'in' => 'Giá trị :attribute không hợp lệ.',
            'unique' => 'Giá trị :attribute đã được sử dụng.',
            'exists' => 'Danh mục :attribute không tồn tại.',
            'date_format' => 'Ngày phải đúng định dạng YYYY-MM-DD.',
            'after_or_equal' => 'Ngày không được trước :date.',
            'before_or_equal' => 'Ngày sinh không được ở tương lai.',
        ];
    }

    public function attributes(): array
    {
        return [
            'ho_ten' => 'họ và tên', 'ngay_sinh' => 'ngày sinh', 'gioi_tinh' => 'giới tính',
            'cccd' => 'CCCD', 'so_dien_thoai' => 'số điện thoại', 'dia_chi' => 'địa chỉ',
            'nguoi_lien_he' => 'người liên hệ', 'so_dien_thoai_nguoi_lien_he' => 'số điện thoại người liên hệ',
            'truong_da_tot_nghiep' => 'trường đã tốt nghiệp', 'nam_tot_nghiep' => 'năm tốt nghiệp',
            'diem_trung_binh' => 'GPA', 'thang_diem_gpa' => 'thang GPA', 'trinh_do_tieng_han' => 'trình độ tiếng Hàn',
            'trinh_do_topik' => 'TOPIK', 'khoang_trong_hoc_tap' => 'khoảng trống học tập',
            'thoi_diem_khai_bao' => 'thời điểm khai báo', 'he_du_hoc_mong_muon_id' => 'hệ du học',
            'nganh_mong_muon_id' => 'ngành học', 'khu_vuc_mong_muon_id' => 'khu vực',
            'ghi_chu_nguyen_vong' => 'ghi chú nguyện vọng', 'phien_ban_hien_tai' => 'phiên bản đã đọc',
        ];
    }
}
