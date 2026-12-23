<p align="right"><strong>English</strong> | <a href="./README.id.md">Bahasa Indonesia</a></p>

<div align="center">

<img src="./assets/djongphp-logo.svg" alt="DjongPHP Logo" width="280" />

# DjongPHP

**Zero-dependency, batteries-included full-stack PHP framework with built-in PSR-4 autoloader.**

[![Packagist](https://img.shields.io/packagist/v/sahabatservice/djongphp?style=flat-square&color=F28D1A)](https://packagist.org/packages/sahabatservice/djongphp)
[![DjongPHP CI](https://github.com/sahabatservice/DjongPHP/actions/workflows/ci.yml/badge.svg)](https://github.com/sahabatservice/DjongPHP/actions/workflows/ci.yml)
[![DjongPHP Docs](https://github.com/sahabatservice/DjongPHP/actions/workflows/pages.yml/badge.svg)](https://sahabatservice.github.io/DjongPHP/)
[![Dependencies: 0](https://img.shields.io/badge/Dependencies-0-16a34a)](./composer.json)
[![PHP >= 8.1](https://img.shields.io/badge/PHP-%3E%3D8.1-777bb4)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-0284c7)](./LICENSE)

[Packagist](https://packagist.org/packages/sahabatservice/djongphp) &middot;
[Docs](https://sahabatservice.github.io/DjongPHP/) &middot;
[Playground](https://sahabatservice.github.io/DjongPHP/playground.html) &middot;
[Examples](./examples/) &middot;
[Djong Ecosystem Portal](https://sahabatservice.github.io/)

</div>

---

## Overview & Philosophy

`DjongPHP` combines a built-in PSR-4 autoloader, onion middleware pipeline, segment and file-based routing, Zero-API RPC with fluent schema validation, native SQLite migrations, realtime SSE and WebSocket primitives, authentication, telemetry, and MCP support into a single framework running on **PHP >= 8.1** with **0 Composer dependencies** and no `vendor/` directory.

Named after the Nusantara ocean-going [*Djong*](https://id.wikipedia.org/wiki/Djong_(kapal)) vessels—constructed with multi-layered wooden hulls and wooden dowels without iron nails—`DjongPHP` avoids third-party package overhead, ships with defense-in-depth security guards by default, and runs cleanly across shared hosting, PHP-FPM, VPS, and FrankenPHP via its transport-agnostic `$app->handle()` core.

---

## Quick Start

```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};
use DjongPHP\Batteries\Security;

$app = new App(name: 'DjongPHP API');
$app->use(Security::secureHeaders(['csp' => true, 'hsts' => true]));
$app->enableMcp();

$app->get('/', fn (Context $ctx) => $ctx->json(['ok' => true, 'message' => 'Hello from DjongPHP']));
$app->action('users.greet', Schema::object(['name' => Schema::string()->min(2)]), fn (array $in) => [
    'greeting' => "Hello, {$in['name']}!",
]);

$app->run();
```

Run the built-in test suite or start the example server:

```bash
php tests/run.php
php bin/djongphp dev 8080 examples
```

---

## Built-in Capabilities

| Domain | Capabilities | Primary APIs / Endpoints |
| --- | --- | --- |
| **Core & Routing** | Built-in PSR-4 autoloader, segment router (`:id`, `*`), file-based routing, onion middleware pipeline, Zero-API RPC, fluent schema validator, plug/unplug plugin lifecycle, transport-agnostic `handle()` | `App`, `Context`, `Schema`, `loadRoutes()`, `action()`, `plugin()`, `useDefaults()` |
| **UI & SSR** | XSS-safe HTML escaping, SSR page helper, lightweight reactive browser micro-client | `$ctx->page()`, `Security::escapeHtml()`, `/__djong/client.js` |
| **Security** | SSRF URL guard, per-request CSP Nonce, HSTS, `password_hash` + HMAC-SHA256 tokens with `jti` revocation, brute-force login lockout, secret redaction, CSRF, rate limit, RBAC, TOTP 2FA | `Security::isSafeExternalUrl()`, `Security::secureHeaders()`, `Security::redactSecrets()`, `Auth`, `Rbac`, `Totp` |
| **Realtime** | Server-Sent Events (SSE) channel hub with replay (`Last-Event-ID`), RFC 6455 WebSocket handshake and frame encoder/decoder | `LiveHub`, `/__djong/live`, `WebSocket` |
| **AI & MCP** | Built-in JSON-RPC 2.0 MCP server exposing validated RPC actions (`tools/list`, `tools/call`) and LLM manifest | `$app->enableMcp()`, `/__djong/mcp`, `/__djong/llms.txt` |
| **Data & Backend** | Embedded JSON DB, PDO SQLite + migrations, TTL cache, background jobs, i18n, events, HMAC webhooks, static file server with traversal guard, `.env` loader | `JsonDb`, `SQLite`, `Cache`, `Jobs`, `I18n`, `Events`, `Webhooks`, `StaticFiles`, `Env` |
| **Telemetry & Prometheus** | HTTP request/error/latency middleware and Prometheus text exposition renderer | `Telemetry`, `/__djong/metrics` |
| **Resilience** | `CLOSED` / `OPEN` / `HALF_OPEN` circuit breaker state machine | `CircuitBreaker` |
| **Studio UI & DX** | Built-in Studio dashboard, health probe, CLI scaffolding and code generators (`make:*`), zero-dependency test runner | `/__djong/studio`, `/__djong/health`, `bin/djongphp`, `tests/run.php` |

---

## Installation (Windows / macOS / Linux)

Requires **PHP >= 8.1** (with standard `json` and optional `pdo_sqlite` extensions) and **0 external runtime dependencies**.

### Package Manager (Packagist / Composer)

Install from [Packagist](https://packagist.org/packages/sahabatservice/djongphp) or scaffold a new project:

```bash
composer require sahabatservice/djongphp
```

```bash
npx create-djong my-app --lang php
```

### From Source (No Composer Required)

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

## Documentation & Examples

- **Live Documentation Site:** [sahabatservice.github.io/DjongPHP](https://sahabatservice.github.io/DjongPHP/)
- **Interactive Playground:** [sahabatservice.github.io/DjongPHP/playground.html](https://sahabatservice.github.io/DjongPHP/playground.html)
- **Example App:** [examples/index.php](./examples/index.php) (`php bin/djongphp dev 8080 examples`)

| Guide | Description |
| --- | --- |
| [Getting Started](./docs/getting-started.md) | Requirements, quick start, CLI commands, and OS installation |
| [Routing & Zero-API RPC](./docs/routing-and-rpc.md) | Segment router, file-based routing, middlewares, `action()`, and `Schema` |
| [UI, SSR & Offline](./docs/ui-and-offline.md) | `$ctx->page()`, XSS escaping, and `/__djong/client.js` |
| [Backend Batteries](./docs/batteries-backend.md) | SQLite, Auth, RBAC, TOTP, LiveHub, Jobs, Cache, i18n, and Webhooks |
| [Security & Longevity](./docs/security-and-longevity.md) | SSRF, CSP Nonce, HSTS, token revocation, brute-force lockout, and secret redaction |
| [Plugins & Extending](./docs/plugins-and-extending.md) | Plugin lifecycle (`plugin()`, `unplug()`, `useDefaults()`) |
| [API Reference](./docs/api-reference.md) | Complete signatures across core and batteries |
| [Deployment](./docs/deployment.md) | Shared hosting, PHP-FPM, FrankenPHP, Docker, and health probes |
| [Migration Guides](./docs/migration-guides.md) | Migrating from Laravel, Symfony, and Slim |
| [Architecture](./docs/architecture.md) | Transport-agnostic `handle()`, onion middleware pipeline, and PSR-4 autoloading |

---

## Djong Ecosystem

All projects in the Djong Ecosystem share zero external dependencies and a consistent architectural model. Browse the full matrix and cross-framework benchmarks at the [Djong Ecosystem Portal](https://sahabatservice.github.io/).

| Project | Runtime / Target | External Deps | Links |
| --- | --- | --- | --- |
| **DjongJS** | Node.js >= 22 | `0` | [Docs](https://sahabatservice.github.io/DjongJS/) · [Playground](https://sahabatservice.github.io/DjongJS/playground.html) · [Source](https://github.com/sahabatservice/DjongJS) |
| **DjongPY** | Python >= 3.11 (ASGI 3.0) | `0` | [Docs](https://sahabatservice.github.io/DjongPY/) · [Playground](https://sahabatservice.github.io/DjongPY/playground.html) · [Source](https://github.com/sahabatservice/DjongPY) |
| **DjongPHP** *(this repo)* | PHP >= 8.1 (PSR-4) | `0` | [Docs](https://sahabatservice.github.io/DjongPHP/) · [Playground](https://sahabatservice.github.io/DjongPHP/playground.html) · [Source](https://github.com/sahabatservice/DjongPHP) |
| **DjongNET** | .NET 9 (Pure BCL) | `0` | [Docs](https://sahabatservice.github.io/DjongNET/) · [Playground](https://sahabatservice.github.io/DjongNET/playground.html) · [Source](https://github.com/sahabatservice/DjongNET) |
| **DjongGO** | Go >= 1.23 (`http.Handler`) | `0` | [Docs](https://sahabatservice.github.io/DjongGO/) · [Playground](https://sahabatservice.github.io/DjongGO/playground.html) · [Source](https://github.com/sahabatservice/DjongGO) |
| **DjongRS** | Rust 2021 (Pure `std`) | `0` | [Docs](https://sahabatservice.github.io/DjongRS/) · [Playground](https://sahabatservice.github.io/DjongRS/playground.html) · [Source](https://github.com/sahabatservice/DjongRS) |
| **DjongLang** | `.djong` Language (JS/Py/C11) | `0` | [Docs](https://sahabatservice.github.io/DjongLang/) · [Playground](https://sahabatservice.github.io/DjongLang/playground.html) · [Source](https://github.com/sahabatservice/DjongLang) |

---

## License

Released under the [MIT License](./LICENSE).
