import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { http } from '@/modules/core/api/http.ts'
import OfflinePullDataControl from '../components/OfflinePullDataControl.vue'
import {
  cacheLoginCredentials,
  cancelOfflineOrder,
  createOfflineOrder,
  markTableAvailableOffline,
  offlineState,
  pullDataToHostinger,
  recordOfflinePayment,
  verifyOfflineLogin,
} from './offlineStore'

vi.mock('vue-toastification', () => ({
  useToast: () => ({ error: vi.fn(), success: vi.fn(), info: vi.fn() }),
}))

describe('POS offline store & Pull Data sync', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    offlineState.pendingOrders = []
    offlineState.snapshot.cachedUsers = []
    offlineState.snapshot.tableOverrides = {}
    offlineState.snapshot.menuProducts = {
      '1': [
        { id: 10, name: 'Kacchi Biriyani', price: { amount: 300 }, selling_price: { amount: 300 } },
        { id: 11, name: 'Hanif Biriyani', price: { amount: 260 }, selling_price: { amount: 260 } },
      ],
    }
    offlineState.snapshot.posConfiguration = {
      branch_id: 1,
      menu_id: 1,
      register_id: 1,
      session_id: 1,
      currency: 'BDT',
      branches: [{ id: 1, name: 'RN Road' }],
      discounts: [{ id: 1, name: '10% Off', type: 'percent', value: 10 }],
      order_types: [{ id: 'dine_in', name: 'Dine-In' }],
    }
    offlineState.transferSummary.open = false
    offlineState.isOnline = true
    vi.restoreAllMocks()
  })

  it('caches and verifies offline password credentials using salted hash', async () => {
    await cacheLoginCredentials(
      'cashier@rnroad.test',
      'Cashier@1234',
      { id: 2, name: 'Cashier', username: 'cashier', email: 'cashier@rnroad.test' },
      'tok-123',
    )

    const valid = await verifyOfflineLogin('cashier', 'Cashier@1234')
    expect(valid?.token).toBe('tok-123')
    expect(valid?.user.username).toBe('cashier')

    const wrong = await verifyOfflineLogin('cashier@rnroad.test', 'WrongPass')
    expect(wrong).toBeNull()
  })

  it('creates, pays, cancels offline orders and updates table state', () => {
    const o1 = createOfflineOrder({
      branch_id: 1,
      menu_id: 1,
      register_id: 1,
      session_id: 1,
      type: 'dine_in',
      submit_action: 'send_to_kitchen',
      table_id: 1,
      items: [{ line_id: 'l1', product_id: 10, qty: 2, options: {} }],
    })

    expect(o1.total).toBe(600)
    expect(o1.due_amount).toBe(600)
    expect(offlineState.snapshot.tableOverrides['1']).toBe('occupied')

    recordOfflinePayment(o1.reference_no, {
      payment_mode: 'full',
      payments: [{ method: 'cash', amount: 600 }],
    })

    expect(o1.payment_status).toBe('paid')
    expect(o1.status).toBe('completed')
    expect(offlineState.snapshot.tableOverrides['1']).toBe('cleaning')

    markTableAvailableOffline(1)
    expect(o1.release_table).toBe(true)
    expect(offlineState.snapshot.tableOverrides['1']).toBe('available')

    const o2 = createOfflineOrder({
      branch_id: 1,
      menu_id: 1,
      register_id: 1,
      session_id: 1,
      type: 'takeaway',
      submit_action: 'hold_order',
      items: [{ line_id: 'l2', product_id: 11, qty: 1, options: {} }],
    })
    expect(offlineState.pendingOrders).toHaveLength(2)
    expect(cancelOfflineOrder(o2.reference_no)).toBe(true)
    expect(offlineState.pendingOrders).toHaveLength(1)
  })

  it('syncs pending orders via Pull Data and clears synced local storage', async () => {
    const o1 = createOfflineOrder({
      branch_id: 1,
      menu_id: 1,
      register_id: 1,
      session_id: 1,
      type: 'takeaway',
      submit_action: 'send_to_kitchen',
      items: [{ line_id: 'l1', product_id: 10, qty: 2, options: {} }],
    })
    recordOfflinePayment(o1.reference_no, {
      payment_mode: 'full',
      payments: [{ method: 'cash', amount: 600 }],
    })

    const postSpy = vi.spyOn(http, 'post').mockResolvedValueOnce({
      data: {
        body: {
          orders_transferred: 1,
          orders_skipped: 0,
          payments_transferred: 1,
          total_amount: 600,
          formatted_total: '৳600.00',
          paid_amount: 600,
          formatted_paid: '৳600.00',
          synced_uuids: [o1.offline_uuid],
          failed: [],
        },
      },
    } as any)

    const summary = await pullDataToHostinger('tok-123', 'en')

    expect(postSpy).toHaveBeenCalledWith(
      '/v1/pos/sync-offline',
      expect.objectContaining({
        orders: expect.arrayContaining([
          expect.objectContaining({ offline_uuid: o1.offline_uuid }),
        ]),
      }),
    )
    expect(summary.ordersTransferred).toBe(1)
    expect(summary.formattedTotal).toBe('৳600.00')
    expect(summary.clearedLocal).toBe(true)
    expect(offlineState.pendingOrders).toHaveLength(0)

    const wrapper = mount(OfflinePullDataControl, {
      global: {
        stubs: {
          VIcon: true,
          VProgressCircular: true,
          VDialog: {
            props: ['modelValue'],
            template: '<div v-if="modelValue"><slot /></div>',
          },
          VCard: { template: '<div><slot /></div>' },
          VCardTitle: { template: '<div><slot /></div>' },
          VCardText: { template: '<div><slot /></div>' },
          VCardActions: { template: '<div><slot /></div>' },
          VBtn: { template: '<button><slot /></button>' },
        },
      },
    })
    await flushPromises()
    expect(wrapper.text()).toContain('Pull Data — Transfer Summary')
    expect(wrapper.text()).toContain('৳600.00')
    expect(wrapper.text()).toContain('Hostinger database updated and local storage cleared.')
    wrapper.unmount()
  })
})
