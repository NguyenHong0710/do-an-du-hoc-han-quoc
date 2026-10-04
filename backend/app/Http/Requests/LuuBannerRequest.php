<?php

namespace App\Http\Requests;

use App\Models\Banner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LuuBannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    public function rules(): array
    {
        $required = $this->isMethod('PUT') ? ['sometimes', 'required'] : ['required'];

        return [
            'tieu_de' => ['nullable', 'string', 'max:255'],
            'hinh_anh' => [$this->isMethod('PUT') ? 'sometimes' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'lien_ket' => ['nullable', 'url:http,https', 'max:2048'],
            'vi_tri' => [...$required, 'string', 'max:50', Rule::in([Banner::VI_TRI_TRANG_CHU])],
            'thu_tu' => ['sometimes', 'required', 'integer', 'between:0,65535'],
            'hien_thi_tu' => ['nullable', 'date_format:Y-m-d H:i:s', 'after_or_equal:1000-01-01'],
            'hien_thi_den' => ['nullable', 'date_format:Y-m-d H:i:s', 'after_or_equal:1000-01-01'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['HIEN', 'AN'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $banner = $this->isMethod('PUT') ? Banner::findOrFail($this->route('id')) : null;
            $state = array_replace($banner?->getAttributes() ?? [], $validator->validated());
            if (isset($state['hien_thi_tu'], $state['hien_thi_den']) && $state['hien_thi_tu'] > $state['hien_thi_den']) {
                $validator->errors()->add('hien_thi_den', 'Thời gian kết thúc không được trước thời gian bắt đầu.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'required' => 'Trường :attribute là bắt buộc.',
            'string' => 'Trường :attribute phải là chuỗi.',
            'max' => 'Trường :attribute vượt giới hạn cho phép.',
            'hinh_anh.required' => 'Vui lòng chọn ảnh Banner.',
            'hinh_anh.image' => 'Tệp tải lên phải là ảnh.',
            'hinh_anh.mimes' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.',
            'hinh_anh.max' => 'Ảnh không được lớn hơn 4 MB.',
            'hinh_anh.dimensions' => 'Chiều rộng và chiều cao ảnh không được vượt quá 6000 px.',
            'hinh_anh.uploaded' => 'Không tải được ảnh. Hãy kiểm tra dung lượng và thử lại.',
            'lien_ket.url' => 'Liên kết phải là địa chỉ HTTP hoặc HTTPS đầy đủ.',
            'vi_tri.in' => 'Vị trí Banner phải là TRANG_CHU.',
            'thu_tu.integer' => 'Thứ tự phải là số nguyên.',
            'thu_tu.between' => 'Thứ tự phải nằm trong khoảng 0 đến 65535.',
            'trang_thai.in' => 'Trạng thái phải là HIEN hoặc AN.',
            'date_format' => 'Thời gian phải có định dạng YYYY-MM-DD HH:mm:ss (UTC).',
            'after_or_equal' => 'Thời gian không được trước năm 1000.',
        ];
    }
}
