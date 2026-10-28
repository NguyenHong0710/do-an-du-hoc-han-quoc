<?php
// Explicitly isolated MariaDB verification. Never reads application DB credentials.
// Usage: php tests/Support/buoc02-mariadb.php <temporary-server-manifest> [worker ...]
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\DB;
use App\Support\Buoc02;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') throw new RuntimeException('Testing only');
$meta=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
$root=realpath($meta['directory']);
if (!$root || realpath(dirname($root))!==realpath(sys_get_temp_dir()) || !str_starts_with(basename($root),'hp-buoc02-mariadb-') || $meta['port']<1024) throw new RuntimeException('Not a disposable server');
$pdo=new PDO('mysql:host=127.0.0.1;port='.$meta['port'].';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server=$pdo->query('SELECT @@datadir AS directory, @@port AS port')->fetch(PDO::FETCH_ASSOC);
if(realpath($server['directory'])!==$root || (int)$server['port']!==$meta['port'])throw new RuntimeException('Server identity mismatch');
$dbName=$meta['test_database'] ?? 'b02_disposable';
if(!preg_match('/^b02_disposable(?:_[a-z0-9]+)?$/D',$dbName))throw new RuntimeException('Invalid disposable DB name');
if(($argv[2]??'')==='shutdown'){
    echo 'Verified disposable server '. $pdo->query('SELECT VERSION()')->fetchColumn().' on port '.$meta['port']."; shutting down.\n";
    $pdo->exec('SHUTDOWN');exit;
}
$worker=($argv[2]??'')==='worker';
if(!$worker)$pdo->exec('CREATE DATABASE '.$dbName.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$raceRoot=$root.'/race-'.$dbName;
if(!$worker && !mkdir($raceRoot))throw new RuntimeException('Cannot create isolated race barriers');
$harness=new class('testBridge') extends \Tests\TestCase {public function testBridge():void{}};
$app=$harness->createApplication(); // TestCase forces memory DB before providers boot.
$app['config']->set('database.connections',['disposable'=>['driver'=>'mysql','host'=>'127.0.0.1','port'=>$meta['port'],'database'=>$dbName,'username'=>'root','password'=>'','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'','strict'=>true,'engine'=>'InnoDB']]);
$app['config']->set('database.default','disposable');DB::purge();DB::setDefaultConnection('disposable');
$app['config']->set('filesystems.disks.ho_so_private.root',$root.'/uploads');
$app['config']->set('logging.channels.single.path',$root.'/application.log');
$app['config']->set('buoc03.quy_dinh.CCCD',['dich_thuat'=>false,'cong_chung'=>false]);
if($worker){
    $task=json_decode($argv[4],true);$signal=$raceRoot.'/go-'.explode('-',$argv[3])[0];
    if($task['warm_snapshot']??false){DB::beginTransaction();DB::table('giay_to_ho_so')->get();}
    $barrier=$raceRoot.'/ready-'.$argv[3];file_put_contents($barrier,'ready');
    $deadline=microtime(true)+15;while(!file_exists($signal)){if(microtime(true)>$deadline)throw new RuntimeException('Barrier timeout');usleep(10000);}
    try {
        if($task['kind']==='rank') Buoc02::act(\App\Models\NguoiDung::findOrFail(1),'1',['thao_tac'=>'LUU','phien_ban'=>0,'chuong_trinh_ids'=>$task['ids']]);
        else {
            $row=\App\Models\DangKyTruong::findOrFail($task['id']);
            $request=\Illuminate\Http\Request::create('/','PATCH',['phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->toIso8601String(),'ly_do'=>'Hai trường được nộp độc lập trong thử nghiệm.']);
            $app->instance('request',$request);
            $request->setUserResolver(fn()=>\App\Models\NguoiDung::findOrFail(2));
            app(\App\Http\Controllers\GhiNhanDangKyTruongController::class)->update($request,'1',(string)$row->id);
        }
        if($task['warm_snapshot']??false)DB::commit();
        echo "COMMITTED\n";
    }
    catch(\Illuminate\Http\Exceptions\HttpResponseException $e){echo 'REJECTED '.$e->getResponse()->getStatusCode()."\n";}
    catch(\Illuminate\Validation\ValidationException $e){echo "REJECTED 422\n";}
    if(DB::transactionLevel())DB::rollBack();
    exit;
}
$files=glob(dirname(__DIR__,2).'/database/migrations/*.php');sort($files);
foreach($files as $file){if(str_contains($file,'2026_10_23_000001'))continue;(require $file)->up();}
echo "Existing schema constructed on disposable server.\n";
DB::table('nguoi_dung')->insert(['id'=>1,'email'=>'student@b02.test','password'=>'fixture-only','role'=>'STUDENT','trang_thai'=>'HOAT_DONG']);
DB::table('nguoi_dung')->insert(['id'=>2,'email'=>'admin@b02.test','password'=>'fixture-only','role'=>'ADMIN','trang_thai'=>'HOAT_DONG']);
DB::table('hoc_sinh')->insert(['id'=>1,'nguoi_dung_id'=>1,'ho_ten'=>'Học viên thử nghiệm']);
DB::table('ho_so_du_hoc')->insert(['id'=>1,'hoc_sinh_id'=>1,'ma_ho_so'=>'B02-TEST','ngay_bat_dau'=>'2026-10-01','trang_thai'=>'DANG_XU_LY']);
DB::table('khu_vuc')->insert(['id'=>1,'ma_khu_vuc'=>'TEST','ten_khu_vuc'=>'Test']);
DB::table('he_du_hoc')->insertOrIgnore(['id'=>1,'ma_he'=>'TEST','ten_he'=>'Test']);
foreach([1,2] as $id){
 DB::table('truong')->insert(['id'=>$id,'ma_truong'=>'B'.$id,'ten_truong'=>'Trường thử '.$id,'khu_vuc_id'=>1,'trang_thai'=>'CONG_KHAI']);
 DB::table('chuong_trinh_truong')->insert(['id'=>$id,'ma_chuong_trinh'=>'B'.$id,'ten_chuong_trinh'=>'Chương trình '.$id,'truong_id'=>$id,'he_du_hoc_id'=>1,'nam_tuyen_sinh'=>2027,'thang_nhap_hoc'=>3,'trang_thai'=>'CONG_KHAI']);
}
foreach(['TIEP_NHAN_HO_SO','TU_VAN_CHON_TRUONG'] as $i=>$code){
 $stage=DB::table('giai_doan_ho_so')->where('ma_giai_doan',$code)->value('id');
 if(!$stage)$stage=DB::table('giai_doan_ho_so')->insertGetId(['ma_giai_doan'=>$code,'ten_giai_doan'=>$code,'thu_tu'=>$i+1,'cach_xac_dinh'=>'THU_CONG']);
 DB::table('tien_do_ho_so')->insert(['ho_so_du_hoc_id'=>1,'giai_doan_ho_so_id'=>$stage,'trang_thai'=>$i===0?'COMPLETED':'NOT_STARTED','ngay_bat_dau'=>$i===0?'2026-10-01 00:00:00':null,'ngay_hoan_thanh'=>$i===0?'2026-10-02 00:00:00':null]);
}
// Keep legacy choices and submissions in a different synthetic dossier.
DB::table('ho_so_du_hoc')->insert(['id'=>2,'hoc_sinh_id'=>1,'ma_ho_so'=>'B02-LEGACY','ngay_bat_dau'=>'2026-10-01','trang_thai'=>'DANG_XU_LY']);
foreach([1,2] as $id)DB::table('dang_ky_truong')->insert(['ho_so_du_hoc_id'=>2,'chuong_trinh_truong_id'=>$id,'trang_thai'=>$id===1?'CHUAN_BI':'DA_NOP','ngay_nop'=>$id===1?null:'2026-10-02 00:00:00','ghi_chu'=>'Legacy fixture preserved','nguoi_tao_id'=>1,'nguoi_cap_nhat_id'=>1]);
$tables=\Illuminate\Support\Facades\Schema::getTableListing();sort($tables);$before=[];
foreach(['ho_so_du_hoc','dang_ky_truong','lich_su_tien_do_ho_so'] as $table){$cols=\Illuminate\Support\Facades\Schema::getColumnListing($table);$before[$table]=['columns'=>$cols,'data'=>DB::table($table)->orderBy('id')->get($cols)->toJson()];}
(require dirname(__DIR__,2).'/database/migrations/2026_10_23_000001_add_school_choice_workflow.php')->up();
$afterTables=\Illuminate\Support\Facades\Schema::getTableListing();sort($afterTables);if($tables!==$afterTables)throw new RuntimeException('Table list changed');
$added=0;foreach($before as $table=>$snapshot){if($snapshot['data']!==DB::table($table)->orderBy('id')->get($snapshot['columns'])->toJson())throw new RuntimeException('Legacy data changed: '.$table);$added+=count(array_diff(\Illuminate\Support\Facades\Schema::getColumnListing($table),$snapshot['columns']));}
if($added!==10)throw new RuntimeException('Not exactly ten columns');
echo "Actual B02 migration applied: exactly 10 columns, 3 existing tables, legacy dossiers and registrations unchanged.\n";
function race(string $phase,array $tasks,?callable $beforeGo=null,bool $bothRejected=false):void {
 global $raceRoot,$argv;$root=$raceRoot;$commands=[];
 foreach($tasks as $i=>$task){
  $name=$phase.'-'.$i;$pipes=[];
  $process=proc_open([PHP_BINARY,__FILE__,$argv[1],'worker',$name,json_encode($task)],[0=>['pipe','r'],1=>['file',$root.'/'.$name.'.out','w'],2=>['file',$root.'/'.$name.'.err','w']],$pipes,null,null,['bypass_shell'=>true,'create_process_group'=>false]);
  fclose($pipes[0]);$commands[$name]=$process;
 }
 $deadline=microtime(true)+15;while(!file_exists($root.'/ready-'.$phase.'-0')||!file_exists($root.'/ready-'.$phase.'-1')){if(microtime(true)>$deadline)throw new RuntimeException('Workers did not start');usleep(10000);}
 if($beforeGo)$beforeGo();file_put_contents($root.'/go-'.$phase,'go');
 $results='';foreach($commands as $name=>$process){if(proc_close($process)!==0)throw new RuntimeException('Worker failed: '.file_get_contents($root.'/'.$name.'.err'));$results.=file_get_contents($root.'/'.$name.'.out');}
 if($bothRejected ? substr_count($results,'REJECTED 422')!==2 : (substr_count($results,'COMMITTED')!==1||substr_count($results,'REJECTED 409')!==1))throw new RuntimeException('Unexpected '.$phase.' race: '.$results);
 echo $phase.': '.$results;
}
race('priority',[['kind'=>'rank','ids'=>[1,2]],['kind'=>'rank','ids'=>[2,1]]]);
$ranks=DB::table('dang_ky_truong')->where('ho_so_du_hoc_id',1)->orderBy('thu_tu_uu_tien')->pluck('thu_tu_uu_tien')->all();
if($ranks!==[1,2])throw new RuntimeException('Invalid ranks');
try{DB::table('dang_ky_truong')->where('thu_tu_uu_tien',2)->update(['thu_tu_uu_tien'=>1]);throw new RuntimeException('Unique not enforced');}catch(\Illuminate\Database\QueryException $e){if(($e->errorInfo[1]??null)!==1062)throw $e;}
try{DB::table('dang_ky_truong')->where('thu_tu_uu_tien',1)->update(['trang_thai_phe_duyet'=>'DA_DUYET']);throw new RuntimeException('Approval check not enforced');}catch(\Illuminate\Database\QueryException $e){if(($e->errorInfo[1]??null)!==4025)throw $e;}
echo "PASS: simultaneous real service writes, unique priorities, approval CHECK, no new table.\n";

// Synthetic completed B03 fixture, with a real hashed private scan, on this server only.
$type=DB::table('loai_giay_to')->where('ma_loai','CCCD')->value('id');
if(!$type)$type=DB::table('loai_giay_to')->insertGetId(['ma_loai'=>'CCCD','ten_loai'=>'CCCD thử nghiệm']);
$doc=\App\Models\GiayToHoSo::forceCreate(['ho_so_du_hoc_id'=>1,'loai_giay_to_id'=>$type,'yeu_cau_nop'=>true,'trang_thai'=>'COMPLETED','so_ban_can_nop'=>1,'so_ban_da_nhan'=>1,'ban_giay_hop_le'=>true]);
$bytes="%PDF-1.4\nB02 disposable fixture";$path='giay-to/'.$doc->id.'/'.\Illuminate\Support\Str::uuid().'.pdf';
\Illuminate\Support\Facades\Storage::disk('ho_so_private')->put($path,$bytes);
$version=\App\Models\PhienBanGiayTo::forceCreate(['giay_to_ho_so_id'=>$doc->id,'so_phien_ban'=>1,'disk'=>'ho_so_private','duong_dan_file'=>$path,'ten_file_goc'=>'test.pdf','mime_type'=>'application/pdf','kich_thuoc'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'nguoi_tai_len_id'=>1,'trang_thai_duyet'=>'CHAP_NHAN','nguoi_duyet_id'=>2,'duyet_luc'=>now()->subMinute()]);
$doc->forceFill(['phien_ban_hien_tai_id'=>$version->id])->save();
$file=\App\Models\HoSoDuHoc::findOrFail(1);$admin=\App\Models\NguoiDung::findOrFail(2);
$code='HOAN_THIEN_HO_SO';$stageId=DB::table('giai_doan_ho_so')->where('ma_giai_doan',$code)->value('id');
if(!$stageId)$stageId=DB::table('giai_doan_ho_so')->insertGetId(['ma_giai_doan'=>$code,'ten_giai_doan'=>$code,'thu_tu'=>5,'cach_xac_dinh'=>'THU_CONG']);
$final=$file->tienDoHoSo()->create(['giai_doan_ho_so_id'=>$stageId,'trang_thai'=>'NOT_STARTED']);
$final->forceFill(['trang_thai'=>'COMPLETED','ngay_bat_dau'=>now()->subMinute(),'ngay_hoan_thanh'=>now()->subMinute(),'bang_chung_buoc03'=>\App\Support\QuyTrinhBuoc03::evidenceFor($file,$code,'COMPLETED')])->save();
app(\App\Support\DieuKienNopSauBuoc03::class)->check($file,now()->toIso8601String());
Buoc02::act($admin,'1',['thao_tac'=>'GUI_DUYET','phien_ban'=>Buoc02::stage($file)->phien_ban]);
foreach($file->dangKyTruong()->get() as $row)Buoc02::act($admin,'1',['thao_tac'=>'DUYET','dang_ky_id'=>$row->id,'phien_ban'=>Buoc02::stage($file)->phien_ban]);
$ids=$file->dangKyTruong()->orderBy('id')->pluck('id')->all();
race('step03',[['kind'=>'submit','id'=>$ids[0],'warm_snapshot'=>true],['kind'=>'submit','id'=>$ids[1],'warm_snapshot'=>true]],fn()=>DB::table('giay_to_ho_so')->where('id',$doc->id)->update(['so_ban_da_nhan'=>0]),true);
DB::table('giay_to_ho_so')->where('id',$doc->id)->update(['so_ban_da_nhan'=>1]);
race('duplicate',[['kind'=>'submit','id'=>$ids[0]],['kind'=>'submit','id'=>$ids[0]]]);
if(DB::table('lich_su_dang_ky_truong')->where('dang_ky_truong_id',$ids[0])->where('su_kien','GHI_NHAN_NOP_THU_CONG')->count()!==1)throw new RuntimeException('Duplicate submission event');
// The second school must submit even though the unused legacy column is still 1.
$row=$file->dangKyTruong()->findOrFail($ids[1]);
$request=\Illuminate\Http\Request::create('/','PATCH',['phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->toIso8601String(),'ly_do'=>'Nộp trường tiếp theo độc lập.']);
$app->instance('request',$request);$request->setUserResolver(fn()=>$admin);
app(\App\Http\Controllers\GhiNhanDangKyTruongController::class)->update($request,'1',(string)$row->id);
if(count(Buoc02::occupied($file))!==2 || (int)$file->fresh()->gioi_han_truong_dang_nop!==1)throw new RuntimeException('Legacy capacity still enforced or changed');
echo "PASS: submission controller races retain B02/B03 gates and reject duplicates; independent schools ignore the legacy limit.\n";
