FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libsqlite3-dev \
 && docker-php-ext-install pdo_mysql pdo_sqlite \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod headers rewrite \
 && sed -ri '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
# Deploy only runtime files: no scripts, reverse-proxy configs, secrets or README in webroot.
WORKDIR /var/www/html
COPY .htaccess index.php install.php ./
COPY app/ ./app/
COPY assets/ ./assets/
COPY storage/.htaccess ./storage/.htaccess
COPY storage/uploads/.htaccess ./storage/uploads/.htaccess
COPY storage/uploads/.keep ./storage/uploads/.keep
COPY storage/database/.htaccess ./storage/database/.htaccess
COPY storage/database/.keep ./storage/database/.keep
RUN printf 'upload_max_filesize=100M\npost_max_size=310M\nmax_file_uploads=10\nmax_input_time=600\nmax_execution_time=120\n' > /usr/local/etc/php/conf.d/bugboard-uploads.ini \
 && chown -R www-data:www-data /var/www/html/storage
EXPOSE 80
