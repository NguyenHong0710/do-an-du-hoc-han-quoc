<?php

use App\Http\Controllers\Admin\NhanVienController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\ChuongTrinhTruongController;
use App\Http\Controllers\DangKyController;
use App\Http\Controllers\HeDuHocController;
use App\Http\Controllers\HocSinhController;
use App\Http\Controllers\HoSoCaNhanController;
use App\Http\Controllers\HoSoDuHocController;
use App\Http\Controllers\KhuVucController;
use App\Http\Controllers\NganhHocController;
use App\Http\Controllers\PublicBannerController;
use App\Http\Controllers\PublicTruongController;
use App\Http\Controllers\TruongController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:dang-nhap');
Route::post('/register', DangKyController::class)->middleware('throttle:dang-ky');

Route::get('/public/banner', PublicBannerController::class);
Route::get('/public/truong', [PublicTruongController::class, 'index']);
Route::get('/public/truong/{id}', [PublicTruongController::class, 'show'])->whereNumber('id');
Route::get('/he-du-hoc', [HeDuHocController::class, 'index'])
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF']);
Route::prefix('khu-vuc')->middleware(['auth:api', 'jwt.hoat_dong'])->group(function () {
    Route::get('/', [KhuVucController::class, 'index'])->middleware('vai_tro:ADMIN,STAFF');
    Route::get('/{id}', [KhuVucController::class, 'show'])->whereNumber('id')->middleware('vai_tro:ADMIN,STAFF');
    Route::post('/', [KhuVucController::class, 'store'])->middleware('vai_tro:ADMIN');
    Route::put('/{id}', [KhuVucController::class, 'update'])->whereNumber('id')->middleware('vai_tro:ADMIN');
});

Route::prefix('banner')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN'])->group(function () {
    Route::get('/', [BannerController::class, 'index']);
    Route::post('/', [BannerController::class, 'store']);
    Route::get('/{id}', [BannerController::class, 'show'])->whereNumber('id');
    Route::put('/{id}', [BannerController::class, 'update'])->whereNumber('id');
});

Route::middleware(['auth:api', 'jwt.hoat_dong'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
});

Route::prefix('admin/nhan-vien')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN'])->group(function () {
    Route::get('/', [NhanVienController::class, 'index']);
    Route::post('/', [NhanVienController::class, 'store']);
    Route::get('/{id}', [NhanVienController::class, 'show'])->whereNumber('id');
    Route::put('/{id}', [NhanVienController::class, 'update'])->whereNumber('id');
    Route::patch('/{id}/trang-thai', [NhanVienController::class, 'capNhatTrangThai'])->whereNumber('id');
});

Route::prefix('hoc-sinh')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN'])->group(function () {
    Route::get('/', [HocSinhController::class, 'index']);
    Route::post('/', [HocSinhController::class, 'store']);
    Route::get('/{id}', [HocSinhController::class, 'show'])->whereNumber('id');
    Route::put('/{id}', [HocSinhController::class, 'update'])->whereNumber('id');
    Route::patch('/{id}/trang-thai', [HocSinhController::class, 'capNhatTrangThai'])->whereNumber('id');
    Route::patch('/{id}/quyen-chinh-sua', [HocSinhController::class, 'capNhatQuyenChinhSua'])->whereNumber('id');
});

Route::prefix('student/ho-so-ca-nhan')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:STUDENT'])->group(function () {
    Route::get('/', [HoSoCaNhanController::class, 'show']);
    Route::patch('/', [HoSoCaNhanController::class, 'update']);
    Route::post('/hoan-tat', [HoSoCaNhanController::class, 'hoanTat']);
    Route::get('/danh-muc', [HoSoCaNhanController::class, 'danhMuc']);
});

Route::prefix('ho-so-du-hoc')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN'])->group(function () {
    Route::get('/', [HoSoDuHocController::class, 'index']);
    Route::post('/', [HoSoDuHocController::class, 'store']);
    Route::get('/{id}', [HoSoDuHocController::class, 'show'])->whereNumber('id');
    Route::put('/{id}', [HoSoDuHocController::class, 'update'])->whereNumber('id');
    Route::patch('/{id}/trang-thai', [HoSoDuHocController::class, 'capNhatTrangThai'])->whereNumber('id');
});

foreach (['nganh-hoc' => NganhHocController::class, 'truong' => TruongController::class, 'chuong-trinh-truong' => ChuongTrinhTruongController::class] as $prefix => $controller) {
    Route::prefix($prefix)->middleware(['auth:api', 'jwt.hoat_dong'])->group(function () use ($controller) {
        Route::get('/', [$controller, 'index'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{id}', [$controller, 'show'])->whereNumber('id')->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/', [$controller, 'store'])->middleware('vai_tro:ADMIN');
        Route::put('/{id}', [$controller, 'update'])->whereNumber('id')->middleware('vai_tro:ADMIN');
    });
}
