<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const OWNER_CHECK = '(giay_to_ho_so_id IS NOT NULL AND yeu_cau_giay_to_truong_id IS NULL) OR (giay_to_ho_so_id IS NULL AND yeu_cau_giay_to_truong_id IS NOT NULL)';

    public static function columns(Blueprint $table): void
    {
        $table->unsignedBigInteger('yeu_cau_giay_to_truong_id')->nullable();
        $table->unique(['yeu_cau_giay_to_truong_id', 'so_phien_ban'], 'phien_ban_truong_so_unique');
        $table->foreign('yeu_cau_giay_to_truong_id', 'phien_ban_truong_owner_fk')->references('id')
            ->on('yeu_cau_giay_to_truong')->restrictOnDelete()->restrictOnUpdate();
    }

    public function up(): void
    {
        // MariaDB can reject MODIFY on a referenced column. Rebuild the same FKs,
        // without disabling FK checks, rewriting rows or changing their owners.
        $this->detachCommonForeignKeys();
        Schema::table('phien_ban_giay_to', function (Blueprint $table) {
            $table->unsignedBigInteger('giay_to_ho_so_id')->nullable()->change();
            self::columns($table);
        });
        DB::statement('ALTER TABLE phien_ban_giay_to ADD CONSTRAINT chk_phien_ban_owner CHECK ('.self::OWNER_CHECK.')');
        $this->attachCommonForeignKeys();
    }

    public function down(): void
    {
        if (DB::table('phien_ban_giay_to')->whereNotNull('yeu_cau_giay_to_truong_id')->exists()) {
            throw new RuntimeException('Không rollback khi còn phiên bản riêng của trường.');
        }
        DB::statement('ALTER TABLE phien_ban_giay_to DROP CONSTRAINT chk_phien_ban_owner');
        $this->detachCommonForeignKeys();
        Schema::table('phien_ban_giay_to', function (Blueprint $table) {
            $table->dropForeign('phien_ban_truong_owner_fk');
            $table->dropUnique('phien_ban_truong_so_unique');
            $table->dropColumn('yeu_cau_giay_to_truong_id');
            $table->unsignedBigInteger('giay_to_ho_so_id')->nullable(false)->change();
        });
        $this->attachCommonForeignKeys();
    }

    private function detachCommonForeignKeys(): void
    {
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => $table->dropForeign('giay_to_current_version_fk'));
        Schema::table('lich_su_giay_to', fn (Blueprint $table) => $table->dropForeign('lich_su_giay_to_version_fk'));
        Schema::table('phien_ban_giay_to', fn (Blueprint $table) => $table->dropForeign('phien_ban_giay_to_giay_to_ho_so_id_foreign'));
    }

    private function attachCommonForeignKeys(): void
    {
        Schema::table('phien_ban_giay_to', fn (Blueprint $table) => $table->foreign('giay_to_ho_so_id', 'phien_ban_giay_to_giay_to_ho_so_id_foreign')
            ->references('id')->on('giay_to_ho_so')->restrictOnDelete()->restrictOnUpdate());
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => $table->foreign(['phien_ban_hien_tai_id', 'id'], 'giay_to_current_version_fk')
            ->references(['id', 'giay_to_ho_so_id'])->on('phien_ban_giay_to')->restrictOnDelete()->restrictOnUpdate());
        Schema::table('lich_su_giay_to', fn (Blueprint $table) => $table->foreign(['phien_ban_giay_to_id', 'giay_to_ho_so_id'], 'lich_su_giay_to_version_fk')
            ->references(['id', 'giay_to_ho_so_id'])->on('phien_ban_giay_to')->restrictOnDelete()->restrictOnUpdate());
    }
};
