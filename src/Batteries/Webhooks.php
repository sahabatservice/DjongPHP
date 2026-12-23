<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use InvalidArgumentException;

/**
 * Zero-dependency HMAC-SHA256 webhook signer, replay-safe verifier, and SSRF-safe target validator.
 */
final class Webhooks
{
    private string $secret;

    /**
     * Initializes the webhook signer and verifier with a non-empty shared secret.
     */
    public function __construct(string $secret)
    {
        if ($secret === '') {
            throw new InvalidArgumentException('Webhook secret must not be empty.');
        }
        $this->secret = $secret;
    }

    /**
     * Signs a raw webhook payload using HMAC-SHA256 over `"{timestamp}.{payload}"`.
     *
     * @return array{timestamp: int, signature: string, headers: array<string, string>}
     */
    public function sign(string $payload, ?int $timestamp = null): array
    {
        $ts = $timestamp ?? time();
        $signature = 'sha256=' . hash_hmac('sha256', "{$ts}.{$payload}", $this->secret);

        return [
            'timestamp' => $ts,
            'signature' => $signature,
            'headers' => [
                'X-Djong-Timestamp' => (string) $ts,
                'X-Djong-Signature' => $signature,
            ],
        ];
    }

    /**
     * Verifies a webhook signature in constant time and enforces a replay age window.
     */
    public function verify(
        string $payload,
        string $signature,
        int $timestamp,
        int $maxAgeSeconds = 300,
        ?int $now = null,
    ): bool {
        $current = $now ?? time();
        if ($maxAgeSeconds >= 0 && abs($current - $timestamp) > $maxAgeSeconds) {
            return false;
        }

        $expectedHex = hash_hmac('sha256', "{$timestamp}.{$payload}", $this->secret);
        $expected = 'sha256=' . $expectedHex;

        if (str_starts_with($signature, 'sha256=')) {
            return hash_equals($expected, $signature);
        }

        return hash_equals($expectedHex, $signature);
    }

    /**
     * Validates an outbound webhook target URL against SSRF rules unless `$allowPrivate` is true.
     *
     * @throws InvalidArgumentException When the URL is invalid or targets an unsafe/private address.
     */
    public static function validateTarget(string $url, bool $allowPrivate = false): void
    {
        if ($allowPrivate) {
            $parts = parse_url(trim($url));
            $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
            $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
            if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
                throw new InvalidArgumentException("Invalid webhook target URL: {$url}");
            }
            return;
        }

        if (!Security::isSafeExternalUrl($url)) {
            throw new InvalidArgumentException("Unsafe webhook target URL: {$url}");
        }
    }
}
