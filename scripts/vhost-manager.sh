#!/bin/bash

ACTION="$1"
DOMAIN="$2"
DOCROOT="/var/www/$DOMAIN"
CONF_FILE="/etc/apache2/sites-available/$DOMAIN.conf"

if [ "$EUID" -ne 0 ]; then
    echo "Bu betik root yetkisi ile çalıştırılmalıdır."
    exit 1
fi

case "$ACTION" in
    create)
        if [ -z "$DOMAIN" ]; then
            echo "Alan adı belirtilmedi."
            exit 1
        fi
        mkdir -p "$DOCROOT"
        cat << VHOST > "$CONF_FILE"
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
        chown -R www-data:www-data "$DOCROOT"
        chmod -R 755 "$DOCROOT"
        a2ensite "$DOMAIN.conf" >/dev/null 2>&1
        systemctl reload apache2
        echo "Alan adı başarıyla oluşturuldu: http://$DOMAIN"
        ;;
    delete)
        if [ -z "$DOMAIN" ]; then
            echo "Alan adı belirtilmedi."
            exit 1
        fi
        a2dissite "$DOMAIN.conf" >/dev/null 2>&1
        rm -f "$CONF_FILE"
        sed -i "/127.0.0.1 $DOMAIN/d" /etc/hosts
        systemctl reload apache2
        echo "Alan adı kaldırıldı: $DOMAIN"
        ;;
    *)
        echo "Kullanım: $0 {create|delete} alanadi.local"
        exit 1
        ;;
esac
