# VolHostLocal

**VolHostLocal**, 64-bit Raspberry Pi OS (Debian Trixie / Bookworm tabanlı ARM64 sistemler) üzerinde yerel web geliştirme ve sunucu simülasyonu için tasarlanmış, açık kaynaklı yerel hosting ve e-posta kontrol panelidir.

Tek bir `.deb` paketi kurulumuyla Apache, PHP, MariaDB, phpMyAdmin, Postfix, Dovecot ve Roundcube Webmail servislerini otomatik olarak yapılandırır; yerel alan adları, çok kullanıcılı kontrol paneli ve yerel e-posta trafiği için sıfır el müdahalesiyle tam teşekküllü bir geliştirme ortamı sunar.

---

## Temel Özellikler

* **Çok Kullanıcılı Kontrol Paneli (`http://volhost.vol`):** Sistem yöneticisi veya geliştirici hesapları oluşturma, yönetme ve her kullanıcıya özel kontrol paneli (`http://kullanici.vol`) atama.
* **Otomatik Yerel Alan Adı ve Sanal Konak (VirtualHost) Yönetimi:** `/etc/hosts` ve Apache sanal konak yapılandırmalarını otomatik oluşturarak `.vol` uzantılı yerel alan adlarını anında yayına alma.
* **Tam Teşekküllü LAMP Yığını:** Apache HTTP Sunucusu, PHP ve MariaDB veritabanı sunucusu entegrasyonu.
* **Veritabanı ve phpMyAdmin Yönetimi (`http://phpmyadmin.vol`):** Panel üzerinden kullanıcıya özel MariaDB veritabanı ve veritabanı kullanıcısı oluşturma, yetkilendirme ve tek tıkla phpMyAdmin erişimi.
* **Yerel E-Posta Sunucusu (Postfix + Dovecot):** Açılan yerel alan adlarına bağlı sınırsız e-posta hesabı (`ornek@alanadi.vol`) oluşturma, parola güncelleme ve otomatik sanal posta kutusu (`Maildir`) yönlendirmesi.
* **Entegre Webmail İstemcisi (`http://webmail.vol`):** Roundcube Webmail ile tarayıcı üzerinden yerel e-posta hesaplarına giriş yapma, yerel hesaplar arasında anlık e-posta gönderip alma.
* **Sistem Tepsisi ve Otomatik Başlatma:** Masaüstü ortamında sistem tepsisi (tray) üzerinden hızlı erişim, servis durumu takibi ve açılışta otomatik başlama desteği.
* **Erişilebilir Arayüz:** Ekran okuyucu (Orca) uyumlu, sade ve kurumsal web tabanlı yönetim arayüzü.

---

## Sistem Gereksinimleri

* **İşletim Sistemi:** Raspberry Pi OS (64-bit / ARM64) veya Debian tabanlı sistemler
* **Mimari:** `all` (ARM64 / x86_64 uyumlu)
* **Bağımlılıklar:** Apache2, PHP, MariaDB Server, phpMyAdmin, Postfix, Dovecot, Roundcube, Python 3, SQLite3 (Kurulum sırasında otomatik yüklenir)

---

## Kurulum

### 1. Paketi İndirin ve Kurun

GitHub Releases sayfasından en güncel `v1.0.2` paketini indirip bağımlılıklarıyla birlikte kurun:

```bash
wget -O /tmp/volhostlocal_1.0.2_all.deb [https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.2/volhostlocal_1.0.2_all.deb](https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.2/volhostlocal_1.0.2_all.deb)
sudo apt update
sudo DEBIAN_FRONTEND=noninteractive apt install -y /tmp/volhostlocal_1.0.2_all.deb
rm -f /tmp/volhostlocal_1.0.2_all.deb
```

### 2. Servisleri Başlatın ve Otomatik Başlatmayı Etkinleştirin

Kurulum sonrası arka plan servislerini yapılandırmak ve sistem açılışında otomatik başlatmak için aşağıdaki komutları çalıştırın:

```bash
sudo /usr/share/volhostlocal/scripts/setup-services.sh
mkdir -p ~/.config/autostart
cp /usr/share/applications/volhostlocal.desktop ~/.config/autostart/volhostlocal.desktop
```

---

## Erişim Adresleri

Kurulum tamamlandıktan sonra tarayıcınızdan aşağıdaki yerel adreslere erişebilirsiniz:

| Hizmet | Yerel Adres | Açıklama |
| :--- | :--- | :--- |
| **Ana Yönetim Paneli** | `http://volhost.vol` | Yönetici girişi ve kullanıcı hesabı oluşturma |
| **Kullanıcı Kontrol Paneli** | `http://<kullanici>.vol` | Alan adı, veritabanı ve e-posta hesabı yönetimi |
| **Webmail (Roundcube)** | `http://webmail.vol` | Yerel e-posta hesapları için web posta istemcisi |
| **phpMyAdmin** | `http://phpmyadmin.vol` | MariaDB veritabanı yönetim arayüzü |

---

## Kaldırma

VolHostLocal paketini sisteminizden kaldırmak için aşağıdaki komutu kullanabilirsiniz:

```bash
sudo apt remove --purge -y volhostlocal
sudo apt autoremove -y
rm -f ~/.config/autostart/volhostlocal.desktop
```

---

## Geliştirici ve Lisans

* **Geliştirici:** Volkan Özdemir Yazılım Hizmetleri ([volkan-ozdemir.com.tr](https://www.volkan-ozdemir.com.tr))
* **Depo:** [github.com/teknologvolkanozdemir/vol-host-local](https://github.com/teknologvolkanozdemir/vol-host-local)
* **Lisans:** GNU General Public License v3.0 (GPLv3)