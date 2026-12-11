#!/bin/bash

PKG_DIR="debian"
rm -rf "$PKG_DIR"
mkdir -p "$PKG_DIR/DEBIAN"
mkdir -p "$PKG_DIR/usr/bin"
mkdir -p "$PKG_DIR/usr/share/applications"
mkdir -p "$PKG_DIR/usr/share/volhostlocal/scripts"
mkdir -p "$PKG_DIR/usr/share/volhostlocal/web"

cp bin/volhostlocal "$PKG_DIR/usr/bin/volhostlocal"
chmod 755 "$PKG_DIR/usr/bin/volhostlocal"

cp scripts/vhost-manager.sh "$PKG_DIR/usr/share/volhostlocal/scripts/"
chmod 755 "$PKG_DIR/usr/share/volhostlocal/scripts/vhost-manager.sh"

cp -r web/* "$PKG_DIR/usr/share/volhostlocal/web/"

cat << 'DESKTOP' > "$PKG_DIR/usr/share/applications/volhostlocal.desktop"
[Desktop Entry]
Version=1.0
Type=Application
Name=VolHostLocal
Comment=Yerel Web Sunucusu ve Alan Adı Yöneticisi
Exec=/usr/bin/volhostlocal
Icon=network-server
Terminal=false
Categories=Development;WebDevelopment;System;
DESKTOP

cat << 'CONTROL' > "$PKG_DIR/DEBIAN/control"
Package: volhostlocal
Version: 1.0.0
Section: web
Priority: optional
Architecture: all
Depends: python3, python3-gi, gir1.2-gtk-3.0, apache2, mariadb-server, php, libapache2-mod-php, php-mysql, php-curl, php-gd, php-mbstring, php-xml, php-zip, php-intl, php-bcmath, php-imagick, phpmyadmin, acl, pkexec
Maintainer: Volkan Ozdemir <info@volkan-ozdemir.com.tr>
Description: Raspberry Pi OS ve Debian tabanli sistemler icin yerel web sunucusu ve alan adi yonetim paneli.
CONTROL

cat << 'POSTINST' > "$PKG_DIR/DEBIAN/postinst"
#!/bin/bash
set -e

mkdir -p /var/www/html /var/www/volhostlocal /usr/share/volhostlocal
mkdir -p /etc/apache2/conf-available /etc/apache2/conf-enabled /etc/apache2/sites-available /etc/apache2/sites-enabled
cp -r /usr/share/volhostlocal/web/* /var/www/volhostlocal/

for U in $(awk -F: '$3 >= 1000 && $3 < 65534 {print $1}' /etc/passwd); do
    usermod -aG www-data "$U" >/dev/null 2>&1 || true
done

chown -R www-data:www-data /var/www
chmod -R 2775 /var/www
setfacl -R -m u::rwx,g::rwx,o::rwx /var/www >/dev/null 2>&1 || true
setfacl -R -d -m u::rwx,g::rwx,o::rwx /var/www >/dev/null 2>&1 || true

cat << 'WPDIRECT' > /usr/share/volhostlocal/wp-direct.php
<?php
if (!defined('FS_METHOD')) {
    define('FS_METHOD', 'direct');
}
WPDIRECT
chmod 644 /usr/share/volhostlocal/wp-direct.php

for CONF_DIR in /etc/php/*/apache2/conf.d; do
    if [ -d "$CONF_DIR" ]; then
        cat << 'PHPINI' > "$CONF_DIR/99-volhostlocal.ini"
auto_prepend_file = /usr/share/volhostlocal/wp-direct.php
upload_max_filesize = 128M
post_max_size = 128M
memory_limit = 256M
max_execution_time = 300
PHPINI
    fi
done

cat << 'DEFAULTVHOST' > /etc/apache2/sites-available/000-default.conf
<VirtualHost *:80>
    ServerAdmin webmaster@localhost
    DocumentRoot /var/www/html
    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
DEFAULTVHOST

cat << 'VHOST' > /etc/apache2/sites-available/volhostlocal.local.conf
<VirtualHost *:80>
    ServerName volhostlocal.local
    DocumentRoot /var/www/volhostlocal
    <Directory /var/www/volhostlocal>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/volhostlocal_error.log
    CustomLog ${APACHE_LOG_DIR}/volhostlocal_access.log combined
</VirtualHost>
VHOST

cat << 'PMACONF' > /etc/apache2/conf-available/phpmyadmin.conf
Alias /phpmyadmin /usr/share/phpmyadmin

<Directory /usr/share/phpmyadmin>
    Options SymLinksIfOwnerMatch
    DirectoryIndex index.php
    Require all granted

    <IfModule mod_php.c>
        php_admin_value upload_max_filesize 128M
        php_admin_value post_max_size 128M
        php_admin_value max_execution_time 300
    </IfModule>
</Directory>

<Directory /usr/share/phpmyadmin/templates>
    Require all denied
</Directory>
<Directory /usr/share/phpmyadmin/libraries>
    Require all denied
</Directory>
PMACONF

ln -sf /etc/apache2/conf-available/phpmyadmin.conf /etc/apache2/conf-enabled/phpmyadmin.conf
ln -sf /etc/apache2/sites-available/000-default.conf /etc/apache2/sites-enabled/000-default.conf
ln -sf /etc/apache2/sites-available/volhostlocal.local.conf /etc/apache2/sites-enabled/volhostlocal.local.conf

if ! grep -q "127.0.0.1 volhostlocal.local" /etc/hosts; then
    echo "127.0.0.1 volhostlocal.local" >> /etc/hosts
fi

cat << 'SUDOERS' > /etc/sudoers.d/volhostlocal
www-data ALL=(root) NOPASSWD: /usr/share/volhostlocal/scripts/vhost-manager.sh
SUDOERS
chmod 440 /etc/sudoers.d/volhostlocal

a2enmod rewrite >/dev/null 2>&1 || true
systemctl unmask apache2 mariadb >/dev/null 2>&1 || true
systemctl enable apache2 mariadb >/dev/null 2>&1 || true
systemctl restart apache2 mariadb >/dev/null 2>&1 || true

mysql -u root -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD('root'); FLUSH PRIVILEGES;" >/dev/null 2>&1 || true

exit 0
POSTINST
chmod 755 "$PKG_DIR/DEBIAN/postinst"

cat << 'PRERM' > "$PKG_DIR/DEBIAN/prerm"
#!/bin/bash
set -e

rm -f /etc/apache2/sites-enabled/volhostlocal.local.conf
rm -f /etc/apache2/sites-available/volhostlocal.local.conf
rm -f /etc/apache2/conf-enabled/phpmyadmin.conf
rm -f /etc/sudoers.d/volhostlocal
rm -f /etc/php/*/apache2/conf.d/99-volhostlocal.ini
rm -f /usr/share/volhostlocal/wp-direct.php
sed -i "/127.0.0.1 volhostlocal.local/d" /etc/hosts
systemctl reload apache2 >/dev/null 2>&1 || true

exit 0
PRERM
chmod 755 "$PKG_DIR/DEBIAN/prerm"

dpkg-deb --build "$PKG_DIR" volhostlocal_1.0.0_all.deb
rm -rf "$PKG_DIR"
echo "Paket hazir: volhostlocal_1.0.0_all.deb"
