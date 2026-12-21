<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use DjongPHP\Core\Context;
use Throwable;

/**
 * Zero-dependency HTTP telemetry tracker and Prometheus text exposition renderer.
 */
final class Telemetry
{
    private int $totalRequests = 0;
    private int $totalErrors = 0;
    private int $inFlight = 0;
    private float $durationSumSeconds = 0.0;

    /** @var array<string, array{method: string, path: string, status: int, count: int, duration_sum: float}> */
    private array $routes = [];

    /** @var array<string, array{name: string, labels: array<string, string>, value: float}> */
    private array $customCounters = [];

    /**
     * Returns an onion middleware that records request counts, errors, and latencies.
     */
    public function middleware(string $ignorePath = '/__djong/metrics'): callable
    {
        return function (Context $ctx, callable $next) use ($ignorePath): void {
            if ($ignorePath !== '' && $ctx->path === $ignorePath) {
                $next();
                return;
            }

            $start = microtime(true);
            $this->inFlight++;
            $errored = false;

            try {
                $next();
            } catch (Throwable $e) {
                $errored = true;
                $elapsed = max(0.0, microtime(true) - $start);
                $this->record($ctx->method, $ctx->path, 500, $elapsed, true);
                throw $e;
            } finally {
                $this->inFlight = max(0, $this->inFlight - 1);
            }

            if (!$errored) {
                $elapsed = max(0.0, microtime(true) - $start);
                $this->record($ctx->method, $ctx->path, $ctx->status, $elapsed, $ctx->status >= 500);
            }
        };
    }

    /**
     * Manually records an HTTP request observation.
     */
    public function record(string $method, string $path, int $status, float $durationSeconds, bool $isError = false): void
    {
        $this->totalRequests++;
        $this->durationSumSeconds += $durationSeconds;
        if ($isError || $status >= 500) {
            $this->totalErrors++;
        }

        $key = "{$method}|{$path}|{$status}";
        if (!isset($this->routes[$key])) {
            $this->routes[$key] = [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'count' => 0,
                'duration_sum' => 0.0,
            ];
        }
        $this->routes[$key]['count']++;
        $this->routes[$key]['duration_sum'] += $durationSeconds;
    }

    /**
     * Increments a custom Prometheus counter.
     *
     * @param array<string, string> $labels
     */
    public function increment(string $name, float $amount = 1.0, array $labels = []): void
    {
        ksort($labels);
        $key = $name . '|' . json_encode($labels);
        if (!isset($this->customCounters[$key])) {
            $this->customCounters[$key] = [
                'name' => $name,
                'labels' => $labels,
                'value' => 0.0,
            ];
        }
        $this->customCounters[$key]['value'] += $amount;
    }

    /**
     * Returns a structured snapshot of collected metrics.
     *
     * @return array{total_requests: int, total_errors: int, in_flight: int, duration_sum_seconds: float, routes: array<int, array<string, mixed>>}
     */
    public function snapshot(): array
    {
        return [
            'total_requests' => $this->totalRequests,
            'total_errors' => $this->totalErrors,
            'in_flight' => $this->inFlight,
            'duration_sum_seconds' => $this->durationSumSeconds,
            'routes' => array_values($this->routes),
        ];
    }

    /**
     * Renders collected metrics in Prometheus text exposition format (version 0.0.4).
     */
    public function renderPrometheus(): string
    {
        $lines = [];

        $lines[] = '# HELP djong_http_requests_total Total HTTP requests handled by DjongPHP.';
        $lines[] = '# TYPE djong_http_requests_total counter';
        foreach ($this->routes as $entry) {
            $labels = self::formatLabels([
                'method' => $entry['method'],
                'path' => $entry['path'],
                'status' => (string) $entry['status'],
            ]);
            $lines[] = "djong_http_requests_total{$labels} {$entry['count']}";
        }
        if ($this->routes === []) {
            $lines[] = 'djong_http_requests_total 0';
        }

        $lines[] = '# HELP djong_http_errors_total Total HTTP 5xx and unhandled error responses.';
        $lines[] = '# TYPE djong_http_errors_total counter';
        $lines[] = "djong_http_errors_total {$this->totalErrors}";

        $lines[] = '# HELP djong_http_requests_in_flight Current number of in-flight HTTP requests.';
        $lines[] = '# TYPE djong_http_requests_in_flight gauge';
        $lines[] = "djong_http_requests_in_flight {$this->inFlight}";

        $lines[] = '# HELP djong_http_request_duration_seconds_sum Total accumulated HTTP request duration in seconds.';
        $lines[] = '# TYPE djong_http_request_duration_seconds_sum counter';
        $lines[] = 'djong_http_request_duration_seconds_sum ' . sprintf('%.6f', $this->durationSumSeconds);

        $lines[] = '# HELP djong_http_request_duration_seconds_count Total count of timed HTTP requests.';
        $lines[] = '# TYPE djong_http_request_duration_seconds_count counter';
        $lines[] = "djong_http_request_duration_seconds_count {$this->totalRequests}";

        foreach ($this->customCounters as $counter) {
            $safeName = preg_replace('/[^a-zA-Z0-9_:]/', '_', $counter['name']) ?? 'custom_counter';
            $labels = self::formatLabels($counter['labels']);
            $lines[] = "{$safeName}{$labels} {$counter['value']}";
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, string> $labels
     */
    private static function formatLabels(array $labels): string
    {
        if ($labels === []) {
            return '';
        }
        $parts = [];
        foreach ($labels as $k => $v) {
            $safeKey = preg_replace('/[^a-zA-Z0-9_]/', '_', $k) ?? 'label';
            $safeVal = str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $v);
            $parts[] = "{$safeKey}=\"{$safeVal}\"";
        }
        return '{' . implode(',', $parts) . '}';
    }
}
