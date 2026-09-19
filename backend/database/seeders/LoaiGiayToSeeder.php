<?php

namespace Database\Seeders;

use App\Models\LoaiGiayTo;
use Illuminate\Database\Seeder;

class LoaiGiayToSeeder extends Seeder
{
    private const DU_LIEU = [
        ['ma_loai' => 'CCCD', 'ten_loai' => 'CCCD', 'mo_ta' => 'Giấy tờ định danh theo yêu cầu hồ sơ.', 'thu_tu' => 1],
        ['ma_loai' => 'HO_CHIEU', 'ten_loai' => 'Hộ chiếu', 'mo_ta' => 'Hộ chiếu của học sinh.', 'thu_tu' => 2],
        ['ma_loai' => 'HOC_BA', 'ten_loai' => 'Học bạ', 'mo_ta' => 'Học bạ theo bậc học được yêu cầu.', 'thu_tu' => 3],
        ['ma_loai' => 'BANG_TOT_NGHIEP', 'ten_loai' => 'Bằng tốt nghiệp', 'mo_ta' => 'Bằng tốt nghiệp theo yêu cầu hồ sơ.', 'thu_tu' => 4],
        ['ma_loai' => 'GIAY_KHAI_SINH', 'ten_loai' => 'Giấy khai sinh', 'mo_ta' => 'Giấy khai sinh của học sinh.', 'thu_tu' => 5],
        ['ma_loai' => 'CHUNG_CHI_TOPIK', 'ten_loai' => 'Chứng chỉ TOPIK', 'mo_ta' => 'Chứng chỉ TOPIK khi hồ sơ yêu cầu.', 'thu_tu' => 6],
        ['ma_loai' => 'CHUNG_MINH_TAI_CHINH', 'ten_loai' => 'Giấy tờ chứng minh tài chính', 'mo_ta' => 'Nhóm giấy tờ tài chính theo yêu cầu từng hồ sơ.', 'thu_tu' => 7],
        ['ma_loai' => 'XAC_NHAN_NGHE_NGHIEP_BO_ME', 'ten_loai' => 'Giấy xác nhận nghề nghiệp bố/mẹ', 'mo_ta' => 'Xác nhận nghề nghiệp của bố/mẹ theo yêu cầu hồ sơ.', 'thu_tu' => 8],
        ['ma_loai' => 'XAC_NHAN_THONG_TIN_LUU_TRU', 'ten_loai' => 'Giấy xác nhận thông tin lưu trú', 'mo_ta' => 'Xác nhận thông tin lưu trú theo yêu cầu hồ sơ.', 'thu_tu' => 9],
        ['ma_loai' => 'DON_GIAI_TRINH', 'ten_loai' => 'Đơn giải trình', 'mo_ta' => 'Giải trình nội dung cần bổ sung cho hồ sơ.', 'thu_tu' => 10],
    ];

    public function run(): void
    {
        foreach (self::DU_LIEU as $duLieu) {
            $duLieu['trang_thai'] = 'HOAT_DONG';
            LoaiGiayTo::query()->firstOrCreate(['ma_loai' => $duLieu['ma_loai']], $duLieu);
        }
    }
}
