<?php

namespace App\Http\Controllers;

use App\Models\YeuCauTuVan;
use App\Support\HpAi\{AiUnavailable, Catalog, Conversation, Criteria, GeminiClient, Traffic};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class HpAiController extends Controller
{
    private function failure(AiUnavailable $e): JsonResponse
    {
        return response()->json(['success'=>false, 'message'=>$e->getMessage(), 'code'=>$e->reason], $e->status)
            ->header('Cache-Control', 'no-store')->header('Retry-After', '60');
    }

    public function status(GeminiClient $client): JsonResponse
    {
        return response()->json(['success'=>true, 'data'=>['configured'=>$client->configured(), 'provider'=>'gemini']])
            ->header('Cache-Control', 'no-store');
    }

    public function chat(Request $request, Catalog $catalog, Criteria $extractor, GeminiClient $client): JsonResponse
    {
        $input = $request->validate([
            'message'=>['required','string','max:1000'],
            'context'=>['nullable','string','max:12000'],
        ]);
        $previous = Conversation::read($input['context'] ?? null);
        try {
            Traffic::limit('chat:'.Traffic::ip($request->ip()), max(1,(int)config('hp_ai.per_minute')), 60);
            $schools = $catalog->schools();
            $query = $extractor->extract(trim($input['message']), $previous, $schools);
            $plan = $catalog->build($query, $schools, $query['reset'] ? [] : $previous);
            $start = microtime(true);
            // Handoff is handled locally and remains available even when Gemini is down.
            if ($plan['show_handoff']) {
                $answer = ['opening'=>$plan['openings'][0], 'provider'=>'hp', 'model'=>null, 'tokens'=>0];
            } else {
                $answer = $client->compose($plan);
            }
            $state = ['criteria'=>$plan['criteria'], 'pending'=>$plan['pending'], 'schools'=>$plan['schools'],
                'offer_handoff'=>$plan['offer_handoff']];
            return response()->json(['success'=>true, 'data'=>[
                'text'=>implode("\n\n", array_filter([str_replace('{profile}', $plan['profile'], $answer['opening']), ...$plan['paragraphs']])),
                'question'=>$plan['question'], 'cards'=>$plan['cards'], 'note'=>$plan['note'],
                'compare_url'=>$plan['compare_url'], 'offer_handoff'=>$plan['offer_handoff'],
                'show_handoff'=>$plan['show_handoff'], 'context'=>Conversation::seal($state),
                'criteria'=>$plan['criteria'], 'provider'=>$answer['provider'],
                'elapsed_ms'=>(int)round((microtime(true)-$start)*1000),
            ]])->header('Cache-Control','no-store');
        } catch (AiUnavailable $e) { return $this->failure($e); }
    }

    public function contact(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name'=>['required','string','min:2','max:150','regex:/^[\pL\pM .\'-]+$/u'],
            'phone'=>['required','string','max:20','regex:/^(?:\+84|0)[0-9 .-]{8,14}$/'],
            'content'=>['required','string','min:10','max:2000'],
            'consent'=>['required','accepted'],
            'submission_id'=>['required','uuid'],
        ]);
        $name = trim($input['name']); $phone = preg_replace('/[ .-]/','', $input['phone']); $content = trim($input['content']);
        if (!preg_match('/^(?:\+84[1-9]\d{8,9}|0[1-9]\d{8,9})$/', $phone) || mb_strlen($name)<2 || mb_strlen($content)<10) {
            return response()->json(['success'=>false,'message'=>'Vui lòng kiểm tra họ tên, số điện thoại và nội dung cần tư vấn.'],422);
        }
        try {
            Traffic::limit('contact:'.Traffic::ip($request->ip()), 3, 600);
            $cache = Cache::store(config('hp_ai.cache_store', 'file'));
            $key = 'hp-ai:contact:'.hash('sha256', $input['submission_id']);
            $digest = hash_hmac('sha256', $name.'|'.$phone.'|'.$content, (string)config('app.key'));
            $lock = $cache->lock($key.':lock', 15);
            if (!$lock->get()) throw new AiUnavailable('Yêu cầu đang được xử lý. Vui lòng chờ rồi thử lại.',429,'busy');
            try {
                $existing = $cache->get($key);
                if ($existing && !hash_equals($existing, $digest)) {
                    return response()->json(['success'=>false,'message'=>'Mã gửi yêu cầu không hợp lệ. Hãy mở lại biểu mẫu.'],409);
                }
                if (!$existing) {
                    DB::transaction(function () use($name,$phone,$content) {
                        // Explicit whitelist: ignore caller-provided user/staff IDs and processing status.
                        YeuCauTuVan::create([
                            'ho_ten_lien_he'=>$name, 'so_dien_thoai_lien_he'=>$phone, 'email_lien_he'=>null,
                            'nguoi_dung_id'=>null, 'nhan_vien_id'=>null, 'trang_thai'=>'PENDING',
                            'noi_dung'=>"[Trợ lý AI HP – học viên xác nhận gửi yêu cầu tư vấn]\n".$content,
                        ]);
                    });
                    $cache->put($key, $digest, 86400);
                }
            } finally { $lock->release(); }
            return response()->json(['success'=>true,'message'=>'HP đã tiếp nhận yêu cầu tư vấn. Nhân viên sẽ liên hệ qua số điện thoại bạn cung cấp.'],201)
                ->header('Cache-Control','no-store');
        } catch (AiUnavailable $e) { return $this->failure($e); }
        catch (\Throwable) {
            // Avoid exposing or logging contact PII through SQL exception messages.
            return response()->json(['success'=>false,'message'=>'Chưa thể xác nhận lưu yêu cầu. Vui lòng thử lại bằng nút gửi hiện tại.'],503);
        }
    }

    public function requests(Request $request): JsonResponse
    {
        // This action is only routed behind existing JWT + active-account + ADMIN/STAFF middleware.
        $input = $request->validate(['page'=>['sometimes','integer','min:1']]);
        $items = YeuCauTuVan::where('noi_dung','like','[Trợ lý AI HP%')
            ->orderByDesc('id')->paginate(20, ['id','ho_ten_lien_he','so_dien_thoai_lien_he','noi_dung','trang_thai','created_at'], 'page', $input['page'] ?? 1);
        return response()->json(['success'=>true,'data'=>$items])->header('Cache-Control','no-store');
    }
}
