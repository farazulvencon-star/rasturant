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
  wifi: { ssid: string; password: string | null; qr: string } | null
  whatsapp_url: string | null
  review_url: string | null
  bill: TableHubBill | null
  payment_block: string | null
  payment: TableHubPayment | null
}

export interface TableQrCards {
  wifi: TableHub['wifi']
  tables: { id: number; name: string; branch: string | null; link: string }[]
}
