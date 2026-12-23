# DjongPHP zero-dependency production container
# Uses PHP 8.3 CLI on Alpine with built-in PSR-4 autoloader and zero composer install required.

FROM php:8.3-cli-alpine

ENV DJONG_ENV=production \
    PORT=8080

WORKDIR /app

# Create a dedicated non-root system user
RUN adduser -S -D -H djong

# Copy framework source and example application
COPY src ./src
COPY bin ./bin
COPY examples ./examples

RUN chown -R djong /app

USER djong

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD php -r "exit(@file_get_contents('http://127.0.0.1:8080/__djong/health') !== false ? 0 : 1);"

CMD ["php", "-S", "0.0.0.0:8080", "-t", "examples"]
