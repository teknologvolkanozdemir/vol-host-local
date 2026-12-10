# VolHostLocal

Raspberry Pi OS (ARM64) ve Debian tabanlı sistemler için geliştirilmiş açık kaynaklı yerel web sunucusu yönetim paneli ve tek tıkla uygulama kurucusudur.

An open-source local web server control panel and one-click application installer developed for Raspberry Pi OS (ARM64) and Debian-based systems.

---

## Türkçe Dokümantasyon

### Özellikler
- **Servis Yönetimi:** Apache2, MariaDB, PHP ve phpMyAdmin servislerini masaüstü arayüzünden tek tıkla başlatma, durdurma ve yeniden başlatma.
- **Otomatik Yerel Alan Adı (.local):** Tek tıkla yeni yerel alan adı tanımlama, `/etc/hosts` kaydı ve Apache VirtualHost yapılandırması.
- **Tek Tıkla WordPress Kurulumu:** Veritabanı ve kullanıcı tanımlaması dahil otomatik Türkçe WordPress kurulumu.
- **phpMyAdmin Entegrasyonu:** Yerel veritabanlarına doğrudan tarayıcı erişimi.
- **Tam Erişilebilirlik:** Orca ekran okuyucu ile tam uyumlu Python GTK3 masaüstü yöneticisi ve erişilebilir web kontrol paneli (`http://volhostlocal.local`).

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
sudo apt install -y ./volhostlocal_1.0.0_all.deb
```

#### Yöntem 2: İndirilen `.deb` Dosyası ile Kurulum
Paketi tarayıcı üzerinden indirdiyseniz, dosyanın bulunduğu dizine (örneğin `İndirilenler` veya `Downloads`) geçip kurulumu başlatın:

```bash
cd ~/Downloads
sudo apt update
sudo apt install -y ./volhostlocal_1.0.0_all.deb
```

### Kaldırma
VolHostLocal uygulamasını, yapılandırma dosyalarını ve gereksiz bağımlılıkları sistemden tamamen kaldırmak için aşağıdaki komutları çalıştırın:

```bash
sudo apt purge -y volhostlocal
sudo apt autoremove -y
```

---

## English Documentation

### Features
- **Service Management:** Start, stop, and restart Apache2, MariaDB, PHP, and phpMyAdmin services with a single click from the desktop interface.
- **Automatic Local Domain (.local):** One-click local domain creation with automatic `/etc/hosts` entry and Apache VirtualHost configuration.
- **One-Click WordPress Installer:** Automated WordPress installation including database and user creation.
- **phpMyAdmin Integration:** Direct browser access to local databases.
- **Full Accessibility:** Python GTK3 desktop manager fully compatible with the Orca screen reader and an accessible web control panel (`http://volhostlocal.local`).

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
sudo apt install -y ./volhostlocal_1.0.0_all.deb
```

#### Method 2: Installation from a Downloaded `.deb` File
If you downloaded the package via a web browser, navigate to the download directory and install it:

```bash
cd ~/Downloads
sudo apt update
sudo apt install -y ./volhostlocal_1.0.0_all.deb
```

### Uninstallation
To completely remove VolHostLocal, its configuration files, and unused dependencies from your system, run:

```bash
sudo apt purge -y volhostlocal
sudo apt autoremove -y
```

---

## Geliştirici ve Lisans / Developer & License
- **Geliştirici / Developer:** Volkan Özdemir ([volkan-ozdemir.com.tr](https://www.volkan-ozdemir.com.tr))
- **Lisans / License:** Bu proje GNU General Public License v3.0 (GPLv3) altında lisanslanmıştır. / This project is licensed under the GNU General Public License v3.0 (GPLv3).