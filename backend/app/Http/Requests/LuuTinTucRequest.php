<?php

namespace App\Http\Requests;

use App\Models\DanhMucTin;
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
            'danh_muc_tin_id' => [...$required, 'integer', 'exists:danh_muc_tin,id'],
            'tieu_de' => [...$required, 'string', 'max:255'],
            'duong_dan' => [...$required, 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('tin_tuc', 'duong_dan')->ignore($this->route('id'))],
            'tom_tat' => ['nullable', 'string', 'max:16000'],
            'noi_dung' => [...$required, 'string', 'max:200000'],
            'anh_dai_dien' => ['nullable', 'string', 'max:255'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
            'xuat_ban_luc' => ['nullable', 'date_format:Y-m-d H:i:s'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $existing = $this->isMethod('PUT') ? TinTuc::findOrFail($this->route('id')) : null;
            $state = array_replace($existing?->getAttributes() ?? [], $validator->validated());
            if (($state['trang_thai'] ?? null) === 'CONG_KHAI' && empty($state['xuat_ban_luc'])) {
                $validator->errors()->add('xuat_ban_luc', 'Bài viết công khai phải có thời điểm xuất bản.');
            }
            if (($state['trang_thai'] ?? null) === 'CONG_KHAI' && ! DanhMucTin::whereKey($state['danh_muc_tin_id'] ?? 0)->where('trang_thai', 'HOAT_DONG')->exists()) {
                $validator->errors()->add('danh_muc_tin_id', 'Bài viết công khai phải thuộc danh mục đang hoạt động.');
            }
        }];
    }
}
