FROM php:8.2-apache

# Install ekstensi mysql
RUN docker-php-ext-install pdo pdo_mysql

# Enable apache rewrite
RUN a2enmod rewrite

# Copy project ke web root
COPY . /var/www/html/

# Set permission
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80