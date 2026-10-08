<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CapNhatQuyenChinhSuaHocSinhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    public function rules(): array
    {
        return [
            'cho_phep_chinh_sua' => ['required', 'boolean'],
            'phien_ban_hien_tai' => ['required', 'integer', 'min:0'],
            'id' => ['missing'], 'nguoi_dung_id' => ['missing'], 'nguoi_dung' => ['missing'],
            'role' => ['missing'], 'trang_thai' => ['missing'], 'email' => ['missing'],
            'password' => ['missing'], 'password_confirmation' => ['missing'],
            'hoan_tat_luc' => ['missing'], 'phien_ban_ho_so' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Trường :attribute là bắt buộc.',
            'boolean' => 'Quyền chỉnh sửa phải là true hoặc false.',
            'integer' => 'Phiên bản phải là số nguyên.',
            'min' => 'Phiên bản không được âm.',
            'missing' => 'Không được gửi trường :attribute qua API này.',
        ];
    }
}
