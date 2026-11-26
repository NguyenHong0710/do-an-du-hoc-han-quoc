<?php
namespace Tests\Feature;

use App\Models\DichVu;
use App\Models\NguoiDung;
use App\Support\AnhNoiDungDichVu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceInlineImagesTest extends TestCase
{
    private string $token;
    private DichVu $service;
    private string $pending;
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php','2026_09_18_000019_create_dich_vu_table.php'] as $file) (require database_path('migrations/'.$file))->up();
        Storage::fake('public');
        $user = new NguoiDung;
        $user->forceFill(['email'=>'admin@images.test','password'=>'Test@123','role'=>'ADMIN','trang_thai'=>'HOAT_DONG'])->save();
        $this->token = app('tymon.jwt')->fromUser($user);
        $this->service = DichVu::create(['ten_dich_vu'=>'HP','duong_dan'=>'hp','noi_dung'=>'Nội dung cũ','thu_tu'=>3,'trang_thai'=>'CONG_KHAI']);
        $this->pending = 'tam-'.str_repeat('a',32);
    }
    private function image(string $name = 'hp.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, file_get_contents(base_path('../frontend/public/hp-logo.png')));
    }
    private function save(array $data, ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->postJson('/api/noi-dung/dich-vu/'.$this->service->id, ['_method'=>'PUT', ...$data], ['Authorization'=>'Bearer '.($token ?? $this->token)]);
    }
    private function body(string $path): string { return "## Trước\n![Ảnh HP]($path)\n\nĐoạn sau"; }
    public function test_upload_replace_remove_preserves_identity_and_other_fields(): void
    {
        $old = $this->service->refresh()->getRawOriginal();
        $response = $this->save(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>$this->image()]])->assertOk();
        $body = $response->json('data.noi_dung');
        $path = AnhNoiDungDichVu::images($body)[0]['path'];
        Storage::disk('public')->assertExists($path);
        $this->assertArrayHasKey($path,$response->json('data.anh_noi_dung'));
        $this->getJson('/api/public/dich-vu')->assertOk()->assertJsonPath('data.items.0.noi_dung',$body);
        $this->save(['noi_dung'=>$body])->assertOk();
        $next = $this->save(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>$this->image()]])->assertOk()->json('data.noi_dung');
        $this->assertNotSame($path,AnhNoiDungDichVu::images($next)[0]['path']);
        $this->save(['noi_dung'=>'Nội dung cũ'])->assertOk()->assertJsonPath('data.anh_noi_dung',[]);
        foreach (['id','ten_dich_vu','duong_dan','thu_tu','trang_thai','hinh_anh','created_at'] as $field) $this->assertSame($old[$field],$this->service->refresh()->getRawOriginal($field));
        Storage::disk('public')->assertExists($path); // No destructive deletion of shared/older uploads.
        $this->assertDatabaseCount('dich_vu',1);
    }
    public function test_rejects_external_script_traversal_unowned_missing_and_incomplete_references(): void
    {
        foreach (['https://example.com/photo.png','javascript:alert(1)','data:image/png;base64,abc','dich-vu/noi-dung/../../secret.png','dich-vu/noi-dung/'.str_repeat('b',40).'.png',$this->pending] as $path) {
            $this->save(['noi_dung'=>$this->body($path)])->assertUnprocessable();
        }
        $this->save(['noi_dung'=>'Nội dung không chèn ảnh','tep_anh'=>[$this->pending=>$this->image()]])->assertUnprocessable();
        $this->assertSame('Nội dung cũ',$this->service->refresh()->noi_dung);
        $this->assertSame([],Storage::disk('public')->allFiles());
        $foreign = 'dich-vu/noi-dung/'.str_repeat('b',40).'.png';
        Storage::disk('public')->put($foreign,file_get_contents(base_path('../frontend/public/hp-logo.png')));
        $this->save(['noi_dung'=>$this->body($foreign)])->assertUnprocessable();
    }
    public function test_rejects_spoofed_types_extensions_oversize_and_too_many_images(): void
    {
        $files = [
            UploadedFile::fake()->createWithContent('bad.png','<script>alert(1)</script>'),
            UploadedFile::fake()->createWithContent('bad.svg','<svg onload="alert(1)"/>'),
            $this->image('hp.php'),
            UploadedFile::fake()->createWithContent('large.png',file_get_contents(base_path('../frontend/public/hp-logo.png')).str_repeat('x',4*1024*1024)),
        ];
        foreach ($files as $file) $this->save(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>$file]])->assertUnprocessable();
        $this->save(['noi_dung'=>implode("\n",array_fill(0,13,'![]('.$this->pending.')')),'tep_anh'=>[$this->pending=>$this->image()]])->assertUnprocessable();
        $this->assertSame('Nội dung cũ',$this->service->refresh()->noi_dung);
        $this->assertSame([],Storage::disk('public')->allFiles());
    }
    public function test_dimension_and_aggregate_upload_limits_leave_data_unchanged(): void
    {
        $png = file_get_contents(base_path('../frontend/public/hp-logo.png'));
        // Corrupt only a test copy of HP's PNG header to exercise the dimension guard.
        $wide = substr_replace($png, pack('N', 6001), 16, 4);
        $this->save(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>UploadedFile::fake()->createWithContent('wide.png',$wide)]])->assertUnprocessable();
        $files=[]; $lines=[];
        for ($i=0; $i<4; $i++) {
            $key='tam-'.str_repeat(dechex($i),32);
            $files[$key]=UploadedFile::fake()->createWithContent('hp.png',$png.str_repeat('x',3*1024*1024));
            $lines[]='![]('.$key.')';
        }
        $this->save(['noi_dung'=>implode("\n",$lines),'tep_anh'=>$files])->assertUnprocessable();
        $this->assertSame([],Storage::disk('public')->allFiles());
        $this->assertSame('Nội dung cũ',$this->service->refresh()->noi_dung);
    }
    public function test_failed_database_save_removes_new_files_and_keeps_old_content(): void
    {
        DichVu::saving(fn() => throw new \RuntimeException('Deliberate isolated save failure'));
        try {
            $this->save(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>$this->image()]])->assertStatus(500);
            $this->assertSame([],Storage::disk('public')->allFiles());
            $this->assertSame('Nội dung cũ',$this->service->refresh()->noi_dung);
        } finally { DichVu::flushEventListeners(); }
    }
    public function test_non_admin_cannot_upload_and_public_output_keeps_html_as_text(): void
    {
        $this->postJson('/api/noi-dung/dich-vu/'.$this->service->id,['_method'=>'PUT','noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>$this->image()]])->assertUnauthorized();
        foreach (['STAFF','STUDENT'] as $role) {
            $user = new NguoiDung;
            $user->forceFill(['email'=>$role.'@images.test','password'=>'Test@123','role'=>$role,'trang_thai'=>'HOAT_DONG'])->save();
            $this->save(['noi_dung'=>$this->body($this->pending),'tep_anh'=>[$this->pending=>$this->image()]],app('tymon.jwt')->fromUser($user))->assertForbidden();
        }
        $this->save(['noi_dung'=>'<img src=x onerror=alert(1)>'])->assertOk()->assertJsonPath('data.anh_noi_dung',[]);
        $this->assertSame([],Storage::disk('public')->allFiles());
    }
}