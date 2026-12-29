import { beforeEach, describe, expect, it } from 'vitest'
import { lastTableLink, rememberTableLink, withPhone } from './phone.ts'

describe('guest phone links', () => {
  beforeEach(() => sessionStorage.clear())

  it('keeps the table token next to what the router reported', () => {
    expect(withPhone('/table-order/a?token=b', 'AA:BB', 't5-x', true)).toBe(
      '/table-order/a?token=b&mac=AA%3ABB&spot=t5-x&connected=1',
    )
    expect(withPhone('/t', null, null)).toBe('/t')
  })

  it('returns only to a table page of this site', () => {
    rememberTableLink('/table-order/a?token=b')
    expect(lastTableLink()).toBe('/table-order/a?token=b')
    rememberTableLink('https://example.com/')
    expect(lastTableLink()).toBeNull()
  })
})
