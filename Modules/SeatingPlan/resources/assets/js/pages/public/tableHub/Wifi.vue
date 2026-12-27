<script lang="ts" setup>
import type { AxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import { getWifiStatus, startWifi } from '@/modules/seatingPlan/api/wifi_portal.api.ts'
import type { WifiPortalStatus } from '@/modules/seatingPlan/contracts/TableHub.ts'

const POLL_MS = 2_000
const SLOW_MS = 30_000

const route = useRoute()
const appStore = useAppStore()
const { t, locale } = useI18n()

// The router adds the phone's address when it opens this page.
const mac = computed(() => (typeof route.query.mac === 'string' ? route.query.mac : ''))
const connected = computed(() => route.query.connected === '1')
const status = ref<WifiPortalStatus | null>(null)
const loading = ref(true)
const waitingSince = ref<number | null>(null)
const slow = ref(false)
const error = ref<string | null>(null)
let timer: ReturnType<typeof setTimeout> | null = null

const logo = computed(() => appStore.logo || appStore.favicon || null)
const available = computed(() => status.value?.enabled && status.value.router_online)

onMounted(async () => {
  if (mac.value) {
    await refresh()
    if (status.value?.state === 'pending') wait()
  }
  loading.value = false
})
onBeforeUnmount(() => timer && clearTimeout(timer))

function message(cause: unknown) {
  return (
    (cause as AxiosError<{ message?: string }>).response?.data?.message ||
    t('seatingplan::messages.table_qr_customer_errors.wifi_unavailable')
  )
}

async function refresh() {
  try {
    status.value = (await getWifiStatus(mac.value)).data.body
    error.value = null
  } catch (cause: unknown) {
    if (!status.value) error.value = message(cause)
  }
}

async function choose(minutes: number) {
  if (waitingSince.value) return

  waitingSince.value = Date.now()
  error.value = null

  try {
    status.value = (await startWifi(mac.value, minutes)).data.body
    wait()
  } catch (cause: unknown) {
    waitingSince.value = null
    error.value = message(cause)
    await refresh()
  }
}

/** The router collects new permissions every few seconds; sign in as soon as it has this one. */
function wait() {
  waitingSince.value ??= Date.now()

  if (status.value?.state === 'ready') {
    signIn()
    return
  }

  if (status.value?.state !== 'pending') {
    waitingSince.value = null
    slow.value = false
    return
  }

  slow.value = Date.now() - waitingSince.value > SLOW_MS
  timer = setTimeout(async () => {
    await refresh()
    wait()
  }, POLL_MS)
}

function signIn() {
  const login = status.value?.login
  if (!login) return

  const url = new URL(login.url)
  const done = new URL('/table-order/wifi', window.location.origin)
  done.searchParams.set('mac', mac.value)
  done.searchParams.set('connected', '1')
  url.searchParams.set('username', login.username)
  url.searchParams.set('password', login.password)
  url.searchParams.set('dst', done.toString())
  window.location.assign(url.toString())
}

function label(minutes: number) {
  return minutes % 60 === 0
    ? t('seatingplan::table_hub.hours', { count: minutes / 60 }, minutes / 60)
    : t('seatingplan::table_hub.minutes', { count: minutes })
}

function time(value: string | null | undefined) {
  return value
    ? new Date(value).toLocaleString(locale.value, {
        weekday: 'short',
        hour: 'numeric',
        minute: '2-digit',
      })
    : ''
}
</script>

<template>
  <main class="table-hub">
    <div class="table-hub__content">
      <header class="hub-header">
        <img
          v-if="logo"
          alt=""
          class="hub-header__logo"
          :src="logo"
        />
        <h1>{{ t('seatingplan::table_hub.wifi') }}</h1>
        <p
          v-if="status?.ssid"
          class="hub-header__table"
        >
          {{ status.ssid }}
        </p>
      </header>

      <div
        class="hub-card hub-panel hub-wifi"
        role="status"
      >
        <VProgressCircular
          v-if="loading"
          color="primary"
          indeterminate
        />
        <p v-else-if="!mac">{{ t('seatingplan::table_hub.wifi_not_joined') }}</p>
        <template v-else-if="waitingSince">
          <VProgressCircular
            color="primary"
            indeterminate
          />
          <p>
            {{ t(`seatingplan::table_hub.${slow ? 'wifi_slow' : 'wifi_connecting'}`) }}
          </p>
        </template>
        <template v-else-if="status?.state === 'ready'">
          <h2>
            {{
              connected
                ? t('seatingplan::table_hub.wifi_connected_title')
                : t('seatingplan::table_hub.wifi_ready', { time: time(status.expires_at) })
            }}
          </h2>
          <p v-if="connected">
            {{ t('seatingplan::table_hub.wifi_connected', { time: time(status.expires_at) }) }}
          </p>
          <VBtn
            v-else
            block
            color="primary"
            size="large"
            variant="flat"
            @click="signIn"
          >
            {{ t('seatingplan::table_hub.wifi_connect') }}
          </VBtn>
        </template>
        <template v-else-if="status?.state === 'used'">
          <h2>{{ t('seatingplan::table_hub.wifi_used_title') }}</h2>
          <p>{{ t('seatingplan::table_hub.wifi_used', { time: time(status.available_at) }) }}</p>
        </template>
        <template v-else-if="available">
          <h2>{{ t('seatingplan::table_hub.wifi_choose') }}</h2>
          <div class="hub-wifi__choices">
            <VBtn
              v-for="minutes in status?.durations"
              :key="minutes"
              block
              color="primary"
              size="large"
              variant="outlined"
              @click="choose(minutes)"
            >
              {{ label(minutes) }}
            </VBtn>
          </div>
        </template>
        <p v-else-if="!error">
          {{ t('seatingplan::messages.table_qr_customer_errors.wifi_unavailable') }}
        </p>
        <p
          v-if="error"
          role="alert"
        >
          {{ error }}
        </p>
      </div>
    </div>
  </main>
</template>

<style lang="scss" src="./table-hub.scss"></style>
