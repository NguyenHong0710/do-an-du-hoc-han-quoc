<?php

namespace App\Support\HpAi;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class Conversation
{
    public static function read(?string $token): array
    {
        if (!$token) return [];
        try {
            $data = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
            if (($data['v'] ?? null) !== 1 || ($data['expires'] ?? 0) < time()) throw new \RuntimeException();
            return $data;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['context' => 'Phiên trò chuyện đã hết hạn. Hãy bắt đầu cuộc trò chuyện mới.']);
        }
    }

    public static function seal(array $data): string
    {
        // Only extracted criteria and public school IDs; never raw chat or contact details.
        return Crypt::encryptString(json_encode(array_merge($data, ['v' => 1, 'expires' => time() + 3600]), JSON_THROW_ON_ERROR));
    }
}
