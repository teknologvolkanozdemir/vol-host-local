#!/bin/bash

DIRECTORY="$(dirname "$(dirname "$( cd "$(dirname "$0")" >/dev/null 2>&1 ; pwd -P )")")"
if [ -f "${DIRECTORY}/api" ]; then
    source "${DIRECTORY}/api"
fi

echo "VolHostLocal sistemden kaldırılıyor..."

sudo apt-get purge -y volhostlocal || exit 1
sudo apt-get autoremove -y

echo "VolHostLocal başarıyla kaldırıldı."
