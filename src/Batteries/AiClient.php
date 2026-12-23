<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use InvalidArgumentException;
use RuntimeException;

/**
 * Zero-SDK OpenAI-compatible chat completions client with SSRF protection and injectable transport.
 */
final class AiClient
{
    /** @var callable|null */
    private $transport;

    /**
     * @param string $apiKey Bearer API key for the provider.
     * @param string $baseUrl OpenAI-compatible API base URL (e.g. `https://api.openai.com/v1`).
     * @param string $defaultModel Default model identifier.
     * @param bool $allowPrivateUrls Allow localhost/private network base URLs (e.g. Ollama, vLLM).
     * @param int $timeoutSeconds HTTP request timeout in seconds.
     * @param callable|null $transport Optional custom transport: `fn(string $url, array $headers, string $body, int $timeout): array{status?: int, body: string|array}`.
     */
    public function __construct(
        private readonly string $apiKey = '',
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly string $defaultModel = 'gpt-4o-mini',
        private readonly bool $allowPrivateUrls = false,
        private readonly int $timeoutSeconds = 30,
        ?callable $transport = null,
    ) {
        $this->transport = $transport;
    }

    /**
     * Sends a chat completion request to an OpenAI-compatible endpoint.
     *
     * @param array<int, array<string, mixed>> $messages Chat messages (`[['role' => 'user', 'content' => '...']]`).
     * @param array<string, mixed> $opts Optional overrides: `model`, `baseUrl`, `apiKey`, `allowPrivateUrls`, `temperature`, `maxTokens`, `max_tokens`, `timeout`, `transport`, `extra`.
     * @return array{content: string, model: string, usage: array<string, mixed>|null, raw: array<string, mixed>}
     */
    public function chat(array $messages, array $opts = []): array
    {
        if ($messages === []) {
            throw new InvalidArgumentException('Messages array must not be empty.');
        }

        $baseUrl = isset($opts['baseUrl']) ? (string) $opts['baseUrl'] : $this->baseUrl;
        $allowPrivate = isset($opts['allowPrivateUrls']) ? (bool) $opts['allowPrivateUrls'] : $this->allowPrivateUrls;
        $url = rtrim($baseUrl, '/') . '/chat/completions';

        self::validateEndpoint($url, $allowPrivate);

        $apiKey = isset($opts['apiKey']) ? (string) $opts['apiKey'] : $this->apiKey;
        $model = isset($opts['model']) ? (string) $opts['model'] : $this->defaultModel;
        $timeout = isset($opts['timeout']) ? max(1, (int) $opts['timeout']) : $this->timeoutSeconds;
        $transport = isset($opts['transport']) && is_callable($opts['transport'])
            ? $opts['transport']
            : $this->transport;

        $payload = [
            'model' => $model,
            'messages' => array_values($messages),
        ];

        if (isset($opts['temperature'])) {
            $payload['temperature'] = (float) $opts['temperature'];
        }
        if (isset($opts['maxTokens'])) {
            $payload['max_tokens'] = (int) $opts['maxTokens'];
        } elseif (isset($opts['max_tokens'])) {
            $payload['max_tokens'] = (int) $opts['max_tokens'];
        }
        if (isset($opts['top_p'])) {
            $payload['top_p'] = (float) $opts['top_p'];
        }
        if (isset($opts['stop'])) {
            $payload['stop'] = $opts['stop'];
        }
        if (isset($opts['response_format'])) {
            $payload['response_format'] = $opts['response_format'];
        }
        if (isset($opts['extra']) && is_array($opts['extra'])) {
            $payload = array_merge($payload, $opts['extra']);
        }

        $bodyJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($bodyJson === false) {
            throw new RuntimeException('Failed to encode AI request payload as JSON.');
        }

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if ($apiKey !== '') {
            if (preg_match('/[\r\n\0]/', $apiKey) === 1) {
                throw new InvalidArgumentException('API key contains invalid control characters.');
            }
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $response = $transport !== null
            ? $transport($url, $headers, $bodyJson, $timeout)
            : $this->defaultTransport($url, $headers, $bodyJson, $timeout);

        if (!is_array($response)) {
            throw new RuntimeException('AI transport must return an array with status and body.');
        }

        $status = (int) ($response['status'] ?? 200);
        $rawBody = $response['body'] ?? '';
        $decoded = is_array($rawBody) ? $rawBody : json_decode((string) $rawBody, true);

        if ($status >= 400) {
            $errMsg = is_array($decoded) && isset($decoded['error']['message'])
                ? (string) $decoded['error']['message']
                : (is_string($rawBody) && $rawBody !== '' ? $rawBody : "HTTP {$status}");
            throw new RuntimeException("AI API request failed ({$status}): {$errMsg}");
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid JSON response from AI API.');
        }

        $content = (string) ($decoded['choices'][0]['message']['content'] ?? '');
        $respModel = (string) ($decoded['model'] ?? $model);
        $usage = isset($decoded['usage']) && is_array($decoded['usage']) ? $decoded['usage'] : null;

        return [
            'content' => $content,
            'model' => $respModel,
            'usage' => $usage,
            'raw' => $decoded,
        ];
    }

    /**
     * Convenience helper for a single user prompt with optional system prompt.
     *
     * @param array<string, mixed> $opts
     */
    public function ask(string $prompt, ?string $system = null, array $opts = []): string
    {
        $messages = [];
        if ($system !== null && $system !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

        return $this->chat($messages, $opts)['content'];
    }

    /**
     * Validates the outbound AI endpoint URL against SSRF rules unless `$allowPrivate` is true.
     */
    public static function validateEndpoint(string $url, bool $allowPrivate = false): void
    {
        if ($allowPrivate) {
            $parts = parse_url(trim($url));
            $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
            $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
            if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
                throw new InvalidArgumentException("Invalid AI endpoint URL: {$url}");
            }
            return;
        }

        if (!Security::isSafeExternalUrl($url)) {
            throw new InvalidArgumentException("Unsafe AI endpoint URL blocked by SSRF guard: {$url}");
        }
    }

    /**
     * Native PHP HTTP transport using stream contexts (zero Composer dependencies).
     *
     * @param array<string, string> $headers
     * @return array{status: int, body: string}
     */
    private function defaultTransport(string $url, array $headers, string $body, int $timeout): array
    {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'content' => $body,
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);

        $responseHeaders = [];
        $raw = @file_get_contents($url, false, $context);
        if (isset($http_response_header) && is_array($http_response_header)) {
            $responseHeaders = $http_response_header;
        }

        if ($raw === false) {
            throw new RuntimeException("Failed to connect to AI endpoint: {$url}");
        }

        $status = 200;
        if (isset($responseHeaders[0]) && preg_match('/HTTP\/\S+\s+(\d{3})/', $responseHeaders[0], $m) === 1) {
            $status = (int) $m[1];
        }

        return ['status' => $status, 'body' => $raw];
    }
}
