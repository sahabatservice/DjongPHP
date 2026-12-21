<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\Context;

/**
 * CORS middleware with origin allow-list, preflight handling and credentials support.
 */
final class Cors
{
    /**
     * @param array<int, string> $origins Allowed origins; `['*']` allows any (never combined with credentials).
     * @param array<int, string> $methods
     * @param array<int, string> $headers
     */
    public static function middleware(
        array $origins = ['*'],
        array $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        array $headers = ['Content-Type', 'Authorization'],
        bool $credentials = false,
        int $maxAge = 600,
    ): callable {
        return static function (Context $ctx, callable $next) use ($origins, $methods, $headers, $credentials, $maxAge): void {
            $origin = $ctx->headers['origin'] ?? '';
            $any = in_array('*', $origins, true);
            $allowed = $origin !== '' && ($any || in_array($origin, $origins, true));

            if ($allowed) {
                // Credentials require an explicit origin, so echo it back instead of a wildcard.
                $ctx->resHeaders['access-control-allow-origin'] = ($any && !$credentials) ? '*' : $origin;
                $ctx->resHeaders['vary'] = 'Origin';
                if ($credentials) {
                    $ctx->resHeaders['access-control-allow-credentials'] = 'true';
                }
            }

            if ($ctx->method === 'OPTIONS' && isset($ctx->headers['access-control-request-method'])) {
                if ($allowed) {
                    $ctx->resHeaders['access-control-allow-methods'] = implode(', ', $methods);
                    $ctx->resHeaders['access-control-allow-headers'] = implode(', ', $headers);
                    $ctx->resHeaders['access-control-max-age'] = (string) $maxAge;
                    $ctx->status = 204;
                    $ctx->resBody = '';
                    $ctx->sent = true;
                } else {
                    $ctx->json(['ok' => false, 'error' => 'CORS origin not allowed'], 403);
                }
                return;
            }
            $next();
        };
    }
}
