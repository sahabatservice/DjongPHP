<?php
/**
 * DjongPHP Realtime SSE, Webhooks, AI Client, Circuit Breaker & Telemetry Example.
 * Zero external dependencies.
 *
 * Demonstrates:
 *  - $app->live() Server-Sent Events (SSE) hub served at GET /__djong/live
 *  - Webhooks HMAC-SHA256 signing, replay-safe verification, and SSRF target validation
 *  - AiClient OpenAI-compatible chat completions (with local zero-dependency fallback transport)
 *  - CircuitBreaker (CLOSED / OPEN / HALF_OPEN) protecting outbound AI / upstream calls
 *  - $app->enableTelemetry() exposing Prometheus metrics at GET /__djong/metrics
 *  - Built-in development dashboard at GET /__djong/studio
 *
 * Run locally:
 *   php -S 127.0.0.1:8081 examples/realtime_webhooks_ai.php
 * Inspect routes:
 *   php bin/djongphp routes examples/realtime_webhooks_ai.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Batteries\AiClient;
use DjongPHP\Batteries\CircuitBreaker;
use DjongPHP\Batteries\Env;
use DjongPHP\Batteries\Webhooks;
use DjongPHP\Core\App;
use DjongPHP\Core\Context;
use DjongPHP\Core\Schema;

$app = new App(name: 'DjongPHP Realtime Webhooks AI Demo');

// 1. Enable Prometheus telemetry middleware + GET /__djong/metrics endpoint.
$app->enableTelemetry('/__djong/metrics');

// 2. Configure HMAC-SHA256 webhook helper.
$webhooks = new Webhooks(Env::get('WEBHOOK_SECRET', 'demo-webhook-secret'));

// 3. Configure CircuitBreaker (trips OPEN after 2 consecutive failures, 15s cooldown).
$aiBreaker = new CircuitBreaker(
    failureThreshold: 2,
    resetTimeoutSeconds: 15.0,
    successThreshold: 1,
);

// 4. Configure AiClient. Uses live OpenAI-compatible API when OPENAI_API_KEY is set,
//    or a deterministic zero-dependency local transport so the sample runs out of the box.
$apiKey = Env::get('OPENAI_API_KEY', '');
$localTransport = static function (string $url, array $headers, string $body, int $timeout): array {
    $req = json_decode($body, true);
    $messages = is_array($req['messages'] ?? null) ? $req['messages'] : [];
    $last = end($messages);
    $prompt = is_array($last) ? (string) ($last['content'] ?? '') : '';

    // Allow triggering a simulated upstream failure to demonstrate the circuit breaker.
    if (str_contains(strtolower($prompt), 'fail')) {
        return [
            'status' => 503,
            'body' => json_encode(['error' => ['message' => 'Simulated upstream AI outage']]),
        ];
    }

    return [
        'status' => 200,
        'body' => json_encode([
            'model' => (string) ($req['model'] ?? 'gpt-4o-mini'),
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => '[local-demo-ai] Echo summary: ' . $prompt,
                ],
            ]],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 14, 'total_tokens' => 26],
        ]),
    ];
};

$ai = new AiClient(
    apiKey: $apiKey,
    baseUrl: Env::get('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    defaultModel: Env::get('OPENAI_MODEL', 'gpt-4o-mini'),
    transport: $apiKey === '' ? $localTransport : null,
);

// Seed an initial SSE event on the "alerts" channel so GET /__djong/live?channel=alerts immediately replays it.
$app->live()->publish('alerts', 'system.ready', [
    'service' => $app->name,
    'timestamp' => time(),
]);

// Index route linking to built-in Studio, SSE Live stream, Prometheus metrics, and demo endpoints.
$app->get('/', static function (Context $ctx) use ($aiBreaker): void {
    $ctx->json([
        'ok' => true,
        'name' => $ctx->app->name,
        'studio' => '/__djong/studio',
        'metrics' => '/__djong/metrics',
        'live_sse' => '/__djong/live?channel=alerts',
        'circuit_state' => $aiBreaker->state(),
        'endpoints' => [
            'POST /live/publish',
            'POST /webhooks/sign',
            'POST /webhooks/receive',
            'POST /ai/ask',
            'POST /ai/circuit/reset',
        ],
    ]);
});

// Publish a realtime SSE event to $app->live().
$app->post('/live/publish', static function (Context $ctx): void {
    $body = is_array($ctx->body) ? $ctx->body : [];
    $channel = (string) ($body['channel'] ?? 'alerts');
    $event = (string) ($body['event'] ?? 'notification');
    $data = $body['data'] ?? ['message' => 'Hello from DjongPHP LiveHub'];

    $notified = $ctx->app->live()->publish($channel, $event, $data);
    $ctx->app->telemetry()->increment('djong_demo_live_events_total', 1.0, ['channel' => $channel]);

    $ctx->json([
        'ok' => true,
        'channel' => $channel,
        'event' => $event,
        'notified_subscribers' => $notified,
        'stream_url' => '/__djong/live?channel=' . rawurlencode($channel),
    ]);
});

// Sign an outbound webhook payload and validate its target URL against SSRF rules.
$app->post('/webhooks/sign', static function (Context $ctx) use ($webhooks): void {
    $body = is_array($ctx->body) ? $ctx->body : [];
    $targetUrl = (string) ($body['target_url'] ?? 'https://example.com/webhooks/djong');
    $payload = json_encode($body['payload'] ?? ['event' => 'order.paid', 'amount' => 4200], JSON_UNESCAPED_SLASHES);

    try {
        Webhooks::validateTarget($targetUrl);
    } catch (\InvalidArgumentException $e) {
        $ctx->json(['ok' => false, 'error' => $e->getMessage()], 400);
        return;
    }

    $signed = $webhooks->sign((string) $payload);
    $ctx->json([
        'ok' => true,
        'target_url' => $targetUrl,
        'payload' => $payload,
        'timestamp' => $signed['timestamp'],
        'signature' => $signed['signature'],
        'headers' => $signed['headers'],
    ]);
});

// Verify an incoming HMAC-SHA256 signed webhook and broadcast verified events to LiveHub.
$app->post('/webhooks/receive', static function (Context $ctx) use ($webhooks): void {
    $timestamp = (int) ($ctx->headers['x-djong-timestamp'] ?? 0);
    $signature = (string) ($ctx->headers['x-djong-signature'] ?? '');

    if ($timestamp <= 0 || $signature === '') {
        $ctx->json(['ok' => false, 'error' => 'Missing X-Djong-Timestamp or X-Djong-Signature header.'], 400);
        return;
    }

    if (!$webhooks->verify($ctx->rawBody, $signature, $timestamp, maxAgeSeconds: 300)) {
        $ctx->app->telemetry()->increment('djong_demo_webhooks_rejected_total', 1.0);
        $ctx->json(['ok' => false, 'error' => 'Invalid or expired webhook signature.'], 401);
        return;
    }

    $ctx->app->telemetry()->increment('djong_demo_webhooks_verified_total', 1.0);
    $ctx->app->live()->publish('alerts', 'webhook.verified', [
        'timestamp' => $timestamp,
        'payload' => $ctx->body ?? $ctx->rawBody,
    ]);

    $ctx->json(['ok' => true, 'verified' => true, 'timestamp' => $timestamp]);
});

// Call AiClient protected by CircuitBreaker; include "fail" in prompt to trip the breaker in local mode.
$app->post('/ai/ask', static function (Context $ctx) use ($ai, $aiBreaker): void {
    $body = is_array($ctx->body) ? $ctx->body : [];
    $prompt = trim((string) ($body['prompt'] ?? 'Explain DjongPHP in one sentence.'));
    if ($prompt === '') {
        $ctx->json(['ok' => false, 'error' => 'Prompt is required.'], 400);
        return;
    }

    try {
        $result = $aiBreaker->execute(static fn (): array => $ai->chat([
            ['role' => 'system', 'content' => 'You are a concise engineering assistant.'],
            ['role' => 'user', 'content' => $prompt],
        ]));
        $ctx->app->telemetry()->increment('djong_demo_ai_calls_total', 1.0, ['status' => 'ok']);
        $ctx->app->live()->publish('alerts', 'ai.completed', ['model' => $result['model']]);

        $ctx->json([
            'ok' => true,
            'circuit_state' => $aiBreaker->state(),
            'model' => $result['model'],
            'content' => $result['content'],
            'usage' => $result['usage'],
        ]);
    } catch (\Throwable $e) {
        $ctx->app->telemetry()->increment('djong_demo_ai_calls_total', 1.0, ['status' => 'error']);
        $isOpen = $aiBreaker->state() === CircuitBreaker::STATE_OPEN;
        $ctx->json([
            'ok' => false,
            'error' => $e->getMessage(),
            'circuit_state' => $aiBreaker->state(),
            'failure_count' => $aiBreaker->failureCount(),
        ], $isOpen ? 503 : 502);
    }
});

// Manually reset the AI circuit breaker back to CLOSED.
$app->post('/ai/circuit/reset', static function (Context $ctx) use ($aiBreaker): void {
    $aiBreaker->reset();
    $ctx->json(['ok' => true, 'circuit_state' => $aiBreaker->state(), 'failure_count' => $aiBreaker->failureCount()]);
});

// Zero-API RPC action visible and directly invocable from GET /__djong/studio.
$app->action(
    'system.status',
    Schema::object([])->describe('Return circuit breaker state and telemetry snapshot'),
    static function (array $input, Context $ctx) use ($aiBreaker): array {
        return [
            'circuit_state' => $aiBreaker->state(),
            'failure_count' => $aiBreaker->failureCount(),
            'telemetry' => $ctx->app->telemetry()->snapshot(),
        ];
    }
);

$app->run();
