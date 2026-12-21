**Bahasa:** [English](../plugins-and-extending.md) | **Bahasa Indonesia**

# Plugin dan Ekstensi DjongPHP

DjongPHP menggunakan pipeline middleware onion dan siklus hidup plugin kelas satu (`plugin`, `disablePlugin`, `enablePlugin`, `unplug`) lengkap dengan hook `teardown`.

## Plugin Bawaan Default

Pasang plugin bawaan dalam satu pemanggilan lewat `$app->useDefaults()`:

| Kunci Opsi | Nama Plugin | Default | Kegunaan |
| --- | --- | --- | --- |
| `security` | `djong:security` | Aktif | Header keamanan + cek CSRF origin |
| `rateLimit` | `djong:rate-limit` | Nonaktif | Pembatas laju IP fixed-window |
| `cors` | `djong:cors` | Nonaktif | Allow-list CORS dan penanganan preflight |
| `logger` | `djong:logger` | Nonaktif | Logger permintaan terstruktur (teks atau JSON) |

```php
$app->useDefaults([
    'security' => true,
    'rateLimit' => ['windowSeconds' => 60, 'maxRequests' => 100],
    'cors' => ['origins' => ['https://example.com']],
    'logger' => ['json' => true],
]);
```

## Membuat Plugin Kustom

Plugin berupa array asosiatif sederhana dengan kunci `name`, `version` (opsional), dan `setup`. Jika `setup` mengembalikan callable (atau bila `teardown` disediakan), fungsi pembersihan akan dipanggil otomatis saat `unplug()`.

```php
use DjongPHP\Core\{App, Context};

$auditPlugin = [
    'name' => 'custom:audit',
    'version' => '1.0.0',
    'setup' => static function (App $app): callable {
        $app->use(static function (Context $ctx, callable $next): void {
            $ctx->resHeaders['x-audited'] = '1';
            $next();
        }, 'custom:audit');

        return static function (App $app): void {
            // Bersihkan resource saat unplug
        };
    },
];

$app->plugin($auditPlugin);
```

## Kontrol Siklus Hidup Saat Runtime

```php
$app->pluginList();                  // ['custom:audit' => true]
$app->disablePlugin('custom:audit'); // Lewati middleware terkait tanpa menghapus plugin
$app->enablePlugin('custom:audit');  // Aktifkan kembali middleware terkait
$app->unplug('custom:audit');        // Hapus middleware dan jalankan teardown
```

## Generate Plugin dan Modul lewat CLI

```bash
php bin/djongphp make:plugin audit
php bin/djongphp make:module billing
```

## Ekstensi dengan MCP Tools

Setiap `$app->action()` yang didaftarkan di dalam plugin otomatis tersedia untuk agen AI melalui `/__djong/mcp` (`tools/list`, `tools/call`) dan `/__djong/llms.txt` saat `$app->enableMcp()` diaktifkan.
