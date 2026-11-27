<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asset Management decision AS1: a shift moves stock from one academy to another in one step. CI3's history keeps a
 * "Shifted" line on the sending row and a "Received" line on the receiving row; this links the two lines (and says
 * who moved what, and when).
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('asset_transfers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('asset_id');
            $table->unsignedInteger('from_academy_id');
            $table->unsignedInteger('to_academy_id');
            $table->unsignedInteger('from_stock_id');   // asset_inventory.asset_inventory_id
            $table->unsignedInteger('to_stock_id');
            $table->unsignedInteger('from_history_id'); // asset_inventory_history.asset_inventory_history_id
            $table->unsignedInteger('to_history_id');
            $table->decimal('quantity', 12, 2);
            $table->unsignedInteger('created_by');
            $table->dateTime('created_at');
            $table->index('from_stock_id');
            $table->index('to_stock_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_transfers');
    }
};
