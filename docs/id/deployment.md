**Bahasa:** [English](../deployment.md) | **Bahasa Indonesia**

# Deployment

Karena DjongPHP memiliki **0 ketergantungan Composer** dan berjalan di PHP 8.1+ standar, proses deployment cukup dengan menyalin file ke server PHP mana pun.

## Daftar Periksa Produksi

1. Setel `DJONG_ENV=production` pada environment atau file `.env`.
2. Buat secret kuat dengan `php bin/djongphp secret 32` dan simpan di `APP_SECRET`.
3. Aktifkan `$app->useDefaults(['security' => ['allowedOrigins' => ['https://domain-anda.com']], 'rateLimit' => true])`.
4. Arahkan document root web server ke direktori `public/` (jangan ke root repositori).
5. Jalankan `php bin/djongphp doctor` dan `php bin/djongphp test` pada CI sebelum rilis.

## Nginx + PHP-FPM

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/app/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
}
```

## Apache (Shared Hosting)

Letakkan `.htaccess` ini di dalam direktori `public/`:

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [L]
```

## FrankenPHP / Docker

```dockerfile
FROM dunglas/frankenphp:php8.2
WORKDIR /app
COPY . /app
ENV DJONG_ENV=production
ENV SERVER_NAME=:8080
ENV DOCUMENT_ROOT=/app/public
```

## Perintah Produksi Bawaan

Untuk staging cepat atau layanan internal:

```bash
php bin/djongphp start 8080 public
```

## Production Docker & Compose

Repositori ini menyertakan `Dockerfile` dan `docker-compose.yml` zero-dependency siap produksi:

- **Runtime zero-dependency**: Menggunakan `php:8.3-cli-alpine` dengan autoloader PSR-4 bawaan tanpa langkah `composer install`.
- **Eksekusi non-root**: Membuat dan menjalankan proses sebagai pengguna sistem `djong` tanpa hak root (`USER djong`).
- **Konfigurasi produksi**: Menetapkan `DJONG_ENV=production` dan `PORT=8080`.
- **Healthcheck bawaan**: Memeriksa `http://127.0.0.1:8080/__djong/health` setiap 30 detik memakai pustaka standar PHP.

Jalankan stack dengan Docker Compose:

```bash
docker compose up --build -d
```

Periksa kesehatan kontainer dan log:

```bash
docker compose ps
docker compose logs -f
```
