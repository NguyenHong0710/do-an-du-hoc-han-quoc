<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LuuDichVuRequest extends FormRequest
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
            'ten_dich_vu' => [...$required, 'string', 'max:255'],
            'duong_dan' => [...$required, 'string', 'max:191', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('dich_vu', 'duong_dan')->ignore($this->route('id'))],
            'tom_tat' => ['nullable', 'string', 'max:16000'],
            'noi_dung' => [...$required, 'string', 'max:100000'],
            'hinh_anh' => ['sometimes', 'nullable', Rule::prohibitedIf(fn () => $this->boolean('xoa_anh')), 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'xoa_anh' => ['sometimes', 'boolean'],
            'tep_anh' => ['sometimes', 'array', 'max:12'],
            'tep_anh.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'thu_tu' => ['sometimes', 'required', 'integer', 'between:0,65535'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
        ];
    }
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator) {
            if ($validator->errors()->isNotEmpty()) return;
            if (!$this->has('noi_dung') && !$this->hasFile('tep_anh')) return;
            $previous = $this->isMethod('PUT') ? \App\Models\DichVu::findOrFail($this->route('id'))?->noi_dung : '';
            try {
                \App\Support\AnhNoiDungDichVu::validate((string)$this->input('noi_dung', $previous), $this->file('tep_anh', []), (string)$previous, $this->file('hinh_anh')?->getSize() ?? 0);
            } catch (\Illuminate\Validation\ValidationException $error) {
                foreach ($error->errors() as $key => $messages) foreach ($messages as $message) $validator->errors()->add($key, $message);
            }
        }];
    }

    public function messages(): array
    {
        return [
            'tep_anh.max' => 'Mỗi lần lưu chỉ được tải tối đa 12 ảnh nội dung.',
            'tep_anh.*.image' => 'Tệp chèn phải là ảnh thật JPG, PNG hoặc WebP.',
            'tep_anh.*.mimes' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.',
            'tep_anh.*.extensions' => 'Đuôi tệp phải là JPG, PNG hoặc WebP.',
            'tep_anh.*.max' => 'Mỗi ảnh nội dung không được vượt quá 4 MB.',
            'tep_anh.*.dimensions' => 'Mỗi chiều ảnh không được vượt quá 6000 px.',
            'tep_anh.*.uploaded' => 'Không tải được ảnh. Vui lòng kiểm tra dung lượng.',
            'hinh_anh.image' => 'Tệp tải lên phải là ảnh.',
            'hinh_anh.mimes' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.',
            'hinh_anh.max' => 'Ảnh không được lớn hơn 4 MB.',
            'hinh_anh.dimensions' => 'Mỗi chiều ảnh không được vượt quá 6000 px.',
            'hinh_anh.uploaded' => 'Không tải được ảnh. Vui lòng kiểm tra dung lượng.',
            'hinh_anh.prohibited' => 'Chỉ chọn thay ảnh hoặc gỡ ảnh trong một lần lưu.',
        ];
    }
}
