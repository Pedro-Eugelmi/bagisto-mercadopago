<?php

use BagistoMercadoPagoPix\Http\Controllers\PixController;
use BagistoMercadoPagoPix\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('mercadopago-pix')->group(function () {
    Route::middleware(['web', 'shop'])->controller(PixController::class)->group(function () {
        Route::get('redirect', 'redirect')->name('mercadopago_pix.redirect');

        Route::get('pay/{token}', 'show')->name('mercadopago_pix.show');
    });

    Route::get('pay/{token}/status', [PixController::class, 'status'])
        ->middleware(['web', 'throttle:30,1'])
        ->name('mercadopago_pix.status');

    Route::post('webhook', WebhookController::class)
        ->middleware('throttle:120,1')
        ->name('mercadopago_pix.webhook');
});
