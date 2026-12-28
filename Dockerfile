FROM php:8.2-apache

# Install PDO MySQL extension and enable Apache rewrite module
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite

# Set PHP timezone to Thailand (+07:00)
RUN echo "date.timezone = Asia/Bangkok" > /usr/local/etc/php/conf.d/timezone.ini

# Configure Apache DocumentRoot to /var/www/html/public and enable AllowOverride All for .htaccess routing
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf '<Directory /var/www/html/public>\n    Options -Indexes +FollowSymLinks\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/siamfilm.conf \
    && a2enconf siamfilm

WORKDIR /var/www/html
COPY . /var/www/html

# Ensure Apache listens on Railway's $PORT (defaults to 80 locally)
EXPOSE 80
CMD sh -c 'PORT=${PORT:-80}; sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf; sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground'