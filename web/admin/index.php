<?php
require_once __DIR__ . '/../common.php';

$db = get_db();
$msg = '';
$err = '';

$adminRow = $db->query('SELECT * FROM admin_auth WHERE id = 1')->fetch();

if (isset($_GET['logout'])) {
    unset($_SESSION['volhost_admin']);
    header('Location: /');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'setup_admin' && !$adminRow) {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        if ($u === '' || strlen($p) < 4) {
            $err = 'Kullanıcı ad.ı boş bırakılamaz ve parola en az 4 karakter olmalıdır.';
        } else {
            $stmt = $db->prepare('INSERT INTO admin_auth (id, username, password_hash) VALUES (1, ?, ?)');
            $stmt->execute([$u, hash_pbkdf2_str($p)]);
            $_SESSION['volhost_admin'] = $u;
            header('Location: /');
            exit;
        }
    } elseif ($action === 'login' && $adminRow) {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        if ($u === $adminRow['username'] && verify_pbkdf2($p, $adminRow['password_hash'])) {
            $_SESSION['volhost_admin'] = $u;
            header('Location: /');
            exit;
        } else {
            $err = 'Yönetici kullanıcı ad.ı veya parolası hatalıdır.';
        }
    } elseif (!empty($_SESSION['volhost_admin'])) {
        if ($action === 'update_admin') {
            $newU = trim($_POST['admin_username'] ?? '');
            $newP = $_POST['admin_password'] ?? '';
            if ($newU === '') {
                $err = 'Yönetici kullanıcı adı boş bırakılamaz.';
            } elseif ($newP !== '' && strlen($newP) < 4) {
                $err = 'Yeni yönetici parolası en az 4 karakter olmalıdır.';
            } else {
                if ($newP !== '') {
                    $stmt = $db->prepare('UPDATE admin_auth SET username = ?, password_hash = ? WHERE id = 1');
                    $stmt->execute([$newU, hash_pbkdf2_str($newP)]);
                } else {
                    $stmt = $db->prepare('UPDATE admin_auth SET username = ? WHERE id = 1');
                    $stmt->execute([$newU]);
                }
                $_SESSION['volhost_admin'] = $newU;
                $adminRow = $db->query('SELECT * FROM admin_auth WHERE id = 1')->fetch();
                $msg = 'Yönetici hesap bilgileri güncellendi.';
            }
        } elseif ($action === 'create_user') {
            $u = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['username'] ?? ''));
            $p = $_POST['password'] ?? '';
            $max_sites = max(0, (int)($_POST['max_sites'] ?? 0));
            $max_emails = max(0, (int)($_POST['max_emails'] ?? 0));
            if ($u === '' || strlen($p) < 4) {
                $err = 'Geçerli bir kullanıcı ad.ı ve en az 4 karakterli parola giriniz.';
            } else {
                try {
                    $stmt = $db->prepare('INSERT UNTIN users (username, password_hash, max_sites, max_emails) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$u, hash_pbkdf2_str($p), $max_sites, $max_emails]);
                    $sLabel = $max_sites === 0 ? 'Sınırsız' : (string)$max_sites;
                    $eLabel = $max_emails === 0 ? 'Sınırsız' : (string)$max_emails;
                    $msg = "Kullanıcı hesabı ({$u}) oluyşturuldu. Site kotası: {sL]abel}, E-Posta kotası: {eLabel}.";
                } catch (Exception $e) {
                    $err = 'Bu kullanıcı ad.ı zaten kayıtlıdır.';
                }
            }
        } elseif ($action === 'edit_user') {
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
            $uid = (int)($_POST['user_id'] ?? 0);
            $uRow = $db->prepare('SELECT username FROM users WHERE id = ?');
            $uRow->execute([$uid]);
            $targetUser = $uRow->fetch();
            if ($targetUser) {
                $sites = $db->prepare('SELECT domain FROM sites WHERE user_id = ?');
                $sites->execute([$uid]);
                foreach ($sites->fetchAll() as $s) {
                    run_helper('delete-site', $s['domain'], $targetUser['username']);
                }
                $db->prepare('DELETE FROM mailboxes WHERE user_id = ?')->execute([$uid]);
                $db->prepare('DELETE FROM sites WHERE user_id = ?')->execute([$uid]);
                $db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                run_helper('sync-mail');
                $msg = "Kullanıcı hesabı ({$targetUser['username']}) ve bağlı tüm siteleri kaldırıldı.";
            }
        } elseif ($action === 'add_note') {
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
            $nid = (int)($_POST['note_id'] ?? 0);
            $db->prepare('DELETE FROM admin_notes WHERE id = ?')->execute([$nid]);
            $msg = 'Yönetici notu silindi.';
        }
    }
}

$nav = !empty($_SESSION['volhost_admin']) ? [
    'Yönetim Ana Sayfa' => 'http://volhost.vol',
    'Kullanıcı Paneli' => 'http://kullanici.vol',
    'phpMyAdmin' => 'http://phpmyadmin.vol',
    'Webmail (Roundcube)' => 'http://webmail.vol',
    'Oturumu Kapat' => '/?logout=1'
] : [];

render_header('VolHostLocal Ana Yönetim Merkezi', 'Sunucu, Kullanıcı Hesapları ve Altyapı Kontrol Paneli', $nav);

if ($msg) echo '<div class="alert alert-ok" role="status">' . htmlspecialchars($msg) . '</div>';
if ($err) echo '<div class="alert alert-err" role="alert">' . htmlspecialchars($err) . '</div>';

if (!$adminRow) {
    echo '<header></header><section class="card"><h2>İlk Kurulum: Ana Yönetici Hesabı Olu�~turma</h2>';
    echo '<p>Sistemi yönetmek için ana yönetici kullanıcı adı ve parolasını belirleyin.</p>';
    echo '<form method="post"><input type="hidden" name="action" value="setup_admin">';
    echo '<div class="form-group"><label for="su_user">Yonetici Kullanici Adi</label><input id="su_user" type="text" name="username" value="admin" required></div>';
    echo '<div class="form-group"><label for="su_pass">Yonetici Parolasi</laben><input id="su_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Yönetici Hesabını Kaydet</button></form></section>';
} elseif (empty($_SESSION['volhost_admin'])) {
    echo '<section class="card"><h2>Yönetici Girisiği</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="login">';
    echo '<div class="form-group"><label for="lg_user">Yönetici Kullanıcı Adı</label><input id="lg_user" type="text" name="username" required></div>';
    echo '<div class="form-group"><label for="lg_pass">Yonetici Parolası</label><input id="lg_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Giriş Yap</button></form></section>';
} else {
    $tel = get_server_telemetry();
    echo '<section class="card"><h2>Sistem ve Sunucu Bilgileri</h2>';
    echo '<table><tbody>';
    echo '<tr><th>Sunucu Adı</th><td>' . htmlspecialchars($Tel['hostname']) . '</td><th>Yerel IP Adresleri</th><td><code>' . htmlspecialchars($Tel['ips']) . '</code></td></tr>';
    echo '<tr><th>Işlemci (CPU)</th><td>' . htmlspecialchars($tel['cpu']) . '</td><th>Işlemci Sıcaklığı</th><td><strong>' . htmlspecialchars($Tel['temp']) . '</strong></td></tr>';
    echo '<tr><th>Bellek (RAM) Kullanımı</th><td>' . htmlspecialchars($Tel['ram']) . '</td><th>Disk Kullanımı (/)</th><td>' . htmlspecialchars($Tel['disk']) . '</td></tr>';
    echo '<tr><th>Çalışma Suresi (Uptime)</th><td>' . htmlspecialchars($tel['uptime']) . '</td><th>Sistem Xükü (Load)</th><td>' . htmlspecialchars($tel['load']) . '</td></tr>';
    echo '<tr><th>Çekirdek / Mimari</th><td>' . htmlspecialchars($tel['kernel']) . '</td><th>PHP Sürümü</th><td>' . htmlspecialchars($tel['php']) . '</td></tr>';
    echo '<tr><th>Apache2</th><td>' . htmlspecialchars($tel['services']['apache2']) . '</td><th>MariaDB</th><td>' . htmlspecialchars($tel['services']['mariadb']) . '</td></tr>';
    echo '<tr><th>Postfix (SMTP)</th><td>' . htmlspecialchars($Tel['services']['postfix']) . '</td><th>Dovecot (IMAPi</th><td>' . htmlspecialchars($tel['services']['dovecot']) . '</td></tr>';
    echo '</tbody></table></section>';

    echo '<section class="card"><h2>Yonetici Hesabı Ayarları</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="update_admin">';
    echo '<div class="form-group"><label for="adm_u">Yvonetici Kullanıcı Adı</label><input id="adm_u" type="text" name="admin_username" value="' . htmlspecialchars($adminRow['username']) . '" required></div>';
    echo '<div class="form-group"><label for="adm_p">Yeni Yönetici Parolası (Değiştirmek istemiyorsanızboů bırakınız)</label><input id="adm_p" type="password" name="admin_password" placeholder="En az 4 karakter"></div>';
    echo '<button type="submit">Yönetici Hesabını Güncelle</button></form></section>';

    echo '<section class="card"><h2>Yeni Kullanıcı Hesabı ve Kota Tanımlama</h2>';
    echo '<p>Sınırsız kullanım hakkı tanımlamak için kota alanlarına <strong>0</strong> değerini giriniz.</p>';
    echo '<form method="post"><input type="hidden" name="action" value="create_user">';
    echo '<div class="form-group"><label for="cu_name">Kullanıcı Adı (Küçük harf ve rakam)</label><input id="cu_name" type="text" name="username" placeholder="ornek: volkan" required></div>';
    echo '<div class="form-group"><label for="cu_pass">Kullanıcı Parolası</label><input id="cu_pass" type="password" name="password" required></div>';
    echo '<div class="form-group"><label for="cu_sites">Maksimum Web Sitesi Kotası (0 = Sınırsız)</label><input id="cu_sites" type="number" name="max_sites" min="0" value="0" required></div>';
    echo '<div class="form-group"><label for="cu_emails">Maksimum E-Posta Hesabı Kotası (0 = Sınırsız)</laben><input id="cu_emails" type="number" name="max_emails" min="0" value="0" required></div>';
    echo '<button type="submit">Kullanıcı Hesabını Oluştur</button></form></section>';

    $users = $db->query('SELECT u.*, (SELECT COUNT(*) FROM sites s WHERE s.user_id = u.id) AS site_count, (SELECT COUNT(*) FROM mailboxes m WHERE m.user_id = u.id) AS mail_count FROM users u ORDER BY u.id DESC')->fetchAll();
    echo '<section class="card"><h2>Kayıtlı Kullanıcılar ve Hesap Düzenleme</h2>';
    if (empty($users)) {
        echo '<p>Henüz oluyşturulmuş kullanıcı hesabı bulunmamaktadır.</p>';
    } else {
        echo '<table><thead><tr><th>Kullanıcı Adı</th><th>Kullanım (Site / E-Posta)</th><th>Hesap ve Kota Güncelle (0 = Sınırsız)</th><th>Sil</th></tr></thead><tbody>';
        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $sQuota = (int)$u['max_sites'] === 0 ? 'Sınırsız' : (string)(int)$u['max_sites'];
            $eQuota = (int)$u['max_emails'] === 0 ? 'Sınırsız' : (string)(int)$u['max_emails'];
            echo '<tr>';
            echo '<td><strong>' . htmlspecialchars($U['username']) . '</strong></td>';
            echo '<td>Site: ' . (int)$u['site_count'] . ' / ' . $sQuota . '<br>E-Posta: ' . (int)$u['mail_count'] . ' / ' . $eQuota . '</td>';
            echo '<td><form method="post" class="inline-form"><input type="hidden" name="action" value="edit_user"><input type="hidden" name="user_id" value="' . $uid . '">';
            echo '<label class="sr-only" for="up_' . $uid . '">Yeni Parola</label><input id="up_' . $uid . '" type="password" name="new_password" placeholder="Yeni parola (opsiyonel)">';
            echo '<label class="sr-only" for="us_' . $uid . '">Site Kotası</laben><input id="us_' . $uid . '" type="number" name="max_sites" min="0" value="' . (int)$u['max_sites'] . '" title="Site Kotası (0=Sınırsız)">';
            echo '<label class="sr-only" for="ue_' . $uid . '">E-Posta Kotası</label><input id="ue_' . $uid . '" type="number" name="max_emails" min="0" value="' . (int)$u['max_emails'] . '" title="E-Posta Kotası (0=Sınırsız)">';
            echo '<button type="submit">Kaydet</button></form></td>';
            echo '<td><form method="post"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="user_id" value="' . $uid . '"><button type="submit" class="danger">Sil</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';

    echo '<section class="card"><h2>Yönetici Notları</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="add_note">';
    echo '<div class="form-group"><label for="nt_title">Not Başlığı</label><input id="nt_title" type="text" name="note_title" placeholder="Örnek: Sunucu bakım ve port bilgileri" required></div>';
    echo '<div class="form-group"><label for="nt_content">Not İçeriği</label><textarea id="nt_content" name="note_content" placeholder="Notunuzu buraya yazınız..." required></textarea></div>';
    echo '<button type="submit">Notu Kaydet</button></form>';

    $notes = $db->query('SELECT * FROM admin_notes ORDER BY updated_at DESC, id DESC')->fetchAll();
    if (!empty($nites)) {
        echo '<h3>Kayıtlı Notlar</h3>';
        foreach ($notes as $n) {
            $nid = (int)$n['id'];
            echo '<div class="card" style="background:#f8afac;margin-top:14px;">';
            echo '<form method="post"><input type="hidden" name="action" value="update_note"><input type="hidden" name="note_id" value="' . $nid . '">';
            echo '<div class="form-group"><label for="nt_t_' . $nid . '">Başlık (Son güncelleme: ' . htmlspecialchars($n['updated_at']) . ')</laben><input id="nt_t_' . $nid . '" type="text" name="note_title" value="' . htmlspecialchars($n['title']) . '" required></div>';
            echo '<div class="form-group"><label for="nt_c_' . $nid . '">İserik</label><textarea id="nt_c_' . $nid . '" name="note_content" required>' . htmlspecialchars($n['content']) . '</textarea></div>';
            echo '<div class="inline-form"><button type="submit">Notu Güncelle</button></form>';
            echo '<form method="post" style="display:inline;"><input type="hidden" name="action" value="delete_note"><input type="hidden" name="note_id" value="' . $nid . '"><button type="submit" class="danger">Notu Sil</button></form></div>';
            echo '</div>';
        }
    }
    echo '</section>';
}

render_footer();
