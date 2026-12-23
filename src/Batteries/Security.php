<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\Context;

/**
 * Security middlewares (headers, CSP/HSTS, CSRF, rate limit), SSRF guard, secret redaction, XSS escaping, and safe CSV export.
 */
final class Security
{
    /** @var array<int, string> */
    private const SENSITIVE_KEYS = [
        'password',
        'secret',
        'token',
        'authorization',
        'cookie',
        'set-cookie',
        'api_key',
        'apikey',
        'x-api-key',
        'api-key',
    ];

    /**
     * Escapes a value for safe HTML output using UTF-8 and quote conversion.
     */
    public static function escapeHtml(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Attaches standard security response headers, with optional CSP (including per-request nonce) and HSTS.
     *
     * @param array{csp?: bool|string, hsts?: bool|string} $options
     */
    public static function secureHeaders(array $options = []): callable
    {
        $csp = $options['csp'] ?? false;
        $hsts = $options['hsts'] ?? false;

        return static function (Context $ctx, callable $next) use ($csp, $hsts): void {
            $cspHeader = null;
            if ($csp === true) {
                $nonce = base64_encode(random_bytes(16));
                $ctx->cspNonce = $nonce;
                $cspHeader = "default-src 'self'; script-src 'self' 'nonce-{$nonce}'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'";
            } elseif (is_string($csp) && $csp !== '') {
                $cspHeader = $csp;
            }

            $next();

            $defaults = [
                'x-content-type-options' => 'nosniff',
                'x-frame-options' => 'DENY',
                'referrer-policy' => 'strict-origin-when-cross-origin',
                'cross-origin-opener-policy' => 'same-origin',
            ];

            if ($cspHeader !== null) {
                $defaults['content-security-policy'] = $cspHeader;
            }

            if ($hsts === true) {
                $defaults['strict-transport-security'] = 'max-age=31536000; includeSubDomains';
            } elseif (is_string($hsts) && $hsts !== '') {
                $defaults['strict-transport-security'] = $hsts;
            }

            $ctx->resHeaders += $defaults;
        };
    }

    /**
     * SSRF guard: validates that a URL uses http/https and does not target localhost,
     * `.local` domains, loopback, RFC1918 private networks, link-local / cloud metadata,
     * or private/link-local IPv6 ranges.
     */
    public static function isSafeExternalUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if ($rawHost === '') {
            return false;
        }

        // Strip brackets around IPv6 literals returned by parse_url().
        if (str_starts_with($rawHost, '[') && str_ends_with($rawHost, ']')) {
            $rawHost = substr($rawHost, 1, -1);
        }

        $host = strtolower(rtrim($rawHost, '.'));
        if ($host === '') {
            return false;
        }

        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || $host === '0.0.0.0'
            || $host === 'metadata.google.internal'
        ) {
            return false;
        }

        // Reject raw integer or hexadecimal IP encodings (e.g. 2130706433, 0x7f000001).
        if (ctype_digit($host) || preg_match('/^0x[0-9a-f]+$/i', $host) === 1) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return !self::isPrivateOrReservedIp($host);
        }

        // Catch shorthand, octal, or hex-dotted IPv4 notations (e.g. 127.1, 0177.0.0.1, 0x7f.0.0.1).
        $normalizedV4 = self::parseNonStandardIpv4($host);
        if ($normalizedV4 !== null) {
            return !self::isPrivateOrReservedIp($normalizedV4);
        }

        return true;
    }

    /**
     * Parses shorthand, octal, or hex-dotted IPv4 hostnames (e.g. `127.1`, `0177.0.0.1`, `0x7f.0.0.1`)
     * into canonical dotted-quad IPv4 form, or returns null if `$host` is not a numeric IPv4 literal.
     */
    private static function parseNonStandardIpv4(string $host): ?string
    {
        $parts = explode('.', $host);
        $count = count($parts);
        if ($count < 2 || $count > 4) {
            return null;
        }
        $nums = [];
        foreach ($parts as $part) {
            if ($part === '') {
                return null;
            }
            if (preg_match('/^0x[0-9a-f]+$/i', $part) === 1) {
                $val = hexdec(substr($part, 2));
            } elseif (preg_match('/^0[0-7]+$/', $part) === 1) {
                $val = octdec($part);
            } elseif (ctype_digit($part)) {
                $val = (int) $part;
            } else {
                return null;
            }
            if (!is_int($val) || $val < 0) {
                return null;
            }
            $nums[] = $val;
        }
        // Standard inet_aton rules: last part holds remaining host bits.
        $last = array_pop($nums);
        $maxLast = (1 << (8 * (4 - count($nums)))) - 1;
        if ($last > $maxLast) {
            return null;
        }
        $addr = 0;
        foreach ($nums as $idx => $octet) {
            if ($octet > 255) {
                return null;
            }
            $addr |= ($octet << (8 * (3 - $idx)));
        }
        $addr |= $last;
        return long2ip($addr);
    }

    /**
     * Checks whether an IPv4 or IPv6 literal falls into loopback, private, link-local, or reserved ranges.
     */
    private static function isPrivateOrReservedIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true;
        }

        $len = strlen($packed);
        if ($len === 4) {
            return self::isPrivateIpv4Bytes($packed);
        }

        if ($len === 16) {
            // :: (unspecified) and ::1 (loopback)
            if ($packed === str_repeat("\x00", 16) || $packed === str_repeat("\x00", 15) . "\x01") {
                return true;
            }

            $b0 = ord($packed[0]);
            $b1 = ord($packed[1]);

            // fc00::/7 (Unique Local Address)
            if (($b0 & 0xFE) === 0xFC) {
                return true;
            }

            // fe80::/10 (Link-Local)
            if ($b0 === 0xFE && ($b1 & 0xC0) === 0x80) {
                return true;
            }

            // ::ffff:0:0/96 (IPv4-mapped IPv6)
            if (substr($packed, 0, 12) === str_repeat("\x00", 10) . "\xFF\xFF") {
                return self::isPrivateIpv4Bytes(substr($packed, 12, 4));
            }

            return false;
        }

        return true;
    }

    /**
     * Checks whether a 4-byte packed IPv4 address belongs to a private, loopback, link-local, or CGNAT range.
     */
    private static function isPrivateIpv4Bytes(string $bytes): bool
    {
        $b0 = ord($bytes[0]);
        $b1 = ord($bytes[1]);

        // 0.0.0.0/8, 10.0.0.0/8, 127.0.0.0/8
        if ($b0 === 0 || $b0 === 10 || $b0 === 127) {
            return true;
        }

        // 169.254.0.0/16 (link-local / cloud metadata)
        if ($b0 === 169 && $b1 === 254) {
            return true;
        }

        // 172.16.0.0/12
        if ($b0 === 172 && $b1 >= 16 && $b1 <= 31) {
            return true;
        }

        // 192.168.0.0/16
        if ($b0 === 192 && $b1 === 168) {
            return true;
        }

        // 100.64.0.0/10 (CGNAT)
        if ($b0 === 100 && ($b1 & 0xC0) === 64) {
            return true;
        }

        return false;
    }

    /**
     * Recursively masks sensitive keys in arrays and stdClass objects with `[REDACTED]`.
     */
    public static function redactSecrets(mixed $data): mixed
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $key => $value) {
                if (is_string($key) && self::isSensitiveKey($key)) {
                    $out[$key] = '[REDACTED]';
                } else {
                    $out[$key] = self::redactSecrets($value);
                }
            }
            return $out;
        }

        if ($data instanceof \stdClass) {
            $clone = new \stdClass();
            foreach (get_object_vars($data) as $key => $value) {
                $clone->{$key} = self::isSensitiveKey($key) ? '[REDACTED]' : self::redactSecrets($value);
            }
            return $clone;
        }

        return $data;
    }

    /**
     * Returns true if the given key name matches any known sensitive credential or secret pattern.
     */
    private static function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $needle) {
            if ($lower === $needle || str_contains($lower, $needle)) {
                return true;
            }
        }
        return false;
    }

    /** @param array<int, string> $allowedOrigins */
    public static function csrfProtection(array $allowedOrigins = []): callable
    {
        $safe = ['GET' => true, 'HEAD' => true, 'OPTIONS' => true];
        return static function (Context $ctx, callable $next) use ($safe, $allowedOrigins): void {
            if (!isset($safe[$ctx->method])) {
                $origin = $ctx->headers['origin'] ?? '';
                $host = $ctx->headers['host'] ?? '';
                if ($origin !== '') {
                    $originHost = (string) parse_url($origin, PHP_URL_HOST);
                    $originPort = parse_url($origin, PHP_URL_PORT);
                    $originNetloc = $originPort ? "{$originHost}:{$originPort}" : $originHost;
                    if (!in_array($origin, $allowedOrigins, true) && $originNetloc !== $host) {
                        $ctx->json(['ok' => false, 'error' => 'CSRF origin mismatch'], 403);
                        return;
                    }
                }
            }
            $next();
        };
    }

    /**
     * Returns a fixed-window per-IP rate-limiting middleware that responds with HTTP 429 when exceeded.
     */
    public static function rateLimit(int $windowSeconds = 60, int $maxRequests = 100): callable
    {
        $buckets = [];
        return static function (Context $ctx, callable $next) use (&$buckets, $windowSeconds, $maxRequests): void {
            $key = $ctx->clientIp ?: 'local';
            $now = microtime(true);
            $entry = $buckets[$key] ?? ['count' => 0, 'reset' => $now + $windowSeconds];
            if ($now >= $entry['reset']) {
                $entry = ['count' => 0, 'reset' => $now + $windowSeconds];
            }
            $entry['count']++;
            $buckets[$key] = $entry;
            $ctx->resHeaders['x-ratelimit-limit'] = (string) $maxRequests;
            $ctx->resHeaders['x-ratelimit-remaining'] = (string) max(0, $maxRequests - $entry['count']);
            if ($entry['count'] > $maxRequests) {
                $ctx->json(['ok' => false, 'error' => 'Too many requests'], 429);
                return;
            }
            $next();
        };
    }

    /**
     * Exports rows as NDJSON (one JSON object per line, trailing newline) for streaming pipelines.
     * @param iterable<int, array<string, mixed>> $rows
     */
    public static function toNdjson(iterable $rows): string
    {
        $out = '';
        foreach ($rows as $row) {
            $out .= json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        }
        return $out;
    }

    /**
     * Exports rows to RFC 4180 CSV with spreadsheet formula-injection neutralization.
     * @param array<int, array<string, mixed>> $rows
     */
    public static function toCsv(array $rows): string
    {
        if ($rows === []) {
            return '';
        }
        $fh = fopen('php://temp', 'r+');
        $fields = array_keys($rows[0]);
        fputcsv($fh, $fields);
        foreach ($rows as $row) {
            $safe = [];
            foreach ($fields as $f) {
                $val = (string) ($row[$f] ?? '');
                if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $val = "'" . $val;
                }
                $safe[] = $val;
            }
            fputcsv($fh, $safe);
        }
        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);
        return $csv;
    }
}
