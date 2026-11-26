<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'laravel';

    public function up(): void
    {
        // lv_sso_nonces: written by both apps (CI3 uses INSERT IGNORE on the same table).
        Schema::create('sso_nonces', function (Blueprint $table) {
            $table->id();
            $table->char('nonce', 32)->unique();
            $table->unsignedInteger('staff_id');
            $table->string('audience', 16);
            $table->unsignedInteger('expires_at')->index(); // unix time: no timezone ambiguity between apps
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_nonces');
    }
};
