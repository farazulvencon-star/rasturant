<?php

namespace Modules\Inventory\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Controllers\Controller;
use Modules\Inventory\Services\DailyPacket\DailyPacketServiceInterface;
use Modules\Support\ApiResponse;

class DailyPacketController extends Controller
{
    public function __construct(protected DailyPacketServiceInterface $service) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'category_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        return ApiResponse::success($this->service->sheet($validated));
    }

    public function saveBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'category_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:120'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'rows.*.brought_in_qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'rows.*.waste_qty' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        return ApiResponse::success(
            $this->service->saveBatch($validated),
            __('admin::admin.messages.resource_updated', ['resource' => 'Daily packet sheet'])
        );
    }
}
