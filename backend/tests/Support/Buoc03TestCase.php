<?php

namespace Tests\Support;

use App\Models\GiaiDoanHoSo;
use App\Models\GiayToHoSo;
use App\Support\KhoiTaoHoSoDuHoc;
use App\Support\QuyTrinhBuoc03;
use App\Support\RaSoatNopTruong;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DangKyTruongTestCase;
use Tests\Support\GiayToSqliteSchema;
use Tests\Support\TienDoT2SqliteSchema;
use Tests\Support\TruongSqliteSchema;

abstract class Buoc03TestCase extends DangKyTruongTestCase
{

    protected bool $submissionSchema = true;
    protected GiayToHoSo $doc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        Storage::fake('ho_so_private');
        (require database_path('migrations/2026_09_18_000010_create_loai_giay_to_table.php'))->up();
        GiayToSqliteSchema::create(true);
        \Tests\Support\NopTruongSqliteSchema::create();
        foreach (['000014' => 'ghi_chu_ho_so', '000011' => 'giai_doan_ho_so', '000013' => 'tien_do_ho_so'] as $number => $table) {
            TruongSqliteSchema::createCheckedTable($table, '2026_09_18_'.$number.'_create_'.$table.'_table.php');
        }
        foreach ([...KhoiTaoHoSoDuHoc::CHINH, ...KhoiTaoHoSoDuHoc::CON] as $i => $code) {
            $stage = GiaiDoanHoSo::forceCreate(['id' => 100 + $i, 'ma_giai_doan' => $code, 'ten_giai_doan' => $code,
                'thu_tu' => $i < 13 ? $i + 1 : $i - 12, 'giai_doan_cha_id' => $i >= 13 ? 102 : null,
                'cach_xac_dinh' => $i === 2 ? 'TU_BUOC_CON' : ($i === 13 ? 'TU_GIAY_TO' : 'THU_CONG')]);
            foreach ([$this->file, $this->otherFile] as $file) $file->tienDoHoSo()->create(['giai_doan_ho_so_id' => $stage->id, 'trang_thai' => in_array($i, [2,13]) ? null : 'NOT_STARTED']);
        }
        TienDoT2SqliteSchema::create();
        DB::table('loai_giay_to')->insert(['id' => 1, 'ma_loai' => 'TUY_CHON', 'ten_loai' => 'Giấy tờ cấu hình']);
        $this->doc = $this->file->giayToHoSo()->create(['loai_giay_to_id' => 1]);
        (require database_path('migrations/2026_10_19_000001_add_buoc03_document_workflow.php'))->up();
    }

    protected function base(): string { return '/ho-so-du-hoc/'.$this->file->id.'/giay-to'; }
    protected function review(): array { return QuyTrinhBuoc03::review($this->file->fresh()); }
    protected function edit(array $data, $user = null, $file = null) {
        return $this->api('PATCH', '/ho-so-du-hoc/'.($file ?? $this->file)->id.'/giay-to/'.$this->doc->id.'/buoc-03',
            ['phien_ban_cap_nhat' => (int) $this->doc->lichSu()->max('id'), 'noi_dung' => 'Xác minh yêu cầu thực tế', ...$data], $user ?? $this->staff);
    }
    protected function config(bool $stamp = true, bool $translate = true): array {
        return ['thao_tac' => 'CAU_HINH', 'can_dich_thuat' => $translate, 'can_cong_chung' => $translate, 'thuoc_bo_tem' => $stamp,
            'ban_giay' => [['loai_ban' => 'Bản gốc', 'so_can_nop' => 1, 'ap_dung' => true], ['loai_ban' => 'Bản sao chứng thực', 'so_can_nop' => 2, 'ap_dung' => true]]];
    }
    protected function approvedFile(): void {
        $this->api('POST', $this->base().'/'.$this->doc->id.'/phien-ban', ['file' => UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\nTest document"), 'phien_ban_cap_nhat' => (int) $this->doc->lichSu()->max('id')], $this->student)->assertCreated();
        $this->api('PATCH', $this->base().'/'.$this->doc->id.'/thao-tac', ['thao_tac' => 'DUYET', 'phien_ban_cap_nhat' => (int) $this->doc->lichSu()->max('id'), 'phien_ban_giay_to_id' => $this->doc->fresh()->phien_ban_hien_tai_id], $this->staff)->assertOk();
    }
    protected function prepared(bool $stamp = true): void {
        $this->edit($this->config($stamp))->assertOk();
        $this->approvedFile();
        $this->edit(['thao_tac' => 'NHAN_BAN', 'ban_giay' => [['loai_ban' => 'Bản gốc', 'so_da_nhan' => 1], ['loai_ban' => 'Bản sao chứng thực', 'so_da_nhan' => 2]]])->assertOk();
        foreach (['DICH_THUAT','CONG_CHUNG'] as $action) $this->edit(['thao_tac' => $action, 'trang_thai' => 'COMPLETED'])->assertOk();
    }
    protected function stage(string $code, string $state = 'COMPLETED', array $extra = [], $user = null) {
        $row = $this->file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', $code))->firstOrFail();
        return $this->api('PATCH', '/ho-so-du-hoc/'.$this->file->id.'/tien-do/'.$row->id, [
            'phien_ban' => $row->phien_ban, 'trang_thai' => $state, 'ngay_bat_dau' => now()->format('Y-m-d\TH:i:sP'),
            'ngay_hoan_thanh' => $state === 'COMPLETED' ? now()->format('Y-m-d\TH:i:sP') : null,
            'noi_dung_cong_khai' => 'Đã rà soát công đoạn', 'ghi_chu' => null, 'ly_do_khong_ap_dung' => null, ...$extra], $user ?? $this->staff);
    }

}
