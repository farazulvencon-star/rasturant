<?php

namespace Modules\SeatingPlan\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Http\Controllers\Controller;
use Modules\SeatingPlan\Exceptions\TableQrOrderException;
use Modules\SeatingPlan\Http\Requests\Api\V1\PayTableBillRequest;
use Modules\SeatingPlan\Services\TableHub\TableHubServiceInterface;
use Modules\Support\ApiResponse;

class TableHubController extends Controller
{
    public function __construct(private readonly TableHubServiceInterface $service) {}

    /**
     * Get the public landing page of a table QR code.
     */
    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->respond(fn () => $this->service->hub(
            $uuid,
            $request->string('token')->toString(),
            $request->string('payment')->toString(),
        ));
    }

    /**
     * Get the printable QR cards for staff.
     */
    public function cards(): JsonResponse
    {
        return ApiResponse::success($this->service->cards());
    }

    /**
     * Find a table by the short code printed on its card.
     */
    public function code(string $code): JsonResponse
    {
        return $this->respond(fn () => ['link' => $this->service->linkForCode($code)]);
    }

    /**
     * Start an online payment for the table's bill.
     */
    public function pay(PayTableBillRequest $request, string $uuid): JsonResponse
    {
        return $this->respond(fn () => $this->service->pay(
            $uuid,
            $request->string('token')->toString(),
            $request->validated(),
            $request->ip(),
        ));
    }

    /**
     * Convert domain failures to the project API response contract.
     *
     * @param  callable(): array<string, mixed>  $action
     */
    private function respond(callable $action): JsonResponse
    {
        try {
            return ApiResponse::success($action());
        } catch (TableQrOrderException $exception) {
            return ApiResponse::errors(
                errors: ['reason' => $exception->reason(), ...$exception->errors()],
                message: $exception->getMessage(),
                code: $exception->statusCode()
            );
        }
    }
}
