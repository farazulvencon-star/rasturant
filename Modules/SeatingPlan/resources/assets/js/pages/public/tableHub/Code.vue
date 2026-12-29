<script lang="ts" setup>
import type { AxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import { findTableByCode } from '@/modules/seatingPlan/api/table_hub.api.ts'
import { withPhone } from '@/modules/seatingPlan/pages/public/tableHub/phone.ts'

const route = useRoute()
const router = useRouter()
const appStore = useAppStore()
const { t } = useI18n()

const code = ref(String(route.params.code || ''))
const loading = ref(false)
const error = ref<string | null>(null)
const logo = computed(() => appStore.logo || appStore.favicon || null)

onMounted(() => code.value && void open())

async function open() {
  if (loading.value || !code.value.trim()) return

  loading.value = true
  error.value = null

  try {
    const { link } = (await findTableByCode(code.value.trim())).data.body
    const query = (key: string) =>
      typeof route.query[key] === 'string' ? (route.query[key] as string) : null
    await router.replace(
      withPhone(link, query('mac'), query('spot'), route.query.connected === '1'),
    )
  } catch (cause: unknown) {
    error.value =
      (cause as AxiosError<{ message?: string }>).response?.data?.message ||
      t('seatingplan::table_hub.unavailable')
  } finally {
    loading.value = false
  }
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
        <h1>{{ t('seatingplan::table_hub.code_title') }}</h1>
      </header>

      <form
        class="hub-card hub-code"
        @submit.prevent="open"
      >
        <VTextField
          v-model="code"
          autocapitalize="characters"
          autocomplete="off"
          :error-messages="error || undefined"
          :hint="t('seatingplan::table_hub.code_hint')"
          :label="t('seatingplan::table_hub.code_label')"
          maxlength="6"
          persistent-hint
        />
        <VBtn
          block
          color="primary"
          :disabled="!code.trim()"
          :loading="loading"
          size="large"
          type="submit"
          variant="flat"
        >
          {{ t('seatingplan::table_hub.code_open') }}
        </VBtn>
      </form>
    </div>
  </main>
</template>

<style lang="scss" src="./table-hub.scss"></style>
