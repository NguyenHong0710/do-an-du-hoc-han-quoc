<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const DROP = [
        'ho_so_du_hoc' => ['gioi_han_truong_dang_nop'],
        'lich_su_dang_ky_truong' => ['lan_nop_id', 'phan_hoi', 'phan_hoi_luc', 'noi_dung_phan_hoi', 'yeu_cau_bo_sung_ids'],
        'dang_ky_truong' => ['chot_giay_to_luc', 'nguoi_chot_giay_to_id'],
        'giay_to_ho_so' => ['duong_dan_file', 'can_dich_thuat', 'can_cong_chung', 'cau_hinh_ban_giay_luc'],
        'giai_doan_ho_so' => ['mo_ta', 'trang_thai'],
    ];

    public static function historyCheck(): string
    {
        // Specialize the existing predicate to the proven NULL-only retired fields.
        // Preserve its SQL three-valued logic and every current event condition.
        $previous = require __DIR__.'/2026_11_19_000001_add_school_journey.php';
        $check = $previous::historyCheck();
        foreach (self::DROP['lich_su_dang_ky_truong'] as $column) {
            $check = preg_replace('/\b'.preg_quote($column, '/').'\b/', 'NULL', $check);
        }
        $check = str_replace(['NULL IS NOT NULL', 'NULL IS NULL'], ['0', '1'], $check);
        return "su_kien NOT IN ('NOP_LAN_DAU','NOP_BO_SUNG','PHAN_HOI_TRUONG') AND ($check)";
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') throw new RuntimeException('Migration này phải được kiểm chứng trên MariaDB.');
        $db = DB::connection()->getDatabaseName();
        $tables = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $db)->where('TABLE_TYPE', 'BASE TABLE')->count();
        $columns = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', $db)->count();
        if ($tables !== 45 || $columns !== 557) throw new RuntimeException('Dừng: yêu cầu baseline 45 bảng, 557 cột; không tự tiếp tục DDL dở dang.');
        foreach (self::DROP as $table => $names) {
            if (!Schema::hasColumns($table, $names)) throw new RuntimeException('Thiếu cột baseline: '.$table);
        }
        if (!Schema::hasColumn('he_du_hoc', 'mo_ta') || !Schema::hasColumn('chuong_trinh_nganh', 'id')) throw new RuntimeException('Thiếu cột bắt buộc giữ.');
        foreach (['lich_su_dang_ky_truong', 'dang_ky_truong'] as $table) {
            foreach (self::DROP[$table] as $column) {
                if (DB::table($table)->whereNotNull($column)->exists()) throw new RuntimeException('Cột cũ còn dữ liệu: '.$table.'.'.$column);
            }
        }
        if (DB::table('giay_to_ho_so')->whereNotNull('duong_dan_file')->exists()
            || DB::table('giai_doan_ho_so')->whereNotNull('mo_ta')->exists()
            || DB::table('giai_doan_ho_so')->where('trang_thai', '<>', 'HOAT_DONG')->exists()
            || DB::table('ho_so_du_hoc')->where('gioi_han_truong_dang_nop', '<>', 1)->exists()
            || DB::table('lich_su_dang_ky_truong')->whereIn('su_kien', ['NOP_LAN_DAU','NOP_BO_SUNG','PHAN_HOI_TRUONG'])->exists()) {
            throw new RuntimeException('Dữ liệu khác baseline được duyệt; dừng trước DDL.');
        }
        $this->verifyDocumentEvidence();
        $checks = DB::table('information_schema.CHECK_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', $db)->get();
        foreach (['gioi_han_truong_dang_nop','chk_lich_su_dang_ky_truong_correction','chk_retired_submission_null','yeu_cau_bo_sung_ids','chk_dang_ky_truong_chot'] as $name) {
            if (!$checks->contains('CONSTRAINT_NAME', $name)) throw new RuntimeException('Thiếu CHECK: '.$name);
        }
        if (DB::table('lich_su_dang_ky_truong')->whereRaw('('.self::historyCheck().') IS FALSE')->exists()) throw new RuntimeException('Lịch sử không thỏa CHECK mới.');
        // MariaDB 10.4 represents these as inline column CHECKs, not droppable
        // table constraints. DROP COLUMN removes only the CHECK owned by that column.
        foreach (['lich_su_dang_ky_truong' => 'yeu_cau_bo_sung_ids', 'ho_so_du_hoc' => 'gioi_han_truong_dang_nop'] as $table => $column) {
            $ddl = array_values((array) DB::selectOne('SHOW CREATE TABLE `'.$table.'`'))[1];
            if (!preg_match('/^\s*`'.preg_quote($column, '/').'`[^\r\n]* CHECK \(/m', $ddl)) {
                throw new RuntimeException('CHECK không còn nằm trực tiếp trên cột: '.$table.'.'.$column);
            }
        }
        // All guards run before the first DDL. MariaDB ALTER TABLE is not transactional.
        DB::statement('ALTER TABLE lich_su_dang_ky_truong DROP CONSTRAINT chk_lich_su_dang_ky_truong_correction,
            DROP CONSTRAINT chk_retired_submission_null,
            DROP INDEX ls_dang_ky_lan_nop_fk,
            DROP COLUMN lan_nop_id, DROP COLUMN phan_hoi, DROP COLUMN phan_hoi_luc,
            DROP COLUMN noi_dung_phan_hoi, DROP COLUMN yeu_cau_bo_sung_ids,
            ADD CONSTRAINT chk_lich_su_dang_ky_truong_correction CHECK ('.self::historyCheck().')');
        DB::statement('ALTER TABLE dang_ky_truong DROP CONSTRAINT chk_dang_ky_truong_chot,
            DROP FOREIGN KEY dang_ky_truong_nguoi_chot_giay_to_id_foreign,
            DROP INDEX dang_ky_truong_nguoi_chot_giay_to_id_index,
            DROP COLUMN chot_giay_to_luc, DROP COLUMN nguoi_chot_giay_to_id');
        DB::statement('ALTER TABLE giay_to_ho_so DROP COLUMN duong_dan_file, DROP COLUMN can_dich_thuat,
            DROP COLUMN can_cong_chung, DROP COLUMN cau_hinh_ban_giay_luc');
        DB::statement('ALTER TABLE ho_so_du_hoc DROP COLUMN gioi_han_truong_dang_nop');
        DB::statement('ALTER TABLE giai_doan_ho_so DROP COLUMN mo_ta, DROP COLUMN trang_thai');
    }

    private function verifyDocumentEvidence(): void
    {
        foreach (DB::table('giay_to_ho_so as d')->join('loai_giay_to as l', 'l.id', '=', 'd.loai_giay_to_id')->select('d.*', 'l.ma_loai')->get() as $doc) {
            $rule = config('buoc03.quy_dinh.'.$doc->ma_loai);
            if (!is_array($rule) || !is_bool($rule['dich_thuat'] ?? null) || !is_bool($rule['cong_chung'] ?? null)) throw new RuntimeException('Chưa có quy định giấy tờ: '.$doc->ma_loai);
            $fields = ['can_dich_thuat','can_cong_chung','cau_hinh_ban_giay_luc'];
            if (collect($fields)->every(fn ($field) => $doc->$field === null)) continue;
            foreach (['can_dich_thuat'=>'dich_thuat','can_cong_chung'=>'cong_chung'] as $column=>$key) {
                if ($doc->$column !== null && (bool)$doc->$column !== $rule[$key]) throw new RuntimeException('Quy định cũ khác cấu hình; cần đối chiếu riêng.');
            }
            $covered = false;
            foreach (DB::table('lich_su_giay_to')->where('giay_to_ho_so_id', $doc->id)->get(['chi_tiet_truoc','chi_tiet_sau']) as $history) {
                foreach (['chi_tiet_truoc','chi_tiet_sau'] as $side) {
                    $snapshot = json_decode($history->$side ?? 'null', true, 512, JSON_THROW_ON_ERROR)['yeu_cau'] ?? [];
                    $matches = true;
                    foreach ($fields as $field) {
                        if (!array_key_exists($field, $snapshot)) { $matches = false; break; }
                        $left = $doc->$field; $right = $snapshot[$field];
                        if ($left !== null && $right !== null) {
                            if ($field === 'cau_hinh_ban_giay_luc') {
                                $left = (new DateTimeImmutable($left, new DateTimeZone('UTC')))->format('U.u');
                                $right = (new DateTimeImmutable($right, new DateTimeZone('UTC')))->format('U.u');
                            } else { $left = (bool)$left; $right = (bool)$right; }
                        }
                        if ($left !== $right) $matches = false;
                    }
                    if ($matches) $covered = true;
                }
            }
            if (!$covered) throw new RuntimeException('Thiếu snapshot đầy đủ cho cấu hình giấy tờ cũ.');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Không tự khôi phục cột đã bỏ bằng giá trị giả. Phục hồi backup DB và mã nguồn đồng bộ.');
    }
};
