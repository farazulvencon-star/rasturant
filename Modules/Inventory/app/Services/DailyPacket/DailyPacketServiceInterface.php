<?php

namespace Modules\Inventory\Services\DailyPacket;

interface DailyPacketServiceInterface
{
    /**
     * Get the daily packet tracking sheet for a branch and date.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function sheet(array $filters = []): array;

    /**
     * Save daily packet brought-in / waste / unit-cost quantities for a branch and date.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function saveBatch(array $payload): array;
}
