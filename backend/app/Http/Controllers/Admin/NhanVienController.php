<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CapNhatNhanVienRequest;
use App\Http\Requests\Admin\CapNhatTrangThaiNhanVienRequest;
use App\Http\Requests\Admin\TaoNhanVienRequest;
use App\Http\Resources\NhanVienResource;
use App\Models\NguoiDung;
use App\Models\NhanVien;
use App\Support\PhienJwt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NhanVienController extends Controller
{
    private const TRUONG_NHAN_VIEN = ['ho_ten', 'ma_nhan_vien', 'so_dien_thoai', 'ngay_vao_lam', 'trang_thai', 'ghi_chu'];

    private function nhanVienStaff(): Builder
    {
        return NhanVien::query()->whereHas('nguoiDung', fn ($query) => $query->where('role', 'STAFF'));
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'trang_thai' => ['nullable', Rule::in(['DANG_LAM', 'NGHI_LAM'])],
            'trang_thai_tai_khoan' => ['nullable', Rule::in(['HOAT_DONG', 'BI_KHOA'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = $this->nhanVienStaff()->with('nguoiDung');

        if (($filters['search'] ?? '') !== '') {
            // Treat SQL wildcard characters as literal search text on SQLite/MariaDB.
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(function (Builder $query) use ($search) {
                $query->whereRaw("ho_ten LIKE ? ESCAPE '!'", [$search])
                    ->orWhereRaw("ma_nhan_vien LIKE ? ESCAPE '!'", [$search])
                    ->orWhereHas('nguoiDung', fn ($account) => $account->whereRaw("email LIKE ? ESCAPE '!'", [$search]));
            });
        }
        if ($filters['trang_thai'] ?? null) {
            $query->where('trang_thai', $filters['trang_thai']);
        }
        if ($filters['trang_thai_tai_khoan'] ?? null) {
            $query->whereHas('nguoiDung', fn ($account) => $account->where('trang_thai', $filters['trang_thai_tai_khoan']));
        }

        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Danh sách nhân viên.',
            'data' => [
                'items' => NhanVienResource::collection($page->getCollection())->resolve($request),
                'pagination' => Arr::only($page->toArray(), ['current_page', 'per_page', 'total', 'last_page']),
            ],
        ]);
    }

    public function store(TaoNhanVienRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $nhanVien = DB::transaction(function () use ($data) {
                $nguoiDung = new NguoiDung;
                $nguoiDung->email = $data['email'];
                $nguoiDung->password = Hash::make($data['password']);
                $nguoiDung->role = 'STAFF';
                $nguoiDung->trang_thai = 'HOAT_DONG';
                $nguoiDung->save();

                return $nguoiDung->nhanVien()->create(Arr::only($data, self::TRUONG_NHAN_VIEN));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->loiTrungDuLieu();
        }

        return $this->response($nhanVien->refresh()->load('nguoiDung'), 'Tạo nhân viên thành công.', 201);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response($this->nhanVienStaff()->with('nguoiDung')->findOrFail($id), 'Thông tin nhân viên.');
    }

    public function update(CapNhatNhanVienRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        try {
            $nhanVien = DB::transaction(function () use ($data, $id) {
                $nhanVien = $this->nhanVienStaff()->lockForUpdate()->findOrFail($id);
                $nguoiDung = $nhanVien->nguoiDung()->where('role', 'STAFF')->lockForUpdate()->firstOrFail();
                if (array_key_exists('email', $data)) {
                    $nguoiDung->email = $data['email'];
                }
                if (($data['password'] ?? '') !== '') {
                    $nguoiDung->password = Hash::make($data['password']);
                }
                $nguoiDung->save();
                $nhanVien->fill(Arr::only($data, self::TRUONG_NHAN_VIEN))->save();

                if (($data['password'] ?? '') !== '') {
                    // Revoke only after both records save; a cache failure rolls back the reset.
                    PhienJwt::thuHoi($nguoiDung->getKey());
                }

                return $nhanVien;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->loiTrungDuLieu();
        }

        return $this->response($nhanVien->load('nguoiDung'), 'Cập nhật nhân viên thành công.');
    }

    public function capNhatTrangThai(CapNhatTrangThaiNhanVienRequest $request, string $id): JsonResponse
    {
        $nhanVien = DB::transaction(function () use ($request, $id) {
            $nhanVien = $this->nhanVienStaff()->lockForUpdate()->findOrFail($id);
            $nguoiDung = $nhanVien->nguoiDung()->where('role', 'STAFF')->lockForUpdate()->firstOrFail();
            $nguoiDung->trang_thai = $request->validated('trang_thai');
            $nguoiDung->save();

            if ($nguoiDung->trang_thai === 'BI_KHOA') {
                PhienJwt::thuHoi($nguoiDung->getKey());
            }

            return $nhanVien;
        });

        return $this->response($nhanVien->load('nguoiDung'), 'Cập nhật trạng thái tài khoản thành công.');
    }

    private function response(NhanVien $nhanVien, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new NhanVienResource($nhanVien),
        ], $status);
    }

    private function loiTrungDuLieu(): ValidationException
    {
        // A concurrent request can pass validation before the UNIQUE constraint wins.
        return ValidationException::withMessages([
            'email' => ['Email hoặc mã nhân viên đã được sử dụng.'],
            'ma_nhan_vien' => ['Email hoặc mã nhân viên đã được sử dụng.'],
        ]);
    }
}
