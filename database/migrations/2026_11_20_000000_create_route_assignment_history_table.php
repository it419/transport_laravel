<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change to which vehicle is on a route, made from the Laravel route page (Route Assign decisions RA3, RA4):
 * assigned, moved here, replaced, unassigned, route removed. CI3 keeps only some of these in
 * vehicle_route_replacement_log (it also writes those rows, in CI3's own shapes); this is the full record.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('route_assignment_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('route_id')->index();          // routes.id
            $table->string('action', 20);                          // assigned, moved, replaced, unassigned, removed
            $table->unsignedInteger('old_vehicle_id')->nullable(); // vehicle.vehicle_id
            $table->unsignedInteger('new_vehicle_id')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->unsignedInteger('staff_id');                   // staff.staff_id
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_assignment_history');
    }
};
