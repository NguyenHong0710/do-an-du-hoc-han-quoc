<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class HpChatThread extends Model {
    protected $table = 'hp_chat_threads';
    protected $guarded = [];
    protected function casts(): array { return ['ai_context'=>'encrypted:array', 'ai_started_at'=>'datetime', 'ended_at'=>'datetime', 'user_id'=>'integer', 'staff_id'=>'integer', 'revision'=>'integer', 'mode_version'=>'integer']; }
}
