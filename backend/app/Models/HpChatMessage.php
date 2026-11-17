<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class HpChatMessage extends Model {
    protected $table = 'hp_chat_messages';
    protected $guarded = [];
    protected function casts(): array { return ['payload'=>'array', 'sender_id'=>'integer', 'thread_id'=>'integer']; }
}
