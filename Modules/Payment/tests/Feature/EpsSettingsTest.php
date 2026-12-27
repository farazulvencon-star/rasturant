<?php

namespace Modules\Payment\tests\Feature;

use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Installer\Http\Middleware\CheckInstalled;
use Modules\Installer\Http\Middleware\PrepareInstaller;
use Modules\Payment\Services\Eps\EpsConfiguration;
use Modules\Setting\Database\Seeders\SettingDatabaseSeeder;
use Modules\Setting\Services\Setting\SettingServiceInterface;
use Modules\User\Models\User;
use Tests\TestCase;

class EpsSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/settings/payment_gateway';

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
        (new SettingDatabaseSeeder)->run();
        app(SettingServiceInterface::class)->refreshSettingBinding();
    }

    public function test_guests_cannot_read_change_or_test_the_gateway(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->putJson(self::URL.'/update', $this->account())->assertUnauthorized();
        $this->postJson('/api/v1/payment-gateways/eps/test', ['environment' => 'live'])->assertUnauthorized();
    }

    public function test_secrets_are_encrypted_hidden_and_kept_when_left_empty(): void
    {
        $this->signIn();
        $this->putJson(self::URL.'/update', $this->account())
            ->assertOk()
            ->assertDontSee('S3cret!pass')
            ->assertDontSee('hash-key-value');

        $stored = DB::table('settings')->whereIn('key', ['eps_live_password', 'eps_live_hash_key'])->get();
        $this->assertCount(2, $stored);
        $stored->each(function ($row) {
            $this->assertEquals(1, $row->is_encryptable);
            $this->assertStringNotContainsString('S3cret!pass', $row->payload);
            $this->assertStringNotContainsString('hash-key-value', $row->payload);
        });

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('body.settings.eps_live_merchant_id', 'merchant-1')
            ->assertJsonPath('body.settings.eps_live_password', null)
            ->assertJsonPath('body.settings.eps_live_password_saved', true)
            ->assertJsonPath('body.settings.eps_sandbox_password_saved', false)
            ->assertDontSee('S3cret!pass');
        $this->getJson('/api/v1/app/settings')->assertOk()->assertDontSee('merchant-1')->assertDontSee('eps_');

        $this->putJson(self::URL.'/update', [
            ...$this->account(),
            'eps_live_store_id' => 'store-2',
            'eps_live_password' => null,
            'eps_live_hash_key' => '',
        ])->assertOk();

        $configuration = app(EpsConfiguration::class);
        $this->assertTrue($configuration->isReady());
        $this->assertSame('store-2', $configuration->get('live', 'store_id'));
        $this->assertSame('S3cret!pass', $configuration->get('live', 'password'));
        $this->assertSame('hash-key-value', $configuration->get('live', 'hash_key'));
    }

    public function test_gateway_cannot_be_enabled_with_missing_fields(): void
    {
        $this->signIn();
        $this->putJson(self::URL.'/update', [...$this->account(), 'eps_environment' => 'sandbox'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['eps_sandbox_merchant_id', 'eps_sandbox_hash_key']);
        $this->assertFalse(app(EpsConfiguration::class)->isReady());

        $this->putJson(self::URL.'/update', ['eps_enabled' => false, 'eps_environment' => 'sandbox'])->assertOk();
    }

    public function test_connection_check_signs_in_without_creating_a_payment(): void
    {
        Http::preventStrayRequests();
        Http::fake(['pgapi.eps.com.bd/*' => Http::sequence()
            ->push(['token' => 'token'])
            ->push(['token' => null, 'errorMessage' => 'Invalid user']),
        ]);
        $this->signIn();
        $this->postJson('/api/v1/payment-gateways/eps/test', ['environment' => 'live'])->assertUnprocessable();
        $this->putJson(self::URL.'/update', $this->account())->assertOk();

        $this->postJson('/api/v1/payment-gateways/eps/test', ['environment' => 'live'])->assertOk();
        $this->postJson('/api/v1/payment-gateways/eps/test', ['environment' => 'live'])
            ->assertUnprocessable()
            ->assertDontSee('S3cret!pass');

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://pgapi.eps.com.bd/v1/Auth/GetToken'
            && $request->header('x-hash')[0] === base64_encode(hash_hmac('sha512', 'user@example.test', 'hash-key-value', true)));
    }

    private function signIn(): void
    {
        $this->withoutMiddleware(Authorize::class);
        $this->actingAs(User::factory()->create());
    }

    private function account(): array
    {
        return [
            'eps_enabled' => true,
            'eps_environment' => 'live',
            'eps_live_merchant_id' => 'merchant-1',
            'eps_live_store_id' => 'store-1',
            'eps_live_username' => 'user@example.test',
            'eps_live_password' => ' S3cret!pass ',
            'eps_live_hash_key' => 'hash-key-value',
        ];
    }
}
