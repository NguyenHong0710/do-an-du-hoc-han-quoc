<?php
namespace Tests\Feature;
use App\Models\NguoiDung;
use App\Models\TinTuc;
use App\Support\NoiDungTinTuc;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;
class NewsImagesTest extends TestCase {
 private string $token; private int $category; private string $pending;
 protected function setUp():void {
  parent::setUp();$this->assertSame(':memory:',DB::connection()->getDatabaseName());
  foreach(['2026_09_18_000001_create_nguoi_dung_table.php','2026_09_18_000017_create_danh_muc_tin_table.php'] as $f)(require database_path('migrations/'.$f))->up();
  TruongSqliteSchema::createCheckedTable('tin_tuc','2026_09_18_000018_create_tin_tuc_table.php');
  Storage::fake('public');$u=new NguoiDung;$u->forceFill(['email'=>'news@hp.test','password'=>'Test@123','role'=>'ADMIN','trang_thai'=>'HOAT_DONG'])->save();
  $this->token=app('tymon.jwt')->fromUser($u);$this->category=DB::table('danh_muc_tin')->insertGetId(['ten_danh_muc'=>'HP','duong_dan'=>'hp','trang_thai'=>'HOAT_DONG']);$this->pending='tam-'.str_repeat('a',32);
 }
 private function image(){return UploadedFile::fake()->createWithContent('hp.png',file_get_contents(base_path('../frontend/public/hp-logo.png')));}
 private function body($path){return json_encode(['format'=>'hp-news-v1','content'=>[['type'=>'p','children'=>[['type'=>'text','text'=>'Nội dung HP']]],['type'=>'image','path'=>$path,'alt'=>'HP','caption'=>'Chú thích']]]);}
 private function api($method,$path,$data=[]){$this->app['auth']->forgetGuards();return $this->json($method,'/api'.$path,$data,['Authorization'=>'Bearer '.$this->token]);}
 private function create($extra=[]){return $this->api('POST','/noi-dung/tin-tuc',array_replace(['danh_muc_tin_id'=>$this->category,'tieu_de'=>'Tin HP','duong_dan'=>'tin-hp','noi_dung'=>'Cũ','trang_thai'=>'NHAP'],$extra));}
 public function test_image_lifecycle_preserves_files_and_source_and_draft_visibility():void {
  $r=$this->create(['noi_dung'=>$this->body($this->pending),'tep_dai_dien'=>$this->image(),'tep_anh'=>[$this->pending=>$this->image()]])->assertCreated();$id=$r->json('data.id');$body=$r->json('data.noi_dung');$path=NoiDungTinTuc::images($body)[0];$cover=$r->json('data.anh_dai_dien');
  Storage::disk('public')->assertExists([$path,$cover]);$this->getJson('/api/public/tin-tuc/tin-hp')->assertNotFound();
  $doc=json_decode($body,true);$doc['source']=['url'=>'https://www.trungtamduhochp.com/example','published_at'=>null];TinTuc::find($id)->update(['noi_dung'=>json_encode($doc)]);
  $spoof=$doc;$spoof['source']['url']='https://example.com/forged';
  $this->api('PUT','/noi-dung/tin-tuc/'.$id,['noi_dung'=>json_encode($spoof)])->assertOk();$this->assertSame($doc['source'],NoiDungTinTuc::document(TinTuc::find($id)->noi_dung)['source']);
  $this->api('PUT','/noi-dung/tin-tuc/'.$id,['noi_dung'=>'Thay văn bản','xoa_anh'=>true])->assertOk()->assertJsonPath('data.anh_dai_dien',null);
  $this->assertSame($doc['source'],NoiDungTinTuc::document(TinTuc::find($id)->noi_dung)['source']);Storage::disk('public')->assertExists([$path,$cover]);
  $this->api('PUT','/noi-dung/tin-tuc/'.$id,['trang_thai'=>'CONG_KHAI'])->assertUnprocessable();
  $this->api('PUT','/noi-dung/tin-tuc/'.$id,['trang_thai'=>'CONG_KHAI','xuat_ban_luc'=>'2020-01-01 00:00:00'])->assertOk();
  $this->getJson('/api/public/tin-tuc?per_page=1&page=1')->assertOk()->assertJsonPath('data.pagination.total',1);
  $this->app['auth']->forgetGuards();$this->getJson('/api/public/tin-tuc/tin-hp')->assertOk()->assertJsonMissingPath('data.nguoi_tao_id');
 }
 public function test_rejects_unowned_images_unsafe_content_and_uploads_without_writing():void {
  foreach(['https://example.com/a.png','../secret.png','tin-tuc/noi-dung/'.str_repeat('b',64).'.png',$this->pending] as $p)$this->create(['noi_dung'=>$this->body($p)])->assertUnprocessable();
  foreach([['type'=>'script','children'=>[]],['type'=>'a','href'=>'javascript:alert(1)','children'=>[]],['type'=>'p','children'=>'invalid']] as $n)$this->create(['noi_dung'=>json_encode(['format'=>'hp-news-v1','content'=>[$n]])])->assertUnprocessable();
  $this->create(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>UploadedFile::fake()->createWithContent('bad.svg','<svg onload="alert(1)"/>')]])->assertUnprocessable();
  $this->create(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>UploadedFile::fake()->createWithContent('hp.png',file_get_contents(base_path('../frontend/public/hp-logo.png')).str_repeat('x',4*1024*1024))]])->assertUnprocessable();
  $this->assertDatabaseCount('tin_tuc',0);$this->assertSame([],Storage::disk('public')->allFiles());
 }
 public function test_failed_save_cleans_only_new_images():void {
  $old='tin-tuc/'.str_repeat('b',40).'.png';Storage::disk('public')->put($old,'old');TinTuc::saving(fn()=>throw new \RuntimeException('Test save failure'));
  try{$this->create(['noi_dung'=>$this->body($this->pending),'tep_dai_dien'=>$this->image(),'tep_anh'=>[$this->pending=>$this->image()]])->assertStatus(500);$this->assertSame([$old],Storage::disk('public')->allFiles());}finally{TinTuc::flushEventListeners();}
 }
 public function test_admin_filters_and_pagination_only_return_matching_news():void {
  $this->create()->assertCreated();$this->create(['duong_dan'=>'bai-khac','tieu_de'=>'Khác','trang_thai'=>'AN'])->assertCreated();
  $this->api('GET','/noi-dung/tin-tuc?search=HP&trang_thai=NHAP&per_page=1')->assertOk()->assertJsonPath('data.pagination.total',1)->assertJsonPath('data.items.0.duong_dan','tin-hp');
  $this->api('GET','/noi-dung/tin-tuc?search=%25')->assertOk()->assertJsonPath('data.pagination.total',0);
 }
}
