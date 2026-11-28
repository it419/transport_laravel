<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changes to legacy rows that CI3 made without a record, one row per field with the value before and after
 * (App\Support\RecordChanges): edits of conductors and drivers (review C1; an approved one goes back for approval),
 * a driver's licence details brought up to date by "Fetch", and the admins' fix pages (Driver decision DR3: an assigned
 * flag cleared, a fuel transaction settled or not).
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('record_changes', function (Blueprint $table) {
            $table->id();
            $table->string('record_table', 40);                     // conductor, driver, hp_transactions, transaction_excel
            $table->unsignedInteger('record_id');
            $table->string('field', 64);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->string('action', 20);                           // edit, fetch, fix
            $table->unsignedInteger('created_by');
            $table->timestamp('created_at');
            $table->index(['record_table', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_changes');
    }
};
