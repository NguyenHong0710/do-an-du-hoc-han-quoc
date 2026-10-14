<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const EVENTS = ['TAO', 'RUT', 'CAP_NHAT_KET_QUA', 'NOP_LAN_DAU', 'NOP_BO_SUNG', 'PHAN_HOI_TRUONG'];

    public static function historyCheck(): string
    {
        $old = require __DIR__.'/2026_10_09_000003_expand_lich_su_dang_ky_truong_b2.php';

        return '(('.$old::HISTORY_CHECK.") AND lan_nop_id IS NULL AND phan_hoi IS NULL AND phan_hoi_luc IS NULL AND noi_dung_phan_hoi IS NULL AND yeu_cau_bo_sung_ids IS NULL) OR (lan_nop_id IS NOT NULL AND trang_thai_truoc IS NOT NULL AND ngay_phong_van IS NULL AND ngay_ket_qua IS NULL AND noi_dung_ket_qua IS NULL AND ((su_kien IN ('NOP_LAN_DAU','NOP_BO_SUNG') AND phan_hoi IS NULL AND phan_hoi_luc IS NULL AND noi_dung_phan_hoi IS NULL AND yeu_cau_bo_sung_ids IS NULL AND ((su_kien = 'NOP_LAN_DAU' AND trang_thai_truoc = 'CHUAN_BI' AND trang_thai_sau = 'DA_NOP') OR (su_kien = 'NOP_BO_SUNG' AND trang_thai_truoc IN ('DA_NOP','CHO_PHONG_VAN','DAU') AND trang_thai_sau = trang_thai_truoc))) OR (su_kien = 'PHAN_HOI_TRUONG' AND trang_thai_truoc IN ('DA_NOP','CHO_PHONG_VAN','DAU','TRUOT') AND trang_thai_sau = trang_thai_truoc AND phan_hoi IS NOT NULL AND phan_hoi_luc IS NOT NULL AND noi_dung_phan_hoi IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_phan_hoi)) > 0 AND yeu_cau_bo_sung_ids IS NOT NULL)))";
    }

    public static function columns(Blueprint $table): void
    {
        $table->unsignedBigInteger('lan_nop_id')->nullable();
        $table->enum('phan_hoi', ['CHAP_NHAN', 'YEU_CAU_BO_SUNG', 'TU_CHOI'])->nullable();
        $table->dateTime('phan_hoi_luc')->nullable();
        $table->text('noi_dung_phan_hoi')->nullable();
        $table->json('yeu_cau_bo_sung_ids')->nullable();
        $table->foreign(['lan_nop_id', 'dang_ky_truong_id'], 'ls_dang_ky_lan_nop_fk')->references(['id', 'dang_ky_truong_id'])->on('lan_nop_ho_so_truong')->restrictOnDelete()->restrictOnUpdate();
    }

    public function up(): void
    {
        Schema::table('lich_su_dang_ky_truong', fn (Blueprint $table) => self::columns($table));
        DB::statement("ALTER TABLE lich_su_dang_ky_truong DROP CONSTRAINT chk_lich_su_dang_ky_truong_b2, MODIFY su_kien ENUM('".implode("','", self::EVENTS)."') NOT NULL, ADD CONSTRAINT chk_lich_su_dang_ky_truong_c3 CHECK (".self::historyCheck().')');
    }

    public function down(): void
    {
        if (DB::table('lich_su_dang_ky_truong')->whereNotIn('su_kien', ['TAO', 'RUT', 'CAP_NHAT_KET_QUA'])->orWhereNotNull('lan_nop_id')->orWhereNotNull('phan_hoi')->orWhereNotNull('phan_hoi_luc')->orWhereNotNull('noi_dung_phan_hoi')->orWhereNotNull('yeu_cau_bo_sung_ids')->exists()) {
            throw new RuntimeException('Không rollback lịch sử C3 cần giữ.');
        }
        $old = require __DIR__.'/2026_10_09_000003_expand_lich_su_dang_ky_truong_b2.php';
        DB::statement("ALTER TABLE lich_su_dang_ky_truong DROP CONSTRAINT chk_lich_su_dang_ky_truong_c3, MODIFY su_kien ENUM('TAO','RUT','CAP_NHAT_KET_QUA') NOT NULL, ADD CONSTRAINT chk_lich_su_dang_ky_truong_b2 CHECK (".$old::HISTORY_CHECK.')');
        Schema::table('lich_su_dang_ky_truong', function (Blueprint $table) {
            $table->dropForeign('ls_dang_ky_lan_nop_fk');
            $table->dropColumn(['lan_nop_id', 'phan_hoi', 'phan_hoi_luc', 'noi_dung_phan_hoi', 'yeu_cau_bo_sung_ids']);
        });
    }
};
