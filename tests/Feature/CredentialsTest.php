<?php

use BagistoMercadoPagoPix\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Webkul\Core\Models\CoreConfig;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

uses(TestCase::class);

/**
 * Answer Mercado Pago's account lookup with the given account, or status, and nothing else.
 */
function fakeAccount(array $account = [], int $status = 200): void
{
    Http::preventStrayRequests();

    Http::fake([
        'api.mercadopago.com/users/me' => Http::response($status === 200 ? array_merge([
            'id' => 123456,
            'nickname' => 'LOJA_SANTA_CLARA',
            'site_id' => 'MLB',
            'tags' => ['normal'],
        ], $account) : ['message' => 'invalid_token'], $status),
    ]);
}

/**
 * Press the admin's test button for a mode, with whatever the fields hold.
 */
function testCredentials(array $data = []): TestResponse
{
    return postJson(route('admin.mercadopago.credentials.test'), array_merge(['mode' => 'test'], $data));
}

// ============================================================================
// Admin Page
// ============================================================================

it('shows the two mode cards with the saved mode chosen', function () {
    $this->enablePix(['sandbox' => 0]);

    $this->loginAsAdmin();

    $response = get(route('admin.configuration.index', ['sales', 'payment_methods']))->assertOk();

    expect($response->getContent())
        ->toContain('data-mp-mode="test"')
        ->toContain('data-mp-mode="live"')
        ->toContain(route('admin.mercadopago.credentials.test'))
        ->toMatch('/value="0"\s+data-mp-mode="live"\s+checked/');
});

it('never writes a saved access token or webhook secret into the page', function () {
    $this->enablePix([
        'test_access_token' => 'TEST-secret-token-9876',
        'access_token' => 'APP_USR-secret-token-5432',
        'webhook_secret' => 'secret-signature-1111',
    ]);

    $this->loginAsAdmin();

    $html = get(route('admin.configuration.index', ['sales', 'payment_methods']))->assertOk()->getContent();

    expect($html)
        ->not->toContain('TEST-secret-token-9876')
        ->not->toContain('APP_USR-secret-token-5432')
        ->not->toContain('secret-signature-1111')
        ->toContain(trans('mercadopago_pix::app.admin.creds.saved', ['end' => '9876']));
});

it('keeps a saved access token when the admin saves with its field empty', function () {
    $this->enablePix();

    $this->loginAsAdmin();

    postJson(route('admin.configuration.store', ['sales', 'payment_methods']), [
        'locale' => app()->getLocale(),
        'channel' => core()->getCurrentChannelCode(),
        'sales' => ['payment_methods' => ['mercadopago' => [
            'active' => '1',
            'sandbox' => '0',
            'public_key' => 'APP_USR-new-public-key',
        ]]],
    ])->assertRedirect();

    expect(CoreConfig::where('code', 'sales.payment_methods.mercadopago.access_token')->pluck('value')->all())->toBe(['APP_USR-live-token'])
        ->and(CoreConfig::where('code', 'sales.payment_methods.mercadopago.sandbox')->value('value'))->toBe('0');
});

// ============================================================================
// Access
// ============================================================================

it('refuses the test to visitors who are not signed in to the admin', function () {
    fakeAccount();

    testCredentials(['access_token' => 'TEST-token'])->assertRedirect(route('admin.session.create'));

    Http::assertNothingSent();
});

it('refuses the test to admins who cannot change the configuration', function () {
    fakeAccount();

    $this->loginAsAdminWithPermissions(['dashboard']);

    testCredentials(['access_token' => 'TEST-token'])->assertUnauthorized();

    Http::assertNothingSent();
});

// ============================================================================
// Access Token
// ============================================================================

it('names the account a valid access token opens without sending the token back', function () {
    fakeAccount();

    $this->loginAsAdmin();

    $response = testCredentials([
        'access_token' => 'TEST-typed-token-1234',
        'public_key' => 'TEST-0a1b2c3d-1111-2222-3333-444455556666',
    ])->assertOk()->assertJson(['ok' => true]);

    expect($response->json('checks'))->toBe([
        ['status' => 'ok', 'message' => trans('mercadopago_pix::app.admin.creds.token-ok', ['account' => 'LOJA_SANTA_CLARA', 'id' => '123456'])],
        ['status' => 'ok', 'message' => trans('mercadopago_pix::app.admin.creds.public-key-ok')],
    ])->and($response->getContent())->not->toContain('TEST-typed-token-1234');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.mercadopago.com/users/me'
        && $request->hasHeader('Authorization', 'Bearer TEST-typed-token-1234'));
});

it('reports a token Mercado Pago refuses', function () {
    fakeAccount(status: 401);

    $this->loginAsAdmin();

    testCredentials(['access_token' => 'TEST-wrong'])
        ->assertOk()
        ->assertJson(['ok' => false])
        ->assertJsonPath('checks.0', ['status' => 'error', 'message' => trans('mercadopago_pix::app.admin.creds.token-invalid')]);
});

it('says Mercado Pago could not be reached when it fails on its side', function () {
    fakeAccount(status: 500);

    $this->loginAsAdmin();

    testCredentials(['access_token' => 'TEST-token'])
        ->assertJsonPath('checks.0', ['status' => 'error', 'message' => trans('mercadopago_pix::app.admin.creds.unreachable')]);
});

it('tests the saved token of the chosen mode when the field is left empty', function (string $mode, string $token) {
    fakeAccount();

    $this->enablePix();

    $this->loginAsAdmin();

    testCredentials(['mode' => $mode])->assertJsonPath('checks.0.status', 'ok');

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.$token));
})->with([
    'test' => ['test', 'TEST-access-token'],
    'live' => ['live', 'APP_USR-live-token'],
]);

it('asks for a token when the chosen mode has none', function () {
    fakeAccount();

    $this->loginAsAdmin();

    testCredentials(['mode' => 'live'])
        ->assertJson(['ok' => false])
        ->assertJsonPath('checks.0', ['status' => 'error', 'message' => trans('mercadopago_pix::app.admin.creds.token-missing')]);

    Http::assertNothingSent();
});

it('flags an account from outside Brazil', function () {
    fakeAccount(['site_id' => 'MLA']);

    $this->loginAsAdmin();

    testCredentials(['access_token' => 'TEST-token'])
        ->assertJson(['ok' => false])
        ->assertJsonPath('checks.1', ['status' => 'error', 'message' => trans('mercadopago_pix::app.admin.creds.not-brazil', ['site' => 'MLA'])]);
});

it('warns when a test account is used in live mode', function () {
    fakeAccount(['tags' => ['test_user']]);

    $this->loginAsAdmin();

    testCredentials(['mode' => 'live', 'access_token' => 'APP_USR-token', 'public_key' => 'APP_USR-0a1b2c3d-1111-2222-3333-444455556666'])
        ->assertJson(['ok' => true])
        ->assertJsonPath('checks.1', ['status' => 'warning', 'message' => trans('mercadopago_pix::app.admin.creds.test-user-live')]);
});

it('does not warn about a test account in test mode', function () {
    fakeAccount(['tags' => ['test_user']]);

    $this->loginAsAdmin();

    expect(testCredentials(['access_token' => 'TEST-token'])->json('checks'))->toHaveCount(2);
});

// ============================================================================
// Public Key
// ============================================================================

it('checks the public key format', function (?string $key, string $status, string $message) {
    fakeAccount();

    $this->loginAsAdmin();

    testCredentials(['access_token' => 'TEST-token', 'public_key' => $key])
        ->assertJsonPath('checks.1', ['status' => $status, 'message' => trans('mercadopago_pix::app.admin.creds.'.$message)]);
})->with([
    'test key' => ['TEST-0a1b2c3d-1111-2222-3333-444455556666', 'ok', 'public-key-ok'],
    'live key' => ['APP_USR-0a1b2c3d-1111-2222-3333-444455556666', 'ok', 'public-key-ok'],
    'an access token pasted by mistake' => ['APP_USR-1234567890-121010-abcdef-987654', 'error', 'public-key-invalid'],
    'missing' => [null, 'warning', 'public-key-missing'],
]);
