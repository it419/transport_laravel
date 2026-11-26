<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who approved or undid the approval of a special tour, and when (Special Tour decision ST2). CI3 keeps only
 * tour.approved (0/1); that column is still written so CI3 shows the same state. One row per action.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('tour_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('tour_id')->index();   // tour.tour_id
            $table->boolean('approved');                   // 1 = approved, 0 = approval undone
            $table->unsignedInteger('staff_id');           // staff.staff_id
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_approvals');
    }
};
