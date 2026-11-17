<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
return new class extends Migration {
    public function up(): void {
        Schema::create('hp_chat_threads', function(Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('nguoi_dung')->restrictOnDelete();
            $t->string('mode',16)->default('AI')->index();
            $t->foreignId('staff_id')->nullable()->constrained('nguoi_dung')->restrictOnDelete();
            $t->unsignedBigInteger('revision')->default(0);
            $t->unsignedBigInteger('mode_version')->default(0);
            $t->text('ai_context')->nullable();
            $t->unsignedBigInteger('ai_message_id')->nullable();
            $t->uuid('ai_token')->nullable(); $t->timestamp('ai_started_at')->nullable();
            $t->unsignedBigInteger('last_message_id')->default(0);
            $t->unsignedBigInteger('last_customer_id')->default(0);
            $t->unsignedBigInteger('last_reply_id')->default(0);
            $t->unsignedBigInteger('customer_read_id')->default(0);
            $t->unsignedBigInteger('staff_read_id')->default(0);
            $t->timestamp('ended_at')->nullable(); $t->timestamps();
            $t->index(['staff_id','mode','updated_at']);
        });
        Schema::create('hp_chat_messages', function(Blueprint $t) {
            $t->id(); $t->foreignId('thread_id')->constrained('hp_chat_threads')->restrictOnDelete();
            $t->foreignId('sender_id')->nullable()->constrained('nguoi_dung')->restrictOnDelete();
            $t->string('role',16); $t->string('dedupe_key',100);
            $t->text('text'); $t->json('payload')->nullable();
            $t->string('delivery',16)->default('sent'); $t->timestamps();
            $t->unique(['thread_id','dedupe_key']); $t->index(['thread_id','id']);
        });
    }
    public function down(): void {
        if (DB::table('hp_chat_messages')->exists() || DB::table('hp_chat_threads')->exists()) throw new RuntimeException('Không rollback khi đã có lịch sử chat.');
        Schema::dropIfExists('hp_chat_messages'); Schema::dropIfExists('hp_chat_threads');
    }
};
