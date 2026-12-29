#!/bin/bash
set -e

mkdir -p /var/lib/volhostlocal /var/www/users /var/mail/vhosts /etc/dovecot /etc/postfix
chmod -R 755 /usr/share/volhostlocal/web 2>/dev/null || true

python3 -c '
import sqlite3
conn = sqlite3.connect("/var/lib/volhostlocal/volhostlocal.db")
c = conn.cursor()
c.execute("CREATE TABLE IF NOT EXISTS admin_auth (id INTEGER PRIMARY KEY, username TEXT UNIQUE, password_hash TEXT)")
c.execute("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE, password_hash TEXT, max_sites INTEGER DEFAULT 5, max_emails INTEGER DEFAULT 10, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)")
c.execute("CREATE TABLE IF NOT EXISTS sites (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, domain TEXT UNIQUE, doc_root TEXT, db_name TEXT, db_user TEXT, db_pass TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)")
c.execute("CREATE TABLE IF NOT EXISTS mailboxes (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, site_id INTEGER, email_address TEXT UNIQUE, password_hash TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)")
conn.commit()
conn.close()
'

chown -R www-data:www-data /var/lib/volhostlocal
chmod 775 /var/lib/volhostlocal
chmod 664 /var/lib/volhostlocal/volhostlocal.db

if ! id -u vmail >/dev/null 2>&1; then
    groupadd -g 5000 vmail
    useradd -g vmail -u 5000 vmail -d /var/mail/vhosts -m -s /usr/sbin/nologin
fi
chown -R vmail:vmail /var/mail/vhosts

touch /etc/dovecot/users /etc/postfix/vhosts /etc/postfix/vmaps
chmod 640 /etc/dovecot/users
chown root:dovecot /etc/dovecot/users
postmap /etc/postfix/vhosts
postmap /etc/postfix/vmaps

DOVE_VER=$(dovecot --version 2>/dev/null | awk '{print $1}')
DOVE_MAJOR=$(printf '%s' "$DOVE_VER" | cut -d. -f1)
DOVE_MINOR=$(printf '%s' "$DOVE_VER" | cut -d. -f2)

if [ "${DOVE_MAJOR:-2}" -gt 2 ] || { [ "${DOVE_MAJOR:-2}" -eq 2 ] && [ "${DOVE_MINOR:-4}" -ge 4 ]; }; then
cat << 'DOVE_SQL' > /etc/dovecot/conf.d/99-volhostlocal.conf
dovecot_config_version = 2.4.0
dovecot_storage_version = 2.4.0

mail_driver = maildir
mail_home = /var/mail/vhosts/%{user | domain}/%{user | username}
mail_path = /var/mail/vhosts/%{user | domain}/%{user | username}/Maildir
mail_inbox_path = /var/mail/vhosts/%{user | domain}/%{user | username}/Maildir
mail_uid = vmail
mail_gid = vmail

passdb passwd-file {
  default_password_scheme = SHA512-CRYPT
  passwd_file_path = /etc/dovecot/users
}

userdb passwd-file {
  passwd_file_path = /etc/dovecot/users
}

service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
}

auth_allow_cleartext = yes
ssl = no
DOVE_SQL
else
cat << 'DOVE_SQL_23' > /etc/dovecot/conf.d/99-volhostlocal.conf
mail_location = maildir:/var/mail/vhosts/%d/%n/Maildir
mail_uid = vmail
mail_gid = vmail

passdb {
  driver = passwd-file
  args = scheme=SHA512-CRYPT /etc/dovecot/users
}

userdb {
  driver = passwd-file
  args = /etc/dovecot/users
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
DOVE_SQL_23
fi

postconf -e "inet_interfaces = loopback-only"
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

if [ -f /etc/roundcube/config.inc.php ]; then
    mkdir -p /var/lib/roundcube/db
    if [ ! -f /var/lib/roundcube/db/sqlite.db ] && [ -f /usr/share/roundcube/SQL/sqlite.initial.sql ]; then
        sqlite3 /var/lib/roundcube/db/sqlite.db < /usr/share/roundcube/SQL/sqlite.initial.sql
    fi
    chown -R www-data:www-data /var/lib/roundcube/db /var/log/roundcube /var/lib/roundcube/temp 2>/dev/null || true
    if ! grep -q "sqlite:////var/lib/roundcube/db/sqlite.db" /etc/roundcube/config.inc.php; then
        echo "\$config['db_dsnw'] = 'sqlite:////var/lib/roundcube/db/sqlite.db?mode=0646';" >> /etc/roundcube/config.inc.php
    fi
    sed -i "s|\$config\['default_host'\] = .*|\$config['default_host'] = 'localhost';|g" /etc/roundcube/config.inc.php
    sed -i "s|\$config\['smtp_server'\] = .*|\$config['smtp_server'] = 'localhost';|g" /etc/roundcube/config.inc.php
    sed -i "s|\$config\['smtp_port'\] = .*|\$config['smtp_port'] = 25;|g" /etc/roundcube/config.inc.php
fi

cat << 'APACHE_CONF' > /etc/apache2/sites-available/volhostlocal-core.conf
<VirtualHost *:80>
    ServerName volhost.vol
    DocumentRoot /usr/share/volhostlocal/web/admin
    <Directory /usr/share/volhostlocal/web/admin>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>

<VirtualHost *:80>
    ServerName kullanici.vol
    DocumentRoot /usr/share/volhostlocal/web/user
    <Directory /usr/share/volhostlocal/web/user>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>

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

<VirtualHost *:80>
    ServerName webmail.vol
    DocumentRoot /usr/share/roundcube
    <Directory /usr/share/roundcube>
        Options +FollowSymLinks
        AllowOverride All
        DirectoryIndex index.php
        Require all granted
    </Directory>
</VirtualHost>
APACHE_CONF

for domain in volhost.vol kullanici.vol phpmyadmin.vol webmail.vol; do
    grep -q "127.0.0.1 $domain" /etc/hosts || echo "127.0.0.1 $domain" >> /etc/hosts
done

PHP_MOD=$(ls /etc/apache2/mods-available/php*.load 2>/dev/null | head -n 1 | xargs -r basename -s .load)
[ -n "$PHP_MOD" ] && a2enmod "$PHP_MOD" >/dev/null 2>&1 || true
a2enmod rewrite >/dev/null 2>&1 || true
a2ensite volhostlocal-core.conf >/dev/null 2>&1 || true

if ! grep -q "www-data ALL=(ALL) NOPASSWD: /usr/share/volhostlocal/scripts/sys_helper.sh" /etc/sudoers.d/volhostlocal 2>/dev/null; then
    echo "www-data ALL=(ALL) NOPASSWD: /usr/share/volhostlocal/scripts/sys_helper.sh" > /etc/sudoers.d/volhostlocal
    chmod 440 /etc/sudoers.d/volhostlocal
fi

systemctl enable apache2 mariadb postfix dovecot >/dev/null 2>&1 || true
a2enmod ssl rewrite >/dev/null 2>&1 || true
for ssl_conf in /etc/apache2/sites-enabled/*-ssl.conf; do if [ -f "$ssl_conf" ]; then cert_path=$(awk '/SSLCertificateFile/ {print $2; exit}' "$ssl_conf"); if [ -n "$cert_path" ] && [ ! -f "$cert_path" ]; then site_name=$(basename "$ssl_conf" .conf); a2dissite "$site_name" >/dev/null 2>&1 || true; rm -f "/etc/apache2/sites-available/${site_name}.conf"; fi; fi; done

if [ -f /etc/roundcube/config.inc.php ]; then
    sed -i '/smtp_host/d;/smtp_user/d;/smtp_pass/d' /etc/roundcube/config.inc.php 2>/dev/null || true
    printf "\n\$config['smtp_host'] = '127.0.0.1:25';\n\$config['smtp_user'] = '';\n\$config['smtp_pass'] = '';\n" >> /etc/roundcube/config.inc.php
    chown -R www-data:www-data /var/lib/roundcube /var/log/roundcube 2>/dev/null || true
fi

mkdir -p /var/lib/volhostlocal/updates
chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true

mkdir -p /var/www/users
chown -R www-data:www-data /var/www/users
find /var/www/users -type d -exec chmod 2775 {} + 2>/dev/null || true
find /var/www/users -type f -exec chmod 664 {} + 2>/dev/null || true
setfacl -R -m u:www-data:rwX,g:www-data:rwX /var/www/users 2>/dev/null || true
setfacl -R -d -m u:www-data:rwX,g:www-data:rwX /var/www/users 2>/dev/null || true
[ -n "${SUDO_USER:-}" ] && setfacl -R -m "u:${SUDO_USER}:rwX" -m "d:u:${SUDO_USER}:rwX" /var/www/users 2>/dev/null || true

mkdir -p /usr/share/volhostlocal
printf "<?php\nif (!defined('FS_METHOD')) { define('FS_METHOD', 'direct'); }\n" > /usr/share/volhostlocal/wp-direct.php
for c in /etc/php/*/apache2/conf.d /etc/php/*/cli/conf.d; do
    if [ -d "$c" ]; then
        printf "memory_limit = 512M\nupload_max_filesize = 256M\npost_max_size = 256M\nmax_execution_time = 300\nmax_input_vars = 5000\nopcache.enable = 1\nopcache.memory_consumption = 128\nopcache.max_accelerated_files = 10000\nopcache.revalidate_freq = 2\nauto_prepend_file = /usr/share/volhostlocal/wp-direct.php\n" > "$c/99-volhostlocal.ini"
    fi
done

mariadb -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA unix_socket OR mysql_native_password USING PASSWORD('root'); FLUSH PRIVILEGES;" 2>/dev/null || true

systemctl restart apache2 mariadb postfix dovecot || true
