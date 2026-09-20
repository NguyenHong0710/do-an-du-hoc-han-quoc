<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class DangKyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
            'ho_ten' => ['bail', 'required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email:rfc', 'max:254', Rule::unique('nguoi_dung', 'email')],
            // Match the existing student schema and API; phone is optional.
            'so_dien_thoai' => ['nullable', 'string', 'max:20'],
            'password' => ['bail', 'required', 'string', Password::min(8)->letters()->numbers(), 'confirmed',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Mật khẩu tối đa 72 byte và không chứa ký tự NUL.');
                    }
                },
            ],
            'password_confirmation' => ['required', 'string'],
            'role' => ['missing'],
            'trang_thai' => ['missing'],
            'nguoi_dung_id' => ['missing'],
            'nguoi_dung' => ['missing'],
            'id' => ['missing'],
        ];
    }

    public function attributes(): array
    {
        return [
            'ho_ten' => 'họ và tên', 'email' => 'email', 'so_dien_thoai' => 'số điện thoại',
            'password' => 'mật khẩu', 'password_confirmation' => 'xác nhận mật khẩu',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => 'Trường :attribute phải là chuỗi ký tự.',
            'max' => 'Trường :attribute không được vượt quá :max ký tự.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email đã được sử dụng.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.',
            'password.letters' => 'Mật khẩu phải có chữ cái.',
            'password.numbers' => 'Mật khẩu phải có chữ số.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'missing' => 'Không được gửi trường :attribute khi đăng ký.',
        ];
    }
}
