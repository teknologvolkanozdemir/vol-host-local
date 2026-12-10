<?php
$message = '';
$status_type = '';

function check_service($service) {
    $out = trim((string)shell_exec("systemctl is-active " . escapeshellarg($service)));
    return $out === 'active';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create_vhost') {
        $domain = preg_replace('/[^a-z0-9\.\-]/', '', strtolower(trim($_POST['domain'] ?? '')));
        if ($domain !== '') {
            $cmd = "sudo /usr/share/volhostlocal/scripts/vhost-manager.sh create " . escapeshellarg($domain) . " 2>&1";
            $output = shell_exec($cmd);
            $message = htmlspecialchars((string)$output);
            $status_type = 'info';
        } else {
            $message = 'Geçerli bir alan adı giriniz.';
            $status_type = 'error';
        }
    } elseif ($action === 'install_wp') {
        $domain = preg_replace('/[^a-z0-9\.\-]/', '', strtolower(trim($_POST['wp_domain'] ?? '')));
        $db_name = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['db_name'] ?? '')));
        $db_user = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['db_user'] ?? '')));
        $db_pass = trim($_POST['db_pass'] ?? '');
        $site_title = trim($_POST['site_title'] ?? 'Yeni Web Sitesi');
        $admin_user = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['admin_user'] ?? 'admin')));
        $admin_pass = trim($_POST['admin_pass'] ?? '');
        $admin_email = filter_var(trim($_POST['admin_email'] ?? ''), FILTER_VALIDATE_EMAIL);

        if ($domain && $db_name && $db_user && $db_pass && $admin_user && $admin_pass && $admin_email) {
            shell_exec("sudo /usr/share/volhostlocal/scripts/vhost-manager.sh create " . escapeshellarg($domain) . " 2>&1");
            $cmd = sprintf(
                "sudo /usr/share/volhostlocal/scripts/wp-installer.sh %s %s %s %s %s %s %s %s 2>&1",
                escapeshellarg($domain),
                escapeshellarg($db_name),
                escapeshellarg($db_user),
                escapeshellarg($db_pass),
                escapeshellarg($site_title),
                escapeshellarg($admin_user),
                escapeshellarg($admin_pass),
                escapeshellarg($admin_email)
            );
            $output = shell_exec($cmd);
            $message = htmlspecialchars((string)$output);
            $status_type = 'info';
        } else {
            $message = 'Lütfen tüm zorunlu alanları eksiksiz ve geçerli biçimde doldurunuz.';
            $status_type = 'error';
        }
    }
}

$apache_ok = check_service('apache2');
$mariadb_ok = check_service('mariadb');
$sites = [];
if (is_dir('/var/www')) {
    foreach (scandir('/var/www') as $item) {
        if ($item !== '.' && $item !== '..' && $item !== 'html' && $item !== 'volhostlocal' && is_dir('/var/www/' . $item)) {
            $sites[] = $item;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VolHostLocal Kontrol Paneli</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f4f6f9; color: #1a1d20; margin: 0; padding: 24px; line-height: 1.5; }
        .container { max-width: 960px; margin: 0 auto; }
        header { background: #0f2942; color: #ffffff; padding: 20px 24px; border-radius: 8px; margin-bottom: 24px; }
        header h1 { margin: 0; font-size: 1.5rem; }
        header p { margin: 4px 0 0; font-size: 0.95rem; opacity: 0.9; }
        .card { background: #ffffff; border: 1px solid #d0d7de; border-radius: 8px; padding: 20px; margin-bottom: 20px; }
        .card h2 { margin-top: 0; font-size: 1.2rem; border-bottom: 1px solid #eaeef2; padding-bottom: 10px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
        .badge-ok { color: #116329; background: #dafbe1; padding: 3px 10px; border-radius: 12px; font-weight: 600; font-size: 0.85rem; }
        .badge-err { color: #82071e; background: #ffebe9; padding: 3px 10px; border-radius: 12px; font-weight: 600; font-size: 0.85rem; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-weight: 600; margin-bottom: 4px; }
        input[type="text"], input[type="password"], input[type="email"] { width: 100%; box-sizing: border-box; padding: 9px 12px; border: 1px solid #8c959f; border-radius: 6px; font-size: 1rem; }
        button { background: #0969da; color: #ffffff; border: none; padding: 10px 18px; border-radius: 6px; font-size: 1rem; font-weight: 600; cursor: pointer; }
        button:hover { background: #0550ae; }
        .alert { padding: 14px 18px; border-radius: 6px; margin-bottom: 20px; font-weight: 500; }
        .alert-info { background: #ddf4ff; border: 1px solid #54aeff; color: #0550ae; }
        .alert-error { background: #ffebe9; border: 1px solid #ff8182; color: #82071e; }
        .btn-link { display: inline-block; background: #24292f; color: #ffffff; text-decoration: none; padding: 9px 16px; border-radius: 6px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px; border-bottom: 1px solid #d0d7de; }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1>VolHostLocal Yönetim Merkezi</h1>
        <p>Yerel Web Sunucusu ve Otomatik Uygulama Kurulum Sistemi</p>
    </header>

    <?php if ($message !== ''): ?>
        <div role="alert" aria-live="polite" class="alert <?php echo $status_type === 'error' ? 'alert-error' : 'alert-info'; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <section class="card" aria-labelledby="status-heading">
        <h2 id="status-heading">Sunucu Durumu ve Veritabanı Erişimi</h2>
        <div class="grid">
            <div>
                <strong>Apache Web Sunucusu:</strong><br>
                <span class="<?php echo $apache_ok ? 'badge-ok' : 'badge-err'; ?>">
                    <?php echo $apache_ok ? 'Aktif' : 'Kapalı'; ?>
                </span>
            </div>
            <div>
                <strong>MariaDB Veritabanı:</strong><br>
                <span class="<?php echo $mariadb_ok ? 'badge-ok' : 'badge-err'; ?>">
                    <?php echo $mariadb_ok ? 'Aktif' : 'Kapalı'; ?>
                </span>
            </div>
            <div>
                <strong>PHP Sürümü:</strong><br>
                <span><?php echo htmlspecialchars(PHP_VERSION); ?></span>
            </div>
            <div>
                <strong>Veritabanı Yönetimi:</strong><br>
                <a class="btn-link" href="http://localhost/phpmyadmin" target="_blank" rel="noopener" aria-label="phpMyAdmin veritabanı yönetim arayüzünü yeni sekmede aç">phpMyAdmin Aç</a>
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="vhost-heading">
        <h2 id="vhost-heading">Yeni Yerel Alan Adı Oluştur</h2>
        <form method="post">
            <input type="hidden" name="action" value="create_vhost">
            <div class="form-group">
                <label for="domain">Alan Adı (Örnek: kurumsal.local)</label>
                <input type="text" id="domain" name="domain" required placeholder="projeadi.local">
            </div>
            <button type="submit">Alan Adını Oluştur</button>
        </form>
    </section>

    <section class="card" aria-labelledby="wp-heading">
        <h2 id="wp-heading">Tek Tıkla WordPress Kurulumu</h2>
        <form method="post">
            <input type="hidden" name="action" value="install_wp">
            <div class="grid">
                <div class="form-group">
                    <label for="wp_domain">Kurulum Alan Adı</label>
                    <input type="text" id="wp_domain" name="wp_domain" required placeholder="wordpress.local">
                </div>
                <div class="form-group">
                    <label for="site_title">Site Başlığı</label>
                    <input type="text" id="site_title" name="site_title" required value="Kurumsal Web Sitesi">
                </div>
                <div class="form-group">
                    <label for="db_name">Veritabanı Adı</label>
                    <input type="text" id="db_name" name="db_name" required placeholder="wp_yerel">
                </div>
                <div class="form-group">
                    <label for="db_user">Veritabanı Kullanıcısı</label>
                    <input type="text" id="db_user" name="db_user" required placeholder="wp_kullanici">
                </div>
                <div class="form-group">
                    <label for="db_pass">Veritabanı Parolası</label>
                    <input type="password" id="db_pass" name="db_pass" required>
                </div>
                <div class="form-group">
                    <label for="admin_user">Yönetici Kullanıcı Adı</label>
                    <input type="text" id="admin_user" name="admin_user" required value="admin">
                </div>
                <div class="form-group">
                    <label for="admin_pass">Yönetici Parolası</label>
                    <input type="password" id="admin_pass" name="admin_pass" required>
                </div>
                <div class="form-group">
                    <label for="admin_email">Yönetici E-Posta Adresi</label>
                    <input type="email" id="admin_email" name="admin_email" required placeholder="yonetici@volhostlocal.local">
                </div>
            </div>
            <button type="submit">WordPress Kurulumunu Başlat</button>
        </form>
    </section>

    <section class="card" aria-labelledby="sites-heading">
        <h2 id="sites-heading">Kayıtlı Yerel Web Siteleri</h2>
        <?php if (empty($sites)): ?>
            <p>Henüz oluşturulmuş yerel web sitesi bulunmamaktadır.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Alan Adı</th>
                        <th>Dizin Yolu</th>
                        <th>Erişim Bağlantısı</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sites as $site): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($site); ?></td>
                            <td><code>/var/www/<?php echo htmlspecialchars($site); ?></code></td>
                            <td><a href="http://<?php echo htmlspecialchars($site); ?>" target="_blank" rel="noopener">Siteyi Aç</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
</body>
</html>
