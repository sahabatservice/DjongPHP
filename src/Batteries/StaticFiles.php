<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\Context;

/**
 * Static file middleware with path traversal and symlink guards.
 *
 * Guards: NUL bytes, `..` segments and dotfiles are rejected; the resolved real path must stay inside the
 * resolved root; and no component between the root and the file may be a symlink.
 */
final class StaticFiles
{
    private const MIME = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
        'mjs' => 'text/javascript; charset=utf-8', 'json' => 'application/json; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8', 'md' => 'text/markdown; charset=utf-8',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2',
        'woff' => 'font/woff', 'pdf' => 'application/pdf', 'xml' => 'application/xml',
    ];

    /**
     * Middleware serving files under `$prefix` from `$root`; unmatched requests fall through.
     */
    public static function middleware(string $root, string $prefix = '/'): callable
    {
        $prefix = '/' . trim($prefix, '/');
        return static function (Context $ctx, callable $next) use ($root, $prefix): void {
            if ($ctx->method !== 'GET' && $ctx->method !== 'HEAD') {
                $next();
                return;
            }
            $inScope = $prefix === '/' || $ctx->path === $prefix || str_starts_with($ctx->path, $prefix . '/');
            if (!$inScope) {
                $next();
                return;
            }
            $rel = $prefix === '/' ? $ctx->path : substr($ctx->path, strlen($prefix));
            $file = self::resolve($root, $rel);
            if ($file === null) {
                // Traversal attempts get an explicit 403 rather than silently falling through.
                if (self::isSuspicious($rel)) {
                    $ctx->json(['ok' => false, 'error' => 'Forbidden'], 403);
                    return;
                }
                $next();
                return;
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $ctx->status = 200;
            $ctx->resHeaders['content-type'] = self::MIME[$ext] ?? 'application/octet-stream';
            $ctx->resHeaders['cache-control'] = 'public, max-age=3600';
            $ctx->resBody = $ctx->method === 'HEAD' ? '' : (string) file_get_contents($file);
            $ctx->sent = true;
        };
    }

    /**
     * Resolves a request-relative path to an absolute file, or null when missing or unsafe.
     */
    public static function resolve(string $root, string $relative): ?string
    {
        $realRoot = realpath($root);
        if ($realRoot === false || self::isSuspicious($relative)) {
            return null;
        }
        $relative = trim(str_replace('\\', '/', rawurldecode($relative)), '/');
        $candidate = $realRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

        // Symlink guard: refuse when any component under the root is a link.
        $walk = $realRoot;
        foreach ($relative === '' ? [] : explode('/', $relative) as $part) {
            $walk .= DIRECTORY_SEPARATOR . $part;
            if (is_link($walk)) {
                return null;
            }
        }
        if (is_dir($candidate)) {
            $candidate .= DIRECTORY_SEPARATOR . 'index.html';
            if (is_link($candidate)) {
                return null;
            }
        }
        $real = realpath($candidate);
        if ($real === false || !is_file($real)) {
            return null;
        }
        // Containment guard on the fully resolved path.
        if (!str_starts_with($real, $realRoot . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $real;
    }

    /** True for NUL bytes, `..` segments (also percent-encoded), backslash tricks and dotfiles. */
    public static function isSuspicious(string $relative): bool
    {
        $decoded = rawurldecode(rawurldecode($relative));
        if (str_contains($decoded, "\0")) {
            return true;
        }
        foreach (explode('/', str_replace('\\', '/', $decoded)) as $seg) {
            if ($seg === '..' || ($seg !== '' && $seg[0] === '.')) {
                return true;
            }
        }
        return false;
    }
}
