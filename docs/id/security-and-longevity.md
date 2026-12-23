**Bahasa:** [English](../security-and-longevity.md) | **Bahasa Indonesia**

# Keamanan dan Keberlanjutan

DjongPHP dirancang di atas dua prinsip utama: **aman secara default** dan **keberlanjutan 10 tahun tanpa ketergantungan eksternal**.

## Pengaturan Aman Bawaan

Setiap instance `App` mengaktifkan `Security::secureHeaders()` secara default (`autoSecurity: true`), yang menambahkan:

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Cross-Origin-Opener-Policy: same-origin`

Body permintaan yang melebihi `$maxBodyBytes` (default 1 MB) langsung ditolak dengan `413 Payload Too Large` sebelum decoding JSON.

Gunakan `$app->useDefaults()` untuk memasang paket plugin keamanan standar:

```php
$app->useDefaults([
    'security' => ['allowedOrigins' => ['https://app.example.com']],
    'rateLimit' => ['windowSeconds' => 60, 'maxRequests' => 120],
    'cors' => ['origins' => ['https://app.example.com'], 'credentials' => true],
    'logger' => ['json' => true],
]);
```

## Autentikasi, RBAC, dan TOTP 2FA

```php
use DjongPHP\Batteries\Totp;

$auth = $app->auth();
$hash = $auth->hashPassword('sandi-kuat-anda');
$valid = $auth->verifyPassword('sandi-kuat-anda', $hash);

// Token bearer bertanda tangan HMAC-SHA256
$token = $auth->signToken(['sub' => 'u_1', 'role' => 'editor'], ttlSeconds: 3600);

// Kebijakan RBAC + middleware
$app->rbac([
    'admin' => ['*'],
    'editor' => ['post:*', 'comment:read'],
    'viewer' => ['post:read'],
]);

$app->use($auth->middleware());
$app->use($app->rbac()->require('post:write'));

// TOTP 2FA sesuai RFC 6238
$secret = Totp::generateSecret();
$uri = Totp::uri($secret, 'alice@example.com', 'MyApp');
$ok = Totp::verify($secret, $userSubmittedCode, window: 1);
```

## Ekspor Data yang Aman

- `Security::escapeHtml($value)` mencegah XSS pada template HTML.
- `Security::toCsv($rows)` menetralkan injeksi formula spreadsheet (`=`, `+`, `-`, `@`, `\t`, `\r`) dengan awalan tanda petik tunggal.
- `Security::toNdjson($rows)` menghasilkan JSON per baris (NDJSON) untuk pipeline log dan analitik.

## Pengamanan File Statis

`StaticFiles` memblokir traversal `..` (termasuk pengodean ganda `%252e%252e`), NUL byte, dotfile, dan symlink di mana pun antara direktori root statis dan file target.

## Keberlanjutan Zero-Dependency

Karena DjongPHP memiliki **0 ketergantungan Composer**, aplikasi Anda terlindungi dari risiko rantai pasok (supply-chain), konflik versi transitif, maupun paket pihak ketiga yang terbengkalai. Seluruh fitur dibangun murni dengan pustaka standar PHP 8.1+.

## Kontrol Keamanan Enterprise

DjongPHP menyediakan lima kontrol keamanan tingkat enterprise bawaan menggunakan pustaka standar PHP 8.1+.

### 1. Pelindung SSRF (`Security::isSafeExternalUrl`)

Validasi URL eksternal sebelum melakukan permintaan HTTP keluar atau pengiriman webhook:

```php
use DjongPHP\Batteries\Security;

Security::isSafeExternalUrl('https://api.example.com/hook');    // true
Security::isSafeExternalUrl('http://localhost:8080/admin');     // false
Security::isSafeExternalUrl('http://10.0.0.5/internal');        // false (RFC1918)
Security::isSafeExternalUrl('http://169.254.169.254/latest/');  // false (link-local / metadata cloud)
Security::isSafeExternalUrl('http://[::1]/');                   // false (loopback/privat IPv6)
```

Menolak skema non-HTTP(S), `localhost`, `*.local`, `metadata.google.internal`, pengodean IP integer/heksadesimal, loopback, jaringan privat RFC1918, rentang link-local, CGNAT, serta alamat IPv6 privat/link-local/IPv4-mapped.

### 2. CSP + Nonce Per-Permintaan & HSTS (`Security::secureHeaders`)

Aktifkan `Content-Security-Policy` berbasis nonce per permintaan (tersedia di `$ctx->cspNonce`) dan `Strict-Transport-Security` (HSTS):

```php
use DjongPHP\Batteries\Security;

$app->use(Security::secureHeaders([
    'csp' => true,  // membuat $ctx->cspNonce per permintaan
    'hsts' => true, // menetapkan Strict-Transport-Security: max-age=31536000; includeSubDomains
]));
```

### 3. Pencabutan Token (`jti`) & Penguncian Login Brute-Force (`Auth`)

Token dari `Auth::signToken()` otomatis menyertakan klaim `jti`. Cabut token seketika dan lindungi endpoint login dari serangan brute-force:

```php
$auth = $app->auth();
$token = $auth->signToken(['sub' => 'u_1'], ttlSeconds: 3600);
$auth->revokeToken($token); // verifyToken($token) berikutnya mengembalikan null
$auth->isRevoked($jti);     // true

// Penguncian brute-force (default: 5 percobaan, kunci 900 detik)
if ($auth->isLockedOut($email)) {
    $ctx->json(['ok' => false, 'error' => 'Too many failed logins'], 429);
    return;
}
$auth->recordFailedLogin($email);
$auth->resetLoginAttempts($email);
```

### 4. Redaksi Rahasia Otomatis (`Security::redactSecrets`)

Menyamarkan key sensitif (`password`, `secret`, `token`, `authorization`, `cookie`, `set-cookie`, `api_key`, `apikey`, `x-api-key`) secara rekursif pada array dan objek `stdClass` menjadi `[REDACTED]`:

```php
$safe = Security::redactSecrets([
    'user' => 'alice',
    'password' => 'secret123',
    'headers' => ['authorization' => 'Bearer tok_1', 'api_key' => 'k_1'],
]);
```

### 5. Webhook HMAC-SHA256 dengan Jendela Replay (`Webhooks`)

Tandatangani, verifikasi dengan jendela replay 300 detik, dan validasi URL tujuan webhook terhadap aturan SSRF:

```php
use DjongPHP\Batteries\Webhooks;

$hooks = new Webhooks('whsec_live_123');
$signed = $hooks->sign($rawBody); // ['timestamp' => ..., 'signature' => 'sha256=...', 'headers' => [...]]
$valid = $hooks->verify($rawBody, $signed['signature'], $signed['timestamp'], maxAgeSeconds: 300);

Webhooks::validateTarget('https://partner.example.com/webhook'); // melempar InvalidArgumentException jika tidak aman
```
