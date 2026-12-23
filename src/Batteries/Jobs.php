<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use Throwable;

/**
 * Priority background job queue with retries and Dead-Letter Queue (DLQ).
 */
final class Jobs
{
    /** @var array<string, callable> */
    private array $handlers = [];
    /** @var array<int, array<string, mixed>> */
    private array $queue = [];
    /** @var array<int, array<string, mixed>> */
    public array $dlq = [];
    /** @var array<int, array<string, mixed>> */
    public array $completed = [];

    /** Registers a handler callable for the given job name. */
    public function register(string $name, callable $handler): void { $this->handlers[$name] = $handler; }

    /**
     * Enqueues a job with optional payload, priority (higher runs first), and retry limit, returning its job ID.
     */
    public function enqueue(string $name, mixed $payload = null, int $priority = 0, int $maxRetries = 2): string
    {
        $id = bin2hex(random_bytes(6));
        $this->queue[] = ['id' => $id, 'name' => $name, 'payload' => $payload, 'priority' => $priority, 'retries' => 0, 'maxRetries' => $maxRetries];
        usort($this->queue, static fn ($a, $b) => $b['priority'] <=> $a['priority']);
        return $id;
    }

    /** @return array{processed: int, failed: int, dlq: int} */
    public function processAll(): array
    {
        $processed = 0;
        $failed = 0;
        while ($this->queue !== []) {
            $job = array_shift($this->queue);
            $handler = $this->handlers[$job['name']] ?? null;
            if ($handler === null) {
                $this->dlq[] = ['id' => $job['id'], 'name' => $job['name'], 'error' => 'Unknown handler'];
                $failed++;
                continue;
            }
            try {
                $res = $handler($job['payload']);
                $this->completed[] = ['id' => $job['id'], 'name' => $job['name'], 'result' => $res];
                $processed++;
            } catch (Throwable $e) {
                if ($job['retries'] < $job['maxRetries']) {
                    $job['retries']++;
                    $this->queue[] = $job;
                    usort($this->queue, static fn ($a, $b) => $b['priority'] <=> $a['priority']);
                } else {
                    $this->dlq[] = ['id' => $job['id'], 'name' => $job['name'], 'error' => $e->getMessage()];
                    $failed++;
                }
            }
        }
        return ['processed' => $processed, 'failed' => $failed, 'dlq' => count($this->dlq)];
    }
}
