FROM php:8.2-apache

# Install MySQL PDO + mbstring extensions
RUN docker-php-ext-install pdo_mysql mysqli

# Enable Apache modules required by .htaccess (clean URLs, security headers, GZIP, caching)
RUN a2enmod rewrite headers deflate expires

# Set PHP timezone to Asia/Karachi and sensible production defaults
RUN { \
    echo "date.timezone = Asia/Karachi"; \
    echo "upload_max_filesize = 10M"; \
    echo "post_max_size = 12M"; \
    echo "display_errors = Off"; \
    echo "log_errors = On"; \
    echo "error_log = /proc/self/fd/2"; \
} > /usr/local/etc/php/conf.d/campus-copilot.ini

# Allow .htaccess overrides in /var/www/html
RUN printf '<Directory /var/www/html>\n\tOptions -Indexes +FollowSymLinks\n\tAllowOverride All\n\tRequire all granted\n</Directory>\n' \
    > /etc/apache2/conf-available/campus-copilot.conf \
    && a2enconf campus-copilot

# Copy application code into Apache document root
WORKDIR /var/www/html
COPY campus-copilot/ /var/www/html/

# Copy container startup & idempotent DB bootstrap scripts
COPY docker/init_db.php /usr/local/bin/init_db.php
COPY docker/start.sh /usr/local/bin/start.sh

# Normalize line endings (in case built from Windows) and set permissions
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh \
    && mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html/uploads

EXPOSE 8080
CMD ["/usr/local/bin/start.sh"]
