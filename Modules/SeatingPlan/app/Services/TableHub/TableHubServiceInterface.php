<?php

namespace Modules\SeatingPlan\Services\TableHub;

use Modules\SeatingPlan\Exceptions\TableQrOrderException;

interface TableHubServiceInterface
{
    /**
     * Get everything the landing page of a table QR code shows.
     *
     * @return array<string, mixed>
     *
     * @throws TableQrOrderException
     */
    public function hub(string $uuid, ?string $token, ?string $merchantTransactionId = null): array;

    /**
     * Start an online payment for the table's active bill.
     *
     * @param  array{name?: string|null, phone: string}  $guest
     * @return array{redirect_url: string|null, payment: array<string, mixed>}
     *
     * @throws TableQrOrderException
     */
    public function pay(string $uuid, ?string $token, array $guest, ?string $ip): array;
}
