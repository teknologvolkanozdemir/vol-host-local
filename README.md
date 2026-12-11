# VolHostLocal v1.0.1

**VolHostLocal**, Raspberry Pi OS (64-bit) ve Debian tabanlı sistemler için geliştirilmiş; çok kullanıcılı hesap yönetimi, site ve e-posta kota denetimi ile entegre Roundcube webmail altyapısına sahip açık kaynaklı (GNU GPLv3) yerel hosting kontrol panelidir.

## Temel Özellikler

* **Ana Yönetim Merkezi (`http://volhost.vol`):** İlk kurulumda veya GTK3 masaüstü arayüzü üzerinden ana yönetici kimlik bilgileri tanımlanabilir. Yönetici paneli üzerinden yeni kullanıcı hesapları oluşturulabilir ve her kullanıcı için maksimum web sitesi ile e-posta hesabı kotaları belirlenebilir.
* **Kullanıcı Kontrol Paneli (`http://kullanici.vol`):** Kullanıcılar kendi oturum bilgileri ile giriş yaparak tanımlanan kota dahilinde yeni `.vol` uzantılı yerel web siteleri, MariaDB veritabanları ve yerel e-posta hesapları oluşturabilir.
* **Veritabanı Yönetimi (`http://phpmyadmin.vol`):** MariaDB veritabanları için doğrudan özel sanal sunucu üzerinden erişilen phpMyAdmin arayüzü sunar.
* **Yerel E-Posta ve Webmail Altyapısı (`http://webmail.vol`):** Postfix, Dovecot ve Roundcube entegrasyonu ile yerel alan adlarına bağlı e-posta adresleri üzerinden ağ içi e-posta gönderimi ve alımı sağlar.
* **Erişilebilirlik Desteği:** Masaüstü GTK3 yönetim arayüzü ve tüm web kontrol panelleri Orca ve NVDA ekran okuyucu standartlarına uygun olarak etiketlenmiştir.

## Kurulum

En güncel `.deb` paketini indirip bağımlılıklarıyla birlikte kurmak için terminalde aşağıdaki komutu çalıştırın:

    wget -O /tmp/volhostlocal_1.0.1_all.deb https://github.com/teknologvolkanozdemir/vol-host-local/releases/download/v1.0.1/volhostlocal_1.0.1_all.deb
    sudo apt update
    sudo DEBIAN_FRONTEND=noninteractive apt install -y /tmp/volhostlocal_1.0.1_all.deb
    rm -f /tmp/volhostlocal_1.0.1_all.deb

## Kaldırma

Uygulamayı sistemden kaldırmak için terminalde aşağıdaki komutu çalıştırın:

    sudo apt purge -y volhostlocal
    sudo apt autoremove -y

## Geliştirici ve Lisans

* **Geliştirici:** Volkan Özdemir (`https://www.volkan-ozdemir.com.tr`)
* **GitHub:** `https://github.com/teknologvolkanozdemir` | `https://github.com/raspiapps`
* **Lisans:** GNU General Public License v3.0 (GPLv3)
