<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class AnhNoiDungDichVu
{
    // Only standalone image lines in this small text format are interpreted.
    public const LINE = '~^!\[([^\]\r\n]{0,200})\]\((dich-vu/noi-dung/[a-zA-Z0-9]{40}\.(?:jpg|jpeg|png|webp)|tam-[a-f0-9]{32})\)$~u';

    public static function images(string $body): array
    {
        $images = [];
        foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
            if (preg_match(self::LINE, $line, $match)) $images[] = ['alt' => $match[1], 'path' => $match[2]];
        }
        return $images;
    }

    public static function validate(string $body, array $files, string $previous, int $coverBytes = 0): void
    {
        $fail = fn($message) => throw ValidationException::withMessages(['noi_dung' => $message]);
        foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
            if (preg_match('/^\s*!\[/', $line) && !preg_match(self::LINE, $line)) {
                $fail('Ảnh trong nội dung không hợp lệ. Hãy dùng nút Chèn ảnh và chọn tệp từ máy tính.');
            }
        }
        $images = self::images($body);
        if (count($images) > 12) $fail('Mỗi dịch vụ hỗ trợ tối đa 12 ảnh trong nội dung.');
        $old = array_column(self::images($previous), 'path');
        $pending = [];
        foreach ($images as $image) {
            $path = $image['path'];
            if (str_starts_with($path, 'tam-')) $pending[] = $path;
            elseif (!in_array($path, $old, true) || !Storage::disk('public')->exists($path)) {
                $fail('Ảnh không thuộc nội dung dịch vụ hoặc không còn tồn tại. Vui lòng chọn lại ảnh từ máy tính.');
            }
        }
        $pending = array_values(array_unique($pending)); sort($pending);
        $received = array_keys($files); sort($received);
        if ($pending !== $received) $fail('Chưa nhận đủ ảnh đã chọn. Vui lòng chọn lại ảnh; nội dung cũ chưa bị thay đổi.');
        $bytes = $coverBytes;
        foreach ($files as $file) $bytes += $file->getSize();
        if ($bytes > 12 * 1024 * 1024) $fail('Tổng ảnh mới trong mỗi lần lưu không được vượt quá 12 MB, gồm cả ảnh đại diện.');
    }

    public static function replacePending(string $body, array $paths): string
    {
        return preg_replace_callback('/[^\r\n]+/u', function ($match) use ($paths) {
            if (!preg_match(self::LINE, $match[0], $image) || !isset($paths[$image[2]])) return $match[0];
            return '!['.$image[1].']('.$paths[$image[2]].')';
        }, $body);
    }

    public static function urls(string $body): array
    {
        $urls = [];
        foreach (self::images($body) as $image) {
            if (!str_starts_with($image['path'], 'tam-')) $urls[$image['path']] = Storage::disk('public')->url($image['path']);
        }
        return $urls;
    }
}