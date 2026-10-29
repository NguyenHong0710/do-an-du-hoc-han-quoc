<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public static function historyCheck(): string
    {
        $old = require __DIR__.'/2026_10_12_000001_add_manual_registration_history.php';
        // Keep every legacy branch unchanged. Corrections reuse the existing events
        // and require their own explicit, non-null evidence; no new columns or enum.
        $common = "trang_thai_truoc IS NOT NULL AND ly_do IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do)) > 0 AND lan_nop_id IS NULL AND phan_hoi IS NULL AND phan_hoi_luc IS NULL AND noi_dung_phan_hoi IS NULL AND yeu_cau_bo_sung_ids IS NULL";
        $submission = "$common AND su_kien = 'GHI_NHAN_NOP_THU_CONG' AND trang_thai_truoc IN ('DA_NOP','CHO_PHONG_VAN','DAU','TRUOT') AND trang_thai_sau = trang_thai_truoc AND ngay_nop_thuc_te IS NOT NULL AND ngay_phong_van IS NULL AND ngay_ket_qua IS NULL AND noi_dung_ket_qua IS NULL";
        $result = "$common AND su_kien = 'CAP_NHAT_KET_QUA' AND trang_thai_truoc IN ('DAU','TRUOT') AND trang_thai_sau IN ('DAU','TRUOT') AND ngay_nop_thuc_te IS NULL AND ngay_ket_qua IS NOT NULL AND noi_dung_ket_qua IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_ket_qua)) > 0";

        return '('.$old::historyCheck().') OR COALESCE(('.$submission.') OR ('.$result.'), 0)';
    }

    public function up(): void
    {
        // A single ALTER validates existing rows while replacing only this CHECK.
        // Never disable foreign keys/checks or rewrite history to make it succeed.
        DB::statement('ALTER TABLE lich_su_dang_ky_truong DROP CONSTRAINT chk_lich_su_dang_ky_truong_manual, ADD CONSTRAINT chk_lich_su_dang_ky_truong_correction CHECK ('.self::historyCheck().')');
    }

    public function down(): void
    {
        $old = require __DIR__.'/2026_10_12_000001_add_manual_registration_history.php';
        if (DB::table('lich_su_dang_ky_truong')->whereRaw('('.$old::historyCheck().') IS FALSE')->exists()) {
            throw new RuntimeException('Không rollback khi đã có lịch sử đính chính; phải giữ nguyên bằng chứng.');
        }
        DB::statement('ALTER TABLE lich_su_dang_ky_truong DROP CONSTRAINT chk_lich_su_dang_ky_truong_correction, ADD CONSTRAINT chk_lich_su_dang_ky_truong_manual CHECK ('.$old::historyCheck().')');
    }
};
