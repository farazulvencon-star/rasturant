<?php

namespace Modules\Payment\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Branch\Models\Branch;
use Modules\Core\Http\Controllers\Controller;
use Modules\Payment\Models\OnlinePayment;
use Modules\Payment\Services\OnlinePayment\OnlinePaymentServiceInterface;
use Modules\Payment\Transformers\Api\V1\OnlinePaymentResource;
use Modules\SeatingPlan\Models\Table;
use Modules\Support\ApiResponse;

class OnlinePaymentController extends Controller
{
    public function __construct(private readonly OnlinePaymentServiceInterface $service) {}

    /**
     * Receive the guest's browser from EPS and send it back to the table page.
     *
     * The outcome in the address is only a hint; the gateway is asked for the actual state.
     */
    public function return(string $merchantTransactionId, string $outcome): RedirectResponse
    {
        $onlinePayment = OnlinePayment::query()
            ->withOutGlobalBranchPermission()
            ->where('merchant_transaction_id', $merchantTransactionId)
            ->firstOrFail();

        $this->service->sync($onlinePayment, $outcome !== 'success');

        $table = Table::query()
            ->withOutGlobalBranchPermission()
            ->withoutGlobalActive()
            ->findOrFail($onlinePayment->table_id);

        return redirect()->to("/table-order/$table->uuid?".http_build_query([
            'token' => $table->table_qr_token,
            'payment' => $merchantTransactionId,
        ]));
    }

    /**
     * Get online payments the POS must print or bring to staff attention.
     */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();
        $branch = $user->assignedToBranch()
            ? $user->branch
            : (Branch::query()->find($request->integer('branch_id')) ?? $user->effective_branch);

        // The POS screen also drives recovery, so an installation without cron still settles.
        $this->service->syncStale(2, $branch->id);
        $feed = $this->service->feed($branch->id);

        return ApiResponse::success([
            'receipts' => OnlinePaymentResource::collection($feed['receipts']),
            'reviews' => OnlinePaymentResource::collection($feed['reviews']),
        ]);
    }

    /**
     * Reserve a receipt for the calling register.
     */
    public function claimReceipt(int $id): JsonResponse
    {
        return ApiResponse::success(['claimed' => $this->service->claimReceipt($id)]);
    }

    /**
     * Dismiss a reviewed payment warning.
     */
    public function acknowledge(int $id): JsonResponse
    {
        $this->service->acknowledge($id);

        return ApiResponse::success();
    }
}
