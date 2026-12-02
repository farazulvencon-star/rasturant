<?php

namespace Modules\DailyFinance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Branch\Models\Branch;
use Modules\Support\Eloquent\Model;
use Modules\User\Models\User;

class ShopExpense extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'branch_id',
        'expense_date',
        'category',
        'title',
        'amount',
        'currency',
        'payment_method',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date:Y-m-d',
            'amount' => 'float',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
