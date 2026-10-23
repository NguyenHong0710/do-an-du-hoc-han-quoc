<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LuuDichVuRequest extends FormRequest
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
            'ten_dich_vu' => [...$required, 'string', 'max:255'],
            'duong_dan' => [...$required, 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('dich_vu', 'duong_dan')->ignore($this->route('id'))],
            'tom_tat' => ['nullable', 'string', 'max:16000'],
            'noi_dung' => [...$required, 'string', 'max:100000'],
            'hinh_anh' => ['nullable', 'string', 'max:255'],
            'thu_tu' => ['sometimes', 'required', 'integer', 'between:0,65535'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
        ];
    }
}
