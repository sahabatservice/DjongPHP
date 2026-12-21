**Languages:** **English** | [Bahasa Indonesia](./id/batteries-backend.md)

# Backend Batteries

DjongPHP includes 15 zero-dependency batteries under `DjongPHP\Batteries`, most accessible lazily through `$app`.

## Overview

| Battery | Accessor / Entry | Purpose |
| --- | --- | --- |
| `SQLite` | `$app->sql()` | PDO SQLite with WAL mode, foreign keys, idempotent migrations, safe `insert()` |
| `Auth` | `$app->auth()` | `password_hash` / `password_verify`, HMAC-SHA256 tokens, Bearer middleware |
| `Rbac` | `$app->rbac()` | Role-to-permission policies with `*` and `resource:*` wildcards + `require()` middleware |
| `Totp` | `Totp::*` | RFC 6238 TOTP codes, drift verification, base32, `otpauth://` URIs |
| `Cache` | `$app->cache()` | In-memory TTL cache with `getOrSet()`, `has()`, `delete()`, `clear()`, `size()` |
| `Jobs` | `$app->queue()` | Priority job queue with retries, completion log, and Dead-Letter Queue (DLQ) |
| `I18n` | `$app->i18n()` | Multi-locale catalogs, `{var}` interpolation, `Accept-Language` resolution |
| `Events` | `$app->events()` | Synchronous pub/sub bus with `*` (single segment) and `**` (multi-segment) wildcards |
| `Env` | `Env::load()` | Minimal `.env` parser and loader (`export`, quotes, inline comments) |
| `Cors` | `Cors::middleware()` | Origin allow-list, preflight `OPTIONS`, credentials + `Vary: Origin` |
| `Logger` | `Logger::middleware()` | Structured plain-text or JSON-lines request logging |
| `Security` | `Security::*` | Secure headers, CSRF origin check, rate limiter, HTML escaping, CSV & NDJSON export |
| `Plugins` | `$app->useDefaults()` | Built-in `djong:security`, `djong:rate-limit`, `djong:cors`, `djong:logger` plugins |
| `FileRouter` | `$app->loadRoutes()` | Convention-based directory route loader |
| `StaticFiles` | `$app->static()` | Hardened static file middleware |

## SQLite and Migrations

```php
$sql = $app->sql();
$sql->migrate([
    ['id' => '001_todos', 'sql' => 'CREATE TABLE todos (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, done INTEGER DEFAULT 0);'],
]);
$row = $sql->insert('todos', ['title' => 'Ship DjongPHP', 'done' => 0]);
$all = $sql->query('SELECT * FROM todos WHERE done = ?', [0]);
```

## Cache

```php
$cache = $app->cache();
$stats = $cache->getOrSet('dashboard:stats', static fn () => ['users' => 42], ttl: 30.0);
```

## Background Jobs with Retries and DLQ

```php
$queue = $app->queue();
$queue->register('email.send', static function (array $payload): string {
    return 'sent:' . $payload['to'];
});
$queue->enqueue('email.send', ['to' => 'dev@example.com'], priority: 10, maxRetries: 2);
$summary = $queue->processAll(); // ['processed' => 1, 'failed' => 0, 'dlq' => 0]
```

## Internationalization (I18n)

```php
$i18n = $app->i18n();
$i18n->add('en', ['welcome' => 'Welcome, {name}!']);
$i18n->add('id', ['welcome' => 'Selamat datang, {name}!']);

$locale = $i18n->resolveLocale($ctx->query['lang'] ?? null, $ctx->headers['accept-language'] ?? null);
$message = $i18n->t('welcome', $locale, ['name' => 'Budi']);
```

## Event Bus

```php
$events = $app->events();
$unsub = $events->on('order.*', static function (mixed $payload, string $name): void {
    // Handles order.created, order.paid, etc.
});
$events->emit('order.created', ['id' => 101]);
$unsub();
```

## Environment Variables

```php
use DjongPHP\Batteries\Env;

Env::load(__DIR__ . '/.env');
$secret = Env::get('APP_SECRET', 'dev-fallback');
```
