import { shallowMount } from '@vue/test-utils'
import * as Vue from 'vue'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import TableHubBill from './TableHubBill.vue'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))

const money = (amount: number) => ({ amount, formatted: `৳${amount}`, currency: 'BDT' })
const bill = {
  order_number: 12,
  items: [{ id: 1, name: 'Biryani', quantity: 2, total: money(500) }],
  subtotal: money(500),
  discount: null,
  charges: [],
  tax: money(0),
  total: money(500),
  paid: money(0),
  due: money(500),
}

function mountBill(props = {}) {
  return shallowMount(TableHubBill, {
    props: { bill, block: null, error: null, paying: false, ...props },
    global: {
      stubs: {
        VBtn: { template: '<button><slot /></button>' },
        VIcon: true,
        VTextField: {
          props: ['modelValue', 'errorMessages'],
          template:
            '<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
        },
      },
    },
  })
}

describe('table hub bill', () => {
  beforeAll(() => Object.assign(globalThis, { ref: Vue.ref }))

  it.each([
    ['01712345678', '01712345678'],
    ['+880 1712-345678', '01712345678'],
    ['০১৭১২৩৪৫৬৭৮', '01712345678'],
  ])('normalizes %s before paying', async (input, expected) => {
    const wrapper = mountBill()
    await wrapper.find('input').setValue(input)
    await wrapper.find('form').trigger('submit')
    expect(wrapper.emitted('pay')).toEqual([[expected]])
  })

  it('does not pay with an incomplete number', async () => {
    const wrapper = mountBill()
    await wrapper.find('input').setValue('0171')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.emitted('pay')).toBeUndefined()
  })

  it('explains a block instead of offering payment', () => {
    const wrapper = mountBill({ block: 'payment_after_food_ready' })
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.text()).toContain('payment_after_food_ready')
  })
})
