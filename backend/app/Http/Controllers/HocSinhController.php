<?php

namespace App\Http\Controllers;

use App\Http\Requests\CapNhatHocSinhRequest;
use App\Http\Requests\TaoHocSinhRequest;
use App\Http\Resources\HocSinhResource;
use App\Models\HocSinh;
use App\Models\NguoiDung;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'he_du_hoc_mong_muon_id' => ['nullable', 'integer', 'exists:he_du_hoc,id'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = $this->hocSinhStudent()->with(self::QUAN_HE);
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($query) => $query->whereRaw("ho_ten LIKE ? ESCAPE '!'", [$search])
                ->orWhereHas('nguoiDung', fn ($account) => $account->whereRaw("email LIKE ? ESCAPE '!'", [$search])));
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

                return $nguoiDung->hocSinh()->create(Arr::except($data, ['email', 'password']));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->loiTrungDuLieu();
        }

        return $this->response($hocSinh->refresh(), 'Tạo học sinh thành công.', 201);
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
                // Recheck the resulting GPA/declaration data after acquiring the row lock.
                $errors = TaoHocSinhRequest::loiHocTap(array_replace($hocSinh->getAttributes(), $data));
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }
                $nguoiDung = $hocSinh->nguoiDung()->where('role', 'STUDENT')->lockForUpdate()->firstOrFail();
                if (array_key_exists('email', $data)) {
                    $nguoiDung->email = $data['email'];
                }
                if (($data['password'] ?? '') !== '') {
                    $nguoiDung->password = Hash::make($data['password']);
                }
                $nguoiDung->save();
                $hocSinh->fill(Arr::except($data, ['email', 'password']))->save();

                return $hocSinh;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->loiTrungDuLieu();
        }

        return $this->response($hocSinh, 'Cập nhật học sinh thành công.');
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
