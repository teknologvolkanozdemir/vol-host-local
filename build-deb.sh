#!/bin/bash
set -e

PKG_DIR="debian"
rm -rf "$PKG_DIR"
mkdir -p "$PKG_DIR/DEBIAN"
mkdir -p "$PKG_DIR/usr/bin"
mkdir -p "$PKG_DIR/usr/share/applications"
mkdir -p "$PKG_DIR/usr/share/volhostlocal/core"
mkdir -p "$PKG_DIR/usr/share/volhostlocal/scripts"
mkdir -p "$PKG_DIR/usr/share/volhostlocal/web"

cp bin/volhostlocal "$PKG_DIR/usr/bin/volhostlocal"
chmod 755 "$PKG_DIR/usr/bin/volhostlocal"

cp core/db_manager.py "$PKG_DIR/usr/share/volhostlocal/core/db_manager.py"
chmod 755 "$PKG_DIR/usr/share/volhostlocal/core/db_manager.py"

cp scripts/sys_helper.sh "$PKG_DIR/usr/share/volhostlocal/scripts/sys_helper.sh"
cp scripts/setup-services.sh "$PKG_DIR/usr/share/volhostlocal/scripts/setup-services.sh"
chmod 755 "$PKG_DIR/usr/share/volhostlocal/scripts/"*.sh

cp web/common.php "$PKG_DIR/usr/share/volhostlocal/web/common.php"
cp -r web/admin web/user "$PKG_DIR/usr/share/volhostlocal/web/"

cat << 'DESKTOP' > "$PKG_DIR/usr/share/applications/volhostlocal.desktop"
[Desktop Entry]
Version=1.0
Type=Application
Name=VolHostLocal
Comment=Yerel web sunucusu, cok kullanicili kontrol paneli ve yerel e-posta yonetim merkezi
Exec=/usr/bin/volhostlocal
Icon=network-server
Terminal=false
Categories=Development;System;
DESKTOP

cat << 'CONTROL' > "$PKG_DIR/DEBIAN/control"
Package: volhostlocal
Version: 5.0.0
Section: web
Priority: optional
Architecture: all
Depends: python3, python3-gi, gir1.2-gtk-3.0, apache2, mariadb-server, php, php-mysql, php-sqlite3, php-mbstring, php-xml, php-curl, php-zip, php-intl, php-imagick, php-opcache, php-redis, php-gd, php-bcmath, php-exif, acl, phpmyadmin, postfix, dovecot-core, dovecot-imapd, roundcube, roundcube-sqlite3, sqlite3, openssl, pkexec, curl, wget
Maintainer: Volkan Ozdemir <info@volkan-ozdemir.com.tr>
Description: Raspberry Pi OS icin cok kullanicili, kota yonetimli ve Roundcube webmail destekli yerel hosting kontrol paneli.
CONTROL

cat << 'POSTINST' > "$PKG_DIR/DEBIAN/postinst"
#!/bin/bash
set -e
/usr/share/volhostlocal/scripts/setup-services.sh
exit 0
POSTINST
chmod 755 "$PKG_DIR/DEBIAN/postinst"

dpkg-deb --build "$PKG_DIR" volhostlocal_5.0.0_all.deb
rm -rf "$PKG_DIR"
echo "Paket olusturuldu: volhostlocal_5.0.0_all.deb"
