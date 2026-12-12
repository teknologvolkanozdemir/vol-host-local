#!/bin/bash
set -e

ACTION="$1"
PARAM1="$2"
PARAM2="$3"
PARAM3="$4"

case "$ACTION" in
    create-site)
        DOMAIN="$PARAM1"
        USERNAME="$PARAM2"
        DOC_ROOT="/var/www/users/${USERNAME}/${DOMAIN}"
        mkdir -p "$DOC_ROOT"

        cat << HTML > "${DOC_ROOT}/index.php"
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<title>${DOMAIN} - VolHostLocal</title>
<style>
body { font-family: sans-serif; background: #f4f6f9; color: #1e293b; padding: 40px; }
.box { max-width: 680px; margin: 0 auto; background: #fff; padding: 32px; border-radius: 8px; border: 1px solid #cbd5e1; }
h1 { margin-top: 0; color: #0f172a; }
</style>
</head>
<body>
<div class="box">
<h1>${DOMAIN}</h1>
<p>Bu yerel web alanı <strong>VolHostLocal</strong> altyapısı üzerinde başarıyla oluşturulmuştur.</p>
<p>Hesap Sahibi: <strong>${USERNAME}</strong> | PHP Sürümü: <strong><?php echo phpversion(); ?></strong></p>
</div>
</body>
</html>
HTML

        chown -R www-data:www-data "/var/www/users/${USERNAME}"
        chmod -R 755 "/var/www/users/${USERNAME}"

        cat << VHOST > "/etc/apache2/sites-available/${DOMAIN}.conf"
<VirtualHost *:80>
    ServerName ${DOMAIN}
    ServerAlias www.${DOMAIN}
    DocumentRoot ${DOC_ROOT}
    <Directory ${DOC_ROOT}>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/${DOMAIN}_error.log
    CustomLog \${APACHE_LOG_DIR}/${DOMAIN}_access.log combined
</VirtualHost>
VHOST

        if ! grep -qE "\s${DOMAIN}(\s|$)" /etc/hosts; then
            echo "127.0.0.1 ${DOMAIN} www.${DOMAIN}" >> /etc/hosts
        fi

        a2ensite "${DOMAIN}.conf" >/dev/null
        systemctl reload apache2
        ;;

    delete-site)
        DOMAIN="$PARAM1"
        USERNAME="$PARAM2"
        a2dissite "${DOMAIN}.conf" >/dev/null 2>&1 || true
        rm -f "/etc/apache2/sites-available/${DOMAIN}.conf"
        rm -rf "/var/www/users/${USERNAME}/${DOMAIN}"
        sed -i "/ ${DOMAIN}/d" /etc/hosts
        systemctl reload apache2
        ;;

    create-db)
        DB_NAME="$PARAM1"
        DB_USER="$PARAM2"
        DB_PASS="$PARAM3"
        mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        mysql -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
        mysql -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';"
        mysql -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';"
        mysql -e "FLUSH PRIVILEGES;"
        ;;

    sync-mail)
        mkdir -p /var/mail/vhosts /etc/postfix /etc/dovecot
        sqlite3 -separator ' ' /var/lib/volhostlocal/volhostlocal.db "SELECT substr(email_address, instr(email_address, '@') + 1), 'OK' FROM mailboxes GROUP BY 1;" > /etc/postfix/vhosts 2>/dev/null || true
        sqlite3 /var/lib/volhostlocal/volhostlocal.db "SELECT email_address || ' ' || substr(email_address, instr(email_address, '@') + 1) || '/' || substr(email_address, 1, instr(email_address, '@') - 1) || '/Maildir/' FROM mailboxes;" > /etc/postfix/vmaps 2>/dev/null || true
        sqlite3 /var/lib/volhostlocal/volhostlocal.db "SELECT email_address || ':{SHA512-CRYPT}' || password_hash || ':5000:5000::/var/mail/vhosts/' || substr(email_address, instr(email_address, '@') + 1) || '/' || substr(email_address, 1, instr(email_address, '@') - 1) || '::' FROM mailboxes;" > /etc/dovecot/users 2>/dev/null || true; chmod 640 /etc/dovecot/users 2>/dev/null || true; chown root:dovecot /etc/dovecot/users 2>/dev/null || true

        if command -v postmap >/dev/null 2>&1; then
            postmap /etc/postfix/vhosts 2>/dev/null || true
            postmap /etc/postfix/vmaps 2>/dev/null || true
            systemctl reload postfix 2>/dev/null || true
        fi
        if command -v dovecot >/dev/null 2>&1; then
            chown -R vmail:vmail /var/mail/vhosts 2>/dev/null || true
            systemctl reload dovecot 2>/dev/null || true
        fi
        ;;
esac
