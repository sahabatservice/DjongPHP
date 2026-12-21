**Languages:** **English** | [Bahasa Indonesia](./id/architecture.md)

# Architecture

DjongPHP is organized into a small, auditable core (`src/Core/`) and independent batteries (`src/Batteries/`), loaded by a 15-line PSR-4 autoloader (`src/Autoload.php`).

## Directory Structure

```text
DjongPHP/
  bin/djongphp          CLI tool (scaffold, server, routes, generators, doctor, test, docs)
  src/
    Autoload.php        Zero-dependency PSR-4 autoloader
    Core/
      App.php           Application kernel, onion pipeline, RPC, MCP, lazy batteries
      Context.php       Transport-agnostic HTTP request/response context
      Router.php        Segment-based HTTP router (:param, *)
      Schema.php        Fluent schema validator + JSON Schema exporter
    Batteries/
      Auth.php          Password hashing, HMAC-SHA256 tokens, Bearer middleware
      Cache.php         In-memory TTL cache with cache-aside getOrSet()
      Cors.php          Origin allow-list and preflight middleware
      Env.php           Minimal .env parser and loader
      Events.php        Wildcard pub/sub event bus (* and **)
      FileRouter.php    Convention-based directory route loader
      I18n.php          Multi-locale translator with Accept-Language resolution
      Jobs.php          Priority queue with retries and Dead-Letter Queue
      Logger.php        Structured plain/JSON request logger middleware
      Plugins.php       Default plugin descriptors for App::useDefaults()
      Rbac.php          Role-based access control policy and middleware
      SQLite.php        PDO SQLite wrapper with WAL and idempotent migrations
      Security.php      Headers, CSRF, rate limit, XSS escape, CSV & NDJSON export
      StaticFiles.php   Traversal and symlink hardened static file middleware
      Totp.php          RFC 6238 TOTP generator/verifier and base32 helpers
  scripts/
    build-pages.php     Static bilingual documentation generator
  tests/
    run.php             Zero-dependency test suite
```

## Request Lifecycle

1. `App::run()` reads PHP SAPI globals (`$_SERVER`, `php://input`) and delegates to `App::handle()`. (In tests, `App::handle()` is called directly with zero HTTP server overhead.)
2. `App::handle()` enforces `$maxBodyBytes` (returning `413` on overflow) and decodes JSON bodies when `Content-Type` contains `application/json` (returning `400` on invalid JSON).
3. Enabled middlewares execute in onion order (`$mw($ctx, $next)`). Disabled plugin middlewares are skipped without mutating registration order.
4. The terminal handler checks `/__djong/health`, then `/__djong/rpc/<action>`, then `$this->router->match($method, $path)`.
5. Any uncaught `Throwable` is converted into a JSON `500` response.

## Design Invariants

- **Zero external dependencies**: every feature relies solely on PHP 8.1+ built-ins.
- **Lazy initialization**: batteries (`sql`, `auth`, `cache`, `queue`, `i18n`, `events`, `rbac`) allocate zero memory until first accessed.
- **Transport agnosticism**: all routing, middleware, RPC, MCP, and security features are unit-testable in milliseconds via `$app->handle()`.
