#!/bin/bash

ACTION="$1"
DOMAIN="$2"
DOCROOT="/var/www/$DOMAIN"

if [ "$EUID" -ne 0 ]; then
    echo "Bu betik root yetkisi ile çalıştırılmalıdır."
    exit 1
fi

if [ "$ACTION" = "create" ] && [ -n "$DOMAIN" ]; then
    mkdir -p "$DOCROOT"
    cat << INDEX > "$DOCROOT/index.php"
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>$DOMAIN - VolHostLocal</title>
</head>
<body style="font-family: sans-serif; padding: 40px;">
    <h1>$DOMAIN</h1>
    <p>Yerel web alanı başarıyla oluşturuldu. Dosyalarınızı <strong>$DOCROOT</strong> dizinine yükleyebilirsiniz.</p>
</body>
</html>
INDEX

    chown -R www-data:www-data "$DOCROOT"
    chmod -R 2775 "$DOCROOT"
    setfacl -R -m u::rwx,g::rwx,o::rwx "$DOCROOT" >/dev/null 2>&1 || true
    setfacl -R -d -m u::rwx,g::rwx,o::rwx "$DOCROOT" >/dev/null 2>&1 || true

    cat << VHOST > "/etc/apache2/sites-available/$DOMAIN.conf"
<VirtualHost *:80>
    ServerName $DOMAIN
    DocumentRoot $DOCROOT
    <Directory $DOCROOT>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/${DOMAIN}_error.log
    CustomLog \${APACHE_LOG_DIR}/${DOMAIN}_access.log combined
</VirtualHost>
VHOST

    if ! grep -q "127.0.0.1 $DOMAIN" /etc/hosts; then
        echo "127.0.0.1 $DOMAIN" >> /etc/hosts
    fi

    a2ensite "$DOMAIN.conf" >/dev/null 2>&1
    systemctl reload apache2
    echo "Yerel alan adı oluşturuldu: http://$DOMAIN"

elif [ "$ACTION" = "delete" ] && [ -n "$DOMAIN" ] && [ "$DOMAIN" != "volhostlocal.local" ]; then
    a2dissite "$DOMAIN.conf" >/dev/null 2>&1 || true
    rm -f "/etc/apache2/sites-available/$DOMAIN.conf"
    rm -rf "$DOCROOT"
    sed -i "/127.0.0.1 $DOMAIN/d" /etc/hosts
    systemctl reload apache2
    echo "Yerel alan adı ve dosyaları silindi: $DOMAIN"
fi
