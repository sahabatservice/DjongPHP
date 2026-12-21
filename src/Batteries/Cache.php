<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

/**
 * In-memory TTL cache with cache-aside `getOrSet()`.
 */
final class Cache
{
    /** @var array<string, array{value: mixed, expires: float}> */
    private array $store = [];

    public function __construct(private readonly float $defaultTtl = 60.0) {}

    public function set(string $key, mixed $value, ?float $ttl = null): void
    {
        $this->store[$key] = ['value' => $value, 'expires' => microtime(true) + ($ttl ?? $this->defaultTtl)];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (!isset($this->store[$key])) return $default;
        if (microtime(true) >= $this->store[$key]['expires']) {
            unset($this->store[$key]);
            return $default;
        }
        return $this->store[$key]['value'];
    }

    public function getOrSet(string $key, callable $factory, ?float $ttl = null): mixed
    {
        $existing = $this->get($key);
        if ($existing !== null) return $existing;
        $val = $factory();
        $this->set($key, $val, $ttl);
        return $val;
    }

    public function has(string $key): bool
    {
        if (!isset($this->store[$key])) return false;
        if (microtime(true) >= $this->store[$key]['expires']) {
            unset($this->store[$key]);
            return false;
        }
        return true;
    }

    public function delete(string $key): void { unset($this->store[$key]); }

    public function clear(): void { $this->store = []; }

    public function size(): int
    {
        $now = microtime(true);
        foreach ($this->store as $k => $entry) {
            if ($now >= $entry['expires']) {
                unset($this->store[$k]);
            }
        }
        return count($this->store);
    }
}
