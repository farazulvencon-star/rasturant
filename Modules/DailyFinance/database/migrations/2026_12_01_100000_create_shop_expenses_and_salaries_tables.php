<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Branch\Models\Branch;
use Modules\User\Models\User;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(Branch::class)->constrained()->cascadeOnDelete();
            $table->date('expense_date');
            $table->string('category', 50);
            $table->string('title', 160);
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('BDT');
            $table->string('payment_method', 30)->default('cash');
            $table->text('note')->nullable();
            $table->foreignIdFor(User::class, 'created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'expense_date'], 'df_shop_expenses_branch_date_index');
            $table->index(['branch_id', 'category'], 'df_shop_expenses_branch_cat_index');
        });

        Schema::create('staff_salaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(Branch::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class)->nullable()->constrained('users')->nullOnDelete();
            $table->string('staff_name', 120);
            $table->string('staff_role', 60)->nullable();
            $table->string('salary_month', 7);
            $table->date('paid_date');
            $table->string('payment_type', 30)->default('monthly_salary');
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('BDT');
            $table->string('payment_method', 30)->default('cash');
            $table->text('note')->nullable();
            $table->foreignIdFor(User::class, 'created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'paid_date'], 'df_staff_salaries_branch_date_index');
            $table->index(['branch_id', 'salary_month'], 'df_staff_salaries_branch_month_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_salaries');
        Schema::dropIfExists('shop_expenses');
    }
};
