<?php

use Modules\Payment\Http\Controllers\Api\V1\EpsConnectionController;
use Modules\Payment\Http\Controllers\Api\V1\OnlinePaymentController;
use Modules\Payment\Http\Controllers\Api\V1\PaymentController;

Route::controller(PaymentController::class)
    ->prefix('payments')
    ->group(function () {
        Route::get('/', 'index')->middleware('can:admin.payments.index');
        Route::get('/{id}', 'show')->middleware('can:admin.payments.show');
    });

Route::controller(OnlinePaymentController::class)
    ->prefix('online-payments')
    ->group(function () {
        Route::match(['get', 'post'], '/{merchantTransactionId}/return/{outcome}', 'return')
            ->withoutMiddleware('auth')
            ->middleware('throttle:table_qr_context')
            ->whereAlphaNumeric('merchantTransactionId')
            ->whereIn('outcome', ['success', 'fail', 'cancel']);
        Route::get('/feed', 'feed')->middleware('can:admin.pos.index');
        Route::post('/{id}/claim-receipt', 'claimReceipt')->middleware('can:admin.pos.index')->whereNumber('id');
        Route::post('/{id}/acknowledge', 'acknowledge')->middleware('can:admin.orders.receive_payment')->whereNumber('id');
    });

Route::post('payment-gateways/eps/test', EpsConnectionController::class)
    ->middleware(['can:admin.settings.edit', 'throttle:10,1']);
