<?php

use Modules\Payment\Services\Payment\PaymentServiceInterface;
use Modules\User\Enums\PermissionAction as Action;

return [
    'permissions' => [
        'payments' => [Action::Index, Action::Show, Action::Export],
    ],

    // Merchant secrets stay in the environment and are never returned by an API.
    'eps' => [
        'enabled' => (bool) env('EPS_ENABLED', false),
        'sandbox' => (bool) env('EPS_SANDBOX', true),
        'merchant_id' => env('EPS_MERCHANT_ID'),
        'store_id' => env('EPS_STORE_ID'),
        'username' => env('EPS_USERNAME'),
        'password' => env('EPS_PASSWORD'),
        'hash_key' => env('EPS_HASH_KEY'),
    ],

    'export_resources' => [
        'payments' => PaymentServiceInterface::class,
    ],
];
