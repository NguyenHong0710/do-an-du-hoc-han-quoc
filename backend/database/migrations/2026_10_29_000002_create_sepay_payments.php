<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('thong_bao_thanh_toan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hop_dong_id')->constrained('hop_dong')->restrictOnDelete();
            $t->unsignedTinyInteger('dot');
            $t->unsignedInteger('lan');
            $t->string('moi_truong', 16);
            $t->string('ma_thanh_toan', 30)->unique();
            $t->decimal('usd', 15, 0);
            $t->decimal('ty_gia', 16, 6);
            $t->decimal('vnd', 20, 0);
            $t->string('ngan_hang_ty_gia', 30)->default('Vietcombank');
            $t->string('loai_ty_gia', 20)->default('BAN_USD_VND');
            $t->text('nguon_ty_gia');
            $t->dateTime('chot_luc');
            $t->string('ngan_hang_nhan', 30);
            $t->string('tai_khoan_nhan', 50);
            $t->string('ten_nguoi_nhan', 150);
            $t->enum('trang_thai', ['CHO_THANH_TOAN', 'CAN_KIEM_TRA', 'DA_THANH_TOAN', 'DA_THAY_THE']);
            $t->json('can_cu');
            $t->foreignId('nguoi_gui_id')->constrained('nguoi_dung')->restrictOnDelete();
            $t->dateTime('gui_luc');
            $t->unique(['hop_dong_id', 'dot', 'lan'], 'uq_payment_notice_version');
        });
        Schema::create('giao_dich_sepay', function (Blueprint $t) {
            $t->id();
            $t->string('moi_truong', 16);
            $t->string('provider_id', 40);
            $t->string('bank_reference', 120)->nullable();
            $t->char('bank_key', 64)->nullable()->unique();
            $t->char('fingerprint', 64);
            $t->foreignId('thong_bao_thanh_toan_id')->nullable()->constrained('thong_bao_thanh_toan')->restrictOnDelete();
            $t->string('gateway', 50);
            $t->string('tai_khoan', 50);
            $t->string('ma_thanh_toan', 100)->nullable();
            $t->string('chieu', 20);
            $t->decimal('vnd', 20, 0);
            $t->dateTime('giao_dich_luc');
            $t->dateTime('nhan_luc');
            $t->enum('trang_thai', ['DANG_XU_LY', 'DA_GHI_NHAN', 'CAN_DOI_SOAT']);
            $t->string('ly_do', 100)->nullable();
            $t->text('payload_ma_hoa');
            $t->unique(['moi_truong', 'provider_id'], 'uq_sepay_provider');
            $t->index(['trang_thai', 'id']);
        });
        Schema::create('thu_hop_dong', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hop_dong_id')->constrained('hop_dong')->restrictOnDelete();
            $t->unsignedTinyInteger('dot');
            $t->foreignId('thong_bao_thanh_toan_id')->unique()->constrained('thong_bao_thanh_toan')->restrictOnDelete();
            $t->foreignId('giao_dich_sepay_id')->unique()->constrained('giao_dich_sepay')->restrictOnDelete();
            $t->decimal('usd', 15, 0);
            $t->decimal('vnd', 20, 0);
            $t->dateTime('thu_luc');
            $t->dateTime('xac_nhan_luc');
            $t->string('phuong_thuc', 30)->default('SEPAY_MB_VIETQR');
            $t->unique(['hop_dong_id', 'dot'], 'uq_receipt_installment');
        });
        Schema::create('lich_su_thanh_toan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ho_so_du_hoc_id')->nullable()->constrained('ho_so_du_hoc')->restrictOnDelete();
            $t->foreignId('thong_bao_thanh_toan_id')->nullable()->constrained('thong_bao_thanh_toan')->restrictOnDelete();
            $t->foreignId('giao_dich_sepay_id')->nullable()->constrained('giao_dich_sepay')->restrictOnDelete();
            $t->foreignId('nguoi_thuc_hien_id')->nullable()->constrained('nguoi_dung')->restrictOnDelete();
            $t->string('su_kien', 50);
            $t->text('noi_dung');
            $t->json('chi_tiet');
            $t->boolean('cong_khai')->default(false);
            $t->dateTime('created_at');
        });
        Schema::table('thong_bao', function (Blueprint $t) {
            $t->foreignId('lich_su_thanh_toan_id')->nullable()->constrained('lich_su_thanh_toan')->restrictOnDelete();
            $t->unique(['nguoi_nhan_id', 'lich_su_thanh_toan_id'], 'uq_payment_notification');
        });
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE thong_bao_thanh_toan ADD CONSTRAINT chk_hp_payment_amount CHECK (dot BETWEEN 1 AND 3 AND usd > 0 AND ty_gia > 0 AND vnd > 0 AND vnd = usd * ty_gia)');
            DB::statement('ALTER TABLE thu_hop_dong ADD CONSTRAINT chk_hp_receipt_amount CHECK (dot BETWEEN 1 AND 3 AND usd > 0 AND vnd > 0)');
        }
    }

    public function down(): void
    {
        if (DB::table('thong_bao_thanh_toan')->exists() || DB::table('giao_dich_sepay')->exists()) {
            throw new RuntimeException('Không rollback khi đã có thông báo hoặc giao dịch thanh toán.');
        }
        Schema::table('thong_bao', function (Blueprint $t) {
            $t->dropForeign(['lich_su_thanh_toan_id']);
            $t->dropUnique('uq_payment_notification');
            $t->dropColumn('lich_su_thanh_toan_id');
        });
        foreach (['lich_su_thanh_toan', 'thu_hop_dong', 'giao_dich_sepay', 'thong_bao_thanh_toan'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
