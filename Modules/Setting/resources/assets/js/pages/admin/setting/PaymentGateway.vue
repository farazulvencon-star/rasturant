<script lang="ts" setup>
import type { AxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useForm } from '@/modules/core/composables/form.ts'
import { testEpsConnection } from '@/modules/payment/api/eps.api.ts'
import { useSetting } from '@/modules/setting/composables/setting.ts'

type Environment = 'live' | 'sandbox'

const secrets = ['password', 'hash_key']
const fields = ['merchant_id', 'store_id', 'username', ...secrets]

const { getSettings, store, update } = useSetting()
const { t } = useI18n()

const form = useForm<Record<string, any>>({
  eps_enabled: false,
  eps_environment: 'sandbox',
  ...Object.fromEntries(
    ['live', 'sandbox'].flatMap((environment) =>
      fields.map((field) => [`eps_${environment}_${field}`, null]),
    ),
  ),
})
const testing = ref(false)
const testResult = ref<{ ok: boolean; message: string } | null>(null)

const environment = computed(() => form.state.eps_environment as Environment)
const modes = computed(() =>
  (['sandbox', 'live'] as const).map((id) => ({ id, name: t(`setting::settings.eps_mode_${id}`) })),
)

watch(environment, () => (testResult.value = null))
onMounted(load)

async function load() {
  const response = await getSettings('payment_gateway')
  if (response !== false) Object.assign(form.state, response.settings)
}

async function submit() {
  testResult.value = null
  if (await form.submit(() => update('payment_gateway', form.state))) await load()
}

async function test() {
  testing.value = true
  testResult.value = null

  try {
    const response = await testEpsConnection(environment.value)
    testResult.value = { ok: true, message: response.data.message }
  } catch (error: unknown) {
    testResult.value = {
      ok: false,
      message:
        (error as AxiosError<{ message?: string }>).response?.data?.message ||
        t('core::errors.an_unexpected_error_occurred'),
    }
  }

  testing.value = false
}
</script>

<template>
  <PageLoader :loading="store.loading" />

  <VForm
    v-if="!store.loading"
    autocomplete="off"
    @submit.prevent="submit"
  >
    <VRow>
      <VCol
        cols="12"
        md="8"
      >
        <VRow>
          <VCol cols="12">
            <div class="text-subtitle-1 font-weight-medium mb-2">
              {{ t('setting::settings.eps_title') }}
            </div>
            <div class="text-body-2">{{ t('setting::settings.eps_description') }}</div>
          </VCol>

          <VCol
            cols="12"
            sm="6"
          >
            <VSwitch
              v-model="form.state.eps_enabled"
              color="primary"
              hide-details="auto"
              :label="t('setting::attributes.settings.eps_enabled')"
            />
          </VCol>
          <VCol
            cols="12"
            sm="6"
          >
            <VSelect
              v-model="form.state.eps_environment"
              :error-messages="form.errors.value?.eps_environment"
              item-title="name"
              item-value="id"
              :items="modes"
              :label="t('setting::attributes.settings.eps_environment')"
            />
          </VCol>

          <VCol
            v-if="environment === 'sandbox'"
            cols="12"
          >
            <VAlert
              color="warning"
              icon="tabler-alert-triangle"
              variant="outlined"
            >
              {{ t('setting::settings.eps_sandbox_warning') }}
            </VAlert>
          </VCol>

          <VCol
            v-for="field in fields"
            :key="`${environment}-${field}`"
            cols="12"
            sm="6"
          >
            <VTextField
              v-model="form.state[`eps_${environment}_${field}`]"
              :autocomplete="secrets.includes(field) ? 'new-password' : 'off'"
              :error-messages="form.errors.value?.[`eps_${environment}_${field}`]"
              :hint="
                form.state[`eps_${environment}_${field}_saved`]
                  ? t('setting::settings.eps_secret_saved')
                  : undefined
              "
              :label="t(`setting::attributes.settings.eps_${environment}_${field}`)"
              persistent-hint
              :type="secrets.includes(field) ? 'password' : 'text'"
            />
          </VCol>

          <VCol cols="12">
            <VBtn
              color="primary"
              :loading="testing"
              variant="outlined"
              @click="test"
            >
              {{ t('setting::settings.eps_test') }}
            </VBtn>
            <p class="text-body-2 mt-2 mb-0">{{ t('setting::settings.eps_test_hint') }}</p>
            <VAlert
              v-if="testResult"
              class="mt-3"
              :color="testResult.ok ? 'success' : 'error'"
              role="status"
              variant="outlined"
            >
              {{ testResult.message }}
            </VAlert>
          </VCol>
        </VRow>
      </VCol>
    </VRow>

    <VRow>
      <VCol cols="12">
        <VBtn
          :disabled="form.loading.value"
          :loading="form.loading.value"
          type="submit"
        >
          <VIcon
            icon="tabler-credit-card"
            start
          />
          {{ t('admin::admin.buttons.save') }}
        </VBtn>
      </VCol>
    </VRow>
  </VForm>
</template>
