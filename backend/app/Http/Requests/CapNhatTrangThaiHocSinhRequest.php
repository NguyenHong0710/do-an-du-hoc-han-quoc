<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CapNhatTrangThaiHocSinhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    public function rules(): array
    {
        return [
            'trang_thai' => ['required', Rule::in(['HOAT_DONG', 'BI_KHOA'])],
            'id' => ['missing'],
            'role' => ['missing'],
            'nguoi_dung_id' => ['missing'],
            'nguoi_dung' => ['missing'],
            'password' => ['missing'],
            'password_confirmation' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'trang_thai.required' => 'Vui lòng chọn trạng thái tài khoản.',
            'trang_thai.in' => 'Trạng thái tài khoản phải là HOAT_DONG hoặc BI_KHOA.',
            'missing' => 'Không được gửi trường :attribute qua API này.',
        ];
    }
}
