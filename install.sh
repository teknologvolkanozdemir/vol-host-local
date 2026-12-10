#!/bin/bash

DIRECTORY="$(dirname "$(dirname "$( cd "$(dirname "$0")" >/dev/null 2>&1 ; pwd -P )")")"
if [ -f "${DIRECTORY}/api" ]; then
    source "${DIRECTORY}/api"
fi

echo "VolHostLocal ve sistem bağımlılıkları yükleniyor..."

sudo apt-get update
sudo apt-get install -y python3 python3-gi gir1.2-gtk-3.0 apache2 mariadb-server php libapache2-mod-php php-mysql php-curl php-gd php-mbstring php-xml php-zip phpmyadmin wget curl ed policykit-1 || exit 1

TMP_DEB="/tmp/volhostlocal_1.0.0_all.deb"
rm -f "$TMP_DEB"

wget -O "$TMP_DEB" "https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.0/volhostlocal_1.0.0_all.deb" || exit 1

sudo dpkg -i "$TMP_DEB" || sudo apt-get install -f -y || exit 1
rm -f "$TMP_DEB"

echo "VolHostLocal kurulumu başarıyla tamamlandı."
