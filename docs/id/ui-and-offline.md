**Bahasa:** [English](../ui-and-offline.md) | **Bahasa Indonesia**

# UI, SSR, Aset Statis, dan Pola Offline

DjongPHP merender halaman HTML di sisi server tanpa membutuhkan tahap build frontend, menyajikan aset statis dengan aman, serta mudah dipadukan dengan progressive enhancement dan penyimpanan offline di browser.

## Halaman Server-Side Rendered (SSR)

Gunakan `$ctx->page($title, $body, $state)` untuk merender dokumen HTML5 lengkap dengan escaping judul otomatis dan hidrasi state JSON yang aman dari XSS (`window.__DJONG_STATE__`):

```php
use DjongPHP\Batteries\Security;
use DjongPHP\Core\Context;

$app->get('/dashboard', static function (Context $ctx): void {
    $user = Security::escapeHtml($ctx->user['email'] ?? 'Tamu');
    $html = "<main><h1>Selamat datang, {$user}</h1><div id=\"app\"></div></main>";
    $ctx->page('Dashboard', $html, [
        'locale' => 'id',
        'rpcBase' => '/__djong/rpc',
    ]);
});
```

State JSON yang diserialisasi mengganti urutan `</` menjadi `<\/` sehingga tidak dapat menutup tag `<script>` secara paksa.

## Menyajikan Aset Statis

Pasang direktori statis dengan `$app->static($root, $prefix)` (alias: `$app->serveStatic()`):

```php
$app->static(__DIR__ . '/public', '/assets');
```

Perlindungan bawaan meliputi:

- Hanya melayani metode `GET` dan `HEAD`; metode lain diteruskan ke middleware berikutnya.
- Percobaan path traversal (`..`, `%2e%2e`, backslash, NUL byte) dan dotfile (`.env`, `.git`) langsung dibalas `403 Forbidden`.
- Setiap komponen path di bawah `$root` diperiksa dengan `is_link()` untuk mencegah symlink escape.
- Hasil `realpath()` dipastikan tetap berada di dalam direktori `$root`.
- Tipe MIME standar dan header `Cache-Control: public, max-age=3600` diterapkan otomatis.

## Memanggil Aksi RPC dari Browser

Karena setiap aksi RPC adalah `POST` JSON standar ke `/__djong/rpc/<name>`, tidak diperlukan SDK klien tambahan:

```html
<script>
async function rpc(action, payload) {
  const res = await fetch('/__djong/rpc/' + action, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  const body = await res.json();
  if (!body.ok) throw new Error(body.error || 'Validasi gagal');
  return body.data;
}
</script>
```

## Pola Offline-First

Untuk koneksi yang tidak stabil, antrekan mutasi di `localStorage` atau `IndexedDB` lalu kirim ke `/__djong/rpc/*` saat `navigator.onLine` kembali `true`. Pastikan aksi RPC bersifat idempoten dengan menyertakan `requestId` dari klien yang divalidasi lewat `Schema::string()` dan dideduplikasi di SQLite.
