<?php

namespace Database\Seeders;

use App\Models\ChuongTrinhTruong;
use App\Models\HeDuHoc;
use App\Models\NganhHoc;
use App\Models\Truong;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ChuongTrinhTruongSeeder extends Seeder
{
    // Fixed synthetic intake: rerunning in a different year must not add new rows.
    private const DU_LIEU_CHUNG = [
        'nam_tuyen_sinh' => 2027,
        'thang_nhap_hoc' => 3,
        'thang_diem_gpa' => '10.00',
        'nam_tot_nghiep_tu' => 2023,
        'nam_tot_nghiep_den' => 2026,
        'don_vi_tien' => 'KRW',
        'chu_ky_hoc_phi' => 'HOC_KY',
        'ngay_mo_don' => '2026-10-01',
        'han_nop_ho_so' => '2027-01-31',
        'dieu_kien_khac' => 'DEMO: tiêu chí và học phí giả lập để kiểm thử, không dùng tư vấn tuyển sinh thực tế.',
        'da_xac_minh_day_du' => false,
        'can_danh_gia_thu_cong' => true,
        'nguon_du_lieu' => null,
        'ngay_xac_minh' => null,
        'trang_thai' => 'NHAP',
    ];

    // ma_truong/ma_he/ma_nganh are lookup keys, removed before persistence.
    private const DU_LIEU = [
        [
            'ma_chuong_trinh' => 'DEMO_A_D4_2027_03',
            'ten_chuong_trinh' => 'Hệ tiếng trường A — tháng 3/2027 (DEMO)',
            'ma_truong' => 'DEMO_TRUONG_A',
            'ma_he' => 'D4-1',
            'ma_nganh' => null,
            'gpa_toi_thieu' => '6.00',
            'topik_toi_thieu' => 0,
            'khoang_trong_toi_da' => 24,
            'hoc_phi' => '1300000.00',
        ],
        [
            'ma_chuong_trinh' => 'DEMO_A_D2_CNTT_2027_03',
            'ten_chuong_trinh' => 'Công nghệ thông tin trường A — tháng 3/2027 (DEMO)',
            'ma_truong' => 'DEMO_TRUONG_A',
            'ma_he' => 'D2',
            'ma_nganh' => 'CNTT',
            'gpa_toi_thieu' => '7.00',
            'topik_toi_thieu' => 3,
            'khoang_trong_toi_da' => 24,
            'hoc_phi' => '3500000.00',
        ],
        [
            'ma_chuong_trinh' => 'DEMO_B_D4_2027_03',
            'ten_chuong_trinh' => 'Hệ tiếng trường B — tháng 3/2027 (DEMO)',
            'ma_truong' => 'DEMO_TRUONG_B',
            'ma_he' => 'D4-1',
            'ma_nganh' => null,
            'gpa_toi_thieu' => '6.50',
            'topik_toi_thieu' => 0,
            'khoang_trong_toi_da' => 18,
            'hoc_phi' => '1100000.00',
        ],
        [
            'ma_chuong_trinh' => 'DEMO_B_D2_QTKD_2027_03',
            'ten_chuong_trinh' => 'Quản trị kinh doanh trường B — tháng 3/2027 (DEMO)',
            'ma_truong' => 'DEMO_TRUONG_B',
            'ma_he' => 'D2',
            'ma_nganh' => 'QTKD',
            'gpa_toi_thieu' => '6.50',
            'topik_toi_thieu' => 3,
            'khoang_trong_toi_da' => 36,
            'hoc_phi' => '2800000.00',
        ],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            // Lock parent schools in ID order, including for NULL-industry programs.
            $truongTheoMa = Truong::query()
                ->whereIn('ma_truong', array_column(self::DU_LIEU, 'ma_truong'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('ma_truong');

            foreach (self::DU_LIEU as $duLieu) {
                $truong = $truongTheoMa->get($duLieu['ma_truong'])
                    ?? throw new RuntimeException('Thiếu trường DEMO; cần chạy TruongSeeder trước.');
                $heDuHoc = HeDuHoc::query()->where('ma_he', $duLieu['ma_he'])->firstOrFail();
                $nganhHoc = $duLieu['ma_nganh'] === null
                    ? null
                    : NganhHoc::query()->where('ma_nganh', $duLieu['ma_nganh'])->firstOrFail();

                unset($duLieu['ma_truong'], $duLieu['ma_he'], $duLieu['ma_nganh']);
                $duLieu = array_merge(self::DU_LIEU_CHUNG, $duLieu);
                $toHop = [
                    'truong_id' => $truong->getKey(),
                    'he_du_hoc_id' => $heDuHoc->getKey(),
                    'nganh_hoc_id' => $nganhHoc?->getKey(),
                    'nam_tuyen_sinh' => $duLieu['nam_tuyen_sinh'],
                    'thang_nhap_hoc' => $duLieu['thang_nhap_hoc'],
                ];

                $hienCo = ChuongTrinhTruong::query()
                    ->where('ma_chuong_trinh', $duLieu['ma_chuong_trinh'])->lockForUpdate()->first();

                if ($hienCo !== null) {
                    foreach ($toHop as $cot => $giaTri) {
                        if ($hienCo->getAttribute($cot) !== $giaTri) {
                            throw new RuntimeException('Mã chương trình DEMO đã có tổ hợp khác; không ghi đè định danh.');
                        }
                    }
                }

                // where(array) compiles a NULL industry as IS NULL; include hidden rows.
                $trungToHop = ChuongTrinhTruong::query()->where($toHop)
                    ->where('ma_chuong_trinh', '!=', $duLieu['ma_chuong_trinh'])
                    ->lockForUpdate()->first();

                if ($trungToHop !== null) {
                    throw new RuntimeException('Tổ hợp trường/hệ/ngành/kỳ đã có mã khác; dừng để review dữ liệu.');
                }

                // Preserve any subsequent edits to fees/criteria on repeated runs.
                ChuongTrinhTruong::query()->firstOrCreate(
                    ['ma_chuong_trinh' => $duLieu['ma_chuong_trinh']],
                    array_merge($duLieu, $toHop),
                );
            }
        });
    }
}
