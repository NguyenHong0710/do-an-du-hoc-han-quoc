<?php

namespace App\Http\Controllers;

use App\Http\Requests\CapNhatTienDoRequest;
use App\Http\Resources\LichSuTienDoResource;
use App\Models\GiaiDoanHoSo;
use App\Support\CapNhatTienDoHoSo;
use App\Support\QuyenDangKyTruong;
use App\Support\TinhTienDoHoSo;
use App\Support\XacNhanDanhSachGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TienDoHoSoController extends Controller
{
    public function show(Request $request, string $hoSo): JsonResponse
    {
        return DB::transaction(function () use ($request, $hoSo) {
            // All B/C writers lock the dossier. Acquire this shared lock before source reads
            // so the tree and its related sources belong to the same committed snapshot.
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $documents = $file->giayToHoSo()->when($request->user()->role === 'STUDENT' && \Illuminate\Support\Facades\Schema::hasColumn('giay_to_ho_so', 'yeu_cau_nop'), fn ($q) => $q->where('yeu_cau_nop', true))->with(['loaiGiayTo', 'phienBanHienTai'])->withMax('lichSu', 'id')->orderBy('id')->get();
            $review = XacNhanDanhSachGiayTo::review($file, $documents, $request->user());
            $confirmed = $review['da_xac_nhan'];
            $workflow = \App\Support\QuyTrinhBuoc03::publicReview($file, $request->user()->role === 'STUDENT');
            $data = TinhTienDoHoSo::calculate(GiaiDoanHoSo::orderBy('id')->get(), $file->tienDoHoSo()->get(),
                $documents, $confirmed, $request->user()->role !== 'STUDENT', $review, $workflow['san_sang'] ? $workflow : null,
                \App\Support\Buoc02::ready() ? \App\Support\Buoc02::state($file) : null,
                \App\Support\ThanhToanHp::receptionCompletedAt($file),
                \App\Support\QuyTrinhTruong::ready() ? \App\Support\QuyTrinhTruong::stages($file) : null);
            $data['buoc_02'] = ['san_sang'=>\App\Support\Buoc02::ready()];
            $data['buoc_03'] = $workflow;
            if (! $workflow['san_sang']) $data['canh_bao'][] = ['ma' => 'BUOC03_CHUA_TRIEN_KHAI', 'noi_dung' => 'Đang hiển thị tiến độ theo dữ liệu cũ. Quy trình Bước 03 mới chưa được triển khai; chưa đủ căn cứ mở Bước 04.'];
            $registrations = $file->dangKyTruong()->with(['chuongTrinhTruong.truong', 'chuongTrinhTruong.heDuHoc'])->orderBy('id')->get();
            $choice = $file->lichSuChonTruong()->orderByDesc('id')->first();
            $chosen = $choice ? $registrations->firstWhere('id', $choice->dang_ky_truong_id) : null;
            $official = $chosen && (\App\Support\QuyTrinhTruong::ready() ? \App\Support\QuyTrinhTruong::eligible($chosen) : $chosen->trang_thai === 'DAU') && $chosen->chuong_trinh_truong_id === $file->chuong_trinh_truong_id
                && $choice->chuong_trinh_sau_id === $file->chuong_trinh_truong_id;
            $data['ho_so'] = [...$file->only(['id', 'ma_ho_so', 'trang_thai']), 'ho_ten' => $file->hocSinh->ho_ten];
            $ready = CapNhatTienDoHoSo::ready();
            $canWrite = $ready && in_array($request->user()->role, ['ADMIN', 'STAFF'], true)
                && $file->trang_thai === 'DANG_XU_LY' && $data['tong_hop']['du_cau_truc'];
            $data['quyen'] = ['can_xem' => true, 'can_cap_nhat' => $canWrite, 't2_san_sang' => $ready];
            $decorate = function (array $node) use (&$decorate, $canWrite, $ready, $workflow): array {
                $node['can_cap_nhat'] = $canWrite && $node['cach_xac_dinh'] === 'THU_CONG' && $node['du_lieu_hop_le'];
                if ($node['ma_giai_doan'] === 'HOAN_THIEN_HO_SO') $node['can_cap_nhat'] = false;
                $node['can_xem_lich_su'] = $ready && $node['id'] !== null && $node['cach_xac_dinh'] === 'THU_CONG';
                if (in_array($node['ma_giai_doan'], ['DICH_THUAT_HO_SO', 'HOAN_THIEN_HO_SO'], true)) $node['can_xem_lich_su'] = $ready && $node['id'] !== null;
                if (in_array($node['ma_giai_doan'], \App\Support\QuyTrinhBuoc03::MANUAL, true)) $node['can_cap_nhat'] = $node['can_cap_nhat'] && $workflow['san_sang'] && $node['trang_thai_hieu_luc'] !== 'NOT_APPLICABLE';
                if ($node['ma_giai_doan'] === 'NOP_HO_SO_TRUONG') {
                    $node['can_cap_nhat'] = $node['can_cap_nhat'] && $workflow['hoan_thanh'];
                    if (! $workflow['hoan_thanh']) $node['canh_bao'][] = ['ma' => 'CHO_BUOC03', 'noi_dung' => 'Chỉ được bắt đầu Bước 04 sau khi Bước 03 hoàn thành hợp lệ.'];
                }
                $node['buoc_con'] = array_map($decorate, $node['buoc_con']);

                return $node;
            };
            $data['items'] = array_map($decorate, $data['items']);
            foreach ($data['items'] as &$node) {
                $node['ho_so_id'] = $file->id;
                $node['buoc02_san_sang'] = $data['buoc_02']['san_sang'];
                if ($node['ma_giai_doan'] === \App\Support\Buoc02::CODE && $data['buoc_02']['san_sang']) $node['can_cap_nhat'] = false;
            }
            unset($node);
            // Explicit public allowlists: no file paths, internal notes or actor details.
            $data['giay_to']['items'] = $documents->map(fn ($doc) => [
                ...$doc->only(['id', 'trang_thai', 'noi_dung_yeu_cau_bo_sung', 'ly_do_khong_yeu_cau']),
                'ten_loai' => $doc->loaiGiayTo?->ten_loai,
                'ngay_nop' => $doc->ngay_nop?->toISOString(), 'cap_nhat_luc' => $doc->updated_at?->toISOString(),
            ])->all();
            $data['dang_ky_truong'] = ['dang_ky_chinh_thuc_id' => $official ? $chosen->id : null,
                'can_ra_soat_lien_ket_cu' => $file->chuong_trinh_truong_id !== null && ! $official,
                'items' => $registrations->map(fn ($row) => [
                    ...$row->only(['id', 'trang_thai', 'noi_dung_ket_qua']),
                    'ten_truong' => $row->chuongTrinhTruong->truong->ten_truong,
                    'ten_chuong_trinh' => $row->chuongTrinhTruong->ten_chuong_trinh,
                    'he_du_hoc' => $row->chuongTrinhTruong->heDuHoc->ma_he,
                    'thang_nhap_hoc' => $row->chuongTrinhTruong->thang_nhap_hoc,
                    'nam_tuyen_sinh' => $row->chuongTrinhTruong->nam_tuyen_sinh,
                    'ngay_nop' => $row->ngay_nop?->toISOString(), 'ngay_phong_van' => $row->ngay_phong_van?->toISOString(),
                    'ngay_ket_qua' => $row->ngay_ket_qua?->toISOString(),
                ])->all()];

            return response()->json(['success' => true, 'data' => $data]);
        });
    }

    public function update(CapNhatTienDoRequest $request, string $hoSo, string $tienDo): JsonResponse
    {
        try {
            $row = CapNhatTienDoHoSo::update($request->user(), $hoSo, $tienDo, $request->validated());

            return response()->json(['success' => true, 'message' => 'Đã cập nhật tiến độ và lưu lịch sử.',
                'data' => $row->only(['id', 'phien_ban'])]);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Không xác nhận được kết quả lưu tiến độ. Hãy tải lại trước khi thao tác.', 'errors' => null], 503);
        }
    }

    public function history(Request $request, string $hoSo, string $tienDo): JsonResponse
    {
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return DB::transaction(function () use ($request, $hoSo, $tienDo, $filters) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $row = $file->tienDoHoSo()->findOrFail($tienDo);
            CapNhatTienDoHoSo::requireReady();
            $query = $row->lichSu()->orderByDesc('id');
            if ($request->user()->role !== 'STUDENT') {
                $query->with('nguoiCapNhat.nhanVien');
            }
            $page = $query->paginate($filters['per_page'] ?? 10);

            return response()->json(['success' => true, 'data' => [
                'items' => LichSuTienDoResource::collection($page->getCollection())->resolve($request),
                'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                    'per_page' => $page->perPage(), 'total' => $page->total()],
            ]]);
        });
    }
}
