<?php
namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class NoiDungTinTuc
{
    public const FORMAT = 'hp-news-v1';
    public const PATH = '~^tin-tuc/(?:noi-dung/)?[a-zA-Z0-9]{40,64}\.(?:jpg|jpeg|png|webp)$~D';

    public static function document(string $body): ?array
    {
        $doc = json_decode($body, true);
        return is_array($doc) && ($doc['format'] ?? '') === self::FORMAT ? $doc : null;
    }

    public static function excerpt(string $body): string
    {
        $walk = function (array $nodes) use (&$walk): string {
            $text = '';
            foreach ($nodes as $node) {
                $type = $node['type'] ?? '';
                if ($type === 'text') $text .= $node['text'];
                elseif ($type === 'br') $text .= ' ';
                elseif (isset($node['children'])) {
                    $text .= $walk($node['children']);
                    if (!in_array($type, ['strong','em','u','s','a'], true)) $text .= ' ';
                }
            }
            return $text;
        };
        $doc = self::document($body);
        $text = $doc ? $walk($doc['content']) : $body;
        return \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), 220);
    }

    public static function images(string $body): array
    {
        $images = [];
        $walk = function ($nodes) use (&$walk, &$images) {
            foreach ($nodes as $node) {
                if (($node['type'] ?? '') === 'image') $images[] = $node['path'] ?? '';
                if (isset($node['children'])) $walk($node['children']);
            }
        };
        $walk(self::document($body)['content'] ?? []);
        return array_values(array_unique($images));
    }

    public static function validate(string $body, array $files = [], string $previous = '', int $coverBytes = 0, bool $import = false): void
    {
        $fail = fn($message) => throw ValidationException::withMessages(['noi_dung' => $message]);
        $doc = self::document($body);
        if (!$doc) {
            if ($files || str_contains($body, '"hp-news-v1"')) $fail('Nội dung ảnh không hợp lệ.');
            return; // Legacy text is always rendered as text, never HTML.
        }
        if (!isset($doc['content']) || !is_array($doc['content']) || !array_is_list($doc['content'])) $fail('Cấu trúc nội dung không hợp lệ.');
        $count = 0; $imageCount = 0;
        $walk = function ($nodes, $depth = 0) use (&$walk, &$count, &$imageCount, $fail) {
            if ($depth > 20) $fail('Nội dung lồng quá nhiều cấp.');
            foreach ($nodes as $node) {
                if (!is_array($node) || ++$count > 15000) $fail('Nội dung quá phức tạp.');
                $type = $node['type'] ?? '';
                if ($type === 'text') {
                    if (!is_string($node['text'] ?? null)) $fail('Đoạn văn không hợp lệ.');
                } elseif ($type === 'image') {
                    if (++$imageCount > 100 || !is_string($node['path'] ?? null) || !(preg_match(self::PATH, $node['path']) || preg_match('/^tam-[a-f0-9]{32}$/D', $node['path']))) $fail('Ảnh phải được tải lên từ máy tính.');
                    foreach (['alt','caption'] as $field) if (isset($node[$field]) && (!is_string($node[$field]) || mb_strlen($node[$field]) > 1000)) $fail('Mô tả ảnh tối đa 1000 ký tự.');
                } elseif ($type === 'br') {
                    continue;
                } elseif (in_array($type, ['p','h1','h2','h3','h4','h5','h6','strong','em','u','s','ul','ol','li','blockquote','a','table','thead','tbody','tr','th','td'], true)) {
                    if (!is_array($node['children'] ?? null) || !array_is_list($node['children'])) $fail('Cấu trúc đoạn văn không hợp lệ.');
                    if ($type === 'a' && (!is_string($node['href'] ?? null) || !preg_match('~^https?://[^\s<>]+$~iD', $node['href']))) $fail('Liên kết không hợp lệ.');
                    $walk($node['children'], $depth + 1);
                } else $fail('Định dạng nội dung không được hỗ trợ.');
            }
        };
        $walk($doc['content']);
        $old = self::images($previous); $pending = [];
        foreach (self::images($body) as $path) {
            if (str_starts_with($path, 'tam-')) $pending[] = $path;
            elseif ((!$import && !in_array($path, $old, true)) || !Storage::disk('public')->exists($path)) $fail('Ảnh không thuộc bài viết hoặc không còn tồn tại.');
        }
        $keys = array_keys($files); sort($keys); sort($pending);
        if ($keys !== $pending) $fail('Chưa nhận đủ ảnh đã chọn. Vui lòng chọn lại ảnh.');
        foreach ($files as $file) $coverBytes += $file->getSize();
        if ($coverBytes > 12 * 1024 * 1024) $fail('Tổng ảnh mới mỗi lần lưu tối đa 12 MB.');
    }

    public static function replace(string $body, array $paths, string $previous = ''): string
    {
        $doc = self::document($body);
        if (!$doc) {
            $source = self::document($previous)['source'] ?? null;
            if (!$source) return $body;
            $doc = ['format'=>self::FORMAT, 'content'=>[['type'=>'p', 'children'=>[['type'=>'text', 'text'=>$body]]]]];
        }
        $walk = function (&$nodes) use (&$walk, $paths) {
            foreach ($nodes as &$node) {
                if (($node['type'] ?? '') === 'image' && isset($paths[$node['path']])) $node['path'] = $paths[$node['path']];
                if (isset($node['children'])) $walk($node['children']);
            }
        };
        $walk($doc['content']);
        // Source provenance cannot be forged or removed through the editor.
        $doc = ['format' => self::FORMAT, 'content' => $doc['content']];
        $source = self::document($previous)['source'] ?? null;
        if ($source) $doc['source'] = $source;
        return json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function urls(string $body): array
    {
        $urls = [];
        foreach (self::images($body) as $path) if (preg_match(self::PATH, $path)) $urls[$path] = Storage::disk('public')->url($path);
        return $urls;
    }
}
