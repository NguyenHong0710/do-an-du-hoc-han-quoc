<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NopTruongRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['ADMIN', 'STAFF'], true);
    }

    protected function prepareForValidation(): void
    {
        foreach (['ghi_chu_noi_bo', 'noi_dung_phan_hoi'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
        if (is_string($this->input('ma_chong_trung'))) {
            $this->merge(['ma_chong_trung' => strtolower($this->input('ma_chong_trung'))]);
        }
    }

    public function rules(): array
    {
        $rules = ['ma_ra_soat' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'], 'ghi_chu_noi_bo' => ['nullable', 'string', 'max:4000']];
        if ($this->route('lanNop') !== null) {
            $rules += ['phan_hoi' => ['required', Rule::in(['CHAP_NHAN', 'YEU_CAU_BO_SUNG', 'TU_CHOI'])],
                'phan_hoi_luc' => ['required', 'date_format:Y-m-d\TH:i:sP'], 'noi_dung_phan_hoi' => ['required', 'string', 'max:4000'],
                'yeu_cau_bo_sung_ids' => ['present', 'array', $this->input('phan_hoi') === 'CHAP_NHAN' ? 'size:0' : 'min:1', 'max:100'],
                'yeu_cau_bo_sung_ids.*' => ['required', 'integer', 'min:1', 'distinct']];
        } else {
            $rules += ['loai' => ['required', Rule::in(['LAN_DAU', 'BO_SUNG'])], 'nop_luc' => ['required', 'date_format:Y-m-d\TH:i:sP'],
                'xac_nhan_ngoai_lich' => ['sometimes', 'boolean'],
                'ma_chong_trung' => ['required', 'uuid'], 'xac_nhan_nop_thuc_te' => ['required', 'boolean', 'accepted']];
        }
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['missing'];
        }

        return $rules;
    }
}
