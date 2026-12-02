<?php

namespace Modules\Pos\Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Branch\Models\Branch;
use Modules\Menu\Models\Menu;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Models\Order;
use Modules\Pos\Models\PosRegister;
use Modules\Pos\Models\PosSession;
use Modules\Product\Models\Product;
use Modules\SeatingPlan\Enums\TableStatus;
use Modules\SeatingPlan\Models\Floor;
use Modules\SeatingPlan\Models\Table;
use Modules\SeatingPlan\Models\Zone;
use Modules\User\Enums\DefaultRole;
use Modules\User\Models\Permission;
use Tests\NotificationWorkflowTestCase;

class PosOfflineSyncTest extends NotificationWorkflowTestCase
{
    public function test_sync_offline_orders_is_idempotent_and_handles_table_reuse(): void
    {
        app()->setLocale('en');
        Notification::fake();

        $branch = Branch::factory()->create([
            'currency' => 'BDT',
            'is_active' => true,
            'order_types' => ['dine_in', 'takeaway'],
            'payment_methods' => ['cash'],
        ]);

        $user = $this->createUserWithRole(DefaultRole::Admin->value, ['branch_id' => null]);
        foreach (['admin.pos.index', 'admin.orders.create', 'admin.orders.receive_payment'] as $perm) {
            Permission::findOrCreate($perm, 'api');
        }
        $user->givePermissionTo(['admin.pos.index', 'admin.orders.create', 'admin.orders.receive_payment']);
        $this->actingAs($user);

        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $register = PosRegister::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $session = PosSession::factory()->create([
            'branch_id' => $branch->id,
            'pos_register_id' => $register->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
        ]);

        $floor = Floor::factory()->create(['branch_id' => $branch->id, 'name' => ['en' => 'Main Floor'], 'is_active' => true]);
        $zone = Zone::factory()->create(['branch_id' => $branch->id, 'floor_id' => $floor->id, 'name' => ['en' => 'Dining Hall'], 'is_active' => true]);
        $table = Table::factory()->create([
            'branch_id' => $branch->id,
            'floor_id' => $floor->id,
            'zone_id' => $zone->id,
            'name' => ['en' => 'Table 1'],
            'status' => TableStatus::Available,
            'is_active' => true,
        ]);

        $kacchi = Product::factory()->create([
            'menu_id' => $menu->id,
            'name' => ['en' => 'Kacchi Biriyani'],
            'price' => 300,
            'special_price' => null,
            'is_active' => true,
        ]);

        $uuid1 = (string) Str::uuid();
        $uuid2 = (string) Str::uuid();
        $uuid3 = (string) Str::uuid();

        $payload = [
            'orders' => [
                [
                    'offline_uuid' => $uuid1,
                    'branch_id' => $branch->id,
                    'menu_id' => $menu->id,
                    'register_id' => $register->id,
                    'session_id' => $session->id,
                    'type' => 'dine_in',
                    'submit_action' => 'send_to_kitchen',
                    'status' => 'completed',
                    'table_id' => $table->id,
                    'release_table' => true,
                    'items' => [
                        ['line_id' => 'line-1', 'product_id' => $kacchi->id, 'qty' => 2, 'options' => []],
                    ],
                    'payment_mode' => 'full',
                    'payments' => [
                        ['method' => 'cash', 'amount' => 600],
                    ],
                ],
                [
                    'offline_uuid' => $uuid2,
                    'branch_id' => $branch->id,
                    'menu_id' => $menu->id,
                    'register_id' => $register->id,
                    'session_id' => $session->id,
                    'type' => 'dine_in',
                    'submit_action' => 'send_to_kitchen',
                    'status' => 'confirmed',
                    'table_id' => $table->id,
                    'release_table' => false,
                    'items' => [
                        ['line_id' => 'line-2', 'product_id' => $kacchi->id, 'qty' => 1, 'options' => []],
                    ],
                    'payments' => [],
                ],
                [
                    'offline_uuid' => $uuid3,
                    'branch_id' => $branch->id,
                    'menu_id' => $menu->id,
                    'register_id' => $register->id,
                    'session_id' => $session->id,
                    'type' => 'takeaway',
                    'submit_action' => 'send_to_kitchen',
                    'status' => 'completed',
                    'items' => [
                        ['line_id' => 'line-3', 'product_id' => $kacchi->id, 'qty' => 3, 'options' => []],
                    ],
                    'payment_mode' => 'full',
                    'payments' => [
                        ['method' => 'cash', 'amount' => 900],
                    ],
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/pos/sync-offline', $payload)->assertOk();

        $this->assertSame(3, $response->json('body.orders_transferred'));
        $this->assertSame(0, $response->json('body.orders_skipped'));
        $this->assertSame(2, $response->json('body.payments_transferred'));
        $this->assertEqualsWithDelta(1800, $response->json('body.total_amount'), 0.01);
        $this->assertEqualsWithDelta(1500, $response->json('body.paid_amount'), 0.01);
        $this->assertCount(3, $response->json('body.synced_uuids'));
        $this->assertCount(0, $response->json('body.failed'));

        $this->assertDatabaseCount('orders', 3);
        $this->assertDatabaseCount('pos_offline_sync_logs', 3);

        $orders = Order::query()->orderBy('id')->get();
        $this->assertSame(OrderStatus::Completed, $orders[0]->status);
        $this->assertSame(OrderPaymentStatus::Paid, $orders[0]->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $orders[1]->status);
        $this->assertSame(OrderPaymentStatus::Unpaid, $orders[1]->payment_status);
        $this->assertSame($table->id, $orders[1]->table_id);

        // Idempotent replay with same UUIDs must not duplicate orders
        $replay = $this->postJson('/api/v1/pos/sync-offline', $payload)->assertOk();
        $this->assertSame(0, $replay->json('body.orders_transferred'));
        $this->assertSame(3, $replay->json('body.orders_skipped'));
        $this->assertDatabaseCount('orders', 3);
    }
}
