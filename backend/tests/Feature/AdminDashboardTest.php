<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('nguoi_dung', function (Blueprint $t) {
            $t->id(); $t->string('email'); $t->string('password'); $t->string('role'); $t->string('trang_thai'); $t->timestamps();
        });
        Schema::create('hoc_sinh', fn (Blueprint $t) => $t->id());
        Schema::create('nhan_vien', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('nguoi_dung_id'); $t->string('trang_thai'); });
        foreach (['truong', 'ho_so_du_hoc', 'yeu_cau_tu_van'] as $table) {
            Schema::create($table, function (Blueprint $t) { $t->id(); $t->string('trang_thai'); });
        }
        Schema::create('hp_chat_threads', function (Blueprint $t) { $t->id(); $t->string('mode'); });
        Schema::create('giay_to_ho_so', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ho_so_du_hoc_id'); $t->string('trang_thai'); $t->boolean('yeu_cau_nop')->nullable();
        });
        foreach (['admin' => 'ADMIN', 'staff' => 'STAFF', 'student' => 'STUDENT', 'locked' => 'ADMIN'] as $name => $role) {
            $user = new NguoiDung;
            $user->forceFill(['email' => $name.'@dashboard.test', 'password' => 'test12345', 'role' => $role,
                'trang_thai' => $name === 'locked' ? 'BI_KHOA' : 'HOAT_DONG'])->save();
            $this->tokens[$name] = app('tymon.jwt')->fromUser($user);
        }
    }

    private function dashboard(?string $role = 'admin')
    {
        $this->app['auth']->forgetGuards();
        return $this->getJson('/api/admin/dashboard', $role ? ['Authorization' => 'Bearer '.$this->tokens[$role]] : []);
    }

    public function test_only_active_admin_can_access_the_aggregate(): void
    {
        foreach ([null => 401, 'staff' => 403, 'student' => 403, 'locked' => 401] as $actor => $status) {
            $this->dashboard($actor ?: null)->assertStatus($status);
        }
        $this->dashboard()->assertOk()->assertJsonPath('success', true);
    }

    public function test_empty_database_returns_real_integer_zeros(): void
    {
        $data = $this->dashboard()->assertOk()->json('data');
        foreach (['totals', 'consultation_requests', 'chat_threads', 'dossier_statuses'] as $group) {
            foreach ($data[$group] as $count) $this->assertSame(0, $count);
        }
        $this->assertSame(0, $data['needs_documents']);
        $this->assertNotEmpty($data['updated_at']);
    }

    public function test_counts_distinguish_active_records_and_consultation_channels_without_pii_or_writes(): void
    {
        DB::table('hoc_sinh')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);
        // Only active STAFF accounts with a currently employed staff profile qualify.
        foreach ([['ADMIN', 'HOAT_DONG', 'DANG_LAM'], ['STAFF', 'HOAT_DONG', 'DANG_LAM'],
            ['STAFF', 'HOAT_DONG', 'NGHI_LAM'], ['STAFF', 'BI_KHOA', 'DANG_LAM']] as $index => [$role, $account, $employment]) {
            $id = DB::table('nguoi_dung')->insertGetId(['email' => 'private'.$index.'@example.test', 'password' => 'unused', 'role' => $role, 'trang_thai' => $account]);
            DB::table('nhan_vien')->insert(['nguoi_dung_id' => $id, 'trang_thai' => $employment]);
        }
        foreach (['CONG_KHAI', 'CONG_KHAI', 'NHAP', 'AN'] as $status) DB::table('truong')->insert(['trang_thai' => $status]);
        foreach (['DANG_XU_LY', 'DANG_XU_LY', 'TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $status) DB::table('ho_so_du_hoc')->insert(['trang_thai' => $status]);
        foreach (['PENDING', 'PENDING', 'IN_PROGRESS', 'COMPLETED'] as $status) DB::table('yeu_cau_tu_van')->insert(['trang_thai' => $status]);
        foreach (['WAITING', 'HUMAN', 'HUMAN', 'HUMAN', 'AI', 'AI'] as $mode) DB::table('hp_chat_threads')->insert(['mode' => $mode]);
        // Duplicate needed documents count once; excluded documents and closed/paused files count zero.
        foreach ([[1, true], [1, true], [2, false], [2, null], [3, true], [4, true], [5, true]] as [$file, $selected]) {
            DB::table('giay_to_ho_so')->insert(['ho_so_du_hoc_id' => $file, 'yeu_cau_nop' => $selected, 'trang_thai' => 'NEEDS_SUPPLEMENT']);
        }
        DB::table('giay_to_ho_so')->insert(['ho_so_du_hoc_id' => 2, 'yeu_cau_nop' => true, 'trang_thai' => 'NOT_SUBMITTED']);
        DB::enableQueryLog();
        $response = $this->dashboard()->assertOk();
        $queries = DB::getQueryLog(); DB::disableQueryLog();
        $response->assertJsonPath('data.totals', ['students' => 3, 'active_staff' => 1, 'dossiers' => 5, 'active_schools' => 2])
            ->assertJsonPath('data.consultation_requests', ['pending' => 2, 'in_progress' => 1])
            ->assertJsonPath('data.chat_threads', ['waiting' => 1, 'human' => 3])
            ->assertJsonPath('data.needs_documents', 1)
            ->assertJsonPath('data.dossier_statuses', ['DANG_XU_LY' => 2, 'TAM_DUNG' => 1, 'DA_DONG' => 1, 'DA_HUY' => 1]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('@', $response->getContent());
        $this->assertSame(['totals', 'consultation_requests', 'chat_threads', 'needs_documents', 'dossier_statuses', 'updated_at'], array_keys($response->json('data')));
        $this->assertLessThanOrEqual(9, count($queries), 'Seven aggregate queries plus authentication only.');
        foreach ($queries as $query) $this->assertStringStartsWith('select', strtolower(ltrim($query['query'])));
    }
}
