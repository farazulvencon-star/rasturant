<?php

namespace Modules\DailyFinance\Services\ShopFinance;

use Modules\DailyFinance\Models\ShopExpense;
use Modules\DailyFinance\Models\StaffSalary;

interface ShopFinanceServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listExpenses(array $filters = []): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeExpense(array $data): ShopExpense;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateExpense(int $id, array $data): ShopExpense;

    public function deleteExpense(int $id): void;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function listSalaries(array $filters = []): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeSalary(array $data): StaffSalary;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSalary(int $id, array $data): StaffSalary;

    public function deleteSalary(int $id): void;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function ownerSummary(array $filters = []): array;
}
