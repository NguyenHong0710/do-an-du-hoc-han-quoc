<?php

namespace App\Support;

use App\Models\PhienBanGiayTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class FileGiayTo
{
    public const DISK = 'ho_so_private';

    // Caller authorizes the owner before IO and repeats authorization inside the DB transaction.
    public static function store(UploadedFile $upload, string $prefix, callable $commit): mixed
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath());
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][$mime];
        $path = $prefix.'/'.Str::uuid().'.'.$ext;
        $disk = Storage::disk(self::DISK);
        try {
            if ($disk->putFileAs($prefix, $upload, basename($path)) === false) {
                throw ValidationException::withMessages(['file' => 'Không lưu được file.']);
            }

            return $commit(['disk' => self::DISK, 'duong_dan_file' => $path,
                'ten_file_goc' => preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $upload->getClientOriginalName()))),
                'mime_type' => $mime, 'kich_thuoc' => filesize($upload->getRealPath()),
                'sha256' => hash_file('sha256', $upload->getRealPath()), 'trang_thai_duyet' => 'CHO_DUYET']);
        } catch (Throwable $exception) {
            try {
                if (! PhienBanGiayTo::where('disk', self::DISK)->where('duong_dan_file', $path)->exists()) {
                    $disk->delete($path);
                }
            } catch (Throwable $cleanupFailure) {
                report($cleanupFailure); // An uncertain commit must not delete a possibly referenced file.
            }
            throw $exception;
        }
    }

    public static function validPath(PhienBanGiayTo $version, string $prefix): bool
    {
        if ($version->mime_type === BoScan::MIME) return (bool) BoScan::files($version, $prefix);
        return $version->disk === self::DISK
            && preg_match('#^'.preg_quote($prefix, '#').'/[a-f0-9-]{36}\.(jpg|png|pdf)$#D', $version->duong_dan_file)
            && in_array($version->mime_type, ['image/jpeg', 'image/png', 'application/pdf'], true);
    }

    public static function stream(PhienBanGiayTo $version, string $prefix, bool $inline, ?int $index = null): StreamedResponse
    {
        if ($version->mime_type === BoScan::MIME) {
            $files=BoScan::files($version,$prefix);abort_unless($index!==null && isset($files[$index]),404);
            $part=new PhienBanGiayTo(['disk'=>self::DISK,...$files[$index],'so_phien_ban'=>$version->so_phien_ban]);
            abort_unless(RaSoatNopTruong::validFile($part,$prefix),404);
            return self::stream($part,$prefix,$inline);
        }
        abort_unless($index === null || $index === 0,404);
        abort_unless(self::validPath($version, $prefix), 404);
        try {
            $stream = Storage::disk(self::DISK)->readStream($version->duong_dan_file);
        } catch (Throwable $exception) {
            abort(404, 'Không tìm thấy file.');
        }
        abort_unless(is_resource($stream), 404);
        $disposition = HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $version->ten_file_goc,
            'giay-to-'.$version->so_phien_ban.'.'.pathinfo($version->duong_dan_file, PATHINFO_EXTENSION));

        return response()->stream(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, ['Content-Type' => $version->mime_type, 'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'X-Frame-Options' => 'SAMEORIGIN']);
    }
}
