<?php
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create_domain') {
        $domain = trim($_POST['domain'] ?? '');
        $domain = preg_replace('/[^a-zA-Z0-9\.-]/', '', $domain);
        if (!empty($domain)) {
            if (!str_ends_with($domain, '.local')) {
                $domain .= '.local';
            }
            $output = shell_exec("sudo /usr/share/volhostlocal/scripts/vhost-manager.sh create " . escapeshellarg($domain) . " 2>&1");
            $message = htmlspecialchars($output ?: "Yerel alan adı oluşturuldu: http://$domain");
        }
    } elseif ($action === 'delete_domain') {
        $domain = trim($_POST['domain'] ?? '');
        $domain = preg_replace('/[^a-zA-Z0-9\.-]/', '', $domain);
        if (!empty($domain) && $domain !== 'volhostlocal.local') {
            $output = shell_exec("sudo /usr/share/volhostlocal/scripts/vhost-manager.sh delete " . escapeshellarg($domain) . " 2>&1");
            $message = htmlspecialchars($output ?: "Yerel alan adı silindi: $domain");
        }
    }
}

$apacheActive = trim((string)shell_exec("/usr/bin/systemctl is-active apache2 2>/dev/null || /bin/systemctl is-active apache2 2>/dev/null")) === 'active' || !empty(trim((string)shell_exec("pgrep -x apache2 2>/dev/null")));
$mariadbActive = trim((string)shell_exec("/usr/bin/systemctl is-active mariadb 2>/dev/null || /bin/systemctl is-active mariadb 2>/dev/null")) === 'active' || !empty(trim((string)shell_exec("pgrep -x mariadbd 2>/dev/null || pgrep -x mysqld 2>/dev/null")));

$apacheStatus = $apacheActive ? 'Aktif' : 'Durduruldu';
$mariadbStatus = $mariadbActive ? 'Aktif' : 'Durduruldu';
$phpVersion = phpversion();

$sites = [];
$availableConfs = glob('/etc/apache2/sites-available/*.local.conf');
if ($availableConfs) {
    foreach ($availableConfs as $conf) {
        $siteName = basename($conf, '.conf');
        if ($siteName !== 'volhostlocal.local') {
            $sites[] = $siteName;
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
        body { font-family: system-ui, -apple-system, sans-serif; background-color: #f4f6f9; color: #1e293b; margin: 0; padding: 24px; line-height: 1.5; }
        .container { max-width: 900px; margin: 0 auto; }
        header { background: #0f172a; color: #ffffff; padding: 20px 24px; border-radius: 8px; margin-bottom: 20px; }
        header h1 { margin: 0; font-size: 1.5rem; }
        header p { margin: 4px 0 0; color: #cbd5e1; font-size: 0.95rem; }
        nav { display: flex; gap: 10px; margin-bottom: 20px; }
        nav a { background: #ffffff; color: #0f172a; text-decoration: none; padding: 10px 16px; border-radius: 6px; border: 1px solid #cbd5e1; font-weight: 600; }
        nav a:hover { background: #e2e8f0; }
        .card { background: #ffffff; border-radius: 8px; padding: 20px 24px; margin-bottom: 20px; border: 1px solid #e2e8f0; }
        .card h2 { margin-top: 0; font-size: 1.2rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; }
        .status-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; }
        .badge-active { background: #dcfce7; color: #166534; }
        .badge-inactive { background: #fee2e2; color: #991b1b; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 0.9rem; }
        input[type="text"] { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.95rem; box-sizing: border-box; }
        .btn { background: #0284c7; color: #ffffff; border: none; padding: 10px 18px; border-radius: 6px; font-size: 0.95rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn:hover { background: #0369a1; }
        .btn-dark { background: #334155; }
        .btn-dark:hover { background: #1e293b; }
        .btn-danger { background: #dc2626; padding: 6px 12px; font-size: 0.85rem; }
        .btn-danger:hover { background: #b91c1c; }
        .alert { padding: 14px 18px; border-radius: 6px; margin-bottom: 20px; font-weight: 500; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { text-align: left; padding: 10px; border-bottom: 1px solid #e2e8f0; }
        .actions { display: flex; gap: 10px; align-items: center; }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1>VolHostLocal Yönetim Merkezi</h1>
        <p>Yerel Web Sunucusu ve Alan Adı Yönetim Paneli</p>
    </header>

    <nav aria-label="Ana Menü">
        <a href="#siteler">Siteler</a>
        <a href="#site-ekle">Site Ekle</a>
        <a href="http://localhost/phpmyadmin" target="_blank" rel="noopener">phpMyAdmin Aç</a>
    </nav>

    <?php if ($message): ?>
        <div class="alert" role="status" aria-live="polite"><?php echo $message; ?></div>
    <?php endif; ?>

    <section class="card" aria-labelledby="servis-baslik">
        <h2 id="servis-baslik">Sunucu Durumu ve Veritabanı Erişimi</h2>
        <div class="status-grid">
            <div>
                <strong>Apache Web Sunucusu:</strong><br>
                <span class="badge <?php echo $apacheStatus === 'Aktif' ? 'badge-active' : 'badge-inactive'; ?>"><?php echo $apacheStatus; ?></span>
            </div>
            <div>
                <strong>MariaDB Veritabanı:</strong><br>
                <span class="badge <?php echo $mariadbStatus === 'Aktif' ? 'badge-active' : 'badge-inactive'; ?>"><?php echo $mariadbStatus; ?></span>
            </div>
            <div>
                <strong>PHP Sürümü:</strong><br>
                <span><?php echo htmlspecialchars($phpVersion); ?></span>
            </div>
        </div>
        <p style="margin-top: 14px; margin-bottom: 0;">
            <a href="http://localhost/phpmyadmin" target="_blank" rel="noopener" class="btn btn-dark">phpMyAdmin Aç (Kullanıcı: root / Parola: root)</a>
        </p>
    </section>

    <section class="card" id="site-ekle" aria-labelledby="alan-adi-baslik">
        <h2 id="alan-adi-baslik">Site Ekle (Yeni Yerel Alan Adı Oluştur)</h2>
        <form method="POST">
            <input type="hidden" name="action" value="create_domain">
            <div class="form-group">
                <label for="domain">Alan Adı (Örnek: kurumsal.local)</label>
                <input type="text" id="domain" name="domain" placeholder="projeadi.local" required>
            </div>
            <button type="submit" class="btn">Siteyi Oluştur</button>
        </form>
    </section>

    <section class="card" id="siteler" aria-labelledby="siteler-baslik">
        <h2 id="siteler-baslik">Kayıtlı Siteler ve Site Silme Yönetimi</h2>
        <?php if (empty($sites)): ?>
            <p>Henüz oluşturulmuş yerel web sitesi bulunmamaktadır.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Alan Adı</th>
                        <th>Kök Dizin</th>
                        <th>İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sites as $site): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($site); ?></strong></td>
                            <td><code>/var/www/<?php echo htmlspecialchars($site); ?></code></td>
                            <td class="actions">
                                <a href="http://<?php echo htmlspecialchars($site); ?>" target="_blank" rel="noopener">Siteyi Aç</a>
                                <form method="POST" style="margin: 0;" onsubmit="return confirm('<?php echo htmlspecialchars($site); ?> sitesini ve /var/www/<?php echo htmlspecialchars($site); ?> klasöründeki tüm dosyaları kalıcı olarak silmek istediğinize emin misiniz?');">
                                    <input type="hidden" name="action" value="delete_domain">
                                    <input type="hidden" name="domain" value="<?php echo htmlspecialchars($site); ?>">
                                    <button type="submit" class="btn btn-danger">Siteyi Sil</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
</body>
</html>
