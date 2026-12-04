<?php

declare(strict_types=1);

namespace DKBSign\Support;

/**
 * Verifies outbound signature-webhook deliveries (HMAC-SHA256).
 *
 * Header format: X-DKBSign-Signature: t=<unix>,v1=<hex>
 * Signed message: "{t}.{raw_body}"
 */
final class WebhookVerifier
{
    public static function verify(
        string $secret,
        string $rawBody,
        string $signatureHeader,
        int $maxSkewSeconds = 300,
        ?int $now = null,
    ): bool {
        $parts = self::parseHeader($signatureHeader);
        if ($parts === null) {
            return false;
        }

        $now ??= time();
        if (abs($now - $parts['t']) > $maxSkewSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $parts['t'].'.'.$rawBody, $secret);

        return hash_equals($expected, $parts['v1']);
    }

    /**
     * @return array{t: int, v1: string}|null
     */
    public static function parseHeader(string $header): ?array
    {
        $parsed = [];
        foreach (explode(',', $header) as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '' || ! str_contains($chunk, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $chunk, 2);
            $parsed[trim($key)] = trim($value);
        }

        if (! isset($parsed['t'], $parsed['v1'])) {
            return null;
        }

        if (! ctype_digit($parsed['t']) || $parsed['v1'] === '') {
            return null;
        }

        return [
            't' => (int) $parsed['t'],
            'v1' => $parsed['v1'],
        ];
    }
}
