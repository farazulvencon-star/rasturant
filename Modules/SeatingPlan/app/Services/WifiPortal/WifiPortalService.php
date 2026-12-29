<?php

namespace Modules\SeatingPlan\Services\WifiPortal;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\SeatingPlan\Exceptions\TableQrOrderException;
use Modules\SeatingPlan\Models\WifiGrant;
use Symfony\Component\HttpFoundation\Response;

/**
 * Timed guest Wi-Fi. The router is behind the restaurant's connection and cannot be called from
 * here, so it polls for the devices it must admit or remove.
 */
class WifiPortalService implements WifiPortalServiceInterface
{
    private const ROUTER_SEEN_KEY = 'wifi_portal.router_seen_at';

    private const ROUTER_TIMEOUT_SECONDS = 60;

    /** An admission the router never collected is void after this time. */
    private const PENDING_MINUTES = 3;

    private const MAX_PENDING = 200;

    private const KEEP_DAYS = 30;

    public function __construct(private readonly TableWifiNetwork $network) {}

    /** {@inheritDoc} */
    public function status(string $mac, ?string $spot = null): array
    {
        $slot = $this->network->slot($spot);
        $table = $slot ? $this->network->table($slot) : null;
        $grant = $this->latest($mac);
        $state = 'choose';

        if ($grant?->delivered_at) {
            $state = $grant->expires_at->isFuture()
                ? 'ready'
                : ($this->availableAt($grant)->isFuture() ? 'used' : 'choose');
        } elseif ($grant) {
            $state = 'pending';
        }

        return [
            'enabled' => (bool) setting('table_hub_wifi_portal_enabled', false),
            'router_online' => $this->routerOnline(),
            'ssid' => setting('table_hub_wifi_ssid') ?: null,
            'durations' => $this->durations(),
            'state' => $state,
            'expires_at' => $state === 'ready' ? $grant->expires_at->toIso8601String() : null,
            'available_at' => $state === 'used' ? $this->availableAt($grant)->toIso8601String() : null,
            'table_link' => $table?->qrLink(),
            // The router accepts these credentials only from the same device address.
            'login' => $state === 'ready' ? [
                'url' => $this->network->loginUrl($slot),
                'username' => $grant->username,
                'password' => $grant->password,
            ] : null,
        ];
    }

    /** {@inheritDoc} */
    public function grant(string $mac, int $minutes, ?string $spot = null): array
    {
        if (! setting('table_hub_wifi_portal_enabled', false) || ! $this->routerOnline()) {
            throw $this->exception('wifi_unavailable', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (! in_array($minutes, $this->durations(), true)) {
            throw $this->exception('wifi_time_invalid', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return Cache::store(config('cache.shared'))->lock("wifi_grant:$mac", 10)->block(5, function () use ($mac, $minutes, $spot) {
            $grant = $this->latest($mac);

            if ($grant && ! $grant->delivered_at) {
                return $this->status($mac, $spot);
            }

            if ($grant && $grant->expires_at->isFuture()) {
                return $this->status($mac, $spot);
            }

            if ($grant && $this->availableAt($grant)->isFuture()) {
                throw $this->exception('wifi_time_used', Response::HTTP_CONFLICT);
            }

            if ($this->pending()->count() >= self::MAX_PENDING) {
                throw $this->exception('wifi_unavailable', Response::HTTP_SERVICE_UNAVAILABLE);
            }

            WifiGrant::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

            // Leading letters keep the router from reading these values as numbers.
            WifiGrant::query()->create([
                'mac_address' => $mac,
                'username' => 'g'.Str::lower(Str::random(14)),
                'password' => 'p'.Str::random(15),
                'minutes' => $minutes,
            ]);

            return $this->status($mac, $spot);
        });
    }

    /** {@inheritDoc} */
    public function pendingForRouter(int $slots = 0): string
    {
        $this->network->rememberRouterSlots($slots);
        Cache::store(config('cache.shared'))->put(self::ROUTER_SEEN_KEY, now()->timestamp, now()->addDay());

        $add = $this->pending()
            ->oldest('id')
            ->limit(20)
            ->get()
            ->map(fn (WifiGrant $grant) => implode(',', [
                'add',
                $grant->id,
                $grant->username,
                $grant->password,
                $grant->mac_address,
                sprintf('%02d:%02d:00', intdiv($grant->minutes, 60), $grant->minutes % 60),
            ]));

        // Also withdraw admissions that arrived too late to be confirmed.
        $remove = WifiGrant::query()
            ->whereNull('removed_at')
            ->where(fn ($query) => $query
                ->where('expires_at', '<=', now())
                ->orWhere(fn ($query) => $query
                    ->whereNull('delivered_at')
                    ->where('created_at', '<=', now()->subMinutes(self::PENDING_MINUTES))))
            ->oldest('id')
            ->limit(30)
            ->get()
            ->map(fn (WifiGrant $grant) => "remove,$grant->id,$grant->username");

        return $add->concat($remove)->implode("\n");
    }

    /** {@inheritDoc} */
    public function acknowledge(array $added, array $removed): void
    {
        WifiGrant::query()
            ->whereIn('id', $added)
            ->whereNull('delivered_at')
            ->whereNull('removed_at')
            ->get()
            ->each(fn (WifiGrant $grant) => $grant->update([
                'delivered_at' => now(),
                'expires_at' => now()->addMinutes($grant->minutes),
            ]));

        WifiGrant::query()
            ->whereIn('id', $removed)
            ->whereNull('removed_at')
            ->update(['removed_at' => now()]);
    }

    /** {@inheritDoc} */
    public function isRouter(?string $key): bool
    {
        return filled($key) && hash_equals($this->routerKey(), $key);
    }

    /** {@inheritDoc} */
    public function setup(): array
    {
        $usesTableCodes = $this->network->isEnabled();
        $template = fn (string $name) => file_get_contents(module_path('SeatingPlan', "resources/router/$name.rsc"));

        if ($usesTableCodes) {
            $this->network->assignSlots();
        }

        $script = strtr($template($usesTableCodes ? 'mikrotik-table-wifi' : 'mikrotik-guest-wifi'), [
            '{{SYNC}}' => $template('mikrotik-sync'),
        ]);

        return [
            'script' => strtr($script, [
                '{{SITE_HOST}}' => parse_url(url('/'), PHP_URL_HOST),
                '{{SITE_URL}}' => rtrim(url('/'), '/'),
                '{{ROUTER_KEY}}' => $this->routerKey(),
                '{{SSID}}' => $this->network->routerSsid(),
                '{{SLOTS}}' => $usesTableCodes ? $this->network->routerSlotList() : '',
                '{{SLOT_COUNT}}' => $usesTableCodes ? $this->network->slotCount() : 0,
            ]),
            'filename' => $usesTableCodes ? 'mikrotik-table-wifi.rsc' : 'mikrotik-guest-wifi.rsc',
            'router_online' => $this->routerOnline(),
            'active_devices' => WifiGrant::query()
                ->whereNull('removed_at')
                ->where('expires_at', '>', now())
                ->count(),
        ];
    }

    /** {@inheritDoc} */
    public function routerLoginPage(): string
    {
        // The router replaces these names before it serves the page; the server name tells the table.
        $target = url('/table-order/wifi').'?mac=$(mac-esc)&amp;spot=$(server-name)';

        return '<!doctype html><html><head><meta charset="utf-8">'
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta http-equiv="refresh" content="0; url='.$target.'"><title>Wi-Fi</title></head>'
            .'<body><p><a href="'.$target.'">Wi-Fi</a></p></body></html>';
    }

    /**
     * Get the device's current permission, ignoring one the router never collected.
     */
    private function latest(string $mac): ?WifiGrant
    {
        return WifiGrant::query()
            ->where('mac_address', $mac)
            ->where(fn ($query) => $query
                ->whereNotNull('delivered_at')
                ->orWhere(fn ($query) => $query
                    ->whereNull('removed_at')
                    ->where('created_at', '>', now()->subMinutes(self::PENDING_MINUTES))))
            ->latest('id')
            ->first();
    }

    private function pending()
    {
        return WifiGrant::query()
            ->whereNull('delivered_at')
            ->whereNull('removed_at')
            ->where('created_at', '>', now()->subMinutes(self::PENDING_MINUTES));
    }

    /**
     * Get when a device whose time ended may choose again.
     */
    private function availableAt(WifiGrant $grant)
    {
        return $grant->expires_at->copy()->addHours((int) setting('table_hub_wifi_cooldown_hours', 12));
    }

    /**
     * Get the offered minutes, for example [30, 60, 120].
     *
     * @return list<int>
     */
    private function durations(): array
    {
        return collect(explode(',', (string) (setting('table_hub_wifi_durations') ?: '30,60,120')))
            ->map(fn (string $minutes) => (int) trim($minutes))
            ->filter(fn (int $minutes) => $minutes >= 5 && $minutes <= 1440)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function routerOnline(): bool
    {
        return (int) Cache::store(config('cache.shared'))->get(self::ROUTER_SEEN_KEY, 0) > now()->subSeconds(self::ROUTER_TIMEOUT_SECONDS)->timestamp;
    }

    private function routerKey(): string
    {
        return substr(hash_hmac('sha256', 'wifi-portal-router', (string) config('app.key')), 0, 48);
    }

    private function exception(string $reason, int $status): TableQrOrderException
    {
        return new TableQrOrderException(
            reason: $reason,
            message: __('seatingplan::messages.table_qr_customer_errors.'.$reason),
            statusCode: $status
        );
    }
}
