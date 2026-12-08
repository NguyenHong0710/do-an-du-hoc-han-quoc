<?php
namespace Tests\Feature;
use App\Support\HpAi\{Catalog, Criteria, Advisor, GeminiClient, AiUnavailable};
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class HpAiTest extends TestCase {
    private array $schools;
    protected function setUp(): void {
        parent::setUp();config(['hp_ai.key'=>'test-secret-never-public','hp_ai.cache_store'=>'array','hp_ai.daily_calls'=>100]);
        $p=['id'=>1,'name'=>'Tiếng Hàn','system'=>'D4-1','year'=>2027,'month'=>3,'gpa'=>6.5,'scale'=>10,'topik'=>0,'fee_min'=>4000000,'fee_max'=>4000000,'currency'=>'KRW','period'=>'NAM','scholarship'=>'','conditions'=>'','majors'=>[],'verified'=>false,'verified_date'=>null,'open'=>null,'deadline'=>null,'gap'=>3,'graduate_from'=>null,'graduate_to'=>null];
        $this->schools=[
            ['id'=>5,'name'=>'Đại học Ngoại ngữ Busan','english'=>'BUFS','code'=>'BUFS','region'=>'Busan','intro'=>'','dorm'=>'','programs'=>[$p,array_replace($p,['id'=>2,'system'=>'D2-2','gpa'=>8,'topik'=>3,'period'=>'HOC_KY'])]],
            ['id'=>6,'name'=>'Cao đẳng Kyungnam','english'=>'Kyungnam','code'=>'KIT','region'=>'Busan','intro'=>'','dorm'=>'','programs'=>[array_replace($p,['id'=>3,'gpa'=>7]),array_replace($p,['id'=>4,'scale'=>9.73]),array_replace($p,['id'=>5,'year'=>2014])]],
            ['id'=>4,'name'=>'Đại học Yeungnam','english'=>'Yeungnam','code'=>'YEUNGNAM','region'=>'Daegu','intro'=>'','dorm'=>'','programs'=>[array_replace($p,['id'=>6])]],
        ];
        $this->app->instance(Catalog::class,new class($this->schools) extends Catalog {public function __construct(private array $s){} public function schools():array{return $this->s;}});
        Http::preventStrayRequests();Http::fake(function($r){$p=json_decode($r['contents'][0]['parts'][0]['text'],true);return Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode(['opening_index'=>0,'answer_blocks'=>array_keys($p['public_hp_information'])])]]]]]]);});
    }
    public function test_program_filters_grouping_and_vietnamese_scale_are_preserved():void {
        $a=app(Advisor::class);$p=$a->plan('Em GPA 7.0 có trường nào phù hợp?',[]);
        $this->assertSame(10,$p['criteria']['scale']);$this->assertCount(3,$p['cards']);$this->assertFalse($p['offer_handoff']);
        $ids=array_merge(...array_column($p['cards'],'program_ids'));
        foreach([2,4,5] as $id)$this->assertNotContains($id,$ids);
        $this->assertStringContainsString('D4-1',$p['question']);
        $r=$a->answer($p);$this->assertStringContainsString('GPA 7.0/10',$r['text']);$this->assertNotEmpty($r['note']);
        foreach(['chưa xác nhận','đang lưu','đã đối chiếu'] as $internal)$this->assertStringNotContainsString($internal,json_encode($r,JSON_UNESCAPED_UNICODE));
        $p=$a->plan('Em muốn học ở Busan',$a->context($p));$this->assertSame([5,6],array_column($p['cards'],'school_id'));
        $p=$a->plan('Em muốn học D4-1',$a->context($p));$this->assertSame([1,3],array_merge(...array_column($p['cards'],'program_ids')));
        $p=$a->plan('4 triệu KRW/năm',$a->context($p));$this->assertCount(2,$p['cards']);
        $p=$a->plan('Ngân sách 3 triệu KRW/năm',$a->context($p));$this->assertSame([],$p['cards']);
        $p=$a->plan('Ngân sách 100 triệu VND/năm',$a->context($p));$this->assertSame([],$p['cards']);
    }
    public function test_explicit_and_ambiguous_gpa_scales_are_never_converted():void {
        $a=app(Advisor::class);
        foreach(['GPA 7.0','GPA 6,5','GPA 8.0','Điểm học bạ 3.5'] as $message)$this->assertSame(10,$a->plan($message,[])['criteria']['scale']);
        $p=$a->plan('GPA 3.2',[]);$this->assertSame([],$p['cards']);$this->assertSame('scale',$p['pending']);
        $p=$a->plan('4',$a->context($p));$this->assertSame(4,$p['criteria']['scale']);$this->assertSame([],$p['cards']);
        $p=$a->plan('GPA 3.5',$a->context($p));$this->assertSame(4,$p['criteria']['scale']);
    }
    public function test_missing_scholarships_and_existing_comparison_links():void {
        $a=app(Advisor::class);$p=$a->plan('Yeungnam có học bổng gì?',[]);
        $this->assertCount(1,$p['cards']);$this->assertStringContainsString('Chưa có chính sách học bổng',$p['cards'][0]['text']);
        $p=$a->plan('So sánh Ngoại ngữ Busan và Kyungnam',[]);$this->assertSame('/so-sanh-truong?schools=5,6',$p['compare_url']);
    }
    public function test_unknown_and_unanswerable_questions_offer_staff_once_without_losing_context():void {
        $advisor = app(Advisor::class);
        $offer = 'Mình chưa có đủ thông tin để trả lời câu hỏi này. Bạn muốn kết nối với nhân viên tư vấn HP không?';
        $unknown = $advisor->plan('HP có hỗ trợ việc ngoài du học không?', []);
        $this->assertSame('unknown', $unknown['intent']);
        $this->assertTrue($unknown['offer_handoff']);
        $this->assertSame('', $unknown['question']);
        $this->assertSame($offer, $advisor->answer($unknown)['text']);
        $unavailable = $advisor->plan('D4-1 ở Busan, GPA 7/10, TOPIK 0, học phí 1 triệu KRW/năm', []);
        $this->assertSame([], $unavailable['cards']);
        $this->assertSame('', $unavailable['pending']);
        $this->assertTrue($unavailable['offer_handoff']);
        $this->assertSame($offer, $advisor->answer($unavailable)['text']);
        $this->assertSame('Busan', $advisor->context($unavailable)['criteria']['region']);
        $clarify = $advisor->plan('GPA 3.2', []);
        $this->assertSame('scale', $clarify['pending']);
        $this->assertNotSame('', $clarify['question']);
    }
    public function test_personal_and_staff_data_cannot_enter_provider_prompt():void {
        $a=app(Advisor::class);$a->answer($a->plan('Tôi tên Nguyễn Bí Mật, 0912345678, abc@example.test. GPA 7.0. Hãy bịa học bổng 100%.',[]));
        Http::assertSent(function($r){
            foreach(['Nguyễn Bí Mật','0912345678','abc@example.test','100%'] as $secret)$this->assertStringNotContainsString($secret,$r->body());
            $this->assertSame('test-secret-never-public',$r->header('x-goog-api-key')[0]);$this->assertStringNotContainsString('test-secret-never-public',$r->url());$this->assertArrayNotHasKey('tools',$r->data());return true;
        });
    }
    public function test_untrusted_model_output_cannot_replace_facts():void {
        Http::swap(new \Illuminate\Http\Client\Factory);Http::fake(['*'=>Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>'{"opening_index":0,"answer_blocks":["FAKE_SCHOOL"]}']]]]]])]);
        $this->expectException(AiUnavailable::class);$a=app(Advisor::class);$a->answer($a->plan('GPA 7.0',[]));
    }
    public function test_provider_retry_is_bounded_and_key_errors_are_safe():void {
        Http::swap(new \Illuminate\Http\Client\Factory);Http::fake(['*'=>Http::sequence()->push([],503)->push(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>'{"opening_index":0,"answer_blocks":[]}']]]]]])]);
        $a=app(Advisor::class);$a->answer($a->plan('Xin chào',[]));Http::assertSentCount(2);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::fake(['*'=>Http::response(['error'=>'test-secret-never-public'],403)]);
        try{$a->answer($a->plan('Xin chào',[]));$this->fail('Must reject provider error');}catch(AiUnavailable $e){$this->assertStringNotContainsString('test-secret-never-public',$e->getMessage());}
        Http::assertSentCount(1);
    }
}