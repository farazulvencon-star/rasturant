import type { InjectionKey } from 'vue'
import type { UseCart } from '@/modules/cart/composables/cart'

export interface PosCustomerDisplayController {
  inspectOrderForDisplay: (orderId: number | string | null) => Promise<void>
  syncActiveOrderDisplay: () => Promise<void>
}

export const posCartKey: InjectionKey<UseCart> = Symbol('pos-cart')
export const posCustomerDisplayKey: InjectionKey<PosCustomerDisplayController> = Symbol('pos-customer-display')
