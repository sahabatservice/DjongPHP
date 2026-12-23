<?php
declare(strict_types=1);

namespace DjongPHP\Core;

use DjongPHP\Batteries\Security;

/**
 * Per-request HTTP context passed to route handlers, middlewares, and RPC actions.
 */
final class Context
{
    public string $method;
    public string $path;
    /** @var array<string, string> */
    public array $query = [];
    /** @var array<string, string> */
    public array $headers = [];
    /** @var array<string, string> */
    public array $params = [];
    public mixed $body = null;
    /** @var array<string, mixed>|null */
    public ?array $user = null;

    public int $status = 200;
    /** @var array<string, string> */
    public array $resHeaders = [];
    public string $resBody = '';
    public bool $sent = false;
    public ?string $cspNonce = null;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly App $app,
        string $method,
        public readonly string $rawPath,
        array $headers = [],
        public readonly string $rawBody = '',
        public readonly string $clientIp = '127.0.0.1',
    ) {
        $this->method = strtoupper($method);
        $parts = parse_url($rawPath);
        $this->path = $parts['path'] ?? '/';
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $q);
            foreach ($q as $k => $v) {
                $this->query[(string) $k] = is_array($v) ? (string) ($v[0] ?? '') : (string) $v;
            }
        }
        foreach ($headers as $k => $v) {
            $this->headers[strtolower($k)] = $v;
        }
    }

    /**
     * Sends a JSON-encoded response with the given HTTP status code.
     */
    public function json(mixed $data, int $status = 200): void
    {
        $this->status = $status;
        $this->resHeaders['content-type'] = 'application/json; charset=utf-8';
        $this->resBody = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
        $this->sent = true;
    }

    /**
     * Sends a plain-text response with the given HTTP status code.
     */
    public function text(string $content, int $status = 200): void
    {
        $this->status = $status;
        $this->resHeaders['content-type'] = 'text/plain; charset=utf-8';
        $this->resBody = $content;
        $this->sent = true;
    }

    /**
     * Sends an HTML response with the given HTTP status code.
     */
    public function html(string $markup, int $status = 200): void
    {
        $this->status = $status;
        $this->resHeaders['content-type'] = 'text/html; charset=utf-8';
        $this->resBody = $markup;
        $this->sent = true;
    }

    /** @param array<string, mixed> $state */
    public function page(string $title, string $body, array $state = [], int $status = 200): void
    {
        $safeTitle = Security::escapeHtml($title);
        $safeState = (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        $this->html(
            "<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\" />"
            . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />"
            . "<title>{$safeTitle}</title></head><body>{$body}"
            . "<script>window.__DJONG_STATE__ = {$safeState};</script></body></html>",
            $status
        );
    }

    /**
     * Sets the `Set-Cookie` response header value after rejecting CRLF/NUL characters.
     */
    public function setCookie(string $cookieHeader): void
    {
        if (preg_match('/[\r\n\0]/', $cookieHeader) === 1) {
            throw new \InvalidArgumentException('Invalid control character in Set-Cookie header.');
        }
        $this->resHeaders['set-cookie'] = $cookieHeader;
    }
}
