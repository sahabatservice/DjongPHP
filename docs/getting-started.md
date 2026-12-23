**Languages:** **English** | [Bahasa Indonesia](./id/getting-started.md)

# Getting Started with DjongPHP

[![Packagist](https://img.shields.io/packagist/v/sahabatservice/djongphp?style=flat-square&color=F28D1A)](https://packagist.org/packages/sahabatservice/djongphp)

`DjongPHP` is a zero-dependency, batteries-included full-stack PHP 8.1+ framework requiring **0 Composer packages**. It ships with a built-in PSR-4 autoloader, onion middleware pipeline, segment and file-based routing, Zero-API RPC with fluent schema validation, SQLite migrations, authentication, RBAC, TOTP 2FA, security middlewares, background jobs, i18n, events, plugins, and an MCP server.

## Requirements

- PHP 8.1 or newer
- Built-in `json` extension (standard in PHP)
- Optional `pdo_sqlite` extension for the `SQLite` battery

## Installation

Install `sahabatservice/djongphp` from [Packagist](https://packagist.org/packages/sahabatservice/djongphp) or scaffold a new application directly:

```bash
composer require sahabatservice/djongphp
```

```bash
npx create-djong my-app --lang php
```

## Quick Start

Create `public/index.php`:

```php
<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};

$app = new App(name: 'My DjongPHP API');
$app->useDefaults(['security' => true, 'cors' => true]);
$app->enableMcp();

$app->get('/', static fn (Context $ctx) => $ctx->json([
    'ok' => true,
    'message' => 'Hello from DjongPHP',
]));

$app->action('greet', Schema::object([
    'name' => Schema::string()->min(2),
])->describe('Greet a user by name'), static fn (array $in) => [
    'greeting' => "Hello, {$in['name']}!",
]);

$app->run();
```

Run it locally with the CLI:

```bash
php bin/djongphp dev 8080 public
```

Test the built-in health endpoint and RPC action:

```bash
curl http://127.0.0.1:8080/__djong/health
curl -X POST http://127.0.0.1:8080/__djong/rpc/greet \
  -H "Content-Type: application/json" \
  -d '{"name":"Nusantara"}'
```

## CLI Reference

| Command | Description | Example |
| --- | --- | --- |
| `php bin/djongphp create <dir>` | Scaffold a new project | `php bin/djongphp create blog` |
| `php bin/djongphp dev [port] [dir]` | Start local dev server (`DJONG_ENV=development`) | `php bin/djongphp dev 8080 public` |
| `php bin/djongphp start [port] [dir]` | Start production server (`DJONG_ENV=production`) | `php bin/djongphp start 8080 public` |
| `php bin/djongphp routes [entry]` | List registered routes, RPC actions, and plugins | `php bin/djongphp routes examples/index.php` |
| `php bin/djongphp make:route <name>` | Generate `routes/<name>.php` | `php bin/djongphp make:route users` |
| `php bin/djongphp make:model <name>` | Generate `models/<Name>Model.php` | `php bin/djongphp make:model user` |
| `php bin/djongphp make:controller <name>` | Generate `controllers/<Name>Controller.php` | `php bin/djongphp make:controller user` |
| `php bin/djongphp make:view <name>` | Generate `views/<name>.php` | `php bin/djongphp make:view dashboard` |
| `php bin/djongphp make:middleware <name>` | Generate `middlewares/<Name>Middleware.php` | `php bin/djongphp make:middleware auth` |
| `php bin/djongphp make:plugin <name>` | Generate `plugins/<Name>Plugin.php` | `php bin/djongphp make:plugin audit` |
| `php bin/djongphp make:module <name>` | Generate `modules/<name>/module.php` | `php bin/djongphp make:module billing` |
| `php bin/djongphp make:test <name>` | Generate `tests/<Name>Test.php` | `php bin/djongphp make:test user` |
| `php bin/djongphp secret [bytes]` | Generate a cryptographically secure hex secret | `php bin/djongphp secret 32` |
| `php bin/djongphp doctor` | Verify PHP version, extensions, and zero dependencies | `php bin/djongphp doctor` |
| `php bin/djongphp info` | Display runtime, OS, and available batteries | `php bin/djongphp info` |
| `php bin/djongphp test` | Run the built-in test suite | `php bin/djongphp test` |
| `php bin/djongphp build:docs` | Build static bilingual documentation site | `php bin/djongphp build:docs` |

## Next Steps

- Learn [Routing and Zero-API RPC](./routing-and-rpc.md)
- Explore [Backend Batteries](./batteries-backend.md)
- Review [Security and Longevity](./security-and-longevity.md)

---

## Installation by Operating System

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
