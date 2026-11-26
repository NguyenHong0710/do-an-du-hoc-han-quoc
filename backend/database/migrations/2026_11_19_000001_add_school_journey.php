<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->extendHistory();
        if (!Schema::hasColumn('dang_ky_truong', 'quy_trinh')) {
            Schema::table('dang_ky_truong', function (Blueprint $t) {
                $t->json('quy_trinh')->nullable();
            });
        }
        if (!Schema::hasColumn('dang_ky_truong', 'phien_ban_quy_trinh')) Schema::table('dang_ky_truong', fn (Blueprint $t) => $t->unsignedInteger('phien_ban_quy_trinh')->default(0));
        if (!Schema::hasColumn('truong', 'phan_loai_top')) {
            Schema::table('truong', fn (Blueprint $t) => $t->unsignedTinyInteger('phan_loai_top')->nullable());
        }
        // Existing TOPIK catalog/config is the source of truth. Add only missing rows.
        $catalog = DB::table('loai_giay_to')->where('ma_loai', 'CHUNG_CHI_TOPIK')->first();
        if (!$catalog) {
            DB::table('loai_giay_to')->insert(['ma_loai'=>'CHUNG_CHI_TOPIK','ten_loai'=>'Chứng chỉ TOPIK',
                'mo_ta'=>'Chứng chỉ TOPIK khi hồ sơ yêu cầu.','thu_tu'=>6,'trang_thai'=>'HOAT_DONG',
                'created_at'=>now(),'updated_at'=>now()]);
            $catalog = DB::table('loai_giay_to')->where('ma_loai', 'CHUNG_CHI_TOPIK')->first();
        }
        DB::table('ho_so_du_hoc')->orderBy('id')->chunkById(200, function ($files) use ($catalog) {
            foreach ($files as $file) {
                if (!DB::table('giay_to_ho_so')->where('ho_so_du_hoc_id',$file->id)->where('loai_giay_to_id',$catalog->id)->exists()) {
                    DB::table('giay_to_ho_so')->insert(['ho_so_du_hoc_id'=>$file->id,'loai_giay_to_id'=>$catalog->id,
                        'trang_thai'=>'NOT_SUBMITTED','yeu_cau_nop'=>false,'created_at'=>now(),'updated_at'=>now()]);
                }
            }
        });
    }

    // Append enum values; never reorder the seven existing values.
    public const JOURNEY_EVENTS = ['NOP_HO_SO','PHONG_VAN','TUYEN_SINH','INVOICE','CHUNG_TU_HOC_PHI','XAC_NHAN_HOC_PHI',
        'THU_MOI','NOP_VISA','KET_QUA_VISA','NHAN_VISA','LICH_BAY','XUAT_CANH'];

    public static function historyCheck(): string
    {
        $old = require __DIR__.'/2026_10_28_000001_allow_school_registration_corrections.php';
        $legacy = require __DIR__.'/2026_10_12_000001_add_manual_registration_history.php';
        $oldEvents = "'".implode("','", $legacy::events())."'";
        $newEvents = "'".implode("','", self::JOURNEY_EVENTS)."'";
        $oldBranch = "su_kien IN ($oldEvents) AND ma_yeu_cau IS NULL AND phien_ban IS NULL AND dau_vao_sha256 IS NULL AND truoc IS NULL AND sau IS NULL AND (".$old::historyCheck().')';
        $newBranch = "su_kien IN ($newEvents) AND trang_thai_truoc IS NOT NULL
            AND ma_yeu_cau IS NOT NULL AND ma_yeu_cau REGEXP '^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$'
            AND phien_ban IS NOT NULL AND phien_ban > 0
            AND dau_vao_sha256 IS NOT NULL AND dau_vao_sha256 REGEXP '^[0-9a-f]{64}$'
            AND truoc IS NOT NULL AND sau IS NOT NULL AND JSON_TYPE(truoc) IN ('OBJECT','ARRAY') AND JSON_TYPE(sau) IN ('OBJECT','ARRAY')
            AND lan_nop_id IS NULL AND phan_hoi IS NULL AND phan_hoi_luc IS NULL AND noi_dung_phan_hoi IS NULL AND yeu_cau_bo_sung_ids IS NULL
            AND ngay_phong_van IS NULL AND ly_do IS NULL
            AND ((su_kien = 'NOP_HO_SO' AND trang_thai_truoc = 'CHUAN_BI' AND trang_thai_sau = 'DA_NOP' AND ngay_nop_thuc_te IS NOT NULL AND ngay_ket_qua IS NULL AND noi_dung_ket_qua IS NULL)
                OR (su_kien = 'TUYEN_SINH' AND trang_thai_sau IN ('DAU','TRUOT') AND ngay_nop_thuc_te IS NULL AND ngay_ket_qua IS NOT NULL AND noi_dung_ket_qua IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_ket_qua)) > 0)
                OR (su_kien NOT IN ('NOP_HO_SO','TUYEN_SINH') AND trang_thai_sau = trang_thai_truoc AND ngay_nop_thuc_te IS NULL AND ngay_ket_qua IS NULL AND noi_dung_ket_qua IS NULL))";
        return "($oldBranch) OR COALESCE(($newBranch), 0)";
    }

    private function extendHistory(): void
    {
        $columns = ['ma_yeu_cau','phien_ban','dau_vao_sha256','truoc','sau'];
        $present = array_filter($columns, fn ($c) => Schema::hasColumn('lich_su_dang_ky_truong', $c));
        if (count($present) === count($columns)) return; // Safe rerun after an interrupted later ALTER.
        if ($present || !Schema::hasTable('lich_su_dang_ky_truong')) throw new RuntimeException('Cấu trúc lịch sử không đầy đủ; dừng để đối chiếu, không ghi đè.');
        if (DB::getDriverName() === 'sqlite') {
            // RAM fixtures only. The real ENUM/CHECK/FK rehearsal runs on MariaDB.
            Schema::table('lich_su_dang_ky_truong', function (Blueprint $t) {
                $t->uuid('ma_yeu_cau')->nullable(); $t->unsignedInteger('phien_ban')->nullable();
                $t->char('dau_vao_sha256',64)->nullable(); $t->json('truoc')->nullable(); $t->json('sau')->nullable();
                $t->unique(['dang_ky_truong_id','ma_yeu_cau'],'journey_request_unique');
                $t->unique(['dang_ky_truong_id','phien_ban'],'journey_revision_unique');
            });
            return;
        }
        if (DB::getDriverName() !== 'mysql') throw new RuntimeException('Cần kiểm chứng migration trên MariaDB.');
        $constraint = DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA',DB::connection()->getDatabaseName())
            ->where('TABLE_NAME','lich_su_dang_ky_truong')->where('CONSTRAINT_NAME','chk_lich_su_dang_ky_truong_correction')->where('CONSTRAINT_TYPE','CHECK')->exists();
        if (!$constraint) throw new RuntimeException('Thiếu CHECK lịch sử cũ; dừng để đối chiếu.');
        $legacy = require __DIR__.'/2026_10_12_000001_add_manual_registration_history.php';
        $currentType = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())
            ->where('TABLE_NAME','lich_su_dang_ky_truong')->where('COLUMN_NAME','su_kien')->value('COLUMN_TYPE');
        if ($currentType !== "enum('".implode("','",$legacy::events())."')") throw new RuntimeException('ENUM lịch sử khác cấu trúc đã kiểm chứng; dừng để đối chiếu.');
        $enum = "ENUM('".implode("','", [...$legacy::events(),...self::JOURNEY_EVENTS])."')";
        // One ALTER validates all existing rows. Foreign keys and JSON checks stay enabled.
        // Keep the CHECK name used by the legacy correction readiness guard.
        DB::statement("ALTER TABLE lich_su_dang_ky_truong
            ADD COLUMN ma_yeu_cau CHAR(36) NULL,
            ADD COLUMN phien_ban INT UNSIGNED NULL,
            ADD COLUMN dau_vao_sha256 CHAR(64) NULL,
            ADD COLUMN truoc JSON NULL, ADD COLUMN sau JSON NULL,
            ADD UNIQUE KEY journey_request_unique (dang_ky_truong_id,ma_yeu_cau),
            ADD UNIQUE KEY journey_revision_unique (dang_ky_truong_id,phien_ban),
            MODIFY su_kien $enum NOT NULL,
            DROP CONSTRAINT chk_lich_su_dang_ky_truong_correction,
            ADD CONSTRAINT chk_lich_su_dang_ky_truong_correction CHECK (".self::historyCheck().')');
    }

    public function down(): void
    {
        throw new RuntimeException('Không tự xóa dữ liệu quy trình/lịch sử/TOPIK. Khôi phục mã ứng dụng tương thích; giữ dữ liệu bổ sung.');
    }
};
