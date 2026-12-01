<?php

namespace App\Support;

use App\Models\PhienBanGiayTo;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RaSoatNopTruong
{
    public static function validFile(PhienBanGiayTo $version, string $prefix): bool
    {
        if ($version->mime_type === BoScan::MIME) return (bool) BoScan::files($version,$prefix,true);
        if (! FileGiayTo::validPath($version, $prefix) || $version->kich_thuoc < 1 || $version->kich_thuoc > 10485760) {
            return false;
        }
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][$version->mime_type];
        if (pathinfo($version->duong_dan_file, PATHINFO_EXTENSION) !== $extension) {
            return false;
        }
        $stream = null;
        try {
            $stream = Storage::disk(FileGiayTo::DISK)->readStream($version->duong_dan_file);
            if (! is_resource($stream)) {
                return false;
            }
            $bytes = stream_get_contents($stream, 10485761);
            if ($bytes === false || strlen($bytes) !== (int) $version->kich_thuoc || ! hash_equals($version->sha256, hash('sha256', $bytes)) || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $version->mime_type) {
                return false;
            }
            if ($version->mime_type === 'application/pdf') {
                return (bool) preg_match('/^%PDF-\d\.\d/', $bytes);
            }
            $size = @getimagesizefromstring($bytes);

            return $size && $size[0] <= 6000 && $size[1] <= 6000 && $size[0] * $size[1] <= 24000000;
        } catch (Throwable $exception) {
            return false;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
