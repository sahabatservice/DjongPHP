**Bahasa:** [English](../routing-and-rpc.md) | **Bahasa Indonesia**

# Routing dan Zero-API RPC

DjongPHP mendukung routing HTTP imperatif, routing berbasis file sesuai konvensi direktori, serta aksi Zero-API RPC yang tervalidasi skema.

## Routing HTTP Imperatif

Daftarkan handler dengan `$app->get()`, `post()`, `put()`, `patch()`, dan `delete()`. Pola route mendukung segmen statis, parameter dinamis `:param`, dan wildcard catch-all `*`.

```php
use DjongPHP\Core\Context;

$app->get('/users/:id', static function (Context $ctx): void {
    $ctx->json([
        'id' => $ctx->params['id'],
        'tab' => $ctx->query['tab'] ?? 'profile',
    ]);
});

$app->get('/files/*', static function (Context $ctx): void {
    $ctx->text('Path diminta: ' . $ctx->params['*']);
});
```

## Routing Berbasis File

Panggil `$app->loadRoutes(__DIR__ . '/routes')` (atau alias `$app->fileRoutes(...)`) untuk memuat seluruh file `.php` di dalam direktori secara otomatis.

| Path File | Pola Terdaftar | Keterangan |
| --- | --- | --- |
| `routes/index.php` | `/` | Indeks direktori |
| `routes/users/index.php` | `/users` | Route direktori statis |
| `routes/users/[id].php` | `/users/:id` | Parameter dinamis `$ctx->params['id']` |
| `routes/docs/[...slug].php` | `/docs/*` | Catch-all tersedia di `$ctx->params['slug']` dan `$ctx->params['*']` |

Prioritas pencocokan bersifat deterministik: segmen statis menang atas segmen dinamis, dan segmen dinamis menang atas catch-all.

Setiap file route mengembalikan satu callable (menjawab semua metode) atau peta metode HTTP:

```php
<?php
declare(strict_types=1);

use DjongPHP\Core\Context;

return [
    'GET' => static fn (Context $ctx) => $ctx->json(['id' => $ctx->params['id']]),
    'DELETE' => static fn (Context $ctx) => $ctx->json(['deleted' => $ctx->params['id']]),
];
```

## Zero-API RPC dan Validasi Skema

Definisikan aksi RPC tervalidasi dengan `$app->action(name, schema, handler)`. Setiap aksi otomatis tersedia di `POST /__djong/rpc/<name>` lengkap dengan parsing JSON dan validasi input.

```php
use DjongPHP\Core\Schema;

$createTodo = Schema::object([
    'title' => Schema::string()->min(1)->max(120),
    'priority' => Schema::enum(['low', 'medium', 'high'])->default('medium'),
    'done' => Schema::boolean()->default(false),
])->describe('Buat item todo baru');

$app->action('todos.create', $createTodo, static function (array $in, Context $ctx): array {
    return $ctx->app->sql()->insert('todos', [
        'title' => $in['title'],
        'priority' => $in['priority'],
        'done' => $in['done'] ? 1 : 0,
    ]);
});
```

Permintaan valid mengembalikan `200 OK` dengan `{"ok":true,"data":...}`. Input yang tidak valid mengembalikan `400 Bad Request` dengan `{"ok":false,"errors":[{"path":"title","message":"Field is required"}]}`.

## Endpoint Bawaan

| Endpoint | Metode | Fungsi |
| --- | --- | --- |
| `/__djong/health` | `GET` | Uptime, jumlah route, dan daftar aksi RPC |
| `/__djong/rpc/<action>` | `POST` | Menjalankan aksi RPC tervalidasi |
| `/__djong/llms.txt` | `GET` | Katalog aksi untuk manusia dan agen AI (saat `enableMcp()` aktif) |
| `/__djong/mcp` | `POST` | Endpoint MCP JSON-RPC 2.0 (`tools/list`, `tools/call`) |

## Inspeksi Route dari CLI

```bash
php bin/djongphp routes examples/index.php
```
