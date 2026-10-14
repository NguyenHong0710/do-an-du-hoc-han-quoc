<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public static function events(): array
    {
        $c3 = require __DIR__.'/2026_10_11_000009_expand_lich_su_dang_ky_truong_c3.php';

        return [...$c3::EVENTS, 'GHI_NHAN_NOP_THU_CONG'];
    }

    public static function historyCheck(): string
    {
        $c3 = require __DIR__.'/2026_10_11_000009_expand_lich_su_dang_ky_truong_c3.php';

        return '(('.$c3::historyCheck().") AND ngay_nop_thuc_te IS NULL) OR (su_kien = 'GHI_NHAN_NOP_THU_CONG' AND trang_thai_truoc IS NOT NULL AND trang_thai_truoc = 'CHUAN_BI' AND trang_thai_sau = 'DA_NOP' AND ngay_nop_thuc_te IS NOT NULL AND ngay_phong_van IS NULL AND ngay_ket_qua IS NULL AND noi_dung_ket_qua IS NULL AND lan_nop_id IS NULL AND phan_hoi IS NULL AND phan_hoi_luc IS NULL AND noi_dung_phan_hoi IS NULL AND yeu_cau_bo_sung_ids IS NULL)";
    }

    public function up(): void
    {
        DB::statement("ALTER TABLE lich_su_dang_ky_truong
            ADD COLUMN ngay_nop_thuc_te DATETIME NULL,
            DROP CONSTRAINT chk_lich_su_dang_ky_truong_c3,
            MODIFY su_kien ENUM('".implode("','", self::events())."') NOT NULL,
            ADD CONSTRAINT chk_lich_su_dang_ky_truong_manual CHECK (".self::historyCheck().')');
    }

    public function down(): void
    {
        if (DB::table('lich_su_dang_ky_truong')->where('su_kien', 'GHI_NHAN_NOP_THU_CONG')->orWhereNotNull('ngay_nop_thuc_te')->exists()) {
            throw new RuntimeException('Không rollback khi đã có lịch sử ghi nhận nộp thủ công.');
        }
        $c3 = require __DIR__.'/2026_10_11_000009_expand_lich_su_dang_ky_truong_c3.php';
        DB::statement("ALTER TABLE lich_su_dang_ky_truong
            DROP CONSTRAINT chk_lich_su_dang_ky_truong_manual,
            DROP COLUMN ngay_nop_thuc_te,
            MODIFY su_kien ENUM('".implode("','", $c3::EVENTS)."') NOT NULL,
            ADD CONSTRAINT chk_lich_su_dang_ky_truong_c3 CHECK (".$c3::historyCheck().')');
    }
};
