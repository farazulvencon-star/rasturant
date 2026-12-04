<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumns('payments', ['customer_given_amount', 'change_return'])) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'customer_given_amount')) {
                $table->decimal('customer_given_amount', 18, 4)->nullable()->after('amount');
            }
            if (! Schema::hasColumn('payments', 'change_return')) {
                $table->decimal('change_return', 18, 4)->nullable()->after('customer_given_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $columns = array_filter(
                ['customer_given_amount', 'change_return'],
                fn (string $col) => Schema::hasColumn('payments', $col),
            );
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
