**Bahasa:** [English](../batteries-backend.md) | **Bahasa Indonesia**

# Baterai Backend

DjongPHP menyertakan 15 baterai zero-dependency di bawah namespace `DjongPHP\Batteries`, sebagian besar tersedia secara lazy melalui `$app`.

## Ringkasan

| Baterai | Akses / Entry | Kegunaan |
| --- | --- | --- |
| `SQLite` | `$app->sql()` | PDO SQLite dengan mode WAL, foreign keys, migrasi idempoten, `insert()` aman |
| `Auth` | `$app->auth()` | `password_hash` / `password_verify`, token HMAC-SHA256, middleware Bearer |
| `Rbac` | `$app->rbac()` | Kebijakan peran-ke-izin dengan wildcard `*` dan `resource:*` + middleware `require()` |
| `Totp` | `Totp::*` | Kode TOTP RFC 6238, verifikasi drift, base32, URI `otpauth://` |
| `Cache` | `$app->cache()` | Cache TTL dalam memori dengan `getOrSet()`, `has()`, `delete()`, `clear()`, `size()` |
| `Jobs` | `$app->queue()` | Antrean job berprioritas dengan retry, log selesai, dan Dead-Letter Queue (DLQ) |
| `I18n` | `$app->i18n()` | Katalog multibahasa, interpolasi `{var}`, resolusi `Accept-Language` |
| `Events` | `$app->events()` | Event bus pub/sub sinkron dengan wildcard `*` (satu segmen) dan `**` (banyak segmen) |
| `Env` | `Env::load()` | Parser dan loader `.env` minimal (`export`, tanda kutip, komentar inline) |
| `Cors` | `Cors::middleware()` | Allow-list origin, preflight `OPTIONS`, credentials + `Vary: Origin` |
| `Logger` | `Logger::middleware()` | Logging permintaan terstruktur dalam format teks atau JSON lines |
| `Security` | `Security::*` | Header keamanan, cek CSRF origin, rate limiter, HTML escape, ekspor CSV & NDJSON |
| `Plugins` | `$app->useDefaults()` | Plugin bawaan `djong:security`, `djong:rate-limit`, `djong:cors`, `djong:logger` |
| `FileRouter` | `$app->loadRoutes()` | Pemroses route berbasis direktori |
| `StaticFiles` | `$app->static()` | Middleware file statis yang diperkeras |

## SQLite dan Migrasi

```php
$sql = $app->sql();
$sql->migrate([
    ['id' => '001_todos', 'sql' => 'CREATE TABLE todos (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, done INTEGER DEFAULT 0);'],
]);
$row = $sql->insert('todos', ['title' => 'Rilis DjongPHP', 'done' => 0]);
$all = $sql->query('SELECT * FROM todos WHERE done = ?', [0]);
```

## Cache

```php
$cache = $app->cache();
$stats = $cache->getOrSet('dashboard:stats', static fn () => ['users' => 42], ttl: 30.0);
```

## Antrean Background Jobs dengan Retry dan DLQ

```php
$queue = $app->queue();
$queue->register('email.send', static function (array $payload): string {
    return 'sent:' . $payload['to'];
});
$queue->enqueue('email.send', ['to' => 'dev@example.com'], priority: 10, maxRetries: 2);
$summary = $queue->processAll(); // ['processed' => 1, 'failed' => 0, 'dlq' => 0]
```

## Internasionalisasi (I18n)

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
    // Menangani order.created, order.paid, dll.
});
$events->emit('order.created', ['id' => 101]);
$unsub();
```

## Variabel Lingkungan (Env)

```php
use DjongPHP\Batteries\Env;

Env::load(__DIR__ . '/.env');
$secret = Env::get('APP_SECRET', 'dev-fallback');
```

## Baterai Lanjutan

### SSE Realtime (`LiveHub` + `/__djong/live`)

Hub Server-Sent Events tanpa dependensi dengan langganan kanal, riwayat replay, dan pemformatan frame SSE:

```php
use DjongPHP\Batteries\LiveHub;

$hub = new LiveHub();
$unsub = $hub->subscribe('orders', static function (string $event, mixed $data, string $frame): void {
    // Tangani frame SSE yang dipublikasikan
});
$hub->publish('orders', 'order.created', ['id' => 42]);
$unsub();
```

Aplikasi menyediakan endpoint streaming SSE di `GET /__djong/live`.

### WebSocket Native RFC 6455 (`WebSocket`)

Hitung header handshake RFC 6455 serta encode/decode frame WebSocket (text, binary, ping, pong, close):

```php
use DjongPHP\Batteries\WebSocket;

$accept = WebSocket::computeAcceptKey($clientKey);
$handshake = WebSocket::handshakeResponse($clientKey);
$frame = WebSocket::encodeFrame('hello', WebSocket::OPCODE_TEXT);
```

### Klien AI Zero-SDK (`AiClient`)

Klien chat completions OpenAI-compatible dengan proteksi SSRF (`Security::isSafeExternalUrl`) dan transport yang dapat diinjeksi:

```php
use DjongPHP\Batteries\AiClient;

$ai = new AiClient(apiKey: Env::get('OPENAI_API_KEY', ''), defaultModel: 'gpt-4o-mini');
$res = $ai->chat([['role' => 'user', 'content' => 'Halo dari DjongPHP']]);
```

### Telemetri & Prometheus (`Telemetry` + `/__djong/metrics`)

Catat jumlah permintaan HTTP, total error, dan latensi melalui middleware lalu ekspor format teks Prometheus di `GET /__djong/metrics`:

```php
use DjongPHP\Batteries\Telemetry;

$telemetry = new Telemetry();
$app->use($telemetry->middleware());
```

### Circuit Breaker (`CircuitBreaker`)

Lindungi panggilan layanan eksternal dengan state machine `CLOSED` / `OPEN` / `HALF_OPEN`:

```php
use DjongPHP\Batteries\CircuitBreaker;

$breaker = new CircuitBreaker(failureThreshold: 5, resetTimeoutSeconds: 30.0, successThreshold: 1);
$state = $breaker->state(); // 'CLOSED' | 'OPEN' | 'HALF_OPEN'
```

### Visual Studio UI (`/__djong/studio`)

Periksa route, RPC actions, plugin terpasang, dan status runtime di dashboard browser bawaan pada `GET /__djong/studio`.
