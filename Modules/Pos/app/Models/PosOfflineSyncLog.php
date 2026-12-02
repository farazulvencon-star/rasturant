<?php

namespace Modules\Pos\Models;

use Modules\Support\Eloquent\Model;

/**
 * Tracks offline POS orders synced to the server to keep Pull Data idempotent.
 */
class PosOfflineSyncLog extends Model
{
    protected $fillable = [
        'offline_uuid',
        'branch_id',
        'user_id',
        'order_id',
        'reference_no',
        'order_total',
        'payments_count',
        'paid_amount',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'order_total' => 'float',
            'paid_amount' => 'float',
            'payments_count' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
