<?php
namespace Tests\Feature;
use App\Models\{NguoiDung,YeuCauTuVan};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Cache};
use Illuminate\Support\Str;
use Tests\TestCase;
class ConsultationRequestTest extends TestCase
{
    protected array $tokens=[];
    protected function setUp(): void {
        parent::setUp(); $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('nguoi_dung',function(Blueprint $t){$t->id();$t->string('email')->unique();$t->string('password');$t->string('role');$t->string('trang_thai');$t->timestamps();});
        Schema::create('nhan_vien',function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_dung_id');$t->string('ho_ten');$t->string('trang_thai')->default('DANG_LAM');});
        Schema::create('hoc_sinh',function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_dung_id');$t->string('ho_ten');});
        DB::statement("CREATE TABLE yeu_cau_tu_van (id INTEGER PRIMARY KEY AUTOINCREMENT, nguoi_dung_id INTEGER NULL REFERENCES nguoi_dung(id), nhan_vien_id INTEGER NULL REFERENCES nhan_vien(id), ho_ten_lien_he VARCHAR(150) NOT NULL, email_lien_he VARCHAR(254) NULL, so_dien_thoai_lien_he VARCHAR(20) NULL, noi_dung TEXT NOT NULL, trang_thai TEXT DEFAULT 'PENDING' CHECK(trang_thai IN ('PENDING','IN_PROGRESS','COMPLETED')), ket_qua_xu_ly TEXT NULL, hoan_thanh_luc DATETIME NULL, created_at DATETIME, updated_at DATETIME, CHECK((trang_thai='COMPLETED' AND hoan_thanh_luc IS NOT NULL AND LENGTH(TRIM(ket_qua_xu_ly))>0) OR (trang_thai<>'COMPLETED' AND hoan_thanh_luc IS NULL)))");
        foreach(['admin'=>'ADMIN','staff'=>'STAFF','staff2'=>'STAFF','student'=>'STUDENT','locked'=>'STAFF'] as $name=>$role) {
            $u=new NguoiDung; $u->forceFill(['email'=>$name.'@contact.test','password'=>'test12345','role'=>$role,'trang_thai'=>$name==='locked'?'BI_KHOA':'HOAT_DONG'])->save();
            if ($role === 'STAFF') DB::table('nhan_vien')->insert(['nguoi_dung_id'=>$u->id,'ho_ten'=>$name,'trang_thai'=>'DANG_LAM']);
            $this->tokens[$name]=app('tymon.jwt')->fromUser($u);
        }
    }
    protected function payload(array $overrides=[]):array { return array_replace(['name'=>'Nguyễn Minh Anh','phone'=>'+84 912 345 678','birth_year'=>2007,'program'=>'D4-1','content'=>'Tìm hiểu học phí và điều kiện.','submission_id'=>(string)Str::uuid()],$overrides); }
    protected function api(?string $role,string $method,string $path,array $data=[]){$this->app['auth']->forgetGuards();return $this->json($method,'/api'.$path,$data,$role?['Authorization'=>'Bearer '.$this->tokens[$role]]:[]);}
    public function test_guest_submission_and_durable_duplicate_protection():void {
        $payload=$this->payload(['nguoi_dung_id'=>1,'nhan_vien_id'=>1,'trang_thai'=>'COMPLETED']);
        $this->api(null,'POST','/public/yeu-cau-tu-van',$payload)->assertCreated();
        $item=YeuCauTuVan::firstOrFail();$this->assertSame('PENDING',$item->trang_thai);$this->assertNull($item->nguoi_dung_id);$this->assertNull($item->nhan_vien_id);$this->assertSame('0912345678',$item->so_dien_thoai_lien_he);
        $meta=json_decode($item->noi_dung,true);$this->assertSame('Form Liên hệ',$meta['source']);$this->assertSame(2007,$meta['birth_year']);$this->assertSame('D4-1',$meta['program']);
        // Same UUID remains idempotent even if the server cache is lost.
        Cache::flush();$this->api(null,'POST','/public/yeu-cau-tu-van',$payload)->assertCreated();
        $this->api(null,'POST','/public/yeu-cau-tu-van',array_replace($payload,['submission_id'=>(string)Str::uuid()]))->assertCreated();
        $this->assertSame(1,YeuCauTuVan::count());
        $this->api(null,'POST','/public/yeu-cau-tu-van',array_replace($payload,['content'=>'Đã thay đổi']))->assertStatus(409);
        $this->assertSame(5,NguoiDung::count());$this->assertFalse(Schema::hasTable('hp_chat_threads'));$this->assertFalse(Schema::hasTable('ho_so_du_hoc'));
    }
    public function test_managers_cannot_submit_customer_contact_requests(): void {
        foreach(['admin','staff','staff2'] as $actor) $this->api($actor,'POST','/public/yeu-cau-tu-van',$this->payload())->assertForbidden();
        $this->assertSame(0,YeuCauTuVan::count());
        $this->api('student','POST','/public/yeu-cau-tu-van',$this->payload())->assertCreated();
        $this->assertSame(1,YeuCauTuVan::count());
    }
    public function test_validation_and_optional_fields():void {
        foreach([['name'=>''],['phone'=>''],['phone'=>'0123456789'],['phone'=>['0912345678']],['name'=>'<script>'],['birth_year'=>now()->year+1],['program'=>'other'],['content'=>str_repeat('a',2001)]] as $invalid) $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload($invalid))->assertUnprocessable();
        $this->assertSame(0,YeuCauTuVan::count());
        $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload(['birth_year'=>null,'content'=>null,'program'=>'UNDECIDED']))->assertCreated();
        $this->assertSame(1,YeuCauTuVan::count());
    }
    public function test_spam_limits_and_honeypot():void {
        $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload(['website'=>'spam.example']))->assertUnprocessable();
        for($i=0;$i<3;$i++)$this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload(['content'=>'Câu hỏi '.$i]))->assertCreated();
        $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload(['content'=>'Câu hỏi tiếp']))->assertStatus(429);
        $this->assertSame(3,YeuCauTuVan::count());
    }
    public function test_management_authorization_and_three_statuses_without_assignment():void {
        $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload())->assertCreated();$id=YeuCauTuVan::first()->id;
        foreach([null,'student','locked'] as $actor) {
            $code=$actor==='student'?403:401;
            $this->api($actor,'GET','/yeu-cau-tu-van')->assertStatus($code);
            $this->api($actor,'PATCH','/yeu-cau-tu-van/'.$id,['status'=>'COMPLETED'])->assertStatus($code);
        }
        foreach(['admin','staff','staff2'] as $actor) $this->api($actor,'GET','/yeu-cau-tu-van')->assertOk()->assertJsonPath('data.items.0.source','Form Liên hệ')->assertJsonPath('data.items.0.birth_year',2007)->assertJsonPath('data.items.0.program','Du học tiếng Hàn (D4-1)');
        $this->api('admin','PATCH','/yeu-cau-tu-van/'.$id,['status'=>'IN_PROGRESS'])->assertOk()->assertJsonPath('data.status','IN_PROGRESS');
        $this->api('staff2','PATCH','/yeu-cau-tu-van/'.$id,['status'=>'COMPLETED'])->assertOk();
        $item=YeuCauTuVan::find($id);$this->assertNotNull($item->hoan_thanh_luc);$this->assertNotEmpty($item->ket_qua_xu_ly);$this->assertNull($item->nhan_vien_id);
        $this->api('staff','PATCH','/yeu-cau-tu-van/'.$id,['status'=>'PENDING'])->assertOk();$this->assertNull($item->fresh()->hoan_thanh_luc);
        $this->api('admin','PATCH','/yeu-cau-tu-van/'.$id,['status'=>'DELETED'])->assertUnprocessable();
    }
    public function test_legacy_records_remain_readable_and_unchanged():void {
        $legacy=YeuCauTuVan::create(['ho_ten_lien_he'=>'Khách cũ','so_dien_thoai_lien_he'=>'0987654321','noi_dung'=>'[Trợ lý AI HP – học viên xác nhận gửi yêu cầu tư vấn]\nNội dung cũ','trang_thai'=>'PENDING']);$before=$legacy->fresh()->getAttributes();
        $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload())->assertCreated();
        $this->api('admin','GET','/yeu-cau-tu-van')->assertOk()->assertJsonCount(2,'data.items')->assertJsonPath('data.items.1.source','Trợ lý AI HP (trước đây)')->assertJsonPath('data.items.1.content',$legacy->noi_dung);
        $this->assertSame($before,$legacy->fresh()->getAttributes());
        $this->api('staff','GET','/yeu-cau-tu-van?status=COMPLETED')->assertOk()->assertJsonCount(0,'data.items');
    }

    public function test_departed_staff_cannot_read_or_process_requests_with_existing_token(): void {
        $this->api(null,'POST','/public/yeu-cau-tu-van',$this->payload())->assertCreated();
        $item=YeuCauTuVan::firstOrFail();
        $this->api('staff','PATCH','/yeu-cau-tu-van/'.$item->id,['status'=>'IN_PROGRESS'])->assertOk();
        DB::table('nhan_vien')->where('ho_ten','staff')->update(['trang_thai'=>'NGHI_LAM']);
        $before=$item->fresh()->getAttributes();
        foreach(['/yeu-cau-tu-van','/hp-ai/consultations'] as $path) $this->api('staff','GET',$path)->assertForbidden();
        foreach(['PENDING','IN_PROGRESS','COMPLETED'] as $status) $this->api('staff','PATCH','/yeu-cau-tu-van/'.$item->id,['status'=>$status])->assertForbidden();
        $this->assertSame($before,$item->fresh()->getAttributes());
        $this->api('staff','GET','/me')->assertOk();
        foreach(['admin','staff2'] as $actor) {
            foreach(['/yeu-cau-tu-van','/hp-ai/consultations'] as $path) $this->api($actor,'GET',$path)->assertOk();
            $this->api($actor,'PATCH','/yeu-cau-tu-van/'.$item->id,['status'=>'COMPLETED'])->assertOk();
        }
        $this->assertSame(1,YeuCauTuVan::count());
        $this->assertSame($before['noi_dung'],$item->fresh()->noi_dung);
    }
}
