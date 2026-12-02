import {
  getConfiguration,
  getOrders,
  moveToNextStatus,
  updateOrderStatus,
} from '@/modules/pos/api/kitchenViewer.api.ts'

export function useKitchenViewer() {
  return { getOrders, getConfiguration, moveToNextStatus, updateOrderStatus }
}
