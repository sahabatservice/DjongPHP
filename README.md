**Languages:** **English** | [Bahasa Indonesia](./README.id.md)

![DjongPHP Logo](./assets/djongphp-logo.svg)

# DjongPHP (v0.1.0)

**Zero-Dependency, Batteries-Included Full-Stack PHP Framework**

`DjongPHP` brings the Nusantara *Djong* philosophy to PHP 8.1+: **0 Composer dependencies**, zero `vendor/` bloat, built-in PSR-4 autoloader, Zero-API RPC + fluent schema validation, SQLite + migrations, Auth, security middlewares, pluggable plugins, and MCP server — ready for shared hosting, VPS, or FrankenPHP.

```php
<?php
require_once __DIR__ . '/src/Autoload.php';

use DjongPHP\Core\{App, Context, Schema};

$app = new App(name: 'My API');
$app->enableMcp();

$app->get('/', fn (Context $ctx) => $ctx->json(['message' => 'Hello from DjongPHP']));
$app->action('greet', Schema::object(['name' => Schema::string()->min(2)]), fn (array $in) => ['hi' => $in['name']]);

$app->run();
```

Run tests:

```bash
php tests/run.php
```

## License

MIT
