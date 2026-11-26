<?php

namespace App\Support;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One dossier lock and transaction for the entire batch; existing writers enforce each row. */
class XuLyLoGiayTo
{
    public static function review(NguoiDung $user, string $hoSo, array $items): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        self::write($user, $hoSo, $items, function ($file, $docs) use ($user, $hoSo, $items) {
            $messages = []; $anchor = null;
            foreach ($items as $index => $item) {
                $doc = self::row($index, $docs[$item['id']], fn () => XuLyGiayTo::act($user, $hoSo, (string) $item['id'], $item, false));
                $event = $doc->lichSu()->latest('id')->firstOrFail();
                $anchor ??= [$doc, $event];
                $messages[] = $doc->loaiGiayTo->ten_loai.': '.($event->noi_dung_cong_khai ?: ($item['thao_tac'] === 'DUYET' ? 'File hợp lệ.' : $item['noi_dung']));
            }
            ThongBaoGiayTo::publish($file, $anchor[0], $anchor[1], $user, implode("\n", $messages));
        });
    }

    public static function receive(NguoiDung $user, string $hoSo, array $items): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        self::write($user, $hoSo, $items, function ($file, $docs) use ($user, $hoSo, $items) {
            foreach ($items as $index => $item) self::row($index, $docs[$item['id']], fn () => XuLyBuoc03GiayTo::update($user, $hoSo, (string) $item['id'], [
                ...$item, 'thao_tac' => 'NHAN_BAN', 'so_ban_da_nhan' => array_sum(array_column($item['ban_giay'], 'so_da_nhan')),
                'noi_dung' => $item['noi_dung'] ?? 'HP đã kiểm tra và ghi nhận số bản giấy thực nhận.',
            ]));
        });
    }

    public static function upload(NguoiDung $user, string $hoSo, array $items): void
    {
        // Check every row before saving bytes, and repeat under locks at commit time.
        self::write($user, $hoSo, $items, function ($file, $docs) use ($items) {
            foreach ($items as $item) if ($docs[$item['id']]->duong_dan_file !== null) QuyenDangKyTruong::loi('Giấy tờ có file cũ cần rà soát trước khi tải lên.');
        });
        $metadata = [];
        $store = function (int $index) use (&$store, &$metadata, $items, $user, $hoSo) {
            if ($index < count($items)) {
                $item = $items[$index];
                return BoScan::store($item['files'], 'giay-to/'.$item['id'], function ($value) use (&$store, &$metadata, $index) {
                    $metadata[$index] = $value;
                    return $store($index + 1);
                });
            }
            // A rollback completes before unwinding the nested stores, allowing each
            // store to remove only its own uncommitted files. Existing files stay intact.
            self::write($user, $hoSo, $items, function ($file, $docs) use ($user, $hoSo, $items, &$metadata) {
                $anchor = null; $names = [];
                foreach ($items as $index => $item) {
                    $doc = self::row($index, $docs[$item['id']], fn () => XuLyGiayTo::saveUpload($user, $hoSo, (string) $item['id'], $item, $metadata[$index], false));
                    $anchor ??= [$doc, $doc->lichSu()->latest('id')->firstOrFail()];
                    $names[] = $doc->loaiGiayTo->ten_loai;
                }
                ThongBaoGiayTo::publish($file, $anchor[0], $anchor[1], $user, 'Có file chờ kiểm tra: '.implode(', ', $names).'.');
            });
        };
        $store(0);
    }

    private static function write(NguoiDung $user, string $hoSo, array $items, callable $apply): void
    {
        TiepNhanGiayTo::requireReady(); QuyTrinhBuoc03::requireReady();
        DB::transaction(function () use ($user, $hoSo, $items, $apply) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $docs = $file->giayToHoSo()->whereIn('id', array_column($items, 'id'))->with('loaiGiayTo')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($docs->count() === count($items), 404);
            foreach ($items as $index => $item) self::row($index, $docs[$item['id']], function () use ($docs, $item) {
                ChecklistGiayTo::requireSelected($docs[$item['id']]);
                QuyenGiayTo::revision($docs[$item['id']], (int) $item['phien_ban_cap_nhat']);
            });
            $apply($file, $docs);
        }, 3);
    }

    private static function row(int $index, $doc, callable $apply): mixed
    {
        try { return $apply(); }
        catch (ValidationException $failure) {
            throw ValidationException::withMessages(['items.'.$index => $doc->loaiGiayTo->ten_loai.': '.implode(' ', array_merge(...array_values($failure->errors())))]);
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $failure) {
            $response = $failure->getResponse();
            QuyenDangKyTruong::loi($doc->loaiGiayTo->ten_loai.': '.($response->getData()->message ?? 'Không đủ điều kiện.'), $response->getStatusCode());
        }
    }
}
