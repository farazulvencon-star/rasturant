import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, ref } from 'vue'
import { usePosKitchenCompletionAlert } from './usePosKitchenCompletionAlert'

const mocks = vi.hoisted(() => ({
  activeOrders: vi.fn(),
  playAlertPattern: vi.fn(),
  attachAlertAudioUnlockListeners: vi.fn(),
  toastSuccess: vi.fn(),
}))

vi.mock('@/modules/order/api/order.api.ts', () => ({
  activeOrders: mocks.activeOrders,
}))

vi.mock('@/modules/core/utils/alertSound.ts', () => ({
  playAlertPattern: mocks.playAlertPattern,
  attachAlertAudioUnlockListeners: mocks.attachAlertAudioUnlockListeners,
}))

vi.mock('vue-toastification', () => ({
  useToast: () => ({ success: mocks.toastSuccess }),
}))

describe('usePosKitchenCompletionAlert', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.useFakeTimers()
    window.localStorage.removeItem('forkiva_notification_sound_enabled')
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('plays loud long alert sound and notifies POS when a kitchen order becomes ready or completed', async () => {
    const branchId = ref<number | null>(1)
    const onOrderUpdated = vi.fn()

    mocks.activeOrders
      .mockResolvedValueOnce({
        data: {
          body: {
            data: [
              {
                id: 10,
                order_number: '010',
                table: { id: 3, name: 'Table 3' },
                status: { id: 'preparing', name: 'Preparing' },
              },
            ],
          },
        },
      })
      .mockResolvedValueOnce({
        data: {
          body: {
            data: [
              {
                id: 10,
                order_number: '010',
                table: { id: 3, name: 'Table 3' },
                status: { id: 'served', name: 'Completed' },
              },
            ],
          },
        },
      })

    const wrapper = mount(
      defineComponent({
        setup() {
          usePosKitchenCompletionAlert({
            branchId,
            enabled: true,
            pollIntervalMs: 3000,
            onOrderUpdated,
          })
          return () => null
        },
      }),
    )

    await flushPromises()
    expect(mocks.playAlertPattern).not.toHaveBeenCalled()
    expect(mocks.toastSuccess).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()

    expect(mocks.playAlertPattern).toHaveBeenCalledWith('notification_alert', { volume: 100 })
    expect(mocks.toastSuccess).toHaveBeenCalledWith('#010 (Table 3) — Completed')
    expect(onOrderUpdated).toHaveBeenCalledTimes(1)

    wrapper.unmount()
  })
})
