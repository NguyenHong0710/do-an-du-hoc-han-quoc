<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CapNhatTrangThaiHoSoDuHocRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    public function rules(): array
    {
        $states = ['DANG_XU_LY', 'TAM_DUNG', 'DA_DONG', 'DA_HUY'];
        $rules = ['trang_thai' => ['required', Rule::in($states)],
            'trang_thai_hien_tai' => ['required', Rule::in($states)],
            'ly_do' => ['nullable', 'string', 'max:4000']];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => 'Trường :attribute là bắt buộc.', 'in' => 'Trạng thái không hợp lệ.',
            'string' => 'Lý do phải là chuỗi.', 'max' => 'Lý do tối đa :max ký tự.',
            'missing' => 'Không được gửi trường :attribute qua API này.'];
    }
}
