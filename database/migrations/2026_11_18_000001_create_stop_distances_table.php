<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Road distance from an academy to a stop (lv_stop_distances), measured once with Google Distance Matrix and kept (user
 * decision 2026-11-18). CI3 asked Google again on every page view. Keyed like leg_route_cache: md5 of both points
 * rounded to 6 places.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('stop_distances', function (Blueprint $table) {
            $table->char('pair_key', 32)->primary();
            $table->decimal('from_lat', 10, 6);
            $table->decimal('from_lng', 10, 6);
            $table->decimal('to_lat', 10, 6);
            $table->decimal('to_lng', 10, 6);
            $table->decimal('distance_km', 10, 3);
            $table->timestamp('measured_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stop_distances');
    }
};
