import { http } from '@/modules/core/api/http.ts'

export interface DailyPacketFilters {
  branch_id?: number | null
  date?: string | null
  category_id?: number | null
  search?: string | null
}

export interface DailyPacketRow {
  product_id: number
  sku: string
  name: string
  categories: { id: number; name: string }[]
  ingredient_id: number | null
  unit_price: number
  unit_price_formatted: string
  unit_cost: number
  brought_in_qty: number
  sold_qty: number
  waste_qty: number
  remaining_qty: number
  sales_amount: number
  sales_amount_formatted: string
  gross_profit: number
  gross_profit_formatted: string
  note: string
}

export interface DailyPacketResponse {
  meta: {
    branch_id: number | null
    date: string
    today: string
    currency: string
    branch_locked: boolean
  }
  branches: { id: number; name: string }[]
  categories: { id: number; name: string }[]
  summary: {
    brought_in_qty: number
    sold_qty: number
    waste_qty: number
    remaining_qty: number
    sales_amount: { amount: number; formatted: string }
    cost_amount: { amount: number; formatted: string }
    gross_profit: { amount: number; formatted: string }
  }
  rows: DailyPacketRow[]
}

export function getDailyPackets(filters: DailyPacketFilters = {}) {
  return http.get('/v1/inventory/daily-packets', { params: filters })
}

export function saveDailyPackets(payload: {
  branch_id?: number | null
  date?: string | null
  category_id?: number | null
  search?: string | null
  rows: {
    product_id: number
    brought_in_qty: number
    waste_qty: number
    unit_cost: number
    note: string
  }[]
}) {
  return http.post('/v1/inventory/daily-packets/save', payload)
}
