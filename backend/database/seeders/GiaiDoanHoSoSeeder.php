<?php

namespace Database\Seeders;

use App\Models\GiaiDoanHoSo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GiaiDoanHoSoSeeder extends Seeder
{
    private const GIAI_DOAN_CHINH = [
        ['ma_giai_doan' => 'TIEP_NHAN_HO_SO', 'ten_giai_doan' => 'Tiếp nhận hồ sơ', 'thu_tu' => 1, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'TU_VAN_CHON_TRUONG', 'ten_giai_doan' => 'Tư vấn & chọn trường', 'thu_tu' => 2, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'CHUAN_BI_XU_LY_GIAY_TO', 'ten_giai_doan' => 'Chuẩn bị & xử lý giấy tờ', 'thu_tu' => 3, 'cach_xac_dinh' => 'TU_BUOC_CON'],
        ['ma_giai_doan' => 'NOP_HO_SO_TRUONG', 'ten_giai_doan' => 'Nộp hồ sơ cho trường', 'thu_tu' => 4, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'PHONG_VAN_TRUONG', 'ten_giai_doan' => 'Phỏng vấn trường', 'thu_tu' => 5, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'NHAN_INVOICE', 'ten_giai_doan' => 'Nhận Invoice', 'thu_tu' => 6, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'DONG_HOC_PHI', 'ten_giai_doan' => 'Đóng học phí', 'thu_tu' => 7, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'NHAN_CODE_THU_MOI', 'ten_giai_doan' => 'Nhận Code / Thư mời', 'thu_tu' => 8, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'NOP_HO_SO_VISA', 'ten_giai_doan' => 'Nộp hồ sơ xin Visa', 'thu_tu' => 9, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'CHO_KET_QUA_VISA', 'ten_giai_doan' => 'Chờ kết quả Visa', 'thu_tu' => 10, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'NHAN_VISA', 'ten_giai_doan' => 'Nhận Visa', 'thu_tu' => 11, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'CHUAN_BI_XUAT_CANH', 'ten_giai_doan' => 'Chuẩn bị xuất cảnh', 'thu_tu' => 12, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'XUAT_CANH', 'ten_giai_doan' => 'Xuất cảnh', 'thu_tu' => 13, 'cach_xac_dinh' => 'THU_CONG'],
    ];

    private const GIAI_DOAN_CON = [
        ['ma_giai_doan' => 'CHUAN_BI_GIAY_TO', 'ten_giai_doan' => 'Chuẩn bị giấy tờ', 'thu_tu' => 1, 'cach_xac_dinh' => 'TU_GIAY_TO'],
        ['ma_giai_doan' => 'DICH_THUAT_HO_SO', 'ten_giai_doan' => 'Dịch thuật hồ sơ', 'thu_tu' => 2, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'XIN_TEM_TIM', 'ten_giai_doan' => 'Xin tem tím', 'thu_tu' => 3, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'XIN_TEM_VANG', 'ten_giai_doan' => 'Xin tem vàng', 'thu_tu' => 4, 'cach_xac_dinh' => 'THU_CONG'],
        ['ma_giai_doan' => 'HOAN_THIEN_HO_SO', 'ten_giai_doan' => 'Hoàn thiện hồ sơ', 'thu_tu' => 5, 'cach_xac_dinh' => 'THU_CONG'],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::GIAI_DOAN_CHINH as $duLieu) {
                $duLieu['giai_doan_cha_id'] = null;
                $this->taoGiaiDoan($duLieu);
            }

            // Resolve the actual parent ID by its stable code, never by numeric ID 3.
            $giaiDoanCha = GiaiDoanHoSo::query()
                ->where('ma_giai_doan', 'CHUAN_BI_XU_LY_GIAY_TO')->firstOrFail();

            foreach (self::GIAI_DOAN_CON as $duLieu) {
                $duLieu['giai_doan_cha_id'] = $giaiDoanCha->getKey();
                $this->taoGiaiDoan($duLieu);
            }
        });
    }

    private function taoGiaiDoan(array $duLieu): void
    {
        $trungThuTu = GiaiDoanHoSo::query()
            ->where('giai_doan_cha_id', $duLieu['giai_doan_cha_id'])
            ->where('thu_tu', $duLieu['thu_tu'])
            ->where('ma_giai_doan', '!=', $duLieu['ma_giai_doan'])->exists();

        if ($trungThuTu) {
            throw new RuntimeException('Thứ tự giai đoạn đã được dùng trong cùng nhóm; dừng để review.');
        }

        $giaiDoan = GiaiDoanHoSo::query()->firstOrCreate(
            ['ma_giai_doan' => $duLieu['ma_giai_doan']],
            array_merge($duLieu, ['trang_thai' => 'HOAT_DONG']),
        );

        if ($giaiDoan->giai_doan_cha_id === $giaiDoan->getKey()) {
            throw new RuntimeException('Giai đoạn không được tự làm cha của chính nó.');
        }

        // Never rewrite a timeline structure that may already be in use.
        foreach (['giai_doan_cha_id', 'thu_tu', 'cach_xac_dinh'] as $cot) {
            if ($giaiDoan->getAttribute($cot) !== $duLieu[$cot]) {
                throw new RuntimeException('Cấu trúc giai đoạn hiện có khác bộ chuẩn 13+5; dừng để review.');
            }
        }
    }
}
