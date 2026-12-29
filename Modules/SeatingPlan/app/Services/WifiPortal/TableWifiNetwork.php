<?php

namespace Modules\SeatingPlan\Services\WifiPortal;

use Illuminate\Support\Facades\Cache;
use Modules\SeatingPlan\Models\Table;

/**
 * One guest network name with a different password on every table's card.
 *
 * The router puts each password in its own small network ("slot"), so its sign-in page can tell
 * which card the phone scanned. Slots are prepared on the router in advance; a new table takes the
 * next free slot without changing the router.
 */
class TableWifiNetwork
{
    /** The slot is the third part of the network address 10.77.x.0/24. */
    public const MAX_SLOTS = 200;

    private const MIN_SLOTS = 50;

    private const ROUTER_SLOTS_KEY = 'wifi_portal.router_slots';

    public function isEnabled(): bool
    {
        return (bool) setting('table_hub_wifi_portal_enabled', false)
            && setting('table_hub_qr_mode', 'link') === 'wifi'
            && filled(setting('table_hub_wifi_ssid'));
    }

    /**
     * Give every table without a slot the next free one.
     */
    public function assignSlots(): void
    {
        $query = fn () => Table::query()
            ->withOutGlobalBranchPermission()
            ->withoutGlobalActive();

        if (! $query()->whereNull('wifi_slot')->exists()) {
            return;
        }

        Cache::store(config('cache.shared'))->lock('table_wifi_slots', 10)->block(5, function () use ($query) {
            // A deleted table keeps its slot, so its old card never opens another table.
            $used = $query()->withTrashed()->whereNotNull('wifi_slot')->pluck('wifi_slot')->all();
            $free = array_values(array_diff(range(1, self::MAX_SLOTS), $used));

            $query()->whereNull('wifi_slot')->orderBy('id')->pluck('id')
                ->take(count($free))
                ->each(fn (int $id, int $index) => $query()->whereKey($id)->toBase()->update(['wifi_slot' => $free[$index]]));
        });
    }

    /**
     * Get the text phones understand as "join this network".
     */
    public function qrPayload(int $slot): string
    {
        $ssid = preg_replace('/([\\\\;,:"])/', '\\\\$1', (string) setting('table_hub_wifi_ssid'));

        return "WIFI:T:WPA;S:$ssid;P:{$this->password($slot)};;";
    }

    /**
     * Get the hotspot name the router reports for a slot. It cannot be guessed from the slot number.
     */
    public function spot(int $slot): string
    {
        return "t$slot-".substr($this->hash("spot|$slot"), 0, 16);
    }

    /**
     * Resolve the slot of a hotspot name, or null when the name is not genuine.
     */
    public function slot(?string $spot): ?int
    {
        if (! preg_match('/^t([1-9]\d{0,2})-[0-9a-f]{16}$/', (string) $spot, $matches)) {
            return null;
        }

        $slot = (int) $matches[1];

        return $slot <= self::MAX_SLOTS && hash_equals($this->spot($slot), $spot) ? $slot : null;
    }

    public function table(int $slot): ?Table
    {
        return Table::query()
            ->withOutGlobalBranchPermission()
            ->where('wifi_slot', $slot)
            ->first();
    }

    /**
     * Get the router's sign-in address inside a slot's network.
     */
    public function loginUrl(?int $slot): string
    {
        return $slot ? "http://10.77.$slot.1/login" : config('seatingplan.wifi.login_url');
    }

    /**
     * Get how many slots the router setup must prepare, leaving room for new tables.
     */
    public function slotCount(): int
    {
        $highest = (int) Table::query()
            ->withOutGlobalBranchPermission()
            ->withoutGlobalActive()
            ->withTrashed()
            ->max('wifi_slot');

        return min(self::MAX_SLOTS, max(self::MIN_SLOTS, $highest + 20));
    }

    /**
     * Remember how many slots the router that just called has prepared.
     */
    public function rememberRouterSlots(int $slots): void
    {
        Cache::store(config('cache.shared'))->forever(self::ROUTER_SLOTS_KEY, $slots);
    }

    public function routerSlots(): int
    {
        return (int) Cache::store(config('cache.shared'))->get(self::ROUTER_SLOTS_KEY, 0);
    }

    /**
     * Get the router script's list of slots.
     */
    public function routerSlotList(): string
    {
        return collect(range(1, $this->slotCount()))
            ->map(fn (int $slot) => sprintf('{%d;"%s";"%s"}', $slot, $this->spot($slot), $this->password($slot)))
            ->implode(";\\\n  ");
    }

    /**
     * Get the network name as a RouterOS string without its quotes.
     */
    public function routerSsid(): string
    {
        return addcslashes((string) setting('table_hub_wifi_ssid'), '\\"$');
    }

    private function password(int $slot): string
    {
        return substr($this->hash("password|$slot"), 0, 12);
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', "table-wifi|$value", (string) config('app.key'));
    }
}
