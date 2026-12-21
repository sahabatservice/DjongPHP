<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\App;
use DjongPHP\Core\Context;
use InvalidArgumentException;

/**
 * File-based routing loader.
 *
 * File naming: `index.php` maps to the directory path, `[id].php` to `:id`, `[...slug].php` to a catch-all
 * exposed as `$ctx->params['slug']`. Each file must `return` either a callable (answers every method) or a
 * map of HTTP method to callable, e.g. `['GET' => fn (Context $c) => ..., 'POST' => ...]`.
 * Static segments win over dynamic segments, which win over catch-alls.
 */
final class FileRouter
{
    /**
     * Scans `$dir` and registers one route per `.php` file.
     * @return array<int, array{method: string, pattern: string, file: string}> The registered routes.
     */
    public static function load(App $app, string $dir, string $prefix = ''): array
    {
        $root = realpath($dir);
        if ($root === false || !is_dir($root)) {
            throw new InvalidArgumentException("Routes directory not found: {$dir}");
        }

        $entries = [];
        $iter = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iter as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            [$pattern, $rank, $catchAllParam] = self::toPattern(substr($rel, 0, -4), $prefix);
            $entries[] = ['pattern' => $pattern, 'rank' => $rank, 'file' => $file->getPathname(), 'catchAll' => $catchAllParam];
        }
        usort($entries, static fn (array $a, array $b): int => strcmp($a['rank'], $b['rank']) ?: strcmp($a['pattern'], $b['pattern']));

        $registered = [];
        foreach ($entries as $e) {
            $exports = (static fn (string $__file): mixed => require $__file)($e['file']);
            $methods = is_callable($exports) ? ['ALL' => $exports] : (is_array($exports) ? $exports : []);
            foreach ($methods as $method => $handler) {
                if (!is_callable($handler)) {
                    continue;
                }
                $method = strtoupper((string) $method);
                $catchAll = $e['catchAll'];
                $wrapped = $catchAll !== null
                    ? static function (Context $ctx) use ($handler, $catchAll): void {
                        $ctx->params[$catchAll] = $ctx->params['*'] ?? '';
                        $handler($ctx);
                    }
                    : $handler;
                $app->router->add($method, $e['pattern'], $wrapped);
                $registered[] = ['method' => $method, 'pattern' => $e['pattern'], 'file' => $e['file']];
            }
        }
        return $registered;
    }

    /**
     * Converts a relative file path (without extension) to a router pattern, sort rank, and optional catch-all name.
     * @return array{0: string, 1: string, 2: ?string}
     */
    public static function toPattern(string $relative, string $prefix = ''): array
    {
        $segments = $relative === '' ? [] : explode('/', $relative);
        if ($segments !== [] && end($segments) === 'index') {
            array_pop($segments);
        }
        $out = [];
        $rank = '';
        $catchAllParam = null;
        foreach ($segments as $seg) {
            if (preg_match('/^\[\.\.\.([A-Za-z0-9_]+)\]$/', $seg, $m) === 1) {
                $out[] = '*';
                $rank .= '2';
                $catchAllParam = $m[1];
            } elseif (preg_match('/^\[([A-Za-z0-9_]+)\]$/', $seg, $m) === 1) {
                $out[] = ':' . $m[1];
                $rank .= '1';
            } else {
                $out[] = $seg;
                $rank .= '0';
            }
        }
        $pattern = '/' . trim(trim($prefix, '/') . '/' . implode('/', $out), '/');
        return [$pattern === '' ? '/' : $pattern, $rank, $catchAllParam];
    }
}
