<?php

namespace App\Support;

use App\Models\GiaiDoanHoSo;
use App\Models\HoSoDuHoc;
use App\Models\LoaiGiayTo;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class KhoiTaoHoSoDuHoc
{
    // Stable business codes from the approved 13 + 5 structure; never use seeded IDs.
    public const CHINH = ['TIEP_NHAN_HO_SO', 'TU_VAN_CHON_TRUONG', 'CHUAN_BI_XU_LY_GIAY_TO',
        'NOP_HO_SO_TRUONG', 'PHONG_VAN_TRUONG', 'NHAN_INVOICE', 'DONG_HOC_PHI',
        'NHAN_CODE_THU_MOI', 'NOP_HO_SO_VISA', 'CHO_KET_QUA_VISA', 'NHAN_VISA', 'CHUAN_BI_XUAT_CANH', 'XUAT_CANH'];

    public const CON = ['CHUAN_BI_GIAY_TO', 'DICH_THUAT_HO_SO', 'XIN_TEM_TIM', 'XIN_TEM_VANG', 'HOAN_THIEN_HO_SO'];

    /** Call inside the creation transaction, before acquiring student/file locks. */
    public static function danhMuc(): array
    {
        // The existing standard rows also serialize code allocation across all students.
        // Keep these locks until the new file and all children have committed.
        $stages = GiaiDoanHoSo::orderBy('id')->lockForUpdate()->get()->keyBy('ma_giai_doan');
        $parentId = $stages->get('CHUAN_BI_XU_LY_GIAY_TO')?->id;
        if ($stages->count() !== 18 || ! $parentId) {
            throw ValidationException::withMessages(['danh_muc' => 'Danh mục tiến độ phải có đủ bộ chuẩn 18 bước. Vui lòng kiểm tra dữ liệu danh mục.']);
        }
        foreach ([self::CHINH, self::CON] as $group => $codes) {
            foreach ($codes as $index => $code) {
                $stage = $stages->get($code);
                $method = $code === 'CHUAN_BI_XU_LY_GIAY_TO' ? 'TU_BUOC_CON' : ($code === 'CHUAN_BI_GIAY_TO' ? 'TU_GIAY_TO' : 'THU_CONG');
                if (! $stage || $stage->giai_doan_cha_id !== ($group === 0 ? null : $parentId)
                    || $stage->thu_tu !== $index + 1 || $stage->cach_xac_dinh !== $method) {
                    throw ValidationException::withMessages(['danh_muc' => 'Cấu trúc cha, thứ tự hoặc cách xác định của bộ 18 bước không hợp lệ.']);
                }
            }
        }
        // A standard stage is never omitted merely because its catalog status changed.
        $documents = LoaiGiayTo::where('trang_thai', 'HOAT_DONG')->orderBy('id')->sharedLock()->get();
        if ($documents->isEmpty()) {
            throw ValidationException::withMessages(['danh_muc' => 'Chưa có loại giấy tờ đang hoạt động để khởi tạo hồ sơ.']);
        }

        return [$stages->values(), $documents];
    }

    public static function maHoSo(string $year): string
    {
        $prefix = 'HS'.$year;
        $max = 0;
        // A locking read sees the latest committed allocation after the catalog lock wait.
        foreach (HoSoDuHoc::where('ma_ho_so', 'like', $prefix.'%')->orderBy('ma_ho_so')->lockForUpdate()->pluck('ma_ho_so') as $code) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $code, $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }
        if ($max >= 9999) {
            throw ValidationException::withMessages(['ma_ho_so' => 'Đã dùng hết 9.999 mã hồ sơ trong năm. Cần thống nhất định dạng mới trước khi tạo thêm.']);
        }

        return $prefix.sprintf('%04d', $max + 1);
    }

    public static function duLieuCon(HoSoDuHoc $file, Collection $stages, Collection $documents): void
    {
        foreach ($documents as $document) {
            $file->giayToHoSo()->create(['loai_giay_to_id' => $document->id, 'trang_thai' => 'NOT_SUBMITTED']);
        }
        foreach ($stages as $stage) {
            $file->tienDoHoSo()->create(['giai_doan_ho_so_id' => $stage->id,
                'trang_thai' => $stage->cach_xac_dinh === 'THU_CONG' ? 'NOT_STARTED' : null]);
        }
    }
}
