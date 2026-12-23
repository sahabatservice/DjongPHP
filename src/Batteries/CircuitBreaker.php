<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Zero-dependency Circuit Breaker implementing the CLOSED / OPEN / HALF_OPEN state machine.
 */
final class CircuitBreaker
{
    public const STATE_CLOSED = 'CLOSED';
    public const STATE_OPEN = 'OPEN';
    public const STATE_HALF_OPEN = 'HALF_OPEN';

    private string $state = self::STATE_CLOSED;
    private int $failures = 0;
    private int $halfOpenSuccesses = 0;
    private ?float $openedAt = null;

    /** @var callable|null */
    private $clock;

    /**
     * @param int $failureThreshold Consecutive failures before tripping to OPEN.
     * @param float $resetTimeoutSeconds Cooldown window before OPEN transitions to HALF_OPEN.
     * @param int $successThreshold Consecutive successes in HALF_OPEN required to close the circuit.
     * @param callable|null $clock Optional clock returning current unix timestamp as float (for testing).
     */
    public function __construct(
        public readonly int $failureThreshold = 5,
        public readonly float $resetTimeoutSeconds = 30.0,
        public readonly int $successThreshold = 1,
        ?callable $clock = null,
    ) {
        if ($failureThreshold < 1) {
            throw new InvalidArgumentException('failureThreshold must be at least 1.');
        }
        if ($resetTimeoutSeconds < 0.0) {
            throw new InvalidArgumentException('resetTimeoutSeconds must be non-negative.');
        }
        if ($successThreshold < 1) {
            throw new InvalidArgumentException('successThreshold must be at least 1.');
        }
        $this->clock = $clock;
    }

    /**
     * Returns the current circuit state (`CLOSED`, `OPEN`, or `HALF_OPEN`).
     */
    public function state(): string
    {
        if (
            $this->state === self::STATE_OPEN
            && $this->openedAt !== null
            && ($this->now() - $this->openedAt) >= $this->resetTimeoutSeconds
        ) {
            $this->state = self::STATE_HALF_OPEN;
            $this->halfOpenSuccesses = 0;
        }
        return $this->state;
    }

    /**
     * Executes `$fn` through the circuit breaker.
     *
     * @throws RuntimeException When the circuit is currently OPEN.
     * @throws Throwable Re-throws any exception raised by `$fn`.
     */
    public function execute(callable $fn): mixed
    {
        $current = $this->state();
        if ($current === self::STATE_OPEN) {
            throw new RuntimeException('Circuit breaker is OPEN.');
        }

        try {
            $result = $fn();
        } catch (Throwable $e) {
            $this->onFailure();
            throw $e;
        }

        $this->onSuccess();
        return $result;
    }

    /**
     * Resets the circuit breaker back to the CLOSED state.
     */
    public function reset(): void
    {
        $this->state = self::STATE_CLOSED;
        $this->failures = 0;
        $this->halfOpenSuccesses = 0;
        $this->openedAt = null;
    }

    /**
     * Returns the current consecutive failure count.
     */
    public function failureCount(): int
    {
        return $this->failures;
    }

    /**
     * Records a successful execution and closes the circuit once the half-open threshold is met.
     */
    private function onSuccess(): void
    {
        if ($this->state === self::STATE_HALF_OPEN) {
            $this->halfOpenSuccesses++;
            if ($this->halfOpenSuccesses >= $this->successThreshold) {
                $this->reset();
            }
            return;
        }

        $this->failures = 0;
    }

    /**
     * Records a failed execution and trips the circuit to OPEN when thresholds are exceeded.
     */
    private function onFailure(): void
    {
        $this->failures++;
        if ($this->state === self::STATE_HALF_OPEN || $this->failures >= $this->failureThreshold) {
            $this->state = self::STATE_OPEN;
            $this->openedAt = $this->now();
            $this->halfOpenSuccesses = 0;
        }
    }

    /**
     * Returns the current timestamp in seconds using the injected clock or `microtime(true)`.
     */
    private function now(): float
    {
        if ($this->clock !== null) {
            return (float) ($this->clock)();
        }
        return microtime(true);
    }
}
