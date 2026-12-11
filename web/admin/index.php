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
            $err = 'Kullanıcı adı boş bırakılamaz ve parola en az 4 karakter olmalıdır.';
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
            $err = 'Yönetici kullanıcı adı veya parolası hatalıdır.';
        }
    } elseif (!empty($_SESSION['volhost_admin'])) {
        if ($action === 'create_user') {
            $u = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['username'] ?? ''));
            $p = $_POST['password'] ?? '';
            $max_sites = max(1, (int)($_POST['max_sites'] ?? 1));
            $max_emails = max(1, (int)($_POST['max_emails'] ?? 5));
            if ($u === '' || strlen($p) < 4) {
                $err = 'Geçerli bir kullanıcı adı ve en az 4 karakterli parola giriniz.';
            } else {
                try {
                    $stmt = $db->prepare('INSERT INTO users (username, password_hash, max_sites, max_emails) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$u, hash_pbkdf2_str($p), $max_sites, $max_emails]);
                    $msg = "Kullanıcı hesabı ({$u}) oluşturuldu. Site kotası: {$max_sites}, E-posta kotası: {$max_emails}.";
                } catch (Exception $e) {
                    $err = 'Bu kullanıcı adı zaten kayıtlıdır.';
                }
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

render_header('VolHostLocal Ana Yönetim Merkezi', 'Sunucu, Kullanıcı Kotaları ve Altyapı Kontrol Paneli', $nav);

if ($msg) echo '<div class="alert alert-ok" role="status">' . htmlspecialchars($msg) . '</div>';
if ($err) echo '<div class="alert alert-err" role="alert">' . htmlspecialchars($err) . '</div>';

if (!$adminRow) {
    echo '<section class="card"><h2>İlk Kurulum: Ana Yönetici Hesabı Oluşturma</h2>';
    echo '<p>Sistemi yönetmek için ana yönetici kullanıcı adı ve parolasını belirleyin. Bu bilgiler masaüstü arayüzünden de güncellenebilir.</p>';
    echo '<form method="post"><input type="hidden" name="action" value="setup_admin">';
    echo '<div class="form-group"><label for="su_user">Yönetici Kullanıcı Adı</label><input id="su_user" type="text" name="username" value="admin" required></div>';
    echo '<div class="form-group"><label for="su_pass">Yönetici Parolası</label><input id="su_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Yönetici Hesabını Kaydet</button></form></section>';
} elseif (empty($_SESSION['volhost_admin'])) {
    echo '<section class="card"><h2>Yönetici Girişi</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="login">';
    echo '<div class="form-group"><label for="lg_user">Yönetici Kullanıcı Adı</label><input id="lg_user" type="text" name="username" required></div>';
    echo '<div class="form-group"><label for="lg_pass">Yönetici Parolası</label><input id="lg_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Giriş Yap</button></form></section>';
} else {
    echo '<section class="card"><h2>Yeni Kullanıcı Hesabı ve Kota Tanımlama</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="create_user">';
    echo '<div class="form-group"><label for="cu_name">Kullanıcı Adı (Küçük harf ve rakam)</label><input id="cu_name" type="text" name="username" placeholder="ornek: volkan" required></div>';
    echo '<div class="form-group"><label for="cu_pass">Kullanıcı Parolası</label><input id="cu_pass" type="password" name="password" required></div>';
    echo '<div class="form-group"><label for="cu_sites">Maksimum Web Sitesi Kotası (Adet)</label><input id="cu_sites" type="number" name="max_sites" min="1" max="100" value="5" required></div>';
    echo '<div class="form-group"><label for="cu_emails">Maksimum E-Posta Hesabı Kotası (Adet)</label><input id="cu_emails" type="number" name="max_emails" min="1" max="200" value="10" required></div>';
    echo '<button type="submit">Kullanıcı Hesabını Oluştur</button></form></section>';

    $users = $db->query('SELECT u.*, (SELECT COUNT(*) FROM sites s WHERE s.user_id = u.id) AS site_count, (SELECT COUNT(*) FROM mailboxes m WHERE m.user_id = u.id) AS mail_count FROM users u ORDER BY u.id DESC')->fetchAll();
    echo '<section class="card"><h2>Kayıtlı Kullanıcılar ve Kota Kullanımları</h2>';
    if (empty($users)) {
        echo '<p>Henüz oluşturulmuş kullanıcı hesabı bulunmamaktadır.</p>';
    } else {
        echo '<table><thead><tr><th>Kullanıcı Adı</th><th>Site Kullanımı / Kota</th><th>E-Posta Kullanımı / Kota</th><th>İşlem</th></tr></thead><tbody>';
        foreach ($users as $u) {
            echo '<tr>';
            echo '<td><strong>' . htmlspecialchars($u['username']) . '</strong></td>';
            echo '<td>' . (int)$u['site_count'] . ' / ' . (int)$u['max_sites'] . '</td>';
            echo '<td>' . (int)$u['mail_count'] . ' / ' . (int)$u['max_emails'] . '</td>';
            echo '<td><form method="post" style="display:inline;"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="user_id" value="' . (int)$u['id'] . '"><button type="submit" class="danger">Hesabı Sil</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';
}

render_footer();
