import type { AxiosError } from 'axios'
import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { http } from '@/modules/core/api/http'
import { printPreview } from '@/modules/order/api/order.api'
import type { useQintrix } from '@/modules/printer/composables/qintrix.ts'

const POLL_MS = 15_000

export interface OnlinePayment {
  id: number
  status: string
  reason: string | null
  can_acknowledge: boolean
  amount: { formatted: string }
  transaction_id: string
  order_reference_no: string | null
  order_number: string | number | null
  table_name: string | null
}

interface Options {
  branchId: Ref<number | null>
  registerId: Ref<number | null>
  qintrix: ReturnType<typeof useQintrix>
  onPaid?: () => void
}

/** Announce table QR payments on the POS and print each receipt on exactly one register. */
export function useOnlinePayments(options: Options) {
  const { t } = useI18n()
  const toast = useToast()
  const reviews = ref<OnlinePayment[]>([])
  let timer: ReturnType<typeof setTimeout> | null = null
  let disposed = false

  onMounted(schedule)
  onBeforeUnmount(() => {
    disposed = true
    if (timer) clearTimeout(timer)
  })

  function schedule() {
    if (disposed) return
    timer = setTimeout(async () => {
      await poll()
      schedule()
    }, POLL_MS)
  }

  async function poll() {
    if (!options.branchId.value) return

    try {
      const { receipts, reviews: pending } = (
        await http.get('/v1/online-payments/feed', {
          params: { branch_id: options.branchId.value },
        })
      ).data.body as { receipts: OnlinePayment[]; reviews: OnlinePayment[] }

      reviews.value = pending
      for (const payment of receipts) await receive(payment)
    } catch {
      // The next poll retries; a temporary connection loss must not interrupt the cashier.
    }
  }

  async function receive(payment: OnlinePayment) {
    const { claimed } = (await http.post(`/v1/online-payments/${payment.id}/claim-receipt`)).data
      .body

    if (!claimed) return

    toast.success(
      t('pos::pos_viewer.online_payments.received', {
        amount: payment.amount.formatted,
        order: payment.order_number || payment.order_reference_no || '',
        table: payment.table_name || '-',
      }),
      { timeout: 15_000 },
    )
    options.onPaid?.()

    if (payment.order_reference_no) await printReceipt(payment)
  }

  async function printReceipt(payment: OnlinePayment) {
    let createJob: ReturnType<typeof options.qintrix.captureJobCreator>

    try {
      createJob = options.qintrix.captureJobCreator()
    } catch {
      // This register has no print agent; the cashier can print from the order list.
      return
    }

    try {
      const reference = payment.order_reference_no as string
      const preview = (
        await printPreview(reference, 'bill', undefined, options.registerId.value, 'pdf')
      ).data.body

      if (!preview.printer?.qintrix_id || !preview.printer?.paper_size) return

      const job = await createJob(
        preview.content,
        preview.printer.qintrix_id,
        preview.printer.paper_size,
        reference,
        'order-bill',
        'pdf',
        false,
      )
      if (!job) throw new Error('Print job was not acknowledged')
    } catch {
      toast.error(
        t('pos::pos_viewer.online_payments.print_failed', {
          order: payment.order_number || payment.order_reference_no || '',
        }),
        { timeout: false },
      )
    }
  }

  async function acknowledge(id: number) {
    try {
      await http.post(`/v1/online-payments/${id}/acknowledge`)
      reviews.value = reviews.value.filter((payment) => payment.id !== id)
    } catch (error: unknown) {
      toast.error(
        (error as AxiosError<{ message?: string }>).response?.data?.message ||
          t('core::errors.an_unexpected_error_occurred'),
      )
    }
  }

  return { reviews, acknowledge, poll }
}
