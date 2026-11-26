<?php

use App\Http\Controllers\Admin\NhanVienController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\DanhMucTinController;
use App\Http\Controllers\DichVuController;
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
use App\Http\Controllers\PublicDichVuController;
use App\Http\Controllers\PublicNoiDungTrangController;
use App\Http\Controllers\PublicTinTucController;
use App\Http\Controllers\NoiDungTrangController;
use App\Http\Controllers\PublicTruongController;
use App\Http\Controllers\TienDoHoSoController;
use App\Http\Controllers\TinTucController;
use App\Http\Controllers\TruongController;
use App\Http\Controllers\YeuCauGiayToTruongController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:dang-nhap');
Route::post('/register', DangKyController::class)->middleware('throttle:dang-ky');
Route::post('/webhooks/sepay', \App\Http\Controllers\SePayWebhookController::class);

Route::get('/public/banner', PublicBannerController::class);
Route::get('/public/noi-dung/{maTrang}', [PublicNoiDungTrangController::class, 'show'])->whereIn('maTrang', ['GIOI_THIEU', 'LIEN_HE']);
Route::get('/public/dich-vu', [PublicDichVuController::class, 'index']);
Route::get('/public/dich-vu/{duongDan}', [PublicDichVuController::class, 'show']);
Route::get('/public/danh-muc-tin', [PublicTinTucController::class, 'categories']);
Route::get('/public/tin-tuc', [PublicTinTucController::class, 'index']);
Route::get('/public/tin-tuc/{duongDan}', [PublicTinTucController::class, 'show']);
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

Route::prefix('noi-dung')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN'])->group(function () {
    Route::get('/trang', [NoiDungTrangController::class, 'index']);
    Route::post('/trang', [NoiDungTrangController::class, 'store']);
    Route::get('/trang/theo-ma/{maTrang}', [NoiDungTrangController::class, 'showByCode'])->whereIn('maTrang', ['GIOI_THIEU', 'LIEN_HE']);
    Route::get('/trang/{id}', [NoiDungTrangController::class, 'show'])->whereNumber('id');
    Route::put('/trang/{id}', [NoiDungTrangController::class, 'update'])->whereNumber('id');
    Route::get('/dich-vu', [DichVuController::class, 'index']);
    Route::post('/dich-vu', [DichVuController::class, 'store']);
    Route::get('/dich-vu/{id}', [DichVuController::class, 'show'])->whereNumber('id');
    Route::put('/dich-vu/{id}', [DichVuController::class, 'update'])->whereNumber('id');
    Route::delete('/dich-vu/{id}', [DichVuController::class, 'destroy'])->whereNumber('id');
    Route::get('/danh-muc-tin', [DanhMucTinController::class, 'index']);
    Route::post('/danh-muc-tin', [DanhMucTinController::class, 'store']);
    Route::get('/danh-muc-tin/{id}', [DanhMucTinController::class, 'show'])->whereNumber('id');
    Route::put('/danh-muc-tin/{id}', [DanhMucTinController::class, 'update'])->whereNumber('id');
    Route::delete('/danh-muc-tin/{id}', [DanhMucTinController::class, 'destroy'])->whereNumber('id');
    Route::get('/tin-tuc', [TinTucController::class, 'index']);
    Route::post('/tin-tuc', [TinTucController::class, 'store']);
    Route::get('/tin-tuc/{id}', [TinTucController::class, 'show'])->whereNumber('id');
    Route::put('/tin-tuc/{id}', [TinTucController::class, 'update'])->whereNumber('id');
    Route::delete('/tin-tuc/{id}', [TinTucController::class, 'destroy'])->whereNumber('id');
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
Route::prefix('ho-so-du-hoc/{hoSo}/giay-to-bo-sung')->whereNumber('hoSo')
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
        Route::get('/', [\App\Http\Controllers\GiayToBoSungController::class, 'index']);
        Route::post('/', [\App\Http\Controllers\GiayToBoSungController::class, 'store'])->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/{yeuCau}/xac-nhan-gui', [\App\Http\Controllers\GiayToBoSungController::class, 'send'])->whereNumber('yeuCau')->middleware('vai_tro:ADMIN,STAFF');
    });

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
        Route::get('/quy-trinh-buoc-03', [GiayToHoSoController::class, 'workflow']);
        Route::patch('/checklist', [GiayToHoSoController::class, 'checklist'])->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/tai-scan-theo-lo', [GiayToHoSoController::class, 'uploadBatch']);
        Route::patch('/duyet-theo-lo', [GiayToHoSoController::class, 'reviewBatch'])->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/nhan-ban-theo-lo', [GiayToHoSoController::class, 'receiveBatch'])->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/dich-thuat-cong-chung', [GiayToHoSoController::class, 'processBatch'])->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/bo-tem', [GiayToHoSoController::class, 'stampSet'])->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/{giayTo}/yeu-cau-nop', [GiayToHoSoController::class, 'requestSubmission'])->whereNumber('giayTo')->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/{giayTo}/yeu-cau-ban-giay', [GiayToHoSoController::class, 'requestPaper'])->whereNumber('giayTo')->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/{giayTo}/buoc-03', [GiayToHoSoController::class, 'workflowUpdate'])->whereNumber('giayTo')->middleware('vai_tro:ADMIN,STAFF');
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
    Route::get('/ho-so-du-hoc/{hoSo}/buoc-02', [\App\Http\Controllers\Buoc02Controller::class, 'show'])->whereNumber('hoSo');
    Route::get('/ho-so-du-hoc/{hoSo}/buoc-02/lich-su', [\App\Http\Controllers\Buoc02Controller::class, 'history'])->whereNumber('hoSo');
    Route::patch('/ho-so-du-hoc/{hoSo}/buoc-02', [\App\Http\Controllers\Buoc02Controller::class, 'update'])->whereNumber('hoSo');
    Route::get('/ho-so-du-hoc/{hoSo}/buoc-02/chuong-trinh', [DangKyTruongController::class, 'chuongTrinh'])->whereNumber('hoSo');
    Route::get('/ho-so-dang-ky', [DangKyTruongController::class, 'hoSo']);
    Route::get('/thong-bao', [\App\Http\Controllers\ThongBaoController::class, 'index']);
    Route::patch('/thong-bao/{id}/da-doc', [\App\Http\Controllers\ThongBaoController::class, 'read'])->whereNumber('id');
    Route::prefix('ho-so-du-hoc/{hoSo}/dang-ky-truong')->whereNumber('hoSo')->group(function () {
        Route::get('/', [DangKyTruongController::class, 'index']);
        Route::get('/chuong-trinh', [DangKyTruongController::class, 'chuongTrinh'])->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/quy-trinh', [\App\Http\Controllers\QuyTrinhTruongController::class, 'show']);
        Route::post('/nop-theo-lo', [\App\Http\Controllers\QuyTrinhTruongController::class, 'submitBatch'])->middleware('vai_tro:ADMIN,STAFF');
        Route::patch('/{dangKy}/quy-trinh', [\App\Http\Controllers\QuyTrinhTruongController::class, 'update'])->whereNumber('dangKy')->middleware('vai_tro:ADMIN,STAFF');
        Route::post('/{dangKy}/quy-trinh/tep', [\App\Http\Controllers\QuyTrinhTruongController::class, 'upload'])->whereNumber('dangKy');
        Route::get('/{dangKy}/quy-trinh/tep/{tep}', [\App\Http\Controllers\QuyTrinhTruongController::class, 'download'])->whereNumber('dangKy')->whereUuid('tep');
        Route::get('/{dangKy}/quy-trinh/lich-su', [\App\Http\Controllers\QuyTrinhTruongController::class, 'history'])->whereNumber('dangKy');
        Route::get('/lua-chon-chinh-thuc', [LuaChonTruongController::class, 'show']);
        Route::patch('/lua-chon-chinh-thuc', [LuaChonTruongController::class, 'update'])->middleware('vai_tro:ADMIN,STAFF,STUDENT');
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

Route::get('ho-so-du-hoc/{hoSo}/nhat-ky', [\App\Http\Controllers\NhatKyHoSoController::class, 'index'])->whereNumber('hoSo')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT']);

Route::prefix('ho-so-du-hoc/{hoSo}/hop-dong')->whereNumber('hoSo')
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
        $controller = \App\Http\Controllers\HopDongController::class;
        Route::get('/', [$controller, 'index']);
        Route::post('/', [$controller, 'store'])->middleware('vai_tro:ADMIN');
        Route::post('/{hopDong}/tep', [$controller, 'upload'])->whereNumber('hopDong');
        Route::post('/{hopDong}/thao-tac', [$controller, 'act'])->whereNumber('hopDong')->middleware('vai_tro:ADMIN,STAFF');
        Route::get('/{hopDong}/tep/{tep}/{index}', [$controller, 'download'])->whereNumber(['hopDong', 'tep', 'index']);
    });

Route::prefix('ho-so-du-hoc/{hoSo}/thanh-toan')->whereNumber('hoSo')
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN,STAFF,STUDENT'])->group(function () {
        $controller = \App\Http\Controllers\ThanhToanController::class;
        Route::get('/', [$controller, 'index']);
        Route::post('/xem-truoc', [$controller, 'quote'])->middleware('vai_tro:ADMIN')->middleware(\App\Http\Middleware\PaymentIntakeGate::class);
        Route::get('/ho-tro', [\App\Http\Controllers\HoTroThanhToanController::class, 'index']);
        Route::post('/ho-tro', [\App\Http\Controllers\HoTroThanhToanController::class, 'store']);
        Route::post('/ho-tro/{support}', [\App\Http\Controllers\HoTroThanhToanController::class, 'update'])->whereNumber('support')->middleware('vai_tro:ADMIN');
        Route::post('/gui', [$controller, 'send'])->middleware('vai_tro:ADMIN')->middleware(\App\Http\Middleware\PaymentIntakeGate::class);
        Route::get('/doi-soat', [$controller, 'reconcile'])->middleware('vai_tro:ADMIN');
        Route::post('/doi-soat/{transaction}/ghi-chu', [$controller, 'reconcileNote'])->whereNumber('transaction')->middleware('vai_tro:ADMIN');
        Route::post('/doi-soat/{transaction}/xu-ly', [$controller, 'resolve'])->whereNumber('transaction')->middleware('vai_tro:ADMIN');
        Route::post('/{notice}/webhook-that-lac', [$controller, 'missingWebhook'])->whereNumber('notice')->middleware('vai_tro:ADMIN');
        Route::get('/{notice}/checkout', [$controller, 'checkout'])->whereNumber('notice')->middleware(\App\Http\Middleware\PaymentIntakeGate::class);
    });

Route::get('thanh-toan/cong-no', [\App\Http\Controllers\CongNoThanhToanController::class, 'index'])->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN']);
Route::get('thanh-toan/giao-dich', [\App\Http\Controllers\CongNoThanhToanController::class, 'transactions'])->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN']);

Route::prefix('thanh-toan/nghiem-thu')->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN'])->group(function () {
    Route::get('/', [\App\Http\Controllers\NghiemThuSePayController::class, 'index']);
    Route::post('/', [\App\Http\Controllers\NghiemThuSePayController::class, 'store']);
    Route::post('/{id}/xac-minh-mb', [\App\Http\Controllers\NghiemThuSePayController::class, 'confirm'])->whereNumber('id');
});

// All chat APIs require a valid active account. No dossier/contract precondition.
Route::middleware(['auth:api','jwt.hoat_dong'])->group(function () {
    Route::get('/public/ai/status', [\App\Http\Controllers\HpAiController::class, 'status']);
    Route::post('/public/ai/chat', [\App\Http\Controllers\HpChatController::class, 'send']);
    Route::get('/chat/conversation', [\App\Http\Controllers\HpChatController::class, 'mine']);
    Route::post('/chat/messages', [\App\Http\Controllers\HpChatController::class, 'send']);
    Route::post('/chat/action', [\App\Http\Controllers\HpChatController::class, 'action']);
    Route::post('/chat/read', [\App\Http\Controllers\HpChatController::class, 'read']);
    Route::middleware('vai_tro:ADMIN,STAFF')->prefix('chat/manage')->group(function () {
        Route::get('/', [\App\Http\Controllers\HpChatController::class, 'index']);
        Route::get('/staff', [\App\Http\Controllers\HpChatController::class, 'staff']);
        Route::get('/{id}', [\App\Http\Controllers\HpChatController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/messages', [\App\Http\Controllers\HpChatController::class, 'send'])->whereNumber('id');
        Route::post('/{id}/action', [\App\Http\Controllers\HpChatController::class, 'action'])->whereNumber('id');
        Route::post('/{id}/read', [\App\Http\Controllers\HpChatController::class, 'read'])->whereNumber('id');
    });
    // Existing intake records remain available to authorized staff; the public form is retired.
    Route::get('/hp-ai/consultations', [\App\Http\Controllers\HpAiController::class, 'requests'])->middleware('vai_tro:ADMIN,STAFF');
});

// Contact intake is independent of authenticated HP chat.
Route::post('/public/yeu-cau-tu-van', [\App\Http\Controllers\ConsultationRequestController::class, 'store'])->middleware('throttle:20,1,hp-contact:');
Route::prefix('yeu-cau-tu-van')->middleware(['auth:api','jwt.hoat_dong','vai_tro:ADMIN,STAFF'])->group(function () {
    Route::get('/', [\App\Http\Controllers\ConsultationRequestController::class, 'index']);
    Route::patch('/{id}', [\App\Http\Controllers\ConsultationRequestController::class, 'update'])->whereNumber('id');
});

// Read-only aggregate statistics; available to active administrators only.
Route::get('/admin/dashboard', \App\Http\Controllers\Admin\DashboardController::class)
    ->middleware(['auth:api', 'jwt.hoat_dong', 'vai_tro:ADMIN']);
