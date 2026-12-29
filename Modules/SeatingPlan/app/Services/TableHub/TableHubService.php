<?php

namespace Modules\SeatingPlan\Services\TableHub;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Branch\Models\Branch;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderProductStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Models\Order;
use Modules\Payment\Enums\OnlinePaymentStatus;
use Modules\Payment\Models\OnlinePayment;
use Modules\Payment\Services\Eps\EpsException;
use Modules\Payment\Services\OnlinePayment\OnlinePaymentServiceInterface;
use Modules\SeatingPlan\Exceptions\TableQrOrderException;
use Modules\SeatingPlan\Models\Table;
use Modules\SeatingPlan\Services\WifiPortal\TableWifiNetwork;
use Modules\Support\Money;
use Symfony\Component\HttpFoundation\Response;

class TableHubService implements TableHubServiceInterface
{
    public function __construct(
        private readonly OnlinePaymentServiceInterface $onlinePaymentService,
        private readonly TableWifiNetwork $tableWifi,
    ) {}

    /** {@inheritDoc} */
    public function hub(string $uuid, ?string $token, ?string $merchantTransactionId = null): array
    {
        [$table, $branch] = $this->resolve($uuid, $token);

        // Refresh the returning guest's payment first so the bill below already reflects it.
        $payment = $this->guestPayment($table, $merchantTransactionId);
        $orders = $this->activeOrders($table);
        $order = $orders->count() === 1 ? $orders->first() : null;

        return [
            'table' => ['uuid' => $table->uuid, 'name' => $table->name],
            'branch' => ['name' => $branch->name],
            'ordering_enabled' => (bool) setting('table_qr_ordering_enabled', false),
            'wifi' => $this->wifi($table),
            'whatsapp_url' => $this->whatsappUrl($table),
            'review_url' => setting('table_hub_review_url') ?: null,
            'bill' => $order ? $this->bill($order) : null,
            'payment_block' => $this->paymentBlock($table, $orders),
            'payment_test_mode' => $this->onlinePaymentService->isTestMode(),
            'payment' => $payment ? $this->paymentPayload($payment) : null,
        ];
    }

    /** {@inheritDoc} */
    public function cards(): array
    {
        $usesWifiCodes = $this->tableWifi->isEnabled();
        $isTimed = (bool) setting('table_hub_wifi_portal_enabled', false);
        $routerSlots = $this->tableWifi->routerSlots();

        if ($usesWifiCodes) {
            $this->tableWifi->assignSlots();
        }

        $tables = Table::query()
            ->with('branch:id,name')
            ->orderBy('branch_id')
            ->orderBy('id')
            ->get()
            ->map(function (Table $table) use ($usesWifiCodes, $routerSlots) {
                // New tables receive a code when created; this covers rows written outside the application.
                if (blank($table->table_qr_token)) {
                    $table->regenerateQrToken();
                }

                return [
                    'id' => $table->id,
                    'name' => $table->name,
                    'branch' => $table->branch?->name,
                    'link' => $table->qrLink(),
                    'short_link' => '/t/'.$table->shortCode(),
                    'wifi_code' => $usesWifiCodes && $table->wifi_slot ? $this->tableWifi->qrPayload($table->wifi_slot) : null,
                    'router_ready' => ! $usesWifiCodes || ($table->wifi_slot && $table->wifi_slot <= $routerSlots),
                ];
            })
            ->all();

        return [
            'mode' => $usesWifiCodes ? 'wifi' : 'link',
            'wifi' => filled(setting('table_hub_wifi_ssid')) ? [
                'ssid' => setting('table_hub_wifi_ssid'),
                'password' => $isTimed ? null : (setting('table_hub_wifi_password') ?: null),
            ] : null,
            'tables' => $tables,
        ];
    }

    /** {@inheritDoc} */
    public function linkForCode(string $code): string
    {
        $code = strtoupper(trim($code));
        $table = Table::query()
            ->withOutGlobalBranchPermission()
            ->whereNotNull('table_qr_token')
            ->get(['id', 'uuid', 'table_qr_token'])
            ->first(fn (Table $table) => hash_equals($table->shortCode(), $code));

        if (! $table) {
            throw $this->exception('table_code_invalid', Response::HTTP_NOT_FOUND);
        }

        return $table->qrLink();
    }

    /** {@inheritDoc} */
    public function pay(string $uuid, ?string $token, array $guest, ?string $ip): array
    {
        [$table] = $this->resolve($uuid, $token);
        $orders = $this->activeOrders($table);
        $block = $this->paymentBlock($table, $orders);

        if ($block) {
            throw $this->exception($block, Response::HTTP_CONFLICT);
        }

        try {
            $payment = $this->onlinePaymentService->start($orders->first(), [
                'name' => ($guest['name'] ?? null) ?: 'Guest',
                'phone' => $guest['phone'],
            ], $ip);
        } catch (EpsException $exception) {
            Log::error('Table payment could not start.', [
                'order_id' => $orders->first()->id,
                'reason' => $exception->getMessage(),
            ]);

            throw $this->exception('payment_gateway_unavailable', Response::HTTP_BAD_GATEWAY);
        } catch (LockTimeoutException) {
            throw $this->exception('payment_in_progress', Response::HTTP_CONFLICT);
        }

        return [
            'redirect_url' => $payment->status === OnlinePaymentStatus::Initiated ? $payment->redirect_url : null,
            'payment' => $this->paymentPayload($payment),
        ];
    }

    /**
     * Authorize the QR credential without requiring the table to accept new orders.
     *
     * @return array{0: Table, 1: Branch}
     *
     * @throws TableQrOrderException
     */
    private function resolve(string $uuid, ?string $token): array
    {
        $table = Table::query()
            ->withOutGlobalBranchPermission()
            ->where('uuid', $uuid)
            ->first();

        if (! $table || blank($token) || blank($table->table_qr_token) || ! hash_equals($table->table_qr_token, $token)) {
            throw $this->exception('qr_token_invalid', Response::HTTP_NOT_FOUND);
        }

        $branch = Branch::query()->find($table->branch_id);

        if (! $branch) {
            throw $this->exception('table_unavailable', Response::HTTP_NOT_FOUND);
        }

        return [$table, $branch];
    }

    /**
     * Get the table's unpaid dine-in orders.
     *
     * @return Collection<int, Order>
     */
    private function activeOrders(Table $table): Collection
    {
        return Order::query()
            ->withOutGlobalBranchPermission()
            ->with([
                'products' => fn ($query) => $query
                    ->without('taxes')
                    ->whereNotIn('status', [OrderProductStatus::Cancelled, OrderProductStatus::Refunded])
                    ->with('product'),
                'taxes',
                'discount',
                'charges',
            ])
            ->where('table_id', $table->id)
            ->where('type', OrderType::DineIn)
            ->whereNot('payment_status', OrderPaymentStatus::Paid)
            ->whereIn('status', [
                OrderStatus::Pending,
                OrderStatus::Confirmed,
                OrderStatus::Preparing,
                OrderStatus::Ready,
                OrderStatus::Served,
            ])
            ->latest('id')
            ->limit(2)
            ->get();
    }

    /**
     * Explain why the bill cannot be paid online right now.
     *
     * @param  Collection<int, Order>  $orders
     */
    private function paymentBlock(Table $table, Collection $orders): ?string
    {
        if ($orders->isEmpty()) {
            return 'no_active_bill';
        }

        // Joined tables and split bills need a person to agree on who pays what.
        if ($orders->count() > 1 || $table->current_merge_id || $orders->first()->table_merge_id) {
            return 'payment_needs_staff';
        }

        /** @var Order $order */
        $order = $orders->first();

        if (! $this->onlinePaymentService->isAvailable($order->currency) || $order->due_amount->amount() <= 0) {
            return 'online_payment_unavailable';
        }

        // Full payment completes the order and removes it from the kitchen screen.
        $isStillCooking = $order->products->contains(
            fn ($product) => in_array($product->status, [OrderProductStatus::Pending, OrderProductStatus::Preparing])
        );

        if ($isStillCooking && setting('table_hub_pay_after_ready', true)) {
            return 'payment_after_food_ready';
        }

        return null;
    }

    /**
     * Get the customer-safe bill.
     *
     * @return array<string, mixed>
     */
    private function bill(Order $order): array
    {
        $due = $order->due_amount->round();
        $total = $order->total->round();

        return [
            'order_number' => $order->order_number,
            'items' => $order->products
                ->map(fn ($product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'quantity' => $product->quantity,
                    'total' => $product->subtotal,
                ])
                ->values(),
            'subtotal' => $order->subtotal->round(),
            'discount' => $order->discount?->amount,
            'charges' => $order->charges
                ->map(fn ($charge) => ['name' => $charge->name, 'amount' => $charge->amount->round()])
                ->values(),
            'tax' => $order->totalTax()->round(),
            'total' => $total,
            'paid' => $total->subtract($due),
            'due' => $due,
        ];
    }

    /**
     * Resolve a payment only when it belongs to the scanned table.
     */
    private function guestPayment(Table $table, ?string $merchantTransactionId): ?OnlinePayment
    {
        if (blank($merchantTransactionId)) {
            return null;
        }

        $payment = OnlinePayment::query()
            ->withOutGlobalBranchPermission()
            ->where('table_id', $table->id)
            ->where('merchant_transaction_id', $merchantTransactionId)
            ->first();

        $isUnfinished = in_array($payment?->status, [
            OnlinePaymentStatus::Initiated,
            OnlinePaymentStatus::Paid,
            OnlinePaymentStatus::Settling,
        ]);

        return $payment && $isUnfinished ? $this->onlinePaymentService->sync($payment) : $payment;
    }

    /**
     * Hide internal states: confirmed money is "paid" to the guest even while staff review it.
     *
     * @return array<string, mixed>
     */
    private function paymentPayload(OnlinePayment $payment): array
    {
        return [
            'transaction_id' => $payment->merchant_transaction_id,
            'amount' => new Money((float) $payment->amount, $payment->currency),
            'status' => match ($payment->status) {
                OnlinePaymentStatus::Settled,
                OnlinePaymentStatus::Paid,
                OnlinePaymentStatus::Settling => 'paid',
                OnlinePaymentStatus::NeedsReview => 'review',
                OnlinePaymentStatus::Failed,
                OnlinePaymentStatus::Cancelled => 'failed',
                OnlinePaymentStatus::Initiated => 'pending',
            },
        ];
    }

    /**
     * Get the guest network. A timed network is open and asks for the time on its own page.
     *
     * @return array{ssid: string, password: string|null, timed: bool, scan_to_join: bool, login_url: string|null}|null
     */
    private function wifi(Table $table): ?array
    {
        $ssid = (string) setting('table_hub_wifi_ssid');

        if (blank($ssid)) {
            return null;
        }

        $isTimed = (bool) setting('table_hub_wifi_portal_enabled', false);
        $usesWifiCodes = $this->tableWifi->isEnabled();

        return [
            'ssid' => $ssid,
            'password' => $isTimed ? null : (setting('table_hub_wifi_password') ?: null),
            'timed' => $isTimed,
            'scan_to_join' => $usesWifiCodes,
            'login_url' => $isTimed ? $this->tableWifi->loginUrl($usesWifiCodes ? $table->wifi_slot : null) : null,
        ];
    }

    /**
     * Build a chat link that already tells staff which table is asking.
     */
    private function whatsappUrl(Table $table): ?string
    {
        $number = preg_replace('/\D/', '', (string) setting('table_hub_whatsapp_number'));

        if ($number === '') {
            return null;
        }

        // WhatsApp needs the country code; local Bangladeshi numbers are written as 01XXXXXXXXX.
        if (preg_match('/^01\d{9}$/', $number)) {
            $number = '88'.$number;
        }

        return "https://wa.me/$number?text=".rawurlencode(
            __('seatingplan::table_hub.whatsapp_message', ['table' => $table->name])
        );
    }

    private function exception(string $reason, int $status): TableQrOrderException
    {
        return new TableQrOrderException(
            reason: $reason,
            message: __('seatingplan::messages.table_qr_customer_errors.'.$reason),
            statusCode: $status
        );
    }
}
