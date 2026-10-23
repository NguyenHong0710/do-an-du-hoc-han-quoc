<?php

namespace App\Http\Requests;

use App\Models\NoiDungTrang;
use App\Support\CauTrucGioiThieu;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\Validation\ValidationException;

class LuuNoiDungTrangRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cau_truc'))) {
            $decoded = json_decode($this->input('cau_truc'), true);
            if (json_last_error() === JSON_ERROR_NONE) $this->merge(['cau_truc' => $decoded]);
        }
        if (is_string($this->input('anh_can_tai'))) {
            $decoded = json_decode($this->input('anh_can_tai'), true);
            if (json_last_error() === JSON_ERROR_NONE) $this->merge(['anh_can_tai' => $decoded]);
        }
        if ($this->has('ma_trang')) {
            $this->merge(['ma_trang' => strtoupper(trim((string) $this->input('ma_trang')))]);
        }
    }

    public function rules(): array
    {
        $page = $this->isMethod('PUT') ? ['sometimes', 'required'] : ['required'];
        $structured = is_array($this->input('cau_truc'));

        return [
            'ma_trang' => [...$page, 'string', 'max:30', Rule::in(['GIOI_THIEU', 'LIEN_HE']), Rule::unique('noi_dung_trang', 'ma_trang')->ignore($this->route('id'))],
            'tieu_de' => [...$page, 'string', 'max:255'],
            'tom_tat' => ['nullable', 'string', 'max:16000'],
            'noi_dung' => $structured ? ['sometimes', 'nullable', 'string', 'max:100000'] : [...$page, 'string', 'max:100000'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['CONG_KHAI', 'AN'])],
            'cau_truc' => ['sometimes', 'nullable', 'array'],
            'tep_anh' => ['sometimes', 'array'],
            'tep_anh.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'anh_can_tai' => ['sometimes', 'array', 'list'],
            'anh_can_tai.*' => ['string', 'distinct', 'regex:/^[a-zA-Z0-9_-]{1,80}$/'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $expected = $this->input('anh_can_tai', []);
            $received = array_keys($this->file('tep_anh', []));
            sort($expected); sort($received);
            if ($expected !== $received) {
                $validator->errors()->add('tep_anh', 'Máy chủ chưa nhận đủ ảnh. Hãy chọn ít ảnh mới hơn trong mỗi lần lưu; nội dung cũ chưa bị thay đổi.');
                return;
            }
            $existing = $this->isMethod('PUT') ? NoiDungTrang::findOrFail($this->route('id')) : null;
            $code = $existing?->ma_trang ?? $this->input('ma_trang');
            if ($code !== 'GIOI_THIEU' && ($this->exists('cau_truc') || $this->hasFile('tep_anh'))) {
                $validator->errors()->add('cau_truc', 'Bố cục và ảnh chỉ dành cho trang Giới thiệu.');
                return;
            }
            $structure = $this->exists('cau_truc') ? $this->input('cau_truc') : $existing?->cau_truc;
            $body = (string) ($this->exists('noi_dung') ? $this->input('noi_dung') : $existing?->noi_dung);
            if ($this->hasFile('tep_anh') && ! is_array($this->input('cau_truc'))) {
                $validator->errors()->add('tep_anh', 'Cần gửi cấu trúc cùng ảnh.');
                return;
            }
            if (is_array($structure)) {
                try { CauTrucGioiThieu::validate($structure, $this->file('tep_anh', []), $existing?->cau_truc, $body); }
                catch (ValidationException $error) {
                    foreach ($error->errors() as $key => $messages) foreach ($messages as $message) $validator->errors()->add($key, $message);
                }
            } elseif ($code === 'GIOI_THIEU' && trim($body) === '') {
                $validator->errors()->add('noi_dung', 'Vui lòng nhập nội dung trang.');
            }
        }];
    }
}
