<?php

namespace Modules\SeatingPlan\Services\WifiPortal;

use Modules\SeatingPlan\Exceptions\TableQrOrderException;

interface WifiPortalServiceInterface
{
    /**
     * Get the times a guest may choose and what this device may do now.
     *
     * @param  string|null  $spot  The router's name for the scanned card's network.
     * @return array<string, mixed>
     */
    public function status(string $mac, ?string $spot = null): array;

    /**
     * Give the device one of the offered times.
     *
     * @return array<string, mixed>
     *
     * @throws TableQrOrderException
     */
    public function grant(string $mac, int $minutes, ?string $spot = null): array;

    /**
     * Get the changes the router has not confirmed, one comma-separated line each.
     *
     * @param  int  $slots  How many table networks the router has prepared.
     */
    public function pendingForRouter(int $slots = 0): string;

    /**
     * Record the changes the router confirmed.
     *
     * @param  list<int>  $added
     * @param  list<int>  $removed
     */
    public function acknowledge(array $added, array $removed): void;

    /**
     * Determine whether the caller holds the router's secret.
     */
    public function isRouter(?string $key): bool;

    /**
     * Get the MikroTik setup script and the router's connection state for staff.
     *
     * @return array{script: string, filename: string, router_online: bool, active_devices: int}
     */
    public function setup(): array;

    /**
     * Get the page the router shows to devices without access.
     */
    public function routerLoginPage(): string;
}
