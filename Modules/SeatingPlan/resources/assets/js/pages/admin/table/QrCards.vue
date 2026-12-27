<script lang="ts" setup>
import QRCodeVue3 from 'qrcode-vue3'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useAppStore } from '@/modules/core/stores/appStore.ts'
import { getTableQrCards } from '@/modules/seatingPlan/api/table_hub.api.ts'
import type { TableQrCards } from '@/modules/seatingPlan/contracts/TableHub.ts'
import './qr-cards.css'
import cardStyles from './qr-cards.css?inline'

const { t } = useI18n()
const toast = useToast()
const appStore = useAppStore()
const cards = ref<TableQrCards | null>(null)
const loading = ref(true)
const cardsElement = ref<HTMLElement | null>(null)

onMounted(async () => {
  try {
    cards.value = (await getTableQrCards()).data.body
  } catch {
    toast.error(t('core::errors.an_unexpected_error_occurred'))
  } finally {
    loading.value = false
  }
})

function absoluteLink(link: string) {
  return new URL(link, window.location.origin).toString()
}

/** Print only the cards, without the admin layout around them. */
async function print(tableId?: number) {
  const elements = [
    ...(cardsElement.value?.querySelectorAll<HTMLElement>('.qr-card') || []),
  ].filter((element) => !tableId || element.dataset.tableId === String(tableId))
  const frame = document.createElement('iframe')
  frame.setAttribute('aria-hidden', 'true')
  frame.style.cssText =
    'position:fixed;inset-block-start:-10000px;inline-size:800px;block-size:1000px'
  document.body.append(frame)

  const frameWindow = frame.contentWindow
  const frameDocument = frame.contentDocument

  if (!frameWindow || !frameDocument) {
    frame.remove()
    toast.error(t('core::errors.an_unexpected_error_occurred'))
    return
  }

  const style = frameDocument.createElement('style')
  style.textContent = `@page { size: A4; margin: 10mm; }\n${cardStyles}`
  const container = frameDocument.createElement('main')
  container.className = 'qr-cards'
  elements.forEach((element) => container.append(frameDocument.importNode(element, true)))
  frameDocument.head.append(style)
  frameDocument.body.append(container)

  await Promise.allSettled([...frameDocument.images].map((image) => image.decode()))

  frameWindow.addEventListener('afterprint', () => frame.remove(), { once: true })
  frameWindow.focus()
  frameWindow.print()
}
</script>

<template>
  <VCard>
    <VCardText>
      <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-4">
        <p class="mb-0">{{ t('seatingplan::tables.qr_cards.description') }}</p>
        <VBtn
          color="primary"
          :disabled="!cards?.tables.length"
          @click="print()"
        >
          <VIcon
            icon="tabler-printer"
            start
          />
          {{ t('seatingplan::tables.qr_cards.print_all') }}
        </VBtn>
      </div>

      <VProgressLinear
        v-if="loading"
        color="primary"
        indeterminate
      />

      <VAlert
        v-if="cards && !cards.wifi"
        class="mb-4"
        color="warning"
        variant="outlined"
      >
        {{ t('seatingplan::tables.qr_cards.wifi_missing') }}
      </VAlert>

      <p v-if="cards && !cards.tables.length">{{ t('seatingplan::tables.qr_cards.empty') }}</p>

      <div
        v-if="cards"
        ref="cardsElement"
        class="qr-cards"
      >
        <article
          v-for="table in cards.tables"
          :key="table.id"
          class="qr-card"
          :data-table-id="table.id"
        >
          <img
            v-if="appStore.logo"
            alt=""
            class="qr-card__logo"
            :src="appStore.logo"
          />
          <h2 class="qr-card__name">{{ table.name }}</h2>
          <p class="qr-card__branch">{{ table.branch }}</p>

          <div class="qr-card__codes">
            <section v-if="cards.wifi">
              <h3>{{ t('seatingplan::tables.qr_cards.wifi') }}</h3>
              <QRCodeVue3
                :corners-square-options="{ type: 'square', color: '#000000' }"
                :dots-options="{ type: 'square', color: '#000000' }"
                :height="400"
                :qr-options="{ typeNumber: 0, mode: 'Byte', errorCorrectionLevel: 'M' }"
                :value="cards.wifi.qr"
                :width="400"
              />
              <p>{{ t('seatingplan::tables.qr_cards.wifi_hint_local') }}</p>
              <p>{{ t('seatingplan::tables.qr_cards.wifi_hint') }}</p>
            </section>
            <section>
              <h3>{{ t('seatingplan::tables.qr_cards.table_page') }}</h3>
              <QRCodeVue3
                :corners-square-options="{ type: 'square', color: '#000000' }"
                :dots-options="{ type: 'square', color: '#000000' }"
                :height="400"
                :qr-options="{ typeNumber: 0, mode: 'Byte', errorCorrectionLevel: 'M' }"
                :value="absoluteLink(table.link)"
                :width="400"
              />
              <p>{{ t('seatingplan::tables.qr_cards.table_page_hint_local') }}</p>
              <p>{{ t('seatingplan::tables.qr_cards.table_page_hint') }}</p>
            </section>
          </div>

          <VBtn
            class="qr-card__print mt-3"
            color="primary"
            size="small"
            variant="outlined"
            @click="print(table.id)"
          >
            {{ t('seatingplan::tables.qr_cards.print_one') }}
          </VBtn>
        </article>
      </div>
    </VCardText>
  </VCard>
</template>
