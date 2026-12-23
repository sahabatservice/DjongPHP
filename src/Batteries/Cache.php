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

    /**
     * Initializes the in-memory cache with a default TTL in seconds.
     */
    public function __construct(private readonly float $defaultTtl = 60.0) {}

    /**
     * Stores a value in the cache with an optional TTL override in seconds.
     */
    public function set(string $key, mixed $value, ?float $ttl = null): void
    {
        $this->store[$key] = ['value' => $value, 'expires' => microtime(true) + ($ttl ?? $this->defaultTtl)];
    }

    /**
     * Retrieves a cached value by key, returning `$default` if missing or expired.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (!isset($this->store[$key])) return $default;
        if (microtime(true) >= $this->store[$key]['expires']) {
            unset($this->store[$key]);
            return $default;
        }
        return $this->store[$key]['value'];
    }

    /**
     * Returns the cached value for `$key`, or computes, stores, and returns it via `$factory`.
     */
    public function getOrSet(string $key, callable $factory, ?float $ttl = null): mixed
    {
        $existing = $this->get($key);
        if ($existing !== null) return $existing;
        $val = $factory();
        $this->set($key, $val, $ttl);
        return $val;
    }

    /**
     * Returns true if `$key` exists in the cache and has not expired.
     */
    public function has(string $key): bool
    {
        if (!isset($this->store[$key])) return false;
        if (microtime(true) >= $this->store[$key]['expires']) {
            unset($this->store[$key]);
            return false;
        }
        return true;
    }

    /** Removes a single entry from the cache. */
    public function delete(string $key): void { unset($this->store[$key]); }

    /** Removes all entries from the cache. */
    public function clear(): void { $this->store = []; }

    /**
     * Evicts expired entries and returns the number of active cached items.
     */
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
