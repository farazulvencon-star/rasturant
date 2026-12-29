import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import * as Vue from 'vue'
import GuestWifiTime from './GuestWifiTime.vue'

const api = vi.hoisted(() => ({ getWifiStatus: vi.fn(), startWifi: vi.fn() }))
vi.mock('vue-i18n', () => ({
  useI18n: () => ({ t: (key: string) => key, locale: { value: 'en' } }),
}))
vi.mock('@/modules/seatingPlan/api/wifi_portal.api.ts', () => api)

const reply = (state: string, login: object | null = null) => ({
  data: { body: { enabled: true, router_online: true, durations: [60], state, login } },
})

describe('guest Wi-Fi time', () => {
  beforeAll(() => {
    const { ref, computed, watch, onMounted, onBeforeUnmount } = Vue
    Object.assign(globalThis, { ref, computed, watch, onMounted, onBeforeUnmount })
  })
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('signs the phone in at its own table network once the router has the permission', async () => {
    const assign = vi.fn()
    vi.stubGlobal('location', { origin: 'https://cafe.test', assign })
    api.getWifiStatus.mockResolvedValueOnce(reply('choose')).mockResolvedValue(
      reply('ready', { url: 'http://10.77.5.1/login', username: 'g1', password: 'p1' }),
    )
    api.startWifi.mockResolvedValue(reply('pending'))

    const wrapper = mount(GuestWifiTime, {
      props: { mac: 'AA', spot: 't5-x', returnTo: '/table-order/a?token=b', connected: false },
      global: {
        stubs: { VBtn: { template: '<button><slot /></button>' }, VProgressCircular: true },
      },
    })
    await flushPromises()
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(assign).not.toHaveBeenCalled()

    await vi.advanceTimersByTimeAsync(2_000)
    expect(api.startWifi).toHaveBeenCalledWith('AA', 60, 't5-x')
    const url = new URL(assign.mock.calls[0]?.[0])
    expect(url.origin + url.pathname).toBe('http://10.77.5.1/login')
    expect(url.searchParams.get('dst')).toBe('https://cafe.test/table-order/a?token=b')
    vi.unstubAllGlobals()
  })
})
