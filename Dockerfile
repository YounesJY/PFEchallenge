# PHP 8.4 on Alpine — single container for the Symfony app.
# Alpine is used instead of a prebuilt PHP image to keep the image small and
# the build reproducible on constrained networks (see docs/DECISIONS.md).
FROM alpine:3.24

RUN apk add --no-cache \
        bash \
        git \
        unzip \
        curl \
        php84 \
        php84-phar \
        php84-intl \
        php84-opcache \
        php84-pdo \
        php84-pdo_mysql \
        php84-session \
        php84-tokenizer \
        php84-xml \
        php84-dom \
        php84-xmlwriter \
        php84-simplexml \
        php84-mbstring \
        php84-ctype \
        php84-curl \
        php84-zip \
        php84-iconv \
        php84-fileinfo \
        php84-sodium \
        php84-pcntl \
        php84-posix \
    && ln -sf /usr/bin/php84 /usr/bin/php \
    && curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar -o /usr/local/bin/composer \
    && chmod +x /usr/local/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

WORKDIR /app

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY docker/router.php /usr/local/share/php-router.php
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
