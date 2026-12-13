# Build with make docker-build. Run with make docker-play or make docker-test.
# Use the Debian PHP 8.6 image to match the frame hashes on Linux CI.
FROM php:8.6-cli

RUN --mount=type=tmpfs,target=/var/lib/apt/lists \
    apt-get update && \
    apt-get install -y --no-install-recommends git unzip libonig-dev && \
    docker-php-ext-install -j4 mbstring pcntl && \
    curl -fsSL https://getcomposer.org/installer | php -- \
        --install-dir=/usr/local/bin --filename=composer

WORKDIR /app

# Keep installed dependencies cached when only game files change.
COPY composer.json composer.lock* /app/
RUN composer install --no-interaction --no-progress --no-scripts

COPY . /app

ENTRYPOINT ["vendor/bin/phel"]
CMD ["run", "phel-doom.main", "play"]
