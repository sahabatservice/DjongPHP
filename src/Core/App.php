<?php
declare(strict_types=1);

namespace DjongPHP\Core;

use DjongPHP\Batteries\Auth;
use DjongPHP\Batteries\Cache;
use DjongPHP\Batteries\Env;
use DjongPHP\Batteries\Events;
use DjongPHP\Batteries\FileRouter;
use DjongPHP\Batteries\I18n;
use DjongPHP\Batteries\Jobs;
use DjongPHP\Batteries\LiveHub;
use DjongPHP\Batteries\Plugins;
use DjongPHP\Batteries\Rbac;
use DjongPHP\Batteries\SQLite;
use DjongPHP\Batteries\Security;
use DjongPHP\Batteries\StaticFiles;
use DjongPHP\Batteries\Telemetry;
use Throwable;

/**
 * DjongPHP core application runtime with onion middleware pipeline, Zero-API RPC, plugins, and MCP.
 */
final class App
{
    public readonly Router $router;
    /** @var array<string, array{schema: ?Schema, handler: callable}> */
    public array $actions = [];
    /** @var array<int, array{fn: callable, plugin: ?string, enabled: bool}> */
    private array $middlewares = [];
    /** @var array<string, array{name: string, version: string, enabled: bool, teardown: ?callable}> */
    private array $plugins = [];
    private ?SQLite $sql = null;
    private ?Auth $auth = null;
    private ?Cache $cache = null;
    private ?Jobs $queue = null;
    private ?I18n $i18n = null;
    private ?Events $events = null;
    private ?Rbac $rbac = null;
    private ?LiveHub $live = null;
    private ?Telemetry $telemetry = null;
    private bool $telemetryEnabled = false;
    private float $startedAt;

    /**
     * Initializes the application runtime with security defaults, body limit, and SQLite path.
     */
    public function __construct(
        public readonly string $name = 'DjongPHP App',
        private readonly ?string $secret = null,
        private readonly int $maxBodyBytes = 1048576,
        bool $autoSecurity = true,
        private readonly string $sqlitePath = ':memory:',
    ) {
        $this->router = new Router();
        $this->startedAt = microtime(true);
        if ($autoSecurity) {
            $this->use(Security::secureHeaders());
        }
    }

    /** Lazy SQLite database battery. */
    public function sql(): SQLite
    {
        return $this->sql ??= new SQLite($this->sqlitePath);
    }

    /** Lazy authentication helper battery. */
    public function auth(): Auth
    {
        return $this->auth ??= new Auth($this->secret);
    }

    /** Lazy in-memory TTL cache battery. */
    public function cache(): Cache
    {
        return $this->cache ??= new Cache();
    }

    /** Lazy background job queue battery (priority, retries, DLQ). */
    public function queue(): Jobs
    {
        return $this->queue ??= new Jobs();
    }

    /** Lazy i18n translator battery. */
    public function i18n(): I18n
    {
        return $this->i18n ??= new I18n();
    }

    /** Lazy wildcard pub/sub event bus. */
    public function events(): Events
    {
        return $this->events ??= new Events();
    }

    /** Lazy Server-Sent Events (SSE) realtime hub. */
    public function live(): LiveHub
    {
        return $this->live ??= new LiveHub();
    }

    /** Lazy HTTP telemetry and Prometheus metrics collector. */
    public function telemetry(): Telemetry
    {
        return $this->telemetry ??= new Telemetry();
    }

    /**
     * Enables HTTP telemetry middleware and exposes a Prometheus metrics endpoint (default `GET /__djong/metrics`).
     */
    public function enableTelemetry(string $endpoint = '/__djong/metrics'): self
    {
        if (!$this->telemetryEnabled) {
            $this->telemetryEnabled = true;
            $this->use($this->telemetry()->middleware($endpoint), 'djong:telemetry');
            $this->get($endpoint, function (Context $ctx): void {
                $ctx->status = 200;
                $ctx->resHeaders['content-type'] = 'text/plain; version=0.0.4; charset=utf-8';
                $ctx->resHeaders['cache-control'] = 'no-store';
                $ctx->resBody = $this->telemetry()->renderPrometheus();
                $ctx->sent = true;
            });
        }
        return $this;
    }

    /**
     * Lazy RBAC policy. Pass a role map (`role => [permissions]`) to (re)define the policy.
     * @param array<string, array<int, string>>|null $roles
     */
    public function rbac(?array $roles = null): Rbac
    {
        if ($roles !== null) {
            $this->rbac = new Rbac($roles);
        }
        return $this->rbac ??= new Rbac();
    }

    /**
     * Installs the default plugin set (`djong:security`, `djong:rate-limit`, `djong:cors`, `djong:logger`).
     * Each key may be `true`/`false` or an options array. Defaults: security on, others off.
     * @param array<string, bool|array<string, mixed>> $options
     */
    public function useDefaults(array $options = []): self
    {
        foreach (Plugins::defaults($options) as $plugin) {
            $this->plugin($plugin);
        }
        return $this;
    }

    /** Registers file-based routes from a directory (`index.php`, `[id].php`, `[...slug].php`). */
    public function loadRoutes(string $dir, string $prefix = ''): self
    {
        FileRouter::load($this, $dir, $prefix);
        return $this;
    }

    /** Alias for `loadRoutes()`. */
    public function fileRoutes(string $dir, string $prefix = ''): self
    {
        return $this->loadRoutes($dir, $prefix);
    }

    /** Serves static files from `$root` (GET/HEAD only, traversal and symlink guarded). */
    public function static(string $root, string $prefix = '/'): self
    {
        return $this->use(StaticFiles::middleware($root, $prefix));
    }

    /** Alias for `static()`. */
    public function serveStatic(string $root, string $prefix = '/'): self
    {
        return $this->static($root, $prefix);
    }

    /** Names of registered plugins mapped to their enabled flag. */
    public function pluginList(): array
    {
        return array_map(static fn (array $p): bool => $p['enabled'], $this->plugins);
    }

    /**
     * Registers a middleware callable in the request pipeline, optionally tagged with a plugin name.
     */
    public function use(callable $middleware, ?string $pluginName = null): self
    {
        $this->middlewares[] = ['fn' => $middleware, 'plugin' => $pluginName, 'enabled' => true];
        return $this;
    }

    /** @param array{name: string, version?: string, setup: callable, teardown?: callable} $plugin */
    public function plugin(array $plugin): self
    {
        $name = $plugin['name'];
        if (isset($this->plugins[$name])) {
            $this->unplug($name);
        }
        $teardown = ($plugin['setup'])($this);
        $this->plugins[$name] = [
            'name' => $name,
            'version' => $plugin['version'] ?? '0.1.0',
            'enabled' => true,
            'teardown' => is_callable($teardown) ? $teardown : ($plugin['teardown'] ?? null),
        ];
        return $this;
    }

    /**
     * Disables a registered plugin and its associated middlewares without removing it.
     */
    public function disablePlugin(string $name): bool
    {
        if (!isset($this->plugins[$name])) return false;
        $this->plugins[$name]['enabled'] = false;
        foreach ($this->middlewares as &$mw) {
            if ($mw['plugin'] === $name) $mw['enabled'] = false;
        }
        unset($mw);
        return true;
    }

    /**
     * Re-enables a previously disabled plugin and its associated middlewares.
     */
    public function enablePlugin(string $name): bool
    {
        if (!isset($this->plugins[$name])) return false;
        $this->plugins[$name]['enabled'] = true;
        foreach ($this->middlewares as &$mw) {
            if ($mw['plugin'] === $name) $mw['enabled'] = true;
        }
        unset($mw);
        return true;
    }

    /**
     * Removes a registered plugin, detaches its middlewares, and invokes its teardown callback if present.
     */
    public function unplug(string $name): bool
    {
        if (!isset($this->plugins[$name])) return false;
        $entry = $this->plugins[$name];
        unset($this->plugins[$name]);
        $this->middlewares = array_values(array_filter($this->middlewares, static fn ($mw) => $mw['plugin'] !== $name));
        if (is_callable($entry['teardown'])) {
            ($entry['teardown'])($this);
        }
        return true;
    }

    /** Registers a GET route handler for the given path pattern. */
    public function get(string $pattern, callable $handler): self { $this->router->add('GET', $pattern, $handler); return $this; }
    /** Registers a POST route handler for the given path pattern. */
    public function post(string $pattern, callable $handler): self { $this->router->add('POST', $pattern, $handler); return $this; }
    /** Registers a PUT route handler for the given path pattern. */
    public function put(string $pattern, callable $handler): self { $this->router->add('PUT', $pattern, $handler); return $this; }
    /** Registers a PATCH route handler for the given path pattern. */
    public function patch(string $pattern, callable $handler): self { $this->router->add('PATCH', $pattern, $handler); return $this; }
    /** Registers a DELETE route handler for the given path pattern. */
    public function delete(string $pattern, callable $handler): self { $this->router->add('DELETE', $pattern, $handler); return $this; }

    /**
     * Registers a Zero-API RPC action with an optional input validation schema.
     */
    public function action(string $name, ?Schema $schema, callable $handler): self
    {
        $this->actions[$name] = ['schema' => $schema, 'handler' => $handler];
        return $this;
    }

    /**
     * Exposes registered RPC actions via `GET /__djong/llms.txt` and JSON-RPC 2.0 `POST /__djong/mcp`.
     */
    public function enableMcp(): self
    {
        $this->get('/__djong/llms.txt', function (Context $ctx): void {
            $lines = ["# {$this->name}", '', '## RPC Actions'];
            foreach ($this->actions as $name => $entry) {
                $desc = $entry['schema']?->description ?: 'Registered RPC action';
                $lines[] = "- `{$name}`: {$desc}";
            }
            $ctx->text(implode("\n", $lines) . "\n");
        });

        $this->post('/__djong/mcp', function (Context $ctx): void {
            $payload = is_array($ctx->body) ? $ctx->body : [];
            $id = $payload['id'] ?? null;
            $method = (string) ($payload['method'] ?? '');
            $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

            if ($method === 'tools/list') {
                $tools = [];
                foreach ($this->actions as $name => $entry) {
                    $tools[] = [
                        'name' => $name,
                        'description' => $entry['schema']?->description ?: "Invoke {$name}",
                        'inputSchema' => $entry['schema']?->toJsonSchema() ?? ['type' => 'object'],
                    ];
                }
                $ctx->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => $tools]]);
                return;
            }

            if ($method === 'tools/call') {
                $toolName = (string) ($params['name'] ?? '');
                $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
                if (!isset($this->actions[$toolName])) {
                    $ctx->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => "Unknown tool: {$toolName}"]], 404);
                    return;
                }
                try {
                    $entry = $this->actions[$toolName];
                    $parsed = $entry['schema'] ? $entry['schema']->parse($args) : $args;
                    $res = ($entry['handler'])($parsed, $ctx);
                    $ctx->json([
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'result' => [
                            'content' => [['type' => 'text', 'text' => (string) json_encode($res)]],
                            'structuredContent' => $res,
                        ],
                    ]);
                } catch (Throwable $e) {
                    $ctx->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32000, 'message' => $e->getMessage()]], 400);
                }
                return;
            }

            $ctx->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'Method not found']], 404);
        });

        return $this;
    }

    /**
     * Transport-agnostic request processor usable by PHP-FPM, built-in server, and unit tests.
     * @param array<string, string> $headers
     */
    public function handle(string $method, string $rawPath, array $headers = [], string $rawBody = '', string $clientIp = '127.0.0.1'): Context
    {
        $ctx = new Context($this, $method, $rawPath, $headers, $rawBody, $clientIp);

        if (strlen($rawBody) > $this->maxBodyBytes) {
            $ctx->json(['ok' => false, 'error' => 'Payload too large'], 413);
            return $ctx;
        }

        if ($rawBody !== '' && str_contains($ctx->headers['content-type'] ?? '', 'application/json')) {
            $decoded = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $ctx->json(['ok' => false, 'error' => 'Invalid JSON body'], 400);
                return $ctx;
            }
            $ctx->body = $decoded;
        }

        $chain = array_values(array_map(
            static fn ($mw) => $mw['fn'],
            array_filter($this->middlewares, static fn ($mw) => $mw['enabled'])
        ));

        $terminal = function () use ($ctx): void {
            if ($ctx->method === 'GET' && $ctx->path === '/__djong/health') {
                $ctx->json([
                    'ok' => true,
                    'name' => $this->name,
                    'uptime_seconds' => round(microtime(true) - $this->startedAt, 2),
                    'routes' => count($this->router->routes),
                    'actions' => array_keys($this->actions),
                ]);
                return;
            }

            if ($ctx->method === 'GET' && $ctx->path === '/__djong/client.js') {
                $ctx->status = 200;
                $ctx->resHeaders['content-type'] = 'application/javascript; charset=utf-8';
                $ctx->resHeaders['cache-control'] = 'public, max-age=3600';
                $ctx->resBody = self::clientMicroJs();
                $ctx->sent = true;
                return;
            }

            if ($ctx->method === 'GET' && $ctx->path === '/__djong/live') {
                $channel = $ctx->query['channel'] ?? 'default';
                $lastEventId = (int) ($ctx->headers['last-event-id'] ?? $ctx->query['lastEventId'] ?? 0);
                $ctx->status = 200;
                $ctx->resHeaders['content-type'] = 'text/event-stream; charset=utf-8';
                $ctx->resHeaders['cache-control'] = 'no-cache, no-transform';
                $ctx->resHeaders['connection'] = 'keep-alive';
                $ctx->resHeaders['x-accel-buffering'] = 'no';
                $ctx->resBody = $this->live()->renderStream($channel, $lastEventId);
                $ctx->sent = true;
                return;
            }

            if ($ctx->method === 'GET' && $ctx->path === '/__djong/studio') {
                $env = strtolower((string) (Env::get('DJONG_ENV') ?? ''));
                if ($env === 'production') {
                    $ctx->json(['ok' => false, 'error' => 'Not found'], 404);
                    return;
                }
                $ctx->html($this->renderStudioHtml());
                return;
            }

            if ($ctx->method === 'POST' && str_starts_with($ctx->path, '/__djong/rpc/')) {
                $actionName = substr($ctx->path, strlen('/__djong/rpc/'));
                if (!isset($this->actions[$actionName])) {
                    $ctx->json(['ok' => false, 'error' => "Unknown action: {$actionName}"], 404);
                    return;
                }
                try {
                    $entry = $this->actions[$actionName];
                    $parsed = $entry['schema'] ? $entry['schema']->parse($ctx->body ?? []) : ($ctx->body ?? []);
                    $result = ($entry['handler'])($parsed, $ctx);
                    $ctx->json(['ok' => true, 'data' => $result]);
                } catch (SchemaException $e) {
                    $ctx->json(['ok' => false, 'errors' => $e->errors], 400);
                }
                return;
            }

            $matched = $this->router->match($ctx->method, $ctx->path);
            if ($matched === null) {
                if (!$ctx->sent) {
                    $ctx->json(['ok' => false, 'error' => 'Not found'], 404);
                }
                return;
            }
            $ctx->params = $matched['params'];
            ($matched['handler'])($ctx);
        };

        $dispatch = null;
        $dispatch = static function (int $idx) use (&$dispatch, $chain, $ctx, $terminal): void {
            if ($idx < count($chain)) {
                ($chain[$idx])($ctx, static fn () => $dispatch($idx + 1));
            } else {
                $terminal();
            }
        };

        try {
            $dispatch(0);
        } catch (Throwable) {
            $ctx->json(['ok' => false, 'error' => 'Internal server error'], 500);
        }

        // Strip any response headers containing CR, LF, or NUL bytes (CRLF injection guard).
        $safeHeaders = [];
        foreach ($ctx->resHeaders as $k => $v) {
            if (preg_match('/[\r\n\0]/', (string) $k) === 1 || preg_match('/[\r\n\0]/', (string) $v) === 1) {
                continue;
            }
            $safeHeaders[$k] = $v;
        }
        $ctx->resHeaders = $safeHeaders;

        return $ctx;
    }

    /** Dispatches the current PHP SAPI request (`$_SERVER`, `php://input`) and emits the HTTP response. */
    public function run(): void
    {
        // CLI introspection (`djongphp routes`) loads the entry file without serving.
        if (defined('DJONG_CLI_INSPECT')) {
            $GLOBALS['__djong_app'] = $this;
            return;
        }
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        $ctx = $this->handle(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            $headers,
            (string) file_get_contents('php://input'),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1')
        );
        http_response_code($ctx->status);
        foreach ($ctx->resHeaders as $k => $v) {
            header("{$k}: {$v}");
        }
        echo $ctx->resBody;
    }

    /**
     * Returns the lightweight zero-dependency reactive signals & RPC micro-client served at `/__djong/client.js`.
     */
    private static function clientMicroJs(): string
    {
        return <<<'JS'
(function (root) {
  'use strict';
  var activeEffect = null;

  function signal(initialValue) {
    var value = initialValue;
    var subs = new Set();
    return {
      get value() {
        if (activeEffect) {
          subs.add(activeEffect);
        }
        return value;
      },
      set value(next) {
        if (Object.is(value, next)) return;
        value = next;
        Array.from(subs).forEach(function (fn) { fn(); });
      },
      peek: function () { return value; },
      subscribe: function (fn) {
        subs.add(fn);
        return function () { subs.delete(fn); };
      }
    };
  }

  function effect(fn) {
    var disposed = false;
    function run() {
      if (disposed) return;
      var prev = activeEffect;
      activeEffect = run;
      try {
        fn();
      } finally {
        activeEffect = prev;
      }
    }
    run();
    return function dispose() { disposed = true; };
  }

  function computed(fn) {
    var out = signal(undefined);
    effect(function () { out.value = fn(); });
    return {
      get value() { return out.value; },
      peek: function () { return out.peek(); },
      subscribe: function (listener) { return out.subscribe(listener); }
    };
  }

  async function call(action, input) {
    var res = await fetch('/__djong/rpc/' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(input === undefined ? {} : input)
    });
    var json = await res.json();
    if (!res.ok || !json || json.ok !== true) {
      var msg = (json && (json.error || (json.errors ? JSON.stringify(json.errors) : ''))) || ('RPC error: ' + res.status);
      throw new Error(msg);
    }
    return json.data;
  }

  var api = { signal: signal, computed: computed, effect: effect, call: call };
  root.Djong = api;
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  }
})(typeof globalThis !== 'undefined' ? globalThis : this);
JS . "\n";
    }

    /**
     * Renders the self-contained dark Visual Studio HTML dashboard served at `GET /__djong/studio`.
     */
    private function renderStudioHtml(): string
    {
        $name = Security::escapeHtml($this->name);
        $uptime = sprintf('%.2f', microtime(true) - $this->startedAt);
        $phpVersion = Security::escapeHtml(PHP_VERSION);
        $routeCount = count($this->router->routes);
        $actionCount = count($this->actions);
        $pluginCount = count($this->plugins);

        $routeRows = '';
        foreach ($this->router->routes as $route) {
            $m = Security::escapeHtml($route['method']);
            $p = Security::escapeHtml($route['pattern']);
            $routeRows .= "<tr><td><span class=\"badge\">{$m}</span></td><td><code>{$p}</code></td></tr>";
        }
        if ($routeRows === '') {
            $routeRows = '<tr><td colspan="2" class="muted">No custom routes registered.</td></tr>';
        }

        $actionRows = '';
        foreach ($this->actions as $actionName => $entry) {
            $aName = Security::escapeHtml($actionName);
            $aDesc = Security::escapeHtml($entry['schema']?->description ?: 'Registered RPC action');
            $actionRows .= "<tr><td><code>{$aName}</code></td><td>{$aDesc}</td>"
                . "<td><button type=\"button\" class=\"btn\" data-rpc=\"{$aName}\">Invoke</button></td></tr>";
        }
        if ($actionRows === '') {
            $actionRows = '<tr><td colspan="3" class="muted">No RPC actions registered.</td></tr>';
        }

        $pluginRows = '';
        foreach ($this->plugins as $plugin) {
            $pName = Security::escapeHtml($plugin['name']);
            $pVer = Security::escapeHtml($plugin['version']);
            $statusLabel = $plugin['enabled'] ? 'enabled' : 'disabled';
            $statusClass = $plugin['enabled'] ? 'badge ok' : 'badge off';
            $pluginRows .= "<tr><td><code>{$pName}</code></td><td>{$pVer}</td><td><span class=\"{$statusClass}\">{$statusLabel}</span></td></tr>";
        }
        if ($pluginRows === '') {
            $pluginRows = '<tr><td colspan="3" class="muted">No plugins registered.</td></tr>';
        }

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>{$name} - DjongPHP Studio</title>
  <style>
    :root{--bg:#0b1120;--panel:#0f172a;--border:#1e293b;--text:#e2e8f0;--muted:#94a3b8;--accent:#a78bfa;--ok:#34d399;--off:#f87171}
    *{box-sizing:border-box}
    body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.5}
    header{display:flex;justify-content:space-between;align-items:center;padding:18px 28px;background:var(--panel);border-bottom:1px solid var(--border)}
    header h1{margin:0;font-size:1.25rem}
    .links{display:flex;gap:14px;font-size:0.88rem}
    a{color:var(--accent);text-decoration:none}
    a:hover{text-decoration:underline}
    main{max-width:1120px;margin:0 auto;padding:24px 28px;display:grid;gap:20px}
    .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px}
    .card{background:var(--panel);border:1px solid var(--border);border-radius:10px;padding:16px 18px}
    .card h2{margin:0 0 12px;font-size:1rem;color:var(--accent)}
    .stat-label{font-size:0.78rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.04em}
    .stat-value{font-size:1.45rem;font-weight:700;margin-top:4px}
    .stat-value.ok{color:var(--ok)}
    table{width:100%;border-collapse:collapse;font-size:0.9rem}
    th,td{padding:9px 10px;border-bottom:1px solid var(--border);text-align:left}
    th{color:var(--muted);font-weight:600}
    code{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:0.86rem}
    .badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:0.76rem;font-weight:600;background:#1e293b;color:var(--accent)}
    .badge.ok{color:var(--ok)}
    .badge.off{color:var(--off)}
    .muted{color:var(--muted)}
    .btn{background:#1e293b;color:var(--text);border:1px solid var(--border);border-radius:6px;padding:4px 10px;cursor:pointer;font-size:0.82rem}
    .btn:hover{border-color:var(--accent);color:var(--accent)}
    pre{margin:12px 0 0;padding:12px;background:#090f1d;border:1px solid var(--border);border-radius:8px;overflow-x:auto;font-size:0.84rem}
  </style>
</head>
<body>
  <header>
    <h1>DjongPHP Studio &mdash; {$name}</h1>
    <nav class="links">
      <a href="/__djong/health">Health JSON</a>
      <a href="/__djong/client.js">client.js</a>
      <a href="/__djong/live">Live SSE</a>
    </nav>
  </header>
  <main>
    <section class="stats">
      <div class="card"><div class="stat-label">Health</div><div class="stat-value ok">OK</div></div>
      <div class="card"><div class="stat-label">Uptime</div><div class="stat-value">{$uptime}s</div></div>
      <div class="card"><div class="stat-label">Routes</div><div class="stat-value">{$routeCount}</div></div>
      <div class="card"><div class="stat-label">RPC Actions</div><div class="stat-value">{$actionCount}</div></div>
      <div class="card"><div class="stat-label">Plugins</div><div class="stat-value">{$pluginCount}</div></div>
      <div class="card"><div class="stat-label">PHP Runtime</div><div class="stat-value">{$phpVersion}</div></div>
    </section>

    <section class="card">
      <h2>Routes</h2>
      <table><thead><tr><th>Method</th><th>Pattern</th></tr></thead><tbody>{$routeRows}</tbody></table>
    </section>

    <section class="card">
      <h2>Zero-API RPC Actions</h2>
      <table><thead><tr><th>Action</th><th>Description</th><th>Test</th></tr></thead><tbody>{$actionRows}</tbody></table>
      <pre id="rpc-output">Click "Invoke" on any RPC action to test with an empty JSON payload ({}).</pre>
    </section>

    <section class="card">
      <h2>Plugins</h2>
      <table><thead><tr><th>Name</th><th>Version</th><th>Status</th></tr></thead><tbody>{$pluginRows}</tbody></table>
    </section>
  </main>
  <script src="/__djong/client.js"></script>
  <script>
    document.querySelectorAll('[data-rpc]').forEach(function (btn) {
      btn.addEventListener('click', async function () {
        var name = btn.getAttribute('data-rpc');
        var out = document.getElementById('rpc-output');
        out.textContent = 'Calling ' + name + '...';
        try {
          var data = await window.Djong.call(name, {});
          out.textContent = JSON.stringify({ ok: true, action: name, data: data }, null, 2);
        } catch (err) {
          out.textContent = JSON.stringify({ ok: false, action: name, error: String(err.message || err) }, null, 2);
        }
      });
    });
  </script>
</body>
</html>
HTML;
    }
}
