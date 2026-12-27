<?php

namespace Modules\SeatingPlan\Services\WifiPortal;

use Modules\SeatingPlan\Exceptions\TableQrOrderException;

interface WifiPortalServiceInterface
{
    /**
     * Get the times a guest may choose and what this device may do now.
     *
     * @return array<string, mixed>
     */
    public function status(string $mac): array;

    /**
     * Give the device one of the offered times.
     *
     * @return array<string, mixed>
     *
     * @throws TableQrOrderException
     */
    public function grant(string $mac, int $minutes): array;

    /**
     * Get the changes the router has not confirmed, one comma-separated line each.
     */
    public function pendingForRouter(): string;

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
     * @return array{script: string, router_online: bool, active_devices: int}
     */
    public function setup(): array;

    /**
     * Get the page the router shows to devices without access.
     */
    public function routerLoginPage(): string;
}
