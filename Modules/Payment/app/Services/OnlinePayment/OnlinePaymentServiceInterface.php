<?php

namespace Modules\Payment\Services\OnlinePayment;

use Illuminate\Support\Collection;
use Modules\Order\Models\Order;
use Modules\Payment\Models\OnlinePayment;
use Modules\Payment\Services\Eps\EpsException;

interface OnlinePaymentServiceInterface
{
    /**
     * Determine whether guests can pay orders of the given currency online.
     */
    public function isAvailable(string $currency): bool;

    /**
     * Determine whether new payments use test money.
     */
    public function isTestMode(): bool;

    /**
     * Start, or resume, the gateway checkout for the order's complete due amount.
     *
     * @param  array{name: string, phone: string}  $guest
     *
     * @throws EpsException
     */
    public function start(Order $order, array $guest, ?string $ip): OnlinePayment;

    /**
     * Refresh one checkout from the gateway and post confirmed money to its order.
     *
     * @param  bool  $finalizeFailure  Accept a failed or cancelled answer as the outcome of this checkout.
     */
    public function sync(OnlinePayment $onlinePayment, bool $finalizeFailure = false): OnlinePayment;

    /**
     * Recheck checkouts whose browser never returned or whose posting was interrupted.
     */
    public function syncStale(int $limit = 20, ?int $branchId = null): int;

    /**
     * Get settled checkouts awaiting a receipt and confirmed money awaiting staff.
     *
     * @return array{receipts: Collection<int, OnlinePayment>, reviews: Collection<int, OnlinePayment>}
     */
    public function feed(int $branchId): array;

    /**
     * Reserve the receipt so only one register prints it.
     */
    public function claimReceipt(int $id): bool;

    /**
     * Record that a staff member handled a checkout that needed review.
     */
    public function acknowledge(int $id): void;
}
