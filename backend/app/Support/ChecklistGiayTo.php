<?php

namespace App\Support;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;

class ChecklistGiayTo
{
    public static function ready(): bool
    {
        return RequestSchema::remember(__METHOD__, fn () => RequestSchema::hasColumn('giay_to_ho_so', 'yeu_cau_nop') && ThongBaoGiayTo::ready() && TiepNhanGiayTo::ready());
    }

    public static function selected($doc): ?bool
    {
        return $doc->yeu_cau_nop === null ? null : (bool) $doc->yeu_cau_nop;
    }

    public static function requireSelected($doc): void
    {
        if (array_key_exists('yeu_cau_nop', $doc->getAttributes()) && self::selected($doc) !== true) {
            QuyenDangKyTruong::loi('Giấy tờ chưa thuộc danh sách đã lưu. Hãy tải lại danh sách.', 409);
        }
    }

    public static function update(NguoiDung $user, string $hoSo, array $rows): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        TiepNhanGiayTo::requireReady();
        if (!self::ready()) QuyenDangKyTruong::loi('Danh sách giấy tờ chưa sẵn sàng.', 503);
        DB::transaction(function () use ($user, $hoSo, $rows) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $docs = $file->giayToHoSo()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $ids = array_column($rows, 'id'); sort($ids);$expected = $docs->keys()->all();sort($expected);
            if ($ids !== $expected) QuyenDangKyTruong::loi('Danh sách đã thay đổi. Hãy tải lại trước khi lưu.');
            foreach ($rows as $row) QuyenGiayTo::revision($docs[$row['id']], (int) $row['phien_ban_cap_nhat']);
            $events = [];
            foreach ($rows as $row) {
                $doc = $docs[$row['id']];$next = (bool) $row['yeu_cau_nop'];
                $before = ['yeu_cau_nop' => self::selected($doc)];
                $after = ['yeu_cau_nop' => $next];
                if ($before === $after) continue;
                if ($next && $doc->trang_thai === 'NOT_REQUIRED') {
                    $v = $doc->phienBanHienTai;
                    $doc->trang_thai = $doc->noi_dung_yeu_cau_bo_sung ? 'NEEDS_SUPPLEMENT' : match ($v?->trang_thai_duyet) {
                        'CHAP_NHAN' => 'COMPLETED', 'TU_CHOI' => 'NEEDS_SUPPLEMENT', 'CHO_DUYET' => 'SUBMITTED', default => 'NOT_SUBMITTED',
                    };
                    if ($doc->trang_thai === 'NEEDS_SUPPLEMENT' && !$doc->noi_dung_yeu_cau_bo_sung) $doc->noi_dung_yeu_cau_bo_sung = $v?->ly_do_tu_choi;
                    $doc->ly_do_khong_yeu_cau = null;
                }
                $doc->yeu_cau_nop = $next;
                $doc->nguoi_cap_nhat_id = $user->id;$doc->save();
                $count = count(array_filter($rows, fn ($r) => (bool) $r['yeu_cau_nop']));
                $events[] = [$doc, TiepNhanGiayTo::history($doc, $user, !$events ? 'LUU_DANH_SACH' : 'CHON_YEU_CAU', $before, $after,
                    !$events ? "HP đã cập nhật danh sách $count loại giấy tờ cần chuẩn bị. Vui lòng vào Bước 03 để xem chi tiết."
                        : ($next ? 'Cập nhật giấy tờ trong danh sách chuẩn bị.' : 'Bỏ khỏi danh sách; giữ nguyên dữ liệu và lịch sử.'))];
            }
            if (!$events) return;
            [$doc, $event] = $events[0];
            ThongBaoGiayTo::publish($file, $doc, $event, $user);
            $file->chot_giay_to_luc = null;$file->nguoi_chot_giay_to_id = null;$file->save();
        }, 3);
    }

    public static function requestSubmission(NguoiDung $user, string $hoSo, string $id, int $revision): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);TiepNhanGiayTo::requireReady();
        DB::transaction(function () use ($user, $hoSo, $id, $revision) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);$doc = $file->giayToHoSo()->whereKey($id)->lockForUpdate()->firstOrFail();
            self::requireSelected($doc);
            if (TiepNhanGiayTo::requested($doc) || $doc->phien_ban_hien_tai_id) return;
            QuyenGiayTo::revision($doc, $revision);
            $doc->yeu_cau_nop_luc = now();$doc->yeu_cau_nop_nguon = hash('sha256', 'scan:'.$doc->id);$doc->nguoi_cap_nhat_id = $user->id;$doc->save();
            $event = TiepNhanGiayTo::history($doc, $user, 'YEU_CAU_FILE', [], ['yeu_cau_nop_luc' => $doc->yeu_cau_nop_luc], 'Vui lòng tải file scan của giấy tờ này lên Bước 03 để HP kiểm tra.');
            ThongBaoGiayTo::publish($file, $doc, $event, $user);
        }, 3);
    }

    public static function requestPaper(NguoiDung $user, string $hoSo, string $id, array $data): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);TiepNhanGiayTo::requireReady();
        DB::transaction(function () use ($user, $hoSo, $id, $data) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);$doc = $file->giayToHoSo()->whereKey($id)->lockForUpdate()->firstOrFail();
            self::requireSelected($doc);
            if (XacNhanDanhSachGiayTo::classify($doc)['nhom'] !== 'DAT') throw \Illuminate\Validation\ValidationException::withMessages(['giay_to' => 'Duyệt file scan trước khi yêu cầu bản giấy.']);
            $paper = TiepNhanGiayTo::paper($doc);
            $after = ['so_ban_can_nop' => (int) $data['so_ban_can_nop'], 'huong_dan_nop' => trim($data['huong_dan_nop'] ?? '')];
            if (TiepNhanGiayTo::paperRequested($doc) && $after === \Illuminate\Support\Arr::only($paper, array_keys($after))) return;
            QuyenGiayTo::revision($doc, (int) $data['phien_ban_cap_nhat']);
            $doc->so_ban_can_nop = $after['so_ban_can_nop'];$doc->huong_dan_nop = $after['huong_dan_nop'];
            // New instructions require a fresh physical review; keep received quantities/history.
            $before = [...\Illuminate\Support\Arr::only($paper, array_keys($after)), 'ban_giay_hop_le' => $paper['ban_giay_hop_le']];
            $doc->ban_giay_hop_le = false;
            $after['ban_giay_hop_le'] = false;
            $doc->nguoi_cap_nhat_id = $user->id;$doc->save();
            $message = 'Vui lòng nộp bản giấy: '.$after['so_ban_can_nop'].' bản. '.$after['huong_dan_nop'].' Chỉ bổ sung phần còn thiếu; không nộp lại phần HP đã tiếp nhận hợp lệ.';
            $event = TiepNhanGiayTo::history($doc, $user, 'YEU_CAU_BAN_GIAY', $before, $after, $message);
            ThongBaoGiayTo::publish($file, $doc, $event, $user);
        }, 3);
    }
}

