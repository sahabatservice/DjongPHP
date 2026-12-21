**Languages:** **English** | [Bahasa Indonesia](./id/migration-guides.md)

# Migration Guides

Moving an existing PHP application or micro-service to DjongPHP is incremental because `App::handle()` is transport-agnostic and requires no external packages.

## From Slim or Flight

| Slim / Flight Concept | DjongPHP Equivalent |
| --- | --- |
| `$app->get('/users/{id}', fn ($req, $res, $args) => ...)` | `$app->get('/users/:id', fn (Context $ctx) => $ctx->json(['id' => $ctx->params['id']]))` |
| PSR-15 middleware | `$app->use(fn (Context $ctx, callable $next) => ...)` |
| Separate validation library | `$app->action('users.create', Schema::object([...]), $handler)` |

## From Laravel (API / Microservices)

| Laravel Concept | DjongPHP Equivalent |
| --- | --- |
| `routes/api.php` | `$app->loadRoutes(__DIR__ . '/routes')` or `$app->get()/post()` |
| FormRequest validation | `Schema::object([...])` |
| Gates / Policies | `$app->rbac(['admin' => ['*'], 'editor' => ['post:*']])` |
| Queue jobs | `$app->queue()->register(...)` + `enqueue(...)` |
| Localization (`__()`) | `$app->i18n()->t('key', $locale, $params)` |
| Events | `$app->events()->on('order.*', ...)` |
| `.env` loading | `Env::load(__DIR__ . '/.env')` |

## From DjongJS (Node.js) to DjongPHP

DjongPHP mirrors DjongJS concepts 1-to-1 so teams can share architecture across Node.js and PHP hosts:

| DjongJS | DjongPHP |
| --- | --- |
| `app.action('name', S.object(...), fn)` | `$app->action('name', Schema::object(...), fn)` |
| `app.useDefaults(...)` | `$app->useDefaults(...)` |
| `app.loadRoutes(dir)` | `$app->loadRoutes($dir)` |
| `app.static(root, prefix)` | `$app->static($root, $prefix)` |
| `app.cache()`, `app.queue()`, `app.i18n()`, `app.events()`, `app.rbac()` | `$app->cache()`, `$app->queue()`, `$app->i18n()`, `$app->events()`, `$app->rbac()` |
| `npx djong routes` | `php bin/djongphp routes` |
