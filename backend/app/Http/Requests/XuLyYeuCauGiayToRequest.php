<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class XuLyYeuCauGiayToRequest extends XuLyGiayToRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['thao_tac'] = ['required', Rule::in(['CHON_PHIEN_BAN', 'XU_LY', 'DUYET', 'TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN', 'BAN_GIAY'])];
        if ($this->input('thao_tac') === 'CHON_PHIEN_BAN') {
            $rules['phien_ban_giay_to_id'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }
}
