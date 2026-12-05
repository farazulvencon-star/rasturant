import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { getActivePinia } from 'pinia'
import { useAuthStore } from '@/modules/auth/stores/authStore'
import { activeOrders, show as showOrder } from '@/modules/order/api/order.api'
import { mapOrderShowToCustomerDisplayCart } from '@/modules/pos/utils/customerDisplayOrder'
import type {
  CustomerDisplayCart,
  DisplayConnection,
} from '@/modules/pos/contracts/customerDisplay'

export function useCustomerDisplay(context: () => { scope: string; locale: string }) {
  const broadcastCart = ref<CustomerDisplayCart | null>(null)
  const fallbackCart = ref<CustomerDisplayCart | null>(null)
  const cart = computed<CustomerDisplayCart | null>(() => {
    if (broadcastCart.value?.items?.length) {
      return broadcastCart.value
    }
    return fallbackCart.value ?? broadcastCart.value
  })
  const connection = ref<DisplayConnection>('connecting')
  const lastUpdated = ref<Date | null>(null)
  const loading = ref(false)
  const terminal = computed(() => connection.value === 'unavailable')
  let channel: BroadcastChannel | null = null
  let timer: ReturnType<typeof setInterval> | undefined
  let fallbackFingerprint = ''
  let syncingFallback = false

  function resolveBranchIdFromScope(): number | null {
    const parts = context().scope.split(':')
    const parsed = Number(parts[2] ?? '')
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null
  }

  async function syncFallbackOrder() {
    const pinia = getActivePinia()
    if (
      syncingFallback ||
      broadcastCart.value?.items?.length ||
      !pinia ||
      (typeof navigator !== 'undefined' && navigator.onLine === false)
    ) {
      return
    }

    let isAuthenticated = false
    try {
      isAuthenticated = useAuthStore(pinia).isAuthenticated
    } catch {
      return
    }
    if (!isAuthenticated) return

    syncingFallback = true
    try {
      const response = await activeOrders(resolveBranchIdFromScope(), { per_page: 5 })
      const list = response.data?.body?.data ?? []
      const latestUnpaid = list.find(
        (order: any) =>
          order?.payment_status?.id !== 'paid' &&
          !['cancelled', 'refunded', 'merged'].includes(String(order?.status?.id ?? '')),
      )

      if (!latestUnpaid) {
        fallbackFingerprint = ''
        fallbackCart.value = null
        return
      }

      const nextFingerprint = `${latestUnpaid.id}:${latestUnpaid.reference_no}:${latestUnpaid.total?.amount ?? 0}:${latestUnpaid.due_amount?.amount ?? 0}:${latestUnpaid.products?.count ?? 0}`
      if (nextFingerprint === fallbackFingerprint && fallbackCart.value) {
        lastUpdated.value = new Date()
        connection.value = 'connected'
        return
      }

      const detail = (await showOrder(latestUnpaid.reference_no || latestUnpaid.id)).data?.body
      const mapped = mapOrderShowToCustomerDisplayCart(detail)
      fallbackFingerprint = nextFingerprint
      fallbackCart.value = mapped
      if (mapped) {
        lastUpdated.value = new Date()
        connection.value = 'connected'
      }
    } catch {
      // Ignore transient polling failures
    } finally {
      syncingFallback = false
    }
  }

  function retry() {
    channel?.postMessage({ type: 'request-snapshot' })
    void syncFallbackOrder()
  }

  function connect() {
    channel?.close()
    broadcastCart.value = null
    fallbackCart.value = null
    fallbackFingerprint = ''
    lastUpdated.value = null
    if (typeof BroadcastChannel === 'undefined' || !context().scope) {
      connection.value = 'unavailable'
      return
    }
    channel = new BroadcastChannel(`forkiva:customer-display:${context().scope}`)
    channel.onmessage = (event) => {
      if (event.data?.type === 'snapshot') {
        broadcastCart.value = event.data.cart
        lastUpdated.value = new Date()
        connection.value = 'connected'
        if (!event.data.cart?.items?.length) {
          void syncFallbackOrder()
        }
      }
      if (event.data?.type === 'closed') {
        broadcastCart.value = null
        fallbackCart.value = null
        fallbackFingerprint = ''
        connection.value = 'reconnecting'
      }
    }
    retry()
  }

  onMounted(() => {
    connect()
    timer = setInterval(() => {
      if (!lastUpdated.value || Date.now() - lastUpdated.value.getTime() > 15000) {
        connection.value = 'reconnecting'
        broadcastCart.value = null
        fallbackCart.value = null
        fallbackFingerprint = ''
      }
      retry()
    }, 5000)
  })
  watch(() => context().scope, connect)
  onBeforeUnmount(() => {
    channel?.close()
    clearInterval(timer)
  })
  return { cart, connection, lastUpdated, loading, terminal, retry }
}
