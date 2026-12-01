<?php
namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class Buoc03GiayToRequest extends FormRequest
{
    public function authorize(): bool { return in_array($this->user()?->role, ['ADMIN','STAFF'], true); }
    public function rules(): array
    {
        $receipt = $this->input('thao_tac') === 'NHAN_BAN';
        $rules = ['phien_ban_cap_nhat'=>['required','integer','min:0'],
            'thao_tac'=>['required',Rule::in(['NHAN_BAN','DICH_THUAT','CONG_CHUNG','DICH_CONG_CHUNG'])],
            'noi_dung'=>['required','string','max:4000'], 'ghi_chu_noi_bo'=>['nullable','string','max:4000'],
            'so_ban_da_nhan'=>$receipt ? ['required','integer','min:0','max:10000'] : ['missing'],
            'ban_giay_hop_le'=>$receipt ? ['sometimes','boolean','accepted'] : ['missing'],
            'trang_thai'=>$receipt ? ['missing'] : ['required',Rule::in(['NOT_STARTED','PROCESSING','COMPLETED'])]];
        foreach(array_diff(array_keys($this->all()),array_keys($rules)) as $key)$rules[$key]=['missing'];
        return $rules;
    }
}
