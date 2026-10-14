<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public const HISTORY_CHECK = "(su_kien = 'TAO' AND trang_thai_truoc IS NULL AND trang_thai_sau = 'CHUAN_BI') OR (su_kien = 'RUT' AND trang_thai_truoc IS NOT NULL AND trang_thai_truoc = 'CHUAN_BI' AND trang_thai_sau = 'RUT' AND ly_do IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do)) > 0) OR (su_kien = 'CAP_NHAT_KET_QUA' AND trang_thai_truoc IS NOT NULL AND ((trang_thai_truoc = 'DA_NOP' AND trang_thai_sau IN ('CHO_PHONG_VAN','DAU','TRUOT')) OR (trang_thai_truoc = 'CHO_PHONG_VAN' AND trang_thai_sau IN ('DAU','TRUOT'))) AND ((trang_thai_sau = 'CHO_PHONG_VAN' AND ngay_phong_van IS NOT NULL AND ngay_ket_qua IS NULL AND noi_dung_ket_qua IS NULL) OR (trang_thai_sau IN ('DAU','TRUOT') AND ngay_ket_qua IS NOT NULL AND noi_dung_ket_qua IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_ket_qua)) > 0)))";

    public function up(): void
    {
        // One MariaDB ALTER; retain every B1 row. No application-data backfill.
        DB::statement("ALTER TABLE lich_su_dang_ky_truong
            DROP CONSTRAINT chk_lich_su_dang_ky_truong_b1,
            MODIFY su_kien ENUM('TAO','RUT','CAP_NHAT_KET_QUA') NOT NULL,
            ADD COLUMN ngay_phong_van DATETIME NULL,
            ADD COLUMN ngay_ket_qua DATETIME NULL,
            ADD COLUMN noi_dung_ket_qua TEXT NULL,
            ADD CONSTRAINT chk_lich_su_dang_ky_truong_b2 CHECK (".self::HISTORY_CHECK.')');
    }

    public function down(): void
    {
        if (DB::table('lich_su_dang_ky_truong')->whereNotIn('su_kien', ['TAO', 'RUT'])
            ->orWhereNotNull('ngay_phong_van')->orWhereNotNull('ngay_ket_qua')->orWhereNotNull('noi_dung_ket_qua')->exists()) {
            throw new RuntimeException('Không rollback B2: đã có lịch sử kết quả cần giữ.');
        }
        DB::statement("ALTER TABLE lich_su_dang_ky_truong
            DROP CONSTRAINT chk_lich_su_dang_ky_truong_b2,
            MODIFY su_kien ENUM('TAO','RUT') NOT NULL,
            DROP COLUMN ngay_phong_van, DROP COLUMN ngay_ket_qua, DROP COLUMN noi_dung_ket_qua,
            ADD CONSTRAINT chk_lich_su_dang_ky_truong_b1 CHECK ((su_kien = 'TAO' AND trang_thai_truoc IS NULL AND trang_thai_sau = 'CHUAN_BI') OR (su_kien = 'RUT' AND trang_thai_truoc IS NOT NULL AND trang_thai_truoc = 'CHUAN_BI' AND trang_thai_sau = 'RUT' AND ly_do IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do)) > 0))");
    }
};
