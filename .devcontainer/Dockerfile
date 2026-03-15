FROM mcr.microsoft.com/devcontainers/php:8.4-bookworm

# Install system dependencies for PHP extensions and MySQL client
RUN apt-get update && apt-get install -y \
    default-mysql-client \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    libicu-dev \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions needed by Laravel
RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) \
    pdo_mysql \
    gd \
    zip \
    bcmath \
    intl \
    opcache \
    pcntl

# Install Redis extension via PECL
RUN pecl install redis && docker-php-ext-enable redis

# Install Composer (already in base image, but ensure latest)
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Install Node.js 22 via nvm (for Vite/asset compilation)
ENV NVM_DIR=/usr/local/share/nvm
RUN bash -c "source $NVM_DIR/nvm.sh && nvm install 22 && nvm alias default 22"

# Zscaler cert (optional — no-op if file doesn't exist)
COPY ./zscaler.cr[t] /tmp/
RUN if [ -f /tmp/zscaler.crt ]; then \
      cp /tmp/zscaler.crt /usr/local/share/ca-certificates/zscaler.crt && \
      update-ca-certificates; \
    fi
