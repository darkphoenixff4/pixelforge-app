FROM docker.io/library/php:8.5-fpm-alpine

ARG UID=1000
ARG GID=1000

COPY --from=docker.io/mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=docker.io/library/composer:2 /usr/bin/composer /usr/local/bin/composer

RUN install-php-extensions \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        redis \
        zip \
    && apk add --no-cache git unzip mysql-client

# Matches the host user (with userns keep-id) so the bind-mounted project stays writable.
RUN addgroup -g ${GID} app \
    && adduser -D -u ${UID} -G app app \
    && sed -i 's/^user = www-data/user = app/; s/^group = www-data/group = app/' /usr/local/etc/php-fpm.d/www.conf

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

USER app

EXPOSE 9000

CMD ["php-fpm"]
