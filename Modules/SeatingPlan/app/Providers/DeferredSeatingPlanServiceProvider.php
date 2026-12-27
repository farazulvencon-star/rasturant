<?php

namespace Modules\SeatingPlan\Providers;

use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;
use Modules\SeatingPlan\Services\Floor\FloorService;
use Modules\SeatingPlan\Services\Floor\FloorServiceInterface;
use Modules\SeatingPlan\Services\SeatingPlanNotification\SeatingPlanNotificationService;
use Modules\SeatingPlan\Services\SeatingPlanNotification\SeatingPlanNotificationServiceInterface;
use Modules\SeatingPlan\Services\Table\TableService;
use Modules\SeatingPlan\Services\Table\TableServiceInterface;
use Modules\SeatingPlan\Services\TableHub\TableHubService;
use Modules\SeatingPlan\Services\TableHub\TableHubServiceInterface;
use Modules\SeatingPlan\Services\TableMerge\TableMergeService;
use Modules\SeatingPlan\Services\TableMerge\TableMergeServiceInterface;
use Modules\SeatingPlan\Services\TableQrOrder\TableQrOrderService;
use Modules\SeatingPlan\Services\TableQrOrder\TableQrOrderServiceInterface;
use Modules\SeatingPlan\Services\TableViewer\TableViewerService;
use Modules\SeatingPlan\Services\TableViewer\TableViewerServiceInterface;
use Modules\SeatingPlan\Services\WifiPortal\WifiPortalService;
use Modules\SeatingPlan\Services\WifiPortal\WifiPortalServiceInterface;
use Modules\SeatingPlan\Services\Zone\ZoneService;
use Modules\SeatingPlan\Services\Zone\ZoneServiceInterface;

class DeferredSeatingPlanServiceProvider extends ServiceProvider implements DeferrableProvider
{
    /**
     * Boot the application events.
     */
    public function register(): void
    {
        $this->app->singleton(
            abstract: FloorServiceInterface::class,
            concrete: fn ($app) => $app->make(FloorService::class)
        );

        $this->app->singleton(
            abstract: ZoneServiceInterface::class,
            concrete: fn ($app) => $app->make(ZoneService::class)
        );

        $this->app->singleton(
            abstract: TableServiceInterface::class,
            concrete: fn ($app) => $app->make(TableService::class)
        );

        $this->app->singleton(
            abstract: TableViewerServiceInterface::class,
            concrete: fn ($app) => $app->make(TableViewerService::class)
        );
        $this->app->singleton(
            abstract: TableQrOrderServiceInterface::class,
            concrete: fn ($app) => $app->make(TableQrOrderService::class)
        );
        $this->app->singleton(
            abstract: TableMergeServiceInterface::class,
            concrete: fn ($app) => $app->make(TableMergeService::class)
        );

        $this->app->singleton(
            abstract: WifiPortalServiceInterface::class,
            concrete: fn ($app) => $app->make(WifiPortalService::class)
        );

        $this->app->singleton(
            abstract: TableHubServiceInterface::class,
            concrete: fn ($app) => $app->make(TableHubService::class)
        );

        $this->app->singleton(
            abstract: SeatingPlanNotificationServiceInterface::class,
            concrete: fn ($app) => $app->make(SeatingPlanNotificationService::class)
        );
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            FloorServiceInterface::class,
            ZoneServiceInterface::class,
            TableServiceInterface::class,
            TableViewerServiceInterface::class,
            TableQrOrderServiceInterface::class,
            TableMergeServiceInterface::class,
            TableHubServiceInterface::class,
            WifiPortalServiceInterface::class,
            SeatingPlanNotificationServiceInterface::class,
        ];
    }
}
