<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\App;

/**
 * Built-in plugin descriptors installed by `App::useDefaults()`.
 * Each descriptor is `['name', 'version', 'setup']` and is registered through `App::plugin()`.
 */
final class Plugins
{
    /** Secure headers plus CSRF origin checks (`djong:security`). */
    public static function security(array $opts = []): array
    {
        return self::wrap('djong:security', static fn (): array => [
            Security::secureHeaders($opts),
            Security::csrfProtection($opts['allowedOrigins'] ?? []),
        ]);
    }

    /** Fixed-window rate limiter (`djong:rate-limit`). */
    public static function rateLimit(array $opts = []): array
    {
        return self::wrap('djong:rate-limit', static fn (): array => [
            Security::rateLimit((int) ($opts['windowSeconds'] ?? 60), (int) ($opts['maxRequests'] ?? 100)),
        ]);
    }

    /** CORS middleware (`djong:cors`). */
    public static function cors(array $opts = []): array
    {
        return self::wrap('djong:cors', static fn (): array => [
            Cors::middleware(
                $opts['origins'] ?? ['*'],
                $opts['methods'] ?? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
                $opts['headers'] ?? ['Content-Type', 'Authorization'],
                (bool) ($opts['credentials'] ?? false),
                (int) ($opts['maxAge'] ?? 600),
            ),
        ]);
    }

    /** Request logger (`djong:logger`). */
    public static function logger(array $opts = []): array
    {
        return self::wrap('djong:logger', static fn (): array => [
            Logger::middleware($opts['sink'] ?? null, (bool) ($opts['json'] ?? false)),
        ]);
    }

    /**
     * Resolves the descriptors enabled by an options map.
     * `security` defaults to on; the rest default to off.
     * @param array<string, bool|array<string, mixed>> $options
     * @return array<int, array<string, mixed>>
     */
    public static function defaults(array $options = []): array
    {
        $options += ['security' => true, 'rateLimit' => false, 'cors' => false, 'logger' => false];
        $out = [];
        foreach (['security', 'rateLimit', 'cors', 'logger'] as $key) {
            $opt = $options[$key];
            if ($opt === false || $opt === null) {
                continue;
            }
            $out[] = self::$key(is_array($opt) ? $opt : []);
        }
        return $out;
    }

    /**
     * @param callable(): array<int, callable> $factory
     * @return array{name: string, version: string, setup: callable}
     */
    private static function wrap(string $name, callable $factory): array
    {
        return [
            'name' => $name,
            'version' => '0.2.0',
            'setup' => static function (App $app) use ($name, $factory): void {
                foreach ($factory() as $mw) {
                    $app->use($mw, $name);
                }
            },
        ];
    }
}
