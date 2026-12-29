<?php
require_once __DIR__ . '/../common.php';
handle_root_ca_download();

$db = get_db();
$msg = '';
$err = '';

$adminCount = (int)$db->query('SELECT COUNT(*) FROM admin_auth')->fetchColumn();

if (isset($_GET['logout'])) {
    unset($_SESSION['volhost_admin_id'], $_SESSION['volhost_admin']);
    header('Location: /');
    exit;
}

$currentAdmin = null;
if (!empty($_SESSION['volhost_admin_id'])) {
    $st = $db->prepare('SELECT * FROM admin_auth WHERE id = ?');
    $st->execute([(int)$_SESSION['volhost_admin_id']]);
    $currentAdmin = $st->fetch();
} elseif (!empty($_SESSION['volhost_admin'])) {
    $st = $db->prepare('SELECT * FROM admin_auth WHERE username = ?');
    $st->execute([$_SESSION['volhost_admin']]);
    $currentAdmin = $st->fetch();
    if ($currentAdmin) {
        $_SESSION['volhost_admin_id'] = (int)$currentAdmin['id'];
    }
}

$page = $_GET['page'] ?? 'system';
$allowedPages = ['system', 'users', 'admins', 'ssl', 'updates', 'profile', 'notes'];
if (!in_array($page, $allowedPages, true)) {
    $page = 'system';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verify_csrf()) {
        $err = 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyiniz.';
    } elseif ($action === 'setup_admin' && $adminCount === 0) {
        $u = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['username'] ?? ''));
        $p = $_POST['password'] ?? '';
        if ($u === '' || strlen($p) < 4) {
            $err = 'Kullanıcı adı boş bırakılamaz ve parola en az 4 karakter olmalıdır.';
        } else {
            $stmt = $db->prepare('INSERT INTO admin_auth (id, username, password_hash) VALUES (1, ?, ?)');
            $stmt->execute([$u, hash_pbkdf2_str($p)]);
            session_regenerate_id(true);
            $_SESSION['volhost_admin_id'] = 1;
            $_SESSION['volhost_admin'] = $u;
            header('Location: /?page=system');
            exit;
        }
    } elseif ($action === 'login' && $adminCount > 0) {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $st = $db->prepare('SELECT * FROM admin_auth WHERE username = ?');
        $st->execute([$u]);
        $row = $st->fetch();
        if ($row && verify_pbkdf2($p, $row['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['volhost_admin_id'] = (int)$row['id'];
            $_SESSION['volhost_admin'] = $row['username'];
            header('Location: /?page=system');
            exit;
        } else {
            $err = 'Yönetici kullanıcı adı veya parolası hatalıdır.';
        }
    } elseif ($currentAdmin) {
        if ($action === 'update_profile') {
            $page = 'profile';
            $newU = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['admin_username'] ?? ''));
            $newP = $_POST['admin_password'] ?? '';
            if ($newU === '') {
                $err = 'Yönetici kullanıcı adı boş bırakılamaz.';
            } elseif ($newP !== '' && strlen($newP) < 4) {
                $err = 'Yeni parola en az 4 karakter olmalıdır.';
            } else {
                try {
                    $aid = (int)$currentAdmin['id'];
                    if ($newP !== '') {
                        $stmt = $db->prepare('UPDATE admin_auth SET username = ?, password_hash = ? WHERE id = ?');
                        $stmt->execute([$newU, hash_pbkdf2_str($newP), $aid]);
                    } else {
                        $stmt = $db->prepare('UPDATE admin_auth SET username = ? WHERE id = ?');
                        $stmt->execute([$newU, $aid]);
                    }
                    $_SESSION['volhost_admin'] = $newU;
                    $st = $db->prepare('SELECT * FROM admin_auth WHERE id = ?');
                    $st->execute([$aid]);
                    $currentAdmin = $st->fetch();
                    $msg = 'Yönetici profil bilgileriniz güncellendi.';
                } catch (Exception $e) {
                    $err = 'Bu yönetici kullanıcı adı zaten kullanılmaktadır.';
                }
            }
        } elseif ($action === 'create_admin') {
            $page = 'admins';
            $u = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['username'] ?? ''));
            $p = $_POST['password'] ?? '';
            if ($u === '' || strlen($p) < 4) {
                $err = 'Geçerli bir yönetici kullanıcı adı ve en az 4 karakterli parola giriniz.';
            } else {
                try {
                    $nextId = (int)$db->query('SELECT COALESCE(MAX(id), 0) + 1 FROM admin_auth')->fetchColumn();
                    $stmt = $db->prepare('INSERT INTO admin_auth (id, username, password_hash) VALUES (?, ?, ?)');
                    $stmt->execute([$nextId, $u, hash_pbkdf2_str($p)]);
                    $msg = "Yeni yönetici hesabı ({$u}) oluşturuldu.";
                } catch (Exception $e) {
                    $err = 'Bu yönetici kullanıcı adı zaten kayıtlıdır.';
                }
            }
        } elseif ($action === 'edit_admin') {
            $page = 'admins';
            $aid = (int)($_POST['admin_id'] ?? 0);
            $newU = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['username'] ?? ''));
            $newP = $_POST['new_password'] ?? '';
            if ($aid <= 0 || $newU === '') {
                $err = 'Geçerli bir yönetici kullanıcı adı giriniz.';
            } elseif ($newP !== '' && strlen($newP) < 4) {
                $err = 'Yeni parola en az 4 karakter olmalıdır.';
            } else {
                try {
                    if ($newP !== '') {
                        $stmt = $db->prepare('UPDATE admin_auth SET username = ?, password_hash = ? WHERE id = ?');
                        $stmt->execute([$newU, hash_pbkdf2_str($newP), $aid]);
                    } else {
                        $stmt = $db->prepare('UPDATE admin_auth SET username = ? WHERE id = ?');
                        $stmt->execute([$newU, $aid]);
                    }
                    if ($aid === (int)$currentAdmin['id']) {
                        $_SESSION['volhost_admin'] = $newU;
                        $currentAdmin['username'] = $newU;
                    }
                    $msg = "Yönetici hesabı ({$newU}) güncellendi.";
                } catch (Exception $e) {
                    $err = 'Bu yönetici kullanıcı adı zaten kayıtlıdır.';
                }
            }
        } elseif ($action === 'delete_admin') {
            $page = 'admins';
            $aid = (int)($_POST['admin_id'] ?? 0);
            $totalAdmins = (int)$db->query('SELECT COUNT(*) FROM admin_auth')->fetchColumn();
            if ($aid === (int)$currentAdmin['id']) {
                $err = 'Aktif oturum açtığınız yönetici hesabını silemezsiniz.';
            } elseif ($totalAdmins <= 1) {
                $err = 'Sistemde en az bir yönetici hesabı bulunmalıdır.';
            } else {
                $db->prepare('DELETE FROM admin_auth WHERE id = ?')->execute([$aid]);
                $msg = 'Yönetici hesabı silindi.';
            }
        } elseif ($action === 'create_user') {
            $page = 'users';
            $u = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['username'] ?? ''));
            $p = $_POST['password'] ?? '';
            $max_sites = max(0, (int)($_POST['max_sites'] ?? 0));
            $max_emails = max(0, (int)($_POST['max_emails'] ?? 0));
            if ($u === '' || strlen($p) < 4) {
                $err = 'Geçerli bir kullanıcı adı ve en az 4 karakterli parola giriniz.';
            } else {
                $chk = $db->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
                $chk->execute([$u]);
                if ((int)$chk->fetchColumn() > 0) {
                    $err = 'Bu kullanıcı adı zaten kayıtlıdır.';
                } else {
                    try {
                        $stmt = $db->prepare('INSERT INTO users (username, password_hash, max_sites, max_emails) VALUES (?, ?, ?, ?)');
                        $stmt->execute([$u, hash_pbkdf2_str($p), $max_sites, $max_emails]);
                        $sLabel = $max_sites === 0 ? 'Sınırsız' : (string)$max_sites;
                        $eLabel = $max_emails === 0 ? 'Sınırsız' : (string)$max_emails;
                        $msg = "Kullanıcı hesabı ({$u}) oluşturuldu. Site kotası: {$sLabel}, E-posta kotası: {$eLabel}.";
                    } catch (Exception $e) {
                        $err = 'Kullanıcı kaydı sırasında veritabanı hatası oluştu: ' . $e->getMessage();
                    }
                }
            }
        } elseif ($action === 'edit_user') {
            $page = 'users';
            $uid = (int)($_POST['user_id'] ?? 0);
            $newPass = $_POST['new_password'] ?? '';
            $max_sites = max(0, (int)($_POST['max_sites'] ?? 0));
            $max_emails = max(0, (int)($_POST['max_emails'] ?? 0));
            $uRow = $db->prepare('SELECT username FROM users WHERE id = ?');
            $uRow->execute([$uid]);
            $targetUser = $uRow->fetch();
            if (!$targetUser) {
                $err = 'Düzenlenecek kullanıcı hesabı bulunamadı.';
            } elseif ($newPass !== '' && strlen($newPass) < 4) {
                $err = 'Yeni kullanıcı parolası en az 4 karakter olmalıdır.';
            } else {
                if ($newPass !== '') {
                    $stmt = $db->prepare('UPDATE users SET password_hash = ?, max_sites = ?, max_emails = ? WHERE id = ?');
                    $stmt->execute([hash_pbkdf2_str($newPass), $max_sites, $max_emails, $uid]);
                } else {
                    $stmt = $db->prepare('UPDATE users SET max_sites = ?, max_emails = ? WHERE id = ?');
                    $stmt->execute([$max_sites, $max_emails, $uid]);
                }
                $msg = "Kullanıcı hesabı ({$targetUser['username']}) güncellendi.";
            }
        } elseif ($action === 'delete_user') {
            $page = 'users';
            $uid = (int)($_POST['user_id'] ?? 0);
            $uRow = $db->prepare('SELECT username FROM users WHERE id = ?');
            $uRow->execute([$uid]);
            $targetUser = $uRow->fetch();
            if ($targetUser) {
                $sites = $db->prepare('SELECT domain FROM sites WHERE user_id = ?');
                $sites->execute([$uid]);
                foreach ($sites->fetchAll() as $s) {
                    run_helper('delete-site', $s['domain'], $targetUser['username']);
                    $db->prepare('DELETE FROM ssl_certs WHERE domain = ?')->execute([$s['domain']]);
                }
                $dbs = $db->prepare('SELECT db_name, db_user FROM user_databases WHERE user_id = ?');
                $dbs->execute([$uid]);
                foreach ($dbs->fetchAll() as $d) {
                    run_helper('delete-db', $d['db_name'], $d['db_user']);
                }
                $db->prepare('DELETE FROM user_databases WHERE user_id = ?')->execute([$uid]);
                $db->prepare('DELETE FROM mailboxes WHERE user_id = ?')->execute([$uid]);
                $db->prepare('DELETE FROM sites WHERE user_id = ?')->execute([$uid]);
                $db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                run_helper('sync-mail');
                $msg = "Kullanıcı hesabı ({$targetUser['username']}) ve bağlı tüm kaynakları kaldırıldı.";
            }
        } elseif ($action === 'issue_ssl') {
            $page = 'ssl';
            $domain = strtolower(preg_replace('/[^a-z0-9.-]/', '', $_POST['domain'] ?? ''));
            $forceHttps = !empty($_POST['force_https']) ? 1 : 0;
            $sysDomains = ['volhost.vol', 'kullanici.vol', 'phpmyadmin.vol', 'webmail.vol'];
            $chkSite = $db->prepare('SELECT COUNT(*) FROM sites WHERE domain = ?');
            $chkSite->execute([$domain]);
            if (!is_valid_domain($domain) || (!in_array($domain, $sysDomains, true) && (int)$chkSite->fetchColumn() === 0)) {
                $err = 'Geçerli bir alan adı seçiniz.';
            } else {
                if (in_array($domain, $sysDomains, true)) {
                    $forceHttps = 0;
                }
                if (run_helper('issue-ssl', $domain, (string)$forceHttps)) {
                    $db->prepare('INSERT OR REPLACE INTO ssl_certs (domain, force_https, issued_at) VALUES (?, ?, CURRENT_TIMESTAMP)')->execute([$domain, $forceHttps]);
                    $msg = "{$domain} alan adı için yerel SSL sertifikası oluşturuldu ve HTTPS etkinleştirildi.";
                } else {
                    $err = "{$domain} için SSL sertifikası oluşturulurken hata meydana geldi.";
                }
            }
        } elseif ($action === 'toggle_ssl_redirect') {
            $page = 'ssl';
            $domain = strtolower(preg_replace('/[^a-z0-9.-]/', '', $_POST['domain'] ?? ''));
            $forceHttps = !empty($_POST['force_https']) ? 1 : 0;
            if (is_valid_domain($domain) && run_helper('toggle-ssl-redirect', $domain, (string)$forceHttps)) {
                $db->prepare('UPDATE ssl_certs SET force_https = ? WHERE domain = ?')->execute([$forceHttps, $domain]);
                $msg = "{$domain} için HTTPS yönlendirme ayarı güncellendi.";
            }
        } elseif ($action === 'remove_ssl') {
            $page = 'ssl';
            $domain = strtolower(preg_replace('/[^a-z0-9.-]/', '', $_POST['domain'] ?? ''));
            if (is_valid_domain($domain)) {
                run_helper('remove-ssl', $domain);
                $db->prepare('DELETE FROM ssl_certs WHERE domain = ?')->execute([$domain]);
                $msg = "{$domain} alan adının SSL sertifikası kaldırıldı.";
            }
        } elseif ($action === 'add_note') {
            $page = 'notes';
            $title = trim($_POST['note_title'] ?? '');
            $content = trim($_POST['note_content'] ?? '');
            if ($title === '' || $content === '') {
                $err = 'Not başlığı ve içeriği boş bırakılamaz.';
            } else {
                $stmt = $db->prepare('INSERT INTO admin_notes (title, content) VALUES (?, ?)');
                $stmt->execute([$title, $content]);
                $msg = 'Yönetici notu kaydedildi.';
            }
        } elseif ($action === 'update_note') {
            $page = 'notes';
            $nid = (int)($_POST['note_id'] ?? 0);
            $title = trim($_POST['note_title'] ?? '');
            $content = trim($_POST['note_content'] ?? '');
            if ($nid <= 0 || $title === '' || $content === '') {
                $err = 'Not başlığı ve içeriği boş bırakılamaz.';
            } else {
                $stmt = $db->prepare('UPDATE admin_notes SET title = ?, content = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                $stmt->execute([$title, $content, $nid]);
                $msg = 'Yönetici notu güncellendi.';
            }
        } elseif ($action === 'delete_note') {
            $page = 'notes';
            $nid = (int)($_POST['note_id'] ?? 0);
            $db->prepare('DELETE FROM admin_notes WHERE id = ?')->execute([$nid]);
            $msg = 'Yönetici notu silindi.';
        } elseif ($action === 'fix_all_permissions') {
            $page = 'updates';
            if (run_helper('fix-permissions')) {
                $msg = 'Tüm kullanıcı web dizinlerinin sahiplik ve POSIX ACL yazma izinleri WordPress uyumlu biçimde onarıldı.';
            } else {
                $err = 'Dosya izinleri onarılırken bir hata oluştu.';
            }
        } elseif ($action === 'check_updates') {
            $page = 'updates';
            if (run_helper('check-updates')) {
                $msg = 'Sistem paket depoları tarandı ve güncel sürüm listesi yenilendi.';
            } else {
                $err = 'Sistem paket depoları taranırken bir hata oluştu.';
            }
        } elseif ($action === 'update_component') {
            $page = 'updates';
            $comp = preg_replace('/[^a-z0-9_-]/', '', $_POST['component'] ?? '');
            if ($comp !== '') {
                if (run_helper('update-component', $comp)) {
                    $msg = 'Seçilen bileşen için güncelleme işlemi arka planda başlatıldı. İşlem durumunu aşağıdaki günlük alanından takip edebilirsiniz.';
                } else {
                    $err = 'Seçilen bileşen için güncelleme başlatılamadı.';
                }
            }
        } elseif ($action === 'update_all_components') {
            $page = 'updates';
            if (run_helper('update-all')) {
                $msg = 'Tüm sistem bileşenleri için toplu güncelleme işlemi arka planda başlatıldı.';
            } else {
                $err = 'Toplu güncelleme işlemi başlatılamadı.';
            }
        } elseif ($action === 'update_panel_release') {
            $page = 'updates';
            if (run_helper('update-panel')) {
                $msg = 'VolHostLocal panel sürüm denetimi ve güncelleme işlemi arka planda başlatıldı.';
            } else {
                $err = 'Panel güncelleme işlemi başlatılamadı.';
            }
        } elseif ($action === 'save_auto_update') {
            $page = 'updates';
            $mode = ($_POST['update_mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
            $freq = in_array($_POST['update_freq'] ?? 'daily', ['daily', 'weekly', 'monthly'], true) ? $_POST['update_freq'] : 'daily';
            if (run_helper('set-auto-update', $mode, $freq)) {
                $msg = $mode === 'auto'
                    ? 'Otomatik sistem güncelleme zamanlayıcısı etkinleştirildi.'
                    : 'Otomatik güncelleme devre dışı bırakıldı; güncellemeler manuel onay ile gerçekleştirilecektir.';
            } else {
                $err = 'Otomatik güncelleme zamanlayıcısı kaydedilemedi.';
            }
        }
    }
}

$scheme = current_scheme();
$nav = $currentAdmin ? [
    'Sistem Bilgileri' => '/?page=system',
    'Kullanıcılar' => '/?page=users',
    'Yöneticiler' => '/?page=admins',
    'SSL Yönetimi' => '/?page=ssl',
    'Sistem Güncellemeleri' => '/?page=updates',
    'Profilim' => '/?page=profile',
    'Notlar' => '/?page=notes',
    'Kullanıcı Paneli' => $scheme . '://kullanici.vol',
    'phpMyAdmin' => $scheme . '://phpmyadmin.vol',
    'Webmail' => $scheme . '://webmail.vol',
    'Oturumu Kapat' => '/?logout=1'
] : [];

render_header('VolHostLocal Ana Yönetim Merkezi', 'Sunucu, Kullanıcı, SSL ve Altyapı Kontrol Paneli', $nav, '/?page=' . $page);

if ($msg) echo '<div class="alert alert-ok" role="status">' . htmlspecialchars($msg) . '</div>';
if ($err) echo '<div class="alert alert-err" role="alert">' . htmlspecialchars($err) . '</div>';

if ($adminCount === 0) {
    echo '<section class="card"><h2>İlk Kurulum: Ana Yönetici Hesabı Oluşturma</h2>';
    echo '<p>Sistemi yönetmek için ana yönetici kullanıcı adı ve parolasını belirleyin.</p>';
    echo '<form method="post" action="/">' . csrf_field() . '<input type="hidden" name="action" value="setup_admin">';
    echo '<div class="form-group"><label for="su_user">Yönetici Kullanıcı Adı</label><input id="su_user" type="text" name="username" value="admin" required></div>';
    echo '<div class="form-group"><label for="su_pass">Yönetici Parolası</label><input id="su_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Yönetici Hesabını Kaydet</button></form></section>';
} elseif (!$currentAdmin) {
    echo '<section class="card"><h2>Yönetici Girişi</h2>';
    echo '<form method="post" action="/">' . csrf_field() . '<input type="hidden" name="action" value="login">';
    echo '<div class="form-group"><label for="lg_user">Yönetici Kullanıcı Adı</label><input id="lg_user" type="text" name="username" required></div>';
    echo '<div class="form-group"><label for="lg_pass">Yönetici Parolası</label><input id="lg_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Giriş Yap</button></form></section>';
} elseif ($page === 'system') {
    $tel = get_server_telemetry();
    $uCnt = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $sCnt = (int)$db->query('SELECT COUNT(*) FROM sites')->fetchColumn();
    $mCnt = (int)$db->query('SELECT COUNT(*) FROM mailboxes')->fetchColumn();
    $dCnt = (int)$db->query('SELECT COUNT(*) FROM user_databases')->fetchColumn();

    echo '<section class="card"><h2>Genel Kaynak Özeti</h2><div class="grid-2">';
    echo '<div class="stat-box">Toplam Kullanıcı<strong>' . $uCnt . '</strong></div>';
    echo '<div class="stat-box">Aktif Web Sitesi<strong>' . $sCnt . '</strong></div>';
    echo '<div class="stat-box">E-Posta Hesabı<strong>' . $mCnt . '</strong></div>';
    echo '<div class="stat-box">MariaDB Veritabanı<strong>' . $dCnt . '</strong></div>';
    echo '</div></section>';

    echo '<section class="card"><h2>Sistem ve Sunucu Bilgileri</h2>';
    echo '<table><tbody>';
    echo '<tr><th>Sunucu Adı</th><td>' . htmlspecialchars($tel['hostname']) . '</td><th>Yerel IP Adresleri</th><td><code>' . htmlspecialchars($tel['ips']) . '</code></td></tr>';
    echo '<tr><th>İşlemci (CPU)</th><td>' . htmlspecialchars($tel['cpu']) . '</td><th>İşlemci Sıcaklığı</th><td><strong>' . htmlspecialchars($tel['temp']) . '</strong></td></tr>';
    echo '<tr><th>Bellek (RAM) Kullanımı</th><td>' . htmlspecialchars($tel['ram']) . '</td><th>Disk Kullanımı (/)</th><td>' . htmlspecialchars($tel['disk']) . '</td></tr>';
    echo '<tr><th>Çalışma Süresi (Uptime)</th><td>' . htmlspecialchars($tel['uptime']) . '</td><th>Sistem Yükü (Load)</th><td>' . htmlspecialchars($tel['load']) . '</td></tr>';
    echo '<tr><th>Çekirdek / Mimari</th><td>' . htmlspecialchars($tel['kernel']) . '</td><th>PHP Sürümü</th><td>' . htmlspecialchars($tel['php']) . '</td></tr>';
    echo '<tr><th>Apache2</th><td>' . htmlspecialchars($tel['services']['apache2']) . '</td><th>MariaDB</th><td>' . htmlspecialchars($tel['services']['mariadb']) . '</td></tr>';
    echo '<tr><th>Postfix (SMTP)</th><td>' . htmlspecialchars($tel['services']['postfix']) . '</td><th>Dovecot (IMAP)</th><td>' . htmlspecialchars($tel['services']['dovecot']) . '</td></tr>';
    echo '</tbody></table></section>';
} elseif ($page === 'users') {
    echo '<section class="card"><h2>Yeni Kullanıcı Hesabı Ekle</h2>';
    echo '<p>Sınırsız kullanım hakkı tanımlamak için kota alanlarına <strong>0</strong> değerini giriniz.</p>';
    echo '<form method="post" action="/?page=users">' . csrf_field() . '<input type="hidden" name="action" value="create_user">';
    echo '<div class="form-group"><label for="cu_name">Kullanıcı Adı (Küçük harf ve rakam)</label><input id="cu_name" type="text" name="username" placeholder="ornek: volkano" required></div>';
    echo '<div class="form-group"><label for="cu_pass">Kullanıcı Parolası</label><input id="cu_pass" type="password" name="password" required></div>';
    echo '<div class="form-group"><label for="cu_sites">Maksimum Web Sitesi Kotası (0 = Sınırsız)</label><input id="cu_sites" type="number" name="max_sites" min="0" value="0" required></div>';
    echo '<div class="form-group"><label for="cu_emails">Maksimum E-Posta Hesabı Kotası (0 = Sınırsız)</label><input id="cu_emails" type="number" name="max_emails" min="0" value="0" required></div>';
    echo '<button type="submit">Kullanıcı Hesabını Oluştur</button></form></section>';

    $users = $db->query('SELECT u.*, (SELECT COUNT(*) FROM sites s WHERE s.user_id = u.id) AS site_count, (SELECT COUNT(*) FROM mailboxes m WHERE m.user_id = u.id) AS mail_count FROM users u ORDER BY u.id DESC')->fetchAll();
    echo '<section class="card"><h2>Kayıtlı Kullanıcılar ve Hesap Düzenleme</h2>';
    if (empty($users)) {
        echo '<p>Henüz oluşturulmuş kullanıcı hesabı bulunmamaktadır.</p>';
    } else {
        echo '<table><thead><tr><th>Kullanıcı Adı</th><th>Kullanım (Site / E-Posta)</th><th>Hesap ve Kota Düzenle (0 = Sınırsız)</th><th>Sil</th></tr></thead><tbody>';
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $sQuota = (int)$u['max_sites'] === 0 ? 'Sınırsız' : (string)(int)$u['max_sites'];
            $eQuota = (int)$u['max_emails'] === 0 ? 'Sınırsız' : (string)(int)$u['max_emails'];
            echo '<tr>';
            echo '<td><strong>' . htmlspecialchars($u['username']) . '</strong></td>';
            echo '<td>Site: ' . (int)$u['site_count'] . ' / ' . $sQuota . '<br>E-Posta: ' . (int)$u['mail_count'] . ' / ' . $eQuota . '</td>';
            echo '<td><form method="post" action="/?page=users" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="edit_user"><input type="hidden" name="user_id" value="' . $uid . '">';
            echo '<label class="sr-only" for="up_' . $uid . '">Yeni Parola</label><input id="up_' . $uid . '" type="password" name="new_password" placeholder="Yeni parola (opsiyonel)">';
            echo '<label class="sr-only" for="us_' . $uid . '">Site Kotası</label><input id="us_' . $uid . '" type="number" name="max_sites" min="0" value="' . (int)$u['max_sites'] . '" title="Site Kotası (0 = Sınırsız)">';
            echo '<label class="sr-only" for="ue_' . $uid . '">E-Posta Kotası</label><input id="ue_' . $uid . '" type="number" name="max_emails" min="0" value="' . (int)$u['max_emails'] . '" title="E-Posta Kotası (0 = Sınırsız)">';
            echo '<button type="submit">Kaydet</button></form></td>';
            echo '<td><form method="post" action="/?page=users">' . csrf_field() . '<input type="hidden" name="action" value="delete_user"><input type="hidden" name="user_id" value="' . $uid . '"><button type="submit" class="danger">Sil</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';
} elseif ($page === 'admins') {
    echo '<section class="card"><h2>Yeni Yönetici Hesabı Ekle</h2>';
    echo '<form method="post" action="/?page=admins">' . csrf_field() . '<input type="hidden" name="action" value="create_admin">';
    echo '<div class="form-group"><label for="na_user">Yönetici Kullanıcı Adı</label><input id="na_user" type="text" name="username" placeholder="ornek: yonetici2" required></div>';
    echo '<div class="form-group"><label for="na_pass">Yönetici Parolası</label><input id="na_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Yönetici Oluştur</button></form></section>';

    $admins = $db->query('SELECT * FROM admin_auth ORDER BY id ASC')->fetchAll();
    echo '<section class="card"><h2>Kayıtlı Yöneticiler</h2>';
    echo '<table><thead><tr><th>ID</th><th>Kullanıcı Adı ve Parola Düzenle</th><th>Sil</th></tr></thead><tbody>';
    foreach ($admins as $adm) {
        $aid = (int)$adm['id'];
        echo '<tr>';
        echo '<td>' . $aid . ($aid === (int)$currentAdmin['id'] ? ' (Aktif)' : '') . '</td>';
        echo '<td><form method="post" action="/?page=admins" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="edit_admin"><input type="hidden" name="admin_id" value="' . $aid . '">';
        echo '<label class="sr-only" for="au_' . $aid . '">Yönetici Kullanıcı Adı</label><input id="au_' . $aid . '" type="text" name="username" value="' . htmlspecialchars($adm['username']) . '" required>';
        echo '<label class="sr-only" for="ap_' . $aid . '">Yeni Parola</label><input id="ap_' . $aid . '" type="password" name="new_password" placeholder="Yeni parola (opsiyonel)">';
        echo '<button type="submit">Güncelle</button></form></td>';
        echo '<td>';
        if ($aid !== (int)$currentAdmin['id']) {
            echo '<form method="post" action="/?page=admins">' . csrf_field() . '<input type="hidden" name="action" value="delete_admin"><input type="hidden" name="admin_id" value="' . $aid . '"><button type="submit" class="danger">Sil</button></form>';
        } else {
            echo '-';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></section>';
} elseif ($page === 'ssl') {
    $allSites = $db->query('SELECT s.domain, u.username FROM sites s JOIN users u ON u.id = s.user_id ORDER BY s.domain ASC')->fetchAll();
    $certRows = $db->query('SELECT * FROM ssl_certs')->fetchAll();
    $certMap = [];
    foreach ($certRows as $cr) {
        $certMap[$cr['domain']] = $cr;
    }

    $targets = [
        ['domain' => 'volhost.vol', 'owner' => 'Sistem (Ana Yönetim Paneli)', 'is_sys' => true],
        ['domain' => 'kullanici.vol', 'owner' => 'Sistem (Kullanıcı Paneli)', 'is_sys' => true],
        ['domain' => 'phpmyadmin.vol', 'owner' => 'Sistem (phpMyAdmin)', 'is_sys' => true],
        ['domain' => 'webmail.vol', 'owner' => 'Sistem (Roundcube Webmail)', 'is_sys' => true]
    ];
    foreach ($allSites as $as) {
        $targets[] = ['domain' => $as['domain'], 'owner' => 'Kullanıcı: ' . $as['username'], 'is_sys' => false];
    }

    echo '<section class="card"><h2>Yerel Kök Sertifika Otoritesi (Root CA)</h2><p>Oluşturulan tüm <code>.vol</code> SSL sertifikaları VolHostLocal Yerel Root CA ile imzalanır. Aşağıdaki kök sertifikayı tarayıcınıza (Yetkililer / Authorities) bir kez eklediğinizde tüm <code>https://*.vol</code> siteleri tarayıcı uyarısı olmadan güvenli kilit simgesiyle açılır.</p><a class="btn-link" href="/?page=ssl&download_root_ca=1">Root CA Sertifikasını İndir (volhostlocal-rootCA.crt)</a></section>
    <section class="card"><h2>Yerel SSL Sertifikası Oluştur / Yenile</h2>';
    echo '<p>Seçilen alan adı için 10 yıllık (3650 gün) SAN destekli yerel SSL sertifikası üretilir ve Apache 443 sanal konağı otomatik yapılandırılır.</p>';
    echo '<form method="post" action="/?page=ssl">' . csrf_field() . '<input type="hidden" name="action" value="issue_ssl">';
    echo '<div class="form-group"><label for="ssl_dom">Alan Adı Seçimi</label><select id="ssl_dom" name="domain">';
    foreach ($targets as $t) {
        echo '<option value="' . htmlspecialchars($t['domain']) . '">' . htmlspecialchars($t['domain'] . ' (' . $t['owner'] . ')') . '</option>';
    }
    echo '</select></div>';
    echo '<div class="form-group"><label><input type="checkbox" name="force_https" value="1"> Kullanıcı siteleri için HTTP isteklerini otomatik HTTPS adresine yönlendir</label></div>';
    echo '<button type="submit">SSL Sertifikası Oluştur</button></form></section>';

    echo '<section class="card"><h2>Sistem ve Kullanıcı Alan Adları SSL Durumu</h2>';
    echo '<table><thead><tr><th>Alan Adı</th><th>Sahibi / Rolü</th><th>SSL Durumu</th><th>HTTPS Yönlendirme</th><th>İşlemler</th></tr></thead><tbody>';
    foreach ($targets as $t) {
        $dom = $t['domain'];
        $info = get_ssl_info($dom);
        $force = isset($certMap[$dom]) ? (int)$certMap[$dom]['force_https'] : 0;
        echo '<tr>';
        if ($info['active']) {
            echo '<td><a href="https://' . htmlspecialchars($dom) . '" target="_blank"><strong>https://' . htmlspecialchars($dom) . '</strong></a></td>';
        } else {
            echo '<td>' . htmlspecialchars($dom) . '</td>';
        }
        echo '<td>' . htmlspecialchars($t['owner']) . '</td>';
        if ($info['active']) {
            echo '<td><span class="badge-ok">Aktif</span><br><small>Bitiş: ' . htmlspecialchars($info['valid_to']) . '</small></td>';
        } else {
            echo '<td><span class="badge-off">Sertifika Yok</span></td>';
        }
        echo '<td>';
        if ($info['active'] && !$t['is_sys']) {
            $nextForce = $force === 1 ? 0 : 1;
            $btnTxt = $force === 1 ? 'Yönlendirmeyi Kapat' : 'HTTPS Zorla';
            echo '<form method="post" action="/?page=ssl" style="display:inline;">' . csrf_field() . '<input type="hidden" name="action" value="toggle_ssl_redirect"><input type="hidden" name="domain" value="' . htmlspecialchars($dom) . '"><input type="hidden" name="force_https" value="' . $nextForce . '"><button type="submit" class="secondary">' . $btnTxt . '</button></form>';
        } else {
            echo $t['is_sys'] ? 'Opsiyonel HTTPS' : '-';
        }
        echo '</td>';
        echo '<td><div class="inline-form">';
        echo '<form method="post" action="/?page=ssl">' . csrf_field() . '<input type="hidden" name="action" value="issue_ssl"><input type="hidden" name="domain" value="' . htmlspecialchars($dom) . '"><input type="hidden" name="force_https" value="' . $force . '"><button type="submit">' . ($info['active'] ? 'Yenile' : 'SSL Kur') . '</button></form>';
        if ($info['active']) {
            echo '<a href="/?page=ssl&view_cert=' . urlencode($dom) . '" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;text-decoration:none;color:#0f172a;font-weight:600;font-size:0.9rem;">CRT Gör</a>';
            echo '<form method="post" action="/?page=ssl">' . csrf_field() . '<input type="hidden" name="action" value="remove_ssl"><input type="hidden" name="domain" value="' . htmlspecialchars($dom) . '"><button type="submit" class="danger">Kaldır</button></form>';
        }
        echo '</div></td></tr>';
    }
    echo '</tbody></table></section>';

    if (!empty($_GET['view_cert'])) {
        $vDom = strtolower(preg_replace('/[^a-z0-9.-]/', '', $_GET['view_cert']));
        $vInfo = get_ssl_info($vDom);
        if ($vInfo['active']) {
            echo '<section class="card"><h2>Sertifika Dosyası (PEM): ' . htmlspecialchars($vDom) . '</h2>';
            echo '<textarea readonly aria-label="SSL Sertifika PEM İçeriği">' . htmlspecialchars($vInfo['pem']) . '</textarea></section>';
        }
    }
} elseif ($page === 'updates') {
    $updDir = '/var/lib/volhostlocal/updates';
    $statusFile = $updDir . '/status.json';
    $lastCheckFile = $updDir . '/last_check.txt';
    $scheduleFile = $updDir . '/schedule.json';
    $jobStateFile = $updDir . '/job.state';
    $logFile = $updDir . '/last_run.log';

    $items = is_file($statusFile) ? (json_decode((string)file_get_contents($statusFile), true) ?: []) : [];
    $lastCheck = is_file($lastCheckFile) ? trim((string)file_get_contents($lastCheckFile)) : 'Henüz denetlenmedi';
    $schedule = is_file($scheduleFile) ? (json_decode((string)file_get_contents($scheduleFile), true) ?: ['mode' => 'manual', 'freq' => 'daily']) : ['mode' => 'manual', 'freq' => 'daily'];
    $jobState = is_file($jobStateFile) ? trim((string)file_get_contents($jobStateFile)) : 'idle';
    $runLog = is_file($logFile) ? (string)file_get_contents($logFile) : 'Henüz kaydedilmiş bir güncelleme günlüğü bulunmamaktadır.';

    if ($jobState === 'running') {
        echo '<div class="alert alert-ok" role="status">Arka planda bir güncelleme görevi devam etmektedir. Sayfayı yenileyerek güncel durumu ve işlem günlüğünü izleyebilirsiniz.</div>';
    }

    echo '<section class="card"><h2>Sistem ve Yazılım Güncelleme Merkezi</h2>';
    echo '<p>Son Depo Denetimi: <strong>' . htmlspecialchars($lastCheck) . '</strong> | Kurulu Panel Sürümü: <strong>v5.0.0</strong></p>';
    echo '<div class="inline-form">';
    echo '<form method="post" action="/?page=updates">' . csrf_field() . '<input type="hidden" name="action" value="check_updates"><button type="submit">Güncellemeleri Denetle</button></form>';
    echo '<form method="post" action="/?page=updates">' . csrf_field() . '<input type="hidden" name="action" value="update_all_components"><button type="submit" class="secondary">Tüm Bileşenleri Güncelle</button></form>';
    echo '<form method="post" action="/?page=updates">' . csrf_field() . '<input type="hidden" name="action" value="update_panel_release"><button type="submit" class="secondary">VolHostLocal Panelini Güncelle</button></form>
    <form method="post" action="/?page=updates">' . csrf_field() . '<input type="hidden" name="action" value="fix_all_permissions"><button type="submit" class="secondary">Site Dosya İzinlerini Onar</button></form>';
    echo '</div></section>';

    echo '<section class="card"><h2>Sunucu Bileşenleri ve Sürüm Durumu</h2>';
    if (empty($items)) {
        echo '<p>Sürüm bilgilerini listelemek için <strong>Güncellemeleri Denetle</strong> düğmesine basınız.</p>';
    } else {
        echo '<table><thead><tr><th>Bileşen Adı</th><th>Mevcut Sürüm</th><th>Depodaki Sürüm</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>';
        foreach ($items as $it) {
            $k = htmlspecialchars($it['key'] ?? '');
            $nm = htmlspecialchars($it['name'] ?? '');
            $inst = htmlspecialchars($it['installed'] ?? '-');
            $cand = htmlspecialchars($it['candidate'] ?? '-');
            $hasUpd = !empty($it['has_update']);
            echo '<tr>';
            echo '<td><strong>' . $nm . '</strong></td>';
            echo '<td>' . $inst . '</td>';
            echo '<td>' . $cand . '</td>';
            echo '<td>' . ($hasUpd ? '<span class="badge-off">Güncelleme Mevcut</span>' : '<span class="badge-ok">Güncel</span>') . '</td>';
            echo '<td><form method="post" action="/?page=updates">' . csrf_field() . '<input type="hidden" name="action" value="update_component"><input type="hidden" name="component" value="' . $k . '"><button type="submit">' . ($hasUpd ? 'Güncelle' : 'Yeniden Denetle / Yükselt') . '</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';

    $curMode = ($schedule['mode'] ?? 'manual') === 'auto' ? 'auto' : 'manual';
    $curFreq = $schedule['freq'] ?? 'daily';
    echo '<section class="card"><h2>Otomatik Güncelleme Zamanlayıcısı</h2>';
    echo '<form method="post" action="/?page=updates">' . csrf_field() . '<input type="hidden" name="action" value="save_auto_update">';
    echo '<div class="form-group"><label for="upd_mode">Güncelleme Çalışma Modu</label><select id="upd_mode" name="update_mode">';
    echo '<option value="manual"' . ($curMode === 'manual' ? ' selected' : '') . '>Manuel (Yalnızca yönetici onayı ile güncelle)</option>';
    echo '<option value="auto"' . ($curMode === 'auto' ? ' selected' : '') . '>Otomatik (Belirlenen periyotta arka planda güncelle)</option>';
    echo '</select></div>';
    echo '<div class="form-group"><label for="upd_freq">Otomatik Güncelleme Periyodu (Saat 03:00)</label><select id="upd_freq" name="update_freq">';
    echo '<option value="daily"' . ($curFreq === 'daily' ? ' selected' : '') . '>Her Gün (03:00)</option>';
    echo '<option value="weekly"' . ($curFreq === 'weekly' ? ' selected' : '') . '>Haftalık (Pazar 03:00)</option>';
    echo '<option value="monthly"' . ($curFreq === 'monthly' ? ' selected' : '') . '>Aylık (Ayın 1. Günü 03:00)</option>';
    echo '</select></div>';
    echo '<button type="submit">Zamanlayıcı Ayarlarını Kaydet</button></form></section>';

    echo '<section class="card"><h2>Son Güncelleme İşlem Günlüğü</h2>';
    echo '<textarea readonly aria-label="Son Güncelleme İşlem Günlüğü">' . htmlspecialchars($runLog) . '</textarea></section>';
} elseif ($page === 'profile') {
    echo '<section class="card"><h2>Yönetici Profil Bilgileri</h2>';
    echo '<form method="post" action="/?page=profile">' . csrf_field() . '<input type="hidden" name="action" value="update_profile">';
    echo '<div class="form-group"><label for="adm_u">Kullanıcı Adınız</label><input id="adm_u" type="text" name="admin_username" value="' . htmlspecialchars($currentAdmin['username']) . '" required></div>';
    echo '<div class="form-group"><label for="adm_p">Yeni Parola (Değiştirmek istemiyorsanız boş bırakınız)</label><input id="adm_p" type="password" name="admin_password" placeholder="En az 4 karakter"></div>';
    echo '<button type="submit">Profil Bilgilerini Kaydet</button></form></section>';
} elseif ($page === 'notes') {
    echo '<section class="card"><h2>Yeni Yönetici Notu Ekle</h2>';
    echo '<form method="post" action="/?page=notes">' . csrf_field() . '<input type="hidden" name="action" value="add_note">';
    echo '<div class="form-group"><label for="nt_title">Not Başlığı</label><input id="nt_title" type="text" name="note_title" placeholder="Örnek: Sunucu bakım ve port bilgileri" required></div>';
    echo '<div class="form-group"><label for="nt_content">Not İçeriği</label><textarea id="nt_content" name="note_content" placeholder="Notunuzu buraya yazınız..." required></textarea></div>';
    echo '<button type="submit">Notu Kaydet</button></form></section>';

    $notes = $db->query('SELECT * FROM admin_notes ORDER BY updated_at DESC, id DESC')->fetchAll();
    echo '<section class="card"><h2>Kayıtlı Notlar</h2>';
    if (empty($notes)) {
        echo '<p>Henüz eklenmiş yönetici notu bulunmamaktadır.</p>';
    } else {
        foreach ($notes as $n) {
            $nid = (int)$n['id'];
            echo '<div class="card" style="background:#f8fafc;">';
            echo '<form method="post" action="/?page=notes">' . csrf_field() . '<input type="hidden" name="action" value="update_note"><input type="hidden" name="note_id" value="' . $nid . '">';
            echo '<div class="form-group"><label for="nt_t_' . $nid . '">Başlık (Son güncelleme: ' . htmlspecialchars($n['updated_at']) . ')</label><input id="nt_t_' . $nid . '" type="text" name="note_title" value="' . htmlspecialchars($n['title']) . '" required></div>';
            echo '<div class="form-group"><label for="nt_c_' . $nid . '">İçerik</label><textarea id="nt_c_' . $nid . '" name="note_content" required>' . htmlspecialchars($n['content']) . '</textarea></div>';
            echo '<button type="submit">Notu Güncelle</button></form>';
            echo '<form method="post" action="/?page=notes" style="margin-top:8px;">' . csrf_field() . '<input type="hidden" name="action" value="delete_note"><input type="hidden" name="note_id" value="' . $nid . '"><button type="submit" class="danger">Notu Sil</button></form>';
            echo '</div>';
        }
    }
    echo '</section>';
}

render_footer();
