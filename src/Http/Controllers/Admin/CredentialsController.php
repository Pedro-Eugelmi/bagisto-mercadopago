<?php

namespace BagistoMercadoPagoPix\Http\Controllers\Admin;

use BagistoMercadoPagoPix\Support\MercadoPagoClient;
use BagistoMercadoPagoPix\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class CredentialsController extends Controller
{
    /**
     * The site of Brazilian Mercado Pago accounts, the only ones that take Pix.
     */
    public const BRAZIL = 'MLB';

    /**
     * What a Mercado Pago public key looks like.
     */
    public const PUBLIC_KEY_FORMAT = '/^(APP_USR|TEST)-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected MercadoPagoClient $client,
        protected Settings $settings,
    ) {}

    /**
     * Check the keys typed in the admin, or the saved ones for fields left empty, without saving anything or sending a key back.
     */
    public function test(Request $request): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('configuration'), 403);

        $data = $request->validate([
            'mode' => ['required', Rule::in(['test', 'live'])],
            'access_token' => ['nullable', 'string', 'max:255'],
            'public_key' => ['nullable', 'string', 'max:255'],
            'channel' => ['nullable', 'string', 'max:255'],
        ]);

        $sandbox = $data['mode'] === 'test';

        $channel = $data['channel'] ?? null;

        $checks = [
            ...$this->checkAccessToken(trim($data['access_token'] ?? '') ?: $this->settings->accessToken($channel, $sandbox), $sandbox),
            $this->checkPublicKey(trim($data['public_key'] ?? '') ?: $this->settings->publicKey($channel, $sandbox)),
        ];

        return response()->json([
            'ok' => collect($checks)->every(fn ($check) => $check['status'] !== 'error'),
            'checks' => $checks,
        ]);
    }

    /**
     * Ask Mercado Pago which account the access token opens, and whether it can sell in Brazil.
     */
    protected function checkAccessToken(?string $accessToken, bool $sandbox): array
    {
        if (! $accessToken) {
            return [$this->check('error', 'token-missing')];
        }

        try {
            $account = $this->client->getAccount($accessToken);
        } catch (RequestException $e) {
            return [$this->check('error', in_array($e->response->status(), [400, 401, 403], true) ? 'token-invalid' : 'unreachable')];
        } catch (ConnectionException) {
            return [$this->check('error', 'unreachable')];
        }

        $checks = [$this->check('ok', 'token-ok', [
            'account' => (string) ($account['nickname'] ?? $account['email'] ?? '-'),
            'id' => (string) ($account['id'] ?? '-'),
        ])];

        if (($account['site_id'] ?? null) !== self::BRAZIL) {
            $checks[] = $this->check('error', 'not-brazil', ['site' => (string) ($account['site_id'] ?? '-')]);
        }

        if (
            ! $sandbox
            && in_array('test_user', $account['tags'] ?? [], true)
        ) {
            $checks[] = $this->check('warning', 'test-user-live');
        }

        return $checks;
    }

    /**
     * Check the public key's format; Mercado Pago only confirms it when the card form opens.
     */
    protected function checkPublicKey(?string $publicKey): array
    {
        if (! $publicKey) {
            return $this->check('warning', 'public-key-missing');
        }

        return preg_match(self::PUBLIC_KEY_FORMAT, $publicKey)
            ? $this->check('ok', 'public-key-ok')
            : $this->check('error', 'public-key-invalid');
    }

    /**
     * One line of the result, already translated.
     */
    protected function check(string $status, string $message, array $replace = []): array
    {
        return [
            'status' => $status,
            'message' => trans('mercadopago_pix::app.admin.creds.'.$message, $replace),
        ];
    }
}
