<?php

namespace Tests\Feature;

use App\Models\ChuongTrinhTruong;
use App\Models\DangKyTruong;
use App\Support\Buoc02;
use Illuminate\Support\Facades\DB;
use Tests\Support\Buoc02TestCase;

class Buoc04Test extends Buoc02TestCase
{
    public static function admissionWindows(): array
    {
        $cases=[];
        foreach (['manual','checklist'] as $mode) {
            foreach (['missing','missing_start','missing_end','future','expired','open','changed_to_future','changed_to_expired'] as $window) $cases[$mode.'_'.$window]=[$mode,$window];
        }
        return $cases;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('admissionWindows')]
    public function test_advisory_calendar_and_explicit_exception_are_enforced_on_both_submission_apis(string $mode, string $window): void
    {
        $this->prepare(); $row=DangKyTruong::orderBy('id')->first();
        $today=now('Asia/Ho_Chi_Minh')->toImmutable();
        [$start,$end]=match($window) {
            'missing'=>[null,null], 'missing_start'=>[null,$today->addDays(10)], 'missing_end'=>[$today->subDay(),null],
            'future'=>[$today->addDay(),$today->addDays(10)], 'expired'=>[$today->subDays(10),$today->subDay()],
            default=>[$today->subDays(10),$today->addDays(10)],
        };
        DB::table('chuong_trinh_truong')->where('id',1)->update(['ngay_mo_don'=>$start?->toDateString(),'han_nop_ho_so'=>$end?->toDateString()]);
        $before=DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson();
        $url=$this->path().'/'.$row->id.'/lan-nop';
        if ($mode==='checklist') {
            $documents=$this->path().'/'.$row->id.'/giay-to';
            $docId=$this->api('POST',$documents,['ma_yeu_cau'=>'TEST','ten_yeu_cau'=>'Giấy tờ thử','yeu_cau_ban_giay'=>false,'nguon_tai_lieu'=>'CHUNG','loai_giay_to_id'=>1],$this->staff)->assertCreated()->json('data.id');
            $doc=\App\Models\YeuCauGiayToTruong::findOrFail($docId);
            foreach(['CHON_PHIEN_BAN','DUYET'] as $action) $this->api('PATCH',$documents.'/'.$docId.'/thao-tac',[
                'thao_tac'=>$action,'phien_ban_cap_nhat'=>(int)$doc->lichSu()->max('id'),
                'phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id,
            ],$this->staff)->assertOk();
        }
        $review=$this->api('GET',$url.'/ra-soat',[],$this->staff)->assertOk()->json('data');
        $this->assertTrue(collect($review['dieu_kien'])->firstWhere('ma','BUOC_02')['dat']);
        if ($mode==='checklist') $this->assertTrue($review['du_dieu_kien']);
        // A calendar can change after the form/review was loaded: recheck on write.
        if (str_starts_with($window,'changed_to_')) {
            $window=substr($window,11);
            DB::table('chuong_trinh_truong')->where('id',1)->update([
                'ngay_mo_don'=>($window==='future'?$today->addDay():$today->subDays(10))->toDateString(),
                'han_nop_ho_so'=>($window==='future'?$today->addDays(10):$today->subDay())->toDateString(),
            ]);
            $before=DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson();
        }
        $payload=['loai'=>'LAN_DAU','ma_ra_soat'=>$review['ma_ra_soat'],'ma_chong_trung'=>(string)\Illuminate\Support\Str::uuid(),
            'nop_luc'=>now()->toIso8601String(),'xac_nhan_nop_thuc_te'=>true];
        $send=fn($extra=[])=>$mode==='manual' ? $this->submit($row,$extra) : $this->api('POST',$url,[...$payload,...$extra],$this->staff);
        $reasonKey=$mode==='manual'?'ly_do':'ghi_chu_noi_bo';
        $extra=[];
        if (in_array($window,['future','expired'],true)) {
            foreach ([[],[$reasonKey=>'Trường đã nhận hồ sơ'],['xac_nhan_ngoai_lich'=>true],
                ['xac_nhan_ngoai_lich'=>false,$reasonKey=>'Trường đã nhận hồ sơ'],['xac_nhan_ngoai_lich'=>true,$reasonKey=>'   ']] as $invalid) {
                $send($invalid)->assertUnprocessable()->assertJsonValidationErrors('xac_nhan_ngoai_lich');
                $this->assertNull($row->fresh()->ngay_nop);
                $this->assertSame(1,$row->lichSu()->count());
                $this->assertDatabaseCount('lan_nop_ho_so_truong',0);
            }
            $extra=['xac_nhan_ngoai_lich'=>true,$reasonKey=>'Trường đã xác nhận nhận hồ sơ ngoài lịch.'];
        }
        $send($extra)->assertStatus($mode==='manual'?200:201);
        $this->assertSame('DA_NOP',$row->fresh()->trang_thai);
        $this->assertEquals(now()->startOfSecond(),$row->fresh()->ngay_nop);
        $this->assertSame($extra[$reasonKey]??null,$row->lichSu()->latest('id')->first()->ly_do);
        $this->assertSame($before,DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson());
        $studentHistory=$this->api('GET',$this->path().'/'.$row->id.'/lich-su',[],$this->student)->assertOk()->getContent();
        $this->assertStringNotContainsString('Trường đã xác nhận nhận hồ sơ ngoài lịch.',$studentHistory);
        if ($mode==='checklist') {
            $send($extra)->assertOk(); // A retry retains one submission and one audit event.
            $this->assertDatabaseCount('lan_nop_ho_so_truong',1);
            $this->assertSame(2,$row->lichSu()->count());
        }
    }

    public function test_actual_submission_date_is_not_restricted_to_the_displayed_calendar(): void
    {
        $this->prepare(); $row=DangKyTruong::orderBy('id')->first(); $submitted=now()->toIso8601String();
        $this->travel(2)->days();
        DB::table('chuong_trinh_truong')->where('id',1)->update([
            'ngay_mo_don'=>now('Asia/Ho_Chi_Minh')->toDateString(),'han_nop_ho_so'=>now('Asia/Ho_Chi_Minh')->addDays(10)->toDateString(),
        ]);
        $this->submit($row,['ngay_nop'=>$submitted])->assertOk();
    }

    public static function submissionModes(): array
    {
        return ['manual'=>['manual'], 'checklist'=>['checklist']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('submissionModes')]
    public function test_calendar_acknowledgement_does_not_bypass_approval_step03_or_permissions(string $mode): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        DB::table('chuong_trinh_truong')->update(['han_nop_ho_so'=>now()->subDay()->toDateString()]);
        $send=function ($row, $user=null) use ($mode) {
            $reason='Đã xác minh thực tế';
            if ($mode==='manual') return $this->submit($row,['xac_nhan_ngoai_lich'=>true,'ly_do'=>$reason],$user);
            $url=$this->path().'/'.$row->id.'/lan-nop';
            $review=$this->api('GET',$url.'/ra-soat',[],$this->staff)->assertOk()->json('data');
            return $this->api('POST',$url,['loai'=>'LAN_DAU','ma_ra_soat'=>$review['ma_ra_soat'],
                'ma_chong_trung'=>(string)\Illuminate\Support\Str::uuid(),'nop_luc'=>now()->toIso8601String(),
                'xac_nhan_nop_thuc_te'=>true,'xac_nhan_ngoai_lich'=>true,'ghi_chu_noi_bo'=>$reason],$user??$this->staff);
        };
        $send($one,$this->student)->assertForbidden();
        $send($one,$this->account('STAFF'))->assertNotFound();
        $send($one)->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        $send($one)->assertConflict()->assertJsonPath('message','Trường chưa được phê duyệt tại Bước 02.');
        // Restore the calendar only for approval, then expire it before submission.
        DB::table('chuong_trinh_truong')->update(['han_nop_ho_so'=>now()->addDays(10)->toDateString()]);
        foreach([$one,$two] as $row)$this->act('DUYET',['dang_ky_id'=>$row->id],$this->staff)->assertOk();
        DB::table('chuong_trinh_truong')->update(['han_nop_ho_so'=>now()->subDay()->toDateString()]);
        if ($mode==='checklist') {
            foreach ([$one] as $row) {
                $documents=$this->path().'/'.$row->id.'/giay-to';
                $id=$this->api('POST',$documents,['ma_yeu_cau'=>'TEST','ten_yeu_cau'=>'Giấy tờ thử','yeu_cau_ban_giay'=>false,'nguon_tai_lieu'=>'CHUNG','loai_giay_to_id'=>1],$this->staff)->assertCreated()->json('data.id');
                $doc=\App\Models\YeuCauGiayToTruong::findOrFail($id);
                foreach (['CHON_PHIEN_BAN','DUYET'] as $action) $this->api('PATCH',$documents.'/'.$id.'/thao-tac',[
                    'thao_tac'=>$action,'phien_ban_cap_nhat'=>(int)$doc->lichSu()->max('id'),
                    'phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id,
                ],$this->staff)->assertOk();
            }
        }
        $send($one)->assertStatus($mode==='manual'?200:201);
        if ($mode==='manual') {
            $send($two)->assertOk();
            $this->assertNotNull($two->fresh()->ngay_nop);
        } else {
            $send($two)->assertConflict()->assertJsonPath('message','Chưa đủ điều kiện xác nhận lần nộp. Hãy rà soát lại checklist.');
            $this->assertNull($two->fresh()->ngay_nop);
            $this->assertSame(1,$two->lichSu()->count());
        }
    }

    private function act(string $action, array $extra = [], $user = null)
    {
        return $this->api('PATCH', '/ho-so-du-hoc/1/buoc-02', [
            'thao_tac'=>$action, 'phien_ban'=>Buoc02::stage($this->file)->phien_ban, ...$extra,
        ], $user ?? $this->student);
    }

    private function prepare(): void
    {
        $this->act('LUU', ['chuong_trinh_ids'=>[1,2]])->assertOk();
        foreach (DangKyTruong::all() as $row) $this->act('DUYET', ['dang_ky_id'=>$row->id], $this->staff)->assertOk();
        $this->choose()->assertOk(); $this->readyPaper(); $this->receive()->assertOk();
        $this->stage('HOAN_THIEN_HO_SO')->assertOk();
    }

    private function submit($row, array $extra = [], $user = null)
    {
        return $this->api('PATCH', $this->path().'/'.$row->id.'/ghi-nhan', [
            'phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'), 'trang_thai_hien_tai'=>'CHUAN_BI',
            'trang_thai'=>'DA_NOP', 'ngay_nop'=>now()->toIso8601String(), ...$extra,
        ], $user ?? $this->staff);
    }

    public function test_changed_choice_requires_review_but_reorder_keeps_approval_and_legacy_send_is_idempotent(): void
    {
        $this->act('LUU', ['chuong_trinh_ids'=>[1]])->assertOk()->assertJsonPath('data.items.0.trang_thai_phe_duyet', 'CHO_DUYET');
        $revision=Buoc02::stage($this->file)->phien_ban;
        $this->act('GUI_DUYET')->assertOk();
        $this->assertSame($revision, Buoc02::stage($this->file)->phien_ban);
        $one=DangKyTruong::first();
        $this->act('DUYET', ['dang_ky_id'=>$one->id], $this->admin)->assertOk();
        $this->act('LUU', ['chuong_trinh_ids'=>[2]])->assertConflict();
        $this->act('LUU', ['chuong_trinh_ids'=>[2], 'ly_do'=>'Đổi chương trình và kỳ'])->assertOk();
        $this->assertSame('DA_BO', $one->fresh()->trang_thai_phe_duyet);
        $this->assertSame('CHO_DUYET', DangKyTruong::where('chuong_trinh_truong_id',2)->first()->trang_thai_phe_duyet);
        $this->assertDatabaseCount('dang_ky_truong',2);
        $this->assertNotEmpty(Buoc02::stage($this->file)->lichSu()->latest('id')->first()->chi_tiet_truoc);
    }

    public function test_schedule_is_live_per_program_intake_and_never_filled_in_when_missing(): void
    {
        $this->prepare();
        DB::table('chuong_trinh_truong')->where('id',2)->update(['truong_id'=>1, 'thang_nhap_hoc'=>9]);
        DB::table('chuong_trinh_truong')->where('id',1)->update(['ngay_mo_don'=>null, 'han_nop_ho_so'=>null]);
        $before=DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson();
        foreach ([$this->admin,$this->staff,$this->student] as $user) {
            $list=$this->api('GET',$this->path(),[],$user)->assertOk();
            $list->assertJsonPath('data.items.0.chuong_trinh.lich_tuyen_sinh.trang_thai','CHUA_CAP_NHAT')
                ->assertJsonPath('data.items.0.chuong_trinh.lich_tuyen_sinh.tu_ngay',null)
                ->assertJsonPath('data.items.0.chuong_trinh.lich_tuyen_sinh.den_ngay',null)
                ->assertJsonPath('data.items.1.chuong_trinh.lich_tuyen_sinh.dang_nhan',true)
                ->assertJsonPath('data.buoc_04.da_duyet',1)->assertJsonPath('data.buoc_04.da_nop',0);
        }
        $this->assertSame($before,DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson());
        $newEnd=now('Asia/Ho_Chi_Minh')->addDays(2)->toDateString();
        DB::table('chuong_trinh_truong')->where('id',2)->update(['han_nop_ho_so'=>$newEnd]);
        $this->api('GET',$this->path(),[],$this->student)->assertOk()
            ->assertJsonPath('data.items.1.chuong_trinh.lich_tuyen_sinh.den_ngay',$newEnd)
            ->assertJsonPath('data.items.1.chuong_trinh.lich_tuyen_sinh.trang_thai','SAP_HET_HAN');
    }

    public function test_permissions_cannot_be_bypassed_and_out_of_order_reason_is_audited(): void
    {
        $this->prepare(); [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        $this->submit($one,[],$this->student)->assertForbidden();
        $this->submit($one,[],$this->account('STAFF'))->assertNotFound();
        foreach ([$this->student,$this->staff] as $user) {
            $this->api('PUT','/chuong-trinh-truong/1',['ngay_mo_don'=>'2026-01-01'],$user)->assertForbidden();
        }
        $this->submit($two)->assertConflict()->assertJsonPath('message','Cần ghi lý do nộp khác thứ tự đăng ký của học viên. Thứ tự ban đầu được giữ nguyên.');
        $this->submit($two,['ly_do'=>'Trường thứ hai đang nhận hồ sơ'])->assertOk();
        $this->assertSame(2,$two->fresh()->thu_tu_uu_tien);
        $this->assertSame('Trường thứ hai đang nhận hồ sơ',$two->lichSu()->latest('id')->first()->ly_do);
        $this->api('GET',$this->path(),[],$this->student)->assertOk()
            ->assertJsonPath('data.buoc_04.da_nop',1)->assertJsonPath('data.buoc_04.dang_xu_ly',1);
        $this->assertNull($one->fresh()->ngay_nop);
    }

    public function test_priority_is_applied_before_pagination(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        $this->api('GET',$this->path().'?per_page=1',[],$this->student)->assertOk()
            ->assertJsonPath('data.items.0.chuong_trinh.id',1);
        $this->act('LUU',['chuong_trinh_ids'=>[2,1]])->assertOk();
        $this->api('GET',$this->path().'?per_page=1',[],$this->student)->assertOk()
            ->assertJsonPath('data.items.0.chuong_trinh.id',2);
    }

    public function test_three_approvals_can_submit_without_changing_legacy_limit_and_never_auto_submit(): void
    {
        $this->prepare();
        $school=\App\Models\Truong::findOrFail(1)->replicate();
        $school->ma_truong='TEST3'; $school->save();
        $program=ChuongTrinhTruong::findOrFail(1)->replicate();
        $program->ma_chuong_trinh='TEST3'; $program->truong_id=$school->id; $program->save();
        $this->act('LUU',['chuong_trinh_ids'=>[1,2,$program->id]])->assertOk();
        $third=DangKyTruong::where('chuong_trinh_truong_id',$program->id)->first();
        $this->act('DUYET',['dang_ky_id'=>$third->id],$this->admin)->assertOk();
        [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        $this->submit($one)->assertOk();
        $this->submit($two)->assertOk();
        $this->assertNull($third->fresh()->ngay_nop);
        $this->submit($third,[],$this->admin)->assertOk();
        $this->assertCount(3,Buoc02::occupied($this->file));
        $this->assertSame(1,(int)$this->file->fresh()->gioi_han_truong_dang_nop);
        $this->api('PATCH',$this->path().'/'.$one->id.'/ghi-nhan',[
            'phien_ban_cap_nhat'=>(int)$one->lichSu()->max('id'),'trang_thai_hien_tai'=>'DA_NOP',
            'trang_thai'=>'TRUOT','ngay_ket_qua'=>now()->toIso8601String(),'noi_dung_ket_qua'=>'Không đạt.',
        ],$this->staff)->assertOk();
        $this->assertSame('DA_NOP',$third->fresh()->trang_thai);
        $this->api('GET',$this->path(),[],$this->student)->assertOk()
            ->assertJsonPath('data.buoc_04.da_duyet',3)->assertJsonPath('data.buoc_04.da_nop',3)
            ->assertJsonPath('data.buoc_04.dang_xu_ly',2)->assertJsonMissingPath('data.buoc_04.gioi_han');
    }

    public static function unlimitedModes(): array
    {
        return [['manual',1],['manual',2],['checklist',1],['checklist',2]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unlimitedModes')]
    public function test_four_distinct_schools_submit_independently_and_retries_do_not_duplicate(string $mode, int $oldLimit): void
    {
        DB::table('ho_so_du_hoc')->where('id',1)->update(['gioi_han_truong_dang_nop'=>$oldLimit]);
        $ids=[1];
        for ($i=3;$i<=5;$i++) {
            $school=\App\Models\Truong::findOrFail(1)->replicate();$school->ma_truong='MANY'.$i;$school->save();
            $program=ChuongTrinhTruong::findOrFail(1)->replicate();$program->ma_chuong_trinh='MANY'.$i;$program->truong_id=$school->id;$program->save();$ids[]=$program->id;
        }
        $this->act('LUU',['chuong_trinh_ids'=>$ids])->assertOk();
        foreach (DangKyTruong::all() as $row) $this->act('DUYET',['dang_ky_id'=>$row->id],$this->staff)->assertOk();
        $this->assertSame(0,DangKyTruong::whereNotNull('ngay_nop')->count());
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        foreach (DangKyTruong::orderBy('thu_tu_uu_tien')->get() as $row) {
            if ($mode==='manual') {
                $payload=['phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->toIso8601String()];
                $url=$this->path().'/'.$row->id.'/ghi-nhan';
                $this->api('PATCH',$url,$payload,$this->staff)->assertOk();
                $this->api('PATCH',$url,$payload,$this->staff)->assertConflict();
            } else {
                $documents=$this->path().'/'.$row->id.'/giay-to';
                $id=$this->api('POST',$documents,['ma_yeu_cau'=>'TEST','ten_yeu_cau'=>'Giấy tờ thử','yeu_cau_ban_giay'=>false,'nguon_tai_lieu'=>'CHUNG','loai_giay_to_id'=>1],$this->staff)->assertCreated()->json('data.id');
                $doc=\App\Models\YeuCauGiayToTruong::findOrFail($id);
                foreach (['CHON_PHIEN_BAN','DUYET'] as $action) $this->api('PATCH',$documents.'/'.$id.'/thao-tac',[
                    'thao_tac'=>$action,'phien_ban_cap_nhat'=>(int)$doc->lichSu()->max('id'),'phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id,
                ],$this->staff)->assertOk();
                $url=$this->path().'/'.$row->id.'/lan-nop';
                $review=$this->api('GET',$url.'/ra-soat',[],$this->staff)->assertOk()->json('data');
                $this->assertTrue($review['du_dieu_kien']);
                $payload=['loai'=>'LAN_DAU','ma_ra_soat'=>$review['ma_ra_soat'],'ma_chong_trung'=>(string)\Illuminate\Support\Str::uuid(),'nop_luc'=>now()->toIso8601String(),'xac_nhan_nop_thuc_te'=>true];
                $this->api('POST',$url,$payload,$this->staff)->assertCreated();
                $this->api('POST',$url,$payload,$this->staff)->assertOk();
                $this->assertSame(1,$row->lanNop()->count());
            }
            $this->assertSame(2,$row->lichSu()->count());
        }
        $this->assertCount(4,Buoc02::occupied($this->file));
        $this->assertSame($oldLimit,(int)$this->file->fresh()->gioi_han_truong_dang_nop);
        $this->assertDatabaseCount('lich_su_chon_truong',0);
        $this->api('GET',$this->path().'?buoc_04=1',[],$this->student)->assertOk()->assertJsonPath('data.buoc_04.da_nop',4)->assertJsonPath('data.pagination.total',4);
    }

    public function test_step04_filters_before_pagination_and_preserves_legacy_submissions(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        $this->act('DUYET',['dang_ky_id'=>$two->id],$this->staff)->assertOk();
        foreach ([$this->admin,$this->staff,$this->student] as $user) {
            $this->api('GET',$this->path().'?buoc_04=1&per_page=1',[],$user)->assertOk()->assertJsonPath('data.pagination.total',1)->assertJsonPath('data.items.0.id',$two->id);
        }
        $one->forceFill(['trang_thai_phe_duyet'=>null,'thu_tu_uu_tien'=>null,'trang_thai'=>'DA_NOP','ngay_nop'=>now()])->save();
        $before=$one->fresh()->getAttributes();
        $this->api('GET',$this->path().'?buoc_04=1',[],$this->student)->assertOk()->assertJsonPath('data.pagination.total',2);
        $this->api('GET',$this->path().'/'.$one->id,[],$this->student)->assertOk()->assertJsonPath('data.trang_thai','DA_NOP');
        $this->assertSame($before,$one->fresh()->getAttributes());
    }

    public function test_choice_history_count_pagination_and_unchanged_save_preserve_events(): void
    {
        $this->prepare();
        for ($i=0;$i<12;$i++) $this->act('LUU',['chuong_trinh_ids'=>$i%2 ? [1,2] : [2,1]])->assertOk();
        $count=Buoc02::stage($this->file)->lichSu()->where('su_kien','like','B02_%')->count();
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertConflict();
        $this->api('GET','/ho-so-du-hoc/1/buoc-02',[],$this->student)->assertOk()->assertJsonPath('data.so_hoat_dong',$count);
        $first=$this->api('GET','/ho-so-du-hoc/1/buoc-02/lich-su',[],$this->staff)->assertOk()->assertJsonPath('data.pagination.total',$count)->assertJsonCount(10,'data.items')->json('data.items');
        $second=$this->api('GET','/ho-so-du-hoc/1/buoc-02/lich-su?page=2',[],$this->staff)->assertOk()->json('data.items');
        $this->assertCount($count,array_unique(array_column([...$first,...$second],'id')));
        $this->assertNotEmpty($first[0]['nguoi_thuc_hien']);
        $this->assertSame('DA_DUYET',$first[0]['truoc']['items'][0]['trang_thai_phe_duyet']);
        $this->assertSame('DA_DUYET',$first[0]['sau']['items'][0]['trang_thai_phe_duyet']);
        $this->assertSame(1,(int)$this->file->fresh()->gioi_han_truong_dang_nop);
    }
}
