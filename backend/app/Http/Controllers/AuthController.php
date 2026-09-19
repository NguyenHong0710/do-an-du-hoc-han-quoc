<?php

namespace App\Http\Controllers;

use App\Http\Requests\DangNhapRequest;
use App\Models\NguoiDung;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(DangNhapRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $nguoiDung = NguoiDung::where('email', $credentials['email'])->first();

        if (! $nguoiDung || ! Hash::check($credentials['password'], $nguoiDung->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email hoặc mật khẩu không đúng.',
                'errors' => null,
            ], 401);
        }

        if ($nguoiDung->trang_thai !== 'HOAT_DONG') {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản đã bị khóa.',
                'errors' => null,
            ], 403);
        }

        $token = $nguoiDung->createToken('dang-nhap');

        return response()->json([
            'success' => true,
            'message' => 'Đăng nhập thành công.',
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'nguoi_dung' => $nguoiDung->only(['id', 'email', 'role', 'trang_thai']),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Thông tin tài khoản hiện tại.',
            'data' => [
                'nguoi_dung' => $request->user()->only(['id', 'email', 'role', 'trang_thai']),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Đăng xuất thành công.',
            'data' => null,
        ]);
    }
}
