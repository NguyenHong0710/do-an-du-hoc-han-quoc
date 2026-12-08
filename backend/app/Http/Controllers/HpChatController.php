<?php
namespace App\Http\Controllers;
use App\Models\{HpChatThread as Thread, HpChatMessage as Message, NguoiDung};
use App\Support\HpAi\{ChatThreads, AiUnavailable};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
final class HpChatController extends Controller {
    public function __construct(private ChatThreads $chat) {}
    private function ready(): void {
        abort_unless(Schema::hasTable('hp_chat_threads') && Schema::hasTable('hp_chat_messages'),503,'HP đang hoàn tất cập nhật hội thoại. Bạn vui lòng thử lại sau.');
    }
    private function json(array $data) { return response()->json(['success'=>true,'data'=>$data])->header('Cache-Control','no-store'); }
    private function cursor(Request $r): array { return $r->validate(['before'=>'nullable|integer|min:1','after'=>'nullable|integer|min:0']); }
    public function mine(Request $r) { $this->ready(); return $this->json($this->chat->snapshotFor($this->chat->mine($r->user()->id),$r->user(),false,$this->cursor($r))); }
    public function show(Request $r, int $id) {
        $this->ready();
        $t = Thread::findOrFail($id); $this->chat->mayView($t,$r->user(),true);
        return $this->json($this->chat->snapshotFor($t,$r->user(),true,$this->cursor($r)));
    }
    public function send(Request $r, ?int $id = null) {
        $this->ready();
        $v = $r->validate(['message'=>'required|string|max:1000','client_id'=>'required|uuid']);
        abort_if(trim($v['message']) === '',422,'Vui lòng nhập tin nhắn.');
        $t = $id ? Thread::findOrFail($id) : $this->chat->mine($r->user()->id);
        try {
            $out = $this->chat->send($t,$r->user(),trim($v['message']),$v['client_id'],(bool)$id);
            return $this->json([...$out['snapshot'],'send_error'=>$out['error']]);
        } catch (AiUnavailable $e) { return response()->json(['message'=>$e->getMessage(),'code'=>$e->reason],$e->status)->header('Cache-Control','no-store'); }
    }
    public function action(Request $r, ?int $id = null) {
        $this->ready();
        $v = $r->validate(['action'=>'required|in:handoff,resume,claim,finish,transfer','client_id'=>'required|uuid','staff_id'=>'nullable|integer|min:1']);
        abort_unless($id ? in_array($v['action'],['claim','finish','transfer']) : in_array($v['action'],['handoff','resume']),403);
        $t = $id ? Thread::findOrFail($id) : $this->chat->mine($r->user()->id);
        $t = $this->chat->transition($t->id,$r->user(),$v['action'],$v['client_id'],$v['staff_id'] ?? null);
        return $this->json($this->chat->snapshotFor($t,$r->user(),(bool)$id));
    }
    public function read(Request $r, ?int $id = null) {
        $this->ready();
        $v = $r->validate(['through'=>'required|integer|min:0']);
        $threadId = $id ?: $this->chat->mine($r->user()->id)->id;
        $read = DB::transaction(function() use($threadId,$id,$r,$v) {
            $t = Thread::lockForUpdate()->findOrFail($threadId);
            $this->chat->mayView($t,$r->user(),(bool)$id);
            if (!$id || $t->staff_id === $r->user()->id) {
                $column = $id ? 'staff_read_id' : 'customer_read_id';
                $through = min((int)$v['through'],(int)$t->last_message_id);
                DB::table('hp_chat_threads')->where('id',$t->id)->where($column,'<',$through)->update([$column=>$through]);
            }
            $t->refresh();
            return ['staff_read_id'=>(int)$t->staff_read_id,'customer_read_id'=>(int)$t->customer_read_id];
        },3);
        return $this->json($read);
    }
    public function index(Request $r) {
        $this->ready();
        $v = $r->validate(['status'=>'nullable|in:WAITING,HUMAN,CLOSED','q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1']);
        $q = $this->chat->visibleTo($r->user());
        if (!empty($v['q'])) {
            $term = '%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$v['q']).'%';
            $q->whereIn('user_id',function($sub) use($term) {
                $sub->select('u.id')->from('nguoi_dung as u')->leftJoin('hoc_sinh as s','s.nguoi_dung_id','=','u.id')
                    ->leftJoin('nhan_vien as n','n.nguoi_dung_id','=','u.id')
                    ->where(fn($q)=>$q->where('u.email','like',$term)->orWhere('s.ho_ten','like',$term)->orWhere('n.ho_ten','like',$term));
            });
        }
        // Counts share the same visibility/search scope; never count another staff member's inbox.
        $totals = (clone $q)->selectRaw("CASE WHEN mode = 'AI' THEN 'CLOSED' ELSE mode END AS tab, COUNT(*) AS total")
            ->where(fn($scope)=>$scope->whereIn('mode',['WAITING','HUMAN'])->orWhere(fn($closed)=>$closed->where('mode','AI')->whereNotNull('ended_at')))
            ->groupBy('mode')->pluck('total','tab');
        $counts = collect(['WAITING','HUMAN','CLOSED'])->mapWithKeys(fn($tab)=>[$tab=>(int)($totals[$tab] ?? 0)])->all();
        if (($v['status'] ?? '') === 'CLOSED') $q->where('mode','AI')->whereNotNull('ended_at');
        elseif (!empty($v['status'])) $q->where('mode',$v['status']);
        else $q->where(fn($q)=>$q->whereIn('mode',['WAITING','HUMAN'])->orWhereNotNull('ended_at'));
        $q->select('hp_chat_threads.*')->selectSub(Message::selectRaw('COUNT(*)')->whereColumn('thread_id','hp_chat_threads.id')
            ->where('role','user')->whereColumn('id','>','hp_chat_threads.staff_read_id'),'unread_count')
            ->selectSub(Message::select('created_at')->whereColumn('id','hp_chat_threads.last_message_id'),'last_message_at');
        $items = $q->orderByDesc('last_message_at')->orderByDesc('last_message_id')->orderByDesc('id')->paginate(20);
        $lastMessages = Message::whereIn('id',$items->getCollection()->pluck('last_message_id'))->get()->keyBy('id');
        $names = $this->chat->names($items->getCollection()->flatMap(fn($t)=>[$t->user_id,$t->staff_id])->all());
        $rows = $items->getCollection()->map(function($t) use($lastMessages,$names) {
            $last = $lastMessages->get($t->last_message_id);
            return [...$this->chat->summary($t,$names),'last_text'=>mb_substr($last?->text ?? '',0,120),
                'last_message_at'=>$last?->created_at?->toISOString()];
        })->all();
        return $this->json(['items'=>$rows,'counts'=>$counts,'page'=>$items->currentPage(),'last_page'=>$items->lastPage()]);
    }
    public function staff(Request $r) {
        $this->ready();
        abort_unless($r->user()->role === 'ADMIN',403);
        $staff = NguoiDung::where('role','STAFF')->where('trang_thai','HOAT_DONG')->whereHas('nhanVien', fn ($employee) => $employee->where('trang_thai', 'DANG_LAM'))->get(['id']);
        $names = $this->chat->names($staff->pluck('id')->all());
        return $this->json(['items'=>$staff->map(fn($s)=>['id'=>$s->id,'name'=>$names[$s->id] ?? null])]);
    }
}
