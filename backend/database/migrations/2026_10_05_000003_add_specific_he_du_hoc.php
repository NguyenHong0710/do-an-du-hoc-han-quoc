<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SYSTEMS = ['D2-1' => 'Cao đẳng', 'D2-2' => 'Đại học', 'D2-3' => 'Thạc sĩ'];

    public function up(): void
    {
        DB::transaction(function () {
            // Refuse pre-existing target rows instead of claiming ownership and deleting them on rollback.
            if (DB::table('he_du_hoc')->whereIn('ma_he', array_keys(self::SYSTEMS))->orWhereIn('ten_he', array_values(self::SYSTEMS))->exists()) {
                throw new RuntimeException('Danh mục hệ mục tiêu đã tồn tại; cần rà soát trước migration.');
            }
            $legacy = DB::table('he_du_hoc')->where('ma_he', 'D2')->lockForUpdate()->first();
            if ($legacy && $legacy->trang_thai !== 'HOAT_DONG') {
                throw new RuntimeException('D2 cũ không ở trạng thái dự kiến; cần rà soát trước migration.');
            }
            foreach (self::SYSTEMS as $code => $name) {
                DB::table('he_du_hoc')->insert(['ma_he' => $code, 'ten_he' => $name, 'trang_thai' => 'HOAT_DONG']);
            }
            DB::table('he_du_hoc')->where('ma_he', 'D2')->update(['trang_thai' => 'NGUNG_HOAT_DONG']);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $rows = DB::table('he_du_hoc')->whereIn('ma_he', array_keys(self::SYSTEMS))->lockForUpdate()->get();
            if ($rows->count() !== 3 || DB::table('chuong_trinh_truong')->whereIn('he_du_hoc_id', $rows->pluck('id'))->exists()
                || DB::table('hoc_sinh')->whereIn('he_du_hoc_mong_muon_id', $rows->pluck('id'))->exists()) {
                throw new RuntimeException('Không thể rollback danh mục hệ: thiếu bản ghi hoặc đã có tham chiếu.');
            }
            foreach ($rows as $row) {
                if ($row->ten_he !== self::SYSTEMS[$row->ma_he] || $row->mo_ta !== null || $row->trang_thai !== 'HOAT_DONG') {
                    throw new RuntimeException('Không thể rollback: danh mục hệ mới đã được chỉnh sửa.');
                }
            }
            $legacy = DB::table('he_du_hoc')->where('ma_he', 'D2')->lockForUpdate()->first();
            if ($legacy && $legacy->trang_thai !== 'NGUNG_HOAT_DONG') {
                throw new RuntimeException('Không thể rollback: trạng thái D2 cũ đã được chỉnh sửa.');
            }
            DB::table('he_du_hoc')->whereIn('id', $rows->pluck('id'))->delete();
            DB::table('he_du_hoc')->where('ma_he', 'D2')->update(['trang_thai' => 'HOAT_DONG']);
        });
    }
};
