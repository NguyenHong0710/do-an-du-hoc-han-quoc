<?php

namespace App\Http\Requests;

use App\Models\HocSinh;
use App\Support\QuyTacHoSoHocSinh;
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
        // Student declarations are owned by the student; Admin manages the account only.
        foreach (array_keys(QuyTacHoSoHocSinh::rules()) as $field) {
            $rules[$field] = ['missing'];
        }
        $rules['password'] = ['missing'];
        $rules['password_confirmation'] = ['missing'];
        $rules['phien_ban_hien_tai'] = ['required', 'integer', 'min:0'];

        return $rules;
    }

    public function after(): array
    {
        // Account updates do not validate or mutate the student's declarations.
        return [];
    }
}
