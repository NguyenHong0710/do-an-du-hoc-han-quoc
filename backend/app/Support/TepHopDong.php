<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Uses the existing private disk; contract files are independent of the B03 checklist. */
class TepHopDong
{
    public static function store(array $uploads, string $prefix, array $allowed = ['pdf', 'jpg', 'png']): array
    {
        $files = [];
        try {
            if (array_sum(array_map(fn ($f) => $f->getSize(), $uploads)) > 20 * 1024 * 1024) {
                throw ValidationException::withMessages(['files' => 'Tổng dung lượng không quá 20 MB.']);
            }
            foreach ($uploads as $upload) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath());
                // Some fileinfo versions detect Office Open XML documents as ZIP archives.
                if (in_array($mime, ['application/zip', 'application/x-zip', 'application/x-zip-compressed'], true)
                    && in_array('docx', $allowed, true) && self::isDocx($upload->getRealPath())) {
                    $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
                }
                $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png',
                    'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx'][$mime] ?? null;
                if (! in_array($ext, $allowed, true)) {
                    throw ValidationException::withMessages(['files' => 'Định dạng file không hợp lệ. Chỉ nhận: '.implode(', ', $allowed).'.']);
                }
                $path = $prefix.'/'.Str::uuid().'.'.$ext;
                $meta = ['path' => $path, 'name' => preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $upload->getClientOriginalName()))),
                    'mime' => $mime, 'size' => $upload->getSize(), 'sha256' => hash_file('sha256', $upload->getRealPath())];
                $files[] = $meta;
                if (! Storage::disk(FileGiayTo::DISK)->putFileAs($prefix, $upload, basename($path))) {
                    throw ValidationException::withMessages(['files' => 'Không lưu được file hợp đồng.']);
                }
            }

            return $files;
        } catch (\Throwable $e) {
            self::discard($files);
            throw $e;
        }
    }

    private static function isDocx(string $path): bool
    {
        try {
            // Phar reads ZIP with the existing PHP runtime, without requiring ext-zip.
            $zip = new \PharData($path);
            if (! isset($zip['[Content_Types].xml'], $zip['word/document.xml']) || $zip['[Content_Types].xml']->getSize() > 65536) {
                return false;
            }
            $types = $zip['[Content_Types].xml']->getContent();

            return str_contains($types, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml');
        } catch (\UnexpectedValueException|\BadMethodCallException $exception) {
            return false;
        }
    }

    public static function discard(array $files): void
    {
        foreach ($files as $file) {
            Storage::disk(FileGiayTo::DISK)->delete($file['path']);
        }
    }

    public static function publicFiles(array $files): array
    {
        return array_map(fn ($f) => array_intersect_key($f, array_flip(['name', 'mime', 'size'])), $files);
    }

    public static function verify(array $files, string $prefix): void
    {
        foreach ($files as $meta) {
            QuyTrinhHopDong::ensure((bool) preg_match('#^'.preg_quote($prefix, '#').'/[a-f0-9-]{36}\.(pdf|doc|docx|jpg|png)$#D', $meta['path']), 'Đường dẫn file không hợp lệ.');
            $disk = Storage::disk(FileGiayTo::DISK);
            QuyTrinhHopDong::ensure($disk->exists($meta['path']), 'Thiếu file đã lưu. Không thể xác nhận hợp đồng.');
            $stream = $disk->readStream($meta['path']);
            QuyTrinhHopDong::ensure(is_resource($stream), 'Không đọc được file đã lưu.');
            try {
                $hash = hash_init('sha256');
                hash_update_stream($hash, $stream);
                QuyTrinhHopDong::ensure(hash_equals($meta['sha256'], hash_final($hash)), 'File không khớp bản đã lưu.');
            } finally {
                fclose($stream);
            }
        }
    }

    public static function download(array $meta, string $prefix)
    {
        abort_unless(preg_match('#^'.preg_quote($prefix, '#').'/[a-f0-9-]{36}\.(pdf|doc|docx|jpg|png)$#D', $meta['path']), 404);
        $disk = Storage::disk(FileGiayTo::DISK);
        abort_unless($disk->exists($meta['path']), 404);
        $stream = $disk->readStream($meta['path']);
        abort_unless(is_resource($stream), 404);
        // Validate the bytes that will be sent, not a second read of a mutable path.
        $hash = hash_init('sha256');
        hash_update_stream($hash, $stream);
        if (! hash_equals($meta['sha256'], hash_final($hash)) || ! rewind($stream)) {
            fclose($stream);
            abort(409, 'File không khớp bản đã lưu.');
        }

        return response()->stream(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, ['Content-Type' => $meta['mime'],
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $meta['name'], 'hop-dong.'.pathinfo($meta['path'], PATHINFO_EXTENSION)),
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }
}
