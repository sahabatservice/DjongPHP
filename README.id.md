<p align="right"><a href="./README.md">English</a> | <strong>Bahasa Indonesia</strong></p>

<div align="center">

<img src="./assets/djongphp-logo.svg" alt="Logo DjongPHP" width="280" />

# DjongPHP

**Framework PHP full-stack zero-dependency dan batteries-included dengan autoloader PSR-4 bawaan.**

[![Packagist](https://img.shields.io/packagist/v/sahabatservice/djongphp?style=flat-square&color=F28D1A)](https://packagist.org/packages/sahabatservice/djongphp)
[![DjongPHP CI](https://github.com/sahabatservice/DjongPHP/actions/workflows/ci.yml/badge.svg)](https://github.com/sahabatservice/DjongPHP/actions/workflows/ci.yml)
[![Dokumentasi DjongPHP](https://github.com/sahabatservice/DjongPHP/actions/workflows/pages.yml/badge.svg)](https://sahabatservice.github.io/DjongPHP/id/)
[![Dependencies: 0](https://img.shields.io/badge/Dependencies-0-16a34a)](./composer.json)
[![PHP >= 8.1](https://img.shields.io/badge/PHP-%3E%3D8.1-777bb4)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-0284c7)](./LICENSE)

[Packagist](https://packagist.org/packages/sahabatservice/djongphp) &middot;
[Docs](https://sahabatservice.github.io/DjongPHP/id/) &middot;
[Playground](https://sahabatservice.github.io/DjongPHP/playground.html) &middot;
[Examples](./examples/) &middot;
[Djong Ecosystem Portal](https://sahabatservice.github.io/)

</div>

---

## Ringkasan & Filosofi

`DjongPHP` menggabungkan autoloader PSR-4 bawaan, pipeline middleware berlapis, segment dan file-based routing, Zero-API RPC dengan validator skema, migrasi SQLite native, primitif realtime SSE dan WebSocket, autentikasi, telemetri, dan dukungan MCP ke dalam satu framework berbasis **PHP >= 8.1** dengan **0 dependency Composer** dan tanpa direktori `vendor/`.

Mengambil inspirasi dari kapal samudra [*Djong*](https://id.wikipedia.org/wiki/Djong_(kapal)) Nusantara—yang dibangun dengan lambung berlapis dan pasak kayu tanpa paku besi—`DjongPHP` menghilangkan beban paket pihak ketiga, menyertakan guard keamanan berlapis secara bawaan, dan berjalan mulus di shared hosting, PHP-FPM, VPS, maupun FrankenPHP melalui inti `$app->handle()` yang transport-agnostik.

---

## Mulai Cepat

```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};
use DjongPHP\Batteries\Security;

$app = new App(name: 'DjongPHP API');
$app->use(Security::secureHeaders(['csp' => true, 'hsts' => true]));
$app->enableMcp();

$app->get('/', fn (Context $ctx) => $ctx->json(['ok' => true, 'message' => 'Halo dari DjongPHP']));
$app->action('users.greet', Schema::object(['name' => Schema::string()->min(2)]), fn (array $in) => [
    'greeting' => "Halo, {$in['name']}!",
]);

$app->run();
```

Jalankan test suite bawaan atau server contoh:

```bash
php tests/run.php
php bin/djongphp dev 8080 examples
```

---

## Kapabilitas Bawaan

| Domain | Kapabilitas | API / Endpoint Utama |
| --- | --- | --- |
| **Core & Routing** | Autoloader PSR-4 bawaan, segment router (`:id`, `*`), file-based routing, pipeline middleware, Zero-API RPC, validator skema, siklus hidup plugin plug/unplug, `handle()` transport-agnostik | `App`, `Context`, `Schema`, `loadRoutes()`, `action()`, `plugin()`, `useDefaults()` |
| **UI & SSR** | Escaping HTML anti-XSS, helper halaman SSR, micro-client reaktif ringan untuk browser | `$ctx->page()`, `Security::escapeHtml()`, `/__djong/client.js` |
| **Keamanan** | Guard SSRF URL, CSP Nonce per-request, HSTS, `password_hash` + token HMAC-SHA256 dengan pencabutan `jti`, lockout brute-force login, redaksi secret, CSRF, rate limit, RBAC, TOTP 2FA | `Security::isSafeExternalUrl()`, `Security::secureHeaders()`, `Security::redactSecrets()`, `Auth`, `Rbac`, `Totp` |
| **Realtime** | Hub Server-Sent Events (SSE) dengan replay (`Last-Event-ID`), handshake dan encoder/decoder frame WebSocket RFC 6455 | `LiveHub`, `/__djong/live`, `WebSocket` |
| **AI & MCP** | Server MCP JSON-RPC 2.0 bawaan yang mengekspos RPC action tervalidasi (`tools/list`, `tools/call`) dan manifes LLM | `$app->enableMcp()`, `/__djong/mcp`, `/__djong/llms.txt` |
| **Data & Backend** | DB JSON tertanam, PDO SQLite + migrasi, cache TTL, job antrean, i18n, event, webhook HMAC, server file statis dengan guard path-traversal, loader `.env` | `JsonDb`, `SQLite`, `Cache`, `Jobs`, `I18n`, `Events`, `Webhooks`, `StaticFiles`, `Env` |
| **Telemetri & Prometheus** | Middleware pelacakan request/error/latensi HTTP dan renderer eksposisi teks Prometheus | `Telemetry`, `/__djong/metrics` |
| **Resiliensi** | Mesin status circuit breaker `CLOSED` / `OPEN` / `HALF_OPEN` | `CircuitBreaker` |
| **Studio UI & DX** | Dashboard Studio bawaan, probe kesehatan, scaffolding & generator CLI (`make:*`), test runner zero-dependency | `/__djong/studio`, `/__djong/health`, `bin/djongphp`, `tests/run.php` |

---

## Instalasi (Windows / macOS / Linux)

Membutuhkan **PHP >= 8.1** (dengan ekstensi standar `json` dan opsional `pdo_sqlite`) serta **0 dependency runtime eksternal**.

### Package Manager (Packagist / Composer)

Pasang langsung dari [Packagist](https://packagist.org/packages/sahabatservice/djongphp) atau buat proyek baru dengan `create-djong`:

```bash
composer require sahabatservice/djongphp
```

```bash
npx create-djong my-app --lang php
```

### Dari Source (Tanpa Composer)

#### Windows (PowerShell)

```powershell
winget install PHP.PHP.8.3
git clone https://github.com/sahabatservice/DjongPHP.git
cd DjongPHP
php bin/djongphp doctor
php tests/run.php
```

#### macOS (Homebrew)

```bash
brew install php
git clone https://github.com/sahabatservice/DjongPHP.git
cd DjongPHP
php bin/djongphp doctor
php tests/run.php
```

#### Linux (Ubuntu / Debian)

```bash
sudo apt-get update && sudo apt-get install -y php-cli php-sqlite3 git
git clone https://github.com/sahabatservice/DjongPHP.git
cd DjongPHP
php bin/djongphp doctor
php tests/run.php
```

---

## Dokumentasi & Contoh

- **Situs Dokumentasi:** [sahabatservice.github.io/DjongPHP/id/](https://sahabatservice.github.io/DjongPHP/id/)
- **Playground Interaktif:** [sahabatservice.github.io/DjongPHP/playground.html](https://sahabatservice.github.io/DjongPHP/playground.html)
- **Contoh Aplikasi:** [examples/index.php](./examples/index.php) (`php bin/djongphp dev 8080 examples`)

| Panduan | Deskripsi |
| --- | --- |
| [Memulai DjongPHP](./docs/id/getting-started.md) | Persyaratan, mulai cepat, perintah CLI, dan instalasi lintas OS |
| [Routing & Zero-API RPC](./docs/id/routing-and-rpc.md) | Segment router, file-based routing, middleware, `action()`, dan `Schema` |
| [UI, SSR & Offline](./docs/id/ui-and-offline.md) | `$ctx->page()`, escaping XSS, dan `/__djong/client.js` |
| [Baterai Backend](./docs/id/batteries-backend.md) | SQLite, Auth, RBAC, TOTP, LiveHub, Jobs, Cache, i18n, dan Webhooks |
| [Keamanan & Keberlanjutan](./docs/id/security-and-longevity.md) | SSRF, CSP Nonce, HSTS, pencabutan token, lockout brute-force, dan redaksi secret |
| [Plugin & Ekstensi](./docs/id/plugins-and-extending.md) | Siklus hidup plugin (`plugin()`, `unplug()`, `useDefaults()`) |
| [Referensi API](./docs/id/api-reference.md) | Signature lengkap modul core dan batteries |
| [Deployment](./docs/id/deployment.md) | Shared hosting, PHP-FPM, FrankenPHP, Docker, dan probe kesehatan |
| [Panduan Migrasi](./docs/id/migration-guides.md) | Migrasi dari Laravel, Symfony, dan Slim |
| [Arsitektur](./docs/id/architecture.md) | `handle()` transport-agnostik, pipeline middleware, dan autoloader PSR-4 |

---

## Ekosistem Djong

Seluruh proyek di Ekosistem Djong dibangun tanpa dependency eksternal dengan model arsitektur yang konsisten. Lihat matriks lengkap dan benchmark lintas bahasa di [Djong Ecosystem Portal](https://sahabatservice.github.io/).

| Proyek | Runtime / Target | External Deps | Tautan |
| --- | --- | --- | --- |
| **DjongJS** | Node.js >= 22 | `0` | [Docs](https://sahabatservice.github.io/DjongJS/id/) · [Playground](https://sahabatservice.github.io/DjongJS/playground.html) · [Source](https://github.com/sahabatservice/DjongJS) |
| **DjongPY** | Python >= 3.11 (ASGI 3.0) | `0` | [Docs](https://sahabatservice.github.io/DjongPY/id/) · [Playground](https://sahabatservice.github.io/DjongPY/playground.html) · [Source](https://github.com/sahabatservice/DjongPY) |
| **DjongPHP** *(repo ini)* | PHP >= 8.1 (PSR-4) | `0` | [Docs](https://sahabatservice.github.io/DjongPHP/id/) · [Playground](https://sahabatservice.github.io/DjongPHP/playground.html) · [Source](https://github.com/sahabatservice/DjongPHP) |
| **DjongNET** | .NET 9 (Pure BCL) | `0` | [Docs](https://sahabatservice.github.io/DjongNET/id/) · [Playground](https://sahabatservice.github.io/DjongNET/playground.html) · [Source](https://github.com/sahabatservice/DjongNET) |
| **DjongGO** | Go >= 1.23 (`http.Handler`) | `0` | [Docs](https://sahabatservice.github.io/DjongGO/id/) · [Playground](https://sahabatservice.github.io/DjongGO/playground.html) · [Source](https://github.com/sahabatservice/DjongGO) |
| **DjongRS** | Rust 2021 (Pure `std`) | `0` | [Docs](https://sahabatservice.github.io/DjongRS/id/) · [Playground](https://sahabatservice.github.io/DjongRS/playground.html) · [Source](https://github.com/sahabatservice/DjongRS) |
| **DjongLang** | Bahasa `.djong` (JS/Py/C11) | `0` | [Docs](https://sahabatservice.github.io/DjongLang/id/) · [Playground](https://sahabatservice.github.io/DjongLang/playground.html) · [Source](https://github.com/sahabatservice/DjongLang) |

---

## Lisensi

Dirilis di bawah [Lisensi MIT](./LICENSE).
