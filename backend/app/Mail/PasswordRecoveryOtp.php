<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class PasswordRecoveryOtp extends Mailable
{
    // Never serialize an OTP into a queue.
    public function __construct(public readonly string $otp) {}

    public function build(): static
    {
        return $this->subject('HP — Mã xác minh đặt lại mật khẩu')
            ->text('emails.password-recovery-otp', ['otp' => $this->otp]);
    }
}
