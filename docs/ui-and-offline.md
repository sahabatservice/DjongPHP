**Languages:** **English** | [Bahasa Indonesia](./id/ui-and-offline.md)

# UI, SSR, Static Assets, and Offline Patterns

DjongPHP renders server-side HTML pages without requiring a frontend build step, serves static assets safely, and pairs naturally with progressive enhancement and offline-first browser storage.

## Server-Side Rendered Pages

Use `$ctx->page($title, $body, $state)` to render a complete HTML5 document with automatic title escaping and XSS-safe JSON state hydration (`window.__DJONG_STATE__`):

```php
use DjongPHP\Batteries\Security;
use DjongPHP\Core\Context;

$app->get('/dashboard', static function (Context $ctx): void {
    $user = Security::escapeHtml($ctx->user['email'] ?? 'Guest');
    $html = "<main><h1>Welcome, {$user}</h1><div id=\"app\"></div></main>";
    $ctx->page('Dashboard', $html, [
        'locale' => 'en',
        'rpcBase' => '/__djong/rpc',
    ]);
});
```

The serialized state escapes `</` sequences to `<\/` so embedded JSON cannot prematurely close the `<script>` tag.

## Serving Static Assets

Mount a static directory with `$app->static($root, $prefix)` (alias: `$app->serveStatic()`):

```php
$app->static(__DIR__ . '/public', '/assets');
```

Built-in protections include:

- Only `GET` and `HEAD` requests are served; other methods fall through.
- Path traversal (`..`, percent-encoded `%2e%2e`, backslashes, NUL bytes) and dotfiles (`.env`, `.git`) return `403 Forbidden`.
- Every path component under `$root` is checked with `is_link()` to block symlink escapes.
- The canonical `realpath()` is verified to stay inside `$root`.
- Standard MIME types and `Cache-Control: public, max-age=3600` headers are applied automatically.

## Calling RPC Actions from the Browser

Because every RPC action is a standard JSON `POST` to `/__djong/rpc/<name>`, zero client SDK is required:

```html
<script>
async function rpc(action, payload) {
  const res = await fetch('/__djong/rpc/' + action, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  const body = await res.json();
  if (!body.ok) throw new Error(body.error || 'Validation failed');
  return body.data;
}
</script>
```

## Offline-First Pattern

For unreliable connections, queue mutations in `localStorage` or `IndexedDB` and flush them to `/__djong/rpc/*` when `navigator.onLine` returns `true`. Keep RPC actions idempotent by passing a client-generated `requestId` validated through `Schema::string()` and deduplicated in SQLite.
