<?php

namespace Modules\Service\tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Notification\Database\Seeders\NotificationDatabaseSeeder;
use Modules\Notification\Models\NotificationWorkflow;
use Modules\Service\Services\ServiceRegistry\ServiceRegistryServiceInterface;
use Modules\User\Enums\DefaultRole;
use Modules\User\Models\Role;
use Tests\TestCase;

class ServiceNotificationWorkflowSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabling_in_app_notification_service_syncs_workflow_channels(): void
    {
        foreach ([DefaultRole::Customer, DefaultRole::Admin, DefaultRole::Staff] as $role) {
            Role::query()->firstOrCreate([
                'name' => $role->value,
                'guard_name' => 'api',
            ], [
                'display_name' => $role->name,
                'built_in' => true,
            ]);
        }

        $this->seed(NotificationDatabaseSeeder::class);

        $workflowBefore = NotificationWorkflow::query()
            ->where('key', 'account_created')
            ->firstOrFail();
        $this->assertSame([], $workflowBefore->channels);

        app(ServiceRegistryServiceInterface::class)->update('notifications', 'in_app', [
            'enabled' => true,
        ]);

        $workflowAfter = NotificationWorkflow::query()
            ->where('key', 'account_created')
            ->firstOrFail();
        $this->assertArrayHasKey('in_app', $workflowAfter->channels);
        $this->assertTrue($workflowAfter->channels['in_app'][DefaultRole::Customer->value] ?? false);
    }
}
