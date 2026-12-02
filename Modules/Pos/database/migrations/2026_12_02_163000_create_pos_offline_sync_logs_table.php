<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos_offline_sync_logs')) {
            return;
        }

        Schema::create('pos_offline_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('offline_uuid')->unique();
            $table->unsignedBigInteger('branch_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('reference_no')->nullable();
            $table->decimal('order_total', 18, 4)->default(0);
            $table->unsignedInteger('payments_count')->default(0);
            $table->decimal('paid_amount', 18, 4)->default(0);
            $table->timestamp('synced_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_offline_sync_logs');
    }
};
