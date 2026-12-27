<?php

namespace Modules\Payment\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Payment\Console\SyncOnlinePaymentsCommand;

class PaymentServiceProvider extends ServiceProvider
{
    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncOnlinePaymentsCommand::class]);
        }

        $this->app->booted(function ($app) {
            $app[Schedule::class]->command(SyncOnlinePaymentsCommand::class)
                ->everyMinute()
                ->onOneServer()
                ->withoutOverlapping(5);
        });
    }
}
