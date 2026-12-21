**Languages:** **English** | [Bahasa Indonesia](./id/deployment.md)

# Deployment

Because DjongPHP has **0 Composer dependencies** and runs on standard PHP 8.1+, deploying is as simple as copying your files to any PHP host.

## Production Checklist

1. Set `DJONG_ENV=production` in your environment or `.env`.
2. Generate a strong secret with `php bin/djongphp secret 32` and store it in `APP_SECRET`.
3. Enable `$app->useDefaults(['security' => ['allowedOrigins' => ['https://your-domain.com']], 'rateLimit' => true])`.
4. Point your web server document root to `public/` (never the repository root).
5. Run `php bin/djongphp doctor` and `php bin/djongphp test` in CI before releasing.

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

Place this `.htaccess` inside `public/`:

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

## Built-In Production Command

For quick staging or internal services:

```bash
php bin/djongphp start 8080 public
```
