<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks Management's WhatsApp messages (decision TK1): written when a task is saved, sent in the background by
 * task:send-messages (every minute) two seconds apart, as CI3 sent them while the page waited. Each row keeps the
 * text as it was when queued and whether it went; a failed one is shown on the task and can be sent again.
 * CI3 kept no record.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('task_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('task_id')->index();            // tasks.id
            $table->unsignedInteger('task_assign_id')->nullable();   // tasks_assign.id the message is about
            $table->unsignedInteger('staff_id');                     // the recipient
            $table->unsignedInteger('about_staff_id')->nullable();   // the CTS, on their inspector's copy
            $table->string('kind', 20);                              // assigned, final, accepted, rejected
            $table->string('mobile', 20);
            $table->text('body');
            $table->string('document', 255)->nullable();             // the task's attachment name, sent after the text
            $table->string('caption', 60)->nullable();
            $table->unsignedTinyInteger('status')->default(0)->index(); // 0 waiting, 1 sending, 2 sent, 3 failed
            $table->string('note', 120)->nullable();                 // why it failed, or what was not sent
            $table->timestamp('created_at');
            $table->timestamp('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_messages');
    }
};
