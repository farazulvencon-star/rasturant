import { computed, reactive } from 'vue'
import { http } from '@/modules/core/api/http.ts'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import {
  createUuid,
  getDesktopBridge,
  isOfflineShell,
  randomHex,
  readPersistedRawState,
  sha256Hex,
  writePersistedRawState,
} from './desktopBridge'

export interface CachedUserCredential {
  id: number
  name: string
  username: string
  email: string
  salt: string
  hash: string
  user: Record<string, any>
  token: string
}

export interface OfflinePaymentEntry {
  method: string
  amount: number
  transaction_id?: string | null
  gift_card_code?: string | null
}

export interface OfflineOrderRecord {
  id: number
  offline_uuid: string
  reference_no: string
  order_number: string
  branch_id: number
  menu_id: number
  register_id: number
  session_id: number
  type: string
  submit_action: string
  status: string
  payment_status: 'unpaid' | 'partially_paid' | 'paid'
  table_id: number | null
  waiter_id: number | null
  customer_id: number | null
  customer_name: string
  discount_id: number | null
  voucher_code: string | null
  guest_count: number
  notes: string | null
  car_plate: string | null
  car_description: string | null
  scheduled_at: string | null
  release_table: boolean
  currency: string
  precision: number
  subtotal: number
  discount_amount: number
  tax_total: number
  total: number
  paid_amount: number
  due_amount: number
  customer_given_amount?: number | null
  change_return?: number | null
  items: {
    line_id: string
    product_id: number
    name: string
    qty: number
    unit_price: number
    subtotal: number
    tax_total: number
    total: number
    options: Record<string, any>
  }[]
  payments: OfflinePaymentEntry[]
  payment_mode: 'full' | 'partial' | null
  created_at: string
  time: string
  date: string
}

export interface TransferSummaryState {
  open: boolean
  ordersTransferred: number
  ordersSkipped: number
  paymentsTransferred: number
  totalAmount: number
  formattedTotal: string
  paidAmount: number
  formattedPaid: string
  clearedLocal: boolean
  failed: { offline_uuid: string; reason: string }[]
  syncedAt: string
}

interface OfflineSnapshot {
  appBootMeta: Record<string, any> | null
  appSettings: Record<string, any> | null
  appTranslations: Record<string, any> | null
  userPreferences: Record<string, any> | null
  posConfiguration: Record<string, any> | null
  menuItems: Record<string, any>
  menuCategories: Record<string, any[]>
  menuProducts: Record<string, any[]>
  customers: Record<string, any[]>
  tablesViewer: Record<string, any>
  paymentMethodsByBranch: Record<string, { id: string; name: string }[]>
  quickPayAmounts: number[]
  activeOrdersSnapshot: any[]
  upcomingOrdersSnapshot: any[]
  cachedUsers: CachedUserCredential[]
  nextOfflineSeq: number
  tableOverrides: Record<string, string>
}

interface PersistedOfflineState {
  snapshot: OfflineSnapshot
  pendingOrders: OfflineOrderRecord[]
}

const DEFAULT_SNAPSHOT: OfflineSnapshot = {
  appBootMeta: null,
  appSettings: null,
  appTranslations: null,
  userPreferences: null,
  posConfiguration: null,
  menuItems: {},
  menuCategories: {},
  menuProducts: {},
  customers: {},
  tablesViewer: {},
  paymentMethodsByBranch: {},
  quickPayAmounts: [10, 20, 50, 100, 500, 1000],
  activeOrdersSnapshot: [],
  upcomingOrdersSnapshot: [],
  cachedUsers: [],
  nextOfflineSeq: 1,
  tableOverrides: {},
}

function hydrateState(): PersistedOfflineState {
  const raw = readPersistedRawState()
  if (!raw || typeof raw !== 'object') {
    return {
      snapshot: structuredClone(DEFAULT_SNAPSHOT),
      pendingOrders: [],
    }
  }

  return {
    snapshot: {
      ...structuredClone(DEFAULT_SNAPSHOT),
      ...(raw.snapshot || {}),
    },
    pendingOrders: Array.isArray(raw.pendingOrders) ? raw.pendingOrders : [],
  }
}

const initial = hydrateState()

export const offlineState = reactive({
  isOnline:
    typeof navigator !== 'undefined' ? navigator.onLine && !isOfflineShell() : true,
  syncing: false,
  snapshot: initial.snapshot,
  pendingOrders: initial.pendingOrders,
  transferSummary: {
    open: false,
    ordersTransferred: 0,
    ordersSkipped: 0,
    paymentsTransferred: 0,
    totalAmount: 0,
    formattedTotal: '',
    paidAmount: 0,
    formattedPaid: '',
    clearedLocal: false,
    failed: [],
    syncedAt: '',
  } as TransferSummaryState,
})

let networkListenersAttached = false

export function attachNetworkListeners(): void {
  if (networkListenersAttached || typeof window === 'undefined') return
  networkListenersAttached = true

  window.addEventListener('online', () => {
    if (!isOfflineShell()) {
      offlineState.isOnline = true
    }
  })

  window.addEventListener('offline', () => {
    offlineState.isOnline = false
  })
}

export function markNetworkStatus(online: boolean): void {
  offlineState.isOnline = online
}

export function persistOfflineState(): void {
  writePersistedRawState({
    snapshot: JSON.parse(JSON.stringify(offlineState.snapshot)),
    pendingOrders: JSON.parse(JSON.stringify(offlineState.pendingOrders)),
  })
}

export function formatMoney(amount: number, currency = 'BDT', precision = 2): Record<string, any> {
  const safeAmount = Number.isFinite(amount) ? Number(amount.toFixed(precision)) : 0
  const symbol = currency === 'BDT' ? '৳' : `${currency} `
  const formattedNumber = safeAmount.toLocaleString('en-US', {
    minimumFractionDigits: precision,
    maximumFractionDigits: precision,
  })
  return {
    amount: safeAmount,
    formatted: `${symbol}${formattedNumber}`,
    currency,
    precision,
  }
}

export const pendingOrdersCount = computed(() => offlineState.pendingOrders.length)

export const pendingOrdersTotalFormatted = computed(() => {
  const total = offlineState.pendingOrders.reduce((sum, order) => sum + (order.total || 0), 0)
  const currency = offlineState.snapshot.posConfiguration?.currency || 'BDT'
  return formatMoney(total, currency, 2).formatted
})

export async function cacheLoginCredentials(
  identifier: string,
  password: string,
  user: Record<string, any>,
  token: string,
): Promise<void> {
  if (!identifier || !password || !user?.id || !token) return

  const salt = randomHex(16)
  const hash = await sha256Hex(`${salt}:${password}`)

  const record: CachedUserCredential = {
    id: Number(user.id),
    name: String(user.name || ''),
    username: String(user.username || '').toLowerCase(),
    email: String(user.email || '').toLowerCase(),
    salt,
    hash,
    user,
    token,
  }

  const idx = offlineState.snapshot.cachedUsers.findIndex((u) => u.id === record.id)
  if (idx >= 0) {
    offlineState.snapshot.cachedUsers[idx] = record
  } else {
    offlineState.snapshot.cachedUsers.push(record)
  }

  persistOfflineState()
}

export async function verifyOfflineLogin(
  identifier: string,
  password: string,
): Promise<{ user: Record<string, any>; token: string } | null> {
  const normalized = identifier.trim().toLowerCase()
  const match = offlineState.snapshot.cachedUsers.find(
    (u) => u.email === normalized || u.username === normalized,
  )
  if (!match) return null

  const candidateHash = await sha256Hex(`${match.salt}:${password}`)
  if (candidateHash !== match.hash) return null

  return {
    user: match.user,
    token: match.token,
  }
}

export function getCachedUserByToken(token?: string | null): Record<string, any> | null {
  if (!token) {
    return offlineState.snapshot.cachedUsers[0]?.user ?? null
  }
  const clean = token.replace(/^Bearer\s+/i, '').trim()
  const match = offlineState.snapshot.cachedUsers.find((u) => u.token === clean)
  return match?.user ?? offlineState.snapshot.cachedUsers[0]?.user ?? null
}

function getAllCachedProducts(): any[] {
  const map = new Map<number, any>()
  for (const list of Object.values(offlineState.snapshot.menuProducts || {})) {
    for (const product of list || []) {
      map.set(Number(product.id), product)
    }
  }
  return Array.from(map.values())
}

function parseDisplayedPricing(raw: any): Record<string, any> | null {
  if (!raw || typeof raw !== 'string') return null
  try {
    return JSON.parse(raw) as Record<string, any>
  } catch {
    return null
  }
}

function resolveStatusMeta(statusId: string): { id: string; name: string; icon: string; color: string } {
  const map: Record<string, { name: string; icon: string; color: string }> = {
    pending: { name: 'Pending', icon: 'tabler-hourglass', color: '#F59E0B' },
    confirmed: { name: 'Confirmed', icon: 'tabler-check', color: '#3B82F6' },
    preparing: { name: 'Preparing', icon: 'tabler-chef-hat', color: '#8B5CF6' },
    ready: { name: 'Ready', icon: 'tabler-package', color: '#10B981' },
    served: { name: 'Served', icon: 'tabler-brand-airtable', color: '#14B8A6' },
    completed: { name: 'Completed', icon: 'tabler-circle-check', color: '#16A34A' },
    cancelled: { name: 'Cancelled', icon: 'tabler-x', color: '#EF4444' },
  }
  const entry = map[statusId] ?? map.pending!
  return { id: statusId, ...entry }
}

function resolveTypeMeta(typeId: string): { id: string; name: string; icon: string; color: string } {
  const fromConfig = offlineState.snapshot.posConfiguration?.order_types?.find(
    (t: any) => t.id === typeId,
  )
  if (fromConfig) return fromConfig
  const fallback: Record<string, { name: string; icon: string; color: string }> = {
    dine_in: { name: 'Dine-In', icon: 'tabler-brand-airtable', color: '#3867D6' },
    takeaway: { name: 'Takeaway', icon: 'tabler-shopping-bag', color: '#F7B731' },
    pick_up: { name: 'Pick-up', icon: 'tabler-package', color: '#20BF6B' },
  }
  return { id: typeId, ...(fallback[typeId] ?? { name: typeId, icon: 'tabler-receipt', color: '#3B82F6' }) }
}

function resolveTableName(tableId: number | null, branchId?: number): string {
  if (!tableId) return ''
  for (const viewer of Object.values(offlineState.snapshot.tablesViewer || {})) {
    const found = (viewer?.tables || []).find((t: any) => Number(t.id) === Number(tableId))
    if (found) return found.name
  }
  if (branchId && offlineState.snapshot.tablesViewer[String(branchId)]) {
    const found = offlineState.snapshot.tablesViewer[String(branchId)].tables?.find(
      (t: any) => Number(t.id) === Number(tableId),
    )
    if (found) return found.name
  }
  return `Table #${tableId}`
}

function computeOrderAmounts(payload: Record<string, any>, currency: string): {
  items: OfflineOrderRecord['items']
  subtotal: number
  discountAmount: number
  taxTotal: number
  total: number
  precision: number
} {
  const displayed = parseDisplayedPricing(payload.displayed_pricing)
  const products = getAllCachedProducts()
  const precision = Number(displayed?.total?.precision ?? 2)

  const items: OfflineOrderRecord['items'] = (payload.items || []).map((line: any, index: number) => {
    const prod = products.find((p) => Number(p.id) === Number(line.product_id))
    const dispLine = displayed?.items?.find((d: any) => d.line_id === line.line_id)
    const rawUnit = Number(
      dispLine?.unitPrice?.amount ??
        prod?.selling_price?.amount ??
        prod?.price?.amount ??
        0,
    )
    const qty = Number(line.qty || 1)
    const lineSub = Number(dispLine?.subtotal?.amount ?? rawUnit * qty)
    const lineTax = Number(dispLine?.taxTotal?.amount ?? 0)
    const lineTotal = Number(dispLine?.total?.amount ?? lineSub + lineTax)

    return {
      line_id: String(line.line_id || `line-${index + 1}`),
      product_id: Number(line.product_id),
      name: String(prod?.name || `Item #${line.product_id}`),
      qty,
      unit_price: rawUnit,
      subtotal: lineSub,
      tax_total: lineTax,
      total: lineTotal,
      options: line.options || {},
    }
  })

  const subtotal =
    displayed?.subTotal?.amount !== undefined
      ? Number(displayed.subTotal.amount)
      : items.reduce((s, i) => s + i.subtotal, 0)

  let discountAmount = 0
  if (displayed?.discount?.amount?.amount !== undefined) {
    discountAmount = Number(displayed.discount.amount.amount)
  } else if (payload.discount_id) {
    const disc = (offlineState.snapshot.posConfiguration?.discounts || []).find(
      (d: any) => Number(d.id) === Number(payload.discount_id),
    )
    if (disc) {
      const rate = Number(disc.value ?? 0)
      discountAmount = disc.type === 'percent' ? (subtotal * rate) / 100 : Math.min(rate, subtotal)
    }
  }

  const taxTotal =
    displayed?.taxTotal?.amount !== undefined
      ? Number(displayed.taxTotal.amount)
      : items.reduce((s, i) => s + i.tax_total, 0)

  const total =
    displayed?.total?.amount !== undefined
      ? Number(displayed.total.amount)
      : Math.max(0, subtotal - discountAmount + taxTotal)

  return {
    items,
    subtotal: Number(subtotal.toFixed(precision)),
    discountAmount: Number(discountAmount.toFixed(precision)),
    taxTotal: Number(taxTotal.toFixed(precision)),
    total: Number(total.toFixed(precision)),
    precision,
  }
}

export function buildQuoteResponse(payload: Record<string, any>): Record<string, any> {
  const currency = offlineState.snapshot.posConfiguration?.currency || 'BDT'
  const calc = computeOrderAmounts(payload, currency)

  return {
    pricing: {
      items: calc.items.map((item) => ({
        line_id: item.line_id,
        qty: item.qty,
        unitPrice: formatMoney(item.unit_price, currency, calc.precision),
        subtotal: formatMoney(item.subtotal, currency, calc.precision),
        taxTotal: formatMoney(item.tax_total, currency, calc.precision),
        total: formatMoney(item.total, currency, calc.precision),
        taxes: [],
      })),
      subTotal: formatMoney(calc.subtotal, currency, calc.precision),
      taxTotal: formatMoney(calc.taxTotal, currency, calc.precision),
      discount: payload.discount_id
        ? {
            id: payload.discount_id,
            amount: formatMoney(calc.discountAmount, currency, calc.precision),
          }
        : null,
      taxes: [],
      charges: [],
      total: formatMoney(calc.total, currency, calc.precision),
    },
    quote_token: `offline-quote-${createUuid()}`,
    expires_at: new Date(Date.now() + 3600_000).toISOString(),
  }
}

export function createOfflineOrder(payload: Record<string, any>): OfflineOrderRecord {
  const branchId = Number(payload.branch_id || offlineState.snapshot.posConfiguration?.branch_id || 1)
  const currency = offlineState.snapshot.posConfiguration?.currency || 'BDT'
  const seq = offlineState.snapshot.nextOfflineSeq++
  const offlineUuid = createUuid()
  const now = new Date()
  const pad = (n: number) => String(n).padStart(2, '0')
  const orderNumber = `L${pad(seq)}`
  const referenceNo = `OFF-${now.getTime().toString().slice(-6)}-${orderNumber}`

  const calc = computeOrderAmounts(payload, currency)

  const customerList = Object.values(offlineState.snapshot.customers || {}).flat()
  const matchedCustomer = payload.customer_id
    ? customerList.find((c: any) => Number(c.id) === Number(payload.customer_id))
    : null

  const status = payload.submit_action === 'send_to_kitchen' ? 'confirmed' : 'pending'

  const record: OfflineOrderRecord = {
    id: -seq,
    offline_uuid: offlineUuid,
    reference_no: referenceNo,
    order_number: orderNumber,
    branch_id: branchId,
    menu_id: Number(payload.menu_id || offlineState.snapshot.posConfiguration?.menu_id || 1),
    register_id: Number(payload.register_id || offlineState.snapshot.posConfiguration?.register_id || 1),
    session_id: Number(payload.session_id || offlineState.snapshot.posConfiguration?.session_id || 1),
    type: String(payload.type || 'takeaway'),
    submit_action: String(payload.submit_action || 'send_to_kitchen'),
    status,
    payment_status: 'unpaid',
    table_id: payload.type === 'dine_in' && payload.table_id ? Number(payload.table_id) : null,
    waiter_id: payload.waiter_id ? Number(payload.waiter_id) : null,
    customer_id: payload.customer_id ? Number(payload.customer_id) : null,
    customer_name: matchedCustomer?.name || 'Walk-In Customer',
    discount_id: payload.discount_id ? Number(payload.discount_id) : null,
    voucher_code: payload.voucher_code || null,
    guest_count: Number(payload.guest_count || 1),
    notes: payload.notes || null,
    car_plate: payload.car_plate || null,
    car_description: payload.car_description || null,
    scheduled_at: payload.scheduled_at || null,
    release_table: false,
    currency,
    precision: calc.precision,
    subtotal: calc.subtotal,
    discount_amount: calc.discountAmount,
    tax_total: calc.taxTotal,
    total: calc.total,
    paid_amount: 0,
    due_amount: calc.total,
    items: calc.items,
    payments: [],
    payment_mode: null,
    created_at: now.toISOString(),
    time: now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }),
    date: `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`,
  }

  offlineState.pendingOrders.unshift(record)
  if (record.table_id) {
    offlineState.snapshot.tableOverrides[String(record.table_id)] = 'occupied'
  }
  persistOfflineState()

  return record
}

export function findOfflineOrder(idOrRef: string | number): OfflineOrderRecord | null {
  const key = String(idOrRef)
  return (
    offlineState.pendingOrders.find(
      (o) => String(o.id) === key || o.reference_no === key || o.offline_uuid === key,
    ) ?? null
  )
}

export function updateOfflineOrder(
  idOrRef: string | number,
  payload: Record<string, any>,
): OfflineOrderRecord | null {
  const order = findOfflineOrder(idOrRef)
  if (!order) return null

  const calc = computeOrderAmounts(payload, order.currency)
  order.items = calc.items
  order.subtotal = calc.subtotal
  order.discount_amount = calc.discountAmount
  order.tax_total = calc.taxTotal
  order.total = calc.total
  order.due_amount = Math.max(0, Number((calc.total - order.paid_amount).toFixed(order.precision)))
  order.discount_id = payload.discount_id ? Number(payload.discount_id) : null
  order.notes = payload.notes ?? order.notes
  order.guest_count = Number(payload.guest_count || order.guest_count)
  if (payload.submit_action === 'send_to_kitchen' && order.status === 'pending') {
    order.status = 'confirmed'
    order.submit_action = 'send_to_kitchen'
  }
  persistOfflineState()
  return order
}

export function recordOfflinePayment(
  idOrRef: string | number,
  paymentPayload: Record<string, any>,
): OfflineOrderRecord | null {
  const order = findOfflineOrder(idOrRef)
  if (!order) return null

  const incoming: OfflinePaymentEntry[] = (paymentPayload.payments || []).map((p: any) => ({
    method: String(p.method || 'cash'),
    amount: Number(p.amount || 0),
    transaction_id: p.transaction_id || null,
    gift_card_code: p.gift_card_code || null,
  }))

  const addedAmount = incoming.reduce((s, p) => s + p.amount, 0)
  order.payments.push(...incoming)
  order.paid_amount = Number((order.paid_amount + addedAmount).toFixed(order.precision))
  order.due_amount = Math.max(0, Number((order.total - order.paid_amount).toFixed(order.precision)))
  order.payment_mode = paymentPayload.payment_mode || (order.due_amount <= 0 ? 'full' : 'partial')
  if (paymentPayload.customer_given_amount != null) {
    const prevGiven = Number(order.customer_given_amount ?? 0)
    order.customer_given_amount = Number((prevGiven + Number(paymentPayload.customer_given_amount)).toFixed(order.precision))
  }
  if (paymentPayload.change_return != null) {
    const prevChange = Number(order.change_return ?? 0)
    order.change_return = Number((prevChange + Number(paymentPayload.change_return)).toFixed(order.precision))
  }

  if (order.due_amount <= 0.009) {
    order.due_amount = 0
    order.payment_status = 'paid'
    order.status = 'completed'
    order.release_table = true
    if (order.table_id) {
      offlineState.snapshot.tableOverrides[String(order.table_id)] = 'available'
    }
  } else if (order.paid_amount > 0) {
    order.payment_status = 'partially_paid'
  }

  persistOfflineState()
  return order
}

export function cancelOfflineOrder(idOrRef: string | number): boolean {
  const key = String(idOrRef)
  const index = offlineState.pendingOrders.findIndex(
    (o) => String(o.id) === key || o.reference_no === key || o.offline_uuid === key,
  )
  if (index === -1) return false

  const [removed] = offlineState.pendingOrders.splice(index, 1)
  if (removed?.table_id) {
    offlineState.snapshot.tableOverrides[String(removed.table_id)] = 'available'
  }
  persistOfflineState()
  return true
}

export function markTableAvailableOffline(tableId: number): void {
  offlineState.snapshot.tableOverrides[String(tableId)] = 'available'
  for (const order of offlineState.pendingOrders) {
    if (Number(order.table_id) === Number(tableId) && order.status === 'completed') {
      order.release_table = true
    }
  }
  persistOfflineState()
}

export function toActiveOrderResource(order: OfflineOrderRecord): Record<string, any> {
  const nextStatusMap: Record<string, string> = {
    pending: 'confirmed',
    confirmed: 'preparing',
    preparing: 'ready',
    ready: 'served',
    served: 'completed',
  }
  const nextId = nextStatusMap[order.status] ?? null

  return {
    id: order.id,
    reference_no: order.reference_no,
    order_number: order.order_number,
    customer_name: `${order.customer_name} (Offline)`,
    type: resolveTypeMeta(order.type),
    source: null,
    source_badge: { id: 'offline', name: 'Offline Local', color: '#9A3412' },
    previous_status: null,
    status: resolveStatusMeta(order.status),
    next_status: nextId ? resolveStatusMeta(nextId) : null,
    payment_status: {
      id: order.payment_status,
      name:
        order.payment_status === 'paid'
          ? 'Paid'
          : order.payment_status === 'partially_paid'
            ? 'Partially Paid'
            : 'Unpaid',
    },
    total: formatMoney(order.total, order.currency, order.precision),
    due_amount: formatMoney(order.due_amount, order.currency, order.precision),
    allow_refund: false,
    allow_cancel: order.payment_status === 'unpaid',
    allow_update_status: false,
    allow_edit: order.payment_status !== 'paid',
    is_scheduled_order: Boolean(order.scheduled_at),
    is_scheduled_for_today: true,
    scheduled_at: order.scheduled_at,
    table: order.table_id
      ? { id: order.table_id, name: resolveTableName(order.table_id, order.branch_id) }
      : null,
    delivery: null,
    products: {
      count: order.items.reduce((s, i) => s + i.qty, 0),
      names: order.items.map((i) => i.name).join(','),
    },
    time: order.time,
    date: order.date,
  }
}

export function buildOfflineReceiptHtml(order: OfflineOrderRecord): string {
  const shopName = offlineState.snapshot.appSettings?.app_name || 'Biriyani Boithok'
  const branchName =
    offlineState.snapshot.posConfiguration?.branches?.find((b: any) => b.id === order.branch_id)?.name ||
    'RN Road'
  const rows = order.items
    .map(
      (item) => `
      <tr>
        <td style="padding:4px 0;">${item.name}</td>
        <td style="text-align:center;">${item.qty}</td>
        <td style="text-align:right;">${formatMoney(item.total, order.currency, order.precision).formatted}</td>
      </tr>`,
    )
    .join('')

  return `<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <title>${shopName} - ${order.order_number}</title>
  <style>
    body { font-family: Arial, sans-serif; width: 76mm; margin: 8px auto; color: #111; font-size: 13px; }
    h2 { margin: 0; font-size: 17px; text-align: center; }
    p.meta { margin: 3px 0; text-align: center; font-size: 12px; color: #333; }
    table { width: 100%; border-collapse: collapse; margin: 10px 0; border-top: 1px dashed #666; border-bottom: 1px dashed #666; }
    th { text-align: left; font-size: 12px; padding: 5px 0; border-bottom: 1px solid #ccc; }
    .totals { width: 100%; font-size: 13px; }
    .totals div { display: flex; justify-content: space-between; margin: 3px 0; }
    .grand { font-weight: 700; font-size: 15px; border-top: 1px solid #111; padding-top: 4px; margin-top: 4px; }
  </style>
</head>
<body>
  <h2>${shopName}</h2>
  <p class="meta">${branchName} (Offline Bill)</p>
  <p class="meta">Order #${order.order_number} · ${order.reference_no}</p>
  <p class="meta">${order.date} ${order.time}</p>
  <table>
    <thead>
      <tr><th>Item</th><th style="text-align:center;">Qty</th><th style="text-align:right;">Total</th></tr>
    </thead>
    <tbody>${rows}</tbody>
  </table>
  <div class="totals">
    <div><span>Subtotal</span><span>${formatMoney(order.subtotal, order.currency, order.precision).formatted}</span></div>
    ${order.discount_amount > 0 ? `<div><span>Discount</span><span>-${formatMoney(order.discount_amount, order.currency, order.precision).formatted}</span></div>` : ''}
    <div class="grand"><span>Total</span><span>${formatMoney(order.total, order.currency, order.precision).formatted}</span></div>
    <div><span>Status</span><span>${order.payment_status.toUpperCase()}</span></div>
  </div>
</body>
</html>`
}

export async function pullDataToHostinger(token?: string | null, locale = 'en'): Promise<TransferSummaryState> {
  if (offlineState.syncing) {
    return offlineState.transferSummary
  }

  const bridge = getDesktopBridge()
  const onlineNow = bridge ? await bridge.checkOnline() : navigator.onLine
  if (!onlineNow) {
    throw new Error('offline_no_connection')
  }

  const queueSnapshot = [...offlineState.pendingOrders]
  const currency = offlineState.snapshot.posConfiguration?.currency || 'BDT'

  if (queueSnapshot.length === 0) {
    offlineState.transferSummary = {
      open: true,
      ordersTransferred: 0,
      ordersSkipped: 0,
      paymentsTransferred: 0,
      totalAmount: 0,
      formattedTotal: formatMoney(0, currency, 2).formatted,
      paidAmount: 0,
      formattedPaid: formatMoney(0, currency, 2).formatted,
      clearedLocal: true,
      failed: [],
      syncedAt: new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }),
    }
    return offlineState.transferSummary
  }

  offlineState.syncing = true
  try {
    const payload = {
      orders: queueSnapshot.map((order) => ({
        offline_uuid: order.offline_uuid,
        branch_id: order.branch_id,
        menu_id: order.menu_id,
        register_id: order.register_id,
        session_id: order.session_id,
        type: order.type,
        submit_action: order.submit_action,
        status: order.status,
        table_id: order.table_id,
        waiter_id: order.waiter_id,
        customer_id: order.customer_id,
        discount_id: order.discount_id,
        voucher_code: order.voucher_code,
        guest_count: order.guest_count,
        notes: order.notes,
        car_plate: order.car_plate,
        car_description: order.car_description,
        scheduled_at: order.scheduled_at,
        release_table: order.release_table,
        items: order.items.map((item) => ({
          line_id: item.line_id,
          product_id: item.product_id,
          qty: item.qty,
          options: item.options || {},
        })),
        payment_mode: order.payment_mode,
        payments: order.payments,
        customer_given_amount: order.customer_given_amount ?? null,
        change_return: order.change_return ?? null,
      })),
    }

    let body: Record<string, any>

    if (bridge && isOfflineShell()) {
      const result = await bridge.syncRemote('/api/v1/pos/sync-offline', token ?? null, payload, locale)
      if (!result.ok) {
        const msg = result.data?.message || `Sync failed (HTTP ${result.status})`
        throw new Error(msg)
      }
      body = result.data?.body || result.data
    } else {
      const response = await http.post('/v1/pos/sync-offline', payload)
      body = response.data.body
    }

    const syncedSet = new Set<string>(Array.isArray(body?.synced_uuids) ? body.synced_uuids : [])
    offlineState.pendingOrders = offlineState.pendingOrders.filter(
      (order) => !syncedSet.has(order.offline_uuid),
    )

    if (offlineState.pendingOrders.length === 0) {
      offlineState.snapshot.tableOverrides = {}
    }

    persistOfflineState()
    offlineState.isOnline = true

    offlineState.transferSummary = {
      open: true,
      ordersTransferred: Number(body?.orders_transferred ?? 0),
      ordersSkipped: Number(body?.orders_skipped ?? 0),
      paymentsTransferred: Number(body?.payments_transferred ?? 0),
      totalAmount: Number(body?.total_amount ?? 0),
      formattedTotal: String(
        body?.formatted_total || formatMoney(Number(body?.total_amount ?? 0), currency, 2).formatted,
      ),
      paidAmount: Number(body?.paid_amount ?? 0),
      formattedPaid: String(
        body?.formatted_paid || formatMoney(Number(body?.paid_amount ?? 0), currency, 2).formatted,
      ),
      clearedLocal: syncedSet.size > 0 && offlineState.pendingOrders.length === 0,
      failed: Array.isArray(body?.failed) ? body.failed : [],
      syncedAt: new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }),
    }

    return offlineState.transferSummary
  } finally {
    offlineState.syncing = false
  }
}

export function warmPosOfflineSnapshot(branchId: number | null, menuId: number | null): void {
  if (!offlineState.isOnline || isOfflineShell()) return

  try {
    const appStore = useAppStore()
    if (!offlineState.snapshot.appSettings && appStore.settings && Object.keys(appStore.settings).length > 0) {
      offlineState.snapshot.appSettings = JSON.parse(JSON.stringify(appStore.settings))
      persistOfflineState()
    }
    if (!offlineState.snapshot.appTranslations && appStore.translations && Object.keys(appStore.translations).length > 0) {
      offlineState.snapshot.appTranslations = JSON.parse(JSON.stringify(appStore.translations))
      persistOfflineState()
    }
  } catch {
    // Ignore store access issues during unit tests
  }

  if (branchId) {
    void http.get('/v1/tables/viewer', { params: { branch_id: branchId } }).catch(() => undefined)
    void http.get('/v1/orders/active', { params: { branch_id: branchId } }).catch(() => undefined)
    void http
      .get('/v1/pos/viewer/customers', { params: { branch_id: branchId, per_page: 100 } })
      .catch(() => undefined)
  }

  if (menuId) {
    void http
      .get(`/v1/pos/viewer/menu-items/${menuId}/products`, { params: { per_page: 200 } })
      .catch(() => undefined)
  }
}
