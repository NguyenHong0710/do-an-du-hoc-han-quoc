<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CauTrucGioiThieu
{
    /** Only image-bearing nodes are visited. Node IDs remain stable during reordering. */
    public static function images(array $structure, callable $map): array
    {
        $structure['mo_dau']['anh'] = $map($structure['mo_dau']['anh'] ?? null, 'mo_dau');
        foreach ($structure['cac_khoi'] as &$block) {
            if ($block['loai'] === 'anh_noi_dung') {
                $block['anh'] = $map($block['anh'] ?? null, $block['id']);
            }
            if ($block['loai'] === 'luoi_the') {
                foreach ($block['cac_the'] as &$card) {
                    $card['anh'] = $map($card['anh'] ?? null, $card['id']);
                }
                unset($card);
            }
        }
        unset($block);

        return $structure;
    }

    public static function validate(array $structure, array $files, ?array $old, string $body): void
    {
        $rules = [
            'phien_ban' => ['required', 'integer', 'in:1'],
            'mo_dau' => ['required', 'array:anh'],
            'cac_khoi' => ['present', 'array', 'list'],
            'cac_khoi.*' => ['array:id,loai,tieu_de,noi_dung,hien,vi_tri_anh,anh,cac_the'],
            'cac_khoi.*.id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{1,80}$/'],
            'cac_khoi.*.loai' => ['required', 'in:anh_noi_dung,luoi_the,van_ban'],
            'cac_khoi.*.tieu_de' => ['nullable', 'string', 'max:255'],
            'cac_khoi.*.noi_dung' => ['nullable', 'string', 'max:100000'],
            'cac_khoi.*.hien' => ['required', 'boolean'],
            'cac_khoi.*.vi_tri_anh' => ['sometimes', 'in:trai,phai'],
            'cac_khoi.*.cac_the' => ['sometimes', 'array', 'list'],
            'cac_khoi.*.cac_the.*' => ['array:id,tieu_de,noi_dung,anh'],
            'cac_khoi.*.cac_the.*.id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{1,80}$/'],
            'cac_khoi.*.cac_the.*.tieu_de' => ['nullable', 'string', 'max:255'],
            'cac_khoi.*.cac_the.*.noi_dung' => ['nullable', 'string', 'max:100000'],
        ];
        foreach (['mo_dau.anh', 'cac_khoi.*.anh', 'cac_khoi.*.cac_the.*.anh'] as $key) {
            $rules[$key] = ['nullable', 'array:duong_dan,mo_ta,chu_thich,hien_thi'];
            $rules[$key.'.duong_dan'] = ['nullable', 'string', 'max:255'];
            $rules[$key.'.mo_ta'] = ['nullable', 'string', 'max:500'];
            $rules[$key.'.chu_thich'] = ['nullable', 'string', 'max:2000'];
            $rules[$key.'.hien_thi'] = ['sometimes', 'in:cover,contain'];
        }
        $validator = Validator::make($structure, $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->messages())->mapWithKeys(fn ($messages, $key) => ['cau_truc.'.$key => $messages])->all());
        }
        if (array_diff(array_keys($structure), ['phien_ban', 'mo_dau', 'cac_khoi'])) {
            throw ValidationException::withMessages(['cau_truc' => 'Cấu trúc có trường không được hỗ trợ.']);
        }
        $oldImages = [];
        if ($old) self::images($old, function ($image, $id) use (&$oldImages) { $oldImages[$id] = $image['duong_dan'] ?? null; return $image; });
        $ids = ['mo_dau'];
        $imageIds = ['mo_dau'];
        $hasContent = trim($body) !== '';
        $hasNodeContent = fn ($node) => trim($node['tieu_de'] ?? '') !== '' || trim($node['noi_dung'] ?? '') !== ''
            || ! empty($node['anh']['duong_dan']) || isset($files[$node['id'] ?? 'mo_dau']);
        foreach ($structure['cac_khoi'] as $index => $block) {
            $ids[] = $block['id'];
            $content = $hasNodeContent($block);
            if ($block['loai'] === 'anh_noi_dung') $imageIds[] = $block['id'];
            if ($block['loai'] !== 'anh_noi_dung' && ! empty($block['anh'])) {
                throw ValidationException::withMessages(["cau_truc.cac_khoi.$index.anh" => 'Kiểu khối này không có ảnh riêng.']);
            }
            if ($block['loai'] !== 'luoi_the' && ! empty($block['cac_the'])) {
                throw ValidationException::withMessages(["cau_truc.cac_khoi.$index.cac_the" => 'Chỉ lưới thẻ mới có danh sách thẻ.']);
            }
            if ($block['loai'] === 'luoi_the') {
                if (! isset($block['cac_the'])) throw ValidationException::withMessages(["cau_truc.cac_khoi.$index.cac_the" => 'Thiếu danh sách thẻ.']);
                foreach ($block['cac_the'] as $cardIndex => $card) {
                    $ids[] = $card['id'];
                    $imageIds[] = $card['id'];
                    $cardContent = $hasNodeContent($card);
                    if ($block['hien'] && ! $cardContent) throw ValidationException::withMessages(["cau_truc.cac_khoi.$index.cac_the.$cardIndex" => 'Thẻ cần có chữ hoặc ảnh.']);
                    $content = $content || $cardContent;
                }
            }
            if ($block['hien'] && ! $content) throw ValidationException::withMessages(["cau_truc.cac_khoi.$index" => 'Khối đang hiện cần có chữ hoặc ảnh.']);
            $hasContent = $hasContent || ($block['hien'] && $content);
        }
        if (count($ids) !== count(array_unique($ids))) throw ValidationException::withMessages(['cau_truc' => 'Mã khối và thẻ phải khác nhau.']);
        if (array_diff(array_keys($files), $imageIds)) throw ValidationException::withMessages(['tep_anh' => 'Ảnh không thuộc vị trí nào trong trang.']);
        self::images($structure, function ($image, $id) use ($oldImages, $files) {
            $path = $image['duong_dan'] ?? null;
            if ($path && ($path !== ($oldImages[$id] ?? null) || ! str_starts_with($path, 'noi-dung/gioi-thieu/'))) {
                throw ValidationException::withMessages(['cau_truc' => 'Ảnh giữ lại phải thuộc đúng vị trí của trang này.']);
            }
            if (($path || isset($files[$id])) && trim($image['mo_ta'] ?? '') === '') {
                throw ValidationException::withMessages(['cau_truc' => 'Vui lòng nhập mô tả cho mỗi ảnh (vị trí '.$id.').']);
            }
            return $image;
        });
        $hasContent = $hasContent || ! empty($structure['mo_dau']['anh']['duong_dan']) || isset($files['mo_dau']);
        if (! $hasContent) throw ValidationException::withMessages(['noi_dung' => 'Trang cần có nội dung văn bản hoặc một ảnh/khối đang hiển thị.']);
    }

    public static function forResponse(?array $structure, bool $public): ?array
    {
        if (! $structure) return null;
        if ($public) $structure['cac_khoi'] = array_values(array_filter($structure['cac_khoi'], fn ($block) => $block['hien']));
        return self::images($structure, fn ($image) => $image ? [...$image, 'url' => ! empty($image['duong_dan']) ? Storage::disk('public')->url($image['duong_dan']) : null] : null);
    }
}
