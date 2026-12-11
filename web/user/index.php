<?php
require_once __DIR__ . '/../common.php';

$db = get_db();
$msg = '';
$err = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['volhost_user_id']);
    header('Location: /');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $stmt = $db->prepare('SELECT * FROM users WHERE username = ? AND status = 1');
    $stmt->execute([$u]);
    $userRow = $stmt->fetch();
    if ($userRow && verify_pbkdf2($p, $userRow['password_hash'])) {
        $_SESSION['volhost_user_id'] = (int)$userRow['id'];
        header('Location: /');
        exit;
    } else {
        $err = 'Kullanıcı adı veya parolası hatalıdır.';
    }
}

$currentUser = null;
if (!empty($_SESSION['volhost_user_id'])) {
    $stmt = $db->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['volhost_user_id']]);
    $currentUser = $stmt->fetch();
}

if ($currentUser && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid = (int)$currentUser['id'];

    if ($action === 'add_site') {
        $countStmt = $db->prepare('SELECT COUNT(*) FROM sites WHERE user_id = ?');
        $countStmt->execute([$uid]);
        $usedSites = (int)$countStmt->fetchColumn();

        $domain = strtolower(trim($_POST['domain'] ?? ''));
        $domain = preg_replace('/[^a-z0-9.-]/', '', $domain);
        if ($domain !== '' && strpos($domain, '.') === false) {
            $domain .= '.vol';
        }

        if ($usedSites >= (int)$currentUser['max_sites']) {
            $err = 'Maksimum web sitesi kotanıza ulaştınız. Yeni site eklemek için yöneticinizden kota artırımı talep ediniz.';
        } elseif ($domain === '' || in_array($domain, ['volhost.vol', 'kullanici.vol', 'phpmyadmin.vol', 'webmail.vol'], true)) {
            $err = 'Geçersiz veya sistem tarafından ayrılmış bir alan adı girdiniz.';
        } else {
            try {
                $docRoot = "/var/www/users/{$currentUser['username']}/{$domain}";
                $stmt = $db->prepare('INSERT INTO sites (user_id, domain, doc_root) VALUES (?, ?, ?)');
                $stmt->execute([$uid, $domain, $docRoot]);
                run_helper('create-site', $domain, $currentUser['username']);
                $msg = "Web sitesi ({$domain}) oluşturuldu ve yayına alındı.";
            } catch (Exception $e) {
                $err = 'Bu alan adı sistemde zaten kayıtlıdır.';
            }
        }
    } elseif ($action === 'delete_site') {
        $sid = (int)($_POST['site_id'] ?? 0);
        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();
        if ($siteRow) {
            run_helper('delete-site', $siteRow['domain'], $currentUser['username']);
            $db->prepare('DELETE FROM mailboxes WHERE site_id = ?')->execute([$sid]);
            $db->prepare('DELETE FROM sites WHERE id = ?')->execute([$sid]);
            run_helper('sync-mail');
            $msg = "Web sitesi ({$siteRow['domain']}) sistemden kaldırıldı.";
        }
    } elseif ($action === 'create_db') {
        $dbName = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['db_name'] ?? ''));
        $dbUser = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['db_user'] ?? ''));
        $dbPass = $_POST['db_pass'] ?? '';
        if ($dbName === '' || $dbUser === '' || strlen($dbPass) < 4) {
            $err = 'Veritabanı adı, kullanıcı adı ve en az 4 karakterli parola giriniz.';
        } else {
            $fullDb = $currentUser['username'] . '_' . $dbName;
            $fullUser = $currentUser['username'] . '_' . $dbUser;
            if (run_helper('create-db', $fullDb, $fullUser, $dbPass)) {
                $msg = "Veritabanı ({$fullDb}) ve veritabanı kullanıcısı ({$fullUser}) oluşturuldu.";
            } else {
                $err = 'Veritabanı oluşturulurken hata meydana geldi.';
            }
        }
    } elseif ($action === 'create_mail') {
        $mCount = $db->prepare('SELECT COUNT(*) FROM mailboxes WHERE user_id = ?');
        $mCount->execute([$uid]);
        $usedMails = (int)$mCount->fetchColumn();

        $sid = (int)($_POST['site_id'] ?? 0);
        $prefix = strtolower(preg_replace('/[^a-z0-9._-]/', '', $_POST['mail_prefix'] ?? ''));
        $mpass = $_POST['mail_pass'] ?? '';

        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();

        if ($usedMails >= (int)$currentUser['max_emails']) {
            $err = 'Maksimum e-posta hesabı kotanıza ulaştınız.';
        } elseif (!$siteRow || $prefix === '' || strlen($mpass) < 4) {
            $err = 'Geçerli bir alan adı, e-posta öneki ve en az 4 karakterli parola giriniz.';
        } else {
            $email = $prefix . '@' . $siteRow['domain'];
            $cryptHash = crypt($mpass, '$6$' . bin2hex(random_bytes(8)) . '$');
            try {
                $ins = $db->prepare('INSERT INTO mailboxes (user_id, site_id, email_address, password_hash) VALUES (?, ?, ?, ?)');
                $ins->execute([$uid, $sid, $email, $cryptHash]);
                run_helper('sync-mail');
                $msg = "Yerel e-posta hesabı ({$email}) oluşturuldu. Webmail üzerinden giriş yapabilirsiniz.";
            } catch (Exception $e) {
                $err = 'Bu e-posta adresi zaten mevcuttur.';
            }
        }
    }
}

$nav = $currentUser ? [
    'Kullanıcı Paneli' => 'http://kullanici.vol',
    'phpMyAdmin' => 'http://phpmyadmin.vol',
    'Webmail (Roundcube)' => 'http://webmail.vol',
    'Oturumu Kapat' => '/?logout=1'
] : [];

render_header('VolHostLocal Kullanıcı Kontrol Paneli', 'Web Sitesi, Veritabanı ve Yerel E-Posta Yönetimi', $nav);

if ($msg) echo '<div class="alert alert-ok" role="status">' . htmlspecialchars($msg) . '</div>';
if ($err) echo '<div class="alert alert-err" role="alert">' . htmlspecialchars($err) . '</div>';

if (!$currentUser) {
    echo '<section class="card"><h2>Kullanıcı Girişi</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="login">';
    echo '<div class="form-group"><label for="ul_user">Kullanıcı Adı</label><input id="ul_user" type="text" name="username" required></div>';
    echo '<div class="form-group"><label for="ul_pass">Parola</label><input id="ul_pass" type="password" name="password" required></div>';
    echo '<button type="submit">Panele Giriş Yap</button></form></section>';
} else {
    $sitesStmt = $db->prepare('SELECT * FROM sites WHERE user_id = ? ORDER BY id DESC');
    $sitesStmt->execute([(int)$currentUser['id']]);
    $userSites = $sitesStmt->fetchAll();

    $mailsStmt = $db->prepare('SELECT * FROM mailboxes WHERE user_id = ? ORDER BY id DESC');
    $mailsStmt->execute([(int)$currentUser['id']]);
    $userMails = $mailsStmt->fetchAll();

    echo '<section class="card"><h2>Hesap ve Kota Özeti (' . htmlspecialchars($currentUser['username']) . ')</h2>';
    echo '<p>Web Sitesi Kullanımı: <strong>' . count($userSites) . ' / ' . (int)$currentUser['max_sites'] . '</strong> &nbsp;|&nbsp; ';
    echo 'E-Posta Kullanımı: <strong>' . count($userMails) . ' / ' . (int)$currentUser['max_emails'] . '</strong></p></section>';

    echo '<section class="card"><h2>Yeni Web Sitesi Oluştur</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="add_site">';
    echo '<div class="form-group"><label for="site_dom">Alan Adı (Örnek: proje.vol)</label><input id="site_dom" type="text" name="domain" placeholder="proje.vol" required></div>';
    echo '<button type="submit">Web Sitesini Oluştur</button></form></section>';

    echo '<section class="card"><h2>Web Sitelerim</h2>';
    if (empty($userSites)) {
        echo '<p>Henüz oluşturulmuş web siteniz bulunmamaktadır.</p>';
    } else {
        echo '<table><thead><tr><th>Alan Adı</th><th>Kök Dizin</th><th>İşlem</th></tr></thead><tbody>';
        foreach ($userSites as $s) {
            echo '<tr>';
            echo '<td><a href="http://' . htmlspecialchars($s['domain']) . '" target="_blank">' . htmlspecialchars($s['domain']) . '</a></td>';
            echo '<td><code>' . htmlspecialchars($s['doc_root']) . '</code></td>';
            echo '<td><form method="post" style="display:inline;"><input type="hidden" name="action" value="delete_site"><input type="hidden" name="site_id" value="' . (int)$s['id'] . '"><button type="submit" class="danger">Siteyi Sil</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';

    echo '<section class="card"><h2>Yeni Veritabanı Oluştur (MariaDB)</h2>';
    echo '<form method="post"><input type="hidden" name="action" value="create_db">';
    echo '<div class="form-group"><label for="db_n">Veritabanı Adı (' . htmlspecialchars($currentUser['username']) . '_ öneki eklenir)</label><input id="db_n" type="text" name="db_name" placeholder="ornek: wpdb" required></div>';
    echo '<div class="form-group"><label for="db_u">Veritabanı Kullanıcı Adı</label><input id="db_u" type="text" name="db_user" placeholder="ornek: wpuser" required></div>';
    echo '<div class="form-group"><label for="db_p">Veritabanı Parolası</label><input id="db_p" type="password" name="db_pass" required></div>';
    echo '<button type="submit">Veritabanı Oluştur</button></form></section>';

    echo '<section class="card"><h2>Yerel E-Posta Hesabı Oluştur</h2>';
    if (empty($userSites)) {
        echo '<p>E-posta hesabı açabilmek için önce en az bir web sitesi oluşturmalısınız.</p>';
    } else {
        echo '<form method="post"><input type="hidden" name="action" value="create_mail">';
        echo '<div class="form-group"><label for="mail_p">E-Posta Ön Eki (Örnek: bilgi)</label><input id="mail_p" type="text" name="mail_prefix" placeholder="bilgi" required></div>';
        echo '<div class="form-group"><label for="mail_s">Alan Adı Seçimi</label><select id="mail_s" name="site_id">';
        foreach ($userSites as $s) {
            echo '<option value="' . (int)$s['id'] . '">@' . htmlspecialchars($s['domain']) . '</option>';
        }
        echo '</select></div>';
        echo '<div class="form-group"><label for="mail_pw">E-Posta Parolası</label><input id="mail_pw" type="password" name="mail_pass" required></div>';
        echo '<button type="submit">E-Posta Hesabı Oluştur</button></form>';
    }

    if (!empty($userMails)) {
        echo '<h3>Aktif E-Posta Hesaplarım</h3><table><thead><tr><th>E-Posta Adresi</th><th>Webmail Erişimi</th></tr></thead><tbody>';
        foreach ($userMails as $m) {
            echo '<tr><td>' . htmlspecialchars($m['email_address']) . '</td><td><a href="http://webmail.vol" target="_blank">Roundcube ile Aç</a></td></tr>';
        }
        echo '</tbody></table>';
    }
    echo '</section>';
}

render_footer();
