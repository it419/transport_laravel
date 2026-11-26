<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Managements a person pinned to the top of Home (at most App\Shell\ModuleUsage::MAX_PINS), in pinning order. */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('module_pins', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('staff_id');
            $table->string('management_key', 20);   // management_type.management_type_id (LegacyMenu group key)
            $table->timestamp('created_at');
            $table->unique(['staff_id', 'management_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_pins');
    }
};
