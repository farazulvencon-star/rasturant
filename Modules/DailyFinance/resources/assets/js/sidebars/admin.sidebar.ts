import type { SidebarList } from '@/modules/core/contracts/SidebarItem.ts'

export const adminSidebar: SidebarList = {
  target: 'admin',
  items: [
    {
      key: 'admin.owner_profit.index',
      label: 'Owner Profit & Loss',
      to: { name: 'admin.owner_profit.index' },
      icon: 'tabler-chart-pie',
      permission: 'admin.daily_finance.index',
      parentKey: 'admin.heading.operations',
      sort: 1,
    },
    {
      key: 'admin.daily_finance.index',
      label: 'dailyfinance::daily_finance.title',
      to: { name: 'admin.daily_finance.index' },
      icon: 'tabler-wallet',
      permission: 'admin.daily_finance.index',
      parentKey: 'admin.heading.operations',
      sort: 2,
    },
    {
      key: 'admin.shop_expenses.index',
      label: 'Expenses & Salaries',
      to: { name: 'admin.shop_expenses.index' },
      icon: 'tabler-receipt-2',
      permission: 'admin.daily_finance.index',
      parentKey: 'admin.heading.operations',
      sort: 3,
    },
  ],
}
