**Languages:** **English** | [Bahasa Indonesia](./id/routing-and-rpc.md)

# Routing and Zero-API RPC

DjongPHP supports imperative HTTP routing, convention-based file routing, and schema-validated Zero-API RPC actions.

## Imperative HTTP Routing

Register handlers with `$app->get()`, `post()`, `put()`, `patch()`, and `delete()`. Route patterns support static segments, `:param` dynamic segments, and `*` catch-all wildcards.

```php
use DjongPHP\Core\Context;

$app->get('/users/:id', static function (Context $ctx): void {
    $ctx->json([
        'id' => $ctx->params['id'],
        'tab' => $ctx->query['tab'] ?? 'profile',
    ]);
});

$app->get('/files/*', static function (Context $ctx): void {
    $ctx->text('Requested path: ' . $ctx->params['*']);
});
```

## File-Based Routing

Call `$app->loadRoutes(__DIR__ . '/routes')` (or `$app->fileRoutes(...)`) to load `.php` route files from a directory automatically.

| File Path | Registered Pattern | Notes |
| --- | --- | --- |
| `routes/index.php` | `/` | Directory index |
| `routes/users/index.php` | `/users` | Static directory route |
| `routes/users/[id].php` | `/users/:id` | Dynamic parameter `$ctx->params['id']` |
| `routes/docs/[...slug].php` | `/docs/*` | Catch-all exposed as `$ctx->params['slug']` and `$ctx->params['*']` |

Precedence is deterministic: static segments win over dynamic segments, which win over catch-alls.

Each route file returns either a single callable (matches all methods) or an HTTP method map:

```php
<?php
declare(strict_types=1);

use DjongPHP\Core\Context;

return [
    'GET' => static fn (Context $ctx) => $ctx->json(['id' => $ctx->params['id']]),
    'DELETE' => static fn (Context $ctx) => $ctx->json(['deleted' => $ctx->params['id']]),
];
```

## Zero-API RPC and Schema Validation

Define typed RPC actions with `$app->action(name, schema, handler)`. Every action is automatically exposed at `POST /__djong/rpc/<name>` with automatic JSON parsing and validation.

```php
use DjongPHP\Core\Schema;

$createTodo = Schema::object([
    'title' => Schema::string()->min(1)->max(120),
    'priority' => Schema::enum(['low', 'medium', 'high'])->default('medium'),
    'done' => Schema::boolean()->default(false),
])->describe('Create a new todo item');

$app->action('todos.create', $createTodo, static function (array $in, Context $ctx): array {
    return $ctx->app->sql()->insert('todos', [
        'title' => $in['title'],
        'priority' => $in['priority'],
        'done' => $in['done'] ? 1 : 0,
    ]);
});
```

Valid calls return `200 OK` with `{"ok":true,"data":...}`. Invalid payloads return `400 Bad Request` with `{"ok":false,"errors":[{"path":"title","message":"Field is required"}]}`.

## Built-In Endpoints

| Endpoint | Method | Purpose |
| --- | --- | --- |
| `/__djong/health` | `GET` | Uptime, route count, and registered action names |
| `/__djong/rpc/<action>` | `POST` | Invoke a validated RPC action |
| `/__djong/llms.txt` | `GET` | Human and AI-readable action catalog (when `enableMcp()` is enabled) |
| `/__djong/mcp` | `POST` | JSON-RPC 2.0 MCP endpoint (`tools/list`, `tools/call`) |

## Inspecting Routes from CLI

```bash
php bin/djongphp routes examples/index.php
```
