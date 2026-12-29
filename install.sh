#!/bin/bash
set -e

sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y python3 python3-gi gir1.2-gtk-3.0 apache2 mariadb-server php php-mysql php-sqlite3 php-mbstring php-xml php-curl php-zip php-intl php-imagick php-opcache php-redis php-gd php-bcmath php-exif acl phpmyadmin postfix dovecot-core dovecot-imapd roundcube roundcube-sqlite3 sqlite3 openssl pkexec curl wget

DEB_FILE="/tmp/volhostlocal_5.0.0_all.deb"
wget -qO "$DEB_FILE" "https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v5.0.0/volhostlocal_5.0.0_all.deb"
sudo DEBIAN_FRONTEND=noninteractive apt install -y "$DEB_FILE"
rm -f "$DEB_FILE"
sudo /usr/share/volhostlocal/scripts/setup-services.sh
