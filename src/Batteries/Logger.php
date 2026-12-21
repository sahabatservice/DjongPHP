<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\Context;

/**
 * Request logging middleware that emits one structured line per request with automatic secret redaction.
 */
final class Logger
{
    /**
     * @param callable|null $sink Receives the formatted line; defaults to `error_log()`.
     * @param bool $json Emit JSON lines instead of plain text.
     * @param bool $includeHeaders Include redacted request headers in JSON log entries.
     */
    public static function middleware(?callable $sink = null, bool $json = false, bool $includeHeaders = false): callable
    {
        $sink ??= static function (string $line): void {
            error_log($line);
        };
        return static function (Context $ctx, callable $next) use ($sink, $json, $includeHeaders): void {
            $start = microtime(true);
            $next();
            $ms = round((microtime(true) - $start) * 1000, 2);
            $entry = [
                'method' => $ctx->method,
                'path' => $ctx->path,
                'status' => $ctx->status,
                'ms' => $ms,
                'ip' => $ctx->clientIp,
            ];
            if ($ctx->query !== []) {
                $entry['query'] = $ctx->query;
            }
            if ($includeHeaders) {
                $entry['headers'] = $ctx->headers;
            }
            $redacted = Security::redactSecrets($entry);
            $sink($json
                ? (string) json_encode($redacted, JSON_UNESCAPED_SLASHES)
                : "{$redacted['method']} {$redacted['path']} {$redacted['status']} {$ms}ms {$redacted['ip']}");
        };
    }

    /**
     * Emits a structured JSON log entry after recursively redacting sensitive keys.
     *
     * @param array<string, mixed> $entry
     * @param callable|null $sink Receives the formatted JSON line; defaults to `error_log()`.
     */
    public static function log(array $entry, ?callable $sink = null): void
    {
        $sink ??= static function (string $line): void {
            error_log($line);
        };
        $sink((string) json_encode(Security::redactSecrets($entry), JSON_UNESCAPED_SLASHES));
    }
}
