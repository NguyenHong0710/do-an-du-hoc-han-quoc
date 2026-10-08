<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuHoSoCaNhanRequest;
use App\Http\Requests\TaoHocSinhRequest;
use App\Http\Resources\HocSinhResource;
use App\Models\HocSinh;
use App\Support\QuyTacHoSoHocSinh;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class HoSoCaNhanController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->khongNhanId($request);

        return $this->response($request->user()->hocSinh()->firstOrFail(), 'Hồ sơ cá nhân của bạn.');
    }

    public function update(LuuHoSoCaNhanRequest $request): JsonResponse
    {
        return $this->luu($request, false);
    }

    public function hoanTat(LuuHoSoCaNhanRequest $request): JsonResponse
    {
        return $this->luu($request, true);
    }

    private function luu(LuuHoSoCaNhanRequest $request, bool $hoanTat): JsonResponse
    {
        $data = $request->validated();
        try {
            $hocSinh = DB::transaction(function () use ($request, $data, $hoanTat) {
                $hocSinh = $request->user()->hocSinh()->lockForUpdate()->firstOrFail();
                // Match the Admin lock order and recheck account status after waiting.
                $account = $hocSinh->nguoiDung()->lockForUpdate()->firstOrFail();
                if ($account->role !== 'STUDENT' || $account->trang_thai !== 'HOAT_DONG') {
                    throw new AuthenticationException(guards: ['api']);
                }
                if (! $hocSinh->cho_phep_chinh_sua) {
                    throw new HttpResponseException(response()->json([
                        'success' => false,
                        'message' => 'Quyền chỉnh sửa hồ sơ đã bị khóa. Bạn vẫn có thể xem hồ sơ; thông tin vừa nhập chưa được lưu.',
                        'errors' => null,
                    ], 403));
                }
                QuyTacHoSoHocSinh::kiemTraPhienBan($hocSinh, (int) $data['phien_ban_hien_tai']);
                $fields = Arr::only($data, array_keys(QuyTacHoSoHocSinh::rules()));
                $state = array_replace($hocSinh->getAttributes(), $fields);
                $rules = $hoanTat ? QuyTacHoSoHocSinh::hoanTatRules($hocSinh->id) : QuyTacHoSoHocSinh::rules($hocSinh->id);
                Validator::make($state, $rules, $request->messages(), $request->attributes())->validate();
                $errors = TaoHocSinhRequest::loiHocTap($state);
                foreach (QuyTacHoSoHocSinh::DANH_MUC as $field => $table) {
                    if (isset($fields[$field]) && (int) $fields[$field] !== $hocSinh->$field) {
                        $category = DB::table($table)->where('id', $fields[$field])->sharedLock()->first();
                        if (! $category || $category->trang_thai !== 'HOAT_DONG') {
                            $errors[$field] = 'Danh mục đã ngừng hoạt động, không thể chọn mới. Bạn có thể giữ lựa chọn cũ hoặc chọn danh mục đang hoạt động.';
                        }
                    }
                }
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }
                $hocSinh->fill($fields);
                if ($hoanTat) {
                    $hocSinh->hoan_tat_luc = now();
                    $hocSinh->cho_phep_chinh_sua = false;
                }
                $hocSinh->phien_ban_ho_so++;
                $hocSinh->save();

                return $hocSinh;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['cccd' => ['CCCD đã được sử dụng.']]);
        }

        return $this->response($hocSinh, $hoanTat
            ? 'Đã hoàn tất thông tin và khóa chỉnh sửa. Thông tin chưa được Admin xác minh.'
            : 'Đã lưu nháp hồ sơ cá nhân.');
    }

    public function danhMuc(Request $request): JsonResponse
    {
        $this->khongNhanId($request);
        $hocSinh = $request->user()->hocSinh()->firstOrFail();
        $data = [];
        foreach ([
            ['systems', 'he_du_hoc', 'he_du_hoc_mong_muon_id', 'ma_he', 'ten_he'],
            ['industries', 'nganh_hoc', 'nganh_mong_muon_id', 'ma_nganh', 'ten_nganh'],
            ['regions', 'khu_vuc', 'khu_vuc_mong_muon_id', 'ma_khu_vuc', 'ten_khu_vuc'],
        ] as [$key, $table, $field, $code, $name]) {
            $data[$key] = DB::table($table)
                ->where(fn ($query) => $query->where('trang_thai', 'HOAT_DONG')->orWhere('id', $hocSinh->$field))
                ->orderBy($name)->get(['id', $code, $name, 'trang_thai']);
        }

        return response()->json(['success' => true, 'message' => 'Danh mục nguyện vọng.', 'data' => $data])
            ->header('Cache-Control', 'no-store');
    }

    private function khongNhanId(Request $request): void
    {
        $request->validate(['id' => ['missing'], 'hoc_sinh_id' => ['missing'], 'nguoi_dung_id' => ['missing']]);
    }

    private function response(HocSinh $hocSinh, string $message): JsonResponse
    {
        return response()->json([
            'success' => true, 'message' => $message,
            'data' => new HocSinhResource($hocSinh->load(QuyTacHoSoHocSinh::QUAN_HE)),
        ])->header('Cache-Control', 'no-store');
    }
}
