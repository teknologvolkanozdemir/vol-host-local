#!/bin/bash
set -e

sudo DEBIAN_FRONTEND=noninteractive apt purge -y volhostlocal
sudo DEBIAN_FRONTEND=noninteractive apt autoremove -y
