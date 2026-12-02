<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Branch\Models\Branch;
use Modules\Inventory\Models\Ingredient;
use Modules\Product\Models\Product;
use Modules\User\Models\User;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_packet_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(Branch::class)->constrained()->cascadeOnDelete();
            $table->date('batch_date');
            $table->foreignIdFor(Product::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Ingredient::class)->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('brought_in_qty')->default(0);
            $table->unsignedInteger('waste_qty')->default(0);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->string('note', 255)->nullable();
            $table->foreignIdFor(User::class, 'created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'batch_date', 'product_id'], 'inv_dpb_branch_date_product_unique');
            $table->index(['branch_id', 'batch_date'], 'inv_dpb_branch_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_packet_batches');
    }
};
