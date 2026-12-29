import type { RouteRecordRaw } from 'vue-router'

const publicRoutes: RouteRecordRaw[] = [
  {
    // Printed on the cards, so this address must stay short and must not change.
    path: '/t/:code?',
    name: 'public.table_code.index',
    component: () => import('@/modules/seatingPlan/pages/public/tableHub/Code.vue'),
    meta: {
      target: 'public',
    },
  },
  {
    path: '/table-order/wifi',
    name: 'public.guest_wifi.index',
    component: () => import('@/modules/seatingPlan/pages/public/tableHub/Wifi.vue'),
    meta: {
      target: 'public',
    },
  },
  {
    // Printed QR codes point here, so this address must not change.
    path: '/table-order/:uuid',
    name: 'public.table_hub.index',
    component: () => import('@/modules/seatingPlan/pages/public/tableHub/Index.vue'),
    meta: {
      target: 'public',
    },
  },
  {
    path: '/table-order/:uuid/menu',
    name: 'public.table_order.index',
    component: () => import('@/modules/seatingPlan/pages/public/tableOrder/Index.vue'),
    meta: {
      target: 'public',
    },
  },
]

export default publicRoutes
