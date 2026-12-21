**Bahasa:** [English](../api-reference.md) | **Bahasa Indonesia**

# Referensi API

## `DjongPHP\Core\App`

| Metode | Tanda Tangan | Deskripsi |
| --- | --- | --- |
| `__construct` | `(string $name = 'DjongPHP App', ?string $secret = null, int $maxBodyBytes = 1048576, bool $autoSecurity = true, string $sqlitePath = ':memory:')` | Buat instance aplikasi |
| `get`, `post`, `put`, `patch`, `delete` | `(string $pattern, callable $handler): self` | Daftarkan route HTTP |
| `action` | `(string $name, ?Schema $schema, callable $handler): self` | Daftarkan aksi Zero-API RPC |
| `use` | `(callable $middleware, ?string $pluginName = null): self` | Tambah middleware onion |
| `plugin` | `(array $plugin): self` | Daftarkan atau ganti plugin |
| `disablePlugin` / `enablePlugin` / `unplug` | `(string $name): bool` | Nonaktifkan, aktifkan, atau copot plugin |
| `pluginList` | `(): array<string, bool>` | Peta nama plugin ke status aktif |
| `useDefaults` | `(array $options = []): self` | Pasang plugin bawaan |
| `loadRoutes` / `fileRoutes` | `(string $dir, string $prefix = ''): self` | Muat route berbasis file |
| `static` / `serveStatic` | `(string $root, string $prefix = '/'): self` | Pasang middleware file statis |
| `enableMcp` | `(): self` | Aktifkan `/__djong/mcp` dan `/__djong/llms.txt` |
| `sql` | `(): SQLite` | Instance SQLite lazy |
| `auth` | `(): Auth` | Instance Auth lazy |
| `cache` | `(): Cache` | Instance Cache lazy |
| `queue` | `(): Jobs` | Instance antrean Jobs lazy |
| `i18n` | `(): I18n` | Instance I18n lazy |
| `events` | `(): Events` | Instance event bus Events lazy |
| `rbac` | `(?array $roles = null): Rbac` | Instance kebijakan Rbac lazy |
| `handle` | `(string $method, string $rawPath, array $headers = [], string $rawBody = '', string $clientIp = '127.0.0.1'): Context` | Proses permintaan agnostik transport |
| `run` | `(): void` | Jalankan permintaan PHP SAPI aktif |

## `DjongPHP\Core\Context`

| Anggota | Tipe / Tanda Tangan | Deskripsi |
| --- | --- | --- |
| `$method`, `$path`, `$rawPath` | `string` | Metode HTTP huruf kapital dan path URL |
| `$query`, `$headers`, `$params` | `array<string, string>` | Parameter query, header huruf kecil, parameter route |
| `$body` | `mixed` | Body JSON hasil decode (untuk `application/json`) |
| `$user` | `?array<string, mixed>` | Payload pengguna terautentikasi dari `Auth::middleware()` |
| `$status`, `$resHeaders`, `$resBody`, `$sent` | State respons | Diubah oleh helper respons |
| `json` | `(mixed $data, int $status = 200): void` | Kirim respons JSON |
| `text` | `(string $content, int $status = 200): void` | Kirim respons teks biasa |
| `html` | `(string $markup, int $status = 200): void` | Kirim respons HTML |
| `page` | `(string $title, string $body, array $state = [], int $status = 200): void` | Kirim halaman SSR HTML dengan state terhidrasi |
| `setCookie` | `(string $cookieHeader): void` | Setel header `Set-Cookie` |

## `DjongPHP\Core\Schema`

Konstruktor statis: `Schema::string()`, `Schema::number()`, `Schema::boolean()`, `Schema::any()`, `Schema::enum(array $values)`, `Schema::array(Schema $item)`, `Schema::object(array $shape)`.

Modifier fluent: `optional()`, `default(mixed $value)`, `describe(string $text)`, `min(float $n)`, `max(float $n)`, `int()`, `email()`.

Validasi dan ekspor: `parse(mixed $value): mixed` (melempar `SchemaException`), `toJsonSchema(): array`.
