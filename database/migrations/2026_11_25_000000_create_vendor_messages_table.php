<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every WhatsApp message sent to a vendor when a vehicle is assigned to them (Vendor decision VN2), and whether the
 * gateway accepted it: a failed one is shown on the vendor and can be sent again. CI3 kept no record.
 */
return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        Schema::create('vendor_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('vendor_id')->index(); // vendor.vendor_id
            $table->unsignedInteger('vehicle_id');          // vehicle.vehicle_id
            $table->string('mobile', 20);
            $table->text('body');
            $table->boolean('sent');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_messages');
    }
};
