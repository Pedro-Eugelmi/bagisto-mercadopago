<?php

use BagistoMercadoPagoPix\Http\Controllers\Admin\CredentialsController;
use BagistoMercadoPagoPix\Http\Controllers\CheckoutController;
use BagistoMercadoPagoPix\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'admin', 'throttle:10,1'])
    ->prefix(config('app.admin_url').'/mercadopago')
    ->post('credentials/test', [CredentialsController::class, 'test'])
    ->name('admin.mercadopago.credentials.test');

Route::prefix('mercadopago')->group(function () {
    Route::middleware(['web', 'shop'])->controller(CheckoutController::class)->group(function () {
        Route::get('pix/start', 'startPix')->name('mercadopago_pix.redirect');

        Route::get('card/start', 'startCard')->name('mercadopago_card.redirect');

        Route::get('pay/{token}', 'show')->name('mercadopago.show');
    });

    Route::middleware('web')->controller(CheckoutController::class)->group(function () {
        Route::get('pay/{token}/status', 'status')->middleware('throttle:30,1')->name('mercadopago.status');

        Route::post('pay/{token}/card', 'payWithCard')->middleware('throttle:10,1')->name('mercadopago.card');

        Route::post('pay/{token}/abandon', 'abandon')->middleware('throttle:10,1')->name('mercadopago.abandon');
    });

    Route::post('webhook', WebhookController::class)
        ->middleware('throttle:120,1')
        ->name('mercadopago.webhook');
});
