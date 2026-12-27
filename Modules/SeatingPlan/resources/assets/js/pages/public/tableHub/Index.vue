<script lang="ts" setup>
import type { AxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import { getTableHub, payTableBill } from '@/modules/seatingPlan/api/table_hub.api.ts'
import type { TableHub } from '@/modules/seatingPlan/contracts/TableHub.ts'
import TableHubBill from '@/modules/seatingPlan/pages/public/tableHub/Partials/TableHubBill.vue'
import TableOrderUnavailableState from '@/modules/seatingPlan/pages/public/tableOrder/Partials/TableOrderUnavailableState.vue'

const REFRESH_MS = 20_000
const PENDING_REFRESH_MS = 4_000

const route = useRoute()
const appStore = useAppStore()
const { t } = useI18n()

const uuid = computed(() => String(route.params.uuid || ''))
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : null))
const paymentId = computed(() =>
  typeof route.query.payment === 'string' ? route.query.payment : null,
)

const hub = ref<TableHub | null>(null)
const loading = ref(true)
const paying = ref(false)
const loadError = ref<string | null>(null)
const payError = ref<string | null>(null)
const openPanel = ref<'wifi' | 'bill' | null>(null)
const copyState = ref<'copied' | 'copy_failed' | null>(null)
let timer: ReturnType<typeof setTimeout> | null = null
let disposed = false

const logo = computed(() => appStore.logo || appStore.favicon || null)
const notice = computed(() => {
  const payment = hub.value?.payment

  return payment
    ? {
        ...payment,
        icon: {
          paid: 'tabler-circle-check',
          pending: 'tabler-clock',
          failed: 'tabler-alert-circle',
          review: 'tabler-user-question',
        }[payment.status],
      }
    : null
})

onMounted(async () => {
  document.addEventListener('visibilitychange', handleVisibility)
  await load()

  // A guest with an open bill most likely scanned to pay it.
  if (hub.value?.bill && hub.value.payment?.status !== 'pending') {
    openPanel.value = 'bill'
  }
})

onBeforeUnmount(() => {
  disposed = true
  document.removeEventListener('visibilitychange', handleVisibility)
  stop()
})

async function load(silent = false) {
  stop()
  loading.value = !silent

  try {
    hub.value = (await getTableHub(uuid.value, token.value, paymentId.value)).data.body
    loadError.value = null
  } catch (error: unknown) {
    // A failed background refresh keeps the last page readable on weak connections.
    if (!hub.value) {
      loadError.value =
        (error as AxiosError<{ message?: string }>).response?.data?.message ||
        t('seatingplan::table_hub.unavailable')
    }
  } finally {
    loading.value = false
    schedule()
  }
}

function schedule() {
  if (disposed || !hub.value || document.visibilityState === 'hidden') {
    return
  }

  timer = setTimeout(
    () => void load(true),
    hub.value.payment?.status === 'pending' ? PENDING_REFRESH_MS : REFRESH_MS,
  )
}

function stop() {
  if (timer) {
    clearTimeout(timer)
    timer = null
  }
}

function handleVisibility() {
  if (document.visibilityState === 'hidden') {
    stop()
  } else if (hub.value) {
    void load(true)
  }
}

function toggle(panel: 'wifi' | 'bill') {
  openPanel.value = openPanel.value === panel ? null : panel

  // Browsers cannot join a network, so the same tap at least puts the password on the clipboard.
  if (openPanel.value === 'wifi' && hub.value?.wifi?.password) {
    void copyPassword()
  }
}

async function copyPassword() {
  try {
    await navigator.clipboard.writeText(hub.value?.wifi?.password || '')
    copyState.value = 'copied'
  } catch {
    copyState.value = 'copy_failed'
  }
}

async function pay(phone: string) {
  if (paying.value) {
    return
  }

  paying.value = true
  payError.value = null

  try {
    const { redirect_url: redirectUrl } = (await payTableBill(uuid.value, token.value, { phone }))
      .data.body

    if (redirectUrl) {
      window.location.assign(redirectUrl)
      return
    }

    // Another guest finished paying while this page was open.
    await load(true)
  } catch (error: unknown) {
    payError.value =
      (error as AxiosError<{ message?: string }>).response?.data?.message ||
      t('seatingplan::table_hub.pay_failed')
  }

  paying.value = false
}
</script>

<template>
  <main class="table-hub">
    <div
      v-if="loading"
      class="table-hub__loading"
    >
      <VProgressCircular
        color="primary"
        indeterminate
      />
    </div>

    <TableOrderUnavailableState
      v-else-if="loadError || !hub"
      :message="loadError || t('seatingplan::table_hub.unavailable')"
      :title="t('seatingplan::tables.table_order.qr_not_active')"
      @retry="load()"
    />

    <div
      v-else
      class="table-hub__content"
    >
      <header class="hub-header">
        <img
          v-if="logo"
          alt=""
          class="hub-header__logo"
          :src="logo"
        />
        <h1>{{ hub.branch.name }}</h1>
        <p class="hub-header__table">{{ hub.table.name }}</p>
      </header>

      <section
        v-if="notice"
        class="hub-notice"
        :class="`hub-notice--${notice.status}`"
        role="status"
      >
        <VIcon
          :icon="notice.icon"
          size="28"
        />
        <div>
          <h2>{{ t(`seatingplan::table_hub.payment_${notice.status}_title`) }}</h2>
          <p>
            {{
              t(`seatingplan::table_hub.payment_${notice.status}`, {
                amount: notice.amount.formatted,
              })
            }}
          </p>
          <p class="hub-notice__id">
            {{ t('seatingplan::table_hub.transaction', { id: notice.transaction_id }) }}
          </p>
        </div>
      </section>

      <div class="hub-actions">
        <section
          v-if="hub.wifi"
          class="hub-card"
        >
          <button
            aria-controls="hub-wifi"
            :aria-expanded="openPanel === 'wifi'"
            class="hub-action"
            type="button"
            @click="toggle('wifi')"
          >
            <span class="hub-action__icon"><VIcon icon="tabler-wifi" /></span>
            <span class="hub-action__text">
              <strong>{{ t('seatingplan::table_hub.wifi') }}</strong>
              <span>{{
                t(
                  hub.wifi.timed
                    ? 'seatingplan::table_hub.wifi_timed_hint'
                    : 'seatingplan::table_hub.wifi_hint',
                )
              }}</span>
            </span>
            <VIcon :icon="openPanel === 'wifi' ? 'tabler-chevron-up' : 'tabler-chevron-down'" />
          </button>

          <div
            v-if="openPanel === 'wifi'"
            id="hub-wifi"
            class="hub-panel hub-wifi"
          >
            <template v-if="hub.wifi.timed">
              <ol>
                <li>
                  {{ t('seatingplan::table_hub.wifi_timed_step_1', { ssid: hub.wifi.ssid }) }}
                </li>
                <li>{{ t('seatingplan::table_hub.wifi_timed_step_2') }}</li>
              </ol>
              <VBtn
                block
                color="primary"
                :href="hub.wifi.login_url || undefined"
                size="large"
                variant="flat"
              >
                {{ t('seatingplan::table_hub.wifi_timed_open') }}
              </VBtn>
            </template>
            <template v-else>
            <dl>
              <div>
                <dt>{{ t('seatingplan::table_hub.wifi_network') }}</dt>
                <dd>{{ hub.wifi.ssid }}</dd>
              </div>
              <div>
                <dt>{{ t('seatingplan::table_hub.wifi_password') }}</dt>
                <dd>{{ hub.wifi.password || t('seatingplan::table_hub.wifi_open') }}</dd>
              </div>
            </dl>

            <VBtn
              v-if="hub.wifi.password"
              block
              color="primary"
              size="large"
              variant="flat"
              @click="copyPassword"
            >
              <VIcon
                icon="tabler-copy"
                start
              />
              {{ t('seatingplan::table_hub.copy_password') }}
            </VBtn>
            <p
              v-if="copyState"
              role="status"
            >
              {{ t(`seatingplan::table_hub.${copyState}`) }}
            </p>

            <p>{{ t('seatingplan::table_hub.wifi_steps') }}</p>
            </template>
          </div>
        </section>

        <section class="hub-card">
          <button
            aria-controls="hub-bill"
            :aria-expanded="openPanel === 'bill'"
            class="hub-action"
            type="button"
            @click="toggle('bill')"
          >
            <span class="hub-action__icon"><VIcon icon="tabler-receipt" /></span>
            <span class="hub-action__text">
              <strong>{{ t('seatingplan::table_hub.bill') }}</strong>
              <span>{{ t('seatingplan::table_hub.bill_hint') }}</span>
            </span>
            <strong
              v-if="hub.bill"
              class="hub-action__amount"
            >
              {{ hub.bill.due.formatted }}
            </strong>
            <VIcon :icon="openPanel === 'bill' ? 'tabler-chevron-up' : 'tabler-chevron-down'" />
          </button>

          <div
            v-if="openPanel === 'bill'"
            id="hub-bill"
            class="hub-panel"
          >
            <TableHubBill
              v-if="hub.bill"
              :bill="hub.bill"
              :block="hub.payment?.status === 'pending' ? 'payment_in_progress' : hub.payment_block"
              :error="payError"
              :paying="paying"
              :test-mode="hub.payment_test_mode"
              @pay="pay"
            />
            <p v-else>
              {{
                hub.payment_block === 'payment_needs_staff'
                  ? t('seatingplan::messages.table_qr_customer_errors.payment_needs_staff')
                  : t('seatingplan::table_hub.no_bill')
              }}
            </p>
          </div>
        </section>

        <a
          v-if="hub.whatsapp_url"
          class="hub-card hub-action"
          :href="hub.whatsapp_url"
          rel="noopener"
          target="_blank"
        >
          <span class="hub-action__icon"><VIcon icon="tabler-brand-whatsapp" /></span>
          <span class="hub-action__text">
            <strong>{{ t('seatingplan::table_hub.whatsapp') }}</strong>
            <span>{{ t('seatingplan::table_hub.whatsapp_hint') }}</span>
          </span>
          <VIcon icon="tabler-external-link" />
        </a>

        <a
          v-if="hub.review_url"
          class="hub-card hub-action"
          :href="hub.review_url"
          rel="noopener"
          target="_blank"
        >
          <span class="hub-action__icon"><VIcon icon="tabler-star" /></span>
          <span class="hub-action__text">
            <strong>{{ t('seatingplan::table_hub.review') }}</strong>
            <span>{{ t('seatingplan::table_hub.review_hint') }}</span>
          </span>
          <VIcon icon="tabler-external-link" />
        </a>

        <RouterLink
          v-if="hub.ordering_enabled"
          class="hub-card hub-action"
          :to="{ name: 'public.table_order.index', params: { uuid }, query: { token } }"
        >
          <span class="hub-action__icon"><VIcon icon="tabler-tools-kitchen-2" /></span>
          <span class="hub-action__text">
            <strong>{{ t('seatingplan::table_hub.menu') }}</strong>
            <span>{{ t('seatingplan::table_hub.menu_hint') }}</span>
          </span>
          <VIcon icon="tabler-chevron-right" />
        </RouterLink>
      </div>
    </div>
  </main>
</template>

<style lang="scss" src="./table-hub.scss"></style>
