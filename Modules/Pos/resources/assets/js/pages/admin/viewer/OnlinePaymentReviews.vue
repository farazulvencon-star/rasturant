<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import type { OnlinePayment } from '@/modules/pos/composables/onlinePayments.ts'

defineProps<{ payments: OnlinePayment[] }>()
defineEmits<{ (event: 'acknowledge', id: number): void }>()

const { t } = useI18n()
</script>

<template>
  <VAlert
    v-for="payment in payments"
    :key="payment.id"
    class="mb-2"
    color="warning"
    icon="tabler-alert-triangle"
    role="alert"
    variant="outlined"
  >
    <strong>
      {{
        t('pos::pos_viewer.online_payments.review_title', {
          amount: payment.amount.formatted,
          order: payment.order_number || payment.order_reference_no || '-',
          table: payment.table_name || '-',
        })
      }}
    </strong>
    <div>{{ t(`pos::pos_viewer.online_payments.reasons.${payment.reason || 'waiting'}`) }}</div>
    <div>
      {{ t('pos::pos_viewer.online_payments.transaction', { id: payment.transaction_id }) }}
    </div>
    <VBtn
      v-if="payment.can_acknowledge"
      class="mt-2"
      color="warning"
      variant="outlined"
      @click="$emit('acknowledge', payment.id)"
    >
      {{ t('pos::pos_viewer.online_payments.handled') }}
    </VBtn>
  </VAlert>
</template>
