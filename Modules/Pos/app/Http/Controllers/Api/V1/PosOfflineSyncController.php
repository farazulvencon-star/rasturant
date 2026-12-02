<?php

namespace Modules\Pos\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Modules\Core\Http\Controllers\Controller;
use Modules\Pos\Http\Requests\Api\V1\PosOfflineSyncRequest;
use Modules\Pos\Services\OfflineSync\PosOfflineSyncService;
use Modules\Support\ApiResponse;

class PosOfflineSyncController extends Controller
{
    public function __construct(private readonly PosOfflineSyncService $service) {}

    /**
     * Sync locally stored offline POS orders to the live server database.
     */
    public function sync(PosOfflineSyncRequest $request): JsonResponse
    {
        $summary = $this->service->sync(
            $request->user(),
            $request->validated('orders')
        );

        return ApiResponse::success($summary);
    }
}
