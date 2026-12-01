<?php

namespace App\Http\Controllers;

use App\Http\Requests\CapNhatHocSinhRequest;
use App\Http\Requests\CapNhatQuyenChinhSuaHocSinhRequest;
use App\Http\Requests\CapNhatTrangThaiHocSinhRequest;
use App\Http\Requests\TaoHocSinhRequest;
use App\Http\Resources\HocSinhResource;
use App\Models\HocSinh;
use App\Models\NguoiDung;
use App\Support\PhienJwt;
use App\Support\QuyTacHoSoHocSinh;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HocSinhController extends Controller
{
    private const QUAN_HE = ['nguoiDung', 'heDuHocMongMuon', 'nganhMongMuon', 'khuVucMongMuon'];

    private function hocSinhStudent(): Builder
    {
        return HocSinh::whereHas('nguoiDung', fn ($query) => $query->where('role', 'STUDENT'));
    }

    public function index(Request $request): JsonResponse
    {
        if (is_string($request->input('search'))) {
            $request->merge(['search' => trim($request->input('search'))]);
        }
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'trang_thai' => ['nullable', Rule::in(['HOAT_DONG', 'BI_KHOA'])],
            'he_du_hoc_mong_muon_id' => ['nullable', 'integer', 'exists:he_du_hoc,id'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = $this->hocSinhStudent()->with(self::QUAN_HE);
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($query) => $query->whereRaw("ho_ten LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("so_dien_thoai LIKE ? ESCAPE '!'", [$search])
                ->orWhereHas('nguoiDung', fn ($account) => $account->whereRaw("email LIKE ? ESCAPE '!'", [$search])));
        }
        if ($filters['trang_thai'] ?? null) {
            $query->whereHas('nguoiDung', fn ($account) => $account->where('trang_thai', $filters['trang_thai']));
        }
        if ($filters['he_du_hoc_mong_muon_id'] ?? null) {
            $query->where('he_du_hoc_mong_muon_id', $filters['he_du_hoc_mong_muon_id']);
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'message' => 'Danh sách học sinh.',
            'data' => [
                'items' => HocSinhResource::collection($page->getCollection())->resolve($request),
                'pagination' => [
                    'current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                    'total' => $page->total(), 'last_page' => $page->lastPage(),
                ],
            ],
        ]);
    }

    public function store(TaoHocSinhRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $hocSinh = DB::transaction(function () use ($data) {
                $nguoiDung = new NguoiDung;
                $nguoiDung->email = $data['email'];
                $nguoiDung->password = Hash::make($data['password']);
                $nguoiDung->role = 'STUDENT';
                $nguoiDung->trang_thai = 'HOAT_DONG';
                $nguoiDung->save();

                return $nguoiDung->hocSinh()->create(Arr::except($data, ['email', 'password', 'password_confirmation']));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->loiTrungDuLieu();
        }

        return $this->response($hocSinh->refresh(), 'Tạo học sinh thành công.', 201);
    }

    public function showForDossier(Request $request, string $hoSo): JsonResponse
    {
        $file = \App\Support\QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $student = $this->hocSinhStudent()->findOrFail($file->hoc_sinh_id);

        return $this->response($student, 'Thông tin học sinh thuộc hồ sơ được phân công.');
    }

    public function show(string $id): JsonResponse
    {
        return $this->response($this->hocSinhStudent()->findOrFail($id), 'Thông tin học sinh.');
    }

    public function update(CapNhatHocSinhRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        try {
            $hocSinh = DB::transaction(function () use ($data, $id) {
                $hocSinh = $this->hocSinhStudent()->lockForUpdate()->findOrFail($id);
                QuyTacHoSoHocSinh::kiemTraPhienBan($hocSinh, (int) $data['phien_ban_hien_tai']);
                // Recheck the resulting GPA/declaration data after acquiring the row lock.
                $errors = TaoHocSinhRequest::loiHocTap(array_replace($hocSinh->getAttributes(), $data));
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }
                $nguoiDung = $hocSinh->nguoiDung()->where('role', 'STUDENT')->lockForUpdate()->firstOrFail();
                if (array_key_exists('email', $data)) {
                    $nguoiDung->email = $data['email'];
                }
                $hocSinh->fill(Arr::only($data, array_keys(QuyTacHoSoHocSinh::rules())));
                if ($hocSinh->isDirty()) {
                    // Study constraints have already passed above. Check the full resulting
                    // profile, while still allowing incomplete Admin updates to be saved.
                    $state = array_replace($hocSinh->getRawOriginal(), Arr::only($data, array_keys(QuyTacHoSoHocSinh::rules())));
                    $dayDu = Validator::make($state, QuyTacHoSoHocSinh::hoanTatRules($hocSinh->id))->passes();
                    $hocSinh->hoan_tat_luc = $dayDu ? ($hocSinh->hoan_tat_luc ?? now()) : null;
                }
                if ($hocSinh->isDirty() || $nguoiDung->isDirty('email')) {
                    $hocSinh->phien_ban_ho_so++;
                }
                $nguoiDung->save();
                $hocSinh->save();

                return $hocSinh;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->loiTrungDuLieu();
        }

        return $this->response($hocSinh, 'Cập nhật học sinh thành công.');
    }

    public function capNhatTrangThai(CapNhatTrangThaiHocSinhRequest $request, string $id): JsonResponse
    {
        $hocSinh = DB::transaction(function () use ($request, $id) {
            $hocSinh = $this->hocSinhStudent()->lockForUpdate()->findOrFail($id);
            $nguoiDung = $hocSinh->nguoiDung()->where('role', 'STUDENT')->lockForUpdate()->firstOrFail();
            $nguoiDung->trang_thai = $request->validated('trang_thai');
            $nguoiDung->save();

            if ($nguoiDung->trang_thai === 'BI_KHOA') {
                PhienJwt::thuHoi($nguoiDung->getKey());
            }

            return $hocSinh;
        });

        return $this->response($hocSinh, 'Cập nhật trạng thái tài khoản học sinh thành công.');
    }

    public function capNhatQuyenChinhSua(CapNhatQuyenChinhSuaHocSinhRequest $request, string $id): JsonResponse
    {
        $hocSinh = DB::transaction(function () use ($request, $id) {
            $hocSinh = $this->hocSinhStudent()->lockForUpdate()->findOrFail($id);
            QuyTacHoSoHocSinh::kiemTraPhienBan($hocSinh, (int) $request->validated('phien_ban_hien_tai'));
            $hocSinh->cho_phep_chinh_sua = (bool) $request->validated('cho_phep_chinh_sua');
            if ($hocSinh->cho_phep_chinh_sua) {
                $hocSinh->hoan_tat_luc = null;
            }
            if ($hocSinh->isDirty()) {
                $hocSinh->phien_ban_ho_so++;
                $hocSinh->save();
            }

            return $hocSinh;
        });

        return $this->response($hocSinh, 'Đã cập nhật quyền chỉnh sửa hồ sơ cá nhân.');
    }

    private function response(HocSinh $hocSinh, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new HocSinhResource($hocSinh->load(self::QUAN_HE)),
        ], $status);
    }

    private function loiTrungDuLieu(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => ['Email hoặc CCCD đã được sử dụng.'],
            'cccd' => ['Email hoặc CCCD đã được sử dụng.'],
        ]);
    }
}
