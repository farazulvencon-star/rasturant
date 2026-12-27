import axios, { type AxiosAdapter, type AxiosInstance, type AxiosRequestConfig, type AxiosResponse } from 'axios'
import { isOfflineShell } from './desktopBridge'
import {
  buildOfflineReceiptHtml,
  buildQuoteResponse,
  cacheLoginCredentials,
  cancelOfflineOrder,
  createOfflineOrder,
  findOfflineOrder,
  formatMoney,
  getCachedUserByToken,
  markNetworkStatus,
  markTableAvailableOffline,
  offlineState,
  persistOfflineState,
  recordOfflinePayment,
  toActiveOrderResource,
  updateOfflineOrder,
  verifyOfflineLogin,
} from './offlineStore'

const transientLoginSecrets = new WeakMap<
  object,
  { identifier: string; password: string }
>()

function normalizePath(url = ''): string {
  const withoutBase = url.replace(/^https?:\/\/[^/]+/i, '').replace(/^\/api(?=\/)/i, '')
  const qIndex = withoutBase.indexOf('?')
  return qIndex >= 0 ? withoutBase.slice(0, qIndex) : withoutBase
}

function parseQuery(url = '', params?: Record<string, any>): Record<string, any> {
  const merged: Record<string, any> = { ...(params || {}) }
  const qIndex = url.indexOf('?')
  if (qIndex >= 0) {
    const search = new URLSearchParams(url.slice(qIndex + 1))
    for (const [key, val] of search.entries()) {
      const cleanKey = key.replace(/\[\]$/, '')
      if (key.endsWith('[]')) {
        merged[cleanKey] = [...(merged[cleanKey] || []), val]
      } else {
        merged[cleanKey] = val
      }
    }
  }
  return merged
}

function parseBody(data: any): Record<string, any> {
  if (!data) return {}
  if (typeof data === 'string') {
    try {
      return JSON.parse(data) as Record<string, any>
    } catch {
      return {}
    }
  }
  return data as Record<string, any>
}

function okResponse(config: AxiosRequestConfig, body: any, message = ''): AxiosResponse {
  return {
    data: { body, message },
    status: 200,
    statusText: 'OK',
    headers: {},
    config: config as any,
  }
}

function errorResponse(
  config: AxiosRequestConfig,
  status: number,
  message: string,
  errors: Record<string, any> = {},
): never {
  const err: any = new Error(message)
  err.isAxiosError = true
  err.config = config
  err.response = {
    status,
    statusText: 'Error',
    data: { message, errors },
    headers: {},
    config,
  }
  throw err
}

function captureOnlineSnapshot(config: AxiosRequestConfig, response: AxiosResponse): void {
  const method = (config.method || 'get').toUpperCase()
  const path = normalizePath(config.url)
  const query = parseQuery(config.url, config.params)
  const body = response.data?.body

  if (method === 'POST' && path === '/v1/auth/login') {
    const creds = transientLoginSecrets.get(config)
    if (creds && body?.user && body?.token) {
      void cacheLoginCredentials(creds.identifier, creds.password, body.user, body.token)
    }
    return
  }

  if (!body || method !== 'GET') return

  if (path === '/v1/app/boot-meta') {
    offlineState.snapshot.appBootMeta = body
    persistOfflineState()
  } else if (path === '/v1/app/settings') {
    offlineState.snapshot.appSettings = body
    persistOfflineState()
  } else if (path === '/v1/app/translations') {
    offlineState.snapshot.appTranslations = body
    persistOfflineState()
  } else if (path === '/v1/preferences') {
    offlineState.snapshot.userPreferences = body
    persistOfflineState()
  } else if (path === '/v1/pos/viewer/configuration') {
    offlineState.snapshot.posConfiguration = body
    persistOfflineState()
  } else if (/^\/v1\/pos\/viewer\/menu-items\/\d+$/.test(path)) {
    const menuId = path.split('/').pop()!
    offlineState.snapshot.menuItems[menuId] = body
    persistOfflineState()
  } else if (/^\/v1\/pos\/viewer\/menu-items\/\d+\/categories$/.test(path)) {
    const parts = path.split('/')
    const menuId = parts[parts.length - 2]!
    offlineState.snapshot.menuCategories[menuId] = body.categories || []
    persistOfflineState()
  } else if (/^\/v1\/pos\/viewer\/menu-items\/\d+\/products$/.test(path)) {
    const parts = path.split('/')
    const menuId = parts[parts.length - 2]!
    const incoming = body.data || []
    if (!query.search && !(query.category_ids?.length > 0)) {
      const existing = offlineState.snapshot.menuProducts[menuId] || []
      const merged = new Map<number, any>()
      if (Number(query.page || 1) > 1) {
        for (const p of existing) merged.set(Number(p.id), p)
      }
      for (const p of incoming) merged.set(Number(p.id), p)
      offlineState.snapshot.menuProducts[menuId] = Array.from(merged.values())
      persistOfflineState()
    }
  } else if (path === '/v1/pos/viewer/customers') {
    if (!query.search) {
      const bKey = String(query.branch_id || 'default')
      offlineState.snapshot.customers[bKey] = body.data || []
      persistOfflineState()
    }
  } else if (path === '/v1/tables/viewer') {
    const bKey = String(query.branch_id || offlineState.snapshot.posConfiguration?.branch_id || 1)
    if (!query.search && !query.floors?.length && !query.zones?.length && !query.statuses?.length) {
      offlineState.snapshot.tablesViewer[bKey] = body
      persistOfflineState()
    }
  } else if (/^\/v1\/orders\/[^/]+\/payments\/meta$/.test(path)) {
    const bId = String(offlineState.snapshot.posConfiguration?.branch_id || 1)
    if (Array.isArray(body.payment_methods)) {
      offlineState.snapshot.paymentMethodsByBranch[bId] = body.payment_methods
    }
    if (Array.isArray(body.quick_pay_amounts)) {
      offlineState.snapshot.quickPayAmounts = body.quick_pay_amounts
    }
    persistOfflineState()
  } else if (path === '/v1/orders/active') {
    offlineState.snapshot.activeOrdersSnapshot = body.data || []
    persistOfflineState()
  } else if (path === '/v1/orders/upcoming') {
    offlineState.snapshot.upcomingOrdersSnapshot = body.data || []
    persistOfflineState()
  }
}

function mergePendingWithOnline(config: AxiosRequestConfig, response: AxiosResponse): void {
  if (offlineState.pendingOrders.length === 0) return

  const method = (config.method || 'get').toUpperCase()
  if (method !== 'GET') return

  const path = normalizePath(config.url)
  if (path === '/v1/orders/active' && response.data?.body?.data) {
    const localRows = offlineState.pendingOrders
      .filter((o) => o.payment_status !== 'paid' || o.status !== 'completed')
      .map(toActiveOrderResource)
    if (localRows.length > 0) {
      response.data.body.data = [...localRows, ...response.data.body.data]
    }
  } else if (path === '/v1/tables/viewer' && Array.isArray(response.data?.body?.tables)) {
    applyOfflineTableOverrides(response.data.body.tables)
  }
}

function applyOfflineTableOverrides(tables: any[]): void {
  const overrides = offlineState.snapshot.tableOverrides || {}
  for (const table of tables) {
    const localOrder = offlineState.pendingOrders.find(
      (o) =>
        Number(o.table_id) === Number(table.id) &&
        !(o.status === 'completed' && o.payment_status === 'paid') &&
        !o.release_table,
    )
    const override = overrides[String(table.id)]
    if (localOrder) {
      table.status = { id: 'occupied', name: 'Occupied', color: '#EF4444' }
    } else if (override === 'cleaning') {
      table.status = { id: 'cleaning', name: 'Cleaning', color: '#F59E0B' }
    } else if (override === 'available') {
      table.status = { id: 'available', name: 'Available', color: '#16A34A' }
    }
  }
}

async function resolveOfflineRequest(config: AxiosRequestConfig): Promise<AxiosResponse> {
  const method = (config.method || 'get').toUpperCase()
  const path = normalizePath(config.url)
  const query = parseQuery(config.url, config.params)
  const payload = parseBody(config.data)
  const snap = offlineState.snapshot

  // Auth endpoints
  if (method === 'POST' && path === '/v1/auth/login') {
    const result = await verifyOfflineLogin(
      String(payload.identifier || ''),
      String(payload.password || ''),
    )
    if (!result) {
      errorResponse(config, 422, 'Invalid credentials or account not yet cached on this PC.', {
        identifier: ['Invalid username/email or password for offline login.'],
      })
    }
    return okResponse(config, {
      user: result.user,
      token: result.token,
      token_expires_at: null,
    })
  }

  if (method === 'POST' && path === '/v1/auth/check') {
    const authHeader = (config.headers as any)?.Authorization as string | undefined
    const cachedUser = getCachedUserByToken(authHeader)
    if (!cachedUser) {
      errorResponse(config, 401, 'No cached session available offline.')
    }
    return okResponse(config, { user: cachedUser })
  }

  if (method === 'POST' && path === '/v1/auth/logout') {
    return okResponse(config, { success: true }, 'Logged out')
  }

  // App Boot endpoints
  if (method === 'GET' && path === '/v1/app/boot-meta') {
    return okResponse(
      config,
      snap.appBootMeta || { settings_version: 'offline', translations_version: 'offline' },
    )
  }

  if (method === 'GET' && path === '/v1/app/settings') {
    return okResponse(
      config,
      snap.appSettings || {
        app_name: 'Biriyani Boithok',
        default_currency: 'BDT',
        default_locale: 'en',
        supported_locales: ['en'],
      },
    )
  }

  if (method === 'GET' && path === '/v1/app/translations') {
    return okResponse(config, snap.appTranslations || {})
  }

  if (method === 'GET' && path === '/v1/preferences') {
    return okResponse(config, snap.userPreferences || {})
  }

  if (method === 'PUT' && path.startsWith('/v1/preferences/')) {
    return okResponse(config, { success: true })
  }

  if (method === 'GET' && path === '/v1/notifications/unread-count') {
    return okResponse(config, { count: 0 })
  }

  // POS Viewer configuration & catalog
  if (method === 'GET' && path === '/v1/pos/viewer/configuration') {
    if (!snap.posConfiguration) {
      errorResponse(config, 503, 'POS configuration is not cached yet. Connect once to sync menu.')
    }
    return okResponse(config, snap.posConfiguration)
  }

  if (method === 'GET' && /^\/v1\/pos\/viewer\/menu-items\/\d+$/.test(path)) {
    const menuId = path.split('/').pop()!
    const cached = snap.menuItems[menuId]
    if (cached) return okResponse(config, cached)

    const categories = snap.menuCategories[menuId] || []
    const products = snap.menuProducts[menuId] || []
    return okResponse(config, {
      categories,
      products: {
        data: products.slice(0, 24),
        pagination: {
          current_page: 1,
          last_page: Math.max(1, Math.ceil(products.length / 24)),
          per_page: 24,
          total: products.length,
        },
      },
    })
  }

  if (method === 'GET' && /^\/v1\/pos\/viewer\/menu-items\/\d+\/categories$/.test(path)) {
    const parts = path.split('/')
    const menuId = parts[parts.length - 2]!
    return okResponse(config, { categories: snap.menuCategories[menuId] || [] })
  }

  if (method === 'GET' && /^\/v1\/pos\/viewer\/menu-items\/\d+\/products$/.test(path)) {
    const parts = path.split('/')
    const menuId = parts[parts.length - 2]!
    let products = [...(snap.menuProducts[menuId] || [])]

    const search = String(query.search || '').trim().toLowerCase()
    if (search) {
      products = products.filter((p) => String(p.name || '').toLowerCase().includes(search))
    }

    const categoryIds: number[] = Array.isArray(query.category_ids)
      ? query.category_ids.map(Number)
      : query.category_ids
        ? [Number(query.category_ids)]
        : []
    if (categoryIds.length > 0) {
      products = products.filter((p) =>
        (p.category_ids || p.categories?.map((c: any) => c.id) || []).some((cid: any) =>
          categoryIds.includes(Number(cid)),
        ),
      )
    }

    const page = Math.max(1, Number(query.page || 1))
    const perPage = Math.max(1, Number(query.per_page || 24))
    const slice = products.slice((page - 1) * perPage, page * perPage)

    return okResponse(config, {
      data: slice,
      pagination: {
        current_page: page,
        last_page: Math.max(1, Math.ceil(products.length / perPage)),
        per_page: perPage,
        total: products.length,
      },
    })
  }

  if (method === 'GET' && path === '/v1/pos/viewer/customers') {
    const bKey = String(query.branch_id || snap.posConfiguration?.branch_id || 1)
    let list = [...(snap.customers[bKey] || [])]
    const search = String(query.search || '').trim().toLowerCase()
    if (search) {
      list = list.filter(
        (c) =>
          String(c.name || '').toLowerCase().includes(search) ||
          String(c.phone || '').toLowerCase().includes(search),
      )
    }
    return okResponse(config, {
      data: list,
      pagination: { current_page: 1, last_page: 1, per_page: 20, total: list.length },
    })
  }

  // Tables Viewer
  if (method === 'GET' && path === '/v1/tables/viewer') {
    const bKey = String(query.branch_id || snap.posConfiguration?.branch_id || 1)
    const viewer = snap.tablesViewer[bKey] || Object.values(snap.tablesViewer)[0] || {
      tables: [],
      filters: { floors: [], zones: [], statuses: [] },
    }
    const tables = JSON.parse(JSON.stringify(viewer.tables || []))
    applyOfflineTableOverrides(tables)

    let filtered = tables
    const search = String(query.search || '').trim().toLowerCase()
    if (search) {
      filtered = filtered.filter((t: any) => String(t.name || '').toLowerCase().includes(search))
    }

    return okResponse(config, {
      tables: filtered,
      filters: viewer.filters || { floors: [], zones: [], statuses: [] },
    })
  }

  if (method === 'GET' && /^\/v1\/tables\/viewer\/\d+$/.test(path)) {
    const tableId = Number(path.split('/').pop())
    const allTables = Object.values(snap.tablesViewer).flatMap((v: any) => v?.tables || [])
    const rawTable = allTables.find((t: any) => Number(t.id) === tableId)
    const tableCopy = rawTable
      ? JSON.parse(JSON.stringify(rawTable))
      : { id: tableId, name: `Table ${tableId}`, status: { id: 'available', name: 'Available' } }

    applyOfflineTableOverrides([tableCopy])
    const activeOrders = offlineState.pendingOrders
      .filter(
        (o) =>
          Number(o.table_id) === tableId &&
          !(o.status === 'completed' && o.payment_status === 'paid'),
      )
      .map(toActiveOrderResource)

    return okResponse(config, {
      table: {
        ...tableCopy,
        orders: activeOrders,
        active_order: activeOrders[0] || null,
      },
      meta: {
        waiters: snap.posConfiguration?.waiters || [],
      },
    })
  }

  if (method === 'PATCH' && /^\/v1\/tables\/viewer\/\d+\/make-available$/.test(path)) {
    const parts = path.split('/')
    const tableId = Number(parts[parts.length - 2])
    markTableAvailableOffline(tableId)
    return okResponse(config, { success: true }, 'Table marked available offline.')
  }

  // Orders Quote / Store / Update
  if (method === 'POST' && /^\/v1\/orders(\/\d+)?\/quote$/.test(path)) {
    return okResponse(config, buildQuoteResponse(payload))
  }

  if (method === 'POST' && path === '/v1/orders') {
    const order = createOfflineOrder(payload)
    return okResponse(
      config,
      { id: order.id, order_id: order.reference_no },
      `Order #${order.order_number} saved locally (Offline)`,
    )
  }

  if (method === 'PUT' && /^\/v1\/orders\/[^/]+$/.test(path)) {
    const orderId = path.split('/').pop()!
    const updated = updateOfflineOrder(orderId, payload)
    if (!updated) {
      errorResponse(config, 404, 'Offline order not found.')
    }
    return okResponse(
      config,
      { id: updated.id, order_id: updated.reference_no },
      `Order #${updated.order_number} updated locally`,
    )
  }

  if (method === 'GET' && path === '/v1/orders/active') {
    let rows = offlineState.pendingOrders
      .filter((o) => o.payment_status !== 'paid' || o.status !== 'completed')
      .map(toActiveOrderResource)

    const search = String(query.search || '').trim().toLowerCase()
    if (search) {
      rows = rows.filter(
        (r) =>
          r.order_number.toLowerCase().includes(search) ||
          r.reference_no.toLowerCase().includes(search) ||
          (r.table?.name || '').toLowerCase().includes(search),
      )
    }

    return okResponse(config, {
      data: rows,
      pagination: { current_page: 1, last_page: 1, per_page: 10, total: rows.length },
      filters: {
        statuses: [],
        order_types: snap.posConfiguration?.order_types || [],
        payment_statuses: [
          { id: 'unpaid', name: 'Unpaid' },
          { id: 'paid', name: 'Paid' },
          { id: 'partially_paid', name: 'Partially Paid' },
        ],
      },
    })
  }

  if (method === 'GET' && path === '/v1/orders/upcoming') {
    return okResponse(config, {
      data: [],
      pagination: { current_page: 1, last_page: 1, per_page: 10, total: 0 },
      filters: { statuses: [], order_types: [], payment_statuses: [] },
    })
  }

  if (method === 'GET' && /^\/v1\/orders\/[^/]+\/show$/.test(path)) {
    const parts = path.split('/')
    const idOrRef = parts[parts.length - 2]!
    const order = findOfflineOrder(idOrRef)
    if (!order) errorResponse(config, 404, 'Order details unavailable offline.')

    return okResponse(config, {
      ...toActiveOrderResource(order),
      subtotal: formatMoney(order.subtotal, order.currency, order.precision),
      total: formatMoney(order.total, order.currency, order.precision),
      due_amount: formatMoney(order.due_amount, order.currency, order.precision),
      guest_count: order.guest_count,
      notes: order.notes,
      products: order.items.map((item) => ({
        id: item.product_id,
        name: item.name,
        quantity: item.qty,
        unit_price: formatMoney(item.unit_price, order.currency, order.precision),
        total: formatMoney(item.total, order.currency, order.precision),
      })),
      payments: order.payments.map((p, idx) => ({
        id: idx + 1,
        method: { id: p.method, name: p.method.toUpperCase() },
        amount: formatMoney(p.amount, order.currency, order.precision),
      })),
    })
  }

  if (method === 'GET' && /^\/v1\/orders\/[^/]+\/payments\/meta$/.test(path)) {
    const parts = path.split('/')
    const idOrRef = parts[parts.length - 3]!
    const order = findOfflineOrder(idOrRef)
    if (!order) errorResponse(config, 404, 'Order unavailable offline for payment.')

    const bKey = String(order.branch_id)
    const methods = snap.paymentMethodsByBranch[bKey] || [{ id: 'cash', name: 'Cash' }]

    return okResponse(config, {
      payment_methods: methods,
      payment_modes: [
        { id: 'full', name: 'Full Payment' },
        { id: 'partial', name: 'Partial Payment' },
      ],
      quick_pay_amounts: snap.quickPayAmounts || [10, 20, 50, 100, 500, 1000],
      order: {
        id: order.id,
        reference_no: order.reference_no,
        order_number: order.order_number,
        precision: order.precision,
        subtotal: formatMoney(order.subtotal, order.currency, order.precision),
        discount: order.discount_amount
          ? formatMoney(order.discount_amount, order.currency, order.precision)
          : null,
        total: formatMoney(order.total, order.currency, order.precision),
        due_amount: formatMoney(order.due_amount, order.currency, order.precision),
        taxes: [],
        charges: [],
      },
    })
  }

  if (method === 'POST' && /^\/v1\/orders\/[^/]+\/payments$/.test(path)) {
    const parts = path.split('/')
    const idOrRef = parts[parts.length - 2]!
    const updated = recordOfflinePayment(idOrRef, payload)
    if (!updated) errorResponse(config, 404, 'Offline order not found.')

    return okResponse(config, { success: true }, 'Payment recorded locally (Offline)')
  }

  if (method === 'POST' && /^\/v1\/orders\/[^/]+\/cancel$/.test(path)) {
    const parts = path.split('/')
    const idOrRef = parts[parts.length - 2]!
    cancelOfflineOrder(idOrRef)
    return okResponse(config, { success: true }, 'Offline order cancelled')
  }

  if (method === 'GET' && /^\/v1\/orders\/[^/]+\/print$/.test(path)) {
    const parts = path.split('/')
    const idOrRef = parts[parts.length - 2]!
    const order = findOfflineOrder(idOrRef)
    if (!order) errorResponse(config, 404, 'Order unavailable for offline print.')

    return okResponse(config, {
      branch_id: order.branch_id,
      register_id: order.register_id,
      branches: snap.posConfiguration?.branches || [],
      registers: snap.posConfiguration?.registers || [],
      contents: [
        {
          id: 1,
          label: 'Bill / Receipt',
          type: { id: 'bill', name: 'Bill' },
        },
      ],
      agent: null,
    })
  }

  if (method === 'GET' && /^\/v1\/orders\/[^/]+\/print\/[^/]+\/preview$/.test(path)) {
    const parts = path.split('/')
    const idOrRef = parts[parts.length - 4]!
    const order = findOfflineOrder(idOrRef)
    if (!order) errorResponse(config, 404, 'Order unavailable for offline print.')

    return okResponse(config, {
      content: buildOfflineReceiptHtml(order),
      printer: null,
    })
  }

  errorResponse(config, 503, 'Offline mode active. This action requires Wi-Fi connection.')
}

export function installOfflineAdapter(httpInstance: AxiosInstance): void {
  const defaultAdapter = axios.getAdapter(httpInstance.defaults.adapter || axios.defaults.adapter) as AxiosAdapter

  httpInstance.interceptors.request.use((config) => {
    const path = normalizePath(config.url)
    if ((config.method || 'get').toUpperCase() === 'POST' && path === '/v1/auth/login') {
      const body = parseBody(config.data)
      if (body.identifier && body.password) {
        transientLoginSecrets.set(config, {
          identifier: String(body.identifier),
          password: String(body.password),
        })
      }
    }
    return config
  })

  httpInstance.defaults.adapter = async (config) => {
    const path = normalizePath(config.url)

    // In Electron offline local shell, serve offline APIs immediately without hitting 127.0.0.1/api
    if (isOfflineShell() && path !== '/v1/pos/sync-offline') {
      markNetworkStatus(false)
      return resolveOfflineRequest(config)
    }

    try {
      const response = await defaultAdapter(config)
      markNetworkStatus(true)
      captureOnlineSnapshot(config, response)
      mergePendingWithOnline(config, response)
      return response
    } catch (error: any) {
      const isNetworkFailure =
        !error?.response ||
        error?.code === 'ERR_NETWORK' ||
        error?.message === 'Network Error' ||
        (typeof navigator !== 'undefined' && !navigator.onLine)

      if (!isNetworkFailure || path === '/v1/pos/sync-offline') {
        throw error
      }

      markNetworkStatus(false)
      return resolveOfflineRequest(config)
    }
  }
}
