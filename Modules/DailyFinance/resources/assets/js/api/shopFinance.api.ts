import { http } from '@/modules/core/api/http.ts'

export interface ShopOption {
  id: string
  name: string
}

export interface ShopExpenseItem {
  id: number
  branch_id: number
  expense_date: string
  category: string
  category_label: string
  title: string
  amount: number
  amount_formatted: string
  payment_method: string
  payment_method_label: string
  note: string | null
  creator_name: string | null
}

export interface StaffSalaryItem {
  id: number
  branch_id: number
  user_id: number | null
  staff_name: string
  staff_role: string | null
  salary_month: string
  paid_date: string
  payment_type: string
  payment_type_label: string
  amount: number
  amount_formatted: string
  payment_method: string
  payment_method_label: string
  note: string | null
  creator_name: string | null
}

export interface OwnerSummaryResponse {
  meta: {
    branch_id: number | null
    from: string
    to: string
    today: string
    currency: string
    branch_locked: boolean
  }
  branches: { id: number; name: string }[]
  kpis: {
    order_count: number
    total_sales: { amount: number; formatted: string }
    cogs: { amount: number; formatted: string }
    gross_profit: { amount: number; formatted: string }
    expenses_total: { amount: number; formatted: string }
    salaries_total: { amount: number; formatted: string }
    operating_outflow: { amount: number; formatted: string }
    net_profit: { amount: number; formatted: string }
    cash_received?: { amount: number; formatted: string }
    change_return?: { amount: number; formatted: string }
    is_profitable: boolean
  }
  expenses_by_category: {
    category: string
    label: string
    count: number
    amount: number
    formatted: string
  }[]
  salaries_by_staff: {
    staff_name: string
    staff_role: string | null
    count: number
    amount: number
    formatted: string
  }[]
  waiter_performance: {
    user_id: number | null
    name: string
    role: string
    order_count: number
    total_sales: number
    total_sales_formatted: string
  }[]
  packet_summary: {
    brought_in_qty: number
    sold_qty: number
    waste_qty: number
    remaining_qty: number
    items: {
      product_id: number
      name: string
      brought_in_qty: number
      sold_qty: number
      waste_qty: number
      remaining_qty: number
      sales_formatted: string
    }[]
  }
}

export function getShopExpenses(params: Record<string, unknown> = {}) {
  return http.get('/v1/daily-finance/shop/expenses', { params })
}

export function createShopExpense(payload: Record<string, unknown>) {
  return http.post('/v1/daily-finance/shop/expenses', payload)
}

export function updateShopExpense(id: number, payload: Record<string, unknown>) {
  return http.put(`/v1/daily-finance/shop/expenses/${id}`, payload)
}

export function deleteShopExpense(id: number) {
  return http.delete(`/v1/daily-finance/shop/expenses/${id}`)
}

export function getStaffSalaries(params: Record<string, unknown> = {}) {
  return http.get('/v1/daily-finance/shop/salaries', { params })
}

export function createStaffSalary(payload: Record<string, unknown>) {
  return http.post('/v1/daily-finance/shop/salaries', payload)
}

export function updateStaffSalary(id: number, payload: Record<string, unknown>) {
  return http.put(`/v1/daily-finance/shop/salaries/${id}`, payload)
}

export function deleteStaffSalary(id: number) {
  return http.delete(`/v1/daily-finance/shop/salaries/${id}`)
}

export function getOwnerProfitSummary(params: Record<string, unknown> = {}) {
  return http.get('/v1/daily-finance/shop/owner-summary', { params })
}
