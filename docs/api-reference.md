**Languages:** **English** | [Bahasa Indonesia](./id/api-reference.md)

# API Reference

## `DjongPHP\Core\App`

| Method | Signature | Description |
| --- | --- | --- |
| `__construct` | `(string $name = 'DjongPHP App', ?string $secret = null, int $maxBodyBytes = 1048576, bool $autoSecurity = true, string $sqlitePath = ':memory:')` | Create application instance |
| `get`, `post`, `put`, `patch`, `delete` | `(string $pattern, callable $handler): self` | Register HTTP route |
| `action` | `(string $name, ?Schema $schema, callable $handler): self` | Register Zero-API RPC action |
| `use` | `(callable $middleware, ?string $pluginName = null): self` | Add onion middleware |
| `plugin` | `(array $plugin): self` | Register or replace plugin |
| `disablePlugin` / `enablePlugin` / `unplug` | `(string $name): bool` | Toggle or remove plugin |
| `pluginList` | `(): array<string, bool>` | Map of registered plugins to enabled state |
| `useDefaults` | `(array $options = []): self` | Install default plugins |
| `loadRoutes` / `fileRoutes` | `(string $dir, string $prefix = ''): self` | Load file-based routes |
| `static` / `serveStatic` | `(string $root, string $prefix = '/'): self` | Mount static file middleware |
| `enableMcp` | `(): self` | Expose `/__djong/mcp` and `/__djong/llms.txt` |
| `sql` | `(): SQLite` | Lazy SQLite instance |
| `auth` | `(): Auth` | Lazy Auth instance |
| `cache` | `(): Cache` | Lazy Cache instance |
| `queue` | `(): Jobs` | Lazy Jobs queue instance |
| `i18n` | `(): I18n` | Lazy I18n instance |
| `events` | `(): Events` | Lazy Events bus instance |
| `rbac` | `(?array $roles = null): Rbac` | Lazy Rbac policy instance |
| `handle` | `(string $method, string $rawPath, array $headers = [], string $rawBody = '', string $clientIp = '127.0.0.1'): Context` | Transport-agnostic request dispatch |
| `run` | `(): void` | Dispatch current PHP SAPI request |

## `DjongPHP\Core\Context`

| Member | Type / Signature | Description |
| --- | --- | --- |
| `$method`, `$path`, `$rawPath` | `string` | Uppercase HTTP method and URL path |
| `$query`, `$headers`, `$params` | `array<string, string>` | Query params, lowercase headers, route params |
| `$body` | `mixed` | Decoded JSON body (when `application/json`) |
| `$user` | `?array<string, mixed>` | Authenticated user payload set by `Auth::middleware()` |
| `$status`, `$resHeaders`, `$resBody`, `$sent` | Response state | Mutated by response helpers |
| `json` | `(mixed $data, int $status = 200): void` | Send JSON response |
| `text` | `(string $content, int $status = 200): void` | Send plain text response |
| `html` | `(string $markup, int $status = 200): void` | Send HTML response |
| `page` | `(string $title, string $body, array $state = [], int $status = 200): void` | Send SSR HTML page with hydrated state |
| `setCookie` | `(string $cookieHeader): void` | Set `Set-Cookie` header |

## `DjongPHP\Core\Schema`

Static constructors: `Schema::string()`, `Schema::number()`, `Schema::boolean()`, `Schema::any()`, `Schema::enum(array $values)`, `Schema::array(Schema $item)`, `Schema::object(array $shape)`.

Fluent modifiers: `optional()`, `default(mixed $value)`, `describe(string $text)`, `min(float $n)`, `max(float $n)`, `int()`, `email()`.

Validation and export: `parse(mixed $value): mixed` (throws `SchemaException`), `toJsonSchema(): array`.
