#!/bin/bash
set -e

mkdir -p /var/lib/volhostlocal /var/www/users /var/mail/vhosts
python3 /usr/share/volhostlocal/core/db_manager.py
chown -R www-data:www-data /var/lib/volhostlocal
chmod 775 /var/lib/volhostlocal
chmod 664 /var/lib/volhostlocal/volhostlocal.db

if ! id -u vmail >/dev/null 2>&1; then
    groupadd -g 5000 vmail
    useradd -g vmail -u 5000 vmail -d /var/mail/vhosts -s /usr/sbin/nologin
fi
chown -R vmail:vmail /var/mail/vhosts

cat << 'SUDOERS' > /etc/sudoers.d/volhostlocal
www-data ALL=(ALL) NOPASSWD: /usr/share/volhostlocal/scripts/sys_helper.sh
SUDOERS
chmod 440 /etc/sudoers.d/volhostlocal

for DOMAIN in volhost.vol kullanici.vol phpmyadmin.vol webmail.vol; do
    if ! grep -qE "\s${DOMAIN}(\s|$)" /etc/hosts; then
        echo "127.0.0.1 ${DOMAIN}" >> /etc/hosts
    fi
done

cat << 'VHOST_ADMIN' > /etc/apache2/sites-available/volhost.vol.conf
<VirtualHost *:80>
    ServerName volhost.vol
    DocumentRoot /usr/share/volhostlocal/web/admin
    <Directory /usr/share/volhostlocal/web/admin>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
VHOST_ADMIN

cat << 'VHOST_USER' > /etc/apache2/sites-available/kullanici.vol.conf
<VirtualHost *:80>
    ServerName kullanici.vol
    DocumentRoot /usr/share/volhostlocal/web/user
    <Directory /usr/share/volhostlocal/web/user>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
VHOST_USER

cat << 'VHOST_PMA' > /etc/apache2/sites-available/phpmyadmin.vol.conf
<VirtualHost *:80>
    ServerName phpmyadmin.vol
    DocumentRoot /usr/share/phpmyadmin
    <Directory /usr/share/phpmyadmin>
        Options FollowSymLinks
        DirectoryIndex index.php
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
VHOST_PMA

cat << 'VHOST_MAIL' > /etc/apache2/sites-available/webmail.vol.conf
<VirtualHost *:80>
    ServerName webmail.vol
    DocumentRoot /usr/share/roundcube
    <Directory /usr/share/roundcube>
        Options +FollowSymLinks
        DirectoryIndex index.php
        AllowOverride All
        Require all granted
    </Directory>
    <Directory /var/lib/roundcube>
        Options +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
VHOST_MAIL

postconf -e "myhostname = developer.vol"
postconf -e "mydestination = localhost"
postconf -e "virtual_mailbox_domains = hash:/etc/postfix/vhosts"
postconf -e "virtual_mailbox_base = /var/mail/vhosts"
postconf -e "virtual_mailbox_maps = hash:/etc/postfix/vmaps"
postconf -e "virtual_minimum_uid = 100"
postconf -e "virtual_uid_maps = static:5000"
postconf -e "virtual_gid_maps = static:5000"
postconf -e "smtpd_sasl_type = dovecot"
postconf -e "smtpd_sasl_path = private/auth"
postconf -e "smtpd_sasl_auth_enable = yes"

cat << 'DOVE_SQL' > /etc/dovecot/conf.d/99-volhostlocal.conf
mail_location = maildir:/var/mail/vhosts/%d/%n/Maildir
passdb {
  driver = passwd-file
  args = scheme=SHA512-CRYPT username_format=%u /etc/dovecot/users
}
userdb {
  driver = passwd-file
  args = username_format=%u /etc/dovecot/users
}
service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
}
disable_plaintext_auth = no
ssl = no
DOVE_SQL

if [ -f /etc/roundcube/config.inc.php ]; then
    sed -i "s|\$config\['default_host'\] = .*|\$config['default_host'] = 'localhost';|g" /etc/roundcube/config.inc.php
    sed -i "s|\$config\['smtp_server'\] = .*|\$config['smtp_server'] = 'localhost';|g" /etc/roundcube/config.inc.php
    sed -i "s|\$config\['smtp_port'\] = .*|\$config['smtp_port'] = 25;|g" /etc/roundcube/config.inc.php
fi

/usr/share/volhostlocal/scripts/sys_helper.sh sync-mail

a2dissite volhostlocal.local.conf >/dev/null 2>&1 || true
rm -f /etc/apache2/sites-available/volhostlocal.local.conf
sed -i '/volhostlocal.local/d' /etc/hosts

a2enmod rewrite >/dev/null 2>&1 || true
a2ensite volhost.vol.conf kullanici.vol.conf phpmyadmin.vol.conf webmail.vol.conf >/dev/null

systemctl enable apache2 mariadb postfix dovecot >/dev/null 2>&1 || true
systemctl restart apache2 mariadb postfix dovecot
