<?php

namespace Modules\Inventory\Services\DailyPacket;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Branch\Models\Branch;
use Modules\Branch\Services\BranchAccess\BranchAccessServiceInterface;
use Modules\Category\Models\Category;
use Modules\Inventory\Models\DailyPacketBatch;
use Modules\Order\Enums\OrderProductStatus;
use Modules\Order\Enums\OrderStatus;
use Modules\Product\Models\Product;
use Modules\Support\Money;

class DailyPacketService implements DailyPacketServiceInterface
{
    public function __construct(protected BranchAccessServiceInterface $branchAccess) {}

    /** {@inheritDoc} */
    public function sheet(array $filters = []): array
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
        $date = $filters['date'] ?? CarbonImmutable::now($timezone)->toDateString();

        $start = CarbonImmutable::parse($date, $timezone)->startOfDay();
        $from = $start->setTimezone(config('app.timezone'));
        $until = $start->addDay()->setTimezone(config('app.timezone'));

        $search = trim((string) ($filters['search'] ?? ''));
        $categoryId = isset($filters['category_id']) && $filters['category_id'] !== '' ? (int) $filters['category_id'] : null;

        $products = $branch
            ? Product::query()
                ->withoutGlobalActive()
                ->whereHas('menu', fn (Builder $q) => $q->where('branch_id', $branch->id)->where('is_active', true))
                ->with(['categories:id,name', 'producedIngredient:id,name,cost_per_unit,unit_id,branch_id'])
                ->when($categoryId, fn (Builder $q) => $q->whereHas('categories', fn (Builder $c) => $c->whereKey($categoryId)))
                ->where('is_active', true)
                ->orderBy('id')
                ->get()
            : collect();

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $products = $products->filter(function (Product $product) use ($needle): bool {
                return str_contains(mb_strtolower((string) $product->name), $needle)
                    || str_contains(mb_strtolower((string) $product->sku), $needle);
            })->values();
        }

        $batches = $branch
            ? DailyPacketBatch::query()
                ->where('branch_id', $branch->id)
                ->whereDate('batch_date', $date)
                ->get()
                ->keyBy('product_id')
            : collect();

        $salesByProduct = $branch
            ? DB::table('order_products')
                ->join('orders', 'orders.id', '=', 'order_products.order_id')
                ->where('orders.branch_id', $branch->id)
                ->whereBetween('orders.created_at', [$from, $until])
                ->whereNotIn('orders.status', [
                    OrderStatus::Cancelled->value,
                    OrderStatus::Refunded->value,
                    OrderStatus::Merged->value,
                ])
                ->whereNotIn('order_products.status', [
                    OrderProductStatus::Cancelled->value,
                    OrderProductStatus::Refunded->value,
                ])
                ->selectRaw('order_products.product_id, SUM(order_products.quantity) as sold_qty, SUM(order_products.total) as sold_total, SUM(order_products.cost_price) as cost_total')
                ->groupBy('order_products.product_id')
                ->get()
                ->keyBy('product_id')
            : collect();

        $categories = $branch
            ? Category::query()
                ->whereHas('menu', fn (Builder $q) => $q->where('branch_id', $branch->id)->where('is_active', true))
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn (Category $c) => ['id' => $c->id, 'name' => $c->name])
                ->values()
                ->all()
            : [];

        $totals = [
            'brought_in_qty' => 0,
            'sold_qty' => 0,
            'waste_qty' => 0,
            'remaining_qty' => 0,
            'sales_amount' => 0.0,
            'cost_amount' => 0.0,
            'gross_profit' => 0.0,
        ];

        $rows = $products->map(function (Product $product) use ($batches, $salesByProduct, $currency, &$totals): array {
            /** @var DailyPacketBatch|null $batch */
            $batch = $batches->get($product->id);
            $sales = $salesByProduct->get($product->id);

            $broughtIn = (int) ($batch?->brought_in_qty ?? 0);
            $waste = (int) ($batch?->waste_qty ?? 0);
            $sold = (int) round((float) ($sales->sold_qty ?? 0));
            $remaining = $broughtIn - $sold - $waste;

            $unitPrice = (float) ($product->selling_price?->amount() ?? $product->price?->amount() ?? 0);
            $defaultIngredientCost = $product->producedIngredient?->cost_per_unit;
            $unitCost = $batch
                ? (float) $batch->unit_cost
                : (float) ($defaultIngredientCost instanceof Money ? $defaultIngredientCost->amount() : ($defaultIngredientCost ?? 0));

            $salesAmount = (float) ($sales->sold_total ?? 0);
            $costAmount = $unitCost > 0
                ? round($unitCost * $sold, 2)
                : (float) ($sales->cost_total ?? 0);
            $grossProfit = round($salesAmount - $costAmount, 2);

            $totals['brought_in_qty'] += $broughtIn;
            $totals['sold_qty'] += $sold;
            $totals['waste_qty'] += $waste;
            $totals['remaining_qty'] += $remaining;
            $totals['sales_amount'] += $salesAmount;
            $totals['cost_amount'] += $costAmount;
            $totals['gross_profit'] += $grossProfit;

            return [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'categories' => $product->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
                'ingredient_id' => $batch?->ingredient_id ?? $product->produced_ingredient_id,
                'unit_price' => $unitPrice,
                'unit_price_formatted' => (new Money($unitPrice, $currency))->format(),
                'unit_cost' => $unitCost,
                'brought_in_qty' => $broughtIn,
                'sold_qty' => $sold,
                'waste_qty' => $waste,
                'remaining_qty' => $remaining,
                'sales_amount' => $salesAmount,
                'sales_amount_formatted' => (new Money($salesAmount, $currency))->format(),
                'gross_profit' => $grossProfit,
                'gross_profit_formatted' => (new Money($grossProfit, $currency))->format(),
                'note' => $batch?->note ?? '',
            ];
        })->sortByDesc(function (array $row): int {
            $hasActivity = ($row['brought_in_qty'] > 0 || $row['sold_qty'] > 0 || $row['waste_qty'] > 0) ? 1000000 : 0;
            $hasPacketLink = $row['ingredient_id'] ? 10000 : 0;

            return $hasActivity + $hasPacketLink - (int) $row['product_id'];
        })->values()->all();

        return [
            'meta' => [
                'branch_id' => $branch?->id,
                'date' => $date,
                'today' => CarbonImmutable::now($timezone)->toDateString(),
                'currency' => $currency,
                'branch_locked' => $this->branchAccess->assignedBranchId() !== null,
            ],
            'branches' => $branches->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'categories' => $categories,
            'summary' => [
                'brought_in_qty' => $totals['brought_in_qty'],
                'sold_qty' => $totals['sold_qty'],
                'waste_qty' => $totals['waste_qty'],
                'remaining_qty' => $totals['remaining_qty'],
                'sales_amount' => (new Money($totals['sales_amount'], $currency))->toArray(),
                'cost_amount' => (new Money($totals['cost_amount'], $currency))->toArray(),
                'gross_profit' => (new Money($totals['gross_profit'], $currency))->toArray(),
            ],
            'rows' => $rows,
        ];
    }

    /** {@inheritDoc} */
    public function saveBatch(array $payload): array
    {
        $branchId = $this->branchAccess->resolve(isset($payload['branch_id']) ? (int) $payload['branch_id'] : null);
        $branch = Branch::query()->withoutGlobalActive()->findOrFail($branchId);
        $timezone = $branch->timezone ?: config('app.timezone');
        $date = $payload['date'] ?? CarbonImmutable::now($timezone)->toDateString();
        $rows = $payload['rows'] ?? [];
        $userId = auth()->id();

        $productIds = collect($rows)->pluck('product_id')->unique()->filter()->values()->all();
        $products = Product::query()
            ->withoutGlobalActive()
            ->whereHas('menu', fn (Builder $q) => $q->where('branch_id', $branch->id))
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        DB::transaction(function () use ($rows, $products, $branch, $date, $userId): void {
            foreach ($rows as $row) {
                $productId = (int) ($row['product_id'] ?? 0);
                /** @var Product|null $product */
                $product = $products->get($productId);
                if (! $product) {
                    continue;
                }

                DailyPacketBatch::query()->updateOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'batch_date' => $date,
                        'product_id' => $product->id,
                    ],
                    [
                        'ingredient_id' => $product->produced_ingredient_id,
                        'brought_in_qty' => max(0, (int) ($row['brought_in_qty'] ?? 0)),
                        'waste_qty' => max(0, (int) ($row['waste_qty'] ?? 0)),
                        'unit_cost' => max(0, round((float) ($row['unit_cost'] ?? 0), 2)),
                        'note' => isset($row['note']) ? mb_substr(trim((string) $row['note']), 0, 255) : null,
                        'created_by' => $userId,
                    ]
                );
            }
        });

        return $this->sheet([
            'branch_id' => $branch->id,
            'date' => $date,
            'category_id' => $payload['category_id'] ?? null,
            'search' => $payload['search'] ?? '',
        ]);
    }
}
