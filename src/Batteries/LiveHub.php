<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

/**
 * Zero-dependency Server-Sent Events (SSE) realtime hub with channel pub/sub and frame formatting.
 */
final class LiveHub
{
    /** @var array<string, array<int, callable>> */
    private array $subscribers = [];

    /** @var array<int, array{id: int, channel: string, event: string, data: mixed, frame: string}> */
    private array $history = [];

    private int $nextListenerId = 1;
    private int $nextEventId = 1;

    /**
     * Initializes the SSE hub with the maximum number of historical events to retain.
     */
    public function __construct(
        private readonly int $maxHistory = 100,
    ) {
    }

    /**
     * Subscribes a listener to a channel (or `*` for all channels). Returns an unsubscribe callable.
     *
     * Listener signature: `fn(string $event, mixed $data, string $frame, string $channel): void`.
     */
    public function subscribe(string $channel, callable $listener): callable
    {
        $id = $this->nextListenerId++;
        $this->subscribers[$channel][$id] = $listener;

        return function () use ($channel, $id): void {
            unset($this->subscribers[$channel][$id]);
            if (isset($this->subscribers[$channel]) && $this->subscribers[$channel] === []) {
                unset($this->subscribers[$channel]);
            }
        };
    }

    /**
     * Publishes an event on a channel, records it in the replay buffer, and notifies subscribers.
     *
     * @return int Number of listeners notified.
     */
    public function publish(string $channel, string $event, mixed $data = null): int
    {
        $id = $this->nextEventId++;
        $frame = $this->formatEvent($event, $data, (string) $id);

        $this->history[] = [
            'id' => $id,
            'channel' => $channel,
            'event' => $event,
            'data' => $data,
            'frame' => $frame,
        ];
        if (count($this->history) > $this->maxHistory) {
            array_shift($this->history);
        }

        $notified = 0;
        $targets = [];
        if (isset($this->subscribers[$channel])) {
            $targets = $this->subscribers[$channel];
        }
        if ($channel !== '*' && isset($this->subscribers['*'])) {
            $targets = array_merge($targets, $this->subscribers['*']);
        }

        foreach ($targets as $listener) {
            $listener($event, $data, $frame, $channel);
            $notified++;
        }

        return $notified;
    }

    /**
     * Formats an SSE event frame according to the WHATWG EventSource specification.
     */
    public function formatEvent(string $event, mixed $data, ?string $id = null, ?int $retryMs = null): string
    {
        $lines = [];
        if ($id !== null && $id !== '') {
            $safeId = str_replace(["\r", "\n"], '', $id);
            $lines[] = "id: {$safeId}";
        }
        if ($retryMs !== null && $retryMs >= 0) {
            $lines[] = "retry: {$retryMs}";
        }

        $safeEvent = str_replace(["\r", "\n"], '', $event);
        if ($safeEvent !== '') {
            $lines[] = "event: {$safeEvent}";
        }

        $serialized = is_string($data)
            ? $data
            : (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $dataLines = explode("\n", str_replace(["\r\n", "\r"], "\n", $serialized));
        foreach ($dataLines as $line) {
            $lines[] = "data: {$line}";
        }

        return implode("\n", $lines) . "\n\n";
    }

    /**
     * Returns buffered events for a channel (or `*` for all channels) newer than `$sinceId`.
     *
     * @return array<int, array{id: int, channel: string, event: string, data: mixed, frame: string}>
     */
    public function history(string $channel = 'default', int $sinceId = 0): array
    {
        $out = [];
        foreach ($this->history as $item) {
            if ($item['id'] <= $sinceId) {
                continue;
            }
            if ($channel !== '*' && $item['channel'] !== $channel) {
                continue;
            }
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Renders an SSE response body for `GET /__djong/live` with a connection comment and queued events.
     */
    public function renderStream(string $channel = 'default', int $sinceId = 0): string
    {
        $out = ": connected\n\n";
        foreach ($this->history($channel, $sinceId) as $item) {
            $out .= $item['frame'];
        }
        return $out;
    }

    /**
     * Counts active subscribers for a specific channel or across all channels when `$channel === null`.
     */
    public function subscriberCount(?string $channel = null): int
    {
        if ($channel !== null) {
            return count($this->subscribers[$channel] ?? []);
        }
        $total = 0;
        foreach ($this->subscribers as $list) {
            $total += count($list);
        }
        return $total;
    }
}
