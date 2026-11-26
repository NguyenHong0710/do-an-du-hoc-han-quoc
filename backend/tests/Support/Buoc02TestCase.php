<?php
namespace Tests\Support;

abstract class Buoc02TestCase extends TiepNhanTestCase
{
    /** Complete real default academic evidence without replacing the test's original document. */
    protected function completeStep03(): void
    {
        $original=$this->doc;
        foreach(['HOC_BA','BANG_TOT_NGHIEP'] as $code) {
            $type=\App\Models\LoaiGiayTo::firstOrCreate(['ma_loai'=>$code],['ten_loai'=>$code,'trang_thai'=>'HOAT_DONG']);
            $this->doc=$this->file->giayToHoSo()->firstOrCreate(['loai_giay_to_id'=>$type->id]);
            if (!$this->doc->phien_ban_hien_tai_id) {
                $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();
                foreach(['DICH_THUAT','CONG_CHUNG'] as $action)$this->edit(['thao_tac'=>$action,'trang_thai'=>'COMPLETED'])->assertOk();
            }
        }
        $this->doc=$original;
        foreach(\App\Support\QuyTrinhBuoc03::MANUAL as $code) {
            if (($this->review()['buoc'][$code]['trang_thai']??null)!=='COMPLETED') $this->stage($code)->assertOk();
        }
        $this->assertTrue($this->review()['hoan_thanh']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_10_23_000001_add_school_choice_workflow.php'))->up();
        // Only the isolated in-memory fixture has an open admission window.
        \Illuminate\Support\Facades\DB::table('chuong_trinh_truong')->update([
            'ngay_mo_don'=>now('Asia/Ho_Chi_Minh')->subDays(10)->toDateString(),
            'han_nop_ho_so'=>now('Asia/Ho_Chi_Minh')->addDays(30)->toDateString(),
        ]);
        $this->file->tienDoHoSo()->whereHas('giaiDoanHoSo',fn($q)=>$q->where('ma_giai_doan','TIEP_NHAN_HO_SO'))
            ->update(['trang_thai'=>'COMPLETED','ngay_bat_dau'=>now()->subDays(2),'ngay_hoan_thanh'=>now()->subDay()]);
    }
}
