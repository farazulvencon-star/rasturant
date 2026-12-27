<?php

namespace Modules\Payment\Console;

use Illuminate\Console\Command;
use Modules\Payment\Services\OnlinePayment\OnlinePaymentServiceInterface;

class SyncOnlinePaymentsCommand extends Command
{
    protected $signature = 'payments:sync-online';

    protected $description = 'Recheck unfinished online payments and post confirmed money to their orders';

    public function handle(OnlinePaymentServiceInterface $service): int
    {
        $this->info($service->syncStale().' online payment(s) checked.');

        return self::SUCCESS;
    }
}
