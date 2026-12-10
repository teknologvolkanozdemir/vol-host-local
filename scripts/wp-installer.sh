#!/bin/bash

DOMAIN="$1"
DB_NAME="$2"
DB_USER="$3"
DB_PASS="$4"
SITE_TITLE="$5"
ADMIN_USER="$6"
ADMIN_PASS="$7"
ADMIN_EMAIL="$8"

DOCROOT="/var/www/$DOMAIN"

if [ "$EUID" -ne 0 ]; then
    echo "Bu betik root yetkisi ile çalıştırılmalıdır."
    exit 1
fi

mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
mysql -e "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';"
mysql -e "FLUSH PRIVILEGES;"

mkdir -p "$DOCROOT"
cd /tmp || exit 1
rm -rf /tmp/wordpress /tmp/latest-tr_TR.tar.gz
wget -q https://tr.wordpress.org/latest-tr_TR.tar.gz
tar -xzf latest-tr_TR.tar.gz
cp -r wordpress/* "$DOCROOT/"
rm -rf /tmp/wordpress /tmp/latest-tr_TR.tar.gz

cp "$DOCROOT/wp-config-sample.php" "$DOCROOT/wp-config.php"
sed -i "s/database_name_here/$DB_NAME/g" "$DOCROOT/wp-config.php"
sed -i "s/username_here/$DB_USER/g" "$DOCROOT/wp-config.php"
sed -i "s/password_here/$DB_PASS/g" "$DOCROOT/wp-config.php"

SALTS=$(curl -s https://api.wordpress.org/secret-key/1.1/salt/)
if [ -n "$SALTS" ]; then
    printf '%s\n' "g/put your unique phrase here/d" a "$SALTS" . w | ed -s "$DOCROOT/wp-config.php" >/dev/null 2>&1
fi

echo "define('FS_METHOD', 'direct');" >> "$DOCROOT/wp-config.php"

chown -R www-data:www-data "$DOCROOT"
chmod -R 755 "$DOCROOT"

curl -s -X POST "http://127.0.0.1/wp-admin/install.php?step=2" \
    -H "Host: $DOMAIN" \
    --data-urlencode "weblog_title=$SITE_TITLE" \
    --data-urlencode "user_name=$ADMIN_USER" \
    --data-urlencode "admin_password=$ADMIN_PASS" \
    --data-urlencode "admin_password2=$ADMIN_PASS" \
    --data-urlencode "admin_email=$ADMIN_EMAIL" \
    --data-urlencode "blog_public=1" >/dev/null 2>&1

echo "WordPress kurulumu ve yönetici hesabı tamamlandı: http://$DOMAIN"
