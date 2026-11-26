<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How often each person opens each management, per day (Home's "Your modules": the most opened of the last 30 days).
 * Counted by App\Http\Middleware\RecordModuleVisit for Laravel pages and old-system pages opened through the bridge.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('module_visits', function (Blueprint $table) {
            $table->unsignedInteger('staff_id');
            $table->string('management_key', 20);   // management_type.management_type_id (LegacyMenu group key)
            $table->date('visited_on');
            $table->unsignedInteger('visits')->default(0);
            $table->primary(['staff_id', 'management_key', 'visited_on']);
            $table->index(['staff_id', 'visited_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_visits');
    }
};
