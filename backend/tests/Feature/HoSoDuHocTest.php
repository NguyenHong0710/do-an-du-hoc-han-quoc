<?php

namespace Tests\Feature;

use App\Models\GhiChuHoSo;
use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Models\NhanVien;
use App\Models\TienDoHoSo;
use App\Support\KhoiTaoHoSoDuHoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class HoSoDuHocTest extends TestCase
{
    private string $token;

    private HocSinh $student;

    private NhanVien $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->getPdo()->sqliteCreateFunction('CHAR_LENGTH', fn ($value) => $value === null ? null : mb_strlen($value), 1);
        foreach (['000001_create_nguoi_dung', '000002_create_khu_vuc', '000003_create_he_du_hoc',
            '000004_create_nganh_hoc', '000005_create_nhan_vien', '000007_create_truong', '000010_create_loai_giay_to'] as $file) {
            (require database_path('migrations/2026_09_18_'.$file.'_table.php'))->up();
        }
        HocSinhSqliteSchema::create();
        foreach (['000008' => 'chuong_trinh_truong', '000009' => 'ho_so_du_hoc', '000011' => 'giai_doan_ho_so',
            '000012' => 'giay_to_ho_so', '000013' => 'tien_do_ho_so', '000014' => 'ghi_chu_ho_so'] as $number => $table) {
            TruongSqliteSchema::createCheckedTable($table, '2026_09_18_'.$number.'_create_'.$table.'_table.php');
        }
        $this->token = app('tymon.jwt')->fromUser($this->account('ADMIN'));
        $this->student = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Nguyễn An'])->refresh();
        $this->staff = $this->employee();
        $this->catalogs();
    }

    private function account(string $role): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill(['email' => 'user'.(NguoiDung::count() + 1).'@hoso.test',
            'password' => 'MatKhau@123', 'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return $account;
    }

    private function employee(): NhanVien
    {
        return $this->account('STAFF')->nhanVien()->create(['ho_ten' => 'Nhân viên', 'ma_nhan_vien' => 'NV'.(NhanVien::count() + 1)])->refresh();
    }

    private function catalogs(): void
    {
        // Test fixtures only, no Seeder and no application database access.
        foreach (KhoiTaoHoSoDuHoc::CHINH as $index => $code) {
            DB::table('giai_doan_ho_so')->insert(['id' => 100 + $index, 'ma_giai_doan' => $code,
                'ten_giai_doan' => $code, 'thu_tu' => $index + 1,
                'cach_xac_dinh' => $index === 2 ? 'TU_BUOC_CON' : 'THU_CONG']);
        }
        foreach (KhoiTaoHoSoDuHoc::CON as $index => $code) {
            DB::table('giai_doan_ho_so')->insert(['id' => 200 + $index, 'ma_giai_doan' => $code,
                'ten_giai_doan' => $code, 'thu_tu' => $index + 1, 'giai_doan_cha_id' => 102,
                'cach_xac_dinh' => $index === 0 ? 'TU_GIAY_TO' : 'THU_CONG']);
        }
        DB::table('loai_giay_to')->insert([
            ['id' => 10, 'ma_loai' => 'CCCD', 'ten_loai' => 'CCCD', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 20, 'ma_loai' => 'HO_CHIEU', 'ten_loai' => 'Hộ chiếu', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 30, 'ma_loai' => 'OLD', 'ten_loai' => 'Cũ', 'trang_thai' => 'NGUNG_HOAT_DONG'],
        ]);
    }

    private function api(string $method, string $path = '', array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api/ho-so-du-hoc'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function create(array $data = []): TestResponse
    {
        return $this->api('POST', '', array_replace(['hoc_sinh_id' => $this->student->id, 'nhan_vien_id' => $this->staff->id], $data), $this->token);
    }

    private function changeStatus(int $id, string $from, string $to, ?string $reason = null): TestResponse
    {
        return $this->api('PATCH', '/'.$id.'/trang-thai', ['trang_thai_hien_tai' => $from, 'trang_thai' => $to, 'ly_do' => $reason], $this->token);
    }

    private function edit(int $id, array $data): TestResponse
    {
        $version = $this->api('GET', '/'.$id, [], $this->token)->assertOk()->json('data.ma_cap_nhat');

        return $this->api('PUT', '/'.$id, [...$data, 'ma_cap_nhat' => $version], $this->token);
    }

    public function test_two_admins_cannot_overwrite_notes_or_assignment_from_the_same_snapshot(): void
    {
        $this->freezeTime();
        $secondAdmin = app('tymon.jwt')->fromUser($this->account('ADMIN'));
        $replacement = $this->employee();
        $nextStaff = $this->employee();
        $file = $this->create(['ghi_chu' => 'Ban đầu'])->assertCreated()->json('data');
        $id = $file['id'];
        $documents = DB::table('giay_to_ho_so')->get()->toJson();
        $progress = DB::table('tien_do_ho_so')->get()->toJson();
        foreach ([['ghi_chu' => 'Admin A', 'nhan_vien_id' => $replacement->id], ['nhan_vien_id' => $nextStaff->id]] as $firstChange) {
            $version = $this->api('GET', '/'.$id, [], $secondAdmin)->assertOk()->json('data.ma_cap_nhat');
            $saved = $this->api('PUT', '/'.$id, [...$firstChange, 'ma_cap_nhat' => $version], $this->token)->assertOk();
            $before = HoSoDuHoc::findOrFail($id)->getAttributes();
            $notes = GhiChuHoSo::count();
            $this->api('PUT', '/'.$id, ['ghi_chu' => 'Admin B', 'nhan_vien_id' => $this->staff->id,
                'ma_cap_nhat' => $version], $secondAdmin)->assertConflict();
            $this->assertSame($before, HoSoDuHoc::findOrFail($id)->getAttributes());
            $this->assertDatabaseCount('ghi_chu_ho_so', $notes);
            $this->api('PUT', '/'.$id, ['ghi_chu' => 'Đã đọc dữ liệu mới',
                'ma_cap_nhat' => $saved->json('data.ma_cap_nhat')], $secondAdmin)->assertOk();
        }
        $this->assertSame($documents, DB::table('giay_to_ho_so')->get()->toJson());
        $this->assertSame($progress, DB::table('tien_do_ho_so')->get()->toJson());
    }

    public function test_edit_revision_detects_round_trips_and_replays_in_the_same_second(): void
    {
        $this->freezeTime();
        $file = $this->create(['ghi_chu' => 'A'])->assertCreated()->json('data');
        $other = $this->employee();
        $this->edit($file['id'], ['ghi_chu' => 'B', 'nhan_vien_id' => $other->id])->assertOk();
        $restored = $this->edit($file['id'], ['ghi_chu' => 'A', 'nhan_vien_id' => $this->staff->id])->assertOk()->json('data');
        $this->assertSame($file['updated_at'], $restored['updated_at']);
        $this->assertNotSame($file['ma_cap_nhat'], $restored['ma_cap_nhat']);
        $this->api('PUT', '/'.$file['id'], ['ghi_chu' => 'Stale', 'ma_cap_nhat' => $file['ma_cap_nhat']], $this->token)->assertConflict();
        $payload = ['ghi_chu' => 'C', 'ma_cap_nhat' => $restored['ma_cap_nhat']];
        $this->api('PUT', '/'.$file['id'], $payload, $this->token)->assertOk();
        $this->api('PUT', '/'.$file['id'], $payload, $this->token)->assertConflict();
        $this->assertDatabaseCount('ghi_chu_ho_so', 3);
    }

    public function test_edit_token_is_required_bound_to_dossier_and_cannot_be_forged(): void
    {
        $file = $this->create()->assertCreated()->json('data');
        foreach ([[], ['ma_cap_nhat' => null], ['ma_cap_nhat' => 'bad']] as $payload) {
            $this->api('PUT', '/'.$file['id'], [...$payload, 'ghi_chu' => 'Không lưu'], $this->token)
                ->assertUnprocessable()->assertJsonValidationErrors('ma_cap_nhat');
        }
        $this->api('PUT', '/'.$file['id'], ['ma_cap_nhat' => str_repeat('a', 64), 'ghi_chu' => 'Không lưu'], $this->token)->assertConflict();
        $other = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Học sinh thử']);
        $second = $this->create(['hoc_sinh_id' => $other->id])->assertCreated()->json('data');
        $this->api('PUT', '/'.$second['id'], ['ma_cap_nhat' => $file['ma_cap_nhat'], 'ghi_chu' => 'Không lưu'], $this->token)->assertConflict();
        $this->create(['ma_cap_nhat' => $file['ma_cap_nhat']])->assertUnprocessable()->assertJsonValidationErrors('ma_cap_nhat');
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
    }

    public function test_edit_noop_keeps_revision_and_status_change_requires_reload(): void
    {
        $file = $this->create(['ghi_chu' => 'Giữ nguyên'])->assertCreated()->json('data');
        $this->edit($file['id'], ['ghi_chu' => 'Giữ nguyên'])->assertOk()->assertJsonPath('data.ma_cap_nhat', $file['ma_cap_nhat']);
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
        $this->changeStatus($file['id'], 'DANG_XU_LY', 'TAM_DUNG', 'Chờ')->assertOk();
        $this->api('PUT', '/'.$file['id'], ['ma_cap_nhat' => $file['ma_cap_nhat'], 'ghi_chu' => 'Cũ'], $this->token)->assertConflict();
        $this->edit($file['id'], ['ghi_chu' => 'Mới'])->assertOk();
    }

    public function test_edit_failure_rolls_back_assignment_note_and_revision(): void
    {
        $file = $this->create(['ghi_chu' => 'Ban đầu'])->assertCreated()->json('data');
        $other = $this->employee();
        GhiChuHoSo::creating(function ($note) {
            $note->nguoi_tao_id = 999999;
        });
        try {
            $response = $this->api('PUT', '/'.$file['id'], ['ma_cap_nhat' => $file['ma_cap_nhat'],
                'nhan_vien_id' => $other->id, 'ghi_chu' => 'Không lưu'], $this->token)->assertStatus(503);
            $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        } finally {
            GhiChuHoSo::flushEventListeners();
        }
        $this->api('GET', '/'.$file['id'], [], $this->token)->assertOk()
            ->assertJsonPath('data.ma_cap_nhat', $file['ma_cap_nhat'])->assertJsonPath('data.ghi_chu', 'Ban đầu')
            ->assertJsonPath('data.nhan_vien_id', $this->staff->id);
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
    }

    public function test_valid_edit_token_does_not_grant_staff_student_or_locked_admin_permission(): void
    {
        $file = $this->create()->assertCreated()->json('data');
        $payload = ['ma_cap_nhat' => $file['ma_cap_nhat'], 'ghi_chu' => 'Không lưu'];
        foreach ([$this->staff->nguoiDung, $this->student->nguoiDung] as $user) {
            $this->api('PUT', '/'.$file['id'], $payload, app('tymon.jwt')->fromUser($user))->assertForbidden();
        }
        $admin = $this->account('ADMIN');
        $jwt = app('tymon.jwt')->fromUser($admin);
        $admin->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->api('PUT', '/'.$file['id'], $payload, $jwt)->assertUnauthorized();
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
    }

    public function test_only_admin_can_use_every_route(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        foreach ([null, app('tymon.jwt')->fromUser($this->account('STAFF')), app('tymon.jwt')->fromUser($this->student->nguoiDung)] as $token) {
            foreach ([['GET', ''], ['POST', ''], ['GET', '/'.$id], ['PUT', '/'.$id], ['PATCH', '/'.$id.'/trang-thai']] as [$method, $path]) {
                $this->api($method, $path, [], $token)->assertStatus($token ? 403 : 401)->assertJsonPath('success', false);
            }
        }
        $this->assertDatabaseCount('ho_so_du_hoc', 1);
    }

    public function test_creation_generates_code_date_and_all_children_without_changing_student(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 8)->startOfDay());
        $this->token = app('tymon.jwt')->fromUser(NguoiDung::findOrFail(1));
        $before = $this->student->getAttributes();
        $response = $this->create()->assertCreated()->assertJsonPath('data.ma_ho_so', 'HS20260001')
            ->assertJsonPath('data.ngay_bat_dau', '2026-10-08')->assertJsonPath('data.trang_thai', 'DANG_XU_LY')
            ->assertJsonPath('data.chuong_trinh_truong_id', null)->assertJsonPath('data.so_giay_to', 2)
            ->assertJsonPath('data.so_buoc_tien_do', 18)->assertJsonPath('data.nhan_vien.du_dieu_kien', true);
        $this->assertSame($before, $this->student->fresh()->getAttributes());
        $this->assertDatabaseCount('tien_do_ho_so', 18);
        $this->assertSame(16, DB::table('tien_do_ho_so')->where('trang_thai', 'NOT_STARTED')->count());
        $this->assertSame(2, DB::table('tien_do_ho_so')->whereNull('trang_thai')->count());
        $this->assertSame(0, DB::table('tien_do_ho_so')->whereNotNull('ngay_bat_dau')->count());
        $this->assertSame([10, 20], DB::table('giay_to_ho_so')->orderBy('loai_giay_to_id')->pluck('loai_giay_to_id')->all());
        $this->assertSame(2, DB::table('giay_to_ho_so')->where('trang_thai', 'NOT_SUBMITTED')->whereNull('duong_dan_file')->whereNull('ngay_nop')->count());
        $this->assertDatabaseHas('ho_so_du_hoc', ['id' => $response->json('data.id'), 'chot_giay_to_luc' => null, 'nguoi_chot_giay_to_id' => null]);
        $this->assertDoesNotMatchRegularExpression('/"(?:password|token|duong_dan_file)"\s*:/', $response->getContent());
    }

    public function test_active_or_paused_file_blocks_creation_but_closed_and_cancelled_history_remains(): void
    {
        $first = $this->create()->assertCreated()->json('data.id');
        $this->create()->assertConflict();
        $this->changeStatus($first, 'DANG_XU_LY', 'TAM_DUNG', 'Lý do thay đổi')->assertOk();
        $this->create()->assertConflict();
        $this->changeStatus($first, 'TAM_DUNG', 'DA_DONG', 'Lý do thay đổi')->assertOk();
        $second = $this->create()->assertCreated()->json('data.id');
        $this->changeStatus($second, 'DANG_XU_LY', 'DA_HUY', 'Lý do thay đổi')->assertOk();
        $this->create()->assertCreated();
        $this->assertDatabaseCount('ho_so_du_hoc', 3);
        $this->assertDatabaseCount('tien_do_ho_so', 54);
        $this->assertDatabaseCount('giay_to_ho_so', 6);
        $this->api('DELETE', '/'.$first, [], $this->token)->assertStatus(405);
    }

    public function test_pause_close_cancel_require_reason_and_store_internal_note_atomically(): void
    {
        foreach ([['DANG_XU_LY', 'TAM_DUNG'], ['DANG_XU_LY', 'DA_DONG'], ['DANG_XU_LY', 'DA_HUY'],
            ['TAM_DUNG', 'DA_DONG'], ['TAM_DUNG', 'DA_HUY']] as [$from, $to]) {
            $id = $this->create(['ghi_chu' => 'Ghi chú tổng quát'])->assertCreated()->json('data.id');
            if ($from === 'TAM_DUNG') {
                $this->changeStatus($id, 'DANG_XU_LY', $from, 'Chờ bổ sung')->assertOk();
            }
            $before = HoSoDuHoc::findOrFail($id)->getAttributes();
            $notes = GhiChuHoSo::count();
            foreach ([[], ['ly_do' => null], ['ly_do' => ''], ['ly_do' => " \t\n "],
                ['ly_do' => ['invalid']], ['ly_do' => str_repeat('a', 4001)]] as $reason) {
                $this->api('PATCH', '/'.$id.'/trang-thai', array_merge([
                    'trang_thai_hien_tai' => $from, 'trang_thai' => $to,
                ], $reason), $this->token)->assertUnprocessable()->assertJsonValidationErrors('ly_do');
                $this->assertSame($before, HoSoDuHoc::findOrFail($id)->getAttributes());
                $this->assertDatabaseCount('ghi_chu_ho_so', $notes);
            }
            $this->changeStatus($id, $from, $to, '  Học sinh đề nghị  ')->assertOk()
                ->assertJsonPath('data.trang_thai', $to)->assertJsonPath('data.ghi_chu', 'Ghi chú tổng quát')
                ->assertJsonPath('data.ghi_chu_ho_so.0.noi_dung', 'Chuyển hồ sơ từ '.$from.' sang '.$to.': Học sinh đề nghị')
                ->assertJsonPath('data.ghi_chu_ho_so.0.nguoi_tao', 'user1@hoso.test')
                ->assertJsonPath('data.ghi_chu_ho_so.0.cho_hoc_sinh_xem', false);
            $this->assertDatabaseCount('ghi_chu_ho_so', $notes + 1);
            $this->changeStatus($id, $to, $to)->assertOk();
            $this->changeStatus($id, $to, $to, 'Không chuyển trạng thái')->assertOk();
            $this->assertDatabaseCount('ghi_chu_ho_so', $notes + 1);
            if ($to === 'TAM_DUNG') {
                $this->changeStatus($id, $to, 'DA_DONG', 'Kết thúc')->assertOk();
            }
        }
    }

    public function test_reopening_reason_is_optional_and_only_nonempty_reason_creates_note(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        $documents = DB::table('giay_to_ho_so')->get()->toJson();
        $progress = DB::table('tien_do_ho_so')->get()->toJson();
        foreach (['TAM_DUNG', 'DA_DONG'] as $from) {
            foreach ([[], ['ly_do' => null], ['ly_do' => ''], ['ly_do' => '   '], ['ly_do' => '  Tiếp tục xử lý  ']] as $reason) {
                $this->changeStatus($id, 'DANG_XU_LY', $from, 'Chờ xử lý')->assertOk();
                $notes = GhiChuHoSo::count();
                $response = $this->api('PATCH', '/'.$id.'/trang-thai', array_merge([
                    'trang_thai_hien_tai' => $from, 'trang_thai' => 'DANG_XU_LY',
                ], $reason), $this->token)->assertOk()->assertJsonPath('data.trang_thai', 'DANG_XU_LY');
                $hasReason = trim($reason['ly_do'] ?? '') !== '';
                $this->assertDatabaseCount('ghi_chu_ho_so', $notes + ($hasReason ? 1 : 0));
                if ($hasReason) {
                    $response->assertJsonPath('data.ghi_chu_ho_so.0.noi_dung', 'Mở lại hồ sơ từ '.$from.': Tiếp tục xử lý')
                        ->assertJsonPath('data.ghi_chu_ho_so.0.nguoi_tao', 'user1@hoso.test')
                        ->assertJsonPath('data.ghi_chu_ho_so.0.cho_hoc_sinh_xem', false);
                }
            }
        }
        $this->assertSame($documents, DB::table('giay_to_ho_so')->get()->toJson());
        $this->assertSame($progress, DB::table('tien_do_ho_so')->get()->toJson());
    }

    public function test_optional_reopening_reason_still_validates_type_and_length(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        foreach (['TAM_DUNG', 'DA_DONG'] as $from) {
            $this->changeStatus($id, 'DANG_XU_LY', $from, 'Chờ xử lý')->assertOk();
            $notes = GhiChuHoSo::count();
            foreach ([['invalid'], str_repeat('a', 4001)] as $reason) {
                $this->api('PATCH', '/'.$id.'/trang-thai', [
                    'trang_thai_hien_tai' => $from, 'trang_thai' => 'DANG_XU_LY', 'ly_do' => $reason,
                ], $this->token)->assertUnprocessable()->assertJsonValidationErrors('ly_do');
                $this->assertSame($from, HoSoDuHoc::findOrFail($id)->trang_thai);
                $this->assertDatabaseCount('ghi_chu_ho_so', $notes);
            }
            $this->changeStatus($id, $from, 'DANG_XU_LY', str_repeat('a', 4000))->assertOk();
        }
    }

    public function test_closed_file_cannot_reopen_when_another_file_is_active_or_paused(): void
    {
        $old = $this->create()->assertCreated()->json('data.id');
        $this->changeStatus($old, 'DANG_XU_LY', 'DA_DONG', 'Lý do thay đổi')->assertOk();
        $new = $this->create()->assertCreated()->json('data.id');
        $this->changeStatus($old, 'DA_DONG', 'DANG_XU_LY', 'Mở lại')->assertConflict();
        $this->changeStatus($new, 'DANG_XU_LY', 'TAM_DUNG', 'Lý do thay đổi')->assertOk();
        $this->changeStatus($old, 'DA_DONG', 'DANG_XU_LY', 'Mở lại')->assertConflict();
        $this->assertDatabaseCount('ghi_chu_ho_so', 2);
        $this->changeStatus($new, 'TAM_DUNG', 'DA_HUY', 'Lý do thay đổi')->assertOk();
        $this->changeStatus($old, 'DA_DONG', 'DANG_XU_LY', 'Đã hủy hồ sơ mới')->assertOk();
        $this->create()->assertConflict();
    }

    public function test_cancelled_files_cannot_be_edited_or_reopened_and_stale_status_is_rejected(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        $this->changeStatus($id, 'DANG_XU_LY', 'TAM_DUNG', 'Lý do thay đổi')->assertOk();
        $this->changeStatus($id, 'DANG_XU_LY', 'DA_HUY')->assertConflict();
        $this->changeStatus($id, 'TAM_DUNG', 'DA_HUY', 'Lý do thay đổi')->assertOk();
        foreach (['DANG_XU_LY', 'TAM_DUNG', 'DA_DONG'] as $state) {
            $this->changeStatus($id, 'DA_HUY', $state)->assertConflict();
        }
        $this->edit($id, ['ghi_chu' => 'Không lưu'])->assertConflict();
        $this->api('GET', '/'.$id, [], $this->token)->assertOk()->assertJsonPath('data.ghi_chu', null);
        $this->changeStatus($id, 'DA_HUY', 'DA_HUY', 'Lý do thay đổi')->assertOk();
    }

    public function test_staff_must_be_working_with_an_active_staff_account_on_create_assign_and_reopen(): void
    {
        foreach ([['NGHI_LAM', 'HOAT_DONG', 'STAFF'], ['DANG_LAM', 'BI_KHOA', 'STAFF'], ['DANG_LAM', 'HOAT_DONG', 'ADMIN']] as [$work, $status, $role]) {
            $this->staff->forceFill(['trang_thai' => $work])->save();
            $this->staff->nguoiDung->forceFill(['trang_thai' => $status, 'role' => $role])->save();
            $this->create()->assertUnprocessable()->assertJsonValidationErrors('nhan_vien_id');
        }
        $this->staff->nguoiDung->forceFill(['role' => 'STAFF'])->save();
        $id = $this->create()->assertCreated()->json('data.id');
        $this->changeStatus($id, 'DANG_XU_LY', 'DA_DONG', 'Lý do thay đổi')->assertOk();
        $this->staff->forceFill(['trang_thai' => 'NGHI_LAM'])->save();
        $this->changeStatus($id, 'DA_DONG', 'DANG_XU_LY', 'Mở lại')->assertUnprocessable()->assertJsonValidationErrors('nhan_vien_id');
        $this->edit($id, ['nhan_vien_id' => $this->staff->id])->assertUnprocessable()->assertJsonValidationErrors('nhan_vien_id');
        $replacement = $this->employee();
        $this->edit($id, ['nhan_vien_id' => $replacement->id, 'ghi_chu' => 'Đổi phụ trách'])
            ->assertOk()->assertJsonPath('data.nhan_vien_id', $replacement->id);
        $this->changeStatus($id, 'DA_DONG', 'DANG_XU_LY', 'Nhân viên mới nhận')->assertOk();
    }

    public function test_validation_rejects_missing_ids_role_mismatch_and_client_controlled_fields(): void
    {
        $this->api('POST', '', [], $this->token)->assertUnprocessable()->assertJsonValidationErrors(['hoc_sinh_id', 'nhan_vien_id']);
        $this->create(['nhan_vien_id' => null])->assertUnprocessable();
        $this->create(['hoc_sinh_id' => 9999, 'nhan_vien_id' => 9999])->assertUnprocessable();
        $wrong = $this->account('ADMIN')->hocSinh()->create(['ho_ten' => 'Not student']);
        $this->create(['hoc_sinh_id' => $wrong->id])->assertUnprocessable()->assertJsonValidationErrors('hoc_sinh_id');
        foreach (['ma_ho_so', 'ngay_bat_dau', 'trang_thai', 'chuong_trinh_truong_id', 'chot_giay_to_luc', 'nguoi_chot_giay_to_id', 'giay_to_ho_so', 'tien_do_ho_so', 'nguoi_tao_id', 'id'] as $field) {
            $this->create([$field => null])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $id = $this->create(['ghi_chu' => 'Ghi chú cũ'])->assertCreated()->json('data.id');
        foreach (['hoc_sinh_id', 'ma_ho_so', 'trang_thai', 'ngay_bat_dau', 'chuong_trinh_truong_id'] as $field) {
            $this->edit($id, [$field => null])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->edit($id, [])->assertOk()->assertJsonPath('data.ghi_chu', 'Ghi chú cũ');
        $this->edit($id, ['ghi_chu' => null])->assertOk()->assertJsonPath('data.ghi_chu', null);
        $this->api('PATCH', '/'.$id.'/trang-thai', ['trang_thai' => 'INVALID'], $this->token)->assertUnprocessable();
        $this->api('GET', '/9999', [], $this->token)->assertNotFound();
        $this->api('PUT', '/9999', ['ghi_chu' => 'Test', 'ma_cap_nhat' => str_repeat('a', 64)], $this->token)->assertNotFound();
        $this->changeStatus(9999, 'DANG_XU_LY', 'DA_DONG', 'Lý do thay đổi')->assertNotFound();
    }

    public function test_search_status_filters_pagination_and_safe_details(): void
    {
        $first = $this->create()->assertCreated()->json('data');
        $this->changeStatus($first['id'], 'DANG_XU_LY', 'DA_DONG', 'Lý do thay đổi')->assertOk();
        $other = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Lan 100%_!']);
        $second = $this->create(['hoc_sinh_id' => $other->id])->assertCreated()->json('data.id');
        $this->api('GET', '?per_page=1', [], $this->token)->assertOk()->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.items.0.id', $second);
        foreach ([$first['ma_ho_so'], $this->student->nguoiDung->email] as $search) {
            $this->api('GET', '?'.http_build_query(['search' => ' '.$search.' ', 'trang_thai' => 'DA_DONG']), [], $this->token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $first['id']);
        }
        $this->api('GET', '?'.http_build_query(['search' => '%_!']), [], $this->token)->assertOk()->assertJsonPath('data.items.0.id', $second);
        $this->api('GET', '?per_page=1&page=2', [], $this->token)->assertOk()->assertJsonPath('data.items.0.id', $first['id']);
        $this->api('GET', '?search=missing', [], $this->token)->assertOk()->assertJsonPath('data.items', []);
        $this->api('GET', '?per_page=101&page=0&trang_thai=INVALID', [], $this->token)->assertUnprocessable();
    }

    public function test_codes_increment_across_students_reset_each_year_and_stop_at_four_digits(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->startOfDay());
        $this->token = app('tymon.jwt')->fromUser(NguoiDung::findOrFail(1));
        $first = $this->create()->assertCreated()->assertJsonPath('data.ma_ho_so', 'HS20260001')->json('data.id');
        $other = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Other']);
        $this->create(['hoc_sinh_id' => $other->id])->assertCreated()->assertJsonPath('data.ma_ho_so', 'HS20260002');
        $this->changeStatus($first, 'DANG_XU_LY', 'DA_DONG', 'Lý do thay đổi')->assertOk();
        $this->travel(1)->days();
        $this->token = app('tymon.jwt')->fromUser(NguoiDung::findOrFail(1));
        $id = $this->create()->assertCreated()->assertJsonPath('data.ma_ho_so', 'HS20270001')->json('data.id');
        $this->changeStatus($id, 'DANG_XU_LY', 'DA_DONG', 'Lý do thay đổi')->assertOk();
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'HS20279999', 'hoc_sinh_id' => $this->student->id, 'ngay_bat_dau' => '2027-01-01', 'trang_thai' => 'DA_DONG']);
        $this->create()->assertUnprocessable()->assertJsonValidationErrors('ma_ho_so');
        $this->assertDatabaseCount('ho_so_du_hoc', 4);
    }

    public function test_missing_or_corrupt_stage_catalog_rolls_back_without_silently_repairing_it(): void
    {
        DB::table('giai_doan_ho_so')->where('id', 204)->delete();
        $this->create()->assertUnprocessable()->assertJsonValidationErrors('danh_muc');
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        DB::table('giai_doan_ho_so')->insert(['id' => 204, 'ma_giai_doan' => 'HOAN_THIEN_HO_SO', 'ten_giai_doan' => 'Hoàn thiện', 'thu_tu' => 5, 'giai_doan_cha_id' => 102, 'cach_xac_dinh' => 'THU_CONG']);
        foreach (['giai_doan_cha_id' => 200, 'cach_xac_dinh' => 'THU_CONG', 'thu_tu' => 2] as $field => $value) {
            $before = DB::table('giai_doan_ho_so')->where('id', 200)->value($field);
            DB::table('giai_doan_ho_so')->where('id', 200)->update([$field => $value]);
            $this->create()->assertUnprocessable()->assertJsonValidationErrors('danh_muc');
            DB::table('giai_doan_ho_so')->where('id', 200)->update([$field => $before]);
        }
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        $this->assertDatabaseCount('giay_to_ho_so', 0);
        $this->assertDatabaseCount('tien_do_ho_so', 0);
    }

    public function test_inactive_standard_stage_is_included_and_empty_document_catalog_blocks_creation(): void
    {
        DB::table('giai_doan_ho_so')->where('id', 200)->update(['trang_thai' => 'NGUNG_HOAT_DONG']);
        DB::table('loai_giay_to')->update(['trang_thai' => 'NGUNG_HOAT_DONG']);
        $this->create()->assertUnprocessable()->assertJsonValidationErrors('danh_muc');
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        DB::table('loai_giay_to')->where('id', 10)->update(['trang_thai' => 'HOAT_DONG']);
        $this->create()->assertCreated()->assertJsonPath('data.so_buoc_tien_do', 18)->assertJsonPath('data.so_giay_to', 1);
        $this->assertDatabaseHas('tien_do_ho_so', ['giai_doan_ho_so_id' => 200, 'trang_thai' => null]);
    }

    public function test_child_insert_failure_rolls_back_file_documents_and_progress(): void
    {
        TienDoHoSo::created(function ($step) {
            if ($step->giai_doan_ho_so_id === 102) {
                throw new RuntimeException('Progress insert failed');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->create();
            $this->fail('Expected rollback.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Progress insert failed', $exception->getMessage());
        } finally {
            TienDoHoSo::flushEventListeners();
        }
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        $this->assertDatabaseCount('giay_to_ho_so', 0);
        $this->assertDatabaseCount('tien_do_ho_so', 0);
    }

    public function test_status_note_failure_rolls_back_status_and_note(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        foreach ([['DANG_XU_LY', 'TAM_DUNG'], ['DANG_XU_LY', 'DA_DONG'], ['DANG_XU_LY', 'DA_HUY'],
            ['TAM_DUNG', 'DA_DONG'], ['TAM_DUNG', 'DA_HUY'], ['TAM_DUNG', 'DANG_XU_LY'],
            ['DA_DONG', 'DANG_XU_LY']] as [$from, $to]) {
            // Isolate each transition while retaining the same file and its children.
            HoSoDuHoc::whereKey($id)->update(['trang_thai' => $from]);
            $before = HoSoDuHoc::findOrFail($id)->getAttributes();
            GhiChuHoSo::created(function () {
                throw new RuntimeException('Note failed');
            });
            $this->withoutExceptionHandling();
            try {
                $this->changeStatus($id, $from, $to, 'Lý do thay đổi');
                $this->fail('Expected rollback.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Note failed', $exception->getMessage());
            } finally {
                GhiChuHoSo::flushEventListeners();
            }
            $this->assertSame($before, HoSoDuHoc::findOrFail($id)->getAttributes());
            $this->assertDatabaseCount('ghi_chu_ho_so', 0);
        }
    }
}
