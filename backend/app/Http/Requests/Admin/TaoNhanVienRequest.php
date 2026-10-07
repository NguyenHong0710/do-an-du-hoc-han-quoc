<?php

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TaoNhanVienRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'ADMIN';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'email:rfc', 'max:254', Rule::unique('nguoi_dung', 'email')],
            'password' => ['bail', 'required', 'string', ...($this->isMethod('POST') ? ['confirmed'] : []), Password::min(8)->letters()->numbers(),
                function (string $attribute, mixed $value, Closure $fail) {
                    // Bcrypt accepts at most 72 bytes and cannot hash NUL bytes.
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Mật khẩu tối đa 72 byte và không chứa ký tự NUL.');
                    }
                },
            ],
            ...($this->isMethod('POST') ? ['password_confirmation' => ['required', 'string']] : []),
            'ho_ten' => ['required', 'string', 'max:255'],
            'ma_nhan_vien' => ['required', 'string', 'max:30', Rule::unique('nhan_vien', 'ma_nhan_vien')],
            'so_dien_thoai' => ['nullable', 'string', 'max:20'],
            'ngay_vao_lam' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'trang_thai' => ['sometimes', 'required', Rule::in(['DANG_LAM', 'NGHI_LAM'])],
            'ghi_chu' => ['nullable', 'string', 'max:16000'],
            'role' => ['missing'],
            'nguoi_dung_id' => ['missing'],
            'nguoi_dung' => ['missing'],
            'id' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Trường :attribute là bắt buộc.',
            'string' => 'Trường :attribute phải là chuỗi ký tự.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email đã được sử dụng.',
            'ma_nhan_vien.unique' => 'Mã nhân viên đã được sử dụng.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password_confirmation.required' => 'Vui lòng xác nhận mật khẩu.',
            'password.letters' => 'Mật khẩu phải có ít nhất một chữ cái.',
            'password.numbers' => 'Mật khẩu phải có ít nhất một chữ số.',
            'max' => 'Trường :attribute vượt quá độ dài cho phép (:max ký tự).',
            'in' => 'Giá trị :attribute không hợp lệ.',
            'missing' => 'Không được gửi trường :attribute qua API này.',
            'date_format' => 'Ngày vào làm phải hợp lệ và có định dạng YYYY-MM-DD.',
            'after_or_equal' => 'Ngày vào làm không được trước 1000-01-01.',
        ];
    }
}
