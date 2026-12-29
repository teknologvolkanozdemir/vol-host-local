<?php
require_once __DIR__ . '/../common.php';
handle_root_ca_download();

$db = get_db();
$msg = '';
$err = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['volhost_user_id']);
    header('Location: /');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!verify_csrf()) {
        $err = 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyiniz.';
    } else {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $stmt = $db->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$u]);
        $userRow = $stmt->fetch();
        if ($userRow && verify_pbkdf2($p, $userRow['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['volhost_user_id'] = (int)$userRow['id'];
            header('Location: /?page=dashboard');
            exit;
        } else {
            $err = 'Kullanıcı adı veya parolası hatalıdır.';
        }
    }
}

$currentUser = null;
if (!empty($_SESSION['volhost_user_id'])) {
    $stmt = $db->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['volhost_user_id']]);
    $currentUser = $stmt->fetch();
}

$page = $_GET['page'] ?? 'dashboard';
$allowedPages = ['dashboard', 'sites', 'databases', 'emails', 'ssl', 'profile'];
if (!in_array($page, $allowedPages, true)) {
    $page = 'dashboard';
}

if ($currentUser && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid = (int)$currentUser['id'];

    if (!verify_csrf()) {
        $err = 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyiniz.';
    } elseif ($action === 'update_profile') {
        $page = 'profile';
        $curPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $newPassConfirm = $_POST['new_password_confirm'] ?? '';
        if (!verify_pbkdf2($curPass, $currentUser['password_hash'])) {
            $err = 'Mevcut parolanız hatalıdır.';
        } elseif (strlen($newPass) < 4) {
            $err = 'Yeni parola en az 4 karakter olmalıdır.';
        } elseif ($newPass !== $newPassConfirm) {
            $err = 'Yeni parola ve parola tekrarı eşleşmemektedir.';
        } else {
            $stmt = $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([hash_pbkdf2_str($newPass), $uid]);
            $msg = 'Hesap parolanız başarıyla güncellendi.';
        }
    } elseif ($action === 'add_site') {
        $page = 'sites';
        $countStmt = $db->prepare('SELECT COUNT(*) FROM sites WHERE user_id = ?');
        $countStmt->execute([$uid]);
        $usedSites = (int)$countStmt->fetchColumn();
        $maxSites = (int)$currentUser['max_sites'];

        $domain = strtolower(trim($_POST['domain'] ?? ''));
        $domain = preg_replace('/[^a-z0-9.-]/', '', $domain);
        if ($domain !== '' && strpos($domain, '.') === false) {
            $domain .= '.vol';
        }

        if ($maxSites > 0 && $usedSites >= $maxSites) {
            $err = 'Maksimum web sitesi kotanıza ulaştınız.';
        } elseif (!is_valid_domain($domain) || in_array($domain, ['volhost.vol', 'kullanici.vol', 'phpmyadmin.vol', 'webmail.vol'], true)) {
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
        $page = 'sites';
        $sid = (int)($_POST['site_id'] ?? 0);
        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();
        if ($siteRow) {
            run_helper('delete-site', $siteRow['domain'], $currentUser['username']);
            $db->prepare('DELETE FROM ssl_certs WHERE domain = ?')->execute([$siteRow['domain']]);
            $db->prepare('DELETE FROM mailboxes WHERE site_id = ?')->execute([$sid]);
            $db->prepare('DELETE FROM sites WHERE id = ?')->execute([$sid]);
            run_helper('sync-mail');
            $msg = "Web sitesi ({$siteRow['domain']}) sistemden kaldırıldı.";
        }
    } elseif ($action === 'fix_perms') {
        $page = 'sites';
        run_helper('fix-perms', $currentUser['username']);
        $msg = 'Web sitelerinize ait tüm dosya ve dizin izinleri onarıldı.';
    } elseif ($action === 'issue_ssl') {
        $page = 'ssl';
        $sid = (int)($_POST['site_id'] ?? 0);
        $forceHttps = !empty($_POST['force_https']) ? 1 : 0;
        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();
        if (!$siteRow) {
            $err = 'Geçerli bir web sitesi seçiniz.';
        } else {
            $dom = $siteRow['domain'];
            if (run_helper('issue-ssl', $dom, (string)$forceHttps)) {
                $db->prepare('INSERT OR REPLACE INTO ssl_certs (domain, force_https, issued_at) VALUES (?, ?, CURRENT_TIMESTAMP)')->execute([$dom, $forceHttps]);
                $msg = "{$dom} alan adı için yerel SSL sertifikası oluşturuldu ve HTTPS etkinleştirildi.";
            } else {
                $err = 'SSL sertifikası oluşturulurken hata meydana geldi.';
            }
        }
    } elseif ($action === 'toggle_ssl_redirect') {
        $page = 'ssl';
        $sid = (int)($_POST['site_id'] ?? 0);
        $forceHttps = !empty($_POST['force_https']) ? 1 : 0;
        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();
        if ($siteRow && run_helper('toggle-ssl-redirect', $siteRow['domain'], (string)$forceHttps)) {
            $db->prepare('UPDATE ssl_certs SET force_https = ? WHERE domain = ?')->execute([$forceHttps, $siteRow['domain']]);
            $msg = "{$siteRow['domain']} için HTTPS yönlendirme ayarı güncellendi.";
        }
    } elseif ($action === 'remove_ssl') {
        $page = 'ssl';
        $sid = (int)($_POST['site_id'] ?? 0);
        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();
        if ($siteRow) {
            run_helper('remove-ssl', $siteRow['domain']);
            $db->prepare('DELETE FROM ssl_certs WHERE domain = ?')->execute([$siteRow['domain']]);
            $msg = "{$siteRow['domain']} alan adının SSL sertifikası kaldırıldı.";
        }
    } elseif ($action === 'create_db') {
        $page = 'databases';
        $dbName = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['db_name'] ?? ''));
        $dbUser = strtolower(preg_replace('/[^a-z0-9_]/', '', $_POST['db_user'] ?? ''));
        $dbPass = $_POST['db_pass'] ?? '';
        $fullDb = $currentUser['username'] . '_' . $dbName;
        $fullUser = $currentUser['username'] . '_' . $dbUser;
        if ($dbName === '' || $dbUser === '' || strlen($dbPass) < 4) {
            $err = 'Veritabanı adı, kullanıcı adı ve en az 4 karakterli parola giriniz.';
        } elseif (strlen($fullDb) > 64 || strlen($fullUser) > 32) {
            $err = 'Veritabanı adı en fazla 64, veritabanı kullanıcı adı en fazla 32 karakter olabilir.';
        } else {
            $chkDb = $db->prepare('SELECT user_id FROM user_databases WHERE db_name = ?');
            $chkDb->execute([$fullDb]);
            $existingDb = $chkDb->fetch();
            if ($existingDb) {
                $err = 'Bu veritabanı adı sistemde zaten kayıtlıdır.';
            } elseif (run_helper('create-db', $fullDb, $fullUser, $dbPass)) {
                $insDb = $db->prepare('INSERT INTO user_databases (user_id, db_name, db_user) VALUES (?, ?, ?)');
                $insDb->execute([$uid, $fullDb, $fullUser]);
                $msg = "Veritabanı ({$fullDb}) ve veritabanı kullanıcısı ({$fullUser}) oluşturuldu.";
            } else {
                $err = 'Veritabanı oluşturulurken hata meydana geldi.';
            }
        }
    } elseif ($action === 'update_db_pass') {
        $page = 'databases';
        $dbId = (int)($_POST['db_id'] ?? 0);
        $newPass = $_POST['new_db_pass'] ?? '';
        $dStmt = $db->prepare('SELECT * FROM user_databases WHERE id = ? AND user_id = ?');
        $dStmt->execute([$dbId, $uid]);
        $dbRow = $dStmt->fetch();
        if (!$dbRow || strlen($newPass) < 4) {
            $err = 'Geçerli bir veritabanı kaydı seçiniz ve en az 4 karakterli yeni parola giriniz.';
        } else {
            if (run_helper('update-db-pass', $dbRow['db_user'], $newPass)) {
                $msg = "Veritabanı kullanıcısının ({$dbRow['db_user']}) parolası güncellendi.";
            } else {
                $err = 'Veritabanı parolası güncellenirken hata meydana geldi.';
            }
        }
    } elseif ($action === 'delete_db') {
        $page = 'databases';
        $dbId = (int)($_POST['db_id'] ?? 0);
        $dStmt = $db->prepare('SELECT * FROM user_databases WHERE id = ? AND user_id = ?');
        $dStmt->execute([$dbId, $uid]);
        $dbRow = $dStmt->fetch();
        if ($dbRow) {
            $sharedStmt = $db->prepare('SELECT COUNT(*) FROM user_databases WHERE db_user = ? AND id != ?');
            $sharedStmt->execute([$dbRow['db_user'], $dbId]);
            $dropUser = ((int)$sharedStmt->fetchColumn() === 0) ? $dbRow['db_user'] : '';
            run_helper('delete-db', $dbRow['db_name'], $dropUser);
            $db->prepare('DELETE FROM user_databases WHERE id = ?')->execute([$dbId]);
            $msg = "Veritabanı ({$dbRow['db_name']}) sistemden kaldırıldı.";
        }
    } elseif ($action === 'create_mail') {
        $page = 'emails';
        $mCount = $db->prepare('SELECT COUNT(*) FROM mailboxes WHERE user_id = ?');
        $mCount->execute([$uid]);
        $usedMails = (int)$mCount->fetchColumn();
        $maxEmails = (int)$currentUser['max_emails'];

        $sid = (int)($_POST['site_id'] ?? 0);
        $prefix = strtolower(preg_replace('/[^a-z0-9._-]/', '', $_POST['mail_prefix'] ?? ''));
        $mpass = $_POST['mail_pass'] ?? '';

        $sStmt = $db->prepare('SELECT * FROM sites WHERE id = ? AND user_id = ?');
        $sStmt->execute([$sid, $uid]);
        $siteRow = $sStmt->fetch();

        if ($maxEmails > 0 && $usedMails >= $maxEmails) {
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
    } elseif ($action === 'update_mail_pass') {
        $page = 'emails';
        $mid = (int)($_POST['mail_id'] ?? 0);
        $newMpass = $_POST['new_mail_pass'] ?? '';
        $mStmt = $db->prepare('SELECT * FROM mailboxes WHERE id = ? AND user_id = ?');
        $mStmt->execute([$mid, $uid]);
        $mRow = $mStmt->fetch();
        if (!$mRow || strlen($newMpass) < 4) {
            $err = 'Geçerli bir e-posta hesabı seçiniz ve en az 4 karakterli yeni parola giriniz.';
        } else {
            $cryptHash = crypt($newMpass, '$6$' . bin2hex(random_bytes(8)) . '$');
            $db->prepare('UPDATE mailboxes SET password_hash = ? WHERE id = ?')->execute([$cryptHash, $mid]);
            run_helper('sync-mail');
            $msg = "E-posta hesabının ({$mRow['email_address']}) parolası güncellendi.";
        }
    } elseif ($action === 'delete_mail') {
        $page = 'emails';
        $mid = (int)($_POST['mail_id'] ?? 0);
        $mStmt = $db->prepare('SELECT * FROM mailboxes WHERE id = ? AND user_id = ?');
        $mStmt->execute([$mid, $uid]);
        $mRow = $mStmt->fetch();
        if ($mRow) {
            $db->prepare('DELETE FROM mailboxes WHERE id = ?')->execute([$mid]);
            run_helper('sync-mail');
            $msg = "E-posta hesabı ({$mRow['email_address']}) silindi.";
        }
    }
}

$scheme = current_scheme();
$nav = $currentUser ? [
    'Genel Bakış' => '/?page=dashboard',
    'Web Siteleri' => '/?page=sites',
    'Veritabanları' => '/?page=databases',
    'E-Posta' => '/?page=emails',
    'SSL Yönetimi' => '/?page=ssl',
    'Profilim' => '/?page=profile',
    'phpMyAdmin' => $scheme . '://phpmyadmin.vol',
    'Webmail' => $scheme . '://webmail.vol',
    'Oturumu Kapat' => '/?logout=1'
] : [];

render_header('VolHostLocal Kullanıcı Kontrol Paneli', 'Web Sitesi, Veritabanı, SSL ve Yerel E-Posta Yönetimi', $nav, '/?page=' . $page);

if ($msg) echo '<div class="alert alert-ok" role="status">' . htmlspecialchars($msg) . '</div>';
if ($err) echo '<div class="alert alert-err" role="alert">' . htmlspecialchars($err) . '</div>';

if (!$currentUser) {
    echo '<section class="card"><h2>Kullanıcı Girişi</h2>';
    echo '<form method="post" action="/">' . csrf_field() . '<input type="hidden" name="action" value="login">';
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

    $dbsStmt = $db->prepare('SELECT * FROM user_databases WHERE user_id = ? ORDER BY id DESC');
    $dbsStmt->execute([(int)$currentUser['id']]);
    $userDbs = $dbsStmt->fetchAll();

    $siteLimitTxt = (int)$currentUser['max_sites'] === 0 ? 'Sınırsız' : (string)(int)$currentUser['max_sites'];
    $mailLimitTxt = (int)$currentUser['max_emails'] === 0 ? 'Sınırsız' : (string)(int)$currentUser['max_emails'];

    if ($page === 'dashboard') {
        echo '<section class="card"><h2>Hesap ve Kullanım Özeti (' . htmlspecialchars($currentUser['username']) . ')</h2>';
        echo '<div class="grid-2">';
        echo '<div class="stat-box">Web Sitesi<strong>' . count($userSites) . ' / ' . $siteLimitTxt . '</strong></div>';
        echo '<div class="stat-box">E-Posta Hesabı<strong>' . count($userMails) . ' / ' . $mailLimitTxt . '</strong></div>';
        echo '<div class="stat-box">MariaDB Veritabanı<strong>' . count($userDbs) . ' / Sınırsız</strong></div>';
        echo '</div></section>';
    } elseif ($page === 'sites') {
        echo '<section class="card"><h2>Yeni Web Sitesi Oluştur</h2>';
        echo '<form method="post" action="/?page=sites">' . csrf_field() . '<input type="hidden" name="action" value="add_site">';
        echo '<div class="form-group"><label for="site_dom">Alan Adı (Örnek: proje.vol)</label><input id="site_dom" type="text" name="domain" placeholder="proje.vol" required></div>';
        echo '<button type="submit">Web Sitesini Oluştur</button></form></section>';

        echo '<section class="card"><h2>Web Sitelerim</h2>';
        if (empty($userSites)) {
            echo '<p>Henüz oluşturulmuş web siteniz bulunmamaktadır.</p>';
        } else {
            echo '<table><thead><tr><th>Alan Adı</th><th>Kök Dizin</th><th>İşlem</th></tr></thead><tbody>';
            foreach ($userSites as $s) {
                $sInfo = get_ssl_info($s['domain']);
                $proto = $sInfo['active'] ? 'https://' : 'http://';
                echo '<tr>';
                echo '<td><a href="' . $proto . htmlspecialchars($s['domain']) . '" target="_blank">' . htmlspecialchars($s['domain']) . '</a>' . ($sInfo['active'] ? ' <span class="badge-ok">SSL</span>' : '') . '</td>';
                echo '<td><code>' . htmlspecialchars($s['doc_root']) . '</code></td>';
                echo '<td><form method="post" action="/?page=sites" style="display:inline;">' . csrf_field() . '<input type="hidden" name="action" value="delete_site"><input type="hidden" name="site_id" value="' . (int)$s['id'] . '"><button type="submit" class="danger">Siteyi Sil</button></form></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
            echo '<form method="post" action="/?page=sites" style="margin-top:12px;">' . csrf_field() . '<input type="hidden" name="action" value="fix_perms"><button type="submit">Dosya İzinlerini Onar</button></form>';
        }
        echo '</section>';
    } elseif ($page === 'databases') {
        echo '<section class="card"><h2>Yeni Veritabanı Oluştur (MariaDB)</h2>';
        echo '<form method="post" action="/?page=databases">' . csrf_field() . '<input type="hidden" name="action" value="create_db">';
        echo '<div class="form-group"><label for="db_n">Veritabanı Adı (' . htmlspecialchars($currentUser['username']) . '_ öneki eklenir)</label><input id="db_n" type="text" name="db_name" placeholder="ornek: wpdb" required></div>';
        echo '<div class="form-group"><label for="db_u">Veritabanı Kullanıcı Adı</label><input id="db_u" type="text" name="db_user" placeholder="ornek: wpuser" required></div>';
        echo '<div class="form-group"><label for="db_p">Veritabanı Parolası</label><input id="db_p" type="password" name="db_pass" required></div>';
        echo '<button type="submit">Veritabanı Oluştur</button></form></section>';

        echo '<section class="card"><h2>Mevcut Veritabanlarım</h2>';
        if (empty($userDbs)) {
            echo '<p>Henüz oluşturulmuş veritabanınız bulunmamaktadır.</p>';
        } else {
            echo '<table><thead><tr><th>Veritabanı Adı</th><th>Kullanıcı Adı</th><th>Parola Güncelle</th><th>İşlem</th></tr></thead><tbody>';
            foreach ($userDbs as $udb) {
                $did = (int)$udb['id'];
                echo '<tr>';
                echo '<td><code>' . htmlspecialchars($udb['db_name']) . '</code></td>';
                echo '<td><code>' . htmlspecialchars($udb['db_user']) . '</code></td>';
                echo '<td><form method="post" action="/?page=databases" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="update_db_pass"><input type="hidden" name="db_id" value="' . $did . '"><label for="np_' . $did . '" class="sr-only">Yeni Parola</label><input id="np_' . $did . '" type="password" name="new_db_pass" placeholder="Yeni parola" required><button type="submit">Güncelle</button></form></td>';
                echo '<td><form method="post" action="/?page=databases" style="display:inline;">' . csrf_field() . '<input type="hidden" name="action" value="delete_db"><input type="hidden" name="db_id" value="' . $did . '"><button type="submit" class="danger">Sil</button></form></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</section>';
    } elseif ($page === 'emails') {
        echo '<section class="card"><h2>Yerel E-Posta Hesabı Oluştur</h2>';
        if (empty($userSites)) {
            echo '<p>E-posta hesabı açabilmek için önce en az bir web sitesi oluşturmalısınız.</p>';
        } else {
            echo '<form method="post" action="/?page=emails">' . csrf_field() . '<input type="hidden" name="action" value="create_mail">';
            echo '<div class="form-group"><label for="mail_p">E-Posta Ön Eki (Örnek: bilgi)</label><input id="mail_p" type="text" name="mail_prefix" placeholder="bilgi" required></div>';
            echo '<div class="form-group"><label for="mail_s">Alan Adı Seçimi</label><select id="mail_s" name="site_id">';
            foreach ($userSites as $s) {
                echo '<option value="' . (int)$s['id'] . '">@' . htmlspecialchars($s['domain']) . '</option>';
            }
            echo '</select></div>';
            echo '<div class="form-group"><label for="mail_pw">E-Posta Parolası</label><input id="mail_pw" type="password" name="mail_pass" required></div>';
            echo '<button type="submit">E-Posta Hesabı Oluştur</button></form>';
        }
        echo '</section>';

        echo '<section class="card"><h2>Aktif E-Posta Hesaplarım</h2>';
        if (empty($userMails)) {
            echo '<p>Henüz oluşturulmuş e-posta hesabınız bulunmamaktadır.</p>';
        } else {
            echo '<table><thead><tr><th>E-Posta Adresi</th><th>Parola Güncelle</th><th>Webmail</th><th>İşlem</th></tr></thead><tbody>';
            foreach ($userMails as $m) {
                $mid = (int)$m['id'];
                echo '<tr>';
                echo '<td>' . htmlspecialchars($m['email_address']) . '</td>';
                echo '<td><form method="post" action="/?page=emails" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="update_mail_pass"><input type="hidden" name="mail_id" value="' . $mid . '"><label for="mp_' . $mid . '" class="sr-only">Yeni E-Posta Parolası</label><input id="mp_' . $mid . '" type="password" name="new_mail_pass" placeholder="Yeni parola" required><button type="submit">Güncelle</button></form></td>';
                echo '<td><a href="' . $scheme . '://webmail.vol" target="_blank">Roundcube ile Aç</a></td>';
                echo '<td><form method="post" action="/?page=emails" style="display:inline;">' . csrf_field() . '<input type="hidden" name="action" value="delete_mail"><input type="hidden" name="mail_id" value="' . $mid . '"><button type="submit" class="danger">Sil</button></form></td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</section>';
    } elseif ($page === 'ssl') {
        $certRows = $db->query('SELECT * FROM ssl_certs')->fetchAll();
        $certMap = [];
        foreach ($certRows as $cr) {
            $certMap[$cr['domain']] = $cr;
        }

        echo '<section class="card"><h2>Yerel Kök Sertifika Otoritesi (Root CA)</h2><p>Siteleriniz için oluşturulan SSL sertifikaları VolHostLocal Yerel Root CA ile imzalanır. Kök sertifikayı indirip tarayıcınızın güvenilen yetkililer listesine bir kez eklediğinizde tüm <code>https://*.vol</code> adresleri uyarı vermeden açılır.</p><a class="btn-link" href="/?page=ssl&download_root_ca=1">Root CA Sertifikasını İndir (volhostlocal-rootCA.crt)</a></section>
        <section class="card"><h2>Web Sitelerim İçin Yerel SSL Sertifikası Oluştur</h2>';
        if (empty($userSites)) {
            echo '<p>SSL sertifikası oluşturmak için önce <strong>Web Siteleri</strong> sekmesinden en az bir alan adı ekleyiniz.</p>';
        } else {
            echo '<form method="post" action="/?page=ssl">' . csrf_field() . '<input type="hidden" name="action" value="issue_ssl">';
            echo '<div class="form-group"><label for="usl_site">Alan Adı Seçimi</label><select id="usl_site" name="site_id">';
            foreach ($userSites as $s) {
                echo '<option value="' . (int)$s['id'] . '">' . htmlspecialchars($s['domain']) . '</option>';
            }
            echo '</select></div>';
            echo '<div class="form-group"><label><input type="checkbox" name="force_https" value="1"> HTTP isteklerini otomatik olarak HTTPS adresine yönlendir</label></div>';
            echo '<button type="submit">SSL Sertifikası Oluştur / Yenile</button></form>';
        }
        echo '</section>';

        echo '<section class="card"><h2>Alan Adlarım ve SSL Durumu</h2>';
        if (empty($userSites)) {
            echo '<p>Kayıtlı alan adı bulunmamaktadır.</p>';
        } else {
            echo '<table><thead><tr><th>Alan Adı</th><th>SSL Durumu</th><th>HTTPS Yönlendirme</th><th>İşlemler</th></tr></thead><tbody>';
            foreach ($userSites as $s) {
                $sid = (int)$s['id'];
                $dom = $s['domain'];
                $info = get_ssl_info($dom);
                $force = isset($certMap[$dom]) ? (int)$certMap[$dom]['force_https'] : 0;
                echo '<tr>';
                if ($info['active']) {
                    echo '<td><a href="https://' . htmlspecialchars($dom) . '" target="_blank"><strong>https://' . htmlspecialchars($dom) . '</strong></a></td>';
                } else {
                    echo '<td>' . htmlspecialchars($dom) . '</td>';
                }
                if ($info['active']) {
                    echo '<td><span class="badge-ok">Aktif</span><br><small>Bitiş: ' . htmlspecialchars($info['valid_to']) . '</small></td>';
                } else {
                    echo '<td><span class="badge-off">Sertifika Yok</span></td>';
                }
                echo '<td>';
                if ($info['active']) {
                    $nextForce = $force === 1 ? 0 : 1;
                    $btnTxt = $force === 1 ? 'Yönlendirmeyi Kapat' : 'HTTPS Zorla';
                    echo '<form method="post" action="/?page=ssl" style="display:inline;">' . csrf_field() . '<input type="hidden" name="action" value="toggle_ssl_redirect"><input type="hidden" name="site_id" value="' . $sid . '"><input type="hidden" name="force_https" value="' . $nextForce . '"><button type="submit" class="secondary">' . $btnTxt . '</button></form>';
                } else {
                    echo '-';
                }
                echo '</td>';
                echo '<td><div class="inline-form">';
                echo '<form method="post" action="/?page=ssl">' . csrf_field() . '<input type="hidden" name="action" value="issue_ssl"><input type="hidden" name="site_id" value="' . $sid . '"><input type="hidden" name="force_https" value="' . $force . '"><button type="submit">' . ($info['active'] ? 'Yenile' : 'SSL Kur') . '</button></form>';
                if ($info['active']) {
                    echo '<a href="/?page=ssl&view_cert=' . $sid . '" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;text-decoration:none;color:#0f172a;font-weight:600;font-size:0.9rem;">CRT Gör</a>';
                    echo '<form method="post" action="/?page=ssl">' . csrf_field() . '<input type="hidden" name="action" value="remove_ssl"><input type="hidden" name="site_id" value="' . $sid . '"><button type="submit" class="danger">Kaldır</button></form>';
                }
                echo '</div></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</section>';

        if (!empty($_GET['view_cert'])) {
            $vSid = (int)$_GET['view_cert'];
            foreach ($userSites as $s) {
                if ((int)$s['id'] === $vSid) {
                    $vInfo = get_ssl_info($s['domain']);
                    if ($vInfo['active']) {
                        echo '<section class="card"><h2>Sertifika Dosyası (PEM): ' . htmlspecialchars($s['domain']) . '</h2>';
                        echo '<textarea readonly aria-label="SSL Sertifika PEM İçeriği">' . htmlspecialchars($vInfo['pem']) . '</textarea></section>';
                    }
                    break;
                }
            }
        }
    } elseif ($page === 'profile') {
        echo '<section class="card"><h2>Kullanıcı Profil Bilgileri (' . htmlspecialchars($currentUser['username']) . ')</h2>';
        echo '<form method="post" action="/?page=profile">' . csrf_field() . '<input type="hidden" name="action" value="update_profile">';
        echo '<div class="form-group"><label for="cp_old">Mevcut Parolanız</label><input id="cp_old" type="password" name="current_password" required></div>';
        echo '<div class="form-group"><label for="cp_new">Yeni Parola</label><input id="cp_new" type="password" name="new_password" required></div>';
        echo '<div class="form-group"><label for="cp_cnf">Yeni Parola (Tekrar)</label><input id="cp_cnf" type="password" name="new_password_confirm" required></div>';
        echo '<button type="submit">Parolayı Güncelle</button></form></section>';
    }
}

render_footer();
