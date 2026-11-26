<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Physical-copy types only; translation/notarization workflow is independent. */
class LoaiBanGiay
{
    public static function isRetired(string $type): bool
    {
        $code = preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($type)));
        return in_array($code, ['bandichthuat', 'dichthuat'], true);
    }

    public static function validate(string $type): void
    {
        if (self::isRetired($type)) {
            throw ValidationException::withMessages(['loai_ban' => 'Bản dịch thuật không phải loại bản giấy tiếp nhận. Sử dụng chức năng dịch thuật/công chứng riêng.']);
        }
    }
}
