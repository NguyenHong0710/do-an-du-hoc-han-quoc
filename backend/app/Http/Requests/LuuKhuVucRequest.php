<?php

namespace App\Http\Requests;

use App\Models\KhuVuc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LuuKhuVucRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    protected function prepareForValidation(): void
    {
        foreach (['ma_khu_vuc', 'ten_khu_vuc'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'ma_khu_vuc' ? mb_strtoupper($value, 'UTF-8') : $value]);
            }
        }
    }

    public function rules(): array
    {
        $region = $this->isMethod('PUT') ? KhuVuc::findOrFail($this->route('id')) : null;
        $required = $region ? ['sometimes', 'required'] : ['required'];

        return [
            'ma_khu_vuc' => [...$required, 'string', 'max:30', Rule::unique('khu_vuc', 'ma_khu_vuc')->ignore($region?->id)],
            'ten_khu_vuc' => [...$required, 'string', 'max:150', Rule::unique('khu_vuc', 'ten_khu_vuc')->ignore($region?->id)],
            'trang_thai' => ['sometimes', 'required', Rule::in(['HOAT_DONG', 'NGUNG_HOAT_DONG'])],
        ];
    }

    public function attributes(): array
    {
        return ['ma_khu_vuc' => 'mã khu vực', 'ten_khu_vuc' => 'tên khu vực', 'trang_thai' => 'trạng thái'];
    }

    public function messages(): array
    {
        return [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => ':attribute phải là chuỗi ký tự.',
            'max' => ':attribute không được vượt quá :max ký tự.',
            'ma_khu_vuc.unique' => 'Mã khu vực đã được sử dụng.',
            'ten_khu_vuc.unique' => 'Tên khu vực đã được sử dụng.',
            'trang_thai.in' => 'Trạng thái phải là Hoạt động hoặc Ngừng hoạt động.',
        ];
    }
}
