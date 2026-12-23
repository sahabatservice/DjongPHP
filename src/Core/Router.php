<?php
declare(strict_types=1);

namespace DjongPHP\Core;

/**
 * Segment-based HTTP router supporting static, dynamic (`:id`), and wildcard (`*`) segments.
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, segments: array<int, string>, handler: callable}> */
    public array $routes = [];

    /**
     * Registers a route handler for an HTTP method and path pattern.
     */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $normalized = $pattern === '/' ? '/' : '/' . trim($pattern, '/');
        $segments = $normalized === '/' ? [] : explode('/', trim($normalized, '/'));
        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'segments' => $segments,
            'handler' => $handler,
        ];
    }

    /** @return array{handler: callable, params: array<string, string>}|null */
    public function match(string $method, string $path): ?array
    {
        $target = strtoupper($method);
        $clean = $path === '/' ? '/' : '/' . trim($path, '/');
        $parts = $clean === '/' ? [] : explode('/', trim($clean, '/'));

        foreach ($this->routes as $route) {
            if ($route['method'] !== $target && $route['method'] !== 'ALL') {
                continue;
            }
            $params = [];
            $matched = true;
            foreach ($route['segments'] as $idx => $seg) {
                if ($seg === '*') {
                    $params['*'] = implode('/', array_slice($parts, $idx));
                    return ['handler' => $route['handler'], 'params' => $params];
                }
                if (!isset($parts[$idx])) {
                    $matched = false;
                    break;
                }
                if (str_starts_with($seg, ':')) {
                    $params[substr($seg, 1)] = $parts[$idx];
                } elseif ($seg !== $parts[$idx]) {
                    $matched = false;
                    break;
                }
            }
            if ($matched && count($parts) === count($route['segments'])) {
                return ['handler' => $route['handler'], 'params' => $params];
            }
        }
        return null;
    }
}
