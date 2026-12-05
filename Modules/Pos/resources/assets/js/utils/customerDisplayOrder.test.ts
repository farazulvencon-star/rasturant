import { describe, expect, it } from 'vitest'
import { mapOrderShowToCustomerDisplayCart } from './customerDisplayOrder'

describe('mapOrderShowToCustomerDisplayCart', () => {
  it('maps a ShowOrderResource payload into CustomerDisplayCart excluding cancelled lines', () => {
    const result = mapOrderShowToCustomerDisplayCart({
      id: 5,
      reference_no: 'ORD-05',
      order_number: '05',
      currency: 'BDT',
      type: { id: 'dine_in', name: 'Dine-In' },
      customer: { id: 1, name: 'Walk-In Customer' },
      subtotal: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
      total: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
      taxes: [{ id: 1, tax_id: 2, name: 'VAT', scope: 'global', amount: { amount: 0, formatted: '৳0.00', currency: 'BDT', precision: 2 } }],
      charges: [],
      discount: null,
      products: [
        {
          id: 10,
          product: { id: 3, name: 'Pakki Biriyani', thumbnail: null },
          status: { id: 'confirmed' },
          quantity: 1,
      unit_price: {
        original: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
        converted: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
      },
      subtotal: {
        original: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
        converted: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
      },
      tax_total: {
        original: { amount: 0, formatted: '৳0.00', currency: 'BDT', precision: 2 },
        converted: { amount: 0, formatted: '৳0.00', currency: 'BDT', precision: 2 },
      },
      total: {
        original: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
        converted: { amount: 280, formatted: '৳280.00', currency: 'BDT', precision: 2 },
      },
          options: [],
          taxes: [],
        },
        {
          id: 11,
          product: { id: 4, name: 'Cancelled Item', thumbnail: null },
          status: { id: 'cancelled' },
          quantity: 1,
          unit_price: { amount: 100, formatted: '৳100.00', currency: 'BDT', precision: 2 },
          subtotal: { amount: 100, formatted: '৳100.00', currency: 'BDT', precision: 2 },
          tax_total: { amount: 0, formatted: '৳0.00', currency: 'BDT', precision: 2 },
          total: { amount: 100, formatted: '৳100.00', currency: 'BDT', precision: 2 },
          options: [],
          taxes: [],
        },
      ],
    })

    expect(result).not.toBeNull()
    expect(result?.orderReference).toBe('ORD-05')
    expect(result?.quantity).toBe(1)
    expect(result?.items).toHaveLength(1)
    expect(result?.items[0]?.item.name).toBe('Pakki Biriyani')
    expect(result?.orderType.name).toBe('Dine-In')
    expect(result?.customer?.name).toBe('Walk-In Customer')
  })

  it('returns null for empty or cancelled-only orders', () => {
    expect(mapOrderShowToCustomerDisplayCart(null)).toBeNull()
    expect(
      mapOrderShowToCustomerDisplayCart({
        products: [],
        total: { amount: 0, formatted: '৳0.00' },
        subtotal: { amount: 0, formatted: '৳0.00' },
      }),
    ).toBeNull()
  })
})
