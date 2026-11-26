<?php

namespace App\Http\Requests;

use App\Support\QuyTrinhTruong;

class TaiTaiLieuTruongRequest extends TaiGiayToRequest
{
    public function rules(): array
    {
        $rules = QuyTrinhTruong::rules();
        $rules['file'] = ['required','file','max:10240'];
        $rules['su_kien'] = ['required','in:INVOICE,CHUNG_TU_HOC_PHI,THU_MOI'];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) $rules[$key] = ['missing'];
        return $rules;
    }
}
