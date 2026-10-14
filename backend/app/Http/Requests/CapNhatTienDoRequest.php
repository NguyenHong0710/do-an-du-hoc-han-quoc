<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CapNhatTienDoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['ADMIN', 'STAFF'], true);
    }

    public function rules(): array
    {
        $rules = [
            'phien_ban' => ['required', 'integer', 'min:0', 'max:2147483646'],
            'trang_thai' => ['required', Rule::in(['NOT_STARTED', 'PROCESSING', 'COMPLETED', 'NEEDS_SUPPLEMENT', 'NOT_APPLICABLE'])],
            'ngay_bat_dau' => ['present', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'ngay_hoan_thanh' => ['present', 'nullable', 'date_format:Y-m-d\TH:i:sP'],
            'ghi_chu' => ['present', 'nullable', 'string', 'max:4000'],
            'noi_dung_cong_khai' => ['present', 'nullable', 'string', 'max:4000'],
            'ly_do_khong_ap_dung' => ['present', 'nullable', 'string', 'max:4000'],
            'ly_do_thay_doi' => ['nullable', 'string', 'max:4000'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['missing' => 'Không được thay đổi :attribute qua cập nhật tiến độ.',
            'present' => 'Cần gửi đầy đủ trường :attribute; dùng null nếu chưa có thông tin.',
            'date_format' => 'Ngày thực tế phải có ngày, giờ và múi giờ hợp lệ.',
            'phien_ban.required' => 'Thiếu phiên bản tiến độ. Hãy tải lại trước khi cập nhật.'];
    }
}
