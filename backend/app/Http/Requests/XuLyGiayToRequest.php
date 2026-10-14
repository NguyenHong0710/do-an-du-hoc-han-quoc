<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class XuLyGiayToRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['ADMIN', 'STAFF'], true);
    }

    public function rules(): array
    {
        $action = $this->input('thao_tac');
        $rules = [
            'phien_ban_cap_nhat' => ['required', 'integer', 'min:0'],
            'thao_tac' => ['required', Rule::in(['XU_LY', 'DUYET', 'TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN', 'BAN_GIAY'])],
            'phien_ban_giay_to_id' => in_array($action, ['XU_LY', 'DUYET', 'TU_CHOI'], true) ? ['required', 'integer', 'min:1'] : ['missing'],
            'noi_dung' => [in_array($action, ['TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN'], true) ? 'required' : 'nullable', 'string', 'max:4000'],
            'ghi_chu_noi_bo' => ['nullable', 'string', 'max:4000'],
            'trang_thai_ban_giay' => $action === 'BAN_GIAY' ? ['required', Rule::in(['CHUA_NHAN', 'DA_NHAN'])] : ['missing'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['missing'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => 'Vui lòng nhập :attribute.', 'missing' => 'Không được gửi trường :attribute qua thao tác này.'];
    }
}
