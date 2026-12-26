FROM php:8.4-apache
WORKDIR /srv/community
RUN php -r 'foreach(["pdo_sqlite","mbstring","curl","session"] as $m) if(!extension_loaded($m)) exit(1);' \
 && sed -i 's|/var/www/html|/srv/community/public|g' /etc/apache2/sites-available/000-default.conf \
 && printf '%s\n' '<Directory "/srv/community/public">' 'Options -Indexes' 'AllowOverride None' 'Require all granted' '</Directory>' > /etc/apache2/conf-available/community.conf \
 && a2enconf community \
 && mkdir -p var && chown www-data:www-data var && chmod 700 var
COPY app/ app/
COPY public/ public/
COPY bin/ bin/
COPY LICENSE .
VOLUME /srv/community/var
