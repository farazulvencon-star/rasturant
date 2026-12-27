<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('wifi_grants', function (Blueprint $table) {
            $table->id();
            $table->string('mac_address', 17)->index();
            $table->string('username', 32)->unique();
            $table->string('password', 32);
            $table->unsignedInteger('minutes');
            // Time starts when the router accepts the device, not while the guest is still waiting.
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wifi_grants');
    }
};
