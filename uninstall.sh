#!/bin/bash

DIRECTORY="$(dirname "$(dirname "$( cd "$(dirname "$0")" >/dev/null 2>&1 ; pwd -P )")")"
if [ -f "${DIRECTORY}/api" ]; then
    source "${DIRECTORY}/api"
fi

echo "VolHostLocal ve tüm sunucu bileşenleri sistemden kaldırılıyor..."

sudo systemctl stop apache2 mariadb >/dev/null 2>&1 || true
sudo killall -9 apt apt-get dpkg >/dev/null 2>&1 || true
sudo rm -f /var/lib/dpkg/lock-frontend /var/lib/dpkg/lock /var/cache/apt/archives/lock
sudo dpkg --configure -a >/dev/null 2>&1 || true

sudo DEBIAN_FRONTEND=noninteractive apt-get purge -y volhostlocal phpmyadmin mariadb-server mariadb-client apache2 || exit 1
sudo DEBIAN_FRONTEND=noninteractive apt-get autoremove -y

sudo rm -rf /var/www /var/lib/mysql /usr/share/volhostlocal /etc/sudoers.d/volhostlocal
sudo rm -f /etc/apache2/sites-available/*.local.conf /etc/apache2/sites-enabled/*.local.conf /etc/apache2/conf-enabled/phpmyadmin.conf
sudo rm -f /etc/php/*/apache2/conf.d/99-volhostlocal.ini
sudo sed -i '/\.local$/d' /etc/hosts

for USER_HOME in /home/*; do
    if [ -d "$USER_HOME/.config/autostart" ]; then
        sudo rm -f "$USER_HOME/.config/autostart/volhostlocal.desktop"
    fi
done

echo "VolHostLocal ve tüm kalıntıları başarıyla kaldırıldı."