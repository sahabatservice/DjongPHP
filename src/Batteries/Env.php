<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

/**
 * Minimal `.env` loader. Supports comments, `export` prefix, single/double quotes,
 * `\n` escapes in double quotes, and inline comments on unquoted values.
 */
final class Env
{
    /**
     * Parses `.env` text into a key/value map without touching the process environment.
     * @return array<string, string>
     */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            $eq = strpos($line, '=');
            if ($eq === false) {
                continue;
            }
            $key = trim(substr($line, 0, $eq));
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $key) !== 1) {
                continue;
            }
            $out[$key] = self::parseValue(trim(substr($line, $eq + 1)));
        }
        return $out;
    }

    /**
     * Loads a `.env` file into `putenv`, `$_ENV` and `$_SERVER`. Existing variables win unless `$override`.
     * @return array<string, string> Variables that were applied.
     */
    public static function load(string $path, bool $override = false): array
    {
        if (!is_file($path)) {
            return [];
        }
        $applied = [];
        foreach (self::parse((string) file_get_contents($path)) as $k => $v) {
            if (!$override && self::get($k) !== null) {
                continue;
            }
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
            $_SERVER[$k] = $v;
            $applied[$k] = $v;
        }
        return $applied;
    }

    /** Reads a variable from `$_ENV`, `$_SERVER` or `getenv`. */
    public static function get(string $key, ?string $default = null): ?string
    {
        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
            return $_SERVER[$key];
        }
        $v = getenv($key);
        return $v === false ? $default : $v;
    }

    /**
     * Parses a raw `.env` value, handling single/double quotes, escape sequences, and inline comments.
     */
    private static function parseValue(string $raw): string
    {
        if ($raw === '') {
            return '';
        }
        $q = $raw[0];
        if (($q === '"' || $q === "'") && ($end = strrpos($raw, $q)) !== false && $end > 0) {
            $inner = substr($raw, 1, $end - 1);
            return $q === '"' ? str_replace(['\n', '\"', '\\\\'], ["\n", '"', '\\'], $inner) : $inner;
        }
        $hash = strpos($raw, ' #');
        return trim($hash === false ? $raw : substr($raw, 0, $hash));
    }
}
