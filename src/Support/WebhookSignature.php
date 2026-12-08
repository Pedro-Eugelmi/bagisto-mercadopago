<?php

namespace BagistoMercadoPagoPix\Support;

class WebhookSignature
{
    /**
     * Whether the x-signature header was made with the secret for this notice, as Mercado Pago's SDK checks it.
     */
    public static function isValid(?string $header, ?string $requestId, ?string $dataId, string $secret): bool
    {
        if ($secret === '' || blank($header)) {
            return false;
        }

        [$ts, $hash] = self::parse($header);

        if (
            $ts === null
            || $hash === null
            || ! ctype_digit($ts)
        ) {
            return false;
        }

        foreach (array_unique([$dataId, $dataId === null ? null : strtolower($dataId)]) as $id) {
            if (hash_equals(hash_hmac('sha256', self::manifest($id, $requestId, $ts), $secret), $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the text Mercado Pago signs, leaving out the parts the notice does not carry.
     */
    public static function manifest(?string $dataId, ?string $requestId, string $ts): string
    {
        $parts = [];

        if (filled($dataId)) {
            $parts[] = 'id:'.trim($dataId);
        }

        if (filled($requestId)) {
            $parts[] = 'request-id:'.trim($requestId);
        }

        $parts[] = 'ts:'.$ts;

        return implode(';', $parts).';';
    }

    /**
     * Split the header into its timestamp and its v1 hash.
     */
    protected static function parse(string $header): array
    {
        $values = [];

        foreach (explode(',', $header) as $part) {
            $pieces = explode('=', $part, 2);

            if (count($pieces) === 2) {
                $values[strtolower(trim($pieces[0]))] = trim($pieces[1]);
            }
        }

        return [($values['ts'] ?? '') ?: null, ($values['v1'] ?? '') ?: null];
    }
}
