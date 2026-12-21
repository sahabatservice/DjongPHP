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
