<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fail before DDL if another deployment still has evidence in the retired workflows.
        foreach (['lan_nop_ho_so_truong', 'chi_tiet_lan_nop_truong', 'sepay_nghiem_thu'] as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException('Dừng tinh gọn: '.$name.' còn dữ liệu cần xử lý riêng.');
            }
        }
        if (DB::table('lich_su_dang_ky_truong')->whereNotNull('lan_nop_id')->exists()) {
            throw new RuntimeException('Dừng tinh gọn: lịch sử còn liên kết lần nộp cũ.');
        }
        // Existing totals are authoritative. Never lower a recorded receipt or guess
        // a missing total when a per-type quantity is unknown.
        $updates = [];
        if (Schema::hasTable('ban_giay_ho_so')) {
            foreach (DB::table('ban_giay_ho_so')->where('ap_dung', true)->get()->groupBy('giay_to_ho_so_id') as $id => $copies) {
                $doc = DB::table('giay_to_ho_so')->find($id);
                if (!$doc) throw new RuntimeException('Bản giấy không có giấy tờ chủ quản.');
                $values = [];
                foreach (['so_ban_can_nop'=>'so_can_nop', 'so_ban_da_nhan'=>'so_da_nhan'] as $total => $field) {
                    if ($doc->$total === null) {
                        if ($copies->contains(fn ($r) => $r->$field === null)) throw new RuntimeException('Chưa xác định tổng bản giấy: '.$id);
                        $values[$total] = $copies->sum($field);
                    } elseif ($total === 'so_ban_da_nhan' && $doc->$total < $copies->sum($field)) {
                        throw new RuntimeException('Số bản đã nhận chưa khớp, cần đối chiếu: '.$id);
                    }
                }
                if ($doc->huong_dan_nop === null && $copies->count() === 1) $values['huong_dan_nop'] = $copies->first()->loai_ban;
                if ($values) $updates[$id] = $values;
            }
        }
        DB::transaction(function () use ($updates) {
            foreach ($updates as $id => $values) DB::table('giay_to_ho_so')->where('id', $id)->update($values);
        });

        if (Schema::hasColumn('tin_tuc', 'danh_muc_tin_id')) {
            Schema::table('tin_tuc', function (Blueprint $table) {
                $table->dropForeign('tin_tuc_danh_muc_tin_id_foreign');
                $table->dropIndex('tin_tuc_idx_1');
                $table->dropColumn('danh_muc_tin_id');
                $table->index(['trang_thai', 'xuat_ban_luc'], 'tin_tuc_publication_idx');
            });
        }
        if (Schema::hasTable('lan_nop_ho_so_truong')) {
            Schema::table('lich_su_dang_ky_truong', fn (Blueprint $table) => $table->dropForeign('ls_dang_ky_lan_nop_fk'));
            // Keep the nullable history columns used by existing historical CHECKs.
            // No new history may point to a retired submission.
            DB::statement('ALTER TABLE lich_su_dang_ky_truong ADD CONSTRAINT chk_retired_submission_null CHECK (lan_nop_id IS NULL)');
        }
        foreach (['chi_tiet_lan_nop_truong', 'lan_nop_ho_so_truong', 'ban_giay_ho_so', 'danh_muc_tin', 'personal_access_tokens', 'sepay_nghiem_thu'] as $name) {
            Schema::dropIfExists($name);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Không thể phục hồi dữ liệu đã xóa bằng rollback. Khôi phục bản sao lưu DB và mã nguồn đồng bộ theo docs/HP_CSDL_45_BANG.md.');
    }
};
