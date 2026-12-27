<?php

namespace Modules\Payment\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Branch\Traits\HasBranch;
use Modules\Order\Models\Order;
use Modules\Payment\Enums\OnlinePaymentStatus;
use Modules\Support\Eloquent\Model;

/**
 * Evidence of one gateway checkout, independent of the payment posted to the order.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $table_id
 * @property int|null $payment_id
 * @property string $environment
 * @property string $merchant_transaction_id
 * @property string|null $gateway_transaction_id
 * @property string|null $financial_entity
 * @property string $amount
 * @property string $currency
 * @property OnlinePaymentStatus $status
 * @property string|null $redirect_url
 * @property string|null $failure_reason
 * @property-read Order|null $order
 * @property Carbon|null $last_checked_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $settled_at
 * @property Carbon|null $receipt_claimed_at
 * @property Carbon|null $acknowledged_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OnlinePayment extends Model
{
    use HasBranch;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'order_id',
        'table_id',
        'payment_id',
        'provider',
        'environment',
        'merchant_transaction_id',
        'gateway_transaction_id',
        'financial_entity',
        'amount',
        'currency',
        'status',
        'redirect_url',
        'failure_reason',
        'last_checked_at',
        'verified_at',
        'settled_at',
        'receipt_claimed_at',
        'acknowledged_at',
        'acknowledged_by',
        self::BRANCH_COLUMN_NAME,
    ];

    /**
     * Get the order this checkout was started for.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)
            ->withOutGlobalBranchPermission();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OnlinePaymentStatus::class,
            'last_checked_at' => 'datetime',
            'verified_at' => 'datetime',
            'settled_at' => 'datetime',
            'receipt_claimed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }
}
