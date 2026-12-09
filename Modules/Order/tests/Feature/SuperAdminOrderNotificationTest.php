<?php

namespace Modules\Order\tests\Feature;

use Illuminate\Support\Facades\Notification;
use Modules\Branch\Models\Branch;
use Modules\Notification\Database\Seeders\NotificationDatabaseSeeder;
use Modules\Notification\Notifications\RenderedTemplateNotification;
use Modules\Order\Events\OrderCreated;
use Modules\User\Enums\DefaultRole;
use Tests\NotificationWorkflowTestCase;

class SuperAdminOrderNotificationTest extends NotificationWorkflowTestCase
{
    public function test_super_admin_receives_order_notifications_when_admin_is_enabled(): void
    {
        Notification::fake();
        $this->fakeServiceRegistry(['in_app']);
        $this->seed(NotificationDatabaseSeeder::class);

        $branch = Branch::factory()->create(['currency' => 'BDT']);
        $superAdmin = $this->createUserWithRole(DefaultRole::SuperAdmin->value, [
            'branch_id' => null,
            'is_active' => true,
        ]);

        $this->setWorkflowChannels('order_created', [
            'in_app' => [
                DefaultRole::Admin->value => true,
            ],
        ]);

        $order = $this->createOrder($branch, [
            'customer_id' => null,
        ]);

        event(new OrderCreated($order));

        Notification::assertSentTo($superAdmin, RenderedTemplateNotification::class, function (RenderedTemplateNotification $notification, array $channels) use ($superAdmin) {
            $payload = $notification->toDatabase($superAdmin);

            return $channels === ['database']
                && $payload['type'] === 'order'
                && ($payload['translations']['en']['title'] ?? null) !== null;
        });
    }
}
