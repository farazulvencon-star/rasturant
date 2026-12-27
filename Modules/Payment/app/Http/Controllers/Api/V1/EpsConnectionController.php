<?php

namespace Modules\Payment\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Controllers\Controller;
use Modules\Payment\Services\Eps\EpsConfiguration;
use Modules\Payment\Services\Eps\EpsException;
use Modules\Payment\Services\Eps\EpsGateway;
use Modules\Support\ApiResponse;

class EpsConnectionController extends Controller
{
    /**
     * Sign in to EPS with the saved account without creating a payment.
     */
    public function __invoke(Request $request, EpsGateway $gateway): JsonResponse
    {
        $environment = $request->validate([
            'environment' => ['required', Rule::in(EpsConfiguration::ENVIRONMENTS)],
        ])['environment'];

        try {
            $gateway->testConnection($environment);
        } catch (EpsException $exception) {
            return ApiResponse::errors(
                errors: ['reason' => 'eps_connection_failed'],
                message: $exception->getMessage(),
                code: 422
            );
        }

        return ApiResponse::success(message: __('setting::settings.eps_connection_ok'));
    }
}
