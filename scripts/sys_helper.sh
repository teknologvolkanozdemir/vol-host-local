#!/bin/bash
set -e

ACTION="$1"
PARAM1="$2"
PARAM2="$3"
PARAM3="$4"

case "$ACTION" in
    fix-perms)
        USERNAME=$(printf "%s" "$PARAM1" | tr -cd "a-zA-Z0-9_-")
        if [ -d "/var/www/users/${USERNAME}" ]; then
            chown -R www-data:www-data "/var/www/users/${USERNAME}"
            chmod -R 775 "/var/www/users/${USERNAME}"
            setfacl -R -m u:www-data:rwx -m d:u:www-data:rwx "/var/www/users/${USERNAME}" 2>/dev/null || true
        [ -n "${SUDO_USER:-}" ] && setfacl -R -m "u:${SUDO_USER}:rwx" -m "d:u:${SUDO_USER}:rwx" "/var/www/users/${USERNAME}" 2>/dev/null || true
        fi
        ;;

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
        chmod -R 775 "/var/www/users/${USERNAME}"
        setfacl -R -m u:www-data:rwx -m d:u:www-data:rwx "/var/www/users/${USERNAME}" 2>/dev/null || true
        [ -n "${SUDO_USER:-}" ] && setfacl -R -m "u:${SUDO_USER}:rwx" -m "d:u:${SUDO_USER}:rwx" "/var/www/users/${USERNAME}" 2>/dev/null || true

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
        DB_NAME=$(printf '%s' "$PARAM1" | tr -cd 'a-zA-Z0-9_')
        DB_USER=$(printf '%s' "$PARAM2" | tr -cd 'a-zA-Z0-9_')
        DB_PASS_ESC=$(printf '%s' "$PARAM3" | sed "s/'/''/g")
        if mariadb -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb"
        elif [ -f /etc/mysql/debian.cnf ] && mariadb --defaults-file=/etc/mysql/debian.cnf -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb --defaults-file=/etc/mysql/debian.cnf"
        else
            MYSQL_CMD="mariadb -u root -proot"
        fi
        $MYSQL_CMD -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        $MYSQL_CMD -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';"
        $MYSQL_CMD -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';"
        $MYSQL_CMD -e "FLUSH PRIVILEGES;"
        ;;

    update-db-pass)
        DB_USER=$(printf '%s' "$PARAM1" | tr -cd 'a-zA-Z0-9_')
        DB_PASS_ESC=$(printf '%s' "$PARAM2" | sed "s/'/''/g")
        if mariadb -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb"
        elif [ -f /etc/mysql/debian.cnf ] && mariadb --defaults-file=/etc/mysql/debian.cnf -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb --defaults-file=/etc/mysql/debian.cnf"
        else
            MYSQL_CMD="mariadb -u root -proot"
        fi
        $MYSQL_CMD -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS_ESC}';"
        $MYSQL_CMD -e "FLUSH PRIVILEGES;"
        ;;

    delete-db)
        DB_NAME=$(printf '%s' "$PARAM1" | tr -cd 'a-zA-Z0-9_')
        DB_USER=$(printf '%s' "$PARAM2" | tr -cd 'a-zA-Z0-9_')
        if mariadb -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb"
        elif [ -f /etc/mysql/debian.cnf ] && mariadb --defaults-file=/etc/mysql/debian.cnf -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb --defaults-file=/etc/mysql/debian.cnf"
        else
            MYSQL_CMD="mariadb -u root -proot"
        fi
        $MYSQL_CMD -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`;"
        $MYSQL_CMD -e "DROP USER IF EXISTS '${DB_USER}'@'localhost';"
        $MYSQL_CMD -e "DROP USER IF EXISTS '${DB_USER}'@'127.0.0.1';"
        $MYSQL_CMD -e "FLUSH PRIVILEGES;"
        ;;

    sync-mail)
        awk -F: '/@/ {print $1}' /etc/dovecot/users 2>/dev/null | awk -F@ '{print $2}' | sort -u > /etc/postfix/vhosts 2>/dev/null || true
        awk -F: '/@/ {split($1,a,"@"); print $1" "a[2]"/"a[1]"/Maildir/"}' /etc/dovecot/users 2>/dev/null > /etc/postfix/vmaps 2>/dev/null || true
        postmap /etc/postfix/vmaps 2>/dev/null || true
        chown -R vmail:vmail /var/mail/vhosts 2>/dev/null || true
        systemctl reload postfix 2>/dev/null || true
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
