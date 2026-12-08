<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class PasswordRecoveryRequest extends FormRequest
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
        $rules = ['email' => ['bail', 'required', 'string', 'email:rfc', 'max:254']];
        foreach (['id', 'nguoi_dung_id', 'nguoi_dung', 'role', 'trang_thai'] as $field) {
            $rules[$field] = ['missing'];
        }
        if ($this->route()->getActionMethod() === 'verify') {
            $rules['otp'] = ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/'];
        }
        if ($this->route()->getActionMethod() === 'reset') {
            $rules['reset_token'] = ['bail', 'required', 'string', 'regex:/\A[a-f0-9]{64}\z/'];
            $rules['password'] = ['bail', 'required', 'string', Password::min(8)->letters()->numbers(), 'confirmed',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Mật khẩu tối đa 72 byte và không chứa ký tự NUL.');
                    }
                },
            ];
            $rules['password_confirmation'] = ['required', 'string'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return ['email' => 'email', 'otp' => 'mã OTP', 'reset_token' => 'quyền đặt lại mật khẩu',
            'password' => 'mật khẩu mới', 'password_confirmation' => 'xác nhận mật khẩu'];
    }

    public function messages(): array
    {
        return ['required' => 'Vui lòng nhập :attribute.', 'string' => 'Trường :attribute không hợp lệ.',
            'email.email' => 'Email không hợp lệ.', 'email.max' => 'Email không được vượt quá 254 ký tự.',
            'otp.regex' => 'Mã OTP phải gồm 6 chữ số.', 'reset_token.regex' => 'Quyền đặt lại mật khẩu không hợp lệ.',
            'password.min' => 'Mật khẩu phải có ít nhất :min ký tự.', 'password.letters' => 'Mật khẩu phải có chữ cái.',
            'password.numbers' => 'Mật khẩu phải có chữ số.', 'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'missing' => 'Không được gửi trường :attribute.'];
    }
}
