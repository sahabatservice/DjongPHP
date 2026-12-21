**Languages:** **English** | [Bahasa Indonesia](./id/security-and-longevity.md)

# Security and Longevity

DjongPHP is designed around two core principles: **secure by default** and **10-year zero-dependency longevity**.

## Secure Defaults

Every `App` enables `Security::secureHeaders()` by default (`autoSecurity: true`), adding:

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Cross-Origin-Opener-Policy: same-origin`

Request bodies larger than `$maxBodyBytes` (default 1 MB) are rejected with `413 Payload Too Large` before JSON decoding.

Use `$app->useDefaults()` to install the standard security plugin bundle:

```php
$app->useDefaults([
    'security' => ['allowedOrigins' => ['https://app.example.com']],
    'rateLimit' => ['windowSeconds' => 60, 'maxRequests' => 120],
    'cors' => ['origins' => ['https://app.example.com'], 'credentials' => true],
    'logger' => ['json' => true],
]);
```

## Authentication, RBAC, and TOTP 2FA

```php
use DjongPHP\Batteries\Totp;

$auth = $app->auth();
$hash = $auth->hashPassword('correct-horse-battery');
$valid = $auth->verifyPassword('correct-horse-battery', $hash);

// Signed HMAC-SHA256 bearer token
$token = $auth->signToken(['sub' => 'u_1', 'role' => 'editor'], ttlSeconds: 3600);

// RBAC policy + middleware
$app->rbac([
    'admin' => ['*'],
    'editor' => ['post:*', 'comment:read'],
    'viewer' => ['post:read'],
]);

$app->use($auth->middleware());
$app->use($app->rbac()->require('post:write'));

// RFC 6238 TOTP 2FA
$secret = Totp::generateSecret();
$uri = Totp::uri($secret, 'alice@example.com', 'MyApp');
$ok = Totp::verify($secret, $userSubmittedCode, window: 1);
```

## Safe Data Export

- `Security::escapeHtml($value)` prevents XSS in HTML templates.
- `Security::toCsv($rows)` neutralizes spreadsheet formula injection (`=`, `+`, `-`, `@`, `\t`, `\r`) by prefixing a single quote.
- `Security::toNdjson($rows)` emits newline-delimited JSON for log and analytics pipelines.

## Static File Hardening

`StaticFiles` blocks `..` traversal (including double-encoded `%252e%252e`), NUL bytes, dotfiles, and symlinks anywhere between the static root and the target file.

## Zero-Dependency Longevity

Because DjongPHP has **0 Composer dependencies**, your application is immune to supply-chain churn, transitive dependency conflicts, and abandoned third-party packages. Only PHP 8.1+ standard library features are used across the entire codebase.
