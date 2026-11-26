<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every WhatsApp message sent for a notice (Issue Notice decision IN3): the text and the document, to whom, and
 * whether the gateway accepted it ("Send again" is offered when the last send failed).
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('notice_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('notice_id')->index(); // issuenotice.notice_id
            $table->string('kind', 10);                    // text, document
            $table->string('mobile', 20);
            $table->boolean('sent');
            $table->string('note', 191)->nullable();       // why it was not sent
            $table->unsignedInteger('staff_id');           // who issued or sent again
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_messages');
    }
};
