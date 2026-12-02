<script lang="ts" setup>
import { computed } from 'vue'
import { useToast } from 'vue-toastification'
import { useAuthStore } from '@/modules/auth/stores/authStore.ts'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import { getDesktopBridge, isOfflineShell } from '@/modules/pos/offline/desktopBridge.ts'
import {
  offlineState,
  pendingOrdersCount,
  pendingOrdersTotalFormatted,
  pullDataToHostinger,
} from '@/modules/pos/offline/offlineStore.ts'

const emit = defineEmits<{
  (e: 'synced'): void
}>()

const toast = useToast()
const authStore = useAuthStore()
const appStore = useAppStore()

const isOffline = computed(() => !offlineState.isOnline || isOfflineShell())
const inOfflineShell = computed(() => isOfflineShell())
const summary = computed(() => offlineState.transferSummary)

async function handlePullData(): Promise<void> {
  try {
    const result = await pullDataToHostinger(
      authStore.getToken,
      appStore.appCurrentLocale || 'en',
    )
    if (result.ordersTransferred > 0 || result.ordersSkipped > 0) {
      emit('synced')
      if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('forkiva:offline-synced'))
      }
    }
  } catch (error: any) {
    const msg =
      error?.message === 'offline_no_connection'
        ? 'No Wi-Fi / internet connection. Connect to Wi-Fi and click Pull Data again.'
        : error?.response?.data?.message || error?.message || 'Failed to sync offline data.'
    toast.error(msg)
  }
}

async function switchToLiveHostinger(): Promise<void> {
  const bridge = getDesktopBridge()
  if (bridge) {
    await bridge.switchToLive('/admin/pos/viewer')
  }
}
</script>

<template>
  <div class="pos-offline-controls">
    <span
      v-if="isOffline || pendingOrdersCount > 0"
      class="pos-offline-status-pill"
      :class="isOffline ? 'is-offline' : 'is-ready'"
      :title="`Pending total: ${pendingOrdersTotalFormatted}`"
    >
      <VIcon
        :icon="isOffline ? 'tabler-wifi-off' : 'tabler-cloud-upload'"
        size="16"
        aria-hidden="true"
      />
      <span>
        {{ isOffline ? 'Offline' : 'Pending' }}
        <template v-if="pendingOrdersCount > 0">
          · {{ pendingOrdersCount }} ({{ pendingOrdersTotalFormatted }})
        </template>
      </span>
    </span>

    <button
      type="button"
      class="pos-pull-data-btn"
      :class="{ 'has-pending': pendingOrdersCount > 0 }"
      :disabled="offlineState.syncing"
      @click="handlePullData"
    >
      <VProgressCircular
        v-if="offlineState.syncing"
        indeterminate
        size="16"
        width="2"
      />
      <VIcon
        v-else
        icon="tabler-cloud-upload"
        size="18"
        aria-hidden="true"
      />
      <span>Pull Data</span>
      <span
        v-if="pendingOrdersCount > 0"
        class="pos-pull-badge"
      >
        {{ pendingOrdersCount }}
      </span>
    </button>

    <VDialog
      v-model="summary.open"
      max-width="460"
    >
      <VCard class="transfer-summary-card">
        <VCardTitle class="transfer-summary-header">
          <div class="d-flex align-center ga-3">
            <span class="transfer-icon-box">
              <VIcon
                icon="tabler-database-export"
                size="22"
              />
            </span>
            <div>
              <div class="transfer-title">Pull Data — Transfer Summary</div>
              <div class="transfer-subtitle">
                Synced at {{ summary.syncedAt || 'just now' }}
              </div>
            </div>
          </div>
        </VCardTitle>

        <VCardText class="pt-2 pb-4">
          <div class="transfer-metrics-grid">
            <div class="transfer-metric">
              <span class="metric-label">Orders Transferred</span>
              <strong class="metric-value">{{ summary.ordersTransferred }}</strong>
            </div>
            <div class="transfer-metric">
              <span class="metric-label">Payments Transferred</span>
              <strong class="metric-value">{{ summary.paymentsTransferred }}</strong>
            </div>
            <div class="transfer-metric">
              <span class="metric-label">Total Order Value</span>
              <strong class="metric-value">{{ summary.formattedTotal }}</strong>
            </div>
            <div class="transfer-metric">
              <span class="metric-label">Total Paid Synced</span>
              <strong class="metric-value">{{ summary.formattedPaid }}</strong>
            </div>
          </div>

          <div
            v-if="summary.ordersSkipped > 0"
            class="transfer-note is-info mt-3"
          >
            Already synced earlier (skipped duplicates): {{ summary.ordersSkipped }}
          </div>

          <div
            v-if="summary.failed.length === 0"
            class="transfer-note is-success mt-3"
          >
            <VIcon
              icon="tabler-circle-check"
              size="18"
              aria-hidden="true"
            />
            <span>
              {{
                summary.ordersTransferred === 0 && summary.ordersSkipped === 0
                  ? 'All data is already up to date. 0 pending local orders.'
                  : 'Hostinger database updated and local storage cleared.'
              }}
            </span>
          </div>

          <div
            v-else
            class="transfer-note is-error mt-3"
          >
            <div class="font-weight-bold mb-1">
              {{ summary.failed.length }} order(s) stayed in local storage:
            </div>
            <ul class="pl-4 mb-0">
              <li
                v-for="item in summary.failed"
                :key="item.offline_uuid"
              >
                {{ item.reason }}
              </li>
            </ul>
          </div>
        </VCardText>

        <VCardActions class="px-6 pb-5 pt-0 justify-end ga-2">
          <VBtn
            v-if="inOfflineShell && pendingOrdersCount === 0"
            color="primary"
            variant="tonal"
            @click="switchToLiveHostinger"
          >
            Open Live Mode
          </VBtn>
          <VBtn
            color="primary"
            variant="flat"
            @click="summary.open = false"
          >
            OK
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.pos-offline-controls {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.pos-offline-status-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 6px 12px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;

  &.is-offline {
    background: #ffedd5;
    color: #9a3412;
    border: 1px solid #fdba74;
  }

  &.is-ready {
    background: #dcfce7;
    color: #14532d;
    border: 1px solid #86efac;
  }
}

.pos-pull-data-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 14px;
  border-radius: 8px;
  border: 1px solid #cbd5e1;
  background: #ffffff;
  color: #17243e;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
  transition: background-color 150ms ease, border-color 150ms ease;

  &:hover:not(:disabled) {
    background: #f1f5f9;
    border-color: #94a3b8;
  }

  &:focus-visible {
    outline: 2px solid #14532d;
    outline-offset: 2px;
  }

  &.has-pending {
    background: #14532d;
    border-color: #14532d;
    color: #ffffff;

    &:hover:not(:disabled) {
      background: #166534;
    }
  }

  &:disabled {
    cursor: wait;
    background: #e2e8f0;
    color: #4b5563;
  }
}

.pos-pull-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  border-radius: 999px;
  background: #ffffff;
  color: #14532d;
  font-size: 12px;
  font-weight: 700;
}

.transfer-summary-card {
  border: 1px solid #e5e7eb;
  border-radius: 12px !important;
}

.transfer-summary-header {
  padding: 20px 24px 12px;
}

.transfer-icon-box {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 42px;
  height: 42px;
  border-radius: 10px;
  background: #dcfce7;
  color: #14532d;
}

.transfer-title {
  font-size: 17px;
  font-weight: 700;
  color: #111827;
  line-height: 1.25;
}

.transfer-subtitle {
  font-size: 13px;
  font-weight: 500;
  color: #4b5563;
}

.transfer-metrics-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.transfer-metric {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 12px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #f8fafc;
}

.metric-label {
  font-size: 12px;
  font-weight: 500;
  color: #4b5563;
}

.metric-value {
  font-size: 18px;
  font-weight: 700;
  color: #111827;
}

.transfer-note {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  font-weight: 500;
  line-height: 1.45;

  &.is-success {
    background: #dcfce7;
    color: #14532d;
  }

  &.is-info {
    background: #e0f2fe;
    color: #0c4a6e;
  }

  &.is-error {
    flex-direction: column;
    background: #fee2e2;
    color: #991b1b;
  }
}
</style>
