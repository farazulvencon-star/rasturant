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
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->branch();
            // Plain references keep the gateway evidence even when an operational record is removed.
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('table_id')->nullable()->index();
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->string('provider', 20)->default('eps');
            $table->string('merchant_transaction_id', 64)->unique();
            $table->string('gateway_transaction_id', 100)->nullable()->index();
            $table->string('financial_entity', 100)->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('currency', 3);
            $table->string('status', 20)->default('initiated');
            $table->text('redirect_url')->nullable();
            $table->string('failure_reason', 100)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('receipt_claimed_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
