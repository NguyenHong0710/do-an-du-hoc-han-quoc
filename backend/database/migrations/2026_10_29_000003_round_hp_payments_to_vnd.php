<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // DECIMAL operands keep SQL ROUND exact (positive amounts: half up).
        // Existing notices are immutable; only the validation rule changes.
        $this->replace('vnd = ROUND(usd * ty_gia, 0)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite' && DB::table('thong_bao_thanh_toan')->whereRaw('vnd <> usd * ty_gia')->exists()) {
            throw new RuntimeException('Không rollback quy tắc làm tròn khi đã có thông báo sử dụng quy tắc này.');
        }
        $this->replace('vnd = usd * ty_gia');
    }

    private function replace(string $rule): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }
        $maria = str_contains(DB::selectOne('SELECT VERSION() AS version')->version, 'MariaDB');
        $drop = $maria ? 'DROP CONSTRAINT' : 'DROP CHECK';
        DB::statement("ALTER TABLE thong_bao_thanh_toan {$drop} chk_hp_payment_amount, ADD CONSTRAINT chk_hp_payment_amount CHECK (dot BETWEEN 1 AND 3 AND usd > 0 AND ty_gia > 0 AND vnd > 0 AND {$rule})");
    }
};
