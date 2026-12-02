<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Branch\Models\Branch;
use Modules\Product\Models\Product;
use Modules\Support\Eloquent\Model;
use Modules\User\Models\User;

class DailyPacketBatch extends Model
{
    protected $fillable = [
        'branch_id',
        'batch_date',
        'product_id',
        'ingredient_id',
        'brought_in_qty',
        'waste_qty',
        'unit_cost',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'batch_date' => 'date:Y-m-d',
            'brought_in_qty' => 'integer',
            'waste_qty' => 'integer',
            'unit_cost' => 'float',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
