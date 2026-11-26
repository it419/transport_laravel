<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every email Laravel sends through SendGrid, with CI3's email_logs columns (send_common_sendgrid_mail): CI3's own
 * email_logs table does not exist in this database (its insert fails silently). Installments decision IN1; a failed
 * email can be sent again from the advance.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('module', 50);                    // advance_payment
            $table->unsignedInteger('reference_id')->nullable(); // installments.id
            $table->string('event_type', 30);                // created, approved
            $table->text('to_email');
            $table->text('cc_email')->nullable();
            $table->string('from_email', 150);
            $table->string('subject', 255);
            $table->string('status', 10);                    // sent, failed
            $table->unsignedSmallInteger('status_code');
            $table->string('response_message', 1000)->nullable();
            $table->string('attachment', 150)->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamp('sent_at');
            $table->index(['module', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
