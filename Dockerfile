# Imagen para desplegar en Render (o cualquier servicio con Docker).
# PHP 8.3 + Apache. OpenSSL ya viene compilado en la imagen oficial.
FROM php:8.3-apache

# Extensiones: zip (empaquetar llaves) y pdo_mysql (MySQL / MariaDB / TiDB).
# ca-certificates: necesario para la conexión TLS con TiDB Cloud.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libzip-dev ca-certificates \
 && docker-php-ext-install zip pdo_mysql \
 && rm -rf /var/lib/apt/lists/*

# Configuración de producción: sin errores en pantalla (romperían las respuestas JSON).
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'expose_php = Off\ndate.timezone = America/Mexico_City\n' > "$PHP_INI_DIR/conf.d/pki.ini"

# Render indica el puerto en la variable PORT (10000 por defecto).
# La raíz web es public/: src/, config/ y app/ quedan fuera del alcance del navegador.
ENV PORT=10000 \
    APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri 's!Listen 80$!Listen ${PORT}!' /etc/apache2/ports.conf \
 && sed -ri 's!<VirtualHost \*:80>!<VirtualHost *:${PORT}>!' /etc/apache2/sites-available/000-default.conf \
 && echo 'ServerName localhost' > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername

COPY --chown=www-data:www-data . /var/www/html/

EXPOSE 10000
