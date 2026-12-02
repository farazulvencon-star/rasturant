<script lang="ts" setup>
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import {
  getDailyPackets,
  saveDailyPackets,
  type DailyPacketResponse,
  type DailyPacketRow,
} from '@/modules/inventory/api/dailyPacket.api.ts'

const toast = useToast()

const loading = ref(true)
const saving = ref(false)
const dirty = ref(false)
const showTrackedOnly = ref(false)

const branchId = ref<number | null>(null)
const date = ref<string>('')
const categoryId = ref<number | null>(null)
const search = ref('')

const data = ref<DailyPacketResponse | null>(null)
const editableRows = ref<DailyPacketRow[]>([])

async function fetchSheet() {
  loading.value = true
  try {
    const response = await getDailyPackets({
      branch_id: branchId.value,
      date: date.value || null,
      category_id: categoryId.value,
      search: search.value.trim() || null,
    })
    const body: DailyPacketResponse = response.data.body
    data.value = body
    branchId.value = body.meta.branch_id
    if (!date.value) date.value = body.meta.date
    editableRows.value = body.rows.map((row) => ({ ...row }))
    dirty.value = false
  } catch {
    toast.error('Failed to load daily packet sheet.')
  } finally {
    loading.value = false
  }
}

async function saveSheet() {
  if (!editableRows.value.length || saving.value) return
  saving.value = true
  try {
    const response = await saveDailyPackets({
      branch_id: branchId.value,
      date: date.value || data.value?.meta.date,
      category_id: categoryId.value,
      search: search.value.trim() || null,
      rows: editableRows.value.map((row) => ({
        product_id: row.product_id,
        brought_in_qty: Math.max(0, Number(row.brought_in_qty) || 0),
        waste_qty: Math.max(0, Number(row.waste_qty) || 0),
        unit_cost: Math.max(0, Number(row.unit_cost) || 0),
        note: row.note ?? '',
      })),
    })
    const body: DailyPacketResponse = response.data.body
    data.value = body
    editableRows.value = body.rows.map((row) => ({ ...row }))
    dirty.value = false
    toast.success('Daily packet sheet saved.')
  } catch {
    toast.error('Unable to save daily packet sheet.')
  } finally {
    saving.value = false
  }
}

function addBroughtIn(row: DailyPacketRow, amount: number) {
  row.brought_in_qty = Math.max(0, (Number(row.brought_in_qty) || 0) + amount)
  dirty.value = true
}

function liveRemaining(row: DailyPacketRow): number {
  return (Number(row.brought_in_qty) || 0) - (Number(row.sold_qty) || 0) - (Number(row.waste_qty) || 0)
}

function remainingStatusClass(remaining: number): string {
  if (remaining <= 0) return 'dp-badge--danger'
  if (remaining <= 10) return 'dp-badge--warning'
  return 'dp-badge--success'
}

function formatCurrency(amount: number): string {
  const currency = data.value?.meta.currency || 'BDT'
  return new Intl.NumberFormat('en', {
    style: 'currency',
    currency,
    currencyDisplay: currency.toUpperCase() === 'BDT' ? 'narrowSymbol' : 'symbol',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)
}

const displayedRows = computed(() => {
  if (!showTrackedOnly.value) return editableRows.value
  return editableRows.value.filter(
    (row) =>
      Number(row.brought_in_qty) > 0 ||
      Number(row.sold_qty) > 0 ||
      Number(row.waste_qty) > 0,
  )
})

const liveTotals = computed(() => {
  let broughtIn = 0
  let sold = 0
  let waste = 0
  let remaining = 0
  let salesAmount = 0
  let grossProfit = 0

  for (const row of displayedRows.value) {
    const b = Math.max(0, Number(row.brought_in_qty) || 0)
    const s = Math.max(0, Number(row.sold_qty) || 0)
    const w = Math.max(0, Number(row.waste_qty) || 0)
    const unitCost = Math.max(0, Number(row.unit_cost) || 0)
    broughtIn += b
    sold += s
    waste += w
    remaining += b - s - w
    salesAmount += Number(row.sales_amount) || 0
    const rowCost = unitCost > 0 ? unitCost * s : (Number(row.sales_amount) - Number(row.gross_profit))
    grossProfit += (Number(row.sales_amount) || 0) - rowCost
  }

  return { broughtIn, sold, waste, remaining, salesAmount, grossProfit }
})

onMounted(() => {
  void fetchSheet()
})
</script>

<template>
  <section class="dp-page" aria-label="Daily Biryani Packet Sheet">
    <header class="dp-header">
      <div>
        <h1>Daily Packet Stock Sheet</h1>
        <p>Track how many Biryani packets arrived today, how many sold via POS/Waiters, and what remains.</p>
      </div>
      <div class="dp-header__actions">
        <VBtn
          variant="outlined"
          color="secondary"
          prepend-icon="tabler-refresh"
          :loading="loading"
          @click="fetchSheet"
        >
          Refresh
        </VBtn>
        <VBtn
          variant="flat"
          color="primary"
          prepend-icon="tabler-device-floppy"
          :loading="saving"
          :disabled="loading || !editableRows.length"
          @click="saveSheet"
        >
          {{ dirty ? 'Save Changes' : 'Save Sheet' }}
        </VBtn>
      </div>
    </header>

    <div class="dp-kpis">
      <article class="dp-kpi dp-kpi--primary">
        <span class="dp-kpi__label">Brought In Today</span>
        <strong class="dp-kpi__value">{{ liveTotals.broughtIn }}</strong>
        <span class="dp-kpi__hint">Total packets stocked for this date</span>
      </article>
      <article class="dp-kpi dp-kpi--gold">
        <span class="dp-kpi__label">Sold Today (Live)</span>
        <strong class="dp-kpi__value">{{ liveTotals.sold }}</strong>
        <span class="dp-kpi__hint">Auto-synced from Waiter &amp; POS orders</span>
      </article>
      <article class="dp-kpi dp-kpi--primary">
        <span class="dp-kpi__label">Remaining Packets</span>
        <strong class="dp-kpi__value">{{ liveTotals.remaining }}</strong>
        <span class="dp-kpi__hint">Waste / Staff Meal: {{ liveTotals.waste }}</span>
      </article>
      <article class="dp-kpi dp-kpi--gold">
        <span class="dp-kpi__label">Packet Sales / Gross Profit</span>
        <strong class="dp-kpi__value">{{ formatCurrency(liveTotals.salesAmount) }}</strong>
        <span class="dp-kpi__hint">Est. Gross Profit: {{ formatCurrency(liveTotals.grossProfit) }}</span>
      </article>
    </div>

    <div class="dp-filters">
      <div class="dp-field">
        <label for="dp-date">Date</label>
        <input
          id="dp-date"
          v-model="date"
          type="date"
          class="dp-input"
          @change="fetchSheet"
        />
      </div>

      <div
        v-if="data && !data.meta.branch_locked && data.branches.length > 1"
        class="dp-field"
      >
        <label for="dp-branch">Branch</label>
        <select
          id="dp-branch"
          v-model="branchId"
          class="dp-input"
          @change="fetchSheet"
        >
          <option
            v-for="b in data.branches"
            :key="b.id"
            :value="b.id"
          >
            {{ b.name }}
          </option>
        </select>
      </div>

      <div class="dp-field">
        <label for="dp-category">Category</label>
        <select
          id="dp-category"
          v-model="categoryId"
          class="dp-input"
          @change="fetchSheet"
        >
          <option :value="null">All Categories</option>
          <option
            v-for="cat in data?.categories ?? []"
            :key="cat.id"
            :value="cat.id"
          >
            {{ cat.name }}
          </option>
        </select>
      </div>

      <div class="dp-field dp-field--grow">
        <label for="dp-search">Search Biryani / Item</label>
        <input
          id="dp-search"
          v-model="search"
          type="search"
          class="dp-input"
          placeholder="Search name or SKU..."
          @keyup.enter="fetchSheet"
        />
      </div>

      <label class="dp-checkbox">
        <input
          v-model="showTrackedOnly"
          type="checkbox"
        />
        <span>Only stocked or sold items</span>
      </label>
    </div>

    <div class="dp-sheet-wrap">
      <div
        v-if="loading"
        class="dp-state"
      >
        Loading daily packet sheet...
      </div>
      <div
        v-else-if="!displayedRows.length"
        class="dp-state"
      >
        No matching menu items found. Uncheck "Only stocked or sold items" or add Biryani products.
      </div>
      <table
        v-else
        class="dp-sheet"
      >
        <thead>
          <tr>
            <th class="dp-col-num" scope="col">#</th>
            <th scope="col">Biryani / Menu Item</th>
            <th class="dp-col-money" scope="col">Price</th>
            <th class="dp-col-cost" scope="col">Cost / Pkt</th>
            <th class="dp-col-brought" scope="col">Brought In Today</th>
            <th class="dp-col-sold" scope="col">Sold (POS)</th>
            <th class="dp-col-waste" scope="col">Waste / Staff</th>
            <th class="dp-col-rem" scope="col">Remaining</th>
            <th class="dp-col-money" scope="col">Sales Total</th>
            <th scope="col">Note</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, index) in displayedRows"
            :key="row.product_id"
          >
            <td class="dp-col-num">{{ index + 1 }}</td>
            <td>
              <div class="dp-item-name">{{ row.name }}</div>
              <div class="dp-item-meta">
                <span>{{ row.sku }}</span>
                <span v-if="row.categories.length"> · {{ row.categories.map((c) => c.name).join(', ') }}</span>
              </div>
            </td>
            <td class="dp-col-money">{{ row.unit_price_formatted }}</td>
            <td class="dp-col-cost">
              <input
                v-model.number="row.unit_cost"
                type="number"
                min="0"
                step="1"
                class="dp-cell-input"
                :aria-label="`Unit cost for ${row.name}`"
                @input="dirty = true"
              />
            </td>
            <td class="dp-col-brought">
              <div class="dp-brought-cell">
                <input
                  v-model.number="row.brought_in_qty"
                  type="number"
                  min="0"
                  step="1"
                  class="dp-cell-input dp-cell-input--strong"
                  :aria-label="`Brought in packets for ${row.name}`"
                  @input="dirty = true"
                />
                <button
                  type="button"
                  class="dp-quick-add"
                  title="Add 10 packets"
                  @click="addBroughtIn(row, 10)"
                >
                  +10
                </button>
              </div>
            </td>
            <td class="dp-col-sold">
              <span class="dp-sold-count">{{ row.sold_qty }}</span>
            </td>
            <td class="dp-col-waste">
              <input
                v-model.number="row.waste_qty"
                type="number"
                min="0"
                step="1"
                class="dp-cell-input"
                :aria-label="`Waste or staff meal for ${row.name}`"
                @input="dirty = true"
              />
            </td>
            <td class="dp-col-rem">
              <span
                class="dp-badge"
                :class="remainingStatusClass(liveRemaining(row))"
              >
                {{ liveRemaining(row) }}
              </span>
            </td>
            <td class="dp-col-money dp-sales-cell">{{ row.sales_amount_formatted }}</td>
            <td>
              <input
                v-model="row.note"
                type="text"
                class="dp-cell-input dp-cell-input--text"
                placeholder="Batch / kitchen note..."
                :aria-label="`Note for ${row.name}`"
                @input="dirty = true"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style lang="scss" scoped>
.dp-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.dp-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.dp-header h1 {
  font-size: clamp(1.375rem, 2.2vw, 1.75rem);
  font-weight: 700;
  color: var(--app-text-primary, #111827);
  margin: 0;
}

.dp-header p {
  margin: 4px 0 0;
  color: var(--app-text-muted, #4b5563);
  font-size: 0.9375rem;
}

.dp-header__actions {
  display: flex;
  gap: 10px;
}

.dp-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
  gap: 12px;
}

.dp-kpi {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 14px 16px;
  background: var(--app-surface, #ffffff);
  border: 1px solid var(--app-card-border, #d1d5db);
  border-top: 3px solid var(--app-primary, #276e5c);
}

.dp-kpi--gold {
  border-top-color: var(--app-secondary, #c79e5e);
}

.dp-kpi__label {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-muted, #4b5563);
}

.dp-kpi__value {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--app-text-primary, #111827);
  font-variant-numeric: tabular-nums;
}

.dp-kpi__hint {
  font-size: 0.75rem;
  color: var(--app-text-muted, #4b5563);
}

.dp-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
  padding: 12px 14px;
  background: var(--app-surface, #ffffff);
  border: 1px solid var(--app-card-border, #d1d5db);
}

.dp-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 155px;
}

.dp-field--grow {
  flex: 1 1 200px;
}

.dp-field label {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-primary, #111827);
}

.dp-input {
  min-height: 40px;
  padding: 6px 10px;
  border: 1px solid var(--app-border, #9ca3af);
  background: var(--app-surface, #ffffff);
  color: var(--app-text-primary, #111827);
  font-size: 0.9375rem;
}

.dp-checkbox {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding-inline: 6px;
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--app-text-primary, #111827);
  cursor: pointer;
}

.dp-checkbox input {
  inline-size: 18px;
  block-size: 18px;
  accent-color: var(--app-primary, #276e5c);
}

.dp-sheet-wrap {
  width: 100%;
  overflow-x: auto;
  background: var(--app-surface, #ffffff);
  border: 1px solid var(--app-card-border, #d1d5db);
}

.dp-state {
  padding: 36px 16px;
  text-align: center;
  color: var(--app-text-muted, #4b5563);
  font-size: 0.9375rem;
}

.dp-sheet {
  width: 100%;
  min-width: 960px;
  border-collapse: collapse;
}

.dp-sheet th {
  padding: 10px;
  background: #f3f4f6;
  border: 1px solid #d1d5db;
  border-bottom: 2px solid #9ca3af;
  color: var(--app-text-primary, #111827);
  font-size: 0.8125rem;
  font-weight: 600;
  text-align: start;
  white-space: nowrap;
}

.dp-sheet td {
  padding: 6px 8px;
  border: 1px solid #d1d5db;
  vertical-align: middle;
  color: var(--app-text-primary, #111827);
  font-size: 0.875rem;
}

.dp-sheet tbody tr:hover td {
  background: #f9fafb;
}

.dp-col-num {
  width: 44px;
  text-align: center !important;
  font-weight: 600;
  color: var(--app-text-muted, #4b5563);
}

.dp-col-money {
  text-align: end !important;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.dp-col-cost,
.dp-col-waste {
  width: 112px;
}

.dp-col-brought {
  width: 156px;
}

.dp-col-sold,
.dp-col-rem {
  width: 96px;
  text-align: center !important;
}

.dp-item-name {
  font-weight: 600;
  color: var(--app-text-primary, #111827);
}

.dp-item-meta {
  font-size: 0.75rem;
  color: var(--app-text-muted, #4b5563);
}

.dp-brought-cell {
  display: flex;
  align-items: center;
  gap: 4px;
}

.dp-cell-input {
  width: 100%;
  min-height: 40px;
  padding: 6px 8px;
  border: 1px solid var(--app-border, #9ca3af);
  background: #ffffff;
  color: var(--app-text-primary, #111827);
  font-size: 0.875rem;
  font-variant-numeric: tabular-nums;
  text-align: end;
}

.dp-cell-input--strong {
  font-weight: 700;
  border-color: var(--app-primary, #276e5c);
}

.dp-cell-input--text {
  text-align: start;
  min-width: 150px;
}

.dp-quick-add {
  min-width: 40px;
  min-height: 40px;
  padding: 0 8px;
  border: 1px solid var(--app-badge-primary-border, #7cb8a6);
  background: var(--app-badge-primary-bg, #e6f2ee);
  color: var(--app-badge-primary-text, #14532d);
  font-size: 0.75rem;
  font-weight: 700;
  cursor: pointer;
}

.dp-sold-count {
  font-size: 1rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.dp-sales-cell {
  font-weight: 600;
}

.dp-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 44px;
  min-height: 28px;
  padding: 2px 10px;
  font-size: 0.8125rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.dp-badge--success {
  background: var(--app-badge-success-bg, #dcfce7);
  color: var(--app-badge-success-text, #14532d);
  border: 1px solid var(--app-badge-success-border, #86efac);
}

.dp-badge--warning {
  background: var(--app-badge-warning-bg, #fef3c7);
  color: var(--app-badge-warning-text, #78350f);
  border: 1px solid var(--app-badge-warning-border, #f59e0b);
}

.dp-badge--danger {
  background: var(--app-badge-error-bg, #fee2e2);
  color: var(--app-badge-error-text, #991b1b);
  border: 1px solid var(--app-badge-error-border, #fca5a5);
}

.dp-input:focus-visible,
.dp-cell-input:focus-visible,
.dp-quick-add:focus-visible {
  outline: 2px solid var(--app-focus-ring, #276e5c);
  outline-offset: 2px;
}
</style>
