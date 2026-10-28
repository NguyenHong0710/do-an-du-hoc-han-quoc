<?php
namespace Tests\Support;

abstract class Buoc02TestCase extends TiepNhanTestCase
{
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
