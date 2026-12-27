<?php

namespace Modules\Payment\Services\OnlinePayment;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Currency\Currency;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderPayment\OrderPaymentServiceInterface;
use Modules\Payment\Enums\OnlinePaymentStatus;
use Modules\Payment\Enums\PaymentMethod;
use Modules\Payment\Enums\PaymentMode;
use Modules\Payment\Models\OnlinePayment;
use Modules\Payment\Models\Payment;
use Modules\Payment\Services\Eps\EpsConfiguration;
use Modules\Payment\Services\Eps\EpsException;
use Modules\Payment\Services\Eps\EpsGateway;
use Modules\Pos\Enums\PosSessionStatus;
use Modules\Pos\Models\PosSession;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class OnlinePaymentService implements OnlinePaymentServiceInterface
{
    private const CURRENCY = 'BDT';

    /** A second guest at the table resumes the same checkout during this window instead of paying twice. */
    private const RESUME_MINUTES = 10;

    /** An unanswered checkout is closed after this time; a late success is still accepted while rechecked. */
    private const EXPIRE_MINUTES = 60;

    private const RECHECK_CLOSED_HOURS = 3;

    private const SETTLING_TIMEOUT_MINUTES = 3;

    public function __construct(
        private readonly EpsGateway $gateway,
        private readonly OrderPaymentServiceInterface $orderPaymentService,
    ) {}

    /** {@inheritDoc} */
    public function isAvailable(string $currency): bool
    {
        return $currency === self::CURRENCY && $this->gateway->isConfigured();
    }

    /** {@inheritDoc} */
    public function isTestMode(): bool
    {
        return $this->gateway->environment() !== EpsConfiguration::LIVE;
    }

    /** {@inheritDoc} */
    public function start(Order $order, array $guest, ?string $ip): OnlinePayment
    {
        return Cache::store(config('cache.shared'))->lock("online_payment_start:$order->id", 60)->block(
            10,
            fn () => $this->startLocked($order, $guest, $ip),
        );
    }

    /**
     * @param  array{name: string, phone: string}  $guest
     *
     * @throws EpsException
     */
    private function startLocked(Order $order, array $guest, ?string $ip): OnlinePayment
    {
        $open = $this->query()
            ->where('order_id', $order->id)
            ->whereIn('status', [
                OnlinePaymentStatus::Initiated,
                OnlinePaymentStatus::Paid,
                OnlinePaymentStatus::Settling,
            ])
            ->latest('id')
            ->first();

        if ($open) {
            $open = $this->sync($open);

            if ($open->status !== OnlinePaymentStatus::Initiated) {
                return $open;
            }
        }

        $order = Order::query()->withOutGlobalBranchPermission()->findOrFail($order->id);
        $amount = $this->dueAmount($order);

        if (
            $open
            && $open->environment === $this->gateway->environment()
            && filled($open->redirect_url)
            && $open->created_at->gt(now()->subMinutes(self::RESUME_MINUTES))
            && $amount->isEqualTo($open->amount)
        ) {
            return $open;
        }

        $branch = $order->branch;
        $environment = $this->gateway->environment();
        // EPS requires digits only, at least ten of them.
        $merchantTransactionId = now()->format('ymdHis').str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);

        // Persist before calling out so a response lost in transit still leaves a checkable record.
        $onlinePayment = OnlinePayment::query()->create([
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'table_id' => $order->table_id,
            'environment' => $environment,
            'merchant_transaction_id' => $merchantTransactionId,
            'amount' => (string) $amount,
            'currency' => $order->currency,
            'status' => OnlinePaymentStatus::Initiated,
        ]);

        try {
            $checkout = $this->gateway->initialize($environment, [
                'merchant_transaction_id' => $merchantTransactionId,
                'order_reference' => $order->reference_no,
                'amount' => $amount->toFloat(),
                'return_url' => url("/api/v1/online-payments/$merchantTransactionId/return"),
                'ip' => $ip,
                'customer' => [
                    'name' => $guest['name'],
                    'phone' => $guest['phone'],
                    'email' => $branch->email ?: config('mail.from.address'),
                    'address' => $branch->address_line1 ?: $branch->name,
                    'city' => $branch->city ?: 'Dhaka',
                    'postcode' => $branch->postal_code ?: '1000',
                ],
            ]);
        } catch (EpsException $exception) {
            $onlinePayment->update([
                'status' => OnlinePaymentStatus::Failed,
                'failure_reason' => 'initialization_failed',
            ]);

            throw $exception;
        }

        $onlinePayment->update($checkout);

        return $onlinePayment;
    }

    /** {@inheritDoc} */
    public function sync(OnlinePayment $onlinePayment, bool $finalizeFailure = false): OnlinePayment
    {
        $lock = Cache::store(config('cache.shared'))->lock("online_payment_sync:$onlinePayment->id", 90);

        // Another request is already checking this checkout; report the state it has reached.
        if (! $lock->get()) {
            return $onlinePayment->refresh();
        }

        try {
            $onlinePayment->refresh();

            if (in_array($onlinePayment->status, [
                OnlinePaymentStatus::Initiated,
                OnlinePaymentStatus::Failed,
                OnlinePaymentStatus::Cancelled,
            ])) {
                $this->checkGateway($onlinePayment, $finalizeFailure);
            }

            if ($onlinePayment->status === OnlinePaymentStatus::Settling) {
                $this->recoverInterruptedSettlement($onlinePayment);
            }

            if ($onlinePayment->status === OnlinePaymentStatus::Paid) {
                $this->settle($onlinePayment);
            }

            return $onlinePayment->refresh();
        } finally {
            $lock->release();
        }
    }

    /**
     * Copy the gateway's answer. Only an exact match of transaction and amount confirms money.
     */
    private function checkGateway(OnlinePayment $onlinePayment, bool $finalizeFailure): void
    {
        $onlinePayment->update(['last_checked_at' => now()]);

        try {
            $answer = $this->gateway->verify(
                $onlinePayment->environment,
                $onlinePayment->merchant_transaction_id,
            );
        } catch (EpsException $exception) {
            Log::warning('Online payment verification failed.', [
                'online_payment_id' => $onlinePayment->id,
                'reason' => $exception->getMessage(),
            ]);

            return;
        }

        if ($answer['status'] === 'success') {
            $isExact = $answer['merchant_transaction_id'] === $onlinePayment->merchant_transaction_id
                && $this->amountMatches($answer['amount'], $onlinePayment->amount);

            $onlinePayment->update([
                'status' => $isExact ? OnlinePaymentStatus::Paid : OnlinePaymentStatus::NeedsReview,
                'failure_reason' => $isExact ? null : 'gateway_mismatch',
                'gateway_transaction_id' => $answer['gateway_transaction_id'] ?: $onlinePayment->gateway_transaction_id,
                'financial_entity' => $answer['financial_entity'],
                'verified_at' => now(),
            ]);

            return;
        }

        if ($onlinePayment->status !== OnlinePaymentStatus::Initiated) {
            return;
        }

        $isExpired = $onlinePayment->created_at->lte(now()->subMinutes(self::EXPIRE_MINUTES));

        // EPS may report an unopened checkout as failed, so its answer is final only once the guest is back.
        if ($finalizeFailure || $isExpired) {
            $isCancelled = str_starts_with($answer['status'], 'cancel');
            $isFailed = str_starts_with($answer['status'], 'fail');

            if ($isCancelled || $isFailed || $isExpired) {
                $onlinePayment->update([
                    'status' => $isCancelled ? OnlinePaymentStatus::Cancelled : OnlinePaymentStatus::Failed,
                    'failure_reason' => $isCancelled || $isFailed ? 'gateway_'.$answer['status'] : 'expired',
                ]);
            }
        }
    }

    /**
     * Compare gateway and recorded amounts exactly.
     */
    private function amountMatches(?string $answered, string $expected): bool
    {
        try {
            return filled($answered) && BigDecimal::of($answered)->isEqualTo($expected);
        } catch (MathException) {
            return false;
        }
    }

    /**
     * Decide whether a crashed worker had already posted the money before it stopped.
     */
    private function recoverInterruptedSettlement(OnlinePayment $onlinePayment): void
    {
        if ($onlinePayment->updated_at->gt(now()->subMinutes(self::SETTLING_TIMEOUT_MINUTES))) {
            return;
        }

        $payment = $this->postedPayment($onlinePayment);

        if ($payment) {
            $this->markSettled($onlinePayment, $payment);

            return;
        }

        $onlinePayment->update(['status' => OnlinePaymentStatus::Paid]);
    }

    /**
     * Post confirmed money to the order through the same service the cashier uses.
     *
     * The conditional claim, not the cache lock, is what prevents a second posting. No outer
     * transaction is opened because OrderWriteLock must take its locks before its first read.
     */
    private function settle(OnlinePayment $onlinePayment): void
    {
        $order = Order::query()->withOutGlobalBranchPermission()->find($onlinePayment->order_id);
        $reason = $this->blockingReason($order, $onlinePayment);

        if ($reason) {
            $this->markForReview($onlinePayment, $reason);

            return;
        }

        $session = $this->openSession($order);

        // The money is safe at the gateway; it is posted when the next register session opens.
        if (! $session) {
            $onlinePayment->update(['failure_reason' => 'no_open_pos_session']);

            return;
        }

        $claimed = $this->query()
            ->whereKey($onlinePayment->id)
            ->where('status', OnlinePaymentStatus::Paid)
            ->update(['status' => OnlinePaymentStatus::Settling, 'updated_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        try {
            $this->orderPaymentService->storePayment($order->id, [
                'session_id' => $session->id,
                'payment_mode' => PaymentMode::Partial->value,
                'payments' => [[
                    'method' => $this->paymentMethod($onlinePayment->financial_entity)->value,
                    'amount' => (string) $onlinePayment->amount,
                    'transaction_id' => $onlinePayment->merchant_transaction_id,
                ]],
            ]);
        } catch (Throwable $exception) {
            $this->handleRejectedPosting($onlinePayment, $exception);

            return;
        }

        $this->markSettled($onlinePayment, $this->postedPayment($onlinePayment));
    }

    /**
     * Explain why confirmed money must not be posted automatically.
     */
    private function blockingReason(?Order $order, OnlinePayment $onlinePayment): ?string
    {
        if (! $order) {
            return 'order_missing';
        }

        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Refunded, OrderStatus::Merged])) {
            return 'order_closed';
        }

        if (is_null($order->table_merge_id) && $this->dueAmount($order)->isLessThan($onlinePayment->amount)) {
            return 'amount_exceeds_due';
        }

        return null;
    }

    /**
     * Keep a temporary conflict retryable and hand a refused posting to staff.
     */
    private function handleRejectedPosting(OnlinePayment $onlinePayment, Throwable $exception): void
    {
        // A listener may fail after the payment transaction committed; never offer that money for posting again.
        $payment = $this->postedPayment($onlinePayment);

        if ($payment) {
            report($exception);
            $this->markSettled($onlinePayment, $payment);

            return;
        }

        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() !== 409) {
            $this->markForReview($onlinePayment, 'posting_refused');

            return;
        }

        report($exception);
        $onlinePayment->update(['status' => OnlinePaymentStatus::Paid]);
    }

    /**
     * Find the order payment already created from this checkout.
     */
    private function postedPayment(OnlinePayment $onlinePayment): ?Payment
    {
        return Payment::query()
            ->withOutGlobalBranchPermission()
            ->withTrashed()
            ->where('transaction_id', $onlinePayment->merchant_transaction_id)
            ->orderBy('id')
            ->first();
    }

    private function markSettled(OnlinePayment $onlinePayment, ?Payment $payment): void
    {
        $onlinePayment->update([
            'status' => OnlinePaymentStatus::Settled,
            'payment_id' => $payment?->id,
            'failure_reason' => null,
            'settled_at' => now(),
        ]);
    }

    private function markForReview(OnlinePayment $onlinePayment, string $reason): void
    {
        $onlinePayment->update([
            'status' => OnlinePaymentStatus::NeedsReview,
            'failure_reason' => $reason,
        ]);

        Log::error('Confirmed online payment needs staff review.', [
            'online_payment_id' => $onlinePayment->id,
            'order_id' => $onlinePayment->order_id,
            'reason' => $reason,
        ]);
    }

    /**
     * Prefer the order's own register session, then the branch's latest open one.
     */
    private function openSession(Order $order): ?PosSession
    {
        $sessions = PosSession::query()
            ->withOutGlobalBranchPermission()
            ->whereBranch($order->branch_id)
            ->where('status', PosSessionStatus::Open)
            ->latest('opened_at')
            ->get();

        return $sessions->firstWhere('id', $order->pos_session_id) ?? $sessions->first();
    }

    /**
     * Map the wallet or bank reported by EPS to an existing tender so session reports keep working.
     */
    private function paymentMethod(?string $financialEntity): PaymentMethod
    {
        return Str::contains((string) $financialEntity, ['visa', 'master', 'amex', 'american', 'card'], true)
            ? PaymentMethod::Card
            : PaymentMethod::MobileWallet;
    }

    /**
     * Get the order's due amount in the currency's own precision.
     */
    private function dueAmount(Order $order): BigDecimal
    {
        return BigDecimal::of((string) $order->due_amount->amount())
            ->toScale(Currency::subunit($order->currency), RoundingMode::HALF_UP);
    }

    /** {@inheritDoc} */
    public function syncStale(int $limit = 20, ?int $branchId = null): int
    {
        // Runs even when the gateway is switched off: money already on its way must still arrive.
        $onlinePayments = $this->query()
            ->when($branchId, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->where(fn (Builder $query) => $query
                ->whereIn('status', [
                    OnlinePaymentStatus::Initiated,
                    OnlinePaymentStatus::Paid,
                    OnlinePaymentStatus::Settling,
                ])
                ->orWhere(fn (Builder $query) => $query
                    ->whereIn('status', [OnlinePaymentStatus::Failed, OnlinePaymentStatus::Cancelled])
                    ->whereNotNull('redirect_url')
                    ->where('created_at', '>', now()->subHours(self::RECHECK_CLOSED_HOURS))))
            ->where(fn (Builder $query) => $query
                ->whereNull('last_checked_at')
                ->orWhere('last_checked_at', '<', now()->subMinute()))
            ->where('created_at', '<', now()->subMinute())
            ->orderBy('last_checked_at')
            ->limit($limit)
            ->get();

        $onlinePayments->each(function (OnlinePayment $onlinePayment): void {
            // Confirmed money skips the gateway check, so rotate it here to keep the queue fair.
            $onlinePayment->update(['last_checked_at' => now()]);
            $this->sync($onlinePayment);
        });

        return $onlinePayments->count();
    }

    /** {@inheritDoc} */
    public function feed(int $branchId): array
    {
        $query = fn () => OnlinePayment::query()
            ->with(['order:id,reference_no,order_number,table_id,branch_id', 'order.table:id,name'])
            ->where('branch_id', $branchId)
            ->oldest('id')
            ->limit(10);

        return [
            'receipts' => $query()
                ->where('status', OnlinePaymentStatus::Settled)
                ->whereNull('receipt_claimed_at')
                ->where('settled_at', '>', now()->subHours(12))
                ->get(),
            'reviews' => $query()
                ->whereNull('acknowledged_at')
                ->where(fn (Builder $query) => $query
                    ->where('status', OnlinePaymentStatus::NeedsReview)
                    ->orWhere(fn (Builder $query) => $query
                        ->where('status', OnlinePaymentStatus::Paid)
                        ->where('verified_at', '<', now()->subMinutes(2))))
                ->get(),
        ];
    }

    /** {@inheritDoc} */
    public function claimReceipt(int $id): bool
    {
        // The authenticated branch scope applies here, unlike in the guest and background flows.
        return OnlinePayment::query()
            ->whereKey($id)
            ->where('status', OnlinePaymentStatus::Settled)
            ->whereNull('receipt_claimed_at')
            ->update(['receipt_claimed_at' => now()]) === 1;
    }

    /** {@inheritDoc} */
    public function acknowledge(int $id): void
    {
        OnlinePayment::query()
            ->where('status', OnlinePaymentStatus::NeedsReview)
            ->findOrFail($id)
            ->update(['acknowledged_at' => now(), 'acknowledged_by' => auth()->id()]);
    }

    /**
     * Query across branches for guest and background work, where no user limits the branch.
     */
    private function query(): Builder
    {
        return OnlinePayment::query()->withOutGlobalBranchPermission();
    }
}
