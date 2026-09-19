<?php

namespace App\Http\Requests\Admin;

use App\Models\NhanVien;
use Illuminate\Validation\Rule;

class CapNhatNhanVienRequest extends TaoNhanVienRequest
{
    public function rules(): array
    {
        // Ignore IDs read from the database, never IDs supplied in the request body.
        $nhanVien = NhanVien::whereHas('nguoiDung', fn ($query) => $query->where('role', 'STAFF'))
            ->findOrFail($this->route('id'));
        $rules = parent::rules();
        $rules['email'] = ['sometimes', 'bail', 'required', 'string', 'email:rfc', 'max:254',
            Rule::unique('nguoi_dung', 'email')->ignore($nhanVien->nguoi_dung_id),
        ];
        $rules['ma_nhan_vien'] = ['sometimes', 'required', 'string', 'max:30',
            Rule::unique('nhan_vien', 'ma_nhan_vien')->ignore($nhanVien->id),
        ];
        array_unshift($rules['ho_ten'], 'sometimes');
        $rules['password'][1] = 'nullable';

        return $rules;
    }
}
