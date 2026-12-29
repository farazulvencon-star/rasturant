export interface TableHubMoney {
  amount: number
  formatted: string
  currency: string
}

export interface TableHubPayment {
  transaction_id: string
  amount: TableHubMoney
  status: 'paid' | 'pending' | 'failed' | 'review'
}

export interface TableHubBill {
  order_number: string | number | null
  items: { id: number; name: string; quantity: number; total: TableHubMoney }[]
  subtotal: TableHubMoney
  discount: TableHubMoney | null
  charges: { name: string; amount: TableHubMoney }[]
  tax: TableHubMoney
  total: TableHubMoney
  paid: TableHubMoney
  due: TableHubMoney
}

export interface TableHub {
  table: { uuid: string; name: string }
  branch: { name: string }
  ordering_enabled: boolean
  wifi: {
    ssid: string
    password: string | null
    timed: boolean
    scan_to_join: boolean
    login_url: string | null
  } | null
  whatsapp_url: string | null
  review_url: string | null
  bill: TableHubBill | null
  payment_block: string | null
  payment_test_mode: boolean
  payment: TableHubPayment | null
}

export interface TableQrCards {
  mode: 'link' | 'wifi'
  wifi: { ssid: string; password: string | null } | null
  tables: {
    id: number
    name: string
    branch: string | null
    link: string
    short_link: string
    wifi_code: string | null
    router_ready: boolean
  }[]
}

export interface WifiPortalStatus {
  enabled: boolean
  router_online: boolean
  ssid: string | null
  durations: number[]
  state: 'choose' | 'pending' | 'ready' | 'used'
  expires_at: string | null
  available_at: string | null
  table_link: string | null
  login: { url: string; username: string; password: string } | null
}

export interface WifiPortalSetup {
  script: string
  filename: string
  router_online: boolean
  active_devices: number
}
