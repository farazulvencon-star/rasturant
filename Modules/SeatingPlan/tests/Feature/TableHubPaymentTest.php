<?php

namespace Modules\SeatingPlan\tests\Feature;

use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Branch\Models\Branch;
use Modules\Installer\Http\Middleware\CheckInstalled;
use Modules\Installer\Http\Middleware\PrepareInstaller;
use Modules\Order\Enums\OrderPaymentStatus;
use Modules\Order\Enums\OrderSource;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\OrderType;
use Modules\Order\Events\OrderPaid;
use Modules\Order\Models\Order;
use Modules\Payment\Enums\OnlinePaymentStatus;
use Modules\Payment\Enums\PaymentMethod;
use Modules\Payment\Models\OnlinePayment;
use Modules\Payment\Models\Payment;
use Modules\Payment\Services\OnlinePayment\OnlinePaymentServiceInterface;
use Modules\Pos\Enums\PosSessionStatus;
use Modules\Pos\Models\PosRegister;
use Modules\Pos\Models\PosSession;
use Modules\SeatingPlan\Enums\TableShape;
use Modules\SeatingPlan\Enums\TableStatus;
use Modules\SeatingPlan\Models\Table;
use Modules\SeatingPlan\Services\WifiPortal\WifiPortalServiceInterface;
use Modules\User\Models\User;
use Tests\TestCase;

class TableHubPaymentTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{status: string, amount: string|null, entity: string} */
    private array $gateway = ['status' => 'Success', 'amount' => null, 'entity' => 'bKash'];

    public function createApplication()
    {
        putenv('APP_INSTALLED=false');
        $_ENV['APP_INSTALLED'] = 'false';
        $_SERVER['APP_INSTALLED'] = 'false';

        $app = require __DIR__.'/../../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([CheckInstalled::class, PrepareInstaller::class]);

        $this->fakeSettings();
        $this->fakeGateway();
    }

    public function test_hub_shows_wifi_whatsapp_review_and_bill(): void
    {
        [$table, $order] = $this->fixture();

        $this->getJson($this->hubUrl($table))
            ->assertOk()
            ->assertJsonPath('body.wifi.ssid', 'Cafe;5G')
            ->assertJsonPath('body.wifi.timed', false)
            ->assertJsonPath('body.review_url', 'https://g.page/r/test/review')
            ->assertJsonPath('body.bill.due.amount', 500)
            ->assertJsonPath('body.payment_block', null)
            ->assertJson(fn ($json) => $json
                ->where('body.whatsapp_url', fn ($url) => str_starts_with($url, 'https://wa.me/8801712345678?text='))
                ->etc());
    }

    public function test_every_table_gets_its_own_printable_code(): void
    {
        [$first] = $this->fixture();
        $second = $first->replicate(['uuid', 'table_qr_token', 'table_qr_token_regenerated_at']);
        $second->save();
        // A row written without the application still gets its own code.
        DB::table('tables')->where('id', $second->id)->update(['table_qr_token' => null]);

        $this->getJson('/api/v1/tables/qr-cards')->assertUnauthorized();

        $this->withoutMiddleware(Authorize::class);
        $this->actingAs(User::factory()->create(['branch_id' => $first->branch_id]));
        $response = $this->getJson('/api/v1/tables/qr-cards')->assertOk()->assertJsonCount(2, 'body.tables');
        $links = array_column($response->json('body.tables'), 'link');

        $this->assertCount(2, array_unique($links));

        foreach ([$first, $second] as $table) {
            $table->refresh();
            $this->assertContains("/table-order/$table->uuid?token=$table->table_qr_token", $links);
            $this->getJson($this->hubUrl($table))->assertOk()->assertJsonPath('body.table.uuid', $table->uuid);
        }

        // One table's code must not open another table.
        $this->getJson("/api/v1/table-hub/$first->uuid?token=$second->table_qr_token")->assertNotFound();
    }

    public function test_wifi_cards_join_the_network_and_lead_to_their_own_table(): void
    {
        [$first] = $this->fixture();
        $second = $first->replicate(['uuid', 'table_qr_token', 'table_qr_token_regenerated_at', 'wifi_slot']);
        $second->save();
        $this->fakeSettings([
            'table_hub_wifi_portal_enabled' => true,
            'table_hub_qr_mode' => 'wifi',
        ]);
        $this->withoutMiddleware(Authorize::class);
        $this->actingAs(User::factory()->create(['branch_id' => $first->branch_id]));

        $body = $this->getJson('/api/v1/tables/qr-cards')->assertOk()->json('body');
        $codes = array_column($body['tables'], 'wifi_code');
        $this->assertSame('wifi', $body['mode']);
        $this->assertNull($body['wifi']['password']);
        $this->assertCount(2, array_unique($codes));
        $this->assertFalse($body['tables'][0]['router_ready']);

        $script = app(WifiPortalServiceInterface::class)->setup()['script'];
        $this->assertStringNotContainsString('{{', $script);
        $this->assertStringContainsString('ssid="Cafe;5G"', $script);
        preg_match_all('/\{(\d+);"(t\d+-[0-9a-f]{16})";"([0-9a-f]{12})"\}/', $script, $slots, PREG_SET_ORDER);
        $this->assertCount(50, $slots);

        foreach ([$first, $second] as $table) {
            $table->refresh();
            [, $number, $spot, $password] = collect($slots)->firstWhere(1, (string) $table->wifi_slot);
            $this->assertContains("WIFI:T:WPA;S:Cafe\\;5G;P:$password;;", $codes);
            $this->getJson("/api/v1/wifi-portal?mac=AA:BB:CC:00:11:22&spot=$spot")
                ->assertOk()
                ->assertJsonPath('body.table_link', $table->qrLink());
            $this->getJson($this->hubUrl($table))
                ->assertJsonPath('body.wifi.scan_to_join', true)
                ->assertJsonPath('body.wifi.login_url', "http://10.77.$number.1/login");
            $this->getJson('/api/v1/table-hub/code/'.strtolower($table->shortCode()))
                ->assertOk()
                ->assertJsonPath('body.link', $table->qrLink());
        }

        // A name that only looks right must not reveal a table.
        $this->getJson("/api/v1/wifi-portal?mac=AA:BB:CC:00:11:22&spot=t$first->wifi_slot-0000000000000000")
            ->assertOk()
            ->assertJsonPath('body.table_link', null);
        $this->getJson('/api/v1/table-hub/code/000000')->assertNotFound();

        // The router reports its prepared networks, and a deleted table's card opens nothing.
        app(WifiPortalServiceInterface::class)->pendingForRouter(50);
        $this->assertTrue($this->getJson('/api/v1/tables/qr-cards')->json('body.tables.0.router_ready'));
        $slot = $second->wifi_slot;
        $second->delete();
        $third = $first->replicate(['uuid', 'table_qr_token', 'table_qr_token_regenerated_at', 'wifi_slot']);
        $third->save();
        $this->getJson('/api/v1/tables/qr-cards')->assertOk();
        $this->assertNotNull($third->refresh()->wifi_slot);
        $this->assertNotSame($slot, $third->wifi_slot);
    }

    public function test_invalid_token_reveals_nothing(): void
    {
        [$table] = $this->fixture();

        $this->getJson("/api/v1/table-hub/$table->uuid?token=wrong")
            ->assertNotFound()
            ->assertJsonPath('errors.reason', 'qr_token_invalid')
            ->assertJsonMissingPath('body.wifi');
        $this->postJson("/api/v1/table-hub/$table->uuid/pay?token=wrong", ['phone' => '01712345678'])->assertNotFound();
        $this->assertDatabaseCount('online_payments', 0);
    }

    public function test_verified_payment_completes_order_frees_table_and_is_posted_once(): void
    {
        [$table, $order, $session] = $this->fixture();
        $payment = $this->startPayment($table);

        $this->get("/api/v1/online-payments/$payment->merchant_transaction_id/return/success")
            ->assertRedirect("/table-order/$table->uuid?token=$table->table_qr_token&payment=$payment->merchant_transaction_id");
        $this->get("/api/v1/online-payments/$payment->merchant_transaction_id/return/success")->assertRedirect();
        app(OnlinePaymentServiceInterface::class)->sync($payment);

        $order->refresh();
        $this->assertSame(OnlinePaymentStatus::Settled, $payment->fresh()->status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame(TableStatus::Available, $table->fresh()->status);
        $this->assertSame(1, Payment::query()->count());

        $posted = Payment::query()->first();
        $this->assertSame(PaymentMethod::MobileWallet, $posted->method);
        $this->assertSame($session->id, $posted->pos_session_id);
        $this->assertSame($payment->merchant_transaction_id, $posted->transaction_id);
        $this->assertEquals(500, $posted->amount->amount());
        $this->assertNull($posted->cashier_id);

        $this->getJson($this->hubUrl($table)."&payment=$payment->merchant_transaction_id")
            ->assertOk()
            ->assertJsonPath('body.payment.status', 'paid')
            ->assertJsonPath('body.bill', null);
    }

    public function test_forged_success_return_does_not_pay_the_order(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $this->gateway['status'] = 'Pending';

        $this->get("/api/v1/online-payments/$payment->merchant_transaction_id/return/success")->assertRedirect();

        $this->assertSame(OnlinePaymentStatus::Initiated, $payment->fresh()->status);
        $this->assertSame(OrderPaymentStatus::Unpaid, $order->fresh()->payment_status);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_gateway_amount_mismatch_needs_review(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $this->gateway['amount'] = '1.00';

        app(OnlinePaymentServiceInterface::class)->sync($payment);

        $this->assertSame(OnlinePaymentStatus::NeedsReview, $payment->fresh()->status);
        $this->assertSame('gateway_mismatch', $payment->fresh()->failure_reason);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_cancelled_checkout_can_be_retried_and_late_success_is_still_accepted(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $this->gateway['status'] = 'Cancelled';
        $this->get("/api/v1/online-payments/$payment->merchant_transaction_id/return/cancel")->assertRedirect();
        $this->assertSame(OnlinePaymentStatus::Cancelled, $payment->fresh()->status);

        $this->travel(2)->minutes();
        $this->gateway['status'] = 'Success';
        $this->artisan('payments:sync-online')->assertSuccessful();

        $this->assertSame(OnlinePaymentStatus::Settled, $payment->fresh()->status);
        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
    }

    public function test_second_guest_resumes_the_same_checkout(): void
    {
        [$table] = $this->fixture();
        $this->gateway['status'] = 'Pending';

        $first = $this->pay($table)->assertOk()->json('body.redirect_url');
        $second = $this->pay($table)->assertOk()->json('body.redirect_url');

        $this->assertSame($first, $second);
        $this->assertDatabaseCount('online_payments', 1);
    }

    public function test_cash_taken_during_checkout_sends_online_money_to_review(): void
    {
        [$table, $order, $session] = $this->fixture();
        $payment = $this->startPayment($table);
        $order->storePayments([['method' => 'card', 'amount' => '500', 'session' => $session]]);

        app(OnlinePaymentServiceInterface::class)->sync($payment);

        $this->assertSame(OnlinePaymentStatus::NeedsReview, $payment->fresh()->status);
        $this->assertSame('amount_exceeds_due', $payment->fresh()->failure_reason);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_items_added_during_checkout_leave_the_remaining_bill_open(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $order->update(['total' => 650, 'subtotal' => 650, 'due_amount' => 650]);

        app(OnlinePaymentServiceInterface::class)->sync($payment);

        $order->refresh();
        $this->assertSame(OnlinePaymentStatus::Settled, $payment->fresh()->status);
        $this->assertSame(OrderPaymentStatus::PartiallyPaid, $order->payment_status);
        $this->assertEquals(150, $order->due_amount->amount());
        $this->assertSame(TableStatus::Occupied, $table->fresh()->status);
    }

    public function test_cancelled_order_is_not_revived_by_money(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $order->update(['status' => OrderStatus::Cancelled]);

        app(OnlinePaymentServiceInterface::class)->sync($payment);

        $this->assertSame('order_closed', $payment->fresh()->failure_reason);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }

    public function test_money_waits_for_an_open_register_session(): void
    {
        [$table, $order, $session] = $this->fixture();
        $payment = $this->startPayment($table);
        $session->update(['status' => PosSessionStatus::Closed]);

        app(OnlinePaymentServiceInterface::class)->sync($payment);
        $this->assertSame(OnlinePaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame('no_open_pos_session', $payment->fresh()->failure_reason);

        $session->update(['status' => PosSessionStatus::Open]);
        app(OnlinePaymentServiceInterface::class)->sync($payment->fresh());
        $this->assertSame(OnlinePaymentStatus::Settled, $payment->fresh()->status);
    }

    public function test_listener_failure_after_posting_does_not_post_twice(): void
    {
        [$table] = $this->fixture();
        $payment = $this->startPayment($table);
        $onlinePayment = OnlinePayment::query()->findOrFail($payment->id);
        // Reproduce a worker that stopped after the order accepted the money.
        app(OnlinePaymentServiceInterface::class)->sync($payment);
        $onlinePayment->update(['status' => OnlinePaymentStatus::Settling]);
        $this->travel(5)->minutes();

        app(OnlinePaymentServiceInterface::class)->sync($onlinePayment);

        $this->assertSame(OnlinePaymentStatus::Settled, $onlinePayment->fresh()->status);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_payment_is_blocked_while_food_is_cooking(): void
    {
        [$table, $order] = $this->fixture('preparing');

        $this->pay($table)->assertConflict()->assertJsonPath('errors.reason', 'payment_after_food_ready');
        $this->fakeSettings(['table_hub_pay_after_ready' => false]);
        $this->pay($table)->assertOk();
    }

    public function test_invalid_phone_and_gateway_failure_are_reported_without_paying(): void
    {
        [$table, $order] = $this->fixture();

        $this->pay($table, '12345')->assertUnprocessable();
        $this->fakeSettings(['eps_enabled' => false]);
        $this->pay($table)->assertConflict()->assertJsonPath('errors.reason', 'online_payment_unavailable');
        $this->assertSame(OrderPaymentStatus::Unpaid, $order->fresh()->payment_status);
    }

    public function test_receipt_is_claimed_by_one_register_and_feed_requires_login(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $service = app(OnlinePaymentServiceInterface::class);
        $service->sync($payment);

        $this->getJson('/api/v1/online-payments/feed')->assertUnauthorized();
        $this->assertCount(1, $service->feed($order->branch_id)['receipts']);
        $this->assertTrue($service->claimReceipt($payment->id));
        $this->assertFalse($service->claimReceipt($payment->id));
        $this->assertCount(0, $service->feed($order->branch_id)['receipts']);
    }

    public function test_requests_are_signed_and_carry_the_server_amount(): void
    {
        [$table] = $this->fixture();
        $this->pay($table)->assertOk();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Auth/GetToken')
            && $request->header('x-hash')[0] === base64_encode(hash_hmac('sha512', 'user', 'key', true)));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/InitializeEPS')
            && $request['totalAmount'] == 500
            && $request->header('x-hash')[0] === base64_encode(hash_hmac('sha512', $request['merchantTransactionId'], 'key', true)));
    }

    public function test_identifiers_follow_the_eps_guide_and_are_new_for_each_attempt(): void
    {
        [$table] = $this->fixture();
        $first = $this->startPayment($table);
        $this->gateway['status'] = 'Cancelled';
        $this->get("/api/v1/online-payments/$first->merchant_transaction_id/return/cancel")->assertRedirect();
        $second = $this->startPayment($table);

        $this->assertMatchesRegularExpression('/^\d{10,}$/', $first->merchant_transaction_id);
        $this->assertNotSame($first->merchant_transaction_id, $second->merchant_transaction_id);

        $orderIds = Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/InitializeEPS'))
            ->map(fn (array $pair) => $pair[0]['CustomerOrderId']);
        $this->assertCount(2, $orderIds->unique());
    }

    public function test_payment_is_verified_with_the_account_that_started_it(): void
    {
        [$table, $order] = $this->fixture();
        $payment = $this->startPayment($table);
        $this->fakeSettings(['eps_environment' => 'sandbox', 'eps_enabled' => false]);

        $this->travel(2)->minutes();
        $this->artisan('payments:sync-online')->assertSuccessful();

        $this->assertSame(OrderPaymentStatus::Paid, $order->fresh()->payment_status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'sandboxpgapi'));
    }

    public function test_unfinished_or_sandbox_account_is_never_treated_as_live(): void
    {
        [$table] = $this->fixture();
        $this->getJson($this->hubUrl($table))->assertJsonPath('body.payment_test_mode', false);

        $this->fakeSettings(['eps_environment' => 'sandbox']);
        $this->pay($table)->assertConflict()->assertJsonPath('errors.reason', 'online_payment_unavailable');
        $this->getJson($this->hubUrl($table))->assertJsonPath('body.payment_test_mode', true);
    }

    private function hubUrl(Table $table): string
    {
        return "/api/v1/table-hub/$table->uuid?token=$table->table_qr_token";
    }

    private function pay(Table $table, string $phone = '01712345678')
    {
        return $this->postJson("/api/v1/table-hub/$table->uuid/pay?token=$table->table_qr_token", ['phone' => $phone]);
    }

    private function startPayment(Table $table): OnlinePayment
    {
        $this->pay($table)->assertOk()->assertJsonPath('body.redirect_url', 'https://pg.eps.test/checkout');

        return OnlinePayment::query()->latest('id')->firstOrFail();
    }

    private function fakeGateway(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'GetToken')) {
                return Http::response(['token' => 'token']);
            }

            if (str_contains($request->url(), 'InitializeEPS')) {
                return Http::response(['TransactionId' => 'eps-1', 'RedirectURL' => 'https://pg.eps.test/checkout', 'ErrorMessage' => '']);
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return Http::response([
                'MerchantTransactionId' => $query['merchantTransactionId'],
                'EpsTransactionId' => 'eps-1',
                'Status' => $this->gateway['status'],
                'TotalAmount' => $this->gateway['amount'] ?? '500.00',
                'FinancialEntity' => $this->gateway['entity'],
            ]);
        });
    }

    /**
     * @return array{0: Table, 1: Order, 2: PosSession}
     */
    private function fixture(string $productStatus = 'served'): array
    {
        $branch = Branch::factory()->create(['currency' => 'BDT', 'is_active' => true]);
        $now = now();
        $name = json_encode(['en' => 'Main'], JSON_THROW_ON_ERROR);
        $floorId = DB::table('floors')->insertGetId(['branch_id' => $branch->id, 'name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $zoneId = DB::table('zones')->insertGetId(['branch_id' => $branch->id, 'floor_id' => $floorId, 'name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $table = Table::query()->create([
            'branch_id' => $branch->id,
            'floor_id' => $floorId,
            'zone_id' => $zoneId,
            'name' => ['en' => 'T5'],
            'capacity' => 4,
            'shape' => TableShape::Square->value,
            'status' => TableStatus::Occupied->value,
            'is_active' => true,
        ]);
        $table->forceFill(['table_qr_token' => $table->table_qr_token ?: Str::random(40)])->save();

        $register = PosRegister::factory()->create(['branch_id' => $branch->id, 'is_active' => true]);
        $session = PosSession::factory()->create([
            'branch_id' => $branch->id,
            'pos_register_id' => $register->id,
            'opened_by' => User::factory()->create(['branch_id' => $branch->id])->id,
            'opened_at' => $now,
        ]);

        $menuId = DB::table('menus')->insertGetId(['uuid' => (string) Str::uuid(), 'branch_id' => $branch->id, 'name' => $name, 'description' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $productId = DB::table('products')->insertGetId([
            'menu_id' => $menuId, 'name' => json_encode(['en' => 'Biryani']), 'description' => json_encode(['en' => 'Biryani']), 'sku' => 'B1', 'price' => 250, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $order = Order::query()->create([
            'branch_id' => $branch->id,
            'table_id' => $table->id,
            'pos_session_id' => $session->id,
            'status' => $productStatus === 'served' ? OrderStatus::Served : OrderStatus::Preparing,
            'source' => OrderSource::TableQr->value,
            'type' => OrderType::DineIn->value,
            'payment_status' => OrderPaymentStatus::Unpaid->value,
            'currency' => 'BDT',
            'currency_rate' => 1,
            'subtotal' => 500,
            'total' => 500,
            'due_amount' => 500,
            'guest_count' => 2,
            'order_date' => $now->toDateString(),
        ]);
        $order->products()->create([
            'product_id' => $productId, 'currency' => 'BDT', 'currency_rate' => 1, 'unit_price' => 250, 'quantity' => 2,
            'subtotal' => 500, 'tax_total' => 0, 'total' => 500, 'cost_price' => 0, 'gross_profit' => 500, 'status' => $productStatus,
        ]);
        Event::fake([OrderPaid::class]);

        return [$table->fresh(), $order, $session];
    }

    private function fakeSettings(array $overrides = []): void
    {
        app()->instance('setting', new class($overrides)
        {
            public function __construct(private array $overrides) {}

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->overrides[$key] ?? match ($key) {
                    'default_currency' => 'BDT',
                    'default_date_format' => 'Y-m-d',
                    'default_locale' => 'en',
                    'default_time_format' => 'h:i A',
                    'supported_locales' => ['en', 'ar'],
                    'eps_enabled' => true,
                    'eps_environment' => 'live',
                    'eps_live_merchant_id' => 'merchant',
                    'eps_live_store_id' => 'store',
                    'eps_live_username' => 'user',
                    'eps_live_password' => 'secret',
                    'eps_live_hash_key' => 'key',
                    'table_hub_wifi_ssid' => 'Cafe;5G',
                    'table_hub_wifi_password' => 'pass:word1',
                    'table_hub_whatsapp_number' => '01712-345678',
                    'table_hub_review_url' => 'https://g.page/r/test/review',
                    default => $default,
                };
            }

            public function set(array $data): array
            {
                return $data;
            }
        });
    }
}
