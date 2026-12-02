<script lang="ts" setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useToast } from 'vue-toastification'
import {
  createShopExpense,
  createStaffSalary,
  deleteShopExpense,
  deleteStaffSalary,
  getShopExpenses,
  getStaffSalaries,
  updateShopExpense,
  updateStaffSalary,
  type ShopExpenseItem,
  type ShopOption,
  type StaffSalaryItem,
} from '@/modules/dailyfinance/api/shopFinance.api.ts'

const toast = useToast()

const activeTab = ref<'expenses' | 'salaries'>('expenses')
const loading = ref(true)
const saving = ref(false)

const branchId = ref<number | null>(null)
const from = ref('')
const to = ref('')
const search = ref('')
const categoryFilter = ref('')

const branches = ref<{ id: number; name: string }[]>([])
const branchLocked = ref(false)
const categories = ref<ShopOption[]>([])
const paymentTypes = ref<ShopOption[]>([])
const paymentMethods = ref<ShopOption[]>([])
const staffList = ref<{ id: number; name: string; role: string }[]>([])

const expenses = ref<ShopExpenseItem[]>([])
const expensesSummary = ref<{ total_amount: { formatted: string }; count: number }>({
  total_amount: { formatted: '৳0.00' },
  count: 0,
})

const salaries = ref<StaffSalaryItem[]>([])
const salariesSummary = ref<{ total_amount: { formatted: string }; count: number }>({
  total_amount: { formatted: '৳0.00' },
  count: 0,
})

// Dialog state
const expenseDialogOpen = ref(false)
const editingExpenseId = ref<number | null>(null)
const expenseForm = reactive({
  expense_date: '',
  category: 'ingredients_bazar',
  title: '',
  amount: '',
  payment_method: 'cash',
  note: '',
})

const salaryDialogOpen = ref(false)
const editingSalaryId = ref<number | null>(null)
const salaryForm = reactive({
  user_id: null as number | null,
  staff_name: '',
  staff_role: 'Waiter',
  salary_month: '',
  paid_date: '',
  payment_type: 'monthly_salary',
  amount: '',
  payment_method: 'cash',
  note: '',
})

async function loadData() {
  loading.value = true
  try {
    const params = {
      branch_id: branchId.value,
      from: from.value || null,
      to: to.value || null,
      category: categoryFilter.value || null,
      search: search.value.trim() || null,
    }
    const [expRes, salRes] = await Promise.all([getShopExpenses(params), getStaffSalaries(params)])
    const expBody = expRes.data.body
    const salBody = salRes.data.body

    branchId.value = expBody.meta.branch_id
    if (!from.value) from.value = expBody.meta.from
    if (!to.value) to.value = expBody.meta.to
    branches.value = expBody.branches
    branchLocked.value = expBody.meta.branch_locked
    categories.value = expBody.meta.categories
    paymentMethods.value = expBody.meta.payment_methods

    expenses.value = expBody.items
    expensesSummary.value = expBody.summary

    paymentTypes.value = salBody.meta.payment_types
    staffList.value = salBody.meta.staff
    salaries.value = salBody.items
    salariesSummary.value = salBody.summary
  } catch {
    toast.error('Failed to load expenses and salaries.')
  } finally {
    loading.value = false
  }
}

function openCreateExpense() {
  editingExpenseId.value = null
  expenseForm.expense_date = to.value || new Date().toISOString().slice(0, 10)
  expenseForm.category = categories.value[0]?.id || 'ingredients_bazar'
  expenseForm.title = ''
  expenseForm.amount = ''
  expenseForm.payment_method = 'cash'
  expenseForm.note = ''
  expenseDialogOpen.value = true
}

function openEditExpense(item: ShopExpenseItem) {
  editingExpenseId.value = item.id
  expenseForm.expense_date = item.expense_date
  expenseForm.category = item.category
  expenseForm.title = item.title
  expenseForm.amount = String(item.amount)
  expenseForm.payment_method = item.payment_method
  expenseForm.note = item.note || ''
  expenseDialogOpen.value = true
}

async function submitExpense() {
  if (!expenseForm.title.trim() || !expenseForm.amount || saving.value) return
  saving.value = true
  try {
    const payload = {
      branch_id: branchId.value,
      expense_date: expenseForm.expense_date,
      category: expenseForm.category,
      title: expenseForm.title,
      amount: Number(expenseForm.amount),
      payment_method: expenseForm.payment_method,
      note: expenseForm.note || null,
    }
    if (editingExpenseId.value) {
      await updateShopExpense(editingExpenseId.value, payload)
      toast.success('Expense updated.')
    } else {
      await createShopExpense(payload)
      toast.success('Expense recorded.')
    }
    expenseDialogOpen.value = false
    await loadData()
  } catch {
    toast.error('Could not save expense.')
  } finally {
    saving.value = false
  }
}

async function removeExpense(id: number) {
  try {
    await deleteShopExpense(id)
    toast.success('Expense deleted.')
    await loadData()
  } catch {
    toast.error('Could not delete expense.')
  }
}

function openCreateSalary() {
  editingSalaryId.value = null
  const todayStr = to.value || new Date().toISOString().slice(0, 10)
  salaryForm.user_id = null
  salaryForm.staff_name = ''
  salaryForm.staff_role = 'Waiter'
  salaryForm.salary_month = todayStr.slice(0, 7)
  salaryForm.paid_date = todayStr
  salaryForm.payment_type = 'monthly_salary'
  salaryForm.amount = ''
  salaryForm.payment_method = 'cash'
  salaryForm.note = ''
  salaryDialogOpen.value = true
}

function openEditSalary(item: StaffSalaryItem) {
  editingSalaryId.value = item.id
  salaryForm.user_id = item.user_id
  salaryForm.staff_name = item.staff_name
  salaryForm.staff_role = item.staff_role || 'Staff'
  salaryForm.salary_month = item.salary_month
  salaryForm.paid_date = item.paid_date
  salaryForm.payment_type = item.payment_type
  salaryForm.amount = String(item.amount)
  salaryForm.payment_method = item.payment_method
  salaryForm.note = item.note || ''
  salaryDialogOpen.value = true
}

function onSelectStaffUser(userId: number | null) {
  salaryForm.user_id = userId
  const found = staffList.value.find((s) => s.id === userId)
  if (found) {
    salaryForm.staff_name = found.name
    salaryForm.staff_role = found.role
  }
}

async function submitSalary() {
  if (!salaryForm.staff_name.trim() || !salaryForm.amount || saving.value) return
  saving.value = true
  try {
    const payload = {
      branch_id: branchId.value,
      user_id: salaryForm.user_id,
      staff_name: salaryForm.staff_name,
      staff_role: salaryForm.staff_role,
      salary_month: salaryForm.salary_month,
      paid_date: salaryForm.paid_date,
      payment_type: salaryForm.payment_type,
      amount: Number(salaryForm.amount),
      payment_method: salaryForm.payment_method,
      note: salaryForm.note || null,
    }
    if (editingSalaryId.value) {
      await updateStaffSalary(editingSalaryId.value, payload)
      toast.success('Salary entry updated.')
    } else {
      await createStaffSalary(payload)
      toast.success('Salary payment recorded.')
    }
    salaryDialogOpen.value = false
    await loadData()
  } catch {
    toast.error('Could not save salary payment.')
  } finally {
    saving.value = false
  }
}

async function removeSalary(id: number) {
  try {
    await deleteStaffSalary(id)
    toast.success('Salary entry deleted.')
    await loadData()
  } catch {
    toast.error('Could not delete salary entry.')
  }
}

const staffSelectItems = computed(() => [
  { id: null, name: 'Custom / Helper (type below)' },
  ...staffList.value.map((s) => ({ id: s.id, name: `${s.name} (${s.role})` })),
])

onMounted(() => {
  void loadData()
})
</script>

<template>
  <section class="sf-page" aria-label="Shop Expenses and Staff Salaries">
    <header class="sf-header">
      <div>
        <h1>Expenses &amp; Staff Salaries</h1>
        <p>Record daily shop costs, bazar, utilities, rent, waiter wages, and staff salaries.</p>
      </div>
      <div class="sf-header__actions">
        <VBtn
          variant="outlined"
          color="secondary"
          prepend-icon="tabler-plus"
          @click="openCreateSalary"
        >
          Pay Salary
        </VBtn>
        <VBtn
          variant="flat"
          color="primary"
          prepend-icon="tabler-plus"
          @click="openCreateExpense"
        >
          Add Expense
        </VBtn>
      </div>
    </header>

    <div class="sf-kpis">
      <article class="sf-kpi sf-kpi--gold">
        <span class="sf-kpi__label">Total Shop Expenses</span>
        <strong class="sf-kpi__value">{{ expensesSummary.total_amount.formatted }}</strong>
        <span class="sf-kpi__hint">{{ expensesSummary.count }} entries in selected period</span>
      </article>
      <article class="sf-kpi sf-kpi--primary">
        <span class="sf-kpi__label">Total Staff Salaries</span>
        <strong class="sf-kpi__value">{{ salariesSummary.total_amount.formatted }}</strong>
        <span class="sf-kpi__hint">{{ salariesSummary.count }} payouts in selected period</span>
      </article>
    </div>

    <div class="sf-filters">
      <div class="sf-field">
        <label for="sf-from">From</label>
        <input
          id="sf-from"
          v-model="from"
          type="date"
          class="sf-input"
          @change="loadData"
        />
      </div>
      <div class="sf-field">
        <label for="sf-to">To</label>
        <input
          id="sf-to"
          v-model="to"
          type="date"
          class="sf-input"
          @change="loadData"
        />
      </div>
      <div
        v-if="!branchLocked && branches.length > 1"
        class="sf-field"
      >
        <label for="sf-branch">Branch</label>
        <select
          id="sf-branch"
          v-model="branchId"
          class="sf-input"
          @change="loadData"
        >
          <option
            v-for="b in branches"
            :key="b.id"
            :value="b.id"
          >
            {{ b.name }}
          </option>
        </select>
      </div>
      <div
        v-if="activeTab === 'expenses'"
        class="sf-field"
      >
        <label for="sf-cat">Category</label>
        <select
          id="sf-cat"
          v-model="categoryFilter"
          class="sf-input"
          @change="loadData"
        >
          <option value="">All Categories</option>
          <option
            v-for="c in categories"
            :key="c.id"
            :value="c.id"
          >
            {{ c.name }}
          </option>
        </select>
      </div>
      <div class="sf-field sf-field--grow">
        <label for="sf-search">Search</label>
        <input
          id="sf-search"
          v-model="search"
          type="search"
          class="sf-input"
          placeholder="Search title, staff, or note..."
          @keyup.enter="loadData"
        />
      </div>
    </div>

    <div class="sf-tabs" role="tablist">
      <button
        type="button"
        role="tab"
        :aria-selected="activeTab === 'expenses'"
        class="sf-tab"
        :class="{ 'is-active': activeTab === 'expenses' }"
        @click="activeTab = 'expenses'"
      >
        Shop Expenses ({{ expensesSummary.count }})
      </button>
      <button
        type="button"
        role="tab"
        :aria-selected="activeTab === 'salaries'"
        class="sf-tab"
        :class="{ 'is-active': activeTab === 'salaries' }"
        @click="activeTab = 'salaries'"
      >
        Staff &amp; Waiter Salaries ({{ salariesSummary.count }})
      </button>
    </div>

    <div class="sf-table-wrap">
      <div
        v-if="loading"
        class="sf-state"
      >
        Loading records...
      </div>

      <template v-else-if="activeTab === 'expenses'">
        <div
          v-if="!expenses.length"
          class="sf-state"
        >
          No shop expenses recorded in this date range. Click "Add Expense" to record one.
        </div>
        <table
          v-else
          class="sf-table"
        >
          <thead>
            <tr>
              <th scope="col">Date</th>
              <th scope="col">Category</th>
              <th scope="col">Title / Details</th>
              <th scope="col">Method</th>
              <th class="sf-col-right" scope="col">Amount</th>
              <th class="sf-col-actions" scope="col">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in expenses"
              :key="item.id"
            >
              <td class="sf-nowrap">{{ item.expense_date }}</td>
              <td>
                <span class="sf-badge sf-badge--neutral">{{ item.category_label }}</span>
              </td>
              <td>
                <div class="sf-title">{{ item.title }}</div>
                <div
                  v-if="item.note"
                  class="sf-sub"
                >
                  {{ item.note }}
                </div>
              </td>
              <td>{{ item.payment_method_label }}</td>
              <td class="sf-col-right sf-amount">{{ item.amount_formatted }}</td>
              <td class="sf-col-actions">
                <button
                  type="button"
                  class="sf-icon-btn"
                  aria-label="Edit expense"
                  @click="openEditExpense(item)"
                >
                  Edit
                </button>
                <button
                  type="button"
                  class="sf-icon-btn sf-icon-btn--danger"
                  aria-label="Delete expense"
                  @click="removeExpense(item.id)"
                >
                  Delete
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </template>

      <template v-else>
        <div
          v-if="!salaries.length"
          class="sf-state"
        >
          No salary payments recorded in this date range. Click "Pay Salary" to record one.
        </div>
        <table
          v-else
          class="sf-table"
        >
          <thead>
            <tr>
              <th scope="col">Paid Date</th>
              <th scope="col">Month</th>
              <th scope="col">Staff / Waiter</th>
              <th scope="col">Type</th>
              <th scope="col">Method</th>
              <th class="sf-col-right" scope="col">Amount</th>
              <th class="sf-col-actions" scope="col">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in salaries"
              :key="item.id"
            >
              <td class="sf-nowrap">{{ item.paid_date }}</td>
              <td class="sf-nowrap">{{ item.salary_month }}</td>
              <td>
                <div class="sf-title">{{ item.staff_name }}</div>
                <div class="sf-sub">{{ item.staff_role || 'Staff' }}</div>
              </td>
              <td>
                <span class="sf-badge sf-badge--primary">{{ item.payment_type_label }}</span>
              </td>
              <td>{{ item.payment_method_label }}</td>
              <td class="sf-col-right sf-amount">{{ item.amount_formatted }}</td>
              <td class="sf-col-actions">
                <button
                  type="button"
                  class="sf-icon-btn"
                  aria-label="Edit salary"
                  @click="openEditSalary(item)"
                >
                  Edit
                </button>
                <button
                  type="button"
                  class="sf-icon-btn sf-icon-btn--danger"
                  aria-label="Delete salary"
                  @click="removeSalary(item.id)"
                >
                  Delete
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </template>
    </div>

    <VDialog
      v-model="expenseDialogOpen"
      max-width="520"
    >
      <VCard class="sf-dialog">
        <VCardTitle>{{ editingExpenseId ? 'Edit Shop Expense' : 'Add Shop Expense' }}</VCardTitle>
        <VCardText>
          <div class="sf-form">
            <div class="sf-field">
              <label for="exp-date">Expense Date</label>
              <input
                id="exp-date"
                v-model="expenseForm.expense_date"
                type="date"
                class="sf-input"
              />
            </div>
            <div class="sf-field">
              <label for="exp-cat">Category</label>
              <select
                id="exp-cat"
                v-model="expenseForm.category"
                class="sf-input"
              >
                <option
                  v-for="c in categories"
                  :key="c.id"
                  :value="c.id"
                >
                  {{ c.name }}
                </option>
              </select>
            </div>
            <div class="sf-field">
              <label for="exp-title">Expense Title</label>
              <input
                id="exp-title"
                v-model="expenseForm.title"
                type="text"
                class="sf-input"
                placeholder="e.g. Basmati Rice, Gas Cylinder, Shop Rent"
              />
            </div>
            <div class="sf-form-row">
              <div class="sf-field">
                <label for="exp-amt">Amount (BDT)</label>
                <input
                  id="exp-amt"
                  v-model="expenseForm.amount"
                  type="number"
                  min="1"
                  step="0.01"
                  class="sf-input"
                  placeholder="0.00"
                />
              </div>
              <div class="sf-field">
                <label for="exp-method">Payment Method</label>
                <select
                  id="exp-method"
                  v-model="expenseForm.payment_method"
                  class="sf-input"
                >
                  <option
                    v-for="m in paymentMethods"
                    :key="m.id"
                    :value="m.id"
                  >
                    {{ m.name }}
                  </option>
                </select>
              </div>
            </div>
            <div class="sf-field">
              <label for="exp-note">Note (optional)</label>
              <textarea
                id="exp-note"
                v-model="expenseForm.note"
                rows="2"
                class="sf-input"
              />
            </div>
          </div>
        </VCardText>
        <VCardActions class="sf-dialog__actions">
          <VBtn
            variant="outlined"
            color="secondary"
            @click="expenseDialogOpen = false"
          >
            Cancel
          </VBtn>
          <VBtn
            variant="flat"
            color="primary"
            :loading="saving"
            @click="submitExpense"
          >
            Save Expense
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog
      v-model="salaryDialogOpen"
      max-width="540"
    >
      <VCard class="sf-dialog">
        <VCardTitle>{{ editingSalaryId ? 'Edit Salary Payment' : 'Record Staff / Waiter Salary' }}</VCardTitle>
        <VCardText>
          <div class="sf-form">
            <div class="sf-field">
              <label for="sal-user">Select Registered Staff / Waiter</label>
              <select
                id="sal-user"
                :value="salaryForm.user_id"
                class="sf-input"
                @change="onSelectStaffUser(($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null)"
              >
                <option
                  v-for="s in staffSelectItems"
                  :key="String(s.id)"
                  :value="s.id"
                >
                  {{ s.name }}
                </option>
              </select>
            </div>
            <div class="sf-form-row">
              <div class="sf-field">
                <label for="sal-name">Staff Name</label>
                <input
                  id="sal-name"
                  v-model="salaryForm.staff_name"
                  type="text"
                  class="sf-input"
                  placeholder="Staff full name"
                />
              </div>
              <div class="sf-field">
                <label for="sal-role">Role</label>
                <input
                  id="sal-role"
                  v-model="salaryForm.staff_role"
                  type="text"
                  class="sf-input"
                  placeholder="Waiter / Chef / Helper"
                />
              </div>
            </div>
            <div class="sf-form-row">
              <div class="sf-field">
                <label for="sal-month">Salary Month</label>
                <input
                  id="sal-month"
                  v-model="salaryForm.salary_month"
                  type="month"
                  class="sf-input"
                />
              </div>
              <div class="sf-field">
                <label for="sal-date">Paid Date</label>
                <input
                  id="sal-date"
                  v-model="salaryForm.paid_date"
                  type="date"
                  class="sf-input"
                />
              </div>
            </div>
            <div class="sf-form-row">
              <div class="sf-field">
                <label for="sal-type">Payment Type</label>
                <select
                  id="sal-type"
                  v-model="salaryForm.payment_type"
                  class="sf-input"
                >
                  <option
                    v-for="pt in paymentTypes"
                    :key="pt.id"
                    :value="pt.id"
                  >
                    {{ pt.name }}
                  </option>
                </select>
              </div>
              <div class="sf-field">
                <label for="sal-amt">Amount (BDT)</label>
                <input
                  id="sal-amt"
                  v-model="salaryForm.amount"
                  type="number"
                  min="1"
                  step="0.01"
                  class="sf-input"
                  placeholder="0.00"
                />
              </div>
            </div>
            <div class="sf-field">
              <label for="sal-method">Payment Method</label>
              <select
                id="sal-method"
                v-model="salaryForm.payment_method"
                class="sf-input"
              >
                <option
                  v-for="m in paymentMethods"
                  :key="m.id"
                  :value="m.id"
                >
                  {{ m.name }}
                </option>
              </select>
            </div>
            <div class="sf-field">
              <label for="sal-note">Note (optional)</label>
              <textarea
                id="sal-note"
                v-model="salaryForm.note"
                rows="2"
                class="sf-input"
              />
            </div>
          </div>
        </VCardText>
        <VCardActions class="sf-dialog__actions">
          <VBtn
            variant="outlined"
            color="secondary"
            @click="salaryDialogOpen = false"
          >
            Cancel
          </VBtn>
          <VBtn
            variant="flat"
            color="primary"
            :loading="saving"
            @click="submitSalary"
          >
            Save Salary
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </section>
</template>

<style lang="scss" scoped>
.sf-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.sf-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.sf-header h1 {
  font-size: clamp(1.375rem, 2.2vw, 1.75rem);
  font-weight: 700;
  color: var(--app-text-primary, #111827);
  margin: 0;
}

.sf-header p {
  margin: 4px 0 0;
  color: var(--app-text-muted, #4b5563);
  font-size: 0.9375rem;
}

.sf-header__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.sf-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 12px;
}

.sf-kpi {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 14px 16px;
  background: var(--app-surface, #ffffff);
  border: 1px solid var(--app-card-border, #d1d5db);
  border-top: 3px solid var(--app-primary, #276e5c);
}

.sf-kpi--gold {
  border-top-color: var(--app-secondary, #c79e5e);
}

.sf-kpi__label {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-muted, #4b5563);
}

.sf-kpi__value {
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--app-text-primary, #111827);
  font-variant-numeric: tabular-nums;
}

.sf-kpi__hint {
  font-size: 0.75rem;
  color: var(--app-text-muted, #4b5563);
}

.sf-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 12px;
  padding: 12px 14px;
  background: var(--app-surface, #ffffff);
  border: 1px solid var(--app-card-border, #d1d5db);
}

.sf-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 150px;
}

.sf-field--grow {
  flex: 1 1 200px;
}

.sf-field label {
  font-size: 0.8125rem;
  font-weight: 500;
  color: var(--app-text-primary, #111827);
}

.sf-input {
  min-height: 40px;
  padding: 8px 10px;
  border: 1px solid var(--app-border, #9ca3af);
  background: #ffffff;
  color: var(--app-text-primary, #111827);
  font-size: 0.9375rem;
}

.sf-tabs {
  display: flex;
  gap: 4px;
  border-bottom: 2px solid var(--app-card-border, #d1d5db);
}

.sf-tab {
  min-height: 44px;
  padding: 8px 18px;
  border: 1px solid transparent;
  border-bottom: 0;
  background: transparent;
  color: var(--app-text-muted, #4b5563);
  font-size: 0.9375rem;
  font-weight: 600;
  cursor: pointer;
}

.sf-tab.is-active {
  background: #ffffff;
  border-color: var(--app-card-border, #d1d5db);
  color: var(--app-primary, #276e5c);
  box-shadow: inset 0 3px 0 var(--app-primary, #276e5c);
}

.sf-table-wrap {
  width: 100%;
  overflow-x: auto;
  background: #ffffff;
  border: 1px solid var(--app-card-border, #d1d5db);
}

.sf-state {
  padding: 36px 16px;
  text-align: center;
  color: var(--app-text-muted, #4b5563);
}

.sf-table {
  width: 100%;
  min-width: 720px;
  border-collapse: collapse;
}

.sf-table th {
  padding: 10px 12px;
  background: #f3f4f6;
  border: 1px solid #d1d5db;
  border-bottom: 2px solid #9ca3af;
  color: var(--app-text-primary, #111827);
  font-size: 0.8125rem;
  font-weight: 600;
  text-align: start;
}

.sf-table td {
  padding: 8px 12px;
  border: 1px solid #d1d5db;
  vertical-align: middle;
  color: var(--app-text-primary, #111827);
  font-size: 0.875rem;
}

.sf-nowrap {
  white-space: nowrap;
}

.sf-col-right {
  text-align: end !important;
}

.sf-col-actions {
  width: 145px;
  white-space: nowrap;
}

.sf-title {
  font-weight: 600;
}

.sf-sub {
  font-size: 0.75rem;
  color: var(--app-text-muted, #4b5563);
}

.sf-amount {
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.sf-badge {
  display: inline-flex;
  align-items: center;
  padding: 3px 8px;
  font-size: 0.75rem;
  font-weight: 600;
}

.sf-badge--neutral {
  background: var(--app-badge-secondary-bg, #f5e9d3);
  color: var(--app-badge-secondary-text, #5c4014);
  border: 1px solid var(--app-badge-secondary-border, #c79e5e);
}

.sf-badge--primary {
  background: var(--app-badge-primary-bg, #e6f2ee);
  color: var(--app-badge-primary-text, #14532d);
  border: 1px solid var(--app-badge-primary-border, #7cb8a6);
}

.sf-icon-btn {
  min-height: 40px;
  padding: 4px 10px;
  border: 1px solid var(--app-card-border, #d1d5db);
  background: #ffffff;
  color: var(--app-text-primary, #111827);
  font-size: 0.8125rem;
  font-weight: 600;
  cursor: pointer;
  margin-inline-end: 6px;
}

.sf-icon-btn--danger {
  border-color: var(--app-badge-error-border, #fca5a5);
  background: var(--app-badge-error-bg, #fee2e2);
  color: var(--app-badge-error-text, #991b1b);
  margin-inline-end: 0;
}

.sf-dialog {
  padding: 8px;
}

.sf-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.sf-form-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.sf-dialog__actions {
  justify-content: flex-end;
  gap: 8px;
  padding: 12px 16px;
}

.sf-input:focus-visible,
.sf-tab:focus-visible,
.sf-icon-btn:focus-visible {
  outline: 2px solid var(--app-focus-ring, #276e5c);
  outline-offset: 2px;
}
</style>
