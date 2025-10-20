FROM php:8.2-cli

# Install PDO and SQLite extensions
RUN set -eux; \
    docker-php-ext-install pdo pdo_sqlite

WORKDIR /app

# Install Composer and dependencies
COPY composer.json /app/composer.json
RUN set -eux; \
    php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"; \
    php composer-setup.php --install-dir=/usr/local/bin --filename=composer; \
    rm composer-setup.php; \
    composer install --no-interaction --no-progress --no-plugins --no-scripts || true

# Copy the rest of the source
COPY . /app

CMD ["php", "example.php"]


