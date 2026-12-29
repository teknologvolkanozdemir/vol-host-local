#!/bin/bash
set -e

ACTION="$1"
PARAM1="$2"
PARAM2="$3"
PARAM3="$4"

SSL_DIR="/etc/volhostlocal/ssl"
ROOT_CA_KEY="${SSL_DIR}/rootCA.key"
ROOT_CA_PEM="${SSL_DIR}/rootCA.pem"

validate_domain() {
    local d="$1"
    if [ -z "$d" ] || [ "${#d}" -gt 253 ]; then
        return 1
    fi
    case "$d" in
        *".."*|.*|*.) return 1 ;;
    esac
    if [[ ! "$d" =~ ^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$ ]]; then
        return 1
    fi
    return 0
}

fix_docroot_perms() {
    local target="$1"
    if [ -n "$target" ] && [ -d "$target" ]; then
        case "$target" in
            /var/www/users/*)
                chown -R www-data:www-data "$target"
                find "$target" -type d -exec chmod 2775 {} + 2>/dev/null || true
                find "$target" -type f -exec chmod 664 {} + 2>/dev/null || true
                setfacl -R -m u:www-data:rwX,g:www-data:rwX "$target" 2>/dev/null || true
                setfacl -R -d -m u:www-data:rwX,g:www-data:rwX "$target" 2>/dev/null || true
                ;;
        esac
    fi
}

ensure_root_ca() {
    mkdir -p "${SSL_DIR}"
    if [ ! -f "${ROOT_CA_KEY}" ] || [ ! -f "${ROOT_CA_PEM}" ]; then
        openssl genrsa -out "${ROOT_CA_KEY}" 4096 >/dev/null 2>&1
        openssl req -x509 -new -nodes -key "${ROOT_CA_KEY}" -sha256 -days 3650 \
            -out "${ROOT_CA_PEM}" \
            -subj "/C=TR/ST=Malatya/L=Yesilyurt/O=VolHostLocal/CN=VolHostLocal Yerel Root CA" >/dev/null 2>&1
        chmod 600 "${ROOT_CA_KEY}"
        chmod 644 "${ROOT_CA_PEM}"
    fi
}

enable_ssl_module() {
    if command -v a2enmod >/dev/null 2>&1; then
        a2enmod ssl >/dev/null 2>&1 || true
        a2enmod rewrite >/dev/null 2>&1 || true
    fi
}

write_site_vhost() {
    local DOMAIN="$1"
    local DOC_ROOT="$2"
    local FORCE_HTTPS="$3"

    if [ "$FORCE_HTTPS" = "1" ] && [ -f "${SSL_DIR}/${DOMAIN}/cert.pem" ]; then
        cat << VHOST > "/etc/apache2/sites-available/${DOMAIN}.conf"
<VirtualHost *:80>
    ServerName ${DOMAIN}
    ServerAlias www.${DOMAIN}
    RewriteEngine On
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
</VirtualHost>
VHOST
    else
        cat << VHOST > "/etc/apache2/sites-available/${DOMAIN}.conf"
<VirtualHost *:80>
    ServerName ${DOMAIN}
    ServerAlias www.${DOMAIN}
    DocumentRoot ${DOC_ROOT}
    DirectoryIndex index.php index.html
    <Directory ${DOC_ROOT}>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/${DOMAIN}_error.log
    CustomLog \${APACHE_LOG_DIR}/${DOMAIN}_access.log combined
</VirtualHost>
VHOST
    fi

    if [ -f "${SSL_DIR}/${DOMAIN}/cert.pem" ] && [ -f "${SSL_DIR}/${DOMAIN}/privkey.pem" ]; then
        cat << SVHOST > "/etc/apache2/sites-available/${DOMAIN}-ssl.conf"
<VirtualHost *:443>
    ServerName ${DOMAIN}
    ServerAlias www.${DOMAIN}
    DocumentRoot ${DOC_ROOT}
    DirectoryIndex index.php index.html
    SSLEngine on
    SSLCertificateFile ${SSL_DIR}/${DOMAIN}/cert.pem
    SSLCertificateKeyFile ${SSL_DIR}/${DOMAIN}/privkey.pem
    <Directory ${DOC_ROOT}>
        Options Indexes FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/${DOMAIN}_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/${DOMAIN}_ssl_access.log combined
</VirtualHost>
SVHOST
        fix_docroot_perms "$DOC_ROOT"
        a2ensite "${DOMAIN}-ssl.conf" >/dev/null 2>&1 || true
    else
        a2dissite "${DOMAIN}-ssl.conf" >/dev/null 2>&1 || true
        rm -f "/etc/apache2/sites-available/${DOMAIN}-ssl.conf"
    fi

    fix_docroot_perms "$DOC_ROOT"
    a2ensite "${DOMAIN}.conf" >/dev/null 2>&1 || true
}

resolve_docroot() {
    local DOMAIN="$1"
    case "$DOMAIN" in
        volhost.vol)
            echo "/usr/share/volhostlocal/web/admin"
            ;;
        kullanici.vol)
            echo "/usr/share/volhostlocal/web/user"
            ;;
        phpmyadmin.vol)
            echo "/usr/share/phpmyadmin"
            ;;
        webmail.vol)
            echo "/usr/share/roundcube"
            ;;
        *)
            sqlite3 /var/lib/volhostlocal/volhostlocal.db "SELECT doc_root FROM sites WHERE domain='${DOMAIN}' LIMIT 1;" 2>/dev/null || true
            ;;
    esac
}

case "$ACTION" in
    init-ca)
        ensure_root_ca
        ;;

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
        DOMAIN=$(printf "%s" "$PARAM1" | tr -cd "a-z0-9.-")
        USERNAME=$(printf "%s" "$PARAM2" | tr -cd "a-zA-Z0-9_-")
        validate_domain "$DOMAIN" || exit 1
        [ -n "$USERNAME" ] || exit 1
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

        write_site_vhost "$DOMAIN" "$DOC_ROOT" "0"

        if ! grep -qE "\s${DOMAIN}(\s|$)" /etc/hosts; then
            echo "127.0.0.1 ${DOMAIN} www.${DOMAIN}" >> /etc/hosts
        fi

        systemctl reload apache2
        ;;

    delete-site)
        DOMAIN=$(printf "%s" "$PARAM1" | tr -cd "a-z0-9.-")
        USERNAME=$(printf "%s" "$PARAM2" | tr -cd "a-zA-Z0-9_-")
        validate_domain "$DOMAIN" || exit 1
        [ -n "$USERNAME" ] || exit 1
        a2dissite "${DOMAIN}.conf" >/dev/null 2>&1 || true
        a2dissite "${DOMAIN}-ssl.conf" >/dev/null 2>&1 || true
        rm -f "/etc/apache2/sites-available/${DOMAIN}.conf" "/etc/apache2/sites-available/${DOMAIN}-ssl.conf"
        rm -rf "${SSL_DIR}/${DOMAIN}"
        rm -rf "/var/www/users/${USERNAME}/${DOMAIN}"
        awk -v d="$DOMAIN" '!( $1 == "127.0.0.1" && ($2 == d || $3 == d) )' /etc/hosts > /etc/hosts.volhost.tmp && mv /etc/hosts.volhost.tmp /etc/hosts
        systemctl reload apache2
        ;;

    issue-ssl)
        DOMAIN=$(printf "%s" "$PARAM1" | tr -cd "a-z0-9.-")
        FORCE_HTTPS=$(printf "%s" "$PARAM2" | tr -cd "01")
        validate_domain "$DOMAIN" || exit 1
        [ -z "$FORCE_HTTPS" ] && FORCE_HTTPS="0"
        DOC_ROOT=$(resolve_docroot "$DOMAIN")
        [ -z "$DOC_ROOT" ] && exit 1

        enable_ssl_module
        ensure_root_ca
        mkdir -p "${SSL_DIR}/${DOMAIN}"

        cat << EXT > "${SSL_DIR}/${DOMAIN}/ext.cnf"
authorityKeyIdentifier=keyid,issuer
basicConstraints=CA:FALSE
keyUsage = digitalSignature, nonRepudiation, keyEncipherment, dataEncipherment
subjectAltName = @alt_names

[alt_names]
DNS.1 = ${DOMAIN}
DNS.2 = www.${DOMAIN}
EXT

        openssl req -new -nodes -newkey rsa:2048 \
            -keyout "${SSL_DIR}/${DOMAIN}/privkey.pem" \
            -out "${SSL_DIR}/${DOMAIN}/req.csr" \
            -subj "/C=TR/ST=Malatya/L=Yesilyurt/O=VolHostLocal/CN=${DOMAIN}" >/dev/null 2>&1

        openssl x509 -req -in "${SSL_DIR}/${DOMAIN}/req.csr" \
            -CA "${ROOT_CA_PEM}" -CAkey "${ROOT_CA_KEY}" -CAcreateserial \
            -out "${SSL_DIR}/${DOMAIN}/cert.pem" -days 3650 -sha256 \
            -extfile "${SSL_DIR}/${DOMAIN}/ext.cnf" >/dev/null 2>&1

        rm -f "${SSL_DIR}/${DOMAIN}/req.csr" "${SSL_DIR}/${DOMAIN}/ext.cnf"
        chmod 600 "${SSL_DIR}/${DOMAIN}/privkey.pem"
        chmod 644 "${SSL_DIR}/${DOMAIN}/cert.pem"

        if [[ "$DOMAIN" == "volhost.vol" || "$DOMAIN" == "kullanici.vol" || "$DOMAIN" == "phpmyadmin.vol" || "$DOMAIN" == "webmail.vol" ]]; then
            cat << SYSSSL > "/etc/apache2/sites-available/${DOMAIN}-ssl.conf"
<VirtualHost *:443>
    ServerName ${DOMAIN}
    DocumentRoot ${DOC_ROOT}
    DirectoryIndex index.php index.html
    SSLEngine on
    SSLCertificateFile ${SSL_DIR}/${DOMAIN}/cert.pem
    SSLCertificateKeyFile ${SSL_DIR}/${DOMAIN}/privkey.pem
    <Directory ${DOC_ROOT}>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/${DOMAIN}_ssl_error.log
    CustomLog \${APACHE_LOG_DIR}/${DOMAIN}_ssl_access.log combined
</VirtualHost>
SYSSSL
        a2ensite "${DOMAIN}-ssl.conf" >/dev/null 2>&1 || true
        else
            write_site_vhost "$DOMAIN" "$DOC_ROOT" "$FORCE_HTTPS"
        fi

        systemctl reload apache2
        ;;

    toggle-ssl-redirect)
        DOMAIN=$(printf "%s" "$PARAM1" | tr -cd "a-z0-9.-")
        FORCE_HTTPS=$(printf "%s" "$PARAM2" | tr -cd "01")
        validate_domain "$DOMAIN" || exit 1
        [ -z "$FORCE_HTTPS" ] && FORCE_HTTPS="0"
        DOC_ROOT=$(resolve_docroot "$DOMAIN")
        [ -z "$DOC_ROOT" ] && exit 1
        if [[ "$DOMAIN" != "volhost.vol" && "$DOMAIN" != "kullanici.vol" && "$DOMAIN" != "phpmyadmin.vol" && "$DOMAIN" != "webmail.vol" ]]; then
            write_site_vhost "$DOMAIN" "$DOC_ROOT" "$FORCE_HTTPS"
            systemctl reload apache2
        fi
        ;;

    remove-ssl)
        DOMAIN=$(printf "%s" "$PARAM1" | tr -cd "a-z0-9.-")
        validate_domain "$DOMAIN" || exit 1
        DOC_ROOT=$(resolve_docroot "$DOMAIN")
        a2dissite "${DOMAIN}-ssl.conf" >/dev/null 2>&1 || true
        rm -f "/etc/apache2/sites-available/${DOMAIN}-ssl.conf"
        rm -rf "${SSL_DIR}/${DOMAIN}"
        if [ -n "$DOC_ROOT" ] && [[ "$DOMAIN" != "volhost.vol" && "$DOMAIN" != "kullanici.vol" && "$DOMAIN" != "phpmyadmin.vol" && "$DOMAIN" != "webmail.vol" ]]; then
            write_site_vhost "$DOMAIN" "$DOC_ROOT" "0"
        fi
        systemctl reload apache2
        ;;

    create-db)
        DB_NAME=$(printf '%s' "$PARAM1" | tr -cd 'a-zA-Z0-9_')
        DB_USER=$(printf '%s' "$PARAM2" | tr -cd 'a-zA-Z0-9_')
        [ -n "$DB_NAME" ] && [ -n "$DB_USER" ] || exit 1
        DB_PASS_ESC=$(printf '%s' "$PARAM3" | sed -e 's/\\/\\\\/g' -e "s/'/''/g")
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
        [ -n "$DB_USER" ] || exit 1
        DB_PASS_ESC=$(printf '%s' "$PARAM2" | sed -e 's/\\/\\\\/g' -e "s/'/''/g")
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
        [ -n "$DB_NAME" ] || exit 1
        if mariadb -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb"
        elif [ -f /etc/mysql/debian.cnf ] && mariadb --defaults-file=/etc/mysql/debian.cnf -e "SELECT 1;" >/dev/null 2>&1; then
            MYSQL_CMD="mariadb --defaults-file=/etc/mysql/debian.cnf"
        else
            MYSQL_CMD="mariadb -u root -proot"
        fi
        $MYSQL_CMD -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`;"
        if [ -n "$DB_USER" ]; then
            $MYSQL_CMD -e "DROP USER IF EXISTS '${DB_USER}'@'localhost';"
            $MYSQL_CMD -e "DROP USER IF EXISTS '${DB_USER}'@'127.0.0.1';"
        fi
        $MYSQL_CMD -e "FLUSH PRIVILEGES;"
        ;;

    sync-mail)
        mkdir -p /var/mail/vhosts /etc/postfix /etc/dovecot
        sqlite3 -separator ' ' /var/lib/volhostlocal/volhostlocal.db "SELECT substr(email_address, instr(email_address, '@') + 1), 'OK' FROM mailboxes GROUP BY 1;" > /etc/postfix/vhosts 2>/dev/null || true
        sqlite3 /var/lib/volhostlocal/volhostlocal.db "SELECT email_address || ' ' || substr(email_address, instr(email_address, '@') + 1) || '/' || substr(email_address, 1, instr(email_address, '@') - 1) || '/Maildir/' FROM mailboxes;" > /etc/postfix/vmaps 2>/dev/null || true
        sqlite3 /var/lib/volhostlocal/volhostlocal.db "SELECT email_address || ':{SHA512-CRYPT}' || password_hash || ':5000:5000::/var/mail/vhosts/' || substr(email_address, instr(email_address, '@') + 1) || '/' || substr(email_address, 1, instr(email_address, '@') - 1) || '::' FROM mailboxes;" > /etc/dovecot/users 2>/dev/null || true
        chmod 640 /etc/dovecot/users 2>/dev/null || true
        chown root:dovecot /etc/dovecot/users 2>/dev/null || true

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

    check-updates)
        mkdir -p /var/lib/volhostlocal/updates
        apt-get update -qq >/dev/null 2>&1 || true
        date '+%Y-%m-%d %H:%M:%S' > /var/lib/volhostlocal/updates/last_check.txt
        python3 - << 'INNERPY'
import json, subprocess

components = [
    {"key": "apache2", "name": "Apache2 Web Sunucusu", "pkgs": ["apache2"]},
    {"key": "php", "name": "PHP Çalışma Ortamı ve Eklentileri", "pkgs": ["php", "php-mysql", "php-sqlite3", "php-mbstring", "php-xml", "php-curl", "php-zip", "php-intl", "php-imagick", "php-opcache", "php-redis", "php-gd", "php-bcmath", "php-exif", "libapache2-mod-php"]},
    {"key": "mariadb", "name": "MariaDB Veritabanı Sunucusu", "pkgs": ["mariadb-server", "mariadb-client"]},
    {"key": "phpmyadmin", "name": "phpMyAdmin Veritabanı Yönetimi", "pkgs": ["phpmyadmin"]},
    {"key": "postfix", "name": "Postfix SMTP E-Posta Sunucusu", "pkgs": ["postfix"]},
    {"key": "dovecot", "name": "Dovecot IMAP/POP3 Sunucusu", "pkgs": ["dovecot-core", "dovecot-imapd"]},
    {"key": "roundcube", "name": "Roundcube Webmail İstemcisi", "pkgs": ["roundcube", "roundcube-sqlite3"]},
    {"key": "security", "name": "OpenSSL ve Sistem Güvenlik Paketleri", "pkgs": ["openssl", "ca-certificates", "sqlite3", "acl"]}
]

results = []
for comp in components:
    installed_ver = "-"
    candidate_ver = "-"
    has_update = False
    for pkg in comp["pkgs"]:
        out = subprocess.run(["apt-cache", "policy", pkg], capture_output=True, text=True).stdout
        inst, cand = "", ""
        for line in out.splitlines():
            s = line.strip()
            if s.startswith("Installed:") or s.startswith("Kurulu:"):
                inst = s.split(":", 1)[1].strip()
            elif s.startswith("Candidate:") or s.startswith("Aday:"):
                cand = s.split(":", 1)[1].strip()
        if inst and inst not in ("(none)", "(yok)"):
            if installed_ver == "-":
                installed_ver = inst
                candidate_ver = cand if cand else inst
            if cand and cand not in ("(none)", "(yok)") and inst != cand:
                has_update = True
                installed_ver = inst
                candidate_ver = cand
    results.append({
        "key": comp["key"],
        "name": comp["name"],
        "installed": installed_ver,
        "candidate": candidate_ver,
        "has_update": has_update
    })

with open("/var/lib/volhostlocal/updates/status.json", "w", encoding="utf-8") as f:
    json.dump(results, f, ensure_ascii=False, indent=2)
INNERPY
        chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        ;;

    update-component)
        COMP=$(printf '%s' "$PARAM1" | tr -cd 'a-z0-9_-')
        mkdir -p /var/lib/volhostlocal/updates
        PKGS=""
        case "$COMP" in
            apache2) PKGS="apache2" ;;
            php) PKGS="php php-mysql php-sqlite3 php-mbstring php-xml php-curl php-zip php-intl php-imagick php-opcache php-redis php-gd php-bcmath php-exif libapache2-mod-php" ;;
            mariadb) PKGS="mariadb-server mariadb-client" ;;
            phpmyadmin) PKGS="phpmyadmin" ;;
            postfix) PKGS="postfix" ;;
            dovecot) PKGS="dovecot-core dovecot-imapd" ;;
            roundcube) PKGS="roundcube roundcube-sqlite3" ;;
            security) PKGS="openssl ca-certificates sqlite3 acl" ;;
            *) exit 1 ;;
        esac
        echo "running" > /var/lib/volhostlocal/updates/job.state
        chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        nohup bash -c "
            {
                echo '=== Bileşen Güncelleme Başlatıldı: ${COMP} ('\$(date '+%Y-%m-%d %H:%M:%S')') ==='
                apt-get update -qq
                DEBIAN_FRONTEND=noninteractive apt-get install -y --only-upgrade -o Dpkg::Options::='--force-confdef' -o Dpkg::Options::='--force-confold' ${PKGS}
                /usr/share/volhostlocal/scripts/sys_helper.sh check-updates
                echo '=== İşlem Tamamlandı ('\$(date '+%Y-%m-%d %H:%M:%S')') ==='
            } > /var/lib/volhostlocal/updates/last_run.log 2>&1
            echo 'idle' > /var/lib/volhostlocal/updates/job.state
            chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        " >/dev/null 2>&1 &
        ;;

    update-all)
        mkdir -p /var/lib/volhostlocal/updates
        echo "running" > /var/lib/volhostlocal/updates/job.state
        chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        nohup bash -c "
            {
                echo '=== Tüm Sistem Bileşenleri Güncelleniyor ('\$(date '+%Y-%m-%d %H:%M:%S')') ==='
                apt-get update -qq
                DEBIAN_FRONTEND=noninteractive apt-get install -y --only-upgrade -o Dpkg::Options::='--force-confdef' -o Dpkg::Options::='--force-confold' apache2 php php-mysql php-sqlite3 php-mbstring php-xml php-curl php-zip php-intl php-imagick php-opcache php-redis php-gd php-bcmath php-exif libapache2-mod-php mariadb-server mariadb-client phpmyadmin postfix dovecot-core dovecot-imapd roundcube roundcube-sqlite3 openssl ca-certificates sqlite3 acl
                /usr/share/volhostlocal/scripts/sys_helper.sh check-updates
                echo '=== Tüm Güncellemeler Tamamlandı ('\$(date '+%Y-%m-%d %H:%M:%S')') ==='
            } > /var/lib/volhostlocal/updates/last_run.log 2>&1
            echo 'idle' > /var/lib/volhostlocal/updates/job.state
            chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        " >/dev/null 2>&1 &
        ;;

    update-panel)
        mkdir -p /var/lib/volhostlocal/updates
        echo "running" > /var/lib/volhostlocal/updates/job.state
        chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        nohup bash -s << 'UPDPANEL' >/dev/null 2>&1 &
{
    echo "=== VolHostLocal Panel Sürüm Denetimi ($(date '+%Y-%m-%d %H:%M:%S')) ==="
    LATEST_URL=$(curl -fsSL https://api.github.com/repos/teknologvolkanozdemir/vol-host-local/releases/latest | grep -oE 'https://[^"]+volhostlocal_[^"]+\.deb' | head -n 1 || true)
    if [ -n "$LATEST_URL" ]; then
        echo "İndiriliyor: $LATEST_URL"
        if wget -q -O /tmp/volhostlocal_latest.deb "$LATEST_URL"; then
            DEBIAN_FRONTEND=noninteractive apt-get install -y /tmp/volhostlocal_latest.deb
            rm -f /tmp/volhostlocal_latest.deb
            /usr/share/volhostlocal/scripts/setup-services.sh
        else
            echo "Paket indirilemedi: $LATEST_URL"
        fi
    else
        echo "Yeni bir paket sürümü bulunamadı veya GitHub erişimi sağlanamadı."
    fi
    echo "=== Panel Güncelleme İşlemi Tamamlandı ($(date '+%Y-%m-%d %H:%M:%S')) ==="
} > /var/lib/volhostlocal/updates/last_run.log 2>&1
echo "idle" > /var/lib/volhostlocal/updates/job.state
chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
UPDPANEL
        ;;

    set-auto-update)
        MODE=$(printf '%s' "$PARAM1" | tr -cd 'a-z')
        FREQ=$(printf '%s' "$PARAM2" | tr -cd 'a-z')
        mkdir -p /var/lib/volhostlocal/updates
        if [ "$MODE" = "auto" ]; then
            case "$FREQ" in
                weekly) CRON_EXPR="0 3 * * 0" ;;
                monthly) CRON_EXPR="0 3 1 * *" ;;
                *) FREQ="daily"; CRON_EXPR="0 3 * * *" ;;
            esac
            printf '%s
' "${CRON_EXPR} root /usr/share/volhostlocal/scripts/sys_helper.sh update-all >/dev/null 2>&1" > /etc/cron.d/volhostlocal-auto-update
            chmod 644 /etc/cron.d/volhostlocal-auto-update
            printf '{"mode":"auto","freq":"%s"}
' "$FREQ" > /var/lib/volhostlocal/updates/schedule.json
        else
            rm -f /etc/cron.d/volhostlocal-auto-update
            printf '{"mode":"manual","freq":"daily"}
' > /var/lib/volhostlocal/updates/schedule.json
        fi
        chown -R www-data:www-data /var/lib/volhostlocal/updates 2>/dev/null || true
        ;;


    fix-permissions)
        mkdir -p /var/www/users
        chown -R www-data:www-data /var/www/users
        find /var/www/users -type d -exec chmod 2775 {} + 2>/dev/null || true
        find /var/www/users -type f -exec chmod 664 {} + 2>/dev/null || true
        setfacl -R -m u:www-data:rwX,g:www-data:rwX /var/www/users 2>/dev/null || true
        setfacl -R -d -m u:www-data:rwX,g:www-data:rwX /var/www/users 2>/dev/null || true
        ;;

esac
