<?php

namespace Modules\Pos\Services\OfflineSync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Branch\Models\Branch;
use Modules\Branch\Services\BranchAccess\BranchAccessServiceInterface;
use Modules\Currency\Currency;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Events\OrderUpdateStatus;
use Modules\Order\Facades\Pricing;
use Modules\Order\Services\Checkout\CheckoutPricing;
use Modules\Order\Services\OrderPayment\OrderPaymentServiceInterface;
use Modules\Order\Services\SaveOrder\SaveOrderServiceInterface;
use Modules\Payment\Enums\PaymentMode;
use Modules\Pos\Enums\PosSessionStatus;
use Modules\Pos\Models\PosOfflineSyncLog;
use Modules\Pos\Models\PosSession;
use Modules\SeatingPlan\Enums\TableStatus;
use Modules\SeatingPlan\Models\Table;
use Modules\Support\Money;
use Modules\User\Models\User;
use Throwable;

class PosOfflineSyncService
{
    public function __construct(
        private readonly CheckoutPricing $pricing,
        private readonly SaveOrderServiceInterface $orders,
        private readonly OrderPaymentServiceInterface $paymentService,
    ) {}

    /**
     * Persist a batch of offline POS orders and payments idempotently.
     */
    public function sync(User $actor, array $records): array
    {
        $hasLogTable = Schema::hasTable('pos_offline_sync_logs');
        $ordersTransferred = 0;
        $ordersSkipped = 0;
        $paymentsTransferred = 0;
        $totalAmount = 0.0;
        $paidAmount = 0.0;
        $currency = setting('default_currency')
            ?: (Branch::query()->whereKey($records[0]['branch_id'] ?? null)->value('currency') ?: 'BDT');
        $syncedUuids = [];
        $syncedOrders = [];
        $failed = [];

        foreach ($records as $record) {
            $uuid = (string) $record['offline_uuid'];

            if ($hasLogTable && PosOfflineSyncLog::query()->where('offline_uuid', $uuid)->exists()) {
                $ordersSkipped++;
                $syncedUuids[] = $uuid;
                continue;
            }

            try {
                $result = $this->syncSingleRecord($actor, $record, $hasLogTable);
                $ordersTransferred++;
                $paymentsTransferred += $result['payments_count'];
                $totalAmount += $result['order_total'];
                $paidAmount += $result['paid_amount'];
                $currency = $result['currency'];
                $syncedUuids[] = $uuid;
                $syncedOrders[] = [
                    'offline_uuid' => $uuid,
                    'order_id' => $result['order_id'],
                    'reference_no' => $result['reference_no'],
                    'order_number' => $result['order_number'],
                    'total' => $result['order_total'],
                ];
            } catch (Throwable $e) {
                $failed[] = [
                    'offline_uuid' => $uuid,
                    'reason' => $e->getMessage() ?: __('core::errors.an_unexpected_error_occurred'),
                ];
            }
        }

        $scale = Currency::subunit($currency);

        return [
            'orders_transferred' => $ordersTransferred,
            'orders_skipped' => $ordersSkipped,
            'payments_transferred' => $paymentsTransferred,
            'total_amount' => round($totalAmount, $scale),
            'formatted_total' => (new Money($totalAmount, $currency))->format(),
            'paid_amount' => round($paidAmount, $scale),
            'formatted_paid' => (new Money($paidAmount, $currency))->format(),
            'currency' => $currency,
            'synced_uuids' => $syncedUuids,
            'orders' => $syncedOrders,
            'failed' => $failed,
        ];
    }

    /**
     * Process a single offline order record inside a database transaction.
     *
     * @throws Throwable
     */
    private function syncSingleRecord(User $actor, array $record, bool $hasLogTable): array
    {
        abort_unless($actor->can('admin.orders.create'), 403, __('admin::messages.unauthorized'));

        $branchId = (int) ($actor->assignedToBranch() ? $actor->branch_id : $record['branch_id']);
        app(BranchAccessServiceInterface::class)->resolve($branchId, true);

        $branch = Branch::query()->findOrFail($branchId);
        $currency = $branch->currency;
        $session = $this->resolveOpenSession($branchId, (int) $record['register_id'], (int) $record['session_id']);

        $payments = array_values($record['payments'] ?? []);
        $targetStatus = $record['status'] ?? null;
        $releaseTable = (bool) ($record['release_table'] ?? false);
        $isClosedOffline = $targetStatus === OrderStatus::Completed->value || $releaseTable;

        $tableId = ($record['type'] === OrderType::DineIn->value) ? ($record['table_id'] ?? null) : null;
        $notes = $record['notes'] ?? null;

        if (! empty($tableId)) {
            $table = Table::query()->with('activeOrder')->find($tableId);
            if (! $table || (int) $table->branch_id !== $branchId) {
                $tableId = null;
            } elseif ($table->activeOrder) {
                if ($isClosedOffline || ! empty($payments)) {
                    $notes = trim(($notes ? $notes.' | ' : '').'Offline Table: '.$table->name);
                    $tableId = null;
                } else {
                    abort(409, __('order::messages.table_already_have_active_order'));
                }
            }
        }

        $orderPayload = [
            'branch_id' => $branchId,
            'menu_id' => (int) $record['menu_id'],
            'register_id' => $session->pos_register_id,
            'session_id' => $session->id,
            'type' => $record['type'],
            'submit_action' => $record['submit_action'],
            'table_id' => $tableId,
            'waiter_id' => $record['waiter_id'] ?? null,
            'customer_id' => $record['customer_id'] ?? null,
            'discount_id' => $record['discount_id'] ?? null,
            'voucher_code' => $record['voucher_code'] ?? null,
            'guest_count' => $record['guest_count'] ?? 1,
            'notes' => $notes,
            'car_plate' => $record['car_plate'] ?? null,
            'car_description' => $record['car_description'] ?? null,
            'scheduled_at' => $record['scheduled_at'] ?? null,
            'items' => array_map(fn (array $item) => [
                'line_id' => (string) $item['line_id'],
                'product_id' => (int) $item['product_id'],
                'qty' => (int) $item['qty'],
                'options' => $item['options'] ?? [],
            ], $record['items']),
        ];

        return DB::transaction(function () use ($actor, $record, $orderPayload, $payments, $targetStatus, $releaseTable, $currency, $branchId, $hasLogTable) {
            Pricing::clear();
            $this->pricing->calculate($orderPayload);
            $order = $this->orders->create($orderPayload);

            $paymentsCount = 0;
            $paidTotal = 0.0;

            if (! empty($payments)) {
                abort_unless($actor->can('admin.orders.receive_payment'), 403, __('admin::messages.unauthorized'));

                $scale = Currency::subunit($currency);
                $dueAmount = round($order->due_amount->amount(), $scale);
                $rawSum = round(array_sum(array_column($payments, 'amount')), $scale);
                $mode = $record['payment_mode'] ?? ($rawSum >= $dueAmount ? PaymentMode::Full->value : PaymentMode::Partial->value);

                // Clamp excess tender or minor rounding delta so change given offline does not reject server sync.
                if ($mode === PaymentMode::Full->value && count($payments) === 1 && $rawSum > $dueAmount) {
                    $payments[0]['amount'] = $dueAmount;
                }

                $this->paymentService->storePayment($order->id, [
                    'session_id' => $orderPayload['session_id'],
                    'payment_mode' => $mode,
                    'customer_given_amount' => $record['customer_given_amount'] ?? null,
                    'change_return' => $record['change_return'] ?? null,
                    'payments' => $payments,
                ]);

                $paymentsCount = count($payments);
                $paidTotal = (float) array_sum(array_column($payments, 'amount'));
                $order->refresh();
            }

            if (
                $order->payment_status === OrderPaymentStatus::Paid
                && ($targetStatus === OrderStatus::Completed->value || $releaseTable)
                && $order->status !== OrderStatus::Completed
            ) {
                $order->update([
                    'status' => OrderStatus::Completed,
                    'closed_at' => now(),
                ]);
                $order->storeStatusLog(status: OrderStatus::Completed);
                event(new OrderUpdateStatus(
                    order: $order,
                    status: OrderStatus::Completed,
                    changedById: $actor->id,
                ));
            }

            if ($releaseTable && $order->table_id) {
                $table = Table::query()->find($order->table_id);
                if ($table && $table->status !== TableStatus::Available) {
                    $table->updateStatusWithEvent(
                        status: TableStatus::Available,
                        note: "OFFLINE_SYNC_RELEASE :$order->reference_no"
                    );
                }
            }

            $orderTotal = round($order->total->amount(), Currency::subunit($currency));

            if ($hasLogTable) {
                PosOfflineSyncLog::query()->create([
                    'offline_uuid' => (string) $record['offline_uuid'],
                    'branch_id' => $branchId,
                    'user_id' => $actor->id,
                    'order_id' => $order->id,
                    'reference_no' => $order->reference_no,
                    'order_total' => $orderTotal,
                    'payments_count' => $paymentsCount,
                    'paid_amount' => round($paidTotal, Currency::subunit($currency)),
                    'synced_at' => now(),
                ]);
            }

            return [
                'order_id' => $order->id,
                'reference_no' => $order->reference_no,
                'order_number' => $order->order_number,
                'order_total' => $orderTotal,
                'payments_count' => $paymentsCount,
                'paid_amount' => round($paidTotal, Currency::subunit($currency)),
                'currency' => $currency,
            ];
        });
    }

    private function resolveOpenSession(int $branchId, int $registerId, int $sessionId): PosSession
    {
        $session = PosSession::query()
            ->where('id', $sessionId)
            ->where('branch_id', $branchId)
            ->where('status', PosSessionStatus::Open)
            ->first();

        if ($session) {
            return $session;
        }

        $fallback = PosSession::query()
            ->where('branch_id', $branchId)
            ->where('pos_register_id', $registerId)
            ->where('status', PosSessionStatus::Open)
            ->latest('id')
            ->first()
            ?? PosSession::query()
                ->where('branch_id', $branchId)
                ->where('status', PosSessionStatus::Open)
                ->latest('id')
                ->first();

        abort_if(is_null($fallback), 409, __('order::checkout.session_changed'));

        return $fallback;
    }
}
