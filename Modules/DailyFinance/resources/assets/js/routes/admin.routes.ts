import type { RouteRecordRaw } from 'vue-router'

const adminRoutes: RouteRecordRaw[] = [
  {
    path: 'owner-profit',
    name: 'admin.owner_profit.index',
    component: () => import('@/modules/dailyfinance/pages/admin/ownerProfit/Index.vue'),
    meta: {
      title: 'Owner Profit & Loss',
      pageHeader: false,
      permission: 'admin.daily_finance.index',
    },
  },
  {
    path: 'shop-expenses',
    name: 'admin.shop_expenses.index',
    component: () => import('@/modules/dailyfinance/pages/admin/shopExpenses/Index.vue'),
    meta: {
      title: 'Expenses & Salaries',
      pageHeader: false,
      permission: 'admin.daily_finance.index',
    },
  },
  {
    path: 'daily-finance',
    name: 'admin.daily_finance.index',
    component: () => import('@/modules/dailyfinance/pages/admin/dailyFinance/Index.vue'),
    meta: {
      title: 'dailyfinance::daily_finance.title',
      pageHeader: false,
      permission: 'admin.daily_finance.index',
    },
  },
]

export default adminRoutes
