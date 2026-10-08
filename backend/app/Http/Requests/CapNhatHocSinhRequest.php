<?php

namespace App\Http\Requests;

use App\Models\HocSinh;
use Illuminate\Validation\Rule;

class CapNhatHocSinhRequest extends TaoHocSinhRequest
{
    public function rules(): array
    {
        $this->hocSinh = HocSinh::whereHas('nguoiDung', fn ($query) => $query->where('role', 'STUDENT'))
            ->findOrFail($this->route('id'));
        $rules = parent::rules();
        $rules['email'] = ['sometimes', 'bail', 'required', 'string', 'email:rfc', 'max:254',
            Rule::unique('nguoi_dung', 'email')->ignore($this->hocSinh->nguoi_dung_id),
        ];
        $rules['cccd'] = ['nullable', 'string', 'max:20', Rule::unique('hoc_sinh', 'cccd')->ignore($this->hocSinh->id)];
        $rules['password'] = ['missing'];
        $rules['password_confirmation'] = ['missing'];
        $rules['phien_ban_hien_tai'] = ['required', 'integer', 'min:0'];
        array_unshift($rules['ho_ten'], 'sometimes');

        return $rules;
    }

    public function after(): array
    {
        // Validate the merged study data only after the row/version is locked.
        return [];
    }
}
