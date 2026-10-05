<?php

namespace App\Http\Requests;

use App\Models\NganhHoc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LuuNganhHocRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    protected function prepareForValidation(): void
    {
        foreach (['ma_nganh', 'ten_nganh'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'ma_nganh' ? mb_strtoupper($value, 'UTF-8') : $value]);
            }
        }
    }

    public function rules(): array
    {
        $industry = $this->isMethod('PUT') ? NganhHoc::findOrFail($this->route('id')) : null;
        $required = $industry ? ['sometimes', 'required'] : ['required'];

        return [
            'ma_nganh' => [...$required, 'string', 'max:30', Rule::unique('nganh_hoc', 'ma_nganh')->ignore($industry?->id)],
            'ten_nganh' => [...$required, 'string', 'max:150'],
            'mo_ta' => ['nullable', 'string', 'max:16000'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['HOAT_DONG', 'NGUNG_HOAT_DONG'])],
        ];
    }

    public function attributes(): array
    {
        return ['ma_nganh' => 'mã ngành học', 'ten_nganh' => 'tên ngành học', 'mo_ta' => 'mô tả', 'trang_thai' => 'trạng thái'];
    }

    public function messages(): array
    {
        return [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => ':attribute phải là chuỗi ký tự.',
            'max' => ':attribute không được vượt quá :max ký tự.',
            'ma_nganh.unique' => 'Mã ngành học đã được sử dụng.',
            'trang_thai.in' => 'Trạng thái phải là Hoạt động hoặc Ngừng hoạt động.',
        ];
    }
}
