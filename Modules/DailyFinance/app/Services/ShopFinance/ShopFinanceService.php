<?php

namespace Modules\DailyFinance\Services\ShopFinance;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Branch\Models\Branch;
use Modules\Branch\Services\BranchAccess\BranchAccessServiceInterface;
use Modules\DailyFinance\Models\ShopExpense;
use Modules\DailyFinance\Models\StaffSalary;
use Modules\Inventory\Models\DailyPacketBatch;
use Modules\Order\Enums\OrderProductStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Payment\Enums\PaymentMethod;
use Modules\Payment\Enums\PaymentType;
use Modules\Payment\Models\Payment;
use Modules\Product\Models\Product;
use Modules\Support\Money;
use Modules\User\Enums\DefaultRole;
use Modules\User\Models\User;

class ShopFinanceService implements ShopFinanceServiceInterface
{
    public const EXPENSE_CATEGORIES = [
        'ingredients_bazar' => 'Ingredients & Bazar',
        'packaging' => 'Packaging & Boxes',
        'gas_fuel' => 'Gas & Fuel',
        'utilities' => 'Electricity, Water & Internet',
        'rent' => 'Shop Rent',
        'maintenance' => 'Repair & Maintenance',
        'marketing' => 'Marketing & Promotion',
        'misc' => 'Miscellaneous',
    ];

    public const SALARY_PAYMENT_TYPES = [
        'monthly_salary' => 'Monthly Salary',
        'daily_wage' => 'Daily Wage',
        'advance' => 'Salary Advance',
        'bonus' => 'Bonus / Overtime',
    ];

    public const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'bank' => 'Bank Transfer',
    ];

    public function __construct(protected BranchAccessServiceInterface $branchAccess) {}

    /** @return array{branch: ?Branch, branches: \Illuminate\Support\Collection, currency: string, timezone: string, from: string, to: string, branchLocked: bool} */
    private function resolveContext(array $filters): array
    {
        $branchId = $this->branchAccess->resolve(isset($filters['branch_id']) ? (int) $filters['branch_id'] : null);
        $branches = Branch::query()
            ->withoutGlobalActive()
            ->when($this->branchAccess->assignedBranchId(), fn (Builder $query, int $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get(['id', 'name', 'currency', 'timezone']);

        $branch = $branchId ? $branches->firstWhere('id', $branchId) : $branches->first();
        abort_if($branchId && ! $branch, 404);

        $currency = $branch?->currency ?: setting('default_currency', 'BDT');
        $timezone = $branch?->timezone ?: config('app.timezone');
        $today = CarbonImmutable::now($timezone)->toDateString();

        $from = ! empty($filters['from']) ? (string) $filters['from'] : CarbonImmutable::now($timezone)->startOfMonth()->toDateString();
        $to = ! empty($filters['to']) ? (string) $filters['to'] : $today;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'branch' => $branch,
            'branches' => $branches,
            'currency' => $currency,
            'timezone' => $timezone,
            'from' => $from,
            'to' => $to,
            'branchLocked' => $this->branchAccess->assignedBranchId() !== null,
        ];
    }

    /** {@inheritDoc} */
    public function listExpenses(array $filters = []): array
    {
        $ctx = $this->resolveContext($filters);
        $branch = $ctx['branch'];
        $currency = $ctx['currency'];

        $query = ShopExpense::query()
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->whereBetween('expense_date', [$ctx['from'], $ctx['to']])
            ->when(! empty($filters['category']), fn (Builder $q) => $q->where('category', (string) $filters['category']))
            ->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
                $term = '%'.trim((string) $filters['search']).'%';
                $q->where(fn (Builder $inner) => $inner->where('title', 'like', $term)->orWhere('note', 'like', $term));
            })
            ->with('creator:id,name')
            ->orderByDesc('expense_date')
            ->orderByDesc('id');

        $items = $query->get();
        $totalAmount = (float) $items->sum('amount');

        $byCategory = $items->groupBy('category')->map(function ($group, string $cat) use ($currency): array {
            $sum = (float) $group->sum('amount');

            return [
                'category' => $cat,
                'label' => self::EXPENSE_CATEGORIES[$cat] ?? $cat,
                'count' => $group->count(),
                'amount' => $sum,
                'formatted' => (new Money($sum, $currency))->format(),
            ];
        })->values()->all();

        return [
            'meta' => [
                'branch_id' => $branch?->id,
                'from' => $ctx['from'],
                'to' => $ctx['to'],
                'currency' => $currency,
                'branch_locked' => $ctx['branchLocked'],
                'categories' => collect(self::EXPENSE_CATEGORIES)->map(fn ($label, $id) => ['id' => $id, 'name' => $label])->values()->all(),
                'payment_methods' => collect(self::PAYMENT_METHODS)->map(fn ($label, $id) => ['id' => $id, 'name' => $label])->values()->all(),
            ],
            'branches' => $ctx['branches']->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'summary' => [
                'total_amount' => (new Money($totalAmount, $currency))->toArray(),
                'count' => $items->count(),
                'by_category' => $byCategory,
            ],
            'items' => $items->map(fn (ShopExpense $e) => [
                'id' => $e->id,
                'branch_id' => $e->branch_id,
                'expense_date' => $e->expense_date?->format('Y-m-d'),
                'category' => $e->category,
                'category_label' => self::EXPENSE_CATEGORIES[$e->category] ?? $e->category,
                'title' => $e->title,
                'amount' => (float) $e->amount,
                'amount_formatted' => (new Money((float) $e->amount, $e->currency ?: $currency))->format(),
                'payment_method' => $e->payment_method,
                'payment_method_label' => self::PAYMENT_METHODS[$e->payment_method] ?? $e->payment_method,
                'note' => $e->note,
                'creator_name' => $e->creator?->name,
            ])->values()->all(),
        ];
    }

    /** {@inheritDoc} */
    public function storeExpense(array $data): ShopExpense
    {
        $branchId = $this->branchAccess->resolve(isset($data['branch_id']) ? (int) $data['branch_id'] : null);
        $branch = Branch::query()->withoutGlobalActive()->findOrFail($branchId);

        return ShopExpense::query()->create([
            'branch_id' => $branch->id,
            'expense_date' => $data['expense_date'],
            'category' => $data['category'],
            'title' => trim((string) $data['title']),
            'amount' => round((float) $data['amount'], 2),
            'currency' => $branch->currency ?: setting('default_currency', 'BDT'),
            'payment_method' => $data['payment_method'] ?? 'cash',
            'note' => isset($data['note']) ? trim((string) $data['note']) : null,
            'created_by' => auth()->id(),
        ]);
    }

    /** {@inheritDoc} */
    public function updateExpense(int $id, array $data): ShopExpense
    {
        $expense = ShopExpense::query()->findOrFail($id);
        $this->branchAccess->resolve($expense->branch_id);

        $expense->update([
            'expense_date' => $data['expense_date'],
            'category' => $data['category'],
            'title' => trim((string) $data['title']),
            'amount' => round((float) $data['amount'], 2),
            'payment_method' => $data['payment_method'] ?? $expense->payment_method,
            'note' => isset($data['note']) ? trim((string) $data['note']) : null,
        ]);

        return $expense->refresh();
    }

    public function deleteExpense(int $id): void
    {
        $expense = ShopExpense::query()->findOrFail($id);
        $this->branchAccess->resolve($expense->branch_id);
        $expense->delete();
    }

    /** {@inheritDoc} */
    public function listSalaries(array $filters = []): array
    {
        $ctx = $this->resolveContext($filters);
        $branch = $ctx['branch'];
        $currency = $ctx['currency'];

        $query = StaffSalary::query()
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->whereBetween('paid_date', [$ctx['from'], $ctx['to']])
            ->when(! empty($filters['salary_month']), fn (Builder $q) => $q->where('salary_month', (string) $filters['salary_month']))
            ->when(! empty($filters['payment_type']), fn (Builder $q) => $q->where('payment_type', (string) $filters['payment_type']))
            ->when(! empty($filters['search']), function (Builder $q) use ($filters): void {
                $term = '%'.trim((string) $filters['search']).'%';
                $q->where(fn (Builder $inner) => $inner->where('staff_name', 'like', $term)->orWhere('staff_role', 'like', $term)->orWhere('note', 'like', $term));
            })
            ->with(['user:id,name', 'creator:id,name'])
            ->orderByDesc('paid_date')
            ->orderByDesc('id');

        $items = $query->get();
        $totalAmount = (float) $items->sum('amount');

        $staffList = User::query()
            ->withoutGlobalActive()
            ->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', DefaultRole::Customer->value))
            ->when($branch, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('branch_id', $branch->id)->orWhereNull('branch_id')))
            ->with('roles:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->roles->first()?->name ?? 'staff',
            ])
            ->values()
            ->all();

        return [
            'meta' => [
                'branch_id' => $branch?->id,
                'from' => $ctx['from'],
                'to' => $ctx['to'],
                'currency' => $currency,
                'branch_locked' => $ctx['branchLocked'],
                'payment_types' => collect(self::SALARY_PAYMENT_TYPES)->map(fn ($label, $id) => ['id' => $id, 'name' => $label])->values()->all(),
                'payment_methods' => collect(self::PAYMENT_METHODS)->map(fn ($label, $id) => ['id' => $id, 'name' => $label])->values()->all(),
                'staff' => $staffList,
            ],
            'branches' => $ctx['branches']->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'summary' => [
                'total_amount' => (new Money($totalAmount, $currency))->toArray(),
                'count' => $items->count(),
            ],
            'items' => $items->map(fn (StaffSalary $s) => [
                'id' => $s->id,
                'branch_id' => $s->branch_id,
                'user_id' => $s->user_id,
                'staff_name' => $s->staff_name,
                'staff_role' => $s->staff_role,
                'salary_month' => $s->salary_month,
                'paid_date' => $s->paid_date?->format('Y-m-d'),
                'payment_type' => $s->payment_type,
                'payment_type_label' => self::SALARY_PAYMENT_TYPES[$s->payment_type] ?? $s->payment_type,
                'amount' => (float) $s->amount,
                'amount_formatted' => (new Money((float) $s->amount, $s->currency ?: $currency))->format(),
                'payment_method' => $s->payment_method,
                'payment_method_label' => self::PAYMENT_METHODS[$s->payment_method] ?? $s->payment_method,
                'note' => $s->note,
                'creator_name' => $s->creator?->name,
            ])->values()->all(),
        ];
    }

    /** {@inheritDoc} */
    public function storeSalary(array $data): StaffSalary
    {
        $branchId = $this->branchAccess->resolve(isset($data['branch_id']) ? (int) $data['branch_id'] : null);
        $branch = Branch::query()->withoutGlobalActive()->findOrFail($branchId);

        $user = ! empty($data['user_id']) ? User::query()->with('roles:id,name')->find($data['user_id']) : null;
        $staffName = trim((string) ($data['staff_name'] ?? $user?->name ?? ''));
        $staffRole = trim((string) ($data['staff_role'] ?? $user?->roles->first()?->name ?? 'Staff'));

        return StaffSalary::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $user?->id,
            'staff_name' => $staffName,
            'staff_role' => $staffRole,
            'salary_month' => $data['salary_month'],
            'paid_date' => $data['paid_date'],
            'payment_type' => $data['payment_type'] ?? 'monthly_salary',
            'amount' => round((float) $data['amount'], 2),
            'currency' => $branch->currency ?: setting('default_currency', 'BDT'),
            'payment_method' => $data['payment_method'] ?? 'cash',
            'note' => isset($data['note']) ? trim((string) $data['note']) : null,
            'created_by' => auth()->id(),
        ]);
    }

    /** {@inheritDoc} */
    public function updateSalary(int $id, array $data): StaffSalary
    {
        $salary = StaffSalary::query()->findOrFail($id);
        $this->branchAccess->resolve($salary->branch_id);

        $user = ! empty($data['user_id']) ? User::query()->with('roles:id,name')->find($data['user_id']) : null;
        $staffName = trim((string) ($data['staff_name'] ?? $user?->name ?? $salary->staff_name));
        $staffRole = trim((string) ($data['staff_role'] ?? $user?->roles->first()?->name ?? $salary->staff_role));

        $salary->update([
            'user_id' => $user?->id,
            'staff_name' => $staffName,
            'staff_role' => $staffRole,
            'salary_month' => $data['salary_month'],
            'paid_date' => $data['paid_date'],
            'payment_type' => $data['payment_type'] ?? $salary->payment_type,
            'amount' => round((float) $data['amount'], 2),
            'payment_method' => $data['payment_method'] ?? $salary->payment_method,
            'note' => isset($data['note']) ? trim((string) $data['note']) : null,
        ]);

        return $salary->refresh();
    }

    public function deleteSalary(int $id): void
    {
        $salary = StaffSalary::query()->findOrFail($id);
        $this->branchAccess->resolve($salary->branch_id);
        $salary->delete();
    }

    /** {@inheritDoc} */
    public function ownerSummary(array $filters = []): array
    {
        $ctx = $this->resolveContext($filters);
        $branch = $ctx['branch'];
        $currency = $ctx['currency'];
        $timezone = $ctx['timezone'];

        $fromUtc = CarbonImmutable::parse($ctx['from'], $timezone)->startOfDay()->setTimezone(config('app.timezone'));
        $toUtc = CarbonImmutable::parse($ctx['to'], $timezone)->addDay()->startOfDay()->setTimezone(config('app.timezone'));

        $baseOrders = DB::table('orders')
            ->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->whereNotIn('status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Refunded->value,
                OrderStatus::Merged->value,
            ]);

        $orderAgg = (clone $baseOrders)
            ->selectRaw('COUNT(*) as order_count, COALESCE(SUM(total), 0) as total_sales, COALESCE(SUM(subtotal), 0) as subtotal_sales, COALESCE(SUM(cost_price), 0) as order_cogs')
            ->first();

        $totalSales = (float) ($orderAgg->total_sales ?? 0);
        $orderCount = (int) ($orderAgg->order_count ?? 0);

        // Compute COGS using packet batch unit_cost when configured, else order_products.cost_price
        $productSalesRows = DB::table('order_products')
            ->join('orders', 'orders.id', '=', 'order_products.order_id')
            ->when($branch, fn ($q) => $q->where('orders.branch_id', $branch->id))
            ->whereBetween('orders.created_at', [$fromUtc, $toUtc])
            ->whereNotIn('orders.status', [
                OrderStatus::Cancelled->value,
                OrderStatus::Refunded->value,
                OrderStatus::Merged->value,
            ])
            ->whereNotIn('order_products.status', [
                OrderProductStatus::Cancelled->value,
                OrderProductStatus::Refunded->value,
            ])
            ->selectRaw('order_products.product_id, SUM(order_products.quantity) as sold_qty, COALESCE(SUM(order_products.total), 0) as sold_total, COALESCE(SUM(order_products.cost_price), 0) as op_cost')
            ->groupBy('order_products.product_id')
            ->get()
            ->keyBy('product_id');

        $batchRows = DailyPacketBatch::query()
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->whereBetween('batch_date', [$ctx['from'], $ctx['to']])
            ->get();

        $batchAvgCostByProduct = $batchRows->groupBy('product_id')->map(function ($group) {
            $nonZero = $group->filter(fn ($b) => (float) $b->unit_cost > 0);

            return $nonZero->count() ? (float) $nonZero->avg('unit_cost') : 0.0;
        });

        $cogs = 0.0;
        foreach ($productSalesRows as $productId => $row) {
            $batchUnitCost = (float) ($batchAvgCostByProduct->get($productId) ?? 0);
            if ($batchUnitCost > 0) {
                $cogs += round($batchUnitCost * (float) $row->sold_qty, 2);
            } else {
                $cogs += (float) $row->op_cost;
            }
        }

        $grossProfit = round($totalSales - $cogs, 2);

        // Expenses
        $expenses = ShopExpense::query()
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->whereBetween('expense_date', [$ctx['from'], $ctx['to']])
            ->get();

        $expensesTotal = (float) $expenses->sum('amount');
        $expensesByCategory = $expenses->groupBy('category')->map(function ($group, string $cat) use ($currency): array {
            $amt = (float) $group->sum('amount');

            return [
                'category' => $cat,
                'label' => self::EXPENSE_CATEGORIES[$cat] ?? $cat,
                'count' => $group->count(),
                'amount' => $amt,
                'formatted' => (new Money($amt, $currency))->format(),
            ];
        })->sortByDesc('amount')->values()->all();

        // Salaries
        $salaries = StaffSalary::query()
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->whereBetween('paid_date', [$ctx['from'], $ctx['to']])
            ->get();

        $salariesTotal = (float) $salaries->sum('amount');
        $salariesByStaff = $salaries->groupBy('staff_name')->map(function ($group, string $name) use ($currency): array {
            $amt = (float) $group->sum('amount');

            return [
                'staff_name' => $name,
                'staff_role' => $group->first()?->staff_role,
                'count' => $group->count(),
                'amount' => $amt,
                'formatted' => (new Money($amt, $currency))->format(),
            ];
        })->sortByDesc('amount')->values()->all();

        $netProfit = round($grossProfit - $expensesTotal - $salariesTotal, 2);

        // Cash received & change returned to customers across the selected range
        $cashPaymentAgg = Payment::query()
            ->active()
            ->when($branch, fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->where('currency', $currency)
            ->where('type', PaymentType::Payment->value)
            ->where('method', PaymentMethod::Cash->value)
            ->where(function (Builder $query) use ($fromUtc, $toUtc): void {
                $query->where(fn (Builder $q) => $q->whereNotNull('received_at')
                    ->where('received_at', '>=', $fromUtc)
                    ->where('received_at', '<', $toUtc))
                    ->orWhere(fn (Builder $q) => $q->whereNull('received_at')
                        ->where('created_at', '>=', $fromUtc)
                        ->where('created_at', '<', $toUtc));
            })
            ->selectRaw('COALESCE(SUM(COALESCE(customer_given_amount, amount)), 0) as cash_received, COALESCE(SUM(COALESCE(change_return, 0)), 0) as change_return')
            ->first();

        $cashReceived = (float) ($cashPaymentAgg->cash_received ?? 0);
        $changeReturn = (float) ($cashPaymentAgg->change_return ?? 0);

        // Waiter / Staff Sales Breakdown
        $staffSalesRaw = (clone $baseOrders)
            ->selectRaw('COALESCE(waiter_id, created_by) as actor_id, COUNT(*) as order_count, COALESCE(SUM(total), 0) as total_sales')
            ->groupByRaw('COALESCE(waiter_id, created_by)')
            ->orderByDesc('total_sales')
            ->get();

        $actors = User::query()
            ->withoutGlobalActive()
            ->whereIn('id', $staffSalesRaw->pluck('actor_id')->filter()->all())
            ->with('roles:id,name')
            ->get(['id', 'name'])
            ->keyBy('id');

        $waiterPerformance = $staffSalesRaw->map(function ($row) use ($actors, $currency): array {
            /** @var User|null $actor */
            $actor = $row->actor_id ? $actors->get($row->actor_id) : null;
            $amt = (float) $row->total_sales;

            return [
                'user_id' => $row->actor_id,
                'name' => $actor?->name ?? 'Walk-in / System',
                'role' => $actor?->roles->first()?->name ?? 'staff',
                'order_count' => (int) $row->order_count,
                'total_sales' => $amt,
                'total_sales_formatted' => (new Money($amt, $currency))->format(),
            ];
        })->values()->all();

        // Packet summary for selected date range
        $batchByProduct = $batchRows->groupBy('product_id');
        $trackedIds = collect($batchByProduct->keys())->merge($productSalesRows->keys())->unique()->values()->all();
        $trackedProducts = Product::query()
            ->withoutGlobalActive()
            ->without(['branch'])
            ->whereIn('id', $trackedIds)
            ->get(['id', 'name', 'sku'])
            ->keyBy('id');

        $packetBreakdown = collect($trackedIds)->map(function (int $productId) use ($batchByProduct, $productSalesRows, $trackedProducts, $currency): array {
            $batches = $batchByProduct->get($productId, collect());
            $sales = $productSalesRows->get($productId);
            $broughtIn = (int) $batches->sum('brought_in_qty');
            $waste = (int) $batches->sum('waste_qty');
            $sold = (int) round((float) ($sales->sold_qty ?? 0));
            $remaining = $broughtIn - $sold - $waste;
            $revenue = (float) ($sales->sold_total ?? 0);
            $product = $trackedProducts->get($productId);

            return [
                'product_id' => $productId,
                'name' => $product?->name ?? "Item #$productId",
                'brought_in_qty' => $broughtIn,
                'sold_qty' => $sold,
                'waste_qty' => $waste,
                'remaining_qty' => $remaining,
                'sales_formatted' => (new Money($revenue, $currency))->format(),
            ];
        })->filter(fn ($r) => $r['brought_in_qty'] > 0 || $r['sold_qty'] > 0 || $r['waste_qty'] > 0)
            ->sortByDesc('sold_qty')
            ->values()
            ->all();

        return [
            'meta' => [
                'branch_id' => $branch?->id,
                'from' => $ctx['from'],
                'to' => $ctx['to'],
                'today' => CarbonImmutable::now($timezone)->toDateString(),
                'currency' => $currency,
                'branch_locked' => $ctx['branchLocked'],
            ],
            'branches' => $ctx['branches']->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'kpis' => [
                'order_count' => $orderCount,
                'total_sales' => (new Money($totalSales, $currency))->toArray(),
                'cogs' => (new Money($cogs, $currency))->toArray(),
                'gross_profit' => (new Money($grossProfit, $currency))->toArray(),
                'expenses_total' => (new Money($expensesTotal, $currency))->toArray(),
                'salaries_total' => (new Money($salariesTotal, $currency))->toArray(),
                'operating_outflow' => (new Money($expensesTotal + $salariesTotal, $currency))->toArray(),
                'net_profit' => (new Money($netProfit, $currency))->toArray(),
                'cash_received' => (new Money($cashReceived, $currency))->toArray(),
                'change_return' => (new Money($changeReturn, $currency))->toArray(),
                'is_profitable' => $netProfit >= 0,
            ],
            'expenses_by_category' => $expensesByCategory,
            'salaries_by_staff' => $salariesByStaff,
            'waiter_performance' => $waiterPerformance,
            'packet_summary' => [
                'brought_in_qty' => collect($packetBreakdown)->sum('brought_in_qty'),
                'sold_qty' => collect($packetBreakdown)->sum('sold_qty'),
                'waste_qty' => collect($packetBreakdown)->sum('waste_qty'),
                'remaining_qty' => collect($packetBreakdown)->sum('remaining_qty'),
                'items' => $packetBreakdown,
            ],
        ];
    }
}
