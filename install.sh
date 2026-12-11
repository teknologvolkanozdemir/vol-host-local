#!/bin/bash
set -e

sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y python3 python3-gi gir1.2-gtk-3.0 apache2 mariadb-server php php-mysql php-sqlite3 php-mbstring php-xml php-curl php-zip php-intl phpmyadmin postfix dovecot-core dovecot-imapd roundcube roundcube-sqlite3 sqlite3 pkexec wget

DEB_FILE="/tmp/volhostlocal_1.0.1_all.deb"
wget -qO "$DEB_FILE" "https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.1/volhostlocal_1.0.1_all.deb"
sudo DEBIAN_FRONTEND=noninteractive apt install -y "$DEB_FILE"
rm -f "$DEB_FILE"
