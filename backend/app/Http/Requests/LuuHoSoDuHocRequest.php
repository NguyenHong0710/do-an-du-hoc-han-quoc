<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LuuHoSoDuHocRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $rules = [
            'ma_cap_nhat' => $creating ? ['missing'] : ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'hoc_sinh_id' => $creating ? ['required', 'integer', 'exists:hoc_sinh,id'] : ['missing'],
            'nhan_vien_id' => [...($creating ? [] : ['sometimes']), 'required', 'integer', 'exists:nhan_vien,id'],
            'ghi_chu' => ['nullable', 'string', 'max:16000'],
        ];
        // Reject every extra field instead of accepting client-supplied codes/dates/children.
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => 'Vui lòng chọn :attribute.', 'integer' => ':attribute không hợp lệ.',
            'exists' => ':attribute không tồn tại.', 'string' => ':attribute phải là chuỗi.',
            'max' => ':attribute tối đa :max ký tự.', 'missing' => 'Không được gửi trường :attribute qua API này.'];
    }

    public function attributes(): array
    {
        return ['hoc_sinh_id' => 'học sinh', 'nhan_vien_id' => 'nhân viên phụ trách', 'ghi_chu' => 'ghi chú'];
    }
}
