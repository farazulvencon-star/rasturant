<?php

namespace Modules\Payment\Transformers\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payment\Enums\OnlinePaymentStatus;
use Modules\Payment\Models\OnlinePayment;
use Modules\Support\Money;

/** @mixin OnlinePayment */
class OnlinePaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'reason' => $this->failure_reason,
            'can_acknowledge' => $this->status === OnlinePaymentStatus::NeedsReview,
            'amount' => new Money((float) $this->amount, $this->currency),
            'transaction_id' => $this->merchant_transaction_id,
            'order_reference_no' => $this->order?->reference_no,
            'order_number' => $this->order?->order_number,
            'table_name' => $this->order?->table?->name,
        ];
    }
}
