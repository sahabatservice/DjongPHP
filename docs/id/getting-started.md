**Bahasa:** [English](../getting-started.md) | **Bahasa Indonesia**

# Memulai DjongPHP

[![Packagist](https://img.shields.io/packagist/v/sahabatservice/djongphp?style=flat-square&color=F28D1A)](https://packagist.org/packages/sahabatservice/djongphp)

`DjongPHP` adalah framework PHP 8.1+ full-stack zero-dependency yang berjalan dengan **0 paket Composer**. Framework ini sudah menyertakan autoloader PSR-4 bawaan, pipeline middleware onion, routing segmen dan berbasis file, Zero-API RPC dengan validasi skema fluent, migrasi SQLite, autentikasi, RBAC, TOTP 2FA, middleware keamanan, antrean background job, i18n, event bus, plugin, dan server MCP.

## Persyaratan

- PHP 8.1 atau lebih baru
- Ekstensi `json` bawaan PHP
- Ekstensi `pdo_sqlite` (opsional, untuk baterai `SQLite`)

## Instalasi

Pasang `sahabatservice/djongphp` dari [Packagist](https://packagist.org/packages/sahabatservice/djongphp) atau buat proyek baru secara langsung:

```bash
composer require sahabatservice/djongphp
```

```bash
npx create-djong my-app --lang php
```

## Mulai Cepat

Buat file `public/index.php`:

```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};

$app = new App(name: 'API DjongPHP Saya');
$app->useDefaults(['security' => true, 'cors' => true]);
$app->enableMcp();

$app->get('/', static fn (Context $ctx) => $ctx->json([
    'ok' => true,
    'message' => 'Halo dari DjongPHP',
]));

$app->action('greet', Schema::object([
    'name' => Schema::string()->min(2),
])->describe('Sapa pengguna berdasarkan nama'), static fn (array $in) => [
    'greeting' => "Halo, {$in['name']}!",
]);

$app->run();
```

Jalankan secara lokal menggunakan CLI:

```bash
php bin/djongphp dev 8080 public
```

Uji endpoint kesehatan bawaan dan aksi RPC:

```bash
curl http://127.0.0.1:8080/__djong/health
curl -X POST http://127.0.0.1:8080/__djong/rpc/greet \
  -H "Content-Type: application/json" \
  -d '{"name":"Nusantara"}'
```

## Referensi CLI

| Perintah | Deskripsi | Contoh |
| --- | --- | --- |
| `php bin/djongphp create <dir>` | Buat kerangka project baru | `php bin/djongphp create blog` |
| `php bin/djongphp dev [port] [dir]` | Jalankan server lokal (`DJONG_ENV=development`) | `php bin/djongphp dev 8080 public` |
| `php bin/djongphp start [port] [dir]` | Jalankan server produksi (`DJONG_ENV=production`) | `php bin/djongphp start 8080 public` |
| `php bin/djongphp routes [entry]` | Tampilkan daftar route, aksi RPC, dan plugin | `php bin/djongphp routes examples/index.php` |
| `php bin/djongphp make:route <name>` | Generate `routes/<name>.php` | `php bin/djongphp make:route users` |
| `php bin/djongphp make:model <name>` | Generate `models/<Name>Model.php` | `php bin/djongphp make:model user` |
| `php bin/djongphp make:controller <name>` | Generate `controllers/<Name>Controller.php` | `php bin/djongphp make:controller user` |
| `php bin/djongphp make:view <name>` | Generate `views/<name>.php` | `php bin/djongphp make:view dashboard` |
| `php bin/djongphp make:middleware <name>` | Generate `middlewares/<Name>Middleware.php` | `php bin/djongphp make:middleware auth` |
| `php bin/djongphp make:plugin <name>` | Generate `plugins/<Name>Plugin.php` | `php bin/djongphp make:plugin audit` |
| `php bin/djongphp make:module <name>` | Generate `modules/<name>/module.php` | `php bin/djongphp make:module billing` |
| `php bin/djongphp make:test <name>` | Generate `tests/<Name>Test.php` | `php bin/djongphp make:test user` |
| `php bin/djongphp secret [bytes]` | Generate secret hex yang aman secara kriptografis | `php bin/djongphp secret 32` |
| `php bin/djongphp doctor` | Periksa versi PHP, ekstensi, dan zero dependencies | `php bin/djongphp doctor` |
| `php bin/djongphp info` | Tampilkan info runtime, OS, dan daftar baterai | `php bin/djongphp info` |
| `php bin/djongphp test` | Jalankan seluruh rangkaian test bawaan | `php bin/djongphp test` |
| `php bin/djongphp build:docs` | Bangun dokumentasi statis dwibahasa | `php bin/djongphp build:docs` |

## Langkah Selanjutnya

- Pelajari [Routing dan Zero-API RPC](./routing-and-rpc.md)
- Jelajahi [Baterai Backend](./batteries-backend.md)
- Tinjau [Keamanan dan Keberlanjutan](./security-and-longevity.md)

---

## Instalasi Berdasarkan Sistem Operasi

### Windows (PowerShell)
```powershell
winget install PHP.PHP.8.3
git clone https://github.com/sahabatservice/DjongPHP.git
cd DjongPHP
php bin/djongphp doctor
php tests/run.php
```

### macOS (Homebrew)
```bash
brew install php
git clone https://github.com/sahabatservice/DjongPHP.git
cd DjongPHP
php bin/djongphp doctor
php tests/run.php
```

### Linux (Ubuntu / Debian)
```bash
sudo apt-get update && sudo apt-get install -y php-cli php-sqlite3 git
git clone https://github.com/sahabatservice/DjongPHP.git
cd DjongPHP
php bin/djongphp doctor
php tests/run.php
```
