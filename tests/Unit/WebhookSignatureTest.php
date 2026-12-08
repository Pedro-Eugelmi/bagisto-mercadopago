<?php

use BagistoMercadoPagoPix\Services\CheckoutService;
use BagistoMercadoPagoPix\Support\WebhookSignature;

/**
 * A header signed the way Mercado Pago signs a notice.
 */
function signedHeader(string $manifest, string $secret = 'secret', string $ts = '1742505638683'): string
{
    return 'ts='.$ts.',v1='.hash_hmac('sha256', $manifest, $secret);
}

// ============================================================================
// Signature Check
// ============================================================================

it('builds the manifest Mercado Pago signs', function () {
    expect(WebhookSignature::manifest('ord01abc', 'req-1', '1742505638683'))
        ->toBe('id:ord01abc;request-id:req-1;ts:1742505638683;')
        ->and(WebhookSignature::manifest(null, null, '17'))->toBe('ts:17;');
});

it('accepts a notice signed with the secret', function () {
    $header = signedHeader('id:ord01abc;request-id:req-1;ts:1742505638683;');

    expect(WebhookSignature::isValid($header, 'req-1', 'ord01abc', 'secret'))->toBeTrue();
});

it('accepts an id sent in upper case but signed in lower case', function () {
    $header = signedHeader('id:ord01abc;request-id:req-1;ts:1742505638683;');

    expect(WebhookSignature::isValid($header, 'req-1', 'ORD01ABC', 'secret'))->toBeTrue();
});

it('refuses a notice signed with another secret', function () {
    $header = signedHeader('id:ord01abc;request-id:req-1;ts:1742505638683;', 'other');

    expect(WebhookSignature::isValid($header, 'req-1', 'ord01abc', 'secret'))->toBeFalse();
});

it('refuses a signature made for another order', function () {
    $header = signedHeader('id:ord01xyz;request-id:req-1;ts:1742505638683;');

    expect(WebhookSignature::isValid($header, 'req-1', 'ord01abc', 'secret'))->toBeFalse();
});

it('refuses a missing or malformed header', function (?string $header) {
    expect(WebhookSignature::isValid($header, 'req-1', 'ord01abc', 'secret'))->toBeFalse();
})->with([null, '', 'v1=abc', 'ts=abc,v1=def', 'ts=17']);

it('refuses everything when no secret is given', function () {
    $header = signedHeader('id:ord01abc;request-id:req-1;ts:1742505638683;', '');

    expect(WebhookSignature::isValid($header, 'req-1', 'ord01abc', ''))->toBeFalse();
});

// ============================================================================
// Pix Code Lifetime
// ============================================================================

it('writes minutes as an ISO 8601 duration', function (int $minutes, string $duration) {
    expect(CheckoutService::isoDuration($minutes))->toBe($duration);
})->with([
    [30, 'PT30M'],
    [60, 'PT1H'],
    [90, 'PT1H30M'],
    [1440, 'P1D'],
    [1530, 'P1DT1H30M'],
    [43200, 'P30D'],
]);
