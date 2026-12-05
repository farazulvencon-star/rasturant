import type { CustomerDisplayCart } from '@/modules/pos/contracts/customerDisplay'

function asMoney(value: any, fallbackCurrency = 'BDT') {
  const raw = value?.converted ?? value?.original ?? value
  if (raw && typeof raw.amount === 'number' && typeof raw.formatted === 'string') {
    return raw
  }
  return {
    amount: 0,
    formatted: '0.00',
    currency: fallbackCurrency,
    precision: 2,
  }
}

/**
 * Map a loaded order payload (`/v1/orders/{id}/show`) into the CustomerDisplayCart shape
 * so the Customer Display can show active unpaid orders or the order being inspected/paid
 * whenever the POS register cart itself is empty.
 */
export function mapOrderShowToCustomerDisplayCart(
  order: Record<string, any> | null | undefined,
): CustomerDisplayCart | null {
  if (!order || !Array.isArray(order.products) || !order.total || !order.subtotal) {
    return null
  }

  const currency = typeof order.currency === 'string' ? order.currency : 'BDT'
  const items = order.products
    .filter(
      (line: any) => !['cancelled', 'refunded'].includes(String(line?.status?.id ?? '')),
    )
    .map((line: any) => ({
      id: String(line.id),
      item: {
        name: String(line.product?.name ?? ''),
        thumbnail: line.product?.thumbnail?.url ?? null,
      },
      qty: Number(line.quantity ?? 0),
      unitPrice: asMoney(line.unit_price, currency),
      subtotal: asMoney(line.subtotal, currency),
      taxTotal: asMoney(line.tax_total, currency),
      total: asMoney(line.total, currency),
      options: Array.isArray(line.options)
        ? line.options.map((opt: any) => ({
            id: Number(opt.id ?? opt.option_id ?? 0),
            name: String(opt.name ?? ''),
            values: Array.isArray(opt.values)
              ? opt.values.map((val: any) => ({
                  id: Number(val.id ?? 0),
                  label: String(val.label ?? ''),
                  price: asMoney(val.price, currency),
                }))
              : [],
          }))
        : [],
      taxes: Array.isArray(line.taxes)
        ? line.taxes.map((tax: any) => ({
            ...tax,
            scope: tax.scope ?? 'product',
          }))
        : [],
      isGift: false,
    }))

  if (!items.length) {
    return null
  }

  const quantity = items.reduce((sum: number, item: any) => sum + item.qty, 0)
  const globalTaxes = Array.isArray(order.taxes)
    ? order.taxes
        .filter((tax: any) => (tax?.scope ?? 'global') !== 'product')
        .map((tax: any) => ({
          ...tax,
          scope: 'global' as const,
        }))
    : []

  const charges = Array.isArray(order.charges)
    ? order.charges.map((charge: any) => ({
        code: String(charge.code ?? charge.id ?? ''),
        name: String(charge.name ?? ''),
        amount: asMoney(charge.amount, currency),
      }))
    : []

  const discount = order.discount?.amount
    ? {
        id: Number(order.discount.id ?? 0),
        name: order.discount.name ?? null,
        value: asMoney(order.discount.amount, currency),
      }
    : null

  return {
    items,
    quantity,
    subTotal: asMoney(order.subtotal, currency),
    total: asMoney(order.total, currency),
    taxes: globalTaxes,
    charges,
    discount,
    orderType: {
      id: order.type?.id ?? null,
      name: order.type?.name ?? null,
    },
    customer: order.customer?.name
      ? {
          name: String(order.customer.name),
          tier: null,
          points: null,
        }
      : {
          name: 'Walk-In Customer',
          tier: null,
          points: null,
        },
    orderReference: order.reference_no || (order.order_number ? `#${order.order_number}` : null),
    orderNumber: order.order_number ? String(order.order_number) : null,
    tableName: order.table?.name ? String(order.table.name) : null,
    orderStatus: order.status
      ? { id: order.status.id ?? null, name: order.status.name ?? null }
      : null,
    paymentStatus: order.payment_status
      ? { id: order.payment_status.id ?? null, name: order.payment_status.name ?? null }
      : null,
  }
}
