import { http } from '@/modules/core/api/http'

export function testEpsConnection(environment: 'live' | 'sandbox') {
  return http.post<{ message: string }>('/v1/payment-gateways/eps/test', { environment })
}
