<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import type { WifiPortalStatus } from '@/modules/seatingPlan/contracts/TableHub.ts'
import GuestWifiTime from '@/modules/seatingPlan/pages/public/tableHub/Partials/GuestWifiTime.vue'
import { lastTableLink, withPhone } from '@/modules/seatingPlan/pages/public/tableHub/phone.ts'

const route = useRoute()
const router = useRouter()
const appStore = useAppStore()
const { t } = useI18n()

// The router adds the phone's address, and the name of the scanned card's network, to this page.
const mac = computed(() => (typeof route.query.mac === 'string' ? route.query.mac : ''))
const spot = computed(() => (typeof route.query.spot === 'string' ? route.query.spot : null))
const connected = computed(() => route.query.connected === '1')
const status = ref<WifiPortalStatus | null>(null)
const logo = computed(() => appStore.logo || appStore.favicon || null)
const returnTo = computed(() =>
  withPhone(lastTableLink() || '/table-order/wifi', mac.value, spot.value, true),
)

// The card already told us the table, so show all its options with Wi-Fi among them.
watch(
  () => status.value?.table_link,
  (link) => link && void router.replace(withPhone(link, mac.value, spot.value)),
)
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

      <div class="hub-card hub-panel">
        <GuestWifiTime
          @status="status = $event"
          :connected="connected"
          :mac="mac"
          :return-to="returnTo"
          :spot="spot"
        />
      </div>
    </div>
  </main>
</template>

<style lang="scss" src="./table-hub.scss"></style>
