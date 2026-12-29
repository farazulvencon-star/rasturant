import { http } from '@/modules/core/api/http'
import type {
  TableHub,
  TableHubPayment,
  TableQrCards,
} from '@/modules/seatingPlan/contracts/TableHub.ts'

export function getTableHub(uuid: string, token: string | null, payment?: string | null) {
  return http.get<{ body: TableHub }>(`/v1/table-hub/${uuid}`, { params: { token, payment } })
}

export function payTableBill(uuid: string, token: string | null, data: { phone: string }) {
  return http.post<{ body: { redirect_url: string | null; payment: TableHubPayment } }>(
    `/v1/table-hub/${uuid}/pay`,
    data,
    { params: { token } },
  )
}

export function getTableQrCards() {
  return http.get<{ body: TableQrCards }>('/v1/tables/qr-cards')
}

export function findTableByCode(code: string) {
  return http.get<{ body: { link: string } }>(`/v1/table-hub/code/${encodeURIComponent(code)}`)
}
