<?php
namespace App\Http\Controllers;

use App\Models\YeuCauTuVan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, RateLimiter};
use Illuminate\Validation\Rule;

final class ConsultationRequestController extends Controller
{
    public const PROGRAMS = ['D4-1'=>'Du học tiếng Hàn (D4-1)', 'D2'=>'Du học chuyên ngành (D2)', 'UNDECIDED'=>'Chưa xác định, cần HP tư vấn'];
    private const SUCCESS = 'HP đã nhận được thông tin của bạn! Đội ngũ tư vấn sẽ liên hệ trong thời gian sớm nhất.';

    public function store(Request $request)
    {
        abort_if(in_array(auth('api')->user()?->role, ['ADMIN', 'STAFF'], true), 403, 'Tài khoản quản lý không gửi yêu cầu tư vấn với vai trò khách hàng.');
        // Normalize only strings: malformed array/object input must still fail validation.
        $normalized = [];
        foreach (['name','phone','content'] as $key) if (is_string($request->input($key))) $normalized[$key] = trim($request->input($key));
        if (isset($normalized['phone'])) {
            $normalized['phone'] = preg_replace('/[\s().-]/u','',$normalized['phone']);
            $normalized['phone'] = preg_replace('/^\+84/','0',$normalized['phone']);
        }
        $request->merge($normalized);
        $v = $request->validate([
            'name'=>['required','string','min:2','max:150','regex:/^[\pL\pM .\x{2019}\'-]+$/u'],
            'phone'=>['required','string','regex:/^(?:0[35789]\d{8}|02\d{9})$/'],
            'birth_year'=>['nullable','integer','min:1900','max:'.now('Asia/Ho_Chi_Minh')->year],
            'program'=>['required',Rule::in(array_keys(self::PROGRAMS))],
            'content'=>['nullable','string','max:2000'],
            'submission_id'=>['required','uuid'],
            'website'=>['nullable','string','max:0'],
        ], [
            'name.required'=>'Vui lòng nhập họ và tên.', 'name.regex'=>'Họ tên chỉ gồm chữ, khoảng trắng và dấu nối.',
            'phone.required'=>'Vui lòng nhập số điện thoại/Zalo.', 'phone.regex'=>'Vui lòng nhập số điện thoại Việt Nam hợp lệ (ví dụ 0912 345 678).',
            'birth_year.*'=>'Vui lòng nhập năm sinh hợp lệ.', 'program.*'=>'Vui lòng chọn chương trình quan tâm.',
            'content.max'=>'Nội dung tối đa 2.000 ký tự.', 'website.*'=>'Không thể gửi biểu mẫu này.',
        ]);
        $payload = ['name'=>$v['name'],'phone'=>$v['phone'],'birth_year'=>isset($v['birth_year'])?(int)$v['birth_year']:null,'program'=>$v['program'],'content'=>$v['content']??''];
        $digest = hash_hmac('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE),(string)config('app.key'));
        $submission = hash('sha256',strtolower($v['submission_id']));
        // One local shared lock serializes duplicate detection + insert, including different UUIDs.
        $lock = Cache::store('file')->lock('hp-contact:intake',15);
        if (!$lock->get()) return $this->busy();
        try {
            $existing = YeuCauTuVan::where('noi_dung','like','%"submission":"'.$submission.'"%')->first();
            if ($existing) {
                $saved = json_decode($existing->noi_dung,true);
                if (!hash_equals($saved['digest']??'', $digest)) return response()->json(['message'=>'Thông tin đã thay đổi. Vui lòng gửi lại biểu mẫu.'],409);
                return $this->success();
            }
            if (YeuCauTuVan::where('created_at','>=',now()->subMinutes(10))->where('noi_dung','like','%"digest":"'.$digest.'"%')->exists()) return $this->success();
            $rateKey = 'hp-contact:ip:'.hash_hmac('sha256',(string)$request->ip(),(string)config('app.key'));
            if (RateLimiter::tooManyAttempts($rateKey,3)) return $this->busy();
            RateLimiter::hit($rateKey,600);
            DB::transaction(fn()=>YeuCauTuVan::create([
                'nguoi_dung_id'=>null,'nhan_vien_id'=>null,'ho_ten_lien_he'=>$payload['name'],
                'so_dien_thoai_lien_he'=>$payload['phone'],'email_lien_he'=>null,'trang_thai'=>'PENDING',
                // Versioned envelope in the existing text column; legacy records are never rewritten.
                'noi_dung'=>json_encode(['format'=>'hp-contact-v1','source'=>'Form Liên hệ','birth_year'=>$payload['birth_year'],
                    'program'=>$payload['program'],'content'=>$payload['content'],'submission'=>$submission,'digest'=>$digest],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            ]));
            return $this->success();
        } catch (\Throwable) {
            // Never return/log SQL containing visitors' personal data.
            return response()->json(['message'=>'Chưa thể xác nhận gửi thành công. Thông tin của bạn vẫn được giữ lại; vui lòng thử gửi lại.'],503)->header('Cache-Control','no-store');
        } finally { $lock->release(); }
    }

    private function success() { return response()->json(['success'=>true,'message'=>self::SUCCESS],201)->header('Cache-Control','no-store'); }
    private function busy() { return response()->json(['message'=>'Bạn vui lòng chờ ít phút rồi thử lại. Nếu vừa gửi, HP đã tiếp nhận và sẽ liên hệ bạn.'],429)->header('Retry-After','600')->header('Cache-Control','no-store'); }

    private function present(YeuCauTuVan $item): array
    {
        $meta = json_decode($item->noi_dung,true);
        $contact = is_array($meta) && ($meta['format']??null)==='hp-contact-v1';
        return ['id'=>$item->id,'name'=>$item->ho_ten_lien_he,'phone'=>$item->so_dien_thoai_lien_he,
            'birth_year'=>$contact?($meta['birth_year']??null):null,'program'=>$contact?(self::PROGRAMS[$meta['program']??'']??'Chưa xác định'):null,
            'content'=>$contact?($meta['content']??''):$item->noi_dung,
            'source'=>$contact?'Form Liên hệ':(str_starts_with($item->noi_dung,'[Trợ lý AI HP')?'Trợ lý AI HP (trước đây)':'Yêu cầu tư vấn trước đây'),
            'status'=>$item->trang_thai,'created_at'=>$item->created_at?->toIso8601String()];
    }

    public function index(Request $request)
    {
        $v = $request->validate(['page'=>'sometimes|integer|min:1','status'=>['nullable',Rule::in(['PENDING','IN_PROGRESS','COMPLETED'])]]);
        $q = YeuCauTuVan::query();
        if (!empty($v['status'])) $q->where('trang_thai',$v['status']);
        $page = $q->orderByDesc('id')->paginate(20);
        return response()->json(['success'=>true,'data'=>['items'=>$page->getCollection()->map(fn($item)=>$this->present($item)),'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]])->header('Cache-Control','no-store');
    }

    public function update(Request $request, int $id)
    {
        $v = $request->validate(['status'=>['required',Rule::in(['PENDING','IN_PROGRESS','COMPLETED'])]]);
        $item = DB::transaction(function() use($id,$v) {
            $item = YeuCauTuVan::lockForUpdate()->findOrFail($id);
            if ($item->trang_thai !== $v['status']) {
                $item->trang_thai = $v['status'];
                $item->hoan_thanh_luc = $v['status']==='COMPLETED'?now():null;
                if ($v['status']==='COMPLETED' && !filled($item->ket_qua_xu_ly)) $item->ket_qua_xu_ly = 'Đã hoàn thành tư vấn.';
                // Retain all previous contact details, assignment and processing notes.
                $item->save();
            }
            return $item;
        });
        return response()->json(['success'=>true,'data'=>$this->present($item)])->header('Cache-Control','no-store');
    }
}
