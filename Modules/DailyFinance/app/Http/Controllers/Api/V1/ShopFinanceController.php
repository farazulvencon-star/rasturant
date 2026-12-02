<?php

namespace Modules\DailyFinance\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Controllers\Controller;
use Modules\DailyFinance\Services\ShopFinance\ShopFinanceService;
use Modules\DailyFinance\Services\ShopFinance\ShopFinanceServiceInterface;
use Modules\Support\ApiResponse;

class ShopFinanceController extends Controller
{
    public function __construct(protected ShopFinanceServiceInterface $service) {}

    public function expenses(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'category' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        return ApiResponse::success($this->service->listExpenses($validated));
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', 'string', Rule::in(array_keys(ShopFinanceService::EXPENSE_CATEGORIES))],
            'title' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'payment_method' => ['nullable', 'string', Rule::in(array_keys(ShopFinanceService::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return ApiResponse::success(
            $this->service->storeExpense($validated),
            __('admin::admin.messages.resource_created', ['resource' => 'Expense']),
            201
        );
    }

    public function updateExpense(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', 'string', Rule::in(array_keys(ShopFinanceService::EXPENSE_CATEGORIES))],
            'title' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'payment_method' => ['nullable', 'string', Rule::in(array_keys(ShopFinanceService::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return ApiResponse::success(
            $this->service->updateExpense($id, $validated),
            __('admin::admin.messages.resource_updated', ['resource' => 'Expense'])
        );
    }

    public function destroyExpense(int $id): JsonResponse
    {
        $this->service->deleteExpense($id);

        return ApiResponse::success(null, __('admin::admin.messages.resource_deleted', ['resource' => 'Expense']));
    }

    public function salaries(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'salary_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'payment_type' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        return ApiResponse::success($this->service->listSalaries($validated));
    }

    public function storeSalary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'staff_name' => ['required_without:user_id', 'nullable', 'string', 'max:120'],
            'staff_role' => ['nullable', 'string', 'max:60'],
            'salary_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'paid_date' => ['required', 'date_format:Y-m-d'],
            'payment_type' => ['required', 'string', Rule::in(array_keys(ShopFinanceService::SALARY_PAYMENT_TYPES))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'payment_method' => ['nullable', 'string', Rule::in(array_keys(ShopFinanceService::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return ApiResponse::success(
            $this->service->storeSalary($validated),
            __('admin::admin.messages.resource_created', ['resource' => 'Salary']),
            201
        );
    }

    public function updateSalary(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'staff_name' => ['required_without:user_id', 'nullable', 'string', 'max:120'],
            'staff_role' => ['nullable', 'string', 'max:60'],
            'salary_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'paid_date' => ['required', 'date_format:Y-m-d'],
            'payment_type' => ['required', 'string', Rule::in(array_keys(ShopFinanceService::SALARY_PAYMENT_TYPES))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'payment_method' => ['nullable', 'string', Rule::in(array_keys(ShopFinanceService::PAYMENT_METHODS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return ApiResponse::success(
            $this->service->updateSalary($id, $validated),
            __('admin::admin.messages.resource_updated', ['resource' => 'Salary'])
        );
    }

    public function destroySalary(int $id): JsonResponse
    {
        $this->service->deleteSalary($id);

        return ApiResponse::success(null, __('admin::admin.messages.resource_deleted', ['resource' => 'Salary']));
    }

    public function ownerSummary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return ApiResponse::success($this->service->ownerSummary($validated));
    }
}
