# Image du calendrier : PHP 8.3 + Apache (curl, mbstring, iconv, fileinfo, simplexml sont déjà inclus)
FROM php:8.3-apache

# Réglages PHP : erreurs dans le journal, jamais à l'écran ; envois de fichiers jusqu'à 12 Mo
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'upload_max_filesize=12M\npost_max_size=13M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/calendrier.ini" \
 && a2enmod rewrite headers \
 && sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
 && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-enabled/calendrier.conf

# Dossier des données HORS de la racine web (/var/www/html) ; le volume Docker reprend ces droits
RUN mkdir -p /var/www/calendrier-donnees && chown www-data:www-data /var/www/calendrier-donnees
VOLUME /var/www/calendrier-donnees

COPY --chown=root:root . /var/www/html/
