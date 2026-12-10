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
cp scripts/wp-installer.sh "$PKG_DIR/usr/share/volhostlocal/scripts/"
chmod 755 "$PKG_DIR/usr/share/volhostlocal/scripts/"*.sh

cp -r web/* "$PKG_DIR/usr/share/volhostlocal/web/"

cat << 'DESKTOP' > "$PKG_DIR/usr/share/applications/volhostlocal.desktop"
[Desktop Entry]
Version=1.0
Type=Application
Name=VolHostLocal
Comment=Yerel Web Sunucusu ve Otomatik Uygulama Kurulum Yöneticisi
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
Depends: python3, python3-gi, gir1.2-gtk-3.0, apache2, mariadb-server, php, libapache2-mod-php, php-mysql, php-curl, php-gd, php-mbstring, php-xml, php-zip, phpmyadmin, wget, curl, ed, pkexec
Maintainer: Volkan Ozdemir <info@volkan-ozdemir.com.tr>
Description: Raspberry Pi OS ve Debian tabanli sistemler icin yerel web sunucusu yonetim paneli ve tek tikla uygulama kurucusu.
CONTROL

cat << 'POSTINST' > "$PKG_DIR/DEBIAN/postinst"
#!/bin/bash
set -e

mkdir -p /var/www/volhostlocal
cp -r /usr/share/volhostlocal/web/* /var/www/volhostlocal/
chown -R www-data:www-data /var/www/volhostlocal
chmod -R 755 /var/www/volhostlocal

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

if ! grep -q "127.0.0.1 volhostlocal.local" /etc/hosts; then
    echo "127.0.0.1 volhostlocal.local" >> /etc/hosts
fi

cat << 'SUDOERS' > /etc/sudoers.d/volhostlocal
www-data ALL=(root) NOPASSWD: /usr/share/volhostlocal/scripts/vhost-manager.sh, /usr/share/volhostlocal/scripts/wp-installer.sh
SUDOERS
chmod 440 /etc/sudoers.d/volhostlocal

if [ -f /etc/phpmyadmin/apache.conf ] && [ ! -e /etc/apache2/conf-available/phpmyadmin.conf ]; then
    ln -s /etc/phpmyadmin/apache.conf /etc/apache2/conf-available/phpmyadmin.conf
fi
a2enconf phpmyadmin >/dev/null 2>&1 || true
a2enmod rewrite >/dev/null 2>&1 || true
a2ensite volhostlocal.local.conf >/dev/null 2>&1 || true
systemctl enable apache2 mariadb >/dev/null 2>&1 || true
systemctl restart apache2 mariadb >/dev/null 2>&1 || true

mysql -u root -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD('root'); FLUSH PRIVILEGES;" >/dev/null 2>&1 || true

exit 0
POSTINST
chmod 755 "$PKG_DIR/DEBIAN/postinst"

cat << 'PRERM' > "$PKG_DIR/DEBIAN/prerm"
#!/bin/bash
set -e

a2dissite volhostlocal.local.conf >/dev/null 2>&1 || true
rm -f /etc/apache2/sites-available/volhostlocal.local.conf
rm -f /etc/sudoers.d/volhostlocal
sed -i "/127.0.0.1 volhostlocal.local/d" /etc/hosts
systemctl reload apache2 >/dev/null 2>&1 || true

exit 0
PRERM
chmod 755 "$PKG_DIR/DEBIAN/prerm"

dpkg-deb --build "$PKG_DIR" volhostlocal_1.0.0_all.deb
rm -rf "$PKG_DIR"
echo "Paket hazir: volhostlocal_1.0.0_all.deb"
