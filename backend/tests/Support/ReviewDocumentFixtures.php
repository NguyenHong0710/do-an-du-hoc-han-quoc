<?php

namespace Tests\Support;

use App\Support\XuLyGiayTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ReviewDocumentFixtures
{
    private function documentFile($doc, string $approval = 'CHAP_NHAN'): void
    {
        $bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $path = 'giay-to/'.$doc->id.'/'.Str::uuid().'.pdf';
        Storage::disk(XuLyGiayTo::DISK)->put($path, $bytes);
        $version = $doc->phienBan()->create(['so_phien_ban' => 1, 'disk' => XuLyGiayTo::DISK,
            'duong_dan_file' => $path, 'ten_file_goc' => 'test.pdf', 'mime_type' => 'application/pdf',
            'kich_thuoc' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'nguoi_tai_len_id' => $this->student->id]);
        if ($approval !== 'CHO_DUYET') {
            $version->refresh();
            $version->forceFill(['trang_thai_duyet' => $approval, 'nguoi_duyet_id' => $this->admin->id,
                'duyet_luc' => now(), 'ly_do_tu_choi' => $approval === 'TU_CHOI' ? 'Cần bổ sung' : null])->save();
        }
        $doc->forceFill(['phien_ban_hien_tai_id' => $version->id, 'ngay_nop' => now()])->save();
    }
}
