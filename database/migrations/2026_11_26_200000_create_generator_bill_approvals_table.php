<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generator Management decision GN1: every approval decision on a generator bill, in order (inspector, then
 * maintenance), with who and when. CI3's own columns keep only the latest state (and never the maintenance date).
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('generator_bill_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('bill_id');          // generator_bill.id
            $table->string('step', 12);                  // inspector, maintenance
            $table->string('decision', 12);              // approved, unapproved, rejected
            $table->string('remarks', 111)->nullable();  // maintenance's description
            $table->unsignedInteger('created_by');
            $table->dateTime('created_at');
            $table->index('bill_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generator_bill_approvals');
    }
};
