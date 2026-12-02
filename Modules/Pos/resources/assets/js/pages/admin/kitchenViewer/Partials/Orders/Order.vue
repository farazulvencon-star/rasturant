<script lang="ts" setup>
import type { AxiosError } from 'axios'
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useKitchenViewer } from '@/modules/pos/composables/kitchenViewer'
import type { KitchenOrder } from '@/modules/pos/contracts/kitchen'
import {
  elapsedLabel,
  isDelayed,
  kitchenState,
} from '@/modules/pos/utils/kitchenBoard'
import OrderProduct from './OrderProduct.vue'
import StatusBadge from './StatusBadge.vue'

const props = defineProps<{
  rowIndex?: number
  effect?: 'new' | 'updated' | null
  order: KitchenOrder
  now: number
  delayMinutes: number
  disabled: boolean
}>()
const emit = defineEmits<{
  'order-updated': [payload: Record<string, unknown>]
  processing: [active: boolean]
  'action-failed': []
}>()
const { t, te } = useI18n()
const tr = (key: string, fallback: string) => (te?.(key) ? t(key) : fallback)
const toast = useToast()
const { updateOrderStatus } = useKitchenViewer()
const processing = ref(false)
const processingItem = ref<number | null>(null)
const actionError = ref(false)
let disposed = false

const state = computed(() => kitchenState(props.order))
const delayed = computed(() => isDelayed(props.order, props.now, props.delayMinutes))
const items = computed(() =>
  props.order.products.filter((item) => !['cancelled', 'refunded'].includes(item.status.id)),
)
const activeItemIds = computed(() => items.value.map((item) => item.id))
const rowSpan = computed(() => Math.max(1, props.order.products.length))
const selectedOrderStatus = computed(() => {
  switch (state.value) {
    case 'new':
      return 'pending'
    case 'preparing':
      return 'preparing'
    case 'ready':
      return 'ready'
    case 'completed':
      return 'served'
  }
})
const blockServed = computed(() =>
  items.value.some((item) => item.status.id === 'ready' && item.next_status === null),
)
const statusOptions = computed(() => [
  { value: 'pending', label: tr('pos::kds.states.new', 'New'), disabled: false },
  { value: 'preparing', label: tr('pos::kds.states.preparing', 'Preparing'), disabled: false },
  { value: 'ready', label: tr('pos::kds.states.ready', 'Ready'), disabled: false },
  { value: 'served', label: tr('pos::kds.states.completed', 'Completed'), disabled: blockServed.value },
])

async function changeStatus(status: string, ids: number[], itemId: number | null = null) {
  if (processing.value || props.disabled || !ids.length) return
  processing.value = true
  processingItem.value = itemId
  actionError.value = false
  emit('processing', true)
  try {
    const response = await updateOrderStatus(props.order.id, status, ids)
    if (!disposed) emit('order-updated', response.data.body)
  } catch (error) {
    if (disposed) return
    actionError.value = true
    emit('action-failed')
    toast.error(
      (error as AxiosError<{ message?: string }>).response?.data?.message ||
        t('core::errors.an_unexpected_error_occurred'),
    )
  } finally {
    if (!disposed) {
      processing.value = false
      processingItem.value = null
      emit('processing', false)
    }
  }
}

function onOrderStatusSelect(event: Event) {
  const select = event.target as HTMLSelectElement
  const nextStatus = select.value
  if (!nextStatus || nextStatus === selectedOrderStatus.value) return
  void changeStatus(nextStatus, activeItemIds.value, null)
}

onBeforeUnmount(() => {
  disposed = true
  if (processing.value) emit('processing', false)
})
</script>

<template>
  <tbody
    class="kds-sheet-group"
    :class="[`kds-state--${delayed ? 'delayed' : state}`, effect && `kds-sheet-group--${effect}`]"
    :aria-label="`${t('pos::pos_viewer.order')} ${order.order_number}`"
    :data-order-id="order.id"
  >
    <tr
      v-for="(item, idx) in order.products.length ? order.products : [null]"
      :key="item ? item.id : 'empty'"
      class="kds-sheet-row"
      :class="{ 'kds-sheet-row--first': idx === 0 }"
    >
      <td
        v-if="idx === 0"
        :rowspan="rowSpan"
        class="kds-sheet__cell kds-sheet__cell--num"
      >
        {{ rowIndex ?? order.id }}
      </td>

      <td
        v-if="idx === 0"
        :rowspan="rowSpan"
        class="kds-sheet__cell kds-sheet__cell--order"
      >
        <div class="kds-sheet-order-id">
          <strong>#{{ order.order_number }}</strong>
          <span
            v-if="effect"
            class="kds-change-label"
            :class="`kds-change-label--${effect}`"
            role="status"
          >
            {{
              t(
                `pos::pos_viewer.kitchen_order_alerts.${effect === 'new' ? 'new_order' : 'updated_order'}`,
              )
            }}
          </span>
        </div>
        <div class="kds-sheet-sub">{{ order.reference_no }} · {{ order.time }}</div>
        <div
          v-if="order.products.length > 1 && activeItemIds.length"
          class="kds-sheet-bulk-wrap"
          :class="`kds-state--${state}`"
        >
          <select
            class="kds-order-select kds-sheet-bulk-select"
            :value="selectedOrderStatus"
            :disabled="disabled || processing"
            :aria-label="`${tr('pos::kds.change_status', 'Change status')} #${order.order_number}`"
            @change="onOrderStatusSelect"
          >
            <option
              v-for="option in statusOptions"
              :key="option.value"
              :value="option.value"
              :disabled="option.disabled"
            >
              {{ option.label }}
            </option>
          </select>
          <VIcon
            :icon="processing && processingItem === null ? 'tabler-loader-2' : 'tabler-chevron-down'"
            :class="{ 'kds-spin': processing && processingItem === null }"
            size="14"
            class="kds-select-caret"
            aria-hidden="true"
          />
        </div>
        <p
          v-if="actionError"
          class="kds-action-error"
          role="alert"
        >
          {{ t('pos::kds.action_error') }}
        </p>
      </td>

      <td
        v-if="idx === 0"
        :rowspan="rowSpan"
        class="kds-sheet__cell kds-sheet__cell--type"
      >
        <span
          class="kds-type-badge"
          :class="`kds-type--${order.type.id}`"
        >
          <VIcon
            :icon="order.type.icon || 'tabler-receipt'"
            size="14"
          />
          {{ order.type.name }}
        </span>
      </td>

      <td
        v-if="idx === 0"
        :rowspan="rowSpan"
        class="kds-sheet__cell kds-sheet__cell--guest"
      >
        <div class="kds-sheet-guest">
          <span
            v-if="order.table?.name"
            class="kds-table-badge"
          >
            {{ order.table.name }}
          </span>
          <span v-if="order.customer?.name">{{ order.customer.name }}</span>
          <span
            v-else-if="!order.table?.name"
            class="kds-muted-dash"
          >
            —
          </span>
        </div>
        <div
          v-if="order.notes"
          class="kds-sheet-note"
        >
          {{ order.notes }}
        </div>
      </td>

      <td
        v-if="idx === 0"
        :rowspan="rowSpan"
        class="kds-sheet__cell kds-sheet__cell--timing"
      >
        <div class="kds-sheet-time">
          <strong>{{ elapsedLabel(order, now, (days) => t('pos::kds.days_elapsed', { days })) }}</strong>
          <StatusBadge
            v-if="delayed"
            status="delayed"
            :label="tr('pos::kds.states.delayed', 'Delayed')"
          />
        </div>
        <div class="kds-sheet-sub">
          {{
            order.prep_time_minutes
              ? `${order.prep_time_minutes}m`
              : tr('pos::kds.no_estimate', 'No estimate')
          }}
        </div>
      </td>

      <template v-if="item">
        <OrderProduct
          :item="item"
          :disabled="disabled || processing"
          :processing="processing && (processingItem === item.id || processingItem === null)"
          @change-status="(id, nextStatus) => changeStatus(nextStatus, [id], id)"
        />
      </template>
      <template v-else>
        <td class="kds-sheet__cell kds-sheet__cell--qty">—</td>
        <td class="kds-sheet__cell kds-sheet__cell--item kds-no-items">
          {{ t('pos::kds.no_visible_items') }}
        </td>
        <td class="kds-sheet__cell kds-sheet__cell--status">—</td>
      </template>
    </tr>
  </tbody>
</template>
