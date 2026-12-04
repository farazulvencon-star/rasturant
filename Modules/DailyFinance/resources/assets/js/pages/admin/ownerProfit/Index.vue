<script lang="ts" setup>
import { onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import {
  getOwnerProfitSummary,
  type OwnerSummaryResponse,
} from '@/modules/dailyfinance/api/shopFinance.api.ts'

const toast = useToast()
const loading = ref(true)
const branchId = ref<number | null>(null)
const from = ref('')
const to = ref('')
const summary = ref<OwnerSummaryResponse | null>(null)

function applyQuickRange(days: 'today' | 'week' | 'month') {
  const now = new Date()
  const yyyy = now.getFullYear()
  const mm = String(now.getMonth() + 1).padStart(2, '0')
  const dd = String(now.getDate()).padStart(2, '0')
  const todayStr = `${yyyy}-${mm}-${dd}`
  to.value = todayStr

  if (days === 'today') {
    from.value = todayStr
  } else if (days === 'week') {
    const start = new Date(now)
    start.setDate(now.getDate() - 6)
    from.value = `${start.getFullYear()}-${String(start.getMonth() + 1).padStart(2, '0')}-${String(start.getDate()).padStart(2, '0')}`
  } else {
    from.value = `${yyyy}-${mm}-01`
  }

  void loadSummary()
}

async function loadSummary() {
  loading.value = true
  try {
    const response = await getOwnerProfitSummary({
      branch_id: branchId.value,
      from: from.value || null,
      to: to.value || null,
    })
    const body: OwnerSummaryResponse = response.data.body
    summary.value = body
    branchId.value = body.meta.branch_id
    if (!from.value) from.value = body.meta.from
    if (!to.value) to.value = body.meta.to
  } catch {
    toast.error('Failed to load owner profit summary.')
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void loadSummary()
})
</script>

<template>
  <section class="op-page" aria-label="Owner Profit and Loss Summary">
    <header class="op-header">
      <div>
        <h1>Owner Profit &amp; Loss</h1>
        <p>Complete view of Biryani sales, packet stock movement, shop expenses, waiter performance, and net profit.</p>
      </div>
      <div class="op-header__actions">
        <VBtn
          variant="outlined"
          color="secondary"
          size="small"
          @click="applyQuickRange('today')"
        >
          Today
        </VBtn>
        <VBtn
          variant="outlined"
          color="secondary"
          size="small"
          @click="applyQuickRange('week')"
        >
          Last 7 Days
        </VBtn>
        <VBtn
          variant="outlined"
          color="secondary"
          size="small"
          @click="applyQuickRange('month')"
        >
          This Month
        </VBtn>
        <VBtn
          variant="flat"
          color="primary"
          prepend-icon="tabler-refresh"
          :loading="loading"
          @click="loadSummary"
        >
          Refresh
        </VBtn>
      </div>
    </header>

    <div class="op-filters">
      <div class="op-field">
        <label for="op-from">From</label>
        <input
          id="op-from"
          v-model="from"
          type="date"
          class="op-input"
          @change="loadSummary"
        />
      </div>
      <div class="op-field">
        <label for="op-to">To</label>
        <input
          id="op-to"
          v-model="to"
          type="date"
          class="op-input"
          @change="loadSummary"
        />
      </div>
      <div
        v-if="summary && !summary.meta.branch_locked && summary.branches.length > 1"
        class="op-field"
      >
        <label for="op-branch">Branch</label>
        <select
          id="op-branch"
          v-model="branchId"
          class="op-input"
          @change="loadSummary"
        >
          <option
            v-for="b in summary.branches"
            :key="b.id"
            :value="b.id"
          >
            {{ b.name }}
          </option>
        </select>
      </div>
    </div>

    <div
      v-if="loading && !summary"
      class="op-loading"
    >
      Calculating owner profit and loss...
    </div>

    <template v-else-if="summary">
      <div class="op-kpis">
        <article class="op-kpi op-kpi--primary">
          <span class="op-kpi__label">Total Sales</span>
          <strong class="op-kpi__value">{{ summary.kpis.total_sales.formatted }}</strong>
          <span class="op-kpi__hint">{{ summary.kpis.order_count }} completed/active orders</span>
        </article>
        <article class="op-kpi op-kpi--gold">
          <span class="op-kpi__label">Gross Profit (After Packet Cost)</span>
          <strong class="op-kpi__value">{{ summary.kpis.gross_profit.formatted }}</strong>
          <span class="op-kpi__hint">Product / Packet COGS: {{ summary.kpis.cogs.formatted }}</span>
        </article>
        <article class="op-kpi op-kpi--gold">
          <span class="op-kpi__label">Expenses + Salaries</span>
          <strong class="op-kpi__value">{{ summary.kpis.operating_outflow.formatted }}</strong>
          <span class="op-kpi__hint">
            Expenses: {{ summary.kpis.expenses_total.formatted }} · Salaries: {{ summary.kpis.salaries_total.formatted }}
          </span>
        </article>
        <article
          class="op-kpi"
          :class="summary.kpis.is_profitable ? 'op-kpi--profit' : 'op-kpi--loss'"
        >
          <span class="op-kpi__label">Net Owner Profit</span>
          <strong class="op-kpi__value">{{ summary.kpis.net_profit.formatted }}</strong>
          <span
            class="op-pill"
            :class="summary.kpis.is_profitable ? 'op-pill--profit' : 'op-pill--loss'"
          >
            {{ summary.kpis.is_profitable ? 'Profitable' : 'Net Loss' }}
          </span>
        </article>
        <article class="op-kpi op-kpi--change">
          <span class="op-kpi__label">Change Return</span>
          <strong class="op-kpi__value op-kpi__value--change">
            {{ summary.kpis.change_return?.formatted ?? '৳0.00' }}
          </strong>
          <span class="op-kpi__hint">
            Cash Received: {{ summary.kpis.cash_received?.formatted ?? '৳0.00' }}
          </span>
        </article>
      </div>

      <div class="op-grid">
        <section class="op-panel">
          <div class="op-panel__head">
            <h2>Profit &amp; Loss Statement</h2>
            <span>{{ summary.meta.from }} → {{ summary.meta.to }}</span>
          </div>
          <table class="op-table">
            <tbody>
              <tr>
                <td>Total Sales Revenue</td>
                <td class="op-right op-bold">{{ summary.kpis.total_sales.formatted }}</td>
              </tr>
              <tr>
                <td>Less: Biryani / Product Cost (COGS)</td>
                <td class="op-right">- {{ summary.kpis.cogs.formatted }}</td>
              </tr>
              <tr class="op-subtotal">
                <td>Gross Profit</td>
                <td class="op-right">{{ summary.kpis.gross_profit.formatted }}</td>
              </tr>
              <tr>
                <td>Less: Shop Operating Expenses</td>
                <td class="op-right">- {{ summary.kpis.expenses_total.formatted }}</td>
              </tr>
              <tr>
                <td>Less: Staff &amp; Waiter Salaries</td>
                <td class="op-right">- {{ summary.kpis.salaries_total.formatted }}</td>
              </tr>
              <tr class="op-total">
                <td>Net Owner Profit</td>
                <td class="op-right">{{ summary.kpis.net_profit.formatted }}</td>
              </tr>
            </tbody>
          </table>

          <div
            v-if="summary.expenses_by_category.length"
            class="op-subblock"
          >
            <h3>Expenses by Category</h3>
            <table class="op-table">
              <tbody>
                <tr
                  v-for="cat in summary.expenses_by_category"
                  :key="cat.category"
                >
                  <td>{{ cat.label }} ({{ cat.count }})</td>
                  <td class="op-right op-bold">{{ cat.formatted }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="op-panel">
          <div class="op-panel__head">
            <h2>Waiter &amp; Staff Sales Performance</h2>
            <span>{{ summary.waiter_performance.length }} staff</span>
          </div>
          <div
            v-if="!summary.waiter_performance.length"
            class="op-empty"
          >
            No waiter or staff orders in this period.
          </div>
          <table
            v-else
            class="op-table"
          >
            <thead>
              <tr>
                <th scope="col">Staff / Waiter</th>
                <th scope="col">Role</th>
                <th class="op-right" scope="col">Orders</th>
                <th class="op-right" scope="col">Total Sales</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="w in summary.waiter_performance"
                :key="`${w.user_id}-${w.name}`"
              >
                <td class="op-bold">{{ w.name }}</td>
                <td>{{ w.role }}</td>
                <td class="op-right">{{ w.order_count }}</td>
                <td class="op-right op-bold">{{ w.total_sales_formatted }}</td>
              </tr>
            </tbody>
          </table>

          <div
            v-if="summary.salaries_by_staff.length"
            class="op-subblock"
          >
            <h3>Salary Payouts</h3>
            <table class="op-table">
              <tbody>
                <tr
                  v-for="sal in summary.salaries_by_staff"
                  :key="sal.staff_name"
                >
                  <td>{{ sal.staff_name }} ({{ sal.staff_role || 'Staff' }})</td>
                  <td class="op-right op-bold">{{ sal.formatted }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <section class="op-panel">
        <div class="op-panel__head">
          <h2>Biryani Packet Summary ({{ summary.meta.from }} → {{ summary.meta.to }})</h2>
          <span>
            Brought In: {{ summary.packet_summary.brought_in_qty }} · Sold: {{ summary.packet_summary.sold_qty }} · Remaining: {{ summary.packet_summary.remaining_qty }}
          </span>
        </div>
        <div
          v-if="!summary.packet_summary.items.length"
          class="op-empty"
        >
          No packet stock or sales recorded in this period. Open "Daily Packets" under Inventory to enter today's packets.
        </div>
        <table
          v-else
          class="op-table"
        >
          <thead>
            <tr>
              <th scope="col">Biryani / Item</th>
              <th class="op-right" scope="col">Brought In</th>
              <th class="op-right" scope="col">Sold</th>
              <th class="op-right" scope="col">Waste / Staff</th>
              <th class="op-right" scope="col">Remaining</th>
              <th class="op-right" scope="col">Sales Value</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="pkt in summary.packet_summary.items"
              :key="pkt.product_id"
            >
              <td class="op-bold">{{ pkt.name }}</td>
              <td class="op-right">{{ pkt.brought_in_qty }}</td>
              <td class="op-right op-bold">{{ pkt.sold_qty }}</td>
              <td class="op-right">{{ pkt.waste_qty }}</td>
              <td class="op-right op-bold">{{ pkt.remaining_qty }}</td>
              <td class="op-right op-bold">{{ pkt.sales_formatted }}</td>
            </tr>
          </tbody>
        </table>
      </section>
    </template>
  </section>
</template>

<style lang="scss" scoped>
.op-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.op-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.op-header h1 {
  font-size: clamp(1.375rem, 2.2vw, 1.75rem);
  font-weight: 700;
  color: var(--app-text-primary, #111827);
  margin: 0;
}

.op-header p {
  margin: 4px 0 0;
  color: var(--app-text-muted, #4b5563);
  font-size: 0.9375rem;
}

.op-header__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.op-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
  padding: 12px 14px;
  background: #ffffff;
  border: 1px solid var(--app-card-border, #d1d5db);
}

.op-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 160px;
}

.op-field label {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-primary, #111827);
}

.op-input {
  min-height: 40px;
  padding: 8px 10px;
  border: 1px solid var(--app-border, #9ca3af);
  background: #ffffff;
  color: var(--app-text-primary, #111827);
  font-size: 0.9375rem;
}

.op-loading,
.op-empty {
  padding: 28px 16px;
  text-align: center;
  color: var(--app-text-muted, #4b5563);
}

.op-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
  gap: 12px;
}

.op-kpi {
  display: flex;
  flex-direction: column;
  gap: 5px;
  padding: 14px 16px;
  background: #ffffff;
  border: 1px solid var(--app-card-border, #d1d5db);
  border-top: 3px solid var(--app-primary, #276e5c);
}

.op-kpi--gold {
  border-top-color: var(--app-secondary, #c79e5e);
}

.op-kpi--profit {
  border-top-color: #14532d;
}

.op-kpi--loss {
  border-top-color: #991b1b;
}

.op-kpi--change {
  border-top-color: #9a3412;
}

.op-kpi__value--change {
  color: #9a3412;
}

.op-kpi__label {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-muted, #4b5563);
}

.op-kpi__value {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--app-text-primary, #111827);
  font-variant-numeric: tabular-nums;
}

.op-kpi__hint {
  font-size: 0.75rem;
  color: var(--app-text-muted, #4b5563);
}

.op-pill {
  display: inline-flex;
  width: fit-content;
  padding: 2px 8px;
  font-size: 0.75rem;
  font-weight: 600;
}

.op-pill--profit {
  background: var(--app-badge-success-bg, #dcfce7);
  color: var(--app-badge-success-text, #14532d);
  border: 1px solid var(--app-badge-success-border, #86efac);
}

.op-pill--loss {
  background: var(--app-badge-error-bg, #fee2e2);
  color: var(--app-badge-error-text, #991b1b);
  border: 1px solid var(--app-badge-error-border, #fca5a5);
}

.op-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
  gap: 16px;
}

.op-panel {
  background: #ffffff;
  border: 1px solid var(--app-card-border, #d1d5db);
  padding: 16px;
  overflow-x: auto;
}

.op-panel__head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
}

.op-panel__head h2 {
  font-size: 1.0625rem;
  font-weight: 600;
  color: var(--app-text-primary, #111827);
  margin: 0;
}

.op-panel__head span {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-muted, #4b5563);
}

.op-subblock {
  margin-top: 18px;
}

.op-subblock h3 {
  font-size: 0.9375rem;
  font-weight: 600;
  color: var(--app-text-primary, #111827);
  margin: 0 0 8px;
}

.op-table {
  width: 100%;
  border-collapse: collapse;
}

.op-table th {
  padding: 8px 10px;
  background: #f3f4f6;
  border: 1px solid #d1d5db;
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--app-text-primary, #111827);
  text-align: start;
}

.op-table td {
  padding: 8px 10px;
  border: 1px solid #d1d5db;
  font-size: 0.875rem;
  color: var(--app-text-primary, #111827);
}

.op-right {
  text-align: end !important;
  font-variant-numeric: tabular-nums;
}

.op-bold {
  font-weight: 600;
}

.op-subtotal td {
  background: #f9fafb;
  font-weight: 600;
}

.op-total td {
  background: #e6f2ee;
  color: #14532d;
  font-weight: 700;
  font-size: 0.9375rem;
}

.op-input:focus-visible {
  outline: 2px solid var(--app-focus-ring, #276e5c);
  outline-offset: 2px;
}
</style>
