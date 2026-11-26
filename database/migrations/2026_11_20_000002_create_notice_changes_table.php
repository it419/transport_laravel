<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every edit and deletion of a notice from Laravel (Issue Notice decisions IN4, IN5): who, when, and for an edit each
 * changed field as [old, new]; for a deletion the reason.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('notice_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('notice_id')->index(); // issuenotice.notice_id
            $table->string('action', 10);                  // edited, deleted
            $table->json('changes')->nullable();           // field => [old, new]
            $table->string('remarks', 500)->nullable();
            $table->unsignedInteger('staff_id');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_changes');
    }
};
