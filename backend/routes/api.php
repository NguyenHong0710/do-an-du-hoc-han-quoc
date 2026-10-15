<?php

use App\Http\Controllers\Admin\NhanVienController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\ChuongTrinhTruongController;
use App\Http\Controllers\DangKyController;
use App\Http\Controllers\DangKyTruongController;
use App\Http\Controllers\GhiNhanDangKyTruongController;
use App\Http\Controllers\GiayToHoSoController;
use App\Http\Controllers\HeDuHocController;
use App\Http\Controllers\HocSinhController;
use App\Http\Controllers\HoSoCaNhanController;
use App\Http\Controllers\HoSoDuHocController;
use App\Http\Controllers\KetQuaDangKyTruongController;
use App\Http\Controllers\KhuVucController;
use App\Http\Controllers\LuaChonTruongController;
use App\Http\Controllers\NganhHocController;
use App\Http\Controllers\NopTruongController;
use App\Http\Controllers\PublicBannerController;
use App\Http\Controllers\PublicTruongController;
use App\Http\Controllers\TienDoHoSoController;
use App\Http\Controllers\TruongController;
use App\Http\Controllers\YeuCauGiayToTruongController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:dang-nhap');
Route::post('/register', DangKyController::class)->middleware('throttle:dang-ky');

Route::get('/public/banner', PublicBannerController::class);
Route::get('/ho-so-du-hoc/{hoSo}/tien-do', [TienDoHoSoController::class, 'show'])->whereNumber('hoSo')
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT']);
Route::patch('/ho-so-du-hoc/{hoSo}/tien-do/{tienDo}', [TienDoHoSoController::class, 'update'])->whereNumber(['hoSo', 'tienDo'])
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF']);
Route::get('/ho-so-du-hoc/{hoSo}/tien-do/{tienDo}/lich-su', [TienDoHoSoController::class, 'history'])->whereNumber(['hoSo', 'tienDo'])
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT']);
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

// C1 and B1 use scoped reads/writes; Part A above stays ADMIN-only.
Route::prefix('ho-so-du-hoc/{hoSo}/dang-ky-truong/{dangKy}/lan-nop')->whereNumber(['hoSo', 'dangKy'])
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
        Route::get('/ra-soat', [NopTruongController::class, 'review']);
        Route::get('/', [NopTruongController::class, 'index']);
        Route::post('/', [NopTruongController::class, 'store'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{lanNop}', [NopTruongController::class, 'show'])->whereNumber('lanNop');
        Route::get('/{lanNop}/phan-hoi', [NopTruongController::class, 'feedbacks'])->whereNumber('lanNop');
        Route::post('/{lanNop}/phan-hoi', [NopTruongController::class, 'feedback'])->whereNumber('lanNop')->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{lanNop}/phien-ban/{phienBan}/file', [NopTruongController::class, 'download'])->whereNumber(['lanNop', 'phienBan']);
    });

Route::prefix('ho-so-du-hoc/{hoSo}/dang-ky-truong/{dangKy}/giay-to')->whereNumber(['hoSo', 'dangKy'])
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
        Route::get('/', [YeuCauGiayToTruongController::class, 'index']);
        Route::get('/loai-giay-to', [YeuCauGiayToTruongController::class, 'types'])->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/', [YeuCauGiayToTruongController::class, 'store'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{yeuCau}', [YeuCauGiayToTruongController::class, 'show'])->whereNumber('yeuCau');
        Route::put('/{yeuCau}', [YeuCauGiayToTruongController::class, 'update'])->whereNumber('yeuCau')->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{yeuCau}/phien-ban-chung', [YeuCauGiayToTruongController::class, 'candidates'])->whereNumber('yeuCau')->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{yeuCau}/phien-ban', [YeuCauGiayToTruongController::class, 'versions'])->whereNumber('yeuCau');
        Route::get('/{yeuCau}/lich-su', [YeuCauGiayToTruongController::class, 'history'])->whereNumber('yeuCau');
        Route::get('/{yeuCau}/phien-ban/{phienBan}/file', [YeuCauGiayToTruongController::class, 'download'])->whereNumber(['yeuCau', 'phienBan']);
        Route::post('/{yeuCau}/phien-ban', [YeuCauGiayToTruongController::class, 'upload'])->whereNumber('yeuCau');
        Route::patch('/{yeuCau}/thao-tac', [YeuCauGiayToTruongController::class, 'act'])->whereNumber('yeuCau')->middleware('vai_tro:ADMIN,STAFF');
    });

Route::prefix('ho-so-du-hoc/{hoSo}/giay-to')->whereNumber('hoSo')
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
        Route::get('/', [GiayToHoSoController::class, 'index']);
        Route::post('/xac-nhan-danh-sach', [GiayToHoSoController::class, 'confirmList'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{giayTo}', [GiayToHoSoController::class, 'show'])->whereNumber('giayTo');
        Route::get('/{giayTo}/phien-ban', [GiayToHoSoController::class, 'versions'])->whereNumber('giayTo');
        Route::get('/{giayTo}/lich-su', [GiayToHoSoController::class, 'history'])->whereNumber('giayTo');
        Route::get('/{giayTo}/phien-ban/{phienBan}/file', [GiayToHoSoController::class, 'download'])->whereNumber(['giayTo', 'phienBan']);
        Route::post('/{giayTo}/phien-ban', [GiayToHoSoController::class, 'upload'])->whereNumber('giayTo');
        Route::patch('/{giayTo}/thao-tac', [GiayToHoSoController::class, 'act'])->whereNumber('giayTo')->middleware('vai_tro:ADMIN,STAFF');
    });

Route::middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
    Route::get('/ho-so-dang-ky', [DangKyTruongController::class, 'hoSo']);
    Route::prefix('ho-so-du-hoc/{hoSo}/dang-ky-truong')->whereNumber('hoSo')->group(function () {
        Route::get('/', [DangKyTruongController::class, 'index']);
        Route::get('/chuong-trinh', [DangKyTruongController::class, 'chuongTrinh'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/lua-chon-chinh-thuc', [LuaChonTruongController::class, 'show']);
        Route::patch('/lua-chon-chinh-thuc', [LuaChonTruongController::class, 'update'])->middleware('vai_tro:ADMIN');
        Route::post('/', [DangKyTruongController::class, 'store'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{dangKy}', [DangKyTruongController::class, 'show'])->whereNumber('dangKy');
        Route::get('/{dangKy}/lich-su', [DangKyTruongController::class, 'lichSu'])->whereNumber('dangKy');
        Route::patch('/{dangKy}/rut', [DangKyTruongController::class, 'rut'])->whereNumber('dangKy')->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/{dangKy}/ket-qua', [KetQuaDangKyTruongController::class, 'update'])->whereNumber('dangKy')->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/{dangKy}/ghi-nhan', [GhiNhanDangKyTruongController::class, 'update'])->whereNumber('dangKy')->middleware('vai_tro:ADMIN,STAFF');
    });
});

foreach (['nganh-hoc' => NganhHocController::class, 'truong' => TruongController::class, 'chuong-trinh-truong' => ChuongTrinhTruongController::class] as $prefix => $controller) {
    Route::prefix($prefix)->middleware(['auth:api', 'jwt.hoat_dong'])->group(function () use ($controller) {
        Route::get('/', [$controller, 'index'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{id}', [$controller, 'show'])->whereNumber('id')->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/', [$controller, 'store'])->middleware('vai_tro:ADMIN');
        Route::put('/{id}', [$controller, 'update'])->whereNumber('id')->middleware('vai_tro:ADMIN');
    });
}
