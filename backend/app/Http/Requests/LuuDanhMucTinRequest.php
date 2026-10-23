<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LuuDanhMucTinRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->role === 'ADMIN'; }

    protected function prepareForValidation(): void
    {
        if ($this->has('duong_dan')) $this->merge(['duong_dan' => trim((string) $this->input('duong_dan'))]);
    }

    public function rules(): array
    {
        $required = $this->isMethod('PUT') ? ['sometimes', 'required'] : ['required'];
        return [
            'ten_danh_muc' => [...$required, 'string', 'max:150', Rule::unique('danh_muc_tin', 'ten_danh_muc')->ignore($this->route('id'))],
            'duong_dan' => [...$required, 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('danh_muc_tin', 'duong_dan')->ignore($this->route('id'))],
            'mo_ta' => ['nullable', 'string', 'max:16000'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['HOAT_DONG', 'NGUNG_HOAT_DONG'])],
        ];
    }

    public function messages(): array
    {
        return ['ten_danh_muc.unique' => 'Tên danh mục tin đã tồn tại.'];
    }
}
