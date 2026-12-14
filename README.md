# VolHostLocal

**VolHostLocal**, 64-bit Raspberry Pi OS (Debian Trixie / Bookworm tabanlı ARM64 sistemler) üzerinde yerel web geliştirme ve sunucu simülasyonu için tasarlanmış, açık kaynaklı yerel hosting ve e-posta kontrol panelidir.

Tek bir `.deb` paketi kurulumuyla Apache, PHP, MariaDB, phpMyAdmin, Postfix, Dovecot, Roundcube Webmail, yerel Root CA destekli SSL altyapısı ve yerleşik **Sistem Güncelleme Merkezi** bileşenlerini otomatik olarak yapılandırır; yerel alan adları, HTTPS desteği, çok kullanıcılı kontrol paneli ve yerel e-posta trafiği için tam teşekküllü bir geliştirme ortamı sunar.

---

## Temel Özellikler

* **Çok Kullanıcılı ve Sekmeli Kontrol Paneli (`http://volhost.vol` ve `http://kullanici.vol`):** Sistem yöneticisi ve kullanıcı hesapları oluşturma, yönetici kullanıcı adı ve parolasını güncelleme, kullanıcı hesaplarını ve kaynak kotalarını düzenleme.
* **Yerel Kök Sertifika Otoritesi (Root CA) ve SSL Yönetimi (`/?page=ssl`):** Sunucuda otomatik oluşturulan `VolHostLocal Yerel Root CA` ile hem sistem panellerini hem de tüm kullanıcı `.vol` alan adlarını 10 yıllık (3650 gün) SAN destekli sertifikalarla imzalama, Apache `*:443` sanal konak otomasyonu, isteğe bağlı `HTTP -> HTTPS` zorunlu yönlendirme, tam HTTPS oturum uyumu ve tek tıkla `volhostlocal-rootCA.crt` kök sertifikası indirme.
* **Sistem ve Yazılım Güncelleme Merkezi (`/?page=updates`):** Apache2, PHP ve genişletilmiş modülleri, MariaDB, phpMyAdmin, Postfix, Dovecot, Roundcube ve OpenSSL/ACL güvenlik paketlerinin mevcut ve depodaki güncel sürümlerini denetleme; tekil bileşen güncelleme, tüm bileşenleri toplu güncelleme, GitHub Releases üzerinden VolHostLocal panel sürümünü yükseltme, tek tıkla **Site Dosya İzinlerini Onar** aracı ve günlük/haftalık/aylık otomatik güncelleme zamanlayıcısı (`/etc/cron.d/volhostlocal-auto-update`).
* **WordPress ve Modern CMS Tam Uyumu (POSIX ACL ve Performans Ayarları):** `/var/www/users` dizini altında `acl` (`setfacl`) varsayılan erişim kuralları, `2775`/`664` dosya izinleri ve otomatik `FS_METHOD = direct` yapılandırması ile WordPress dil paketi, çekirdek, eklenti ve tema güncellemelerinin FTP bilgisi istemeden doğrudan çalışması; `99-volhostlocal.ini` ile `512M` bellek limiti, `256M` dosya yükleme sınırı ve `OPcache` hızlandırması.
* **Genişletilmiş PHP Modül Paketi:** `php-mysql`, `php-sqlite3`, `php-mbstring`, `php-xml`, `php-curl`, `php-zip`, `php-intl`, `php-imagick`, `php-opcache`, `php-redis`, `php-gd`, `php-bcmath` ve `php-exif` modüllerinin otomatik kurulumu.
* **Sınırsız Kaynak Kotaları:** Web sitesi ve e-posta oluşturma kotalarında `0` değeri ile sınırsız kullanım desteği; sınırsız MariaDB veritabanı oluşturma.
* **Canlı Sistem ve Sunucu Bilgileri:** İşlemci (CPU) modeli ve çekirdek sayısı, anlık CPU sıcaklığı, bellek (RAM) ve disk kullanımı, çalışma süresi (uptime), sistem yükü (load), yerel IP adresleri ve servis (`Apache2`, `MariaDB`, `Postfix`, `Dovecot`) durumlarının anlık takibi.
* **Yönetici Notları:** Sunucu bakım kayıtları ve proje notlarının eklenip düzenlenebildiği SQLite tabanlı not yönetimi modülü.
* **Otomatik Yerel Alan Adı ve Sanal Konak (VirtualHost) Yönetimi:** `/etc/hosts` ve Apache sanal konak yapılandırmalarını otomatik oluşturarak `.vol` uzantılı yerel alan adlarını anında yayına alma.
* **Veritabanı ve phpMyAdmin Yönetimi (`http://phpmyadmin.vol`):** Panel üzerinden kullanıcıya özel MariaDB veritabanı ve veritabanı kullanıcısı oluşturma, parola güncelleme ve tek tıkla phpMyAdmin erişimi (Ana yönetici girişi için varsayılan kullanıcı adı `root`, şifre `root` şeklindedir).
* **Yerel E-Posta Sunucusu (Postfix + Dovecot) ve Webmail (`http://webmail.vol`):** Açılan yerel alan adlarına bağlı e-posta hesabı (`ornek@alanadi.vol`) oluşturma, parola güncelleme, otomatik sanal posta kutusu (`Maildir`) yönlendirmesi ve Roundcube Webmail ile anlık e-posta alışverişi.
* **Sistem Tepsisi ve Erişilebilir Arayüz:** Masaüstü sistem tepsisi (tray) üzerinden hızlı erişim, açılışta otomatik başlama desteği ve ekran okuyucu (Orca / NVDA) uyumlu sade kurumsal web arayüzü.

---

## Sistem Gereksinimleri

* **İşletim Sistemi:** Raspberry Pi OS (64-bit / ARM64) veya Debian tabanlı sistemler
* **Mimari:** `all` (ARM64 / x86_64 uyumlu)
* **Bağımlılıklar:** Apache2, PHP (`imagick`, `opcache`, `redis`, `gd`, `bcmath`, `exif`, `intl`, `mbstring`, `xml`, `curl`, `zip`, `mysql`, `sqlite3`), MariaDB Server, phpMyAdmin, Postfix, Dovecot, Roundcube, ACL, Python 3, SQLite3, OpenSSL (Kurulum sırasında otomatik yüklenir)

---

## Kurulum

### 1. Sıfırdan Kurulum

GitHub Releases sayfasından `v5.0.0` paketini indirip bağımlılıklarıyla birlikte kurun ve arka plan servislerini yapılandırın:

    wget -O /tmp/volhostlocal_5.0.0_all.deb https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v5.0.0/volhostlocal_5.0.0_all.deb
    sudo apt update
    sudo DEBIAN_FRONTEND=noninteractive apt install -y /tmp/volhostlocal_5.0.0_all.deb
    rm -f /tmp/volhostlocal_5.0.0_all.deb
    sudo /usr/share/volhostlocal/scripts/setup-services.sh
    mkdir -p ~/.config/autostart
    cp /usr/share/applications/volhostlocal.desktop ~/.config/autostart/volhostlocal.desktop

### 2. Mevcut Kurulumu v5.0.0 Sürümüne Yükseltme (Verileri Koruyarak)

Mevcut kullanıcı hesaplarını ve veritabanlarını koruyarak paketi güncellemek ve sistem panellerinde (`volhost.vol`, `kullanici.vol`, `phpmyadmin.vol`, `webmail.vol`) Root CA imzalı SSL sertifikalarını etkinleştirmek için aşağıdaki komutu çalıştırın:

    for s in volhost.vol kullanici.vol phpmyadmin.vol webmail.vol; do sudo a2dissite "${s}-ssl.conf" 2>/dev/null || true; sudo rm -f "/etc/apache2/sites-available/${s}-ssl.conf"; done && wget -O /tmp/volhostlocal_5.0.0_all.deb https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v5.0.0/volhostlocal_5.0.0_all.deb && sudo DEBIAN_FRONTEND=noninteractive apt install --reinstall -y /tmp/volhostlocal_5.0.0_all.deb && rm -f /tmp/volhostlocal_5.0.0_all.deb && sudo /usr/share/volhostlocal/scripts/setup-services.sh && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl volhost.vol 0 && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl kullanici.vol 0 && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl phpmyadmin.vol 0 && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl webmail.vol 0

### 3. Eski Kurulumu Tamamen Temizleyip v5.0.0 Sürümünü Sıfırdan Kurma

Önceki kurulumu ve kalıntılarını tamamen kaldırıp temiz bir başlangıç yapmak için aşağıdaki komutu çalıştırın:

    for s in volhost.vol kullanici.vol phpmyadmin.vol webmail.vol; do sudo a2dissite "${s}" "${s}-ssl" 2>/dev/null || true; sudo rm -f "/etc/apache2/sites-available/${s}.conf" "/etc/apache2/sites-available/${s}-ssl.conf"; done && sudo apt remove --purge -y volhostlocal || true && sudo rm -rf /var/lib/volhostlocal /etc/volhostlocal /usr/share/volhostlocal && sudo systemctl restart apache2 && wget -O /tmp/volhostlocal_5.0.0_all.deb https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v5.0.0/volhostlocal_5.0.0_all.deb && sudo apt update && sudo DEBIAN_FRONTEND=noninteractive apt install -y /tmp/volhostlocal_5.0.0_all.deb && rm -f /tmp/volhostlocal_5.0.0_all.deb && sudo /usr/share/volhostlocal/scripts/setup-services.sh && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl volhost.vol 0 && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl kullanici.vol 0 && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl phpmyadmin.vol 0 && sudo /usr/share/volhostlocal/scripts/sys_helper.sh issue-ssl webmail.vol 0

---

## Yerel SSL ve Root CA Kök Sertifikasını Tarayıcıya Ekleme

VolHostLocal üzerinden oluşturulan tüm `https://*.vol` sertifikalarının tarayıcı güvenlik uyarısı vermeden doğrudan kilit simgesiyle açılması için kök sertifikayı bir kez tarayıcınıza tanıtmanız yeterlidir:

1. **Kök Sertifikayı İndirin:** `http://volhost.vol/?page=ssl` veya `http://kullanici.vol/?page=ssl` sayfasına girip **Root CA Sertifikasını İndir (`volhostlocal-rootCA.crt`)** düğmesine tıklayın.
2. **Mozilla Firefox İçin:** **Ayarlar → Gizlilik ve Güvenlik → Sertifikalar → Sertifikaları Göster → Yetkililer (Authorities) → İçe Aktar** yolundan indirdiğiniz `volhostlocal-rootCA.crt` dosyasını seçin ve **"Bu sertifika otoritesine web sitelerini tanımlama konusunda güven"** onay kutusunu işaretleyip **Tamam** deyin.
3. **Google Chrome ve Sistem Geneli İçin:** Terminal üzerinden kök sertifikayı sistem sertifika deposuna ekleyin:

    sudo cp ~/İndirilenler/volhostlocal-rootCA.crt /usr/local/share/ca-certificates/volhostlocal-rootCA.crt 2>/dev/null || sudo cp ~/Downloads/volhostlocal-rootCA.crt /usr/local/share/ca-certificates/volhostlocal-rootCA.crt && sudo update-ca-certificates

4. **Tarayıcıyı Yeniden Başlatın:** Tarayıcınızı kapatıp açtıktan sonra SSL kurduğunuz tüm `https://*.vol` adreslerine uyarı ekranı olmadan doğrudan erişebilirsiniz.

---

## Erişim Adresleri ve Varsayılan Bilgiler

Kurulum tamamlandıktan sonra tarayıcınızdan ve SFTP istemcinizden aşağıdaki yerel adreslere erişebilirsiniz:

| Hizmet | Yerel Adres / Yol | Varsayılan Erişim / Açıklama |
| :--- | :--- | :--- |
| **Ana Yönetim Paneli** | `http://volhost.vol` / `https://volhost.vol` | İlk girişte belirlenen yönetici hesabı ile sistem, kullanıcı, Root CA, SSL ve güncelleme yönetimi |
| **Kullanıcı Kontrol Paneli** | `http://kullanici.vol` / `https://kullanici.vol` | Alan adı, veritabanı, e-posta hesabı, SSL ve profil yönetimi |
| **Webmail (Roundcube)** | `http://webmail.vol` / `https://webmail.vol` | Oluşturulan `ornek@alanadi.vol` hesapları ile web posta erişimi |
| **phpMyAdmin** | `http://phpmyadmin.vol` / `https://phpmyadmin.vol` | Ana giriş: Kullanıcı adı `root` / Şifre `root` (veya kullanıcı veritabanı bilgileri) |
| **SFTP Dosya Dizini** | `/var/www/users/<kullanici>/<alanadi>` | Sistem kullanıcı bilgilerinizle SFTP üzerinden doğrudan site dosyası aktarımı |

---

## Kaldırma

VolHostLocal paketini sisteminizden kaldırmak için aşağıdaki komutu kullanabilirsiniz:

    sudo apt remove --purge -y volhostlocal
    sudo apt autoremove -y
    rm -f ~/.config/autostart/volhostlocal.desktop

---

## Geliştirici ve Lisans

* **Geliştirici:** Volkan Özdemir Yazılım Hizmetleri ([volkan-ozdemir.com.tr](https://www.volkan-ozdemir.com.tr))
* **Depo:** [github.com/teknologvolkanozdemir/vol-host-local](https://github.com/teknologvolkanozdemir/vol-host-local)
* **Lisans:** GNU General Public License v3.0 (GPLv3)