import { http } from '@/modules/core/api/http'
import type { WifiPortalStatus } from '@/modules/seatingPlan/contracts/TableHub.ts'

export function getWifiStatus(mac: string) {
  return http.get<{ body: WifiPortalStatus }>('/v1/wifi-portal', { params: { mac } })
}

export function startWifi(mac: string, minutes: number) {
  return http.post<{ body: WifiPortalStatus }>('/v1/wifi-portal', { mac, minutes })
}

export function getWifiSetup() {
  return http.get<{ body: { script: string; router_online: boolean; active_devices: number } }>(
    '/v1/wifi-portal/setup',
  )
}
