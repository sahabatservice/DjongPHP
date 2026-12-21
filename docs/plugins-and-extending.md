**Languages:** **English** | [Bahasa Indonesia](./id/plugins-and-extending.md)

# Plugins and Extending DjongPHP

DjongPHP uses an onion middleware pipeline and a first-class plugin lifecycle (`plugin`, `disablePlugin`, `enablePlugin`, `unplug`) with clean teardown hooks.

## Built-In Default Plugins

Install built-in plugins in one call via `$app->useDefaults()`:

| Option Key | Plugin Name | Default | Purpose |
| --- | --- | --- | --- |
| `security` | `djong:security` | Enabled | Secure headers + CSRF origin check |
| `rateLimit` | `djong:rate-limit` | Disabled | Fixed-window IP rate limiter |
| `cors` | `djong:cors` | Disabled | CORS allow-list and preflight handling |
| `logger` | `djong:logger` | Disabled | Structured request logger (plain or JSON) |

```php
$app->useDefaults([
    'security' => true,
    'rateLimit' => ['windowSeconds' => 60, 'maxRequests' => 100],
    'cors' => ['origins' => ['https://example.com']],
    'logger' => ['json' => true],
]);
```

## Writing a Custom Plugin

A plugin is a plain associative array with `name`, optional `version`, and `setup`. If `setup` returns a callable (or if `teardown` is provided), it runs automatically when `unplug()` is called.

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
            // Cleanup resources on unplug
        };
    },
];

$app->plugin($auditPlugin);
```

## Runtime Lifecycle Control

```php
$app->pluginList();                // ['custom:audit' => true]
$app->disablePlugin('custom:audit'); // Skips tagged middlewares without removing plugin
$app->enablePlugin('custom:audit');  // Re-enables tagged middlewares
$app->unplug('custom:audit');        // Removes middlewares and invokes teardown
```

## Generating Plugins and Modules via CLI

```bash
php bin/djongphp make:plugin audit
php bin/djongphp make:module billing
```

## Extending with MCP Tools

Every `$app->action()` you register inside a plugin is automatically exposed to AI agents via `/__djong/mcp` (`tools/list`, `tools/call`) and `/__djong/llms.txt` when `$app->enableMcp()` is enabled.
