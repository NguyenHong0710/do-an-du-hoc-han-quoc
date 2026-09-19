<?php

namespace App\Http\Requests;

use App\Models\Truong;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LuuTruongRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    public function rules(): array
    {
        $truong = $this->isMethod('PUT') ? Truong::findOrFail($this->route('id')) : null;
        $required = $truong ? ['sometimes', 'required'] : ['required'];

        return [
            'ma_truong' => [...$required, 'string', 'max:30', Rule::unique('truong', 'ma_truong')->ignore($truong?->id)],
            'ten_truong' => [...$required, 'string', 'max:255'],
            'ten_tieng_han' => ['nullable', 'string', 'max:255'],
            'hinh_anh' => ['nullable', 'string', 'max:255'],
            'gioi_thieu' => ['nullable', 'string', 'max:100000'],
            'dia_chi' => ['nullable', 'string', 'max:255'],
            'khu_vuc_id' => [...$required, 'integer', 'exists:khu_vuc,id'],
            'website' => ['nullable', 'url:http,https', 'max:2048'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
            'thong_tin_ky_tuc_xa' => ['nullable', 'string', 'max:16000'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Trường :attribute là bắt buộc.',
            'string' => 'Trường :attribute phải là chuỗi.',
            'max' => 'Trường :attribute vượt giới hạn :max.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'unique' => 'Mã trường đã được sử dụng.',
            'exists' => 'Khu vực không tồn tại.',
            'in' => 'Trạng thái không hợp lệ.',
            'url' => 'Website phải là URL HTTP hoặc HTTPS hợp lệ.',
        ];
    }
}
