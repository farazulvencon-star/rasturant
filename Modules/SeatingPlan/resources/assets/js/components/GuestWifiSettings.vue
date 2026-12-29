<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { getWifiSetup } from '@/modules/seatingPlan/api/wifi_portal.api.ts'
import type { WifiPortalSetup } from '@/modules/seatingPlan/contracts/TableHub.ts'

const enabled = defineModel<boolean>('enabled', { required: true })
const mode = defineModel<'link' | 'wifi'>('mode', { required: true })
const durations = defineModel<string>('durations', { required: true })
const cooldown = defineModel<number>('cooldown', { required: true })
defineProps<{ errors?: Record<string, any> | null }>()

const { t } = useI18n()
const toast = useToast()
const setup = ref<WifiPortalSetup | null>(null)

async function load() {
  try {
    setup.value = (await getWifiSetup()).data.body
  } catch {
    toast.error(t('core::errors.an_unexpected_error_occurred'))
  }
}

watch(enabled, (value) => value && !setup.value && void load(), { immediate: true })

async function download() {
  // The script depends on the saved Wi-Fi name and card type, which may have just changed.
  await load()
  if (!setup.value) return

  const url = URL.createObjectURL(new Blob([setup.value.script], { type: 'text/plain' }))
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = setup.value.filename
  anchor.click()
  setTimeout(() => URL.revokeObjectURL(url), 30_000)
}
</script>

<template>
  <VCol cols="12">
    <VSwitch
      v-model="enabled"
      color="primary"
      hide-details="auto"
      :label="t('setting::attributes.settings.table_hub_wifi_portal_enabled')"
    />
  </VCol>

  <template v-if="enabled">
    <VCol cols="12">
      <VRadioGroup
        v-model="mode"
        :error-messages="errors?.table_hub_qr_mode"
        :hint="t('setting::settings.table_hub_qr_mode_hint')"
        :label="t('setting::attributes.settings.table_hub_qr_mode')"
        persistent-hint
      >
        <VRadio
          v-for="value in ['link', 'wifi']"
          :key="value"
          :label="t(`setting::settings.table_hub_qr_mode_${value}`)"
          :value="value"
        />
      </VRadioGroup>
    </VCol>
    <VCol
      cols="12"
      sm="6"
    >
      <VTextField
        v-model="durations"
        :error-messages="errors?.table_hub_wifi_durations"
        :hint="t('setting::settings.guest_wifi_durations_hint')"
        :label="t('setting::attributes.settings.table_hub_wifi_durations')"
        persistent-hint
      />
    </VCol>
    <VCol
      cols="12"
      sm="6"
    >
      <VTextField
        v-model.number="cooldown"
        :error-messages="errors?.table_hub_wifi_cooldown_hours"
        :label="t('setting::attributes.settings.table_hub_wifi_cooldown_hours')"
        max="168"
        min="0"
        type="number"
      />
    </VCol>
    <VCol
      v-if="setup"
      cols="12"
    >
      <VAlert
        class="mb-3"
        :color="setup.router_online ? 'success' : 'warning'"
        variant="outlined"
      >
        {{
          setup.router_online
            ? t('setting::settings.guest_wifi_online', { count: setup.active_devices })
            : t('setting::settings.guest_wifi_offline')
        }}
      </VAlert>
      <VBtn
        color="primary"
        variant="outlined"
        @click="download"
      >
        <VIcon
          icon="tabler-download"
          start
        />
        {{ t('setting::settings.guest_wifi_download') }}
      </VBtn>
      <p class="text-body-2 mt-2 mb-0">{{ t('setting::settings.guest_wifi_secret') }}</p>
    </VCol>
  </template>
</template>
