<script lang="ts" setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { KitchenProduct } from '@/modules/pos/contracts/kitchen'
import PreparationTimeChip from '../PreparationTimeChip.vue'

const props = defineProps<{ item: KitchenProduct; disabled: boolean; processing: boolean }>()
const emit = defineEmits<{ 'change-status': [id: number, status: string] }>()
const { t, te } = useI18n()
const tr = (key: string, fallback: string) => (te?.(key) ? t(key) : fallback)
const done = computed(() => ['ready', 'served'].includes(props.item.status.id))
const isInactive = computed(() => ['cancelled', 'refunded'].includes(props.item.status.id))
const blockServed = computed(
  () => props.item.status.id === 'ready' && props.item.next_status === null,
)
const statusOptions = computed(() => [
  { value: 'pending', label: tr('pos::kds.states.new', 'New'), disabled: false },
  { value: 'preparing', label: tr('pos::kds.states.preparing', 'Preparing'), disabled: false },
  { value: 'ready', label: tr('pos::kds.states.ready', 'Ready'), disabled: false },
  { value: 'served', label: tr('pos::kds.states.completed', 'Completed'), disabled: blockServed.value },
])
const stateClass = computed(() => {
  if (props.item.status.id === 'pending') return 'new'
  if (props.item.status.id === 'served') return 'completed'
  return props.item.status.id
})
const options = computed(() =>
  (props.item.options || [])
    .map((option) => {
      // Field options also have a linked, empty catalog value. Their entered
      // value must take precedence over that placeholder selection.
      const fieldValue = option.value ?? ''
      const hasEnteredValue = fieldValue.trim().length > 0
      const value = hasEnteredValue
        ? fieldValue
        : (option.values || [])
            .map((selected) => selected.label)
            .filter((label) => label?.trim())
            .join(', ')
      return { id: option.id, name: option.name, value }
    })
    .filter((option) => option.value.trim().length > 0),
)

function onStatusChange(event: Event) {
  const select = event.target as HTMLSelectElement
  const nextStatus = select.value
  if (!nextStatus || nextStatus === props.item.status.id) return
  emit('change-status', props.item.id, nextStatus)
}
</script>

<template>
  <td class="kds-sheet__cell kds-sheet__cell--qty">
    <span class="kds-sheet-qty">{{ item.quantity }}</span>
  </td>
  <td
    class="kds-sheet__cell kds-sheet__cell--item"
    :class="{
      'kds-item--done': done,
      'kds-item--cancelled': isInactive,
    }"
  >
    <div class="kds-sheet-item-line">
      <span class="kds-item__title">{{ item.product.name }}</span>
      <PreparationTimeChip
        v-if="['pending', 'preparing'].includes(item.status.id)"
        :active="item.status.id === 'preparing'"
        :minutes="item.prep_time_minutes"
        :started-at="item.preparation_started_at"
        :expected-ready-at="item.expected_ready_at"
      />
    </div>
    <dl
      v-if="options.length"
      class="kds-modifiers"
    >
      <div
        v-for="option in options"
        :key="option.id"
      >
        <dt>{{ option.name }}:</dt>
        <dd>{{ option.value }}</dd>
      </div>
    </dl>
  </td>
  <td class="kds-sheet__cell kds-sheet__cell--status">
    <div
      v-if="!isInactive"
      class="kds-sheet-select-wrap"
      :class="`kds-state--${stateClass}`"
    >
      <select
        class="kds-item__select kds-sheet-select"
        :value="item.status.id"
        :disabled="disabled || processing"
        :aria-label="`${tr('pos::kds.change_status', 'Change status')}: ${item.product.name}`"
        @change="onStatusChange"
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
        :icon="processing ? 'tabler-loader-2' : 'tabler-chevron-down'"
        :class="{ 'kds-spin': processing }"
        size="16"
        class="kds-select-caret"
        aria-hidden="true"
      />
    </div>
    <span
      v-else
      class="kds-status-badge"
      :class="`kds-state--${item.status.id}`"
    >
      {{ item.status.name }}
    </span>
  </td>
</template>
