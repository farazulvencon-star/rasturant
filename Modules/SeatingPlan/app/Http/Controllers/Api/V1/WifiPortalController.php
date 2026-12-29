<?php

namespace Modules\SeatingPlan\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Core\Http\Controllers\Controller;
use Modules\SeatingPlan\Exceptions\TableQrOrderException;
use Modules\SeatingPlan\Http\Requests\Api\V1\WifiPortalRequest;
use Modules\SeatingPlan\Services\WifiPortal\WifiPortalServiceInterface;
use Modules\Support\ApiResponse;

class WifiPortalController extends Controller
{
    public function __construct(private readonly WifiPortalServiceInterface $service) {}

    /**
     * Get what the guest's device may do now.
     */
    public function show(WifiPortalRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->status($request->validated('mac'), $request->validated('spot')));
    }

    /**
     * Start the time the guest chose.
     */
    public function store(WifiPortalRequest $request): JsonResponse
    {
        try {
            return ApiResponse::success(
                $this->service->grant(
                    $request->validated('mac'),
                    (int) $request->validated('minutes'),
                    $request->validated('spot')
                )
            );
        } catch (TableQrOrderException $exception) {
            return ApiResponse::errors(
                errors: ['reason' => $exception->reason()],
                message: $exception->getMessage(),
                code: $exception->statusCode()
            );
        }
    }

    /**
     * Give the router its unconfirmed changes as plain text it can parse.
     */
    public function pull(Request $request): Response
    {
        abort_unless($this->service->isRouter($request->header('X-Router-Key')), 403);

        return response($this->service->pendingForRouter($request->integer('slots')), 200, [
            'Content-Type' => 'text/plain',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Receive the router's confirmation.
     */
    public function acknowledge(Request $request): Response
    {
        abort_unless($this->service->isRouter($request->header('X-Router-Key')), 403);

        $ids = fn (string $key) => array_map('intval', array_filter(explode('-', (string) $request->input($key))));
        $this->service->acknowledge($ids('added'), $ids('removed'));

        return response('ok', 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Give the router the page it shows to devices without access.
     */
    public function loginPage(): Response
    {
        return response($this->service->routerLoginPage(), 200, ['Content-Type' => 'text/html']);
    }

    /**
     * Get the router setup for staff.
     */
    public function setup(): JsonResponse
    {
        return ApiResponse::success($this->service->setup());
    }
}
