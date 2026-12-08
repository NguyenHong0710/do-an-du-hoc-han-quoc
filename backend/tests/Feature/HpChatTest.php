<?php
namespace Tests\Feature;
use App\Models\{NguoiDung, HpChatThread as Thread, HpChatMessage as Message};
use App\Support\HpAi\{Catalog, ChatThreads};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Http, Cache};
use Illuminate\Support\Str;
use Tests\TestCase;
class HpChatTest extends TestCase {
    private array $users = [], $tokens = [];
    protected function setUp(): void {
        parent::setUp();
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        config(['hp_ai.key'=>'only-test-key','hp_ai.cache_store'=>'array','hp_ai.per_minute'=>100,'hp_ai.daily_calls'=>100]);
        Schema::create('nguoi_dung',function(Blueprint $t){$t->id();$t->string('email')->unique();$t->string('password');$t->string('role');$t->string('trang_thai');$t->timestamps();});
        foreach(['hoc_sinh','nhan_vien'] as $table) Schema::create($table,function(Blueprint $t) use ($table){$t->id();$t->unsignedBigInteger('nguoi_dung_id')->unique();$t->string('ho_ten');if ($table === 'nhan_vien') $t->string('trang_thai')->default('DANG_LAM');});
        (require database_path('migrations/2026_11_16_000001_create_hp_chat.php'))->up();
        foreach(['customer'=>'STUDENT','other'=>'STUDENT','staff1'=>'STAFF','staff2'=>'STAFF','admin'=>'ADMIN','locked'=>'STAFF'] as $name=>$role){
            $u=new NguoiDung; $u->forceFill(['email'=>$name.'@chat.test','password'=>'test12345','role'=>$role,'trang_thai'=>$name==='locked'?'BI_KHOA':'HOAT_DONG'])->save();
            if ($role === 'STAFF') DB::table('nhan_vien')->insert(['nguoi_dung_id'=>$u->id,'ho_ten'=>$name,'trang_thai'=>'DANG_LAM']);
            $this->users[$name]=$u; $this->tokens[$name]=app('tymon.jwt')->fromUser($u);
        }
        $p=['id'=>1,'name'=>'Chương trình tiếng','system'=>'D4-1','year'=>2027,'month'=>3,'gpa'=>6.5,'scale'=>10,'topik'=>0,'fee_min'=>4000000,'fee_max'=>4000000,'currency'=>'KRW','period'=>'NAM','scholarship'=>'','conditions'=>'','majors'=>[],'verified'=>false,'verified_date'=>null,'open'=>null,'deadline'=>null,'gap'=>3,'graduate_from'=>null,'graduate_to'=>null];
        $schools=[['id'=>5,'name'=>'Đại học Ngoại ngữ Busan','english'=>'BUFS','code'=>'BUFS','region'=>'Busan','intro'=>'','dorm'=>'','programs'=>[$p,array_replace($p,['id'=>2,'system'=>'D2-2','gpa'=>8])]],['id'=>4,'name'=>'Đại học Yeungnam','english'=>'Yeungnam','code'=>'YEUNGNAM','region'=>'Daegu','intro'=>'','dorm'=>'','programs'=>[array_replace($p,['id'=>3])]]];
        $this->app->instance(Catalog::class,new class($schools) extends Catalog {public function __construct(private array $s){} public function schools():array{return $this->s;}});
        $this->fake();
    }
    private function fake(?callable $during = null): void {
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        Http::fake(function($r) use($during){
            if($during)$during($r);
            $payload=json_decode($r['contents'][0]['parts'][0]['text'],true);
            return Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode(['opening_index'=>0,'answer_blocks'=>array_keys($payload['public_hp_information'])])]]]]]]);
        });
    }
    private function apiCall(?string $actor,string $method,string $path,array $data=[]){
        $this->app['auth']->forgetGuards();
        return $this->json($method,'/api'.$path,$data,$actor?['Authorization'=>'Bearer '.$this->tokens[$actor]]:[]);
    }
    private function send(string $actor,string $text,?int $thread=null,?string $uuid=null){return $this->apiCall($actor,'POST',$thread?'/chat/manage/'.$thread.'/messages':'/chat/messages',['message'=>$text,'client_id'=>$uuid??(string)Str::uuid()]);}
    private function action(string $actor,string $action,?int $thread=null,?int $staff=null,?string $uuid=null){return $this->apiCall($actor,'POST',$thread?'/chat/manage/'.$thread.'/action':'/chat/action',['action'=>$action,'client_id'=>$uuid??(string)Str::uuid(),'staff_id'=>$staff]);}
    public function test_authentication_and_owner_isolation():void {
        foreach(['/public/ai/status','/chat/conversation','/chat/manage'] as $url)$this->apiCall(null,'GET',$url)->assertUnauthorized();
        foreach(['/public/ai/chat','/chat/messages','/chat/action'] as $url)$this->apiCall(null,'POST',$url)->assertUnauthorized();
        $this->apiCall('locked','GET','/chat/conversation')->assertUnauthorized();
        $id=$this->apiCall('customer','GET','/chat/conversation')->assertOk()->json('data.thread.id');
        $other=$this->apiCall('other','GET','/chat/conversation')->assertOk()->json('data.thread.id');
        $this->assertNotSame($id,$other);
        $this->apiCall('other','GET','/chat/manage/'.$id)->assertForbidden();
        $this->apiCall('customer','GET','/chat/manage')->assertForbidden();
        $this->apiCall('customer','GET','/chat/conversation')->assertJsonPath('data.thread.id',$id);
        $this->assertSame(2,Thread::count());
    }
    public function test_managers_cannot_create_customer_conversations_or_handoff(): void {
        foreach (['admin', 'staff1', 'staff2'] as $actor) {
            $this->apiCall($actor, 'GET', '/chat/conversation')->assertForbidden();
            foreach (['/public/ai/chat', '/chat/messages', '/chat/action', '/chat/read'] as $path) {
                $this->apiCall($actor, 'POST', $path, ['message'=>'Hello', 'action'=>'handoff', 'client_id'=>(string)Str::uuid()])->assertForbidden();
            }
            $this->apiCall($actor, 'GET', '/chat/manage')->assertOk();
        }
        $this->assertSame(0, Thread::count());
        $this->assertSame(0, Message::count());
        Http::assertNothingSent();
    }
    public function test_ai_is_saved_gpa_context_survives_reload_and_dedupe():void {
        $uuid=(string)Str::uuid();
        $r=$this->send('customer','Em GPA 7.0 có trường nào phù hợp?',null,$uuid)->assertOk();
        $r->assertJsonPath('data.criteria.scale',10)->assertJsonPath('data.criteria.gpa',7);
        $this->assertCount(2,$r->json('data.messages'));
        $this->assertSame([1],$r->json('data.messages.1.payload.cards.0.program_ids'));
        $this->send('customer','Em GPA 7.0 có trường nào phù hợp?',null,$uuid)->assertOk();
        $this->assertSame(2,Message::count()); Http::assertSentCount(1);
        $this->send('customer','Nội dung thay đổi',null,$uuid)->assertStatus(409);
        $this->tokens['customer']=app('tymon.jwt')->fromUser($this->users['customer']);
        $this->apiCall('customer','GET','/chat/conversation')->assertOk()->assertJsonCount(2,'data.messages');
        $r=$this->send('customer','Em muốn học ở Busan')->assertOk();
        $r->assertJsonPath('data.criteria.gpa',7)->assertJsonPath('data.criteria.region','Busan')->assertJsonCount(1,'data.messages.3.payload.cards');
        $this->assertSame(1,Thread::count());
        $this->assertStringNotContainsString('criteria',DB::table('hp_chat_threads')->value('ai_context'));
    }
    public function test_two_way_handoff_all_staff_permissions_transfer_and_resume():void {
        $this->send('customer','GPA 7.0')->assertOk();
        $r=$this->action('customer','handoff')->assertOk()->assertJsonPath('data.thread.mode','WAITING');$id=$r->json('data.thread.id');
        foreach(['staff1','staff2'] as $staff)$this->apiCall($staff,'GET','/chat/manage?status=WAITING')->assertOk()->assertJsonCount(1,'data.items');
        $this->send('customer','Xin chào nhân viên, tôi tên Bí Mật, 0912345678. GPA 9.0 ở Seoul.')->assertOk();
        Http::assertSentCount(1);
        $claim=(string)Str::uuid();
        $this->action('staff1','claim',$id,null,$claim)->assertOk()->assertJsonPath('data.thread.mode','HUMAN');
        $this->action('staff2','claim',$id)->assertStatus(409);
        $this->send('staff2','Không được phép',$id)->assertForbidden();
        $uuid=(string)Str::uuid();
        $this->send('staff1','Chào bạn, HP sẽ giúp bạn nhé.',$id,$uuid)->assertOk();
        $count=Message::count();$this->send('staff1','Chào bạn, HP sẽ giúp bạn nhé.',$id,$uuid)->assertOk();$this->assertSame($count,Message::count());
        $r=$this->apiCall('customer','GET','/chat/conversation')->assertOk();
        $this->assertSame('Chào bạn, HP sẽ giúp bạn nhé.',array_slice($r->json('data.messages'),-1)[0]['text']);
        $this->action('staff1','transfer',$id,$this->users['staff2']->id)->assertForbidden();
        $this->action('admin','transfer',$id,$this->users['staff2']->id)->assertOk();
        $this->send('staff1','Tin sau chuyển giao',$id)->assertForbidden();
        $this->action('staff1','claim',$id,null,$claim)->assertForbidden();
        $this->send('staff2','Nhân viên mới đã nhận thông tin.',$id)->assertOk();
        $this->send('admin','Admin hỗ trợ.',$id)->assertOk();
        $this->action('staff2','finish',$id)->assertOk()->assertJsonPath('data.thread.mode','AI');
        $this->apiCall('staff2','GET','/chat/manage?status=CLOSED')->assertJsonCount(1,'data.items');
        $this->send('customer','Em muốn học ở Busan')->assertOk()->assertJsonPath('data.criteria.gpa',7);
        Http::assertSent(function($r){$this->assertStringNotContainsString('0912345678',$r->body());$this->assertStringNotContainsString('Bí Mật',$r->body());$this->assertStringNotContainsString('Nhân viên mới',$r->body());return true;});
    }
    public function test_handoff_cancels_in_flight_ai_answer():void {
        $this->fake(function(){app(ChatThreads::class)->transition(Thread::first()->id,$this->users['customer'],'handoff',(string)Str::uuid());});
        $r=$this->send('customer','Em GPA 7.0')->assertOk()->assertJsonPath('data.thread.mode','WAITING');
        $this->assertSame(0,Message::where('role','assistant')->count());
        $this->assertFalse($r->json('data.thread.ai_pending'));
        $this->send('customer','Tôi đang đợi nhân viên.')->assertOk();Http::assertSentCount(1);
    }
    public function test_failed_ai_retry_is_persistent_and_deduplicated():void {
        Http::swap(new \Illuminate\Http\Client\Factory);Http::fake(['*'=>Http::response([],429)]);
        $uuid=(string)Str::uuid();$r=$this->send('customer','Em GPA 7.0',null,$uuid)->assertOk();
        $this->assertNotEmpty($r->json('data.send_error'));
        $r->assertJsonPath('data.messages.0.delivery','failed');
        $this->fake();$this->send('customer','Em GPA 7.0',null,$uuid)->assertOk();
        $this->assertSame(2,Message::count());$this->assertSame(1,Message::where('role','user')->count());
        $this->apiCall('customer','GET','/chat/conversation?after=1')->assertJsonPath('data.deliveries.0.delivery','sent');
    }
    public function test_pagination_order_and_request_fields_cannot_cross_accounts():void {
        $t=app(ChatThreads::class)->mine($this->users['customer']->id);
        for($i=1;$i<=125;$i++)Message::create(['thread_id'=>$t->id,'role'=>'user','text'=>'Tin '.$i,'dedupe_key'=>'seed:'.$i,'delivery'=>'sent']);
        $r=$this->apiCall('customer','GET','/chat/conversation')->assertOk()->assertJsonCount(50,'data.messages');
        $this->assertTrue($r->json('data.has_older'));$this->assertSame(76,$r->json('data.messages.0.id'));
        $this->apiCall('customer','GET','/chat/conversation?before=76')->assertJsonPath('data.messages.0.id',26);
        $this->apiCall('customer','GET','/chat/conversation?after=100')->assertJsonCount(25,'data.messages');
        $this->apiCall('other','GET','/chat/conversation?thread_id='.$t->id)->assertJsonCount(0,'data.messages');
    }
    public function test_expired_ai_lease_allows_safe_retry_and_unique_account_constraint():void {
        $t=app(ChatThreads::class)->mine($this->users['customer']->id);
        $uuid=(string)Str::uuid();$m=Message::create(['thread_id'=>$t->id,'role'=>'user','text'=>'GPA 7.0','dedupe_key'=>'user:'.$this->users['customer']->id.':'.$uuid,'delivery'=>'processing']);
        $t->update(['ai_message_id'=>$m->id,'ai_token'=>(string)Str::uuid(),'ai_started_at'=>now()->subSeconds(90)]);
        $this->apiCall('customer','GET','/chat/conversation')->assertJsonPath('data.messages.0.delivery','failed')->assertJsonPath('data.thread.ai_pending',false);
        $this->send('customer','GPA 7.0',null,$uuid)->assertOk();$this->assertSame(2,Message::count());
        $this->expectException(\Illuminate\Database\QueryException::class);
        Thread::create(['user_id'=>$this->users['customer']->id]);
    }

    public function test_admin_replies_directly_without_false_claim_or_transfer():void {
        $this->action('customer','handoff')->assertOk();$id=Thread::first()->id;
        $this->assertSame('Cảm ơn bạn đã quan tâm! Nhân viên tư vấn HP sẽ hỗ trợ bạn trong thời gian sớm nhất nhé!',Message::first()->text);
        $uuid=(string)Str::uuid();
        $r=$this->send('admin','Admin hỗ trợ trực tiếp.',$id,$uuid)->assertOk()->assertJsonPath('data.thread.mode','HUMAN')->assertJsonPath('data.thread.staff_id',$this->users['admin']->id);
        $r->assertJsonPath('data.messages.1.sender_name','admin@chat.test')->assertJsonPath('data.messages.1.role','staff');
        $this->assertSame(1,Message::where('role','system')->count());
        $this->send('admin','Admin hỗ trợ trực tiếp.',$id,$uuid)->assertOk();$this->assertSame(2,Message::count());
        foreach(['staff1','staff2'] as $staff) {
            $this->apiCall($staff,'GET','/chat/manage?status=WAITING')->assertJsonCount(0,'data.items');
            $this->apiCall($staff,'GET','/chat/manage/'.$id)->assertForbidden();
            $this->send($staff,'Không được gửi',$id)->assertForbidden();
        }
        $this->action('admin','finish',$id)->assertOk();
        // A retried already-delivered admin message must not reopen a finished conversation.
        $this->send('admin','Admin hỗ trợ trực tiếp.',$id,$uuid)->assertOk()->assertJsonPath('data.thread.mode','AI');
        $this->send('admin','Admin tiếp tục hỗ trợ.',$id)->assertOk()->assertJsonPath('data.thread.mode','HUMAN')->assertJsonPath('data.thread.ended_at',null);
        $this->assertSame(2,Message::where('role','system')->count());Http::assertNothingSent();
    }
    public function test_staff_privacy_admin_assistance_and_previous_staff_closed_history():void {
        DB::table('nhan_vien')->where('nguoi_dung_id',$this->users['staff1']->id)->update(['ho_ten'=>'Trường']);
        DB::table('nhan_vien')->where('nguoi_dung_id',$this->users['staff2']->id)->update(['ho_ten'=>'Lan']);
        $this->action('customer','handoff')->assertOk();$id=Thread::first()->id;
        foreach(['staff1','staff2'] as $staff)$this->apiCall($staff,'GET','/chat/manage?status=WAITING')->assertJsonCount(1,'data.items');
        $this->action('staff1','claim',$id)->assertOk();
        $this->assertSame('Tư vấn viên Trường đã tham gia cuộc trò chuyện.',Message::orderByDesc('id')->first()->text);
        $this->apiCall('staff2','GET','/chat/manage?status=WAITING')->assertJsonCount(0,'data.items');
        $this->apiCall('staff2','GET','/chat/manage?status=HUMAN')->assertJsonCount(0,'data.items');
        $this->apiCall('staff2','GET','/chat/manage/'.$id.'?before=999')->assertForbidden();
        $this->apiCall('staff2','POST','/chat/manage/'.$id.'/read',['through'=>999])->assertForbidden();
        $systemCount=Message::where('role','system')->count();
        $this->send('admin','Admin hỗ trợ Trường.',$id)->assertOk()->assertJsonPath('data.thread.staff_id',$this->users['staff1']->id);
        $this->send('staff1','Trường tiếp tục trả lời.',$id)->assertOk();
        $messages=$this->apiCall('customer','GET','/chat/conversation')->json('data.messages');
        $this->assertSame(['admin@chat.test','Trường'],array_column(array_slice($messages,-2),'sender_name'));
        $this->assertSame($systemCount,Message::where('role','system')->count());
        $old=Message::orderBy('id')->get()->mapWithKeys(fn($m)=>[$m->id=>$m->getAttributes()])->all();
        $uuid=(string)Str::uuid();$target=$this->users['staff2']->id;
        $this->action('admin','transfer',$id,$target,$uuid)->assertOk();
        $this->assertSame('Tư vấn viên Lan sẽ tiếp tục hỗ trợ bạn nhé!',Message::orderByDesc('id')->first()->text);
        $this->action('admin','transfer',$id,$target,$uuid)->assertOk();$this->action('admin','transfer',$id,$target)->assertOk();
        $this->assertSame($systemCount+1,Message::where('role','system')->count());
        $this->apiCall('staff1','GET','/chat/manage/'.$id)->assertForbidden();$this->send('staff1','Không còn quyền gửi',$id)->assertForbidden();
        $this->action('staff2','finish',$id)->assertOk();
        foreach(['staff1','staff2','admin'] as $staff) {
            $this->apiCall($staff,'GET','/chat/manage?status=CLOSED')->assertJsonCount(1,'data.items');
            $this->apiCall($staff,'GET','/chat/manage/'.$id)->assertOk();
        }
        $this->action('customer','handoff')->assertOk()->assertJsonPath('data.thread.id',$id);
        foreach(['staff1','staff2'] as $staff)$this->apiCall($staff,'GET','/chat/manage?status=WAITING')->assertJsonCount(1,'data.items');
        $this->action('staff2','claim',$id)->assertOk();$this->apiCall('staff1','GET','/chat/manage/'.$id)->assertForbidden();
        foreach($old as $messageId=>$attributes)$this->assertSame($attributes,Message::find($messageId)->getAttributes());
        $this->assertSame(1,Thread::count());Http::assertNothingSent();
    }
    public function test_closed_history_is_not_visible_to_staff_who_never_owned_it():void {
        $id=$this->action('customer','handoff')->json('data.thread.id');
        $this->action('staff1','claim',$id)->assertOk();$this->action('staff1','finish',$id)->assertOk();
        $this->apiCall('staff2','GET','/chat/manage?status=CLOSED')->assertJsonCount(0,'data.items');
        $this->apiCall('staff2','GET','/chat/manage/'.$id)->assertForbidden();
        $this->send('staff2','Không được gửi vào lịch sử',$id)->assertForbidden();
        $this->send('staff1','Lượt đã kết thúc',$id)->assertStatus(409);
    }
    public function test_admin_reply_cancels_pending_ai_without_changing_provider():void {
        $this->fake(function(){
            $t=Thread::first();app(ChatThreads::class)->send($t,$this->users['admin'],'Admin đang hỗ trợ bạn.',(string)Str::uuid(),true);
        });
        $this->send('customer','GPA 7.0')->assertOk()->assertJsonPath('data.thread.mode','HUMAN')->assertJsonPath('data.thread.ai_pending',false);
        $this->assertSame(0,Message::whereIn('role',['assistant','system'])->count());
        $this->assertSame(1,Message::where('role','staff')->count());Http::assertSentCount(1);
    }

    public function test_real_inbox_counts_order_and_confirmed_read_markers(): void {
        $id = $this->action('customer','handoff')->assertOk()->json('data.thread.id');
        $this->send('customer','Tin thứ nhất')->assertOk();
        $last = $this->send('customer','Tin thứ hai')->assertOk()->json('data.thread.last_message_id');
        $otherId = $this->action('other','handoff')->assertOk()->json('data.thread.id');
        $this->send('other','Tin mới nhất')->assertOk();
        Thread::whereKey($id)->update(['updated_at'=>now()->addDay()]);
        $r = $this->apiCall('staff1','GET','/chat/manage?status=WAITING')->assertOk();
        $r->assertJsonPath('data.counts.WAITING',2)->assertJsonPath('data.counts.HUMAN',0)->assertJsonPath('data.counts.CLOSED',0);
        $this->assertSame([$otherId,$id],array_column($r->json('data.items'),'id'));
        $this->assertSame(2,$r->json('data.items.1.unread_count'));
        $this->assertSame('Tin thứ hai',$r->json('data.items.1.last_text'));
        $this->assertNotNull($r->json('data.items.1.last_message_at'));
        $this->apiCall('staff1','POST','/chat/manage/'.$id.'/read',['through'=>$last])->assertOk()->assertJsonPath('data.staff_read_id',0);
        $this->action('staff1','claim',$id)->assertOk();
        $this->apiCall('admin','POST','/chat/manage/'.$id.'/read',['through'=>$last])->assertOk()->assertJsonPath('data.staff_read_id',0);
        $this->apiCall('staff2','GET','/chat/manage?status=HUMAN')->assertOk()->assertJsonCount(0,'data.items')->assertJsonPath('data.counts.HUMAN',0)->assertJsonPath('data.counts.WAITING',1);
        $this->apiCall('staff1','GET','/chat/manage?status=HUMAN')->assertOk()->assertJsonPath('data.counts.HUMAN',1)->assertJsonPath('data.counts.WAITING',1);
        $this->apiCall('staff1','GET','/chat/manage?status=HUMAN&q=other')->assertOk()->assertJsonPath('data.counts.HUMAN',0)->assertJsonPath('data.counts.WAITING',1);
        $this->apiCall('staff1','POST','/chat/manage/'.$id.'/read',['through'=>$last])->assertOk()->assertJsonPath('data.staff_read_id',$last);
        $this->apiCall('customer','GET','/chat/conversation')->assertOk()->assertJsonPath('data.thread.staff_read_id',$last);
        $this->apiCall('staff1','GET','/chat/manage?status=HUMAN')->assertOk()->assertJsonPath('data.items.0.unread_count',0);
        $reply = $this->send('staff1','Đã nhận thông tin',$id)->assertOk()->json('data.thread.last_message_id');
        $this->apiCall('customer','POST','/chat/read',['through'=>$reply])->assertOk()->assertJsonPath('data.customer_read_id',$reply);
        $this->apiCall('staff1','GET','/chat/manage/'.$id)->assertOk()->assertJsonPath('data.thread.customer_read_id',$reply);
        $this->apiCall('customer','POST','/chat/read',['through'=>1])->assertOk()->assertJsonPath('data.customer_read_id',$reply);
        $this->send('customer','Tin chưa đọc mới')->assertOk();
        $this->apiCall('staff1','GET','/chat/manage?status=HUMAN')->assertOk()->assertJsonPath('data.items.0.unread_count',1);
        $this->action('staff1','finish',$id)->assertOk();
        $this->apiCall('staff1','GET','/chat/manage?status=CLOSED')->assertOk()->assertJsonPath('data.counts.CLOSED',1)->assertJsonPath('data.counts.HUMAN',0);
        $this->apiCall('staff2','GET','/chat/manage?status=CLOSED')->assertOk()->assertJsonPath('data.counts.CLOSED',0);
        Http::assertNothingSent();
    }

    public function test_departed_staff_existing_token_is_denied_all_management_routes_and_admin_keeps_history(): void {
        $this->action('customer','handoff')->assertOk(); $owned=Thread::first()->id;
        $this->action('staff1','claim',$owned)->assertOk();
        $this->send('staff1','Tin trước khi nghỉ làm',$owned)->assertOk();
        $waiting=$this->action('other','handoff')->assertOk()->json('data.thread.id');
        DB::table('nhan_vien')->where('nguoi_dung_id',$this->users['staff1']->id)->update(['trang_thai'=>'NGHI_LAM']);
        $snapshot=fn()=>[Thread::orderBy('id')->get()->toJson(),Message::orderBy('id')->get()->toJson()];
        $before=$snapshot();
        foreach (['/chat/manage','/chat/manage?status=WAITING','/chat/manage?status=HUMAN','/chat/manage?status=CLOSED','/chat/manage/staff','/chat/manage/'.$owned,'/chat/manage/'.$waiting] as $path) $this->apiCall('staff1','GET',$path)->assertForbidden();
        $this->action('staff1','claim',$waiting)->assertForbidden();
        $this->action('staff1','finish',$owned)->assertForbidden();
        $this->action('staff1','transfer',$owned,$this->users['staff2']->id)->assertForbidden();
        $this->send('staff1','Không được gửi',$owned)->assertForbidden();
        $this->apiCall('staff1','POST','/chat/manage/'.$owned.'/read',['message_id'=>Message::max('id')])->assertForbidden();
        $this->assertSame($before,$snapshot());
        $this->apiCall('staff1','GET','/me')->assertOk(); // Work status does not lock the account/session.
        $this->assertSame('HOAT_DONG',$this->users['staff1']->fresh()->trang_thai);
        $targets=$this->apiCall('admin','GET','/chat/manage/staff')->assertOk()->json('data.items');
        $this->assertSame([$this->users['staff2']->id],array_column($targets,'id'));
        $this->action('admin','transfer',$waiting,$this->users['staff1']->id)->assertUnprocessable();
        $this->assertSame($before,$snapshot());
        $this->apiCall('admin','GET','/chat/manage/'.$owned)->assertOk();
        $this->send('admin','Admin tiếp tục hỗ trợ',$owned)->assertOk();
        $this->action('admin','transfer',$owned,$this->users['staff2']->id)->assertOk();
        $this->send('staff2','Đã tiếp nhận',$owned)->assertOk();
        $this->action('admin','finish',$owned)->assertOk();
        $this->assertTrue(Message::where('thread_id',$owned)->where('text','Tin trước khi nghỉ làm')->exists());
        $this->apiCall('staff1','GET','/chat/manage/'.$owned)->assertForbidden();
        $this->apiCall('admin','GET','/chat/manage/'.$owned)->assertOk();
    }

    public function test_transfer_rechecks_employee_after_admin_loaded_targets(): void {
        $id=$this->action('customer','handoff')->assertOk()->json('data.thread.id');
        $this->apiCall('admin','GET','/chat/manage/staff')->assertOk()->assertJsonCount(2,'data.items');
        DB::table('nhan_vien')->where('nguoi_dung_id',$this->users['staff2']->id)->update(['trang_thai'=>'NGHI_LAM']);
        $before=Thread::findOrFail($id)->getAttributes();$messages=Message::count();
        $this->action('admin','transfer',$id,$this->users['staff2']->id)->assertUnprocessable();
        $this->assertSame($before,Thread::findOrFail($id)->getAttributes());$this->assertSame($messages,Message::count());
        $this->action('admin','transfer',$id,$this->users['staff1']->id)->assertOk();
    }

    public function test_inbox_names_are_batched_and_fresh_without_widening_staff_scope(): void {
        for ($i=0; $i<20; $i++) {
            $u=NguoiDung::forceCreate(['email'=>'batch'.$i.'@chat.test','password'=>'fixture','role'=>'STUDENT','trang_thai'=>'HOAT_DONG']);
            Thread::forceCreate(['user_id'=>$u->id,'mode'=>'HUMAN','staff_id'=>$this->users[$i%2?'staff1':'staff2']->id]);
        }
        DB::enableQueryLog(); DB::flushQueryLog();
        $this->apiCall('admin','GET','/chat/manage')->assertOk()->assertJsonCount(20,'data.items');
        $names=array_filter(DB::getQueryLog(),fn($q)=>str_contains($q['query'],'COALESCE(n.ho_ten'));
        $this->assertCount(1,$names,'Twenty threads must read all display names in one query.');
        $threads=Thread::select('hp_chat_threads.*')->selectRaw('0 as unread_count')->orderBy('id')->get();
        $chat=app(ChatThreads::class); DB::flushQueryLog();
        $reference=$threads->map(fn($t)=>$chat->summary($t))->all();
        $this->assertCount(40,DB::getQueryLog(),'Reference performs two name queries per assigned thread.');
        DB::flushQueryLog();
        $batch=$chat->names($threads->flatMap(fn($t)=>[$t->user_id,$t->staff_id])->all());
        $this->assertSame($reference,$threads->map(fn($t)=>$chat->summary($t,$batch))->all());
        $this->assertCount(1,DB::getQueryLog(),'Batch response must be identical using one name query.');
        DB::disableQueryLog();
        DB::table('nhan_vien')->where('nguoi_dung_id',$this->users['staff1']->id)->update(['ho_ten'=>'Fresh name']);
        $r=$this->apiCall('staff1','GET','/chat/manage')->assertOk()->assertJsonCount(10,'data.items');
        foreach ($r->json('data.items') as $row) { $this->assertSame($this->users['staff1']->id,$row['staff_id']); $this->assertSame('Fresh name',$row['staff_name']); }
        $this->apiCall('customer','GET','/chat/manage')->assertForbidden();
    }
    public function test_message_sender_names_are_batched_and_unchanged(): void {
        $thread=Thread::forceCreate(['user_id'=>$this->users['customer']->id,'mode'=>'HUMAN','staff_id'=>$this->users['staff1']->id]);
        for ($i=0; $i<50; $i++) Message::forceCreate(['thread_id'=>$thread->id,'role'=>'staff','sender_id'=>$this->users['staff1']->id,'dedupe_key'=>'staff:'.Str::uuid(),'text'=>'Hello','delivery'=>'sent']);
        DB::enableQueryLog(); DB::flushQueryLog();
        $r=$this->apiCall('customer','GET','/chat/conversation')->assertOk()->assertJsonCount(50,'data.messages');
        $this->assertCount(1,array_filter(DB::getQueryLog(),fn($q)=>str_contains($q['query'],'COALESCE(n.ho_ten')));
        foreach ($r->json('data.messages') as $message) $this->assertSame('staff1',$message['sender_name']);
        DB::disableQueryLog();
    }
}
