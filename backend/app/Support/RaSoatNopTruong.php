<?php

namespace App\Support;

use App\Models\DangKyTruong;
use App\Models\GiayToHoSo;
use App\Models\HoSoDuHoc;
use App\Models\PhienBanGiayTo;
use App\Models\YeuCauGiayToTruong;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RaSoatNopTruong
{
    public const BO_SUNG_STATES = ['DA_NOP', 'CHO_PHONG_VAN', 'DAU'];

    public const VERSION_FIELDS = ['id', 'so_phien_ban', 'ten_file_goc', 'mime_type', 'kich_thuoc', 'trang_thai_duyet', 'duyet_luc'];

    public static function hash(mixed $data): string
    {
        return hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public static function condition(string $code, bool $pass, string $reason): array
    {
        return ['ma' => $code, 'dat' => $pass, 'ly_do' => $reason];
    }

    // Call only while holding the dossier lock, shared by all C1/C2/B2 mutations.
    public static function inspect(HoSoDuHoc $file, DangKyTruong $registration): array
    {
        $docs = $registration->yeuCauGiayTo()->orderBy('id')->lockForUpdate()->get();
        $last = $registration->lanNop()->orderByDesc('so_lan_nop')->lockForUpdate()->first();
        $history = $registration->lichSu()->orderByDesc('id')->lockForUpdate()->first();
        $first = $last === null;
        $cleanInitial = collect($registration->only(['ngay_nop', 'chot_giay_to_luc', 'nguoi_chot_giay_to_id', 'ngay_phong_van', 'ngay_ket_qua', 'noi_dung_ket_qua', 'ngay_rut', 'ly_do_rut']))->every(fn ($value) => $value === null);
        $conditions = [self::condition('BUOC_03_HOAN_THANH', app(DieuKienNopSauBuoc03::class)->completed($file), 'Bước 03 phải hoàn thành hợp lệ trước khi nộp hồ sơ cho trường.'),
            self::condition('HO_SO_DANG_XU_LY', $file->trang_thai === 'DANG_XU_LY', 'Hồ sơ phải đang xử lý.'),
            self::condition('TRANG_THAI_DANG_KY', $first ? $registration->trang_thai === 'CHUAN_BI' : in_array($registration->trang_thai, self::BO_SUNG_STATES, true), 'Lần đầu chỉ ở CHUAN_BI; bổ sung ở DA_NOP, CHO_PHONG_VAN hoặc DAU.'),
            self::condition('CHECKLIST_AP_DUNG', $docs->contains(fn ($doc) => $doc->trang_thai !== 'NOT_REQUIRED'), 'Cần ít nhất một yêu cầu không được miễn.'),
            self::condition('DU_LIEU_LAN_DAU', $first ? $cleanInitial : $registration->ngay_nop !== null, 'Không suy ra bằng chứng lần nộp từ dữ liệu cũ; các mốc nộp/phỏng vấn/kết quả phải nhất quán.')];
        $items = [];
        try {
            app(DieuKienNopBuoc02::class)->check($file, $registration);
            $conditions[] = self::condition('BUOC_02', true, 'Lựa chọn trường hợp lệ.');
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $exception) {
            $conditions[] = self::condition('BUOC_02', false, $exception->getResponse()->getData(true)['message']);
        }
        $snapshots = [];
        $tokens = [];
        foreach ($docs as $doc) {
            $checks = [];
            $version = null;
            $owner = null;
            $validFile = false;
            $waived = $doc->trang_thai === 'NOT_REQUIRED';
            if ($waived) {
                $checks[] = self::condition('MIEN_HOP_LE', trim($doc->ly_do_khong_yeu_cau ?? '') !== '', 'Miễn yêu cầu phải có lý do.');
            } else {
                $checks[] = self::condition('DA_DUYET_TRUONG', $doc->trang_thai === 'COMPLETED', 'Yêu cầu phải được duyệt đạt riêng cho trường.');
                $checks[] = self::condition('KHONG_BO_SUNG_MO', trim($doc->noi_dung_yeu_cau_bo_sung ?? '') === '', 'Cần xử lý xong yêu cầu bổ sung đang mở.');
                $version = PhienBanGiayTo::whereKey($doc->phien_ban_duoc_chon_id)->lockForUpdate()->first();
                if ($version && $doc->nguon_tai_lieu === 'CHUNG') {
                    $owner = GiayToHoSo::whereKey($version->giay_to_ho_so_id)->where('ho_so_du_hoc_id', $file->id)->where('loai_giay_to_id', $doc->loai_giay_to_id)->lockForUpdate()->first();
                }
                $ownership = $version && ($doc->nguon_tai_lieu === 'CHUNG' ? $owner && $version->yeu_cau_giay_to_truong_id === null : $version->giay_to_ho_so_id === null && (int) $version->yeu_cau_giay_to_truong_id === $doc->id);
                $checks[] = self::condition('DUNG_PHIEN_BAN', (bool) $ownership, 'Phải chọn phiên bản thuộc đúng hồ sơ, loại giấy tờ hoặc yêu cầu riêng.');
                $checks[] = self::condition('DUYET_PHIEN_BAN', (bool) $ownership && $version->trang_thai_duyet === 'CHAP_NHAN', 'Chính phiên bản được chọn phải được C1/C2 chấp nhận.');
                if ($doc->nguon_tai_lieu === 'CHUNG') {
                    $checks[] = self::condition('GIAY_TO_CHUNG_HOP_LE', $owner && $owner->duong_dan_file === null && $owner->trang_thai !== 'NEEDS_SUPPLEMENT' && trim($owner->noi_dung_yeu_cau_bo_sung ?? '') === '', 'Giấy tờ chung không được có yêu cầu bổ sung chưa giải quyết hoặc file cũ chưa rà soát.');
                }
                $prefix = $doc->nguon_tai_lieu === 'CHUNG' ? 'giay-to/'.($version?->giay_to_ho_so_id) : 'yeu-cau-truong/'.$doc->id;
                $validFile = $ownership && self::validFile($version, $prefix);
                $checks[] = self::condition('FILE_HOP_LE', $validFile, 'File phải tồn tại, đúng MIME, dung lượng và hash của phiên bản.');
                $checks[] = self::condition('BAN_GIAY', ! $doc->yeu_cau_ban_giay || ($doc->trang_thai_ban_giay === 'DA_NHAN' && $doc->ngay_nhan_ban_giay !== null && $doc->nguoi_nhan_ban_giay_id !== null), 'Yêu cầu bản giấy phải có xác nhận đã nhận.');
                if (! $ownership) {
                    $version = null;
                } // Never disclose cross-dossier version metadata.
            }
            $snapshot = $doc->only(YeuCauGiayToTruong::PUBLIC_FIELDS);
            $snapshot['phien_ban_duoc_chon_id'] = $version?->id;
            $snapshot['phien_ban'] = $version?->only(self::VERSION_FIELDS);
            $snapshot['ket_qua_ra_soat'] = $checks;
            $snapshots[] = $snapshot;
            $items[] = ['id' => $doc->id, 'ma_yeu_cau' => $doc->ma_yeu_cau, 'ten_yeu_cau' => $doc->ten_yeu_cau, 'duoc_mien' => $waived, 'du_dieu_kien' => ! in_array(false, array_column($checks, 'dat'), true), 'dieu_kien' => $checks];
            $tokens[] = [$doc->getAttributes(), $doc->lichSu()->orderByDesc('id')->lockForUpdate()->first()?->id, $version?->getAttributes(), $owner?->getAttributes(), $validFile];
        }
        // Audit-event IDs and internal notes are intentionally excluded from the content digest.
        $contentHash = self::hash(array_map(function ($snapshot) {
            unset($snapshot['ket_qua_ra_soat']); // Wording of validation messages is not new submission content.

            return $snapshot;
        }, $snapshots));
        $conditions[] = self::condition('NOI_DUNG_MOI', $first || $last->hash_noi_dung !== $contentHash, 'Nộp bổ sung phải có thay đổi nội dung cần nộp so với lần gần nhất.');
        $pass = ! in_array(false, array_column($conditions, 'dat'), true) && ! in_array(false, array_column($items, 'du_dieu_kien'), true);

        return ['lich_tuyen_sinh' => LichTuyenSinh::describe($registration->chuongTrinhTruong()->sharedLock()->firstOrFail()),
            'du_dieu_kien' => $pass, 'loai' => $first ? 'LAN_DAU' : 'BO_SUNG', 'trang_thai_dang_ky' => $registration->trang_thai,
            'lan_nop_moi_nhat_id' => $last?->id, 'ma_ra_soat' => self::hash([$file->getAttributes(), $registration->getAttributes(), $last?->id, $history?->id, $tokens]),
            'dieu_kien' => $conditions, 'yeu_cau' => $items, 'snapshots' => $snapshots, 'hash_noi_dung' => $contentHash];
    }

    public static function validFile(PhienBanGiayTo $version, string $prefix): bool
    {
        if ($version->mime_type === BoScan::MIME) return (bool) BoScan::files($version,$prefix,true);
        if (! FileGiayTo::validPath($version, $prefix) || $version->kich_thuoc < 1 || $version->kich_thuoc > 10485760) {
            return false;
        }
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][$version->mime_type];
        if (pathinfo($version->duong_dan_file, PATHINFO_EXTENSION) !== $extension) {
            return false;
        }
        $stream = null;
        try {
            $stream = Storage::disk(FileGiayTo::DISK)->readStream($version->duong_dan_file);
            if (! is_resource($stream)) {
                return false;
            }
            $bytes = stream_get_contents($stream, 10485761);
            if ($bytes === false || strlen($bytes) !== (int) $version->kich_thuoc || ! hash_equals($version->sha256, hash('sha256', $bytes)) || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $version->mime_type) {
                return false;
            }
            if ($version->mime_type === 'application/pdf') {
                return (bool) preg_match('/^%PDF-\d\.\d/', $bytes);
            }
            $size = @getimagesizefromstring($bytes);

            return $size && $size[0] <= 6000 && $size[1] <= 6000 && $size[0] * $size[1] <= 24000000;
        } catch (Throwable $exception) {
            return false;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
