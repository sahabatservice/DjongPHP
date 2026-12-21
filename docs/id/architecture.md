**Bahasa:** [English](../architecture.md) | **Bahasa Indonesia**

# Arsitektur

DjongPHP disusun ke dalam inti yang ringkas dan mudah diaudit (`src/Core/`) serta baterai independen (`src/Batteries/`), dimuat oleh autoloader PSR-4 sepanjang 15 baris (`src/Autoload.php`).

## Struktur Direktori

```text
DjongPHP/
  bin/djongphp          Alat CLI (scaffold, server, routes, generator, doctor, test, docs)
  src/
    Autoload.php        Autoloader PSR-4 zero-dependency
    Core/
      App.php           Kernel aplikasi, pipeline onion, RPC, MCP, baterai lazy
      Context.php       Konteks request/response HTTP agnostik transport
      Router.php        Router HTTP berbasis segmen (:param, *)
      Schema.php        Validator skema fluent + eksportir JSON Schema
    Batteries/
      Auth.php          Hashing password, token HMAC-SHA256, middleware Bearer
      Cache.php         Cache TTL dalam memori dengan getOrSet()
      Cors.php          Middleware allow-list origin dan preflight
      Env.php           Parser dan loader .env minimal
      Events.php        Event bus pub/sub wildcard (* dan **)
      FileRouter.php    Pemroses route berbasis direktori
      I18n.php          Penerjemah multibahasa dengan resolusi Accept-Language
      Jobs.php          Antrean prioritas dengan retry dan Dead-Letter Queue
      Logger.php        Middleware logger permintaan teks/JSON terstruktur
      Plugins.php       Deskriptor plugin bawaan untuk App::useDefaults()
      Rbac.php          Kebijakan dan middleware kontrol akses berbasis peran
      SQLite.php        Pembungkus PDO SQLite dengan WAL dan migrasi idempoten
      Security.php      Header, CSRF, rate limit, XSS escape, ekspor CSV & NDJSON
      StaticFiles.php   Middleware file statis dengan proteksi traversal dan symlink
      Totp.php          Generator/verifikator TOTP RFC 6238 dan helper base32
  scripts/
    build-pages.php     Generator dokumentasi statis dwibahasa
  tests/
    run.php             Rangkaian test zero-dependency
```

## Siklus Hidup Permintaan

1. `App::run()` membaca global PHP SAPI (`$_SERVER`, `php://input`) dan meneruskannya ke `App::handle()`. (Dalam pengujian, `App::handle()` dipanggil langsung tanpa server HTTP.)
2. `App::handle()` menegakkan batas `$maxBodyBytes` (mengembalikan `413` bila berlebih) dan mendekode body JSON bila `Content-Type` mengandung `application/json` (mengembalikan `400` bila JSON tidak valid).
3. Middleware yang aktif berjalan dalam urutan onion (`$mw($ctx, $next)`). Middleware dari plugin yang dinonaktifkan dilewati tanpa mengubah urutan pendaftaran.
4. Handler terminal memeriksa `/__djong/health`, lalu `/__djong/rpc/<action>`, lalu `$this->router->match($method, $path)`.
5. Setiap `Throwable` yang tidak tertangkap diubah menjadi respons JSON `500`.

## Invarian Desain

- **Nol ketergantungan eksternal**: seluruh fitur hanya mengandalkan pustaka standar PHP 8.1+.
- **Inisialisasi lazy**: baterai (`sql`, `auth`, `cache`, `queue`, `i18n`, `events`, `rbac`) tidak mengalokasikan memori hingga pertama kali diakses.
- **Agnostik transport**: seluruh routing, middleware, RPC, MCP, dan fitur keamanan dapat diuji dalam milidetik via `$app->handle()`.
