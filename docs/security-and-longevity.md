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

## Enterprise Security Controls

DjongPHP provides five built-in enterprise security controls using only PHP 8.1+ standard library functions.

### 1. SSRF Guard (`Security::isSafeExternalUrl`)

Validate external URLs before issuing outbound HTTP calls or webhook deliveries:

```php
use DjongPHP\Batteries\Security;

Security::isSafeExternalUrl('https://api.example.com/hook');    // true
Security::isSafeExternalUrl('http://localhost:8080/admin');     // false
Security::isSafeExternalUrl('http://10.0.0.5/internal');        // false (RFC1918)
Security::isSafeExternalUrl('http://169.254.169.254/latest/');  // false (link-local / cloud metadata)
Security::isSafeExternalUrl('http://[::1]/');                   // false (IPv6 loopback/private)
```

Rejects non-HTTP(S) schemes, `localhost`, `*.local`, `metadata.google.internal`, integer/hex IP encodings, loopback, RFC1918 private networks, link-local ranges, CGNAT, and private/link-local/IPv4-mapped IPv6 addresses.

### 2. CSP + Per-Request Nonce & HSTS (`Security::secureHeaders`)

Enable a strict nonce-based `Content-Security-Policy` (exposed via `$ctx->cspNonce`) and `Strict-Transport-Security` (HSTS):

```php
use DjongPHP\Batteries\Security;

$app->use(Security::secureHeaders([
    'csp' => true,  // generates $ctx->cspNonce per request
    'hsts' => true, // sets Strict-Transport-Security: max-age=31536000; includeSubDomains
]));
```

### 3. Token Revocation (`jti`) & Brute-Force Login Lockout (`Auth`)

Tokens created by `Auth::signToken()` include an automatic `jti` claim. Revoke tokens immediately and protect login endpoints against brute-force attacks:

```php
$auth = $app->auth();
$token = $auth->signToken(['sub' => 'u_1'], ttlSeconds: 3600);
$auth->revokeToken($token); // subsequent verifyToken($token) returns null
$auth->isRevoked($jti);     // true

// Brute-force lockout (default: 5 attempts, 900s lockout)
if ($auth->isLockedOut($email)) {
    $ctx->json(['ok' => false, 'error' => 'Too many failed logins'], 429);
    return;
}
$auth->recordFailedLogin($email);
$auth->resetLoginAttempts($email);
```

### 4. Automatic Secret Redaction (`Security::redactSecrets`)

Recursively masks sensitive keys (`password`, `secret`, `token`, `authorization`, `cookie`, `set-cookie`, `api_key`, `apikey`, `x-api-key`) in arrays and `stdClass` objects with `[REDACTED]`:

```php
$safe = Security::redactSecrets([
    'user' => 'alice',
    'password' => 'secret123',
    'headers' => ['authorization' => 'Bearer tok_1', 'api_key' => 'k_1'],
]);
```

### 5. Webhooks HMAC-SHA256 with Replay Window (`Webhooks`)

Sign, verify with a 300-second replay window, and validate outbound webhook URLs against SSRF rules:

```php
use DjongPHP\Batteries\Webhooks;

$hooks = new Webhooks('whsec_live_123');
$signed = $hooks->sign($rawBody); // ['timestamp' => ..., 'signature' => 'sha256=...', 'headers' => [...]]
$valid = $hooks->verify($rawBody, $signed['signature'], $signed['timestamp'], maxAgeSeconds: 300);

Webhooks::validateTarget('https://partner.example.com/webhook'); // throws InvalidArgumentException if unsafe
```
