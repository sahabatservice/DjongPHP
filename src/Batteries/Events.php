<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

/**
 * Synchronous publish/subscribe event bus with wildcard patterns.
 *
 * Pattern rules: `*` matches exactly one dot-separated segment (`user.*` matches `user.created`
 * but not `user.profile.updated`), `**` matches any number of segments, and the bare pattern `*`
 * matches every event.
 */
final class Events
{
    /** @var array<int, array{id: int, pattern: string, regex: string, fn: callable, once: bool}> */
    private array $listeners = [];
    private int $nextId = 1;

    /**
     * Subscribes a listener. Returns an unsubscribe closure.
     */
    public function on(string $pattern, callable $listener): callable
    {
        return $this->add($pattern, $listener, false);
    }

    /** Subscribes a listener that is removed after its first invocation. */
    public function once(string $pattern, callable $listener): callable
    {
        return $this->add($pattern, $listener, true);
    }

    /** Removes every listener registered with `$pattern` (and `$listener` when given). */
    public function off(string $pattern, ?callable $listener = null): int
    {
        $before = count($this->listeners);
        $this->listeners = array_values(array_filter(
            $this->listeners,
            static fn (array $l): bool => !($l['pattern'] === $pattern && ($listener === null || $l['fn'] === $listener))
        ));
        return $before - count($this->listeners);
    }

    /**
     * Emits an event. Listeners receive `($payload, $eventName)`.
     * @return int Number of listeners invoked.
     */
    public function emit(string $event, mixed $payload = null): int
    {
        $count = 0;
        // Iterate over a snapshot so listeners may subscribe or unsubscribe while running.
        foreach ($this->listeners as $listener) {
            if (preg_match($listener['regex'], $event) !== 1) {
                continue;
            }
            if ($listener['once']) {
                $id = $listener['id'];
                $this->listeners = array_values(array_filter(
                    $this->listeners,
                    static fn (array $l): bool => $l['id'] !== $id
                ));
            }
            ($listener['fn'])($payload, $event);
            $count++;
        }
        return $count;
    }

    /** Number of registered listeners. */
    public function count(): int
    {
        return count($this->listeners);
    }

    /**
     * Registers an event listener for a pattern and returns an unsubscribe closure.
     */
    private function add(string $pattern, callable $fn, bool $once): callable
    {
        $id = $this->nextId++;
        $entry = ['id' => $id, 'pattern' => $pattern, 'regex' => self::compile($pattern), 'fn' => $fn, 'once' => $once];
        $this->listeners[] = $entry;
        return function () use ($id): void {
            $this->listeners = array_values(array_filter($this->listeners, static fn (array $l): bool => $l['id'] !== $id));
        };
    }

    /** Compiles a wildcard pattern to an anchored regular expression. */
    private static function compile(string $pattern): string
    {
        if ($pattern === '*') {
            return '/^.*$/s';
        }
        $quoted = preg_quote($pattern, '/');
        $quoted = str_replace(['\*\*', '\*'], ['.*', '[^.]*'], $quoted);
        return '/^' . $quoted . '$/';
    }
}
