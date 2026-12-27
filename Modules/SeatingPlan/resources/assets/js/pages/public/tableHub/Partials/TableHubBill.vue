<script lang="ts" setup>
import { useI18n } from 'vue-i18n'
import type { TableHubBill } from '@/modules/seatingPlan/contracts/TableHub.ts'

defineProps<{
  bill: TableHubBill
  block: string | null
  error: string | null
  paying: boolean
  testMode?: boolean
}>()

const emit = defineEmits<{
  (event: 'pay', phone: string): void
}>()

const { t } = useI18n()
const phone = ref('')
const phoneError = ref<string | null>(null)

/** Accept Bangla digits and the +880 prefix, which phones often insert by autofill. */
function normalizePhone(value: string) {
  return value
    .replace(/[০-৯]/g, (digit) => String('০১২৩৪৫৬৭৮৯'.indexOf(digit)))
    .replace(/\D/g, '')
    .replace(/^880/, '0')
}

function submit() {
  const normalized = normalizePhone(phone.value)
  phoneError.value = /^01[3-9]\d{8}$/.test(normalized)
    ? null
    : t('seatingplan::table_hub.phone_invalid')

  if (!phoneError.value) {
    emit('pay', normalized)
  }
}
</script>

<template>
  <div class="hub-bill">
    <ul>
      <li
        v-for="item in bill.items"
        :key="item.id"
      >
        <span>{{ item.quantity }} × {{ item.name }}</span>
        <span>{{ item.total.formatted }}</span>
      </li>
    </ul>

    <dl>
      <div>
        <dt>{{ t('seatingplan::table_hub.subtotal') }}</dt>
        <dd>{{ bill.subtotal.formatted }}</dd>
      </div>
      <div v-if="bill.discount && bill.discount.amount > 0">
        <dt>{{ t('seatingplan::table_hub.discount') }}</dt>
        <dd>− {{ bill.discount.formatted }}</dd>
      </div>
      <div
        v-for="charge in bill.charges"
        :key="charge.name"
      >
        <dt>{{ charge.name }}</dt>
        <dd>{{ charge.amount.formatted }}</dd>
      </div>
      <div v-if="bill.tax.amount > 0">
        <dt>{{ t('seatingplan::table_hub.tax') }}</dt>
        <dd>{{ bill.tax.formatted }}</dd>
      </div>
      <div v-if="bill.paid.amount > 0">
        <dt>{{ t('seatingplan::table_hub.total') }}</dt>
        <dd>{{ bill.total.formatted }}</dd>
      </div>
      <div v-if="bill.paid.amount > 0">
        <dt>{{ t('seatingplan::table_hub.already_paid') }}</dt>
        <dd>− {{ bill.paid.formatted }}</dd>
      </div>
      <div class="hub-bill__due">
        <dt>{{ t('seatingplan::table_hub.due') }}</dt>
        <dd>{{ bill.due.formatted }}</dd>
      </div>
    </dl>

    <p
      v-if="block"
      class="hub-bill__block"
    >
      <VIcon
        icon="tabler-info-circle"
        size="20"
      />
      {{ t(`seatingplan::messages.table_qr_customer_errors.${block}`) }}
    </p>

    <form
      v-else
      novalidate
      @submit.prevent="submit"
    >
      <VTextField
        v-model="phone"
        autocomplete="tel"
        :error-messages="phoneError || undefined"
        :hint="t('seatingplan::table_hub.phone_hint')"
        inputmode="tel"
        :label="t('seatingplan::table_hub.phone')"
        persistent-hint
        type="tel"
      />
      <VBtn
        block
        color="primary"
        :disabled="paying"
        :loading="paying"
        size="large"
        type="submit"
        variant="flat"
      >
        {{ t('seatingplan::table_hub.pay', { amount: bill.due.formatted }) }}
      </VBtn>
      <p
        v-if="error"
        class="hub-bill__error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="testMode"
        class="hub-bill__block"
      >
        {{ t('seatingplan::table_hub.pay_test_mode') }}
      </p>
      <img
        :alt="t('seatingplan::table_hub.pay_methods_alt')"
        class="hub-bill__eps"
        height="80"
        src="/images/pay-with-eps.png"
        width="440"
      />
      <p>{{ t('seatingplan::table_hub.pay_methods') }}</p>
    </form>
  </div>
</template>
