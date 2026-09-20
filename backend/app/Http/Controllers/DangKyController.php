<?php

namespace App\Http\Controllers;

use App\Http\Requests\DangKyRequest;
use App\Models\NguoiDung;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class DangKyController extends Controller
{
    public function __invoke(DangKyRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($data) {
                $nguoiDung = new NguoiDung;
                $nguoiDung->email = $data['email'];
                $nguoiDung->password = Hash::make($data['password']);
                $nguoiDung->role = 'STUDENT';
                $nguoiDung->trang_thai = 'HOAT_DONG';
                $nguoiDung->save();

                $nguoiDung->hocSinh()->create([
                    'ho_ten' => $data['ho_ten'],
                    'so_dien_thoai' => $data['so_dien_thoai'] ?? null,
                ]);
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Handle simultaneous requests that pass the initial unique validation.
            if (! NguoiDung::where('email', $data['email'])->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => ['Email đã được sử dụng.']]);
        }

        // Registration never creates a session or token, or returns a password.
        return response()->json([
            'success' => true,
            'message' => 'Đăng ký thành công. Vui lòng đăng nhập bằng tài khoản vừa tạo.',
            'data' => null,
        ], 201)->header('Cache-Control', 'no-store');
    }
}
