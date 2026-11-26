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
            'phan_loai_top' => ['nullable', 'integer', Rule::in([1,2,3])],
            'ten_truong' => [...$required, 'string', 'max:255'],
            'ten_tieng_han' => ['nullable', 'string', 'max:255'],
            'ten_tieng_anh' => ['nullable', 'string', 'max:255'],
            'hinh_anh' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'gioi_thieu' => ['nullable', 'string', 'max:100000'],
            'dia_chi' => ['nullable', 'string', 'max:5000'],
            'khu_vuc_id' => [...$required, 'integer', 'exists:khu_vuc,id'],
            'website' => ['nullable', 'url:http,https', 'max:2048'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
            'thong_tin_ky_tuc_xa' => ['nullable', 'string', 'max:16000'],
        ];
    }

    public function messages(): array
    {
        return [
            'phan_loai_top.in' => 'Chọn Top 1, Top 2, Top 3 hoặc chưa cập nhật.',
            'hinh_anh.image' => 'Tệp tải lên phải là ảnh.',
            'hinh_anh.mimes' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.',
            'hinh_anh.max' => 'Ảnh không được lớn hơn 4 MB.',
            'hinh_anh.dimensions' => 'Chiều rộng và chiều cao ảnh không được vượt quá 6000 px.',
            'hinh_anh.uploaded' => 'Không tải được ảnh. Hãy kiểm tra dung lượng và thử lại.',
            'required' => 'Trường :attribute là bắt buộc.',
            'string' => 'Trường :attribute phải là chuỗi.',
            'max' => 'Trường :attribute vượt giới hạn :max.',
            'integer' => 'Trường :attribute phải là số nguyên.',
            'unique' => 'Mã trường đã được sử dụng.',
            'exists' => 'Khu vực không tồn tại.',
            'in' => 'Trạng thái không hợp lệ.',
            'dia_chi.max' => 'Địa chỉ / Cơ sở không được vượt quá 5000 ký tự.',
        ];
    }
}
