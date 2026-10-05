<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Run all three migrations with program/catalog writes stopped. MariaDB DDL is not transactional.
        if (DB::table('chuong_trinh_truong')->select('truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc')
            ->groupBy('truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Trùng trường/hệ/năm/tháng. Cần xử lý thủ công trước migration, không tự gộp chương trình.');
        }
        if (DB::table('chuong_trinh_truong as c')->join('he_du_hoc as h', 'h.id', '=', 'c.he_du_hoc_id')
            ->where('h.ma_he', 'D4-1')->whereNotNull('c.nganh_hoc_id')->exists()) {
            throw new RuntimeException('D4-1 đang có ngành. Cần rà soát trước migration.');
        }
        Schema::create('chuong_trinh_nganh', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('chuong_trinh_truong_id');
            $table->unsignedBigInteger('nganh_hoc_id');
            $table->unique(['chuong_trinh_truong_id', 'nganh_hoc_id'], 'chuong_trinh_nganh_u1_unique');
            $table->index('nganh_hoc_id');
            $table->foreign('chuong_trinh_truong_id')->references('id')->on('chuong_trinh_truong')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('nganh_hoc_id')->references('id')->on('nganh_hoc')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('chuong_trinh_truong', function (Blueprint $table) {
            $table->decimal('hoc_phi_tu', 15, 2)->nullable();
            $table->decimal('hoc_phi_den', 15, 2)->nullable();
        });
        DB::transaction(function () {
            DB::table('chuong_trinh_truong')->update(['hoc_phi_tu' => DB::raw('hoc_phi'), 'hoc_phi_den' => DB::raw('hoc_phi')]);
            foreach (DB::table('chuong_trinh_truong')->whereNotNull('nganh_hoc_id')->orderBy('id')->get(['id', 'nganh_hoc_id']) as $row) {
                DB::table('chuong_trinh_nganh')->insert(['chuong_trinh_truong_id' => $row->id, 'nganh_hoc_id' => $row->nganh_hoc_id]);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('chuong_trinh_truong', 'nganh_hoc_id') || ! Schema::hasColumn('chuong_trinh_truong', 'hoc_phi')) {
            throw new RuntimeException('Phải rollback migration chuyển cấu trúc trước.');
        }
        // Exact comparison: no new association or fee may be discarded.
        $expected = [];
        foreach (DB::table('chuong_trinh_truong')->orderBy('id')->get() as $row) {
            if ($row->hoc_phi != $row->hoc_phi_tu || $row->hoc_phi != $row->hoc_phi_den
                || ($row->hoc_phi === null) !== ($row->hoc_phi_tu === null) || ($row->hoc_phi === null) !== ($row->hoc_phi_den === null)) {
                throw new RuntimeException('Học phí mới không khớp cột cũ; từ chối mất dữ liệu.');
            }
            if ($row->nganh_hoc_id !== null) {
                $expected[] = $row->id.':'.$row->nganh_hoc_id;
            }
        }
        $actual = DB::table('chuong_trinh_nganh')->orderBy('chuong_trinh_truong_id')->orderBy('nganh_hoc_id')->get()
            ->map(fn ($row) => $row->chuong_trinh_truong_id.':'.$row->nganh_hoc_id)->all();
        if ($actual !== $expected) {
            throw new RuntimeException('Liên kết ngành mới không khớp cột cũ; từ chối mất dữ liệu.');
        }
        Schema::table('chuong_trinh_truong', fn (Blueprint $table) => $table->dropColumn(['hoc_phi_tu', 'hoc_phi_den']));
        Schema::drop('chuong_trinh_nganh');
    }
};
