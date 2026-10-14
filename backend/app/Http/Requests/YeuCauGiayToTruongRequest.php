<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class YeuCauGiayToTruongRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['ADMIN', 'STAFF'], true);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('ma_yeu_cau'))) {
            $this->merge(['ma_yeu_cau' => strtoupper(trim($this->input('ma_yeu_cau')))]);
        }
    }

    public function rules(): array
    {
        $rules = ['ma_yeu_cau' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/D'],
            'ten_yeu_cau' => ['required', 'string', 'max:255'], 'mo_ta' => ['nullable', 'string', 'max:4000'],
            'yeu_cau_ban_giay' => ['required', 'boolean'], 'ghi_chu_noi_bo' => ['nullable', 'string', 'max:4000'],
            'noi_dung' => ['nullable', 'string', 'max:4000']];
        if ($this->isMethod('POST')) {
            $rules['nguon_tai_lieu'] = ['required', Rule::in(['CHUNG', 'RIENG'])];
            $rules['loai_giay_to_id'] = $this->input('nguon_tai_lieu') === 'CHUNG' ? ['required', 'integer', 'min:1'] : ['missing'];
        } else {
            $rules['phien_ban_cap_nhat'] = ['required', 'integer', 'min:0'];
        }
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['missing'];
        }

        return $rules;
    }
}
