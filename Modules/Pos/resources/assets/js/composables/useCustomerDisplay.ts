import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { getActivePinia } from 'pinia'
import { useAuthStore } from '@/modules/auth/stores/authStore'
import { activeOrders } from '@/modules/order/api/order.api'
import type {
  ActiveBoardOrder,
  CustomerDisplayCart,
  DisplayConnection,
} from '@/modules/pos/contracts/customerDisplay'

export function useCustomerDisplay(context: () => { scope: string; locale: string }) {
  const cart = ref<CustomerDisplayCart | null>(null)
  const activeOrdersList = ref<ActiveBoardOrder[]>([])
  const connection = ref<DisplayConnection>('connecting')
  const lastUpdated = ref<Date | null>(null)
  const loading = ref(false)
  const terminal = computed(() => connection.value === 'unavailable')
  let channel: BroadcastChannel | null = null
  let timer: ReturnType<typeof setInterval> | undefined
  let syncingBoard = false

  function resolveBranchIdFromScope(): number | null {
    const parts = context().scope.split(':')
    const parsed = Number(parts[2] ?? '')
    return Number.isFinite(parsed) && parsed > 0 ? parsed : null
  }

  async function syncActiveOrdersBoard() {
    const pinia = getActivePinia()
    if (syncingBoard || !pinia || (typeof navigator !== 'undefined' && navigator.onLine === false)) {
      return
    }

    let isAuthenticated = false
    try {
      isAuthenticated = useAuthStore(pinia).isAuthenticated
    } catch {
      return
    }
    if (!isAuthenticated) return

    syncingBoard = true
    try {
      const response = await activeOrders(resolveBranchIdFromScope(), { per_page: 12 })
      const list = response.data?.body?.data
      if (Array.isArray(list)) {
        activeOrdersList.value = list
        lastUpdated.value = new Date()
        connection.value = 'connected'
      }
    } catch {
      // Preserve last board state during brief network dips
    } finally {
      syncingBoard = false
    }
  }

  function retry() {
    channel?.postMessage({ type: 'request-snapshot' })
    void syncActiveOrdersBoard()
  }

  function connect() {
    channel?.close()
    cart.value = null
    activeOrdersList.value = []
    lastUpdated.value = null
    if (typeof BroadcastChannel === 'undefined' || !context().scope) {
      connection.value = 'unavailable'
      return
    }
    channel = new BroadcastChannel(`forkiva:customer-display:${context().scope}`)
    channel.onmessage = (event) => {
      if (event.data?.type === 'snapshot') {
        cart.value = event.data.cart
        lastUpdated.value = new Date()
        connection.value = 'connected'
      }
      if (event.data?.type === 'refresh-orders') {
        void syncActiveOrdersBoard()
      }
      if (event.data?.type === 'closed') {
        cart.value = null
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
        cart.value = null
      }
      retry()
    }, 5000)
  })
  watch(() => context().scope, connect)
  onBeforeUnmount(() => {
    channel?.close()
    clearInterval(timer)
  })
  return { cart, activeOrdersList, connection, lastUpdated, loading, terminal, retry }
}
