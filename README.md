# VolHostLocal

Raspberry Pi OS (ARM64) ve Debian tabanlı sistemler için geliştirilmiş açık kaynaklı yerel web sunucusu ve alan adı yönetim panelidir.

An open-source local web server and domain management control panel developed for Raspberry Pi OS (ARM64) and Debian-based systems.

---

## Türkçe Dokümantasyon

### Özellikler
- **Sıfır Müdahale Kurulum:** Apache2, MariaDB, PHP 8.4 (`intl`, `imagick`, `bcmath` eklentileri dahil) ve phpMyAdmin bileşenlerini ek yapılandırma gerektirmeden tek pakette kurar ve otomatik başlatır.
- **Site Ekle (.local):** Tek tıkla yeni yerel alan adı tanımlama, `/etc/hosts` kaydı ve Apache VirtualHost yapılandırması oluşturur.
- **Siteler ve Site Sil:** Oluşturulan yerel web projelerini listeler; istenmeyen siteleri Apache yapılandırması, `/etc/hosts` kaydı ve kök diziniyle birlikte tek tıkla siler.
- **Otomatik Dosya İzinleri ve WordPress Desteği:** `/var/www` dizini için tanımlanan kalıcı ACL yetkileri ve sistem geneli `FS_METHOD = direct` yapılandırması sayesinde WordPress güncellemeleri ile dil paketleri FTP bilgisi sormadan doğrudan kurulur.
- **phpMyAdmin Entegrasyonu:** Yerel veritabanlarına doğrudan tarayıcı erişimi sağlar (`http://localhost/phpmyadmin`).
- **Tam Erişilebilirlik:** Orca ekran okuyucu ile tam uyumlu Python GTK3 masaüstü yöneticisi ve erişilebilir web kontrol paneli (`http://volhostlocal.local`) sunar.

### Varsayılan Veritabanı ve phpMyAdmin Giriş Bilgileri
Kurulum tamamlandıktan sonra `http://localhost/phpmyadmin` adresine aşağıdaki varsayılan bilgilerle doğrudan oturum açabilirsiniz:
- **Kullanıcı Adı:** `root`
- **Parola:** `root`

### Kurulum

#### Yöntem 1: GitHub Releases Bağlantısı ile Doğrudan Kurulum
Terminali açın ve aşağıdaki komutları sırasıyla çalıştırarak en güncel sürümü indirip tüm bağımlılıklarıyla birlikte kurun:

```bash
wget [https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.0/volhostlocal_1.0.0_all.deb](https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.0/volhostlocal_1.0.0_all.deb)
sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y ./volhostlocal_1.0.0_all.deb
```

#### Yöntem 2: İndirilen `.deb` Dosyası ile Kurulum
Paketi tarayıcı üzerinden indirdiyseniz, dosyanın bulunduğu dizine (örneğin `İndirilenler` veya `Downloads`) geçip kurulumu başlatın:

```bash
cd ~/Downloads
sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y ./volhostlocal_1.0.0_all.deb
```

### Tam Temizlik ve Kaldırma
VolHostLocal uygulamasını, tüm sunucu bileşenlerini (Apache2, MariaDB, phpMyAdmin), yerel siteleri ve veritabanı kalıntılarını sistemden tamamen temizlemek için aşağıdaki komutları çalıştırın:

```bash
sudo systemctl stop apache2 mariadb 2>/dev/null || true
sudo DEBIAN_FRONTEND=noninteractive apt purge -y volhostlocal phpmyadmin mariadb-server mariadb-client apache2
sudo DEBIAN_FRONTEND=noninteractive apt autoremove -y
sudo rm -rf /var/www /var/lib/mysql /usr/share/volhostlocal /etc/sudoers.d/volhostlocal
sudo rm -f /etc/apache2/sites-available/*.local.conf /etc/apache2/sites-enabled/*.local.conf /etc/apache2/conf-enabled/phpmyadmin.conf
sudo rm -f /etc/php/*/apache2/conf.d/99-volhostlocal.ini
sudo sed -i '/\.local$/d' /etc/hosts
rm -f ~/.config/autostart/volhostlocal.desktop
```

---

## English Documentation

### Features
- **Zero-Touch Installation:** Installs and automatically starts Apache2, MariaDB, PHP 8.4 (including `intl`, `imagick`, and `bcmath` extensions), and phpMyAdmin in a single package without manual configuration.
- **Add Site (.local):** Creates new local domains in one click with automatic `/etc/hosts` entries and Apache VirtualHost configuration.
- **Sites & Delete Site:** Lists active local websites and removes any site along with its Apache configuration, `/etc/hosts` record, and root directory in one click.
- **Automatic File Permissions & WordPress Support:** Applies persistent ACL permissions to `/var/www` and enables system-wide `FS_METHOD = direct`, allowing WordPress updates and language packs to install directly without FTP prompts.
- **phpMyAdmin Integration:** Provides direct browser access to local databases (`http://localhost/phpmyadmin`).
- **Full Accessibility:** Features a Python GTK3 desktop manager fully compatible with the Orca screen reader and an accessible web control panel (`http://volhostlocal.local`).

### Default Database and phpMyAdmin Credentials
After installation completes, you can log in directly to `http://localhost/phpmyadmin` using the following default credentials:
- **Username:** `root`
- **Password:** `root`

### Installation

#### Method 1: Direct Installation via GitHub Releases Link
Open the terminal and run the following commands to download the latest release and install it along with all required dependencies:

```bash
wget [https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.0/volhostlocal_1.0.0_all.deb](https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.0/volhostlocal_1.0.0_all.deb)
sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y ./volhostlocal_1.0.0_all.deb
```

#### Method 2: Installation from a Downloaded `.deb` File
If you downloaded the package via a web browser, navigate to the download directory and install it:

```bash
cd ~/Downloads
sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y ./volhostlocal_1.0.0_all.deb
```

### Complete Uninstallation and Cleanup
To completely remove VolHostLocal, all web server components (Apache2, MariaDB, phpMyAdmin), local websites, and database leftovers from your system, run:

```bash
sudo systemctl stop apache2 mariadb 2>/dev/null || true
sudo DEBIAN_FRONTEND=noninteractive apt purge -y volhostlocal phpmyadmin mariadb-server mariadb-client apache2
sudo DEBIAN_FRONTEND=noninteractive apt autoremove -y
sudo rm -rf /var/www /var/lib/mysql /usr/share/volhostlocal /etc/sudoers.d/volhostlocal
sudo rm -f /etc/apache2/sites-available/*.local.conf /etc/apache2/sites-enabled/*.local.conf /etc/apache2/conf-enabled/phpmyadmin.conf
sudo rm -f /etc/php/*/apache2/conf.d/99-volhostlocal.ini
sudo sed -i '/\.local$/d' /etc/hosts
rm -f ~/.config/autostart/volhostlocal.desktop
```

---

## Geliştirici ve Lisans / Developer & License
- **Geliştirici / Developer:** Volkan Özdemir ([volkan-ozdemir.com.tr](https://www.volkan-ozdemir.com.tr))
- **Lisans / License:** Bu proje GNU General Public License v3.0 (GPLv3) altında lisanslanmıştır. / This project is licensed under the GNU General Public License v3.0 (GPLv3).