<?php

namespace Modules\Order\tests\Feature;

use Illuminate\Support\Facades\Notification;
use Modules\Branch\Models\Branch;
use Modules\Inventory\Enums\InventoryStockSyncStatus;
use Modules\Inventory\Models\Ingredient;
use Modules\Inventory\Models\InventoryStockSyncJob;
use Modules\Inventory\Models\Unit;
use Modules\Menu\Models\Menu;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Models\Order;
use Modules\Order\Services\OrderPayment\OrderPaymentServiceInterface;
use Modules\Pos\Models\PosRegister;
use Modules\Pos\Models\PosSession;
use Modules\Product\Enums\ProductInventoryConsumptionMode;
use Modules\Product\Models\Product;
use Modules\SeatingPlan\Enums\TableStatus;
use Modules\SeatingPlan\Models\Floor;
use Modules\SeatingPlan\Models\Table;
use Modules\SeatingPlan\Models\Zone;
use Modules\User\Enums\DefaultRole;
use Tests\NotificationWorkflowTestCase;

class DineInInstantPayTest extends NotificationWorkflowTestCase
{
    public function test_paying_confirmed_dine_in_order_completes_order_frees_table_and_uses_ingredient_cost_fallback(): void
    {
        Notification::fake();

        $branch = Branch::factory()->create([
            'currency' => 'BDT',
            'is_active' => true,
            'order_types' => ['dine_in'],
            'payment_methods' => ['cash'],
        ]);
        $user = $this->createUserWithRole(DefaultRole::Admin->value, ['branch_id' => null]);
        $this->actingAs($user);

        $unit = Unit::query()->create([
            'name' => ['en' => 'Pack', 'ar' => 'علبة'],
            'symbol' => ['en' => 'pack', 'ar' => 'ع'],
            'type' => 'count',
        ]);
        $ingredient = Ingredient::query()->create([
            'branch_id' => $branch->id,
            'name' => ['en' => 'Kacchi Pack'],
            'unit_id' => $unit->id,
            'cost_per_unit' => 180,
            'alert_quantity' => 5,
            'current_stock' => 0,
        ]);

        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $product = Product::factory()->create([
            'menu_id' => $menu->id,
            'name' => ['en' => 'Kacchi Biriyani'],
            'price' => 300,
            'inventory_consumption_mode' => ProductInventoryConsumptionMode::ProductionOutput,
            'produced_ingredient_id' => $ingredient->id,
            'produced_ingredient_quantity' => 1,
            'is_active' => true,
        ]);

        $floor = Floor::factory()->create(['branch_id' => $branch->id, 'name' => ['en' => 'Main Floor'], 'is_active' => true]);
        $zone = Zone::factory()->create(['branch_id' => $branch->id, 'floor_id' => $floor->id, 'name' => ['en' => 'Hall'], 'is_active' => true]);
        $table = Table::factory()->create([
            'branch_id' => $branch->id,
            'floor_id' => $floor->id,
            'zone_id' => $zone->id,
            'name' => ['en' => 'Table 1'],
            'status' => TableStatus::Occupied,
        ]);

        $register = PosRegister::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $session = PosSession::factory()->create([
            'branch_id' => $branch->id,
            'pos_register_id' => $register->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
        ]);

        $order = Order::query()->create([
            'branch_id' => $branch->id,
            'table_id' => $table->id,
            'pos_register_id' => $register->id,
            'pos_session_id' => $session->id,
            'status' => OrderStatus::Confirmed,
            'type' => OrderType::DineIn,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'currency' => 'BDT',
            'currency_rate' => 1,
            'subtotal' => 300,
            'total' => 300,
            'due_amount' => 300,
            'guest_count' => 1,
            'order_date' => now()->toDateString(),
        ]);
        $order->products()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 300,
            'subtotal' => 300,
            'total' => 300,
            'cost_price' => 180,
            'tax_total' => 0,
            'currency' => 'BDT',
            'currency_rate' => 1,
        ]);

        app(OrderPaymentServiceInterface::class)->storePayment($order->reference_no, [
            'session_id' => $session->id,
            'payment_mode' => 'full',
            'customer_given_amount' => 500,
            'change_return' => 200,
            'payments' => [['method' => 'cash', 'amount' => 300]],
        ]);

        $order->refresh();
        $table->refresh();
        $savedPayment = $order->payments()->firstOrFail();

        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertEquals(0, $order->due_amount->amount());
        $this->assertEquals(500, (float) $savedPayment->customer_given_amount);
        $this->assertEquals(200, (float) $savedPayment->change_return);
        $this->assertSame(TableStatus::Available, $table->status);
    }

    public function test_sync_queue_inventory_cost_error_does_not_fail_committed_payment(): void
    {
        Notification::fake();

        $branch = Branch::factory()->create([
            'currency' => 'BDT',
            'is_active' => true,
            'order_types' => ['dine_in'],
            'payment_methods' => ['cash'],
        ]);
        $user = $this->createUserWithRole(DefaultRole::Admin->value, ['branch_id' => null]);
        $this->actingAs($user);

        $unit = Unit::query()->create([
            'name' => ['en' => 'Pack', 'ar' => 'علبة'],
            'symbol' => ['en' => 'pack', 'ar' => 'ع'],
            'type' => 'count',
        ]);
        $ingredient = Ingredient::query()->create([
            'branch_id' => $branch->id,
            'name' => ['en' => 'Zero Cost Item'],
            'unit_id' => $unit->id,
            'cost_per_unit' => 0,
            'alert_quantity' => 5,
            'current_stock' => 0,
        ]);

        $menu = Menu::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $product = Product::factory()->create([
            'menu_id' => $menu->id,
            'name' => ['en' => 'Test Biryani'],
            'price' => 250,
            'inventory_consumption_mode' => ProductInventoryConsumptionMode::ProductionOutput,
            'produced_ingredient_id' => $ingredient->id,
            'produced_ingredient_quantity' => 1,
            'is_active' => true,
        ]);

        $register = PosRegister::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $session = PosSession::factory()->create([
            'branch_id' => $branch->id,
            'pos_register_id' => $register->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
        ]);

        $order = Order::query()->create([
            'branch_id' => $branch->id,
            'pos_register_id' => $register->id,
            'pos_session_id' => $session->id,
            'status' => OrderStatus::Confirmed,
            'type' => OrderType::DineIn,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'currency' => 'BDT',
            'currency_rate' => 1,
            'subtotal' => 250,
            'total' => 250,
            'due_amount' => 250,
            'guest_count' => 1,
            'order_date' => now()->toDateString(),
        ]);
        $order->products()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 250,
            'subtotal' => 250,
            'total' => 250,
            'cost_price' => 0,
            'tax_total' => 0,
            'currency' => 'BDT',
            'currency_rate' => 1,
        ]);

        app(OrderPaymentServiceInterface::class)->storePayment($order->reference_no, [
            'session_id' => $session->id,
            'payment_mode' => 'full',
            'payments' => [['method' => 'cash', 'amount' => 250]],
        ]);

        $order->refresh();
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Completed, $order->status);

        $syncJob = InventoryStockSyncJob::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame(InventoryStockSyncStatus::Failed, $syncJob->status);
    }
}
