<?php
namespace App\Support\HpAi;
use App\Models\{HpChatThread as Thread, HpChatMessage as Message, NguoiDung};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ChatThreads {
    public function mine(int $user): Thread {
        // The unique user_id constraint is authoritative across processes/devices.
        return Thread::firstOrCreate(['user_id'=>$user]);
    }
    public function name(?int $id): ?string {
        if (!$id) return null;
        return DB::table('nguoi_dung as u')->leftJoin('hoc_sinh as s','s.nguoi_dung_id','=','u.id')
            ->leftJoin('nhan_vien as n','n.nguoi_dung_id','=','u.id')->where('u.id',$id)
            ->selectRaw('COALESCE(n.ho_ten, s.ho_ten, u.email) AS name')->value('name');
    }
    // Names are read once for this response only; no cross-request cache.
    public function names(array $ids): array {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) return [];
        return DB::table('nguoi_dung as u')->leftJoin('hoc_sinh as s','s.nguoi_dung_id','=','u.id')
            ->leftJoin('nhan_vien as n','n.nguoi_dung_id','=','u.id')->whereIn('u.id',$ids)
            ->selectRaw('u.id, COALESCE(n.ho_ten, s.ho_ten, u.email) AS name')->pluck('name','id')->all();
    }
    private function pastAssignment($query, int $user): void {
        $query->where('staff_id',$user)->orWhereExists(function($messages) use($user) {
            $messages->selectRaw('1')->from('hp_chat_messages as assignment')
                ->whereColumn('assignment.thread_id','hp_chat_threads.id')->where('assignment.role','system')
                ->where(function($actions) use($user) {
                    $actions->where(fn($q)=>$q->where('assignment.payload->action','claim')->where('assignment.sender_id',$user))
                        ->orWhere(fn($q)=>$q->where('assignment.payload->action','transfer')->where('assignment.payload->target',$user));
                });
        });
    }
    public function visibleTo(NguoiDung $user) {
        $query = Thread::query();
        if ($user->role === 'ADMIN') return $query;
        abort_unless($user->role === 'STAFF',403);
        return $query->where(function($q) use($user) {
            $q->where(fn($q)=>$q->where('mode','WAITING')->whereNull('staff_id'))
                ->orWhere(fn($q)=>$q->where('mode','HUMAN')->where('staff_id',$user->id))
                ->orWhere(fn($q)=>$q->where('mode','AI')->whereNotNull('ended_at')->where(fn($q)=>$this->pastAssignment($q,$user->id)));
        });
    }
    public function mayView(Thread $t, NguoiDung $user, bool $staff = false): void {
        if (!$staff) { abort_unless($t->user_id === $user->id,404); return; }
        abort_unless($this->visibleTo($user)->whereKey($t->id)->exists(),403,'Hội thoại đang do nhân viên khác phụ trách.');
    }
    public function snapshotFor(Thread $t, NguoiDung $user, bool $staff = false, array $cursor = []): array {
        // Authorize and read under the same row lock: transfer/claim cannot race this snapshot.
        return DB::transaction(function() use($t,$user,$staff,$cursor) {
            $locked = Thread::lockForUpdate()->findOrFail($t->id);
            $this->mayView($locked,$user,$staff);
            return $this->snapshot($locked,$cursor);
        },3);
    }
    private function bump(Thread $t): void { $t->revision++; $t->save(); }
    private function add(Thread $t, string $role, string $key, string $text, ?int $sender = null, array $payload = [], string $delivery = 'sent'): Message {
        $m = Message::create(['thread_id'=>$t->id,'role'=>$role,'dedupe_key'=>$key,'text'=>$text,'sender_id'=>$sender,'payload'=>$payload,'delivery'=>$delivery]);
        $t->last_message_id = $m->id;
        if ($role === 'user') $t->last_customer_id = $m->id;
        else $t->last_reply_id = $m->id;
        $this->bump($t);
        return $m;
    }
    private function cancelAi(Thread $t, string $delivery = 'sent'): void {
        if ($t->ai_message_id) Message::where('id',$t->ai_message_id)->where('delivery','processing')->update(['delivery'=>$delivery]);
        $t->ai_message_id = null; $t->ai_token = null; $t->ai_started_at = null;
    }
    public function expire(Thread $t): Thread {
        if ($t->ai_started_at && $t->ai_started_at->lt(now()->subSeconds(65))) {
            return DB::transaction(function() use($t) {
                $locked = Thread::lockForUpdate()->findOrFail($t->id);
                if ($locked->ai_started_at && $locked->ai_started_at->lt(now()->subSeconds(65))) { $this->cancelAi($locked,'failed'); $this->bump($locked); }
                return $locked;
            });
        }
        return $t;
    }
    public function summary(Thread $t, ?array $names = null): array {
        return [
            'id'=>$t->id,'user_id'=>$t->user_id,'name'=>$names === null ? $this->name($t->user_id) : ($names[$t->user_id] ?? null),
            'mode'=>$t->mode,'staff_id'=>$t->staff_id,'staff_name'=>$names === null ? $this->name($t->staff_id) : ($names[$t->staff_id] ?? null),
            'revision'=>$t->revision,'last_message_id'=>$t->last_message_id,
            'staff_read_id'=>(int)$t->staff_read_id,'customer_read_id'=>(int)$t->customer_read_id,
            'unread_count'=>(int)($t->unread_count ?? Message::where('thread_id',$t->id)->where('role','user')->where('id','>',$t->staff_read_id)->count()),
            'new_customer_message'=>$t->last_customer_id > $t->staff_read_id,
            'new_reply'=>$t->last_reply_id > $t->customer_read_id,
            'updated_at'=>$t->updated_at?->toISOString(),'ended_at'=>$t->ended_at?->toISOString(),
            'ai_pending'=>(bool)$t->ai_message_id,
        ];
    }
    public function snapshot(Thread $t, array $cursor = []): array {
        $t = $this->expire($t->fresh());
        $query = Message::where('thread_id',$t->id);
        if (!empty($cursor['before'])) $query->where('id','<',$cursor['before']);
        if (!empty($cursor['after'])) $query->where('id','>',$cursor['after']);
        $rows = !empty($cursor['after']) ? $query->orderBy('id')->limit(100)->get() : $query->orderByDesc('id')->limit(50)->get()->reverse()->values();
        $names = $this->names([$t->user_id, $t->staff_id, ...$rows->where('role','staff')->pluck('sender_id')->all()]);
        $messages = $rows->map(fn($m)=>[
            'id'=>$m->id, 'role'=>$m->role, 'text'=>$m->text, 'payload'=>$m->payload ?: [],
            'sender_name'=>$m->role === 'staff' ? ($names[$m->sender_id] ?? null) : null,
            'client_id'=>str_starts_with($m->dedupe_key,'user:') || str_starts_with($m->dedupe_key,'staff:') ? substr($m->dedupe_key,-36) : null,
            'delivery'=>$m->delivery,'created_at'=>$m->created_at->toISOString(),
        ])->all();
        // Include pending/failed delivery updates even when the polling cursor is already past their ID.
        $updates = Message::where('thread_id',$t->id)->where('role','user')->orderByDesc('id')->limit(20)->get(['id','delivery'])->toArray();
        return ['thread'=>$this->summary($t,$names),'messages'=>$messages,'deliveries'=>$updates,
            'has_older'=>$rows->isNotEmpty() && Message::where('thread_id',$t->id)->where('id','<',$rows->first()->id)->exists(),
            'criteria'=>$t->ai_context['criteria'] ?? []];
    }
    public function transition(int $id, NguoiDung $actor, string $action, string $uuid, ?int $staff = null): Thread {
        return DB::transaction(function() use($id,$actor,$action,$uuid,$staff) {
            $t = Thread::lockForUpdate()->findOrFail($id);
            $owner = $t->user_id === $actor->id;
            $admin = $actor->role === 'ADMIN';
            $key = 'action:'.$actor->id.':'.$uuid;
            if (in_array($action,['handoff','resume'])) abort_unless($owner,404);
            else abort_unless(in_array($actor->role,['STAFF','ADMIN']),403);
            $old = Message::where('thread_id',$id)->where('dedupe_key',$key)->first();
            if ($old) {
                if (!in_array($action,['handoff','resume'])) $this->mayView($t,$actor,true);
                abort_unless(($old->payload['action'] ?? '') === $action && ($old->payload['target'] ?? null) === $staff,409,'Mã thao tác đã được sử dụng.');
                return $t;
            }
            if ($action === 'handoff') {
                if ($t->mode !== 'AI') return $t;
                $t->mode = 'WAITING'; $t->staff_id = null; $t->ended_at = null;
                $text = 'Cảm ơn bạn đã quan tâm! Nhân viên tư vấn HP sẽ hỗ trợ bạn trong thời gian sớm nhất nhé!';
            } elseif ($action === 'claim') {
                abort_unless($t->mode === 'WAITING' && $t->staff_id === null,409,'Hội thoại đã được nhân viên khác tiếp nhận.');
                $t->mode = 'HUMAN'; $t->staff_id = $actor->id;
                $text = 'Tư vấn viên '.$this->name($actor->id).' đã tham gia cuộc trò chuyện.';
            } elseif ($action === 'transfer') {
                abort_unless($admin,403);
                abort_unless(in_array($t->mode,['WAITING','HUMAN']),409,'Hãy chuyển sang tư vấn viên trước khi phân công.');
                $valid = NguoiDung::where('id',$staff)->where('role','STAFF')->where('trang_thai','HOAT_DONG')->whereHas('nhanVien', fn ($employee) => $employee->where('trang_thai', 'DANG_LAM'))->exists();
                abort_unless($valid,422,'Chọn nhân viên đang hoạt động.');
                if ($t->mode === 'HUMAN' && $t->staff_id === $staff) return $t;
                $t->mode = 'HUMAN'; $t->staff_id = $staff;
                $text = 'Tư vấn viên '.$this->name($staff).' sẽ tiếp tục hỗ trợ bạn nhé!';
            } elseif (in_array($action,['finish','resume'])) {
                if ($action === 'finish') abort_unless($admin || $t->staff_id === $actor->id,403);
                if ($t->mode === 'AI') return $t;
                $t->mode = 'AI'; $t->ended_at = now();
                $text = 'Đã kết thúc lượt tư vấn với nhân viên. Trợ lý AI HP sẵn sàng hỗ trợ bạn; lịch sử vẫn được giữ nguyên.';
            } else abort(422);
            $t->mode_version++;
            $this->cancelAi($t);
            $this->add($t,'system',$key,$text,$actor->id,['action'=>$action,'target'=>$staff]);
            return $t;
        },3);
    }
    public function send(Thread $thread, NguoiDung $actor, string $text, string $uuid, bool $staff = false): array {
        $job = DB::transaction(function() use($thread,$actor,$text,$uuid,$staff) {
            $t = Thread::lockForUpdate()->findOrFail($thread->id);
            if ($staff) {
                abort_unless(in_array($actor->role,['STAFF','ADMIN']) && ($actor->role === 'ADMIN' || $t->staff_id === $actor->id),403);
                if ($actor->role !== 'ADMIN') abort_unless($t->mode === 'HUMAN',409,'Hội thoại chưa được tiếp nhận hoặc đã kết thúc.');
            } else abort_unless($t->user_id === $actor->id,404);
            $t = $this->expire($t);
            $key = ($staff ? 'staff:' : 'user:').$actor->id.':'.$uuid;
            $m = Message::where('thread_id',$t->id)->where('dedupe_key',$key)->first();
            if ($m) {
                abort_unless($m->text === $text,409,'Mã gửi đã được dùng cho nội dung khác.');
                if ($m->delivery !== 'failed') return null;
                if ($t->mode !== 'AI') { $m->update(['delivery'=>'sent']); $this->bump($t); return null; }
            }
            if (!$staff && $t->mode === 'AI') abort_if((bool)$t->ai_message_id,409,'AI đang trả lời tin nhắn trước. Bạn chờ một chút nhé.');
            Traffic::limit('account:'.$actor->id, $staff || $t->mode !== 'AI' ? 40 : max(1,(int)config('hp_ai.per_minute')),60);
            if ($staff && $actor->role === 'ADMIN' && $t->mode !== 'HUMAN') {
                // Direct admin support starts/reopens human mode without a fictitious transfer.
                $t->mode = 'HUMAN'; $t->staff_id = $actor->id; $t->ended_at = null;
                $t->mode_version++; $this->cancelAi($t);
            }
            if (!$m) $m = $this->add($t,$staff ? 'staff' : 'user',$key,$text,$actor->id);
            if ($staff || $t->mode !== 'AI') return null;
            $m->update(['delivery'=>'processing']);
            $t->ai_message_id = $m->id; $t->ai_token = (string)Str::uuid(); $t->ai_started_at = now();
            $this->bump($t);
            return ['thread'=>$t,'message'=>$m,'token'=>$t->ai_token,'version'=>$t->mode_version,'context'=>$t->ai_context ?: []];
        },3);
        if (!$job) return ['snapshot'=>$this->snapshotFor($thread,$actor,$staff), 'error'=>null];
        $error = null;
        try {
            $advisor = app(Advisor::class);
            $plan = $advisor->plan($text,$job['context']);
            if ($plan['show_handoff']) {
                $this->transition($thread->id,$actor,'handoff',$uuid);
            } else {
                $reply = $advisor->answer($plan);
                DB::transaction(function() use($job,$reply,$advisor,$plan) {
                    $t = Thread::lockForUpdate()->findOrFail($job['thread']->id);
                    // A mode switch, timeout, or takeover invalidates an in-flight Gemini answer.
                    if ($t->mode !== 'AI' || $t->mode_version !== $job['version'] || $t->ai_token !== $job['token']) return;
                    $this->cancelAi($t);
                    $t->ai_context = $advisor->context($plan);
                    $this->add($t,'assistant','ai:'.$job['message']->id,$reply['text'],null,$reply);
                },3);
            }
        } catch (\Throwable $e) {
            $error = $e instanceof AiUnavailable ? $e->getMessage() : 'HP chưa nhận được phản hồi từ AI. Tin nhắn đã được lưu; bạn có thể thử lại.';
            DB::transaction(function() use($job) {
                $t = Thread::lockForUpdate()->findOrFail($job['thread']->id);
                if ($t->ai_token === $job['token']) { $this->cancelAi($t,'failed'); $this->bump($t); }
            });
        }
        return ['snapshot'=>$this->snapshotFor($thread,$actor,$staff),'error'=>$error];
    }
}
