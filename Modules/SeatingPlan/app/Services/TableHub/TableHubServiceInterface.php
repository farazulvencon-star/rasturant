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
     * Get the printable QR card of every active table the signed-in user can access.
     *
     * @return array{wifi: array{ssid: string, password: string|null, qr: string}|null, tables: list<array{id: int, name: string, branch: string|null, link: string}>}
     */
    public function cards(): array;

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
