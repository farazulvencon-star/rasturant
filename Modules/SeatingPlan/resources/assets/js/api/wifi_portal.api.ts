import { http } from '@/modules/core/api/http'
import type { WifiPortalSetup, WifiPortalStatus } from '@/modules/seatingPlan/contracts/TableHub.ts'

export function getWifiStatus(mac: string, spot: string | null) {
  return http.get<{ body: WifiPortalStatus }>('/v1/wifi-portal', { params: { mac, spot } })
}

export function startWifi(mac: string, minutes: number, spot: string | null) {
  return http.post<{ body: WifiPortalStatus }>('/v1/wifi-portal', {
    mac,
    minutes,
    spot,
  })
}

export function getWifiSetup() {
  return http.get<{ body: WifiPortalSetup }>('/v1/wifi-portal/setup')
}
