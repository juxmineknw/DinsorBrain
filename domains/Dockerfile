FROM php:8.4-cli

# ติดตั้ง extension ที่ Laravel ใช้
RUN apt-get update && apt-get install -y \
    git unzip libpng-dev libonig-dev libzip-dev \
    && docker-php-ext-install pdo pdo_mysql mbstring gd zip

# เพิ่ม upload limit ของ PHP
RUN echo "upload_max_filesize = 50M" > /usr/local/etc/php/conf.d/uploads.ini \
    && echo "post_max_size = 50M" >> /usr/local/etc/php/conf.d/uploads.ini \
    && echo "memory_limit = 256M" >> /usr/local/etc/php/conf.d/uploads.ini

# ติดตั้ง Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# คัดลอกโค้ด Laravel เข้า image
COPY . /var/www

# ติดตั้ง dependency (ถ้ารันซ้ำแล้ว vendor มีอยู่จะใช้ cache)
RUN composer install --no-interaction --prefer-dist --optimize-autoloader

# ควรมี .env และ APP_KEY อยู่แล้วจากตอนสร้าง project
RUN php artisan config:cache || true

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
