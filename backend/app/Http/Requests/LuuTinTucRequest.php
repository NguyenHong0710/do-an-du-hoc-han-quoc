<?php

namespace App\Http\Requests;

use App\Models\TinTuc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LuuTinTucRequest extends FormRequest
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
            'danh_muc_tin_id' => ['sometimes', 'required', 'integer', 'exists:danh_muc_tin,id'],
            'tieu_de' => [...$required, 'string', 'max:255'],
            'duong_dan' => ['sometimes', 'required', 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('tin_tuc', 'duong_dan')->ignore($this->route('id'))],
            'tom_tat' => ['nullable', 'string', 'max:16000'],
            'noi_dung' => [...$required, 'string', 'max:200000'],
            'anh_dai_dien' => ['nullable', 'string', 'max:255'],
            'tep_dai_dien' => ['sometimes', 'nullable', Rule::prohibitedIf(fn () => $this->boolean('xoa_anh')), 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'xoa_anh' => ['sometimes', 'boolean'],
            'tep_anh' => ['sometimes', 'array', 'max:19'],
            'tep_anh.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
            'xuat_ban_luc' => ['nullable', 'date_format:Y-m-d H:i:s'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $existing = $this->isMethod('PUT') ? TinTuc::findOrFail($this->route('id')) : null;
            if ($this->filled('anh_dai_dien') && $this->input('anh_dai_dien') !== $existing?->anh_dai_dien) {
                $validator->errors()->add('anh_dai_dien', 'Hãy tải ảnh đại diện từ máy tính.');
            }
            try {
                \App\Support\NoiDungTinTuc::validate((string)$this->input('noi_dung', $existing?->noi_dung ?? ''), $this->file('tep_anh', []), (string)($existing?->noi_dung ?? ''), $this->file('tep_dai_dien')?->getSize() ?? 0);
            } catch (\Illuminate\Validation\ValidationException $error) {
                foreach ($error->errors() as $key => $messages) foreach ($messages as $message) $validator->errors()->add($key, $message);
            }
        }];
    }
}
