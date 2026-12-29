<?php

namespace Modules\SeatingPlan\tests\Feature;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Installer\Http\Middleware\CheckInstalled;
use Modules\Installer\Http\Middleware\PrepareInstaller;
use Modules\SeatingPlan\Models\WifiGrant;
use Modules\SeatingPlan\Services\WifiPortal\WifiPortalServiceInterface;
use Tests\TestCase;

class WifiPortalTest extends TestCase
{
    use RefreshDatabase;

    private const MAC = 'AA:BB:CC:00:11:22';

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
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        app()->instance('setting', new class
        {
            public function get(string $key, mixed $default = null): mixed
            {
                return match ($key) {
                    'default_locale' => 'en',
                    'supported_locales' => ['en', 'ar'],
                    'table_hub_wifi_portal_enabled' => true,
                    'table_hub_wifi_ssid' => 'Guest',
                    'table_hub_wifi_durations' => '30, 60,120',
                    'table_hub_wifi_cooldown_hours' => 12,
                    default => $default,
                };
            }

            public function set(array $data): array
            {
                return $data;
            }
        });
    }

    public function test_one_hour_ends_disconnects_and_blocks_until_the_cooldown_passes(): void
    {
        $this->poll();
        $this->choose(60)->assertOk()->assertJsonPath('body.state', 'pending')->assertJsonPath('body.login', null);

        $line = explode(',', $this->poll());
        $grant = WifiGrant::query()->sole();
        $this->assertSame(['add', (string) $grant->id, $grant->username, $grant->password, self::MAC, '01:00:00'], $line);

        // Time starts when the router accepted the phone.
        $this->travel(20)->seconds();
        $this->acknowledge(added: "$grant->id-");
        $this->assertSame('', $this->poll());
        $this->wifiStatus()->assertJsonPath('body.state', 'ready')->assertJsonPath('body.login.username', $grant->username);

        // Asking again must not extend the time.
        $this->travel(50)->minutes();
        $this->poll();
        $this->choose(120)->assertOk();
        $this->assertDatabaseCount('wifi_grants', 1);

        $this->travel(11)->minutes();
        $this->assertSame("remove,$grant->id,$grant->username", $this->poll());
        $this->acknowledge(removed: "$grant->id-");
        $this->assertSame('', $this->poll());
        $this->wifiStatus()->assertJsonPath('body.state', 'used')->assertJsonPath('body.login', null);
        $this->choose(30)->assertConflict()->assertJsonPath('errors.reason', 'wifi_time_used');

        $this->travel(12)->hours();
        $this->poll();
        $this->choose(30)->assertOk()->assertJsonPath('body.state', 'pending');
    }

    public function test_router_state_is_shared_when_the_application_cache_is_disabled(): void
    {
        // Hosting runs with CACHE_ENABLED=false, where the default store forgets between requests.
        config()->set(['cache.default' => 'array', 'cache.shared' => 'file']);

        try {
            $this->poll();
            Cache::store('array')->flush();
            Cache::forgetDriver('array');

            $this->wifiStatus()->assertJsonPath('body.router_online', true);
        } finally {
            Cache::store('file')->forget('wifi_portal.router_seen_at');
        }
    }

    public function test_router_routes_require_the_secret(): void
    {
        $this->get('/api/v1/wifi-portal/router')->assertForbidden();
        $this->get('/api/v1/wifi-portal/router', ['X-Router-Key' => 'wrong'])->assertForbidden();
        $this->post('/api/v1/wifi-portal/router', ['added' => '1'])->assertForbidden();
        $this->getJson('/api/v1/wifi-portal/setup')->assertUnauthorized();
    }

    public function test_guest_cannot_choose_an_unoffered_time_or_use_an_offline_router(): void
    {
        $this->choose(60)->assertStatus(503)->assertJsonPath('errors.reason', 'wifi_unavailable');
        $this->poll();
        $this->choose(1440)->assertUnprocessable();
        $this->postJson('/api/v1/wifi-portal', ['mac' => "x'; drop", 'minutes' => 60])->assertUnprocessable();
        $this->assertDatabaseCount('wifi_grants', 0);
    }

    public function test_uncollected_permission_is_withdrawn_and_does_not_use_the_guests_time(): void
    {
        $this->poll();
        $this->choose(60)->assertOk();
        $this->travel(4)->minutes();

        $grant = WifiGrant::query()->sole();
        $this->assertSame("remove,$grant->id,$grant->username", $this->poll());
        $this->wifiStatus()->assertJsonPath('body.state', 'choose');
        $this->choose(60)->assertOk()->assertJsonPath('body.state', 'pending');
    }

    public function test_script_and_login_page_are_complete(): void
    {
        $script = app(WifiPortalServiceInterface::class)->setup()['script'];

        $this->assertStringNotContainsString('{{', $script);
        $this->assertStringContainsString($this->key(), $script);
        $this->get('/api/v1/wifi-portal/router/login.html')
            ->assertOk()
            ->assertSee('/table-order/wifi?mac=$(mac-esc)&amp;spot=$(server-name)', false);
    }

    private function key(): string
    {
        return substr(hash_hmac('sha256', 'wifi-portal-router', config('app.key')), 0, 48);
    }

    private function poll(): string
    {
        return $this->get('/api/v1/wifi-portal/router', ['X-Router-Key' => $this->key()])->assertOk()->getContent();
    }

    private function acknowledge(string $added = '', string $removed = ''): void
    {
        $this->post('/api/v1/wifi-portal/router', compact('added', 'removed'), ['X-Router-Key' => $this->key()])->assertOk();
    }

    private function choose(int $minutes)
    {
        return $this->postJson('/api/v1/wifi-portal', ['mac' => 'aa-bb-cc-00-11-22', 'minutes' => $minutes]);
    }

    private function wifiStatus()
    {
        return $this->getJson('/api/v1/wifi-portal?mac='.self::MAC)->assertOk();
    }
}
