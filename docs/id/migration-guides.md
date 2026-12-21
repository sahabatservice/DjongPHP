**Bahasa:** [English](../migration-guides.md) | **Bahasa Indonesia**

# Panduan Migrasi

Memindahkan aplikasi atau layanan mikro PHP ke DjongPHP dapat dilakukan bertahap karena `App::handle()` bersifat agnostik transport dan tidak membutuhkan paket eksternal.

## Dari Slim atau Flight

| Konsep Slim / Flight | Padanan di DjongPHP |
| --- | --- |
| `$app->get('/users/{id}', fn ($req, $res, $args) => ...)` | `$app->get('/users/:id', fn (Context $ctx) => $ctx->json(['id' => $ctx->params['id']]))` |
| Middleware PSR-15 | `$app->use(fn (Context $ctx, callable $next) => ...)` |
| Pustaka validasi terpisah | `$app->action('users.create', Schema::object([...]), $handler)` |

## Dari Laravel (API / Microservices)

| Konsep Laravel | Padanan di DjongPHP |
| --- | --- |
| `routes/api.php` | `$app->loadRoutes(__DIR__ . '/routes')` atau `$app->get()/post()` |
| Validasi FormRequest | `Schema::object([...])` |
| Gates / Policies | `$app->rbac(['admin' => ['*'], 'editor' => ['post:*']])` |
| Antrean Queue | `$app->queue()->register(...)` + `enqueue(...)` |
| Lokalisasi (`__()`) | `$app->i18n()->t('key', $locale, $params)` |
| Event | `$app->events()->on('order.*', ...)` |
| Pemuatan `.env` | `Env::load(__DIR__ . '/.env')` |

## Dari DjongJS (Node.js) ke DjongPHP

DjongPHP mencerminkan konsep DjongJS secara 1-ke-1 sehingga tim dapat berbagi arsitektur yang sama antara Node.js dan host PHP:

| DjongJS | DjongPHP |
| --- | --- |
| `app.action('name', S.object(...), fn)` | `$app->action('name', Schema::object(...), fn)` |
| `app.useDefaults(...)` | `$app->useDefaults(...)` |
| `app.loadRoutes(dir)` | `$app->loadRoutes($dir)` |
| `app.static(root, prefix)` | `$app->static($root, $prefix)` |
| `app.cache()`, `app.queue()`, `app.i18n()`, `app.events()`, `app.rbac()` | `$app->cache()`, `$app->queue()`, `$app->i18n()`, `$app->events()`, `$app->rbac()` |
| `npx djong routes` | `php bin/djongphp routes` |
