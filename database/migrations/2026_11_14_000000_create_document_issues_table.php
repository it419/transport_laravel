<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every time a vehicle's papers (RC, permit, fitness) are handed out and brought back (lv_document_issues; Document
 * Management decision DM4). CI3 keeps only the latest issue, in document_type.issued_*; those columns are still
 * written so CI3 shows the same latest issue. The mobile number lives only here: document_type.issued_mobile is an
 * int(12) and cannot hold a 10-digit number (DM5).
 *
 * Issues made in the old system are recorded when their papers come back, with only what CI3 kept: the name, date
 * and recorder may be unknown (NULL), never guessed.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('document_issues', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('vehicle_id')->index();       // vehicle.vehicle_id
            $table->string('papers', 40);                         // comma list of rc, permit, fitness still out (or returned)
            $table->string('issued_to', 111)->nullable();         // as document_type.issued_name; NULL = not recorded
            $table->string('issued_mobile', 15)->nullable();
            $table->date('issued_on')->nullable();                // NULL = not recorded (old system)
            $table->string('purpose', 255)->nullable();
            $table->string('file', 111)->nullable();              // uploads document/<name>, as document_type.issued_file
            $table->unsignedInteger('issued_by')->nullable();     // staff.staff_id; NULL = old system
            $table->date('returned_on')->nullable();
            $table->unsignedInteger('returned_by')->nullable();   // staff.staff_id
            $table->string('note', 255)->nullable();              // how it was closed, when not by "Mark returned"
            $table->timestamps();
            $table->index(['vehicle_id', 'returned_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_issues');
    }
};
