<?php

namespace Modules\Pos\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;
use Modules\Core\Http\Requests\Request;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Payment\Enums\PaymentMethod;
use Modules\Payment\Enums\PaymentMode;
use Modules\Pos\Enums\PosSubmitAction;

class PosOfflineSyncRequest extends Request
{
    /** {@inheritDoc} */
    protected function availableAttributes(): string
    {
        return 'pos::attributes.offline_sync';
    }

    public function rules(): array
    {
        return [
            'orders' => ['required', 'array', 'min:1', 'max:200'],
            'orders.*.offline_uuid' => ['required', 'uuid'],
            'orders.*.branch_id' => ['required', 'integer', 'min:1'],
            'orders.*.menu_id' => ['required', 'integer', 'min:1'],
            'orders.*.register_id' => ['required', 'integer', 'min:1'],
            'orders.*.session_id' => ['required', 'integer', 'min:1'],
            'orders.*.type' => ['required', Rule::enum(OrderType::class)],
            'orders.*.submit_action' => ['required', Rule::enum(PosSubmitAction::class)],
            'orders.*.status' => ['nullable', Rule::enum(OrderStatus::class)],
            'orders.*.table_id' => ['nullable', 'integer', 'min:1'],
            'orders.*.waiter_id' => ['nullable', 'integer', 'min:1'],
            'orders.*.customer_id' => ['nullable', 'integer', 'min:1'],
            'orders.*.discount_id' => ['nullable', 'integer', 'min:1'],
            'orders.*.voucher_code' => ['nullable', 'string', 'max:150'],
            'orders.*.guest_count' => ['nullable', 'integer', 'min:1', 'max:500'],
            'orders.*.notes' => ['nullable', 'string', 'max:1000'],
            'orders.*.car_plate' => ['nullable', 'string', 'max:200'],
            'orders.*.car_description' => ['nullable', 'string', 'max:200'],
            'orders.*.scheduled_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
            'orders.*.release_table' => ['nullable', 'boolean'],
            'orders.*.items' => ['required', 'array', 'min:1', 'max:500'],
            'orders.*.items.*.line_id' => ['required', 'string', 'max:100'],
            'orders.*.items.*.product_id' => ['required', 'integer', 'min:1'],
            'orders.*.items.*.qty' => ['required', 'integer', 'min:1', 'max:9999'],
            'orders.*.items.*.options' => ['present', 'array'],
            'orders.*.payment_mode' => ['nullable', Rule::enum(PaymentMode::class)],
            'orders.*.customer_given_amount' => ['nullable', 'numeric', 'min:0'],
            'orders.*.change_return' => ['nullable', 'numeric', 'min:0'],
            'orders.*.payments' => ['nullable', 'array', 'max:20'],
            'orders.*.payments.*.method' => ['required_with:orders.*.payments', Rule::in(PaymentMethod::values())],
            'orders.*.payments.*.amount' => ['required_with:orders.*.payments', 'numeric', 'min:0.01'],
            'orders.*.payments.*.transaction_id' => ['nullable', 'string', 'max:100'],
            'orders.*.payments.*.gift_card_code' => ['nullable', 'string', 'max:100'],
        ];
    }
}
