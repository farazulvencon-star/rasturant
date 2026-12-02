<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import type { KitchenOrder } from '@/modules/pos/contracts/kitchen'
import Empty from './Empty.vue'
import Order from './Order.vue'

defineProps<{
  hasActiveFilters: boolean
  orderEffects: Record<string, 'new' | 'updated'>
  orders: KitchenOrder[]
  now: number
  delayMinutes: number
  disabled: boolean
}>()
defineEmits<{
  'order-updated': [payload: Record<string, unknown>]
  processing: [active: boolean]
  'clear-filters': []
  'action-failed': []
}>()

const { t, te } = useI18n()
const tr = (key: string, fallback: string) => (te?.(key) ? t(key) : fallback)
</script>

<template>
  <Empty
    v-if="!orders.length"
    :has-active-filters="hasActiveFilters"
    @clear-filters="$emit('clear-filters')"
  />
  <div
    v-else
    class="kds-sheet-wrap"
    role="region"
    :aria-label="tr('pos::kds.title', 'Kitchen display')"
  >
    <table class="kds-sheet">
      <thead>
        <tr>
          <th class="kds-sheet__col-num" scope="col">#</th>
          <th class="kds-sheet__col-order" scope="col">{{ tr('pos::kds.columns.order', 'Order') }}</th>
          <th class="kds-sheet__col-type" scope="col">{{ tr('pos::kds.columns.type', 'Type') }}</th>
          <th class="kds-sheet__col-guest" scope="col">{{ tr('pos::kds.columns.guest', 'Table & Customer') }}</th>
          <th class="kds-sheet__col-timing" scope="col">{{ tr('pos::kds.columns.timing', 'Time') }}</th>
          <th class="kds-sheet__col-qty" scope="col">{{ tr('pos::kds.columns.qty', 'Qty') }}</th>
          <th class="kds-sheet__col-items" scope="col">{{ tr('pos::kds.columns.items', 'Items & Modifiers') }}</th>
          <th class="kds-sheet__col-status" scope="col">{{ tr('pos::kds.columns.status', 'Status') }}</th>
        </tr>
      </thead>
      <Order
        v-for="(order, index) in orders"
        :key="order.id"
        :row-index="index + 1"
        :effect="orderEffects[String(order.id)] ?? null"
        :order="order"
        :now="now"
        :delay-minutes="delayMinutes"
        :disabled="disabled"
        @order-updated="$emit('order-updated', $event)"
        @processing="$emit('processing', $event)"
        @action-failed="$emit('action-failed')"
      />
    </table>
  </div>
</template>
