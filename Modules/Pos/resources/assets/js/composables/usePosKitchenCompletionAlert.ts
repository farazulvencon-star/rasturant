import type { ComputedRef, Ref } from 'vue'
import { computed, onBeforeUnmount, onMounted, unref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import {
  attachAlertAudioUnlockListeners,
  playAlertPattern,
} from '@/modules/core/utils/alertSound.ts'
import { activeOrders } from '@/modules/order/api/order.api.ts'

const SOUND_STORAGE_KEY = 'forkiva_notification_sound_enabled'
const KITCHEN_COMPLETION_STATUSES = new Set(['ready', 'served'])
const DEFAULT_POLL_INTERVAL_MS = 3000

export interface UsePosKitchenCompletionAlertOptions {
  branchId: Ref<number | null> | ComputedRef<number | null>
  enabled?: boolean | Ref<boolean> | ComputedRef<boolean>
  pollIntervalMs?: number
  onOrderUpdated?: () => void
}

function isNotificationSoundEnabled(): boolean {
  try {
    return window.localStorage.getItem(SOUND_STORAGE_KEY) !== 'false'
  } catch {
    return true
  }
}

export function usePosKitchenCompletionAlert(options: UsePosKitchenCompletionAlertOptions) {
  const toast = useToast()
  const intervalMs = Math.max(1500, options.pollIntervalMs ?? DEFAULT_POLL_INTERVAL_MS)
  const isEnabled = computed(() => Boolean(unref(options.enabled ?? true) && options.branchId.value))

  let pollTimer: number | null = null
  let inFlight = false
  let initialized = false
  let knownStatuses = new Map<string, string>()

  function resetTrackedOrders() {
    initialized = false
    knownStatuses = new Map<string, string>()
  }

  async function checkOrders(force = false): Promise<void> {
    const branchId = options.branchId.value
    if (!isEnabled.value || !branchId || inFlight) {
      return
    }

    if (!force && typeof document !== 'undefined' && document.visibilityState === 'hidden') {
      return
    }

    inFlight = true

    try {
      const response = await activeOrders(branchId, { page: 1, per_page: 50 })
      const orders = (response.data?.body?.data ?? []) as Array<Record<string, any>>
      const nextStatuses = new Map<string, string>()
      const completedFromKitchen: Array<Record<string, any>> = []
      let anyStatusChanged = false

      for (const order of orders) {
        const id = String(order.id ?? '')
        const statusId = String(order.status?.id ?? '')
        if (!id || !statusId) {
          continue
        }

        nextStatuses.set(id, statusId)

        if (!initialized) {
          continue
        }

        const previousStatus = knownStatuses.get(id)
        if (previousStatus !== statusId) {
          anyStatusChanged = true
          if (KITCHEN_COMPLETION_STATUSES.has(statusId) && previousStatus !== undefined) {
            completedFromKitchen.push(order)
          }
        }
      }

      if (initialized && knownStatuses.size !== nextStatuses.size) {
        anyStatusChanged = true
      }

      knownStatuses = nextStatuses

      if (!initialized) {
        initialized = true
        return
      }

      if (completedFromKitchen.length > 0) {
        if (isNotificationSoundEnabled()) {
          playAlertPattern('notification_alert', { volume: 100 })
        }

        for (const order of completedFromKitchen.slice(0, 2)) {
          const rawOrderNumber = String(order.order_number || order.reference_no || order.id)
          const orderLabel = rawOrderNumber.startsWith('#') ? rawOrderNumber : `#${rawOrderNumber}`
          const targetLabel = order.table?.name || order.type?.name || ''
          const fullOrderLabel = targetLabel ? `${orderLabel} (${targetLabel})` : orderLabel
          const statusLabel = order.status?.name || (order.status?.id === 'served' ? 'Completed' : 'Ready')
          toast.success(`${fullOrderLabel} — ${statusLabel}`)
        }
      }

      if (anyStatusChanged || completedFromKitchen.length > 0) {
        options.onOrderUpdated?.()
      }
    } catch {
      // Ignore transient polling failures so the POS cashier flow stays uninterrupted.
    } finally {
      inFlight = false
    }
  }

  function stopPolling() {
    if (pollTimer !== null) {
      window.clearInterval(pollTimer)
      pollTimer = null
    }
  }

  function startPolling() {
    stopPolling()
    if (!isEnabled.value) {
      return
    }

    void checkOrders(true)
    pollTimer = window.setInterval(() => {
      void checkOrders()
    }, intervalMs)
  }

  function handleFocus() {
    void checkOrders(true)
  }

  watch(
    () => [options.branchId.value, isEnabled.value] as const,
    ([, active]) => {
      resetTrackedOrders()
      if (active) {
        startPolling()
      } else {
        stopPolling()
      }
    },
  )

  onMounted(() => {
    attachAlertAudioUnlockListeners()
    if (isEnabled.value) {
      startPolling()
    }
    window.addEventListener('focus', handleFocus)
  })

  onBeforeUnmount(() => {
    stopPolling()
    window.removeEventListener('focus', handleFocus)
  })

  return {
    checkOrders,
    startPolling,
    stopPolling,
  }
}
