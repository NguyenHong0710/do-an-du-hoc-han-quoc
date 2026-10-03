<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KiemTraVaiTroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('testing', config('app.env'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        (require database_path('migrations/2026_09_18_000001_create_nguoi_dung_table.php'))->up();

        // These routes exist only in this test application, never in routes/api.php.
        foreach (['admin' => 'vai_tro:ADMIN', 'nhan-su' => 'vai_tro:ADMIN,STAFF', 'student' => 'vai_tro:STUDENT', 'khong-vai-tro' => 'vai_tro'] as $path => $middleware) {
            Route::get('/api/kiem-thu/'.$path, fn (Request $request) => response()->json([
                'success' => true,
                'message' => 'Được phép truy cập.',
                'data' => ['role' => $request->user()->role],
            ]))->middleware(['api', 'auth:api', 'jwt.hoat_dong', $middleware]);
        }
    }

    private function token(string $role): string
    {
        $nguoiDung = new NguoiDung;
        $nguoiDung->forceFill([
            'email' => 'vai-tro@duhoc.test',
            'password' => 'MatKhauKiemThu@123',
            'role' => $role,
            'trang_thai' => 'HOAT_DONG',
        ])->save();

        return app('tymon.jwt')->fromUser($nguoiDung);
    }

    /** @return array<string, array{string, string, int}> */
    public static function roleAccessCases(): array
    {
        return [
            'ADMIN vao route ADMIN' => ['ADMIN', 'admin', 200],
            'STAFF vao route ADMIN' => ['STAFF', 'admin', 403],
            'STUDENT vao route ADMIN' => ['STUDENT', 'admin', 403],
            'ADMIN vao route ADMIN,STAFF' => ['ADMIN', 'nhan-su', 200],
            'STAFF vao route ADMIN,STAFF' => ['STAFF', 'nhan-su', 200],
            'STUDENT vao route ADMIN,STAFF' => ['STUDENT', 'nhan-su', 403],
            'ADMIN vao route STUDENT' => ['ADMIN', 'student', 403],
            'STAFF vao route STUDENT' => ['STAFF', 'student', 403],
            'STUDENT vao route STUDENT' => ['STUDENT', 'student', 200],
        ];
    }

    #[DataProvider('roleAccessCases')]
    public function test_role_access(string $role, string $path, int $status): void
    {
        $response = $this->withToken($this->token($role))->getJson('/api/kiem-thu/'.$path);

        $response->assertStatus($status)->assertExactJson($status === 200 ? [
            'success' => true,
            'message' => 'Được phép truy cập.',
            'data' => ['role' => $role],
        ] : [
            'success' => false,
            'message' => 'Bạn không có quyền thực hiện thao tác này.',
            'errors' => null,
        ]);
    }

    public function test_missing_token_returns_401_before_role_check_even_without_accept_header(): void
    {
        $this->get('/api/kiem-thu/admin')->assertUnauthorized()->assertExactJson([
            'success' => false,
            'message' => 'Chưa xác thực hoặc token không còn hợp lệ.',
            'errors' => null,
        ]);
    }

    public function test_invalid_token_returns_401_instead_of_role_error(): void
    {
        $this->withToken('invalid-token')->getJson('/api/kiem-thu/nhan-su')
            ->assertUnauthorized()->assertExactJson([
                'success' => false,
                'message' => 'Chưa xác thực hoặc token không còn hợp lệ.',
                'errors' => null,
            ]);
    }

    public function test_empty_role_list_denies_access_even_for_admin(): void
    {
        $this->withToken($this->token('ADMIN'))->getJson('/api/kiem-thu/khong-vai-tro')
            ->assertForbidden()->assertExactJson([
                'success' => false,
                'message' => 'Bạn không có quyền thực hiện thao tác này.',
                'errors' => null,
            ]);
    }
}
