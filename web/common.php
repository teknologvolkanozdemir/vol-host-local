<?php
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax'
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function current_scheme(): string {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    return $isHttps ? 'https' : 'http';
}

function csrf_token(): string {
    if (empty($_SESSION['volhost_csrf_token']) || !is_string($_SESSION['volhost_csrf_token'])) {
        $_SESSION['volhost_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['volhost_csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals(csrf_token(), $token);
}

function is_valid_domain(string $domain): bool {
    if ($domain === '' || strlen($domain) > 253 || strpos($domain, '..') !== false) {
        return false;
    }
    return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $domain);
}

define('DB_PATH', '/var/lib/volhostlocal/volhostlocal.db');
define('SSL_BASE_DIR', '/etc/volhostlocal/ssl');

function get_db(): PDO {
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE IF NOT EXISTS admin_notes (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, content TEXT NOT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS user_databases (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, db_name TEXT NOT NULL UNIQUE, db_user TEXT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS ssl_certs (id INTEGER PRIMARY KEY AUTOINCREMENT, domain TEXT NOT NULL UNIQUE, force_https INTEGER NOT NULL DEFAULT 0, issued_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
    return $pdo;
}

function verify_pbkdf2(string $password, string $stored): bool {
    $parts = explode('$', $stored);
    if (count($parts) !== 3 || $parts[0] !== 'pbkdf2_sha256') {
        return false;
    }
    $calc = hash_pbkdf2('sha256', $password, $parts[1], 120000);
    return hash_equals($parts[2], $calc);
}

function hash_pbkdf2_str(string $password): string {
    $salt = bin2hex(random_bytes(16));
    $calc = hash_pbkdf2('sha256', $password, $salt, 120000);
    return 'pbkdf2_sha256$' . $salt . '$' . $calc;
}

function run_helper(string $action, string $p1 = '', string $p2 = '', string $p3 = ''): bool {
    $cmd = sprintf(
        'sudo /usr/share/volhostlocal/scripts/sys_helper.sh %s %s %s %s 2>&1',
        escapeshellarg($action),
        escapeshellarg($p1),
        escapeshellarg($p2),
        escapeshellarg($p3)
    );
    exec($cmd, $out, $code);
    return $code === 0;
}

function handle_root_ca_download(): void {
    if (isset($_GET['download_root_ca'])) {
        $caFile = SSL_BASE_DIR . '/rootCA.pem';
        if (!is_readable($caFile)) {
            run_helper('init-ca');
        }
        if (is_readable($caFile)) {
            header('Content-Type: application/x-x509-ca-cert');
            header('Content-Disposition: attachment; filename="volhostlocal-rootCA.crt"');
            header('Content-Length: ' . filesize($caFile));
            readfile($caFile);
            exit;
        }
    }
}

function get_ssl_info(string $domain): array {
    if (!is_valid_domain($domain)) {
        return ['active' => false, 'valid_to' => '-', 'pem' => ''];
    }
    $certFile = SSL_BASE_DIR . '/' . $domain . '/cert.pem';
    if (!is_readable($certFile)) {
        return ['active' => false, 'valid_to' => '-', 'pem' => ''];
    }
    $pem = (string)file_get_contents($certFile);
    $parsed = @openssl_x509_parse($pem);
    $validTo = isset($parsed['validTo_time_t']) ? date('d.m.Y H:i', (int)$parsed['validTo_time_t']) : 'Aktif (10 Yıl)';
    return ['active' => true, 'valid_to' => $validTo, 'pem' => $pem];
}

function get_server_telemetry(): array {
    $cpuModel = 'Bilinmiyor';
    if (is_readable('/proc/cpuinfo')) {
        $cpuInfo = (string)file_get_contents('/proc/cpuinfo');
        if (preg_match('/Model\s*:\s*(.+)/i', $cpuInfo, $m)) {
            $cpuModel = trim($m[1]);
        } elseif (preg_match('/model name\s*:\s*(.+)/i', $cpuInfo, $m)) {
            $cpuModel = trim($m[1]);
        }
    }
    $cores = (int)trim((string)shell_exec('nproc 2>/dev/null'));
    if ($cores < 1) {
        $cores = 1;
    }

    $tempStr = 'Ölçülemedi';
    if (is_readable('/sys/class/thermal/thermal_zone0/temp')) {
        $rawTemp = (float)trim((string)file_get_contents('/sys/class/thermal/thermal_zone0/temp'));
        if ($rawTemp > 0) {
            $tempStr = number_format($rawTemp / 1000, 1) . ' °C';
        }
    }

    $ramStr = 'Ölçülemedi';
    if (is_readable('/proc/meminfo')) {
        $memInfo = (string)file_get_contents('/proc/meminfo');
        preg_match('/MemTotal:\s+(\d+)/', $memInfo, $mt);
        preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $ma);
        if (!empty($mt[1]) && isset($ma[1])) {
            $totalMb = round(((int)$mt[1]) / 1024);
            $availMb = round(((int)$ma[1]) / 1024);
            $usedMb = max(0, $totalMb - $availMb);
            $pct = $totalMb > 0 ? round(($usedMb / $totalMb) * 100, 1) : 0;
            $ramStr = "{$usedMb} MB / {$totalMb} MB (%{$pct})";
        }
    }

    $diskTotal = @disk_total_space('/');
    $diskFree = @disk_free_space('/');
    $diskStr = 'Ölçülemedi';
    if ($diskTotal && $diskFree !== false) {
        $dTotGb = round($diskTotal / 1073741824, 2);
        $dUsedGb = round(($diskTotal - $diskFree) / 1073741824, 2);
        $dPct = round((($diskTotal - $diskFree) / $diskTotal) * 100, 1);
        $diskStr = "{$dUsedGb} GB / {$dTotGb} GB (%{$dPct})";
    }

    $uptimeStr = trim((string)shell_exec('uptime -p 2>/dev/null')) ?: 'Bilinmiyor';
    $loadAvg = function_exists('sys_getloadavg') ? implode(', ', array_map(fn($v) => number_format((float)$v, 2), sys_getloadavg())) : 'Bilinmiyor';
    $hostname = gethostname() ?: 'localhost';
    $localIps = trim((string)shell_exec('hostname -I 2>/dev/null')) ?: '127.0.0.1';
    $kernel = php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')';

    $services = ['apache2', 'mariadb', 'postfix', 'dovecot'];
    $svcStatus = [];
    foreach ($services as $svc) {
        $st = trim((string)shell_exec('systemctl is-active ' . escapeshellarg($svc) . ' 2>/dev/null'));
        $svcStatus[$svc] = ($st === 'active') ? 'Çalışıyor' : 'Durduruldu';
    }

    return [
        'hostname' => $hostname,
        'kernel' => $kernel,
        'cpu' => "{$cpuModel} ({$cores} Çekirdek)",
        'temp' => $tempStr,
        'ram' => $ramStr,
        'disk' => $diskStr,
        'uptime' => $uptimeStr,
        'load' => $loadAvg,
        'ips' => $localIps,
        'php' => PHP_VERSION,
        'services' => $svcStatus
    ];
}

function render_header(string $title, string $subtitle, array $nav = [], string $activeUrl = ''): void {
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . htmlspecialchars($title) . '</title>';
    echo '<style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 24px; line-height: 1.5; }
        .container { max-width: 1080px; margin: 0 auto; }
        .banner { background: #0f172a; color: #ffffff; padding: 22px 26px; border-radius: 8px; margin-bottom: 18px; }
        .banner h1 { margin: 0 0 6px 0; font-size: 1.45rem; }
        .banner p { margin: 0; color: #cbd5e1; font-size: 0.95rem; }
        .nav { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
        .nav a { background: #ffffff; color: #0f172a; text-decoration: none; padding: 10px 15px; border-radius: 6px; border: 1px solid #cbd5e1; font-weight: 600; font-size: 0.95rem; }
        .nav a:hover, .nav a:focus { background: #e2e8f0; outline: 2px solid #0284c7; }
        .nav a.active { background: #0284c7; color: #ffffff; border-color: #0284c7; }
        .card { background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 22px 26px; margin-bottom: 20px; }
        .card h2 { margin-top: 0; font-size: 1.2rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; }
        .form-group { margin-bottom: 14px; }
        label { display: block; font-weight: 600; margin-bottom: 6px; }
        input[type="text"], input[type="password"], input[type="number"], select, textarea { width: 100%; max-width: 520px; padding: 10px; border: 1px solid #94a3b8; border-radius: 6px; font-size: 1rem; box-sizing: border-box; font-family: inherit; }
        textarea { min-height: 110px; resize: vertical; }
        input:focus, select:focus, textarea:focus, button:focus { outline: 3px solid #0284c7; outline-offset: 1px; }
        button, .btn-link { display: inline-block; background: #0284c7; color: #ffffff; border: none; padding: 10px 18px; border-radius: 6px; font-size: 0.95rem; font-weight: 600; cursor: pointer; text-decoration: none; }
        button:hover, .btn-link:hover { background: #0369a1; }
        button.danger { background: #dc2626; }
        button.danger:hover { background: #b91c1c; }
        button.secondary { background: #475569; }
        button.secondary:hover { background: #334155; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 700; }
        .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-weight: 600; }
        .alert-ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .inline-form { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .inline-form input { max-width: 145px; padding: 6px 8px; font-size: 0.9rem; margin: 0; }
        .inline-form button { padding: 6px 12px; font-size: 0.9rem; }
        .sr-only { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .stat-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 14px 16px; }
        .stat-box strong { display: block; font-size: 1.2rem; margin-top: 4px; color: #0284c7; }
        .badge-ok { display: inline-block; background: #dcfce7; color: #166534; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: 700; }
        .badge-off { display: inline-block; background: #e2e8f0; color: #475569; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: 700; }
    </style></head><body><main class="container">';
    echo '<header class="banner"><h1>' . htmlspecialchars($title) . '</h1><p>' . htmlspecialchars($subtitle) . '</p></header>';
    if (!empty($nav)) {
        echo '<nav class="nav" aria-label="Ana Menü">';
        foreach ($nav as $label => $href) {
            $cls = ($activeUrl !== '' && $activeUrl === $href) ? ' class="active" aria-current="page"' : '';
            echo '<a href="' . htmlspecialchars($href) . '"' . $cls . '>' . htmlspecialchars($label) . '</a>';
        }
        echo '</nav>';
    }
}

function render_footer(): void {
    echo '</main></body></html>';
}
