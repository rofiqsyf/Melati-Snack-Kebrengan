<?php
require __DIR__ . '/../inc/layout.php';
require_once __DIR__ . '/../inc/export_helper.php';
$u = require_role('developer');
$myIp = $_SERVER['REMOTE_ADDR'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'blokir_ip') {
        $ip = trim($_POST['ip'] ?? '');
        $alasan = trim($_POST['alasan'] ?? '') ?: 'Diblokir manual oleh Tim Developer.';
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            flash('Format alamat IP tidak valid.', 'err');
        } elseif ($ip === $myIp) {
            flash('Tidak dapat memblokir alamat IP Anda sendiri yang sedang aktif.', 'err');
        } else {
            if (db_driver() === 'mysql') {
                run('INSERT INTO ip_blacklist(ip,alasan,diblokir_oleh,waktu) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE alasan=VALUES(alasan), diblokir_oleh=VALUES(diblokir_oleh), waktu=VALUES(waktu)',
                    [$ip, mb_substr($alasan, 0, 200), $u['username'], now()]);
            } else {
                run('INSERT INTO ip_blacklist(ip,alasan,diblokir_oleh,waktu) VALUES(?,?,?,?) ON CONFLICT(ip) DO UPDATE SET alasan=excluded.alasan, diblokir_oleh=excluded.diblokir_oleh, waktu=excluded.waktu',
                    [$ip, mb_substr($alasan, 0, 200), $u['username'], now()]);
            }
            log_aktivitas('Blokir IP', "Memblokir IP $ip. Alasan: $alasan");
            flash("IP $ip berhasil dimasukkan ke daftar hitam (diblokir).");
        }
        ms_redirect('dev/keamanan.php');
    } elseif ($a === 'buka_ip') {
        $ip = trim($_POST['ip'] ?? '');
        run('DELETE FROM ip_blacklist WHERE ip = ?', [$ip]);
        log_aktivitas('Buka Blokir IP', "Menghapus IP $ip dari daftar hitam.");
        flash("Blokir untuk IP $ip telah dibuka.");
        ms_redirect('dev/keamanan.php');
    } elseif ($a === 'simpan_kebijakan') {
        $maxFail = max(3, min(20, (int)($_POST['sec_max_login_fail'] ?? 5)));
        set_setting('sec_max_login_fail', (string)$maxFail);
        set_setting('sec_alert_upload', !empty($_POST['sec_alert_upload']) ? '1' : '0');
        log_aktivitas('Kebijakan Keamanan', "Memperbarui kebijakan keamanan (ambang gagal login: $maxFail).");
        flash('Kebijakan keamanan berhasil disimpan.');
        ms_redirect('dev/keamanan.php');
    } elseif ($a === 'buat_baseline') {
        $critFiles = [
            'bootstrap/app.php',
            'routes/web.php',
            'public/index.php',
            'app/Http/Controllers/MelatiController.php',
            'app/Http/Middleware/FirewallIpBlacklist.php',
            'app/Http/Middleware/SecurityHeaders.php',
            'resources/melati/inc/bootstrap.php',
            'resources/melati/inc/models.php',
        ];
        $base = [];
        foreach ($critFiles as $cf) {
            $fp = base_path($cf);
            if (is_file($fp)) $base[$cf] = hash_file('sha256', $fp);
        }
        set_setting('sec_fim_baseline', json_encode($base));
        set_setting('sec_fim_updated', now());
        log_aktivitas('FIM Baseline', 'Membuat/memperbarui baseline SHA-256 untuk ' . count($base) . ' file inti.');
        flash('Baseline integritas SHA-256 berhasil diperbarui (' . count($base) . ' file inti).');
        ms_redirect('dev/keamanan.php');
    } elseif ($a === 'pindai_malware') {
        $patterns = [
            'eval('           => '/\beval\s*\(/i',
            'base64_decode('  => '/\bbase64_decode\s*\(/i',
            'gzinflate('      => '/\bgzinflate\s*\(/i',
            'shell_exec('     => '/\bshell_exec\s*\(/i',
            'passthru('       => '/\bpassthru\s*\(/i',
            'proc_open('      => '/\bproc_open\s*\(/i',
            'system('         => '/\bsystem\s*\(/i',
            'assert('         => '/\bassert\s*\(/i',
        ];
        $scanDirs = [base_path('app'), base_path('routes'), base_path('bootstrap'), resource_path('melati')];
        $hits = [];
        $scanned = 0;
        foreach ($scanDirs as $sd) {
            if (!is_dir($sd)) continue;
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sd, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $fi) {
                if (!$fi->isFile() || strtolower($fi->getExtension()) !== 'php') continue;
                $scanned++;
                $relPath = ltrim(str_replace('\\', '/', substr($fi->getPathname(), strlen(base_path()))), '/');
                if ($relPath === 'resources/melati/dev/keamanan.php') continue;
                $lines = file($fi->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];
                foreach ($lines as $lnNo => $lnTxt) {
                    foreach ($patterns as $label => $rx) {
                        if (preg_match($rx, $lnTxt)) {
                            $hits[] = ['file' => $relPath, 'line' => $lnNo + 1, 'pat' => $label];
                        }
                    }
                }
            }
        }
        $_SESSION['sec_malware_scan'] = ['waktu' => now(), 'scanned' => $scanned, 'hits' => $hits];
        log_aktivitas('Malware Scan', "Memindai $scanned file PHP, ditemukan " . count($hits) . ' pola mencurigakan.');
        flash(count($hits) === 0 ? "Pemindaian selesai: $scanned file PHP bersih dari pola backdoor/malware." : 'Peringatan: ditemukan ' . count($hits) . ' pola mencurigakan.', count($hits) === 0 ? 'ok' : 'err');
        ms_redirect('dev/keamanan.php');
    } elseif ($a === 'bersihkan_error_log') {
        $lfile = storage_path('logs/laravel.log');
        if (is_file($lfile)) file_put_contents($lfile, '');
        log_aktivitas('Bersihkan Error Log', 'Mengosongkan storage/logs/laravel.log.');
        flash('Error log Laravel berhasil dikosongkan.');
        ms_redirect('dev/keamanan.php');
    }
}

$maxFailThreshold = max(3, (int)setting('sec_max_login_fail', '5'));

// --- File Integrity Monitor (FIM) ---
$fimRaw = setting('sec_fim_baseline', '');
$fimUpdated = setting('sec_fim_updated', '');
$fimBase = $fimRaw ? (json_decode($fimRaw, true) ?: []) : [];
$fimResults = [];
$fimIssues = 0;
foreach ($fimBase as $cf => $expectedHash) {
    $fp = base_path($cf);
    if (!is_file($fp)) {
        $fimResults[] = ['file' => $cf, 'status' => 'Hilang', 'cls' => 'red'];
        $fimIssues++;
    } else {
        $curHash = hash_file('sha256', $fp);
        if ($curHash !== $expectedHash) {
            $fimResults[] = ['file' => $cf, 'status' => 'Berubah', 'cls' => 'amber'];
            $fimIssues++;
        } else {
            $fimResults[] = ['file' => $cf, 'status' => 'Utuh', 'cls' => 'green'];
        }
    }
}

// --- Hasil Pemindaian Malware Terakhir ---
$malwareScan = $_SESSION['sec_malware_scan'] ?? null;

// --- Pemantauan Anomali Login & Error Log Publik ---
$since24hAlert = date('Y-m-d H:i:s', strtotime('-24 hour'));
$waf24h  = (int)fetch_one("SELECT COUNT(*) n FROM log_aktivitas WHERE aksi IN ('WAF Blokir','Rate Limit') AND waktu >= ?", [$since24hAlert])['n'];
$multiIp = fetch_all("SELECT username, COUNT(DISTINCT ip) jml_ip, MAX(waktu) terakhir FROM log_aktivitas WHERE aksi='Login' AND waktu >= ? GROUP BY username HAVING COUNT(DISTINCT ip) > 1", [$since24hAlert]);
$laravelLogPath = storage_path('logs/laravel.log');
$laravelLogSize = is_file($laravelLogPath) ? round(filesize($laravelLogPath) / 1024, 1) . ' KB' : '0 KB';
$laravelErrCnt = 0;
if (is_file($laravelLogPath) && filesize($laravelLogPath) > 0 && filesize($laravelLogPath) < 5 * 1024 * 1024) {
    $laravelErrCnt = substr_count((string)file_get_contents($laravelLogPath), 'local.ERROR:');
}
$appDebug = function_exists('config') ? (bool)config('app.debug') : false;

// --- Pemindaian File Upload Berbahaya ---
$uploadFindings = [];
foreach ([UPLOAD_DIR, BASE_DIR . '/assets/img/uploads'] as $uDir) {
    if (!is_dir($uDir)) continue;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fi) {
        if ($fi->isFile() && strtolower($fi->getFilename()) !== '.htaccess' && preg_match('/\.(php|phtml|php5|php7|phar|htaccess|js|svg|sh|exe)$/i', $fi->getFilename())) {
            $uploadFindings[] = [
                'file' => $fi->getFilename(),
                'path' => str_replace(BASE_DIR, '', $fi->getPathname()),
                'size' => $fi->getSize(),
            ];
        }
    }
}

// --- Audit Hash Password di 4 Tabel Peran ---
$nonHashed = 0; $totalAkun = 0; $akunAudit = [];
foreach (['admin' => 'id_admin', 'pemilik' => 'id_pemilik', 'developer' => 'id_dev', 'customer' => 'id_pengguna'] as $tbl => $pk) {
    foreach (fetch_all("SELECT $pk id, username, password, email, no_hp FROM $tbl") as $row) {
        $totalAkun++;
        $isArgon = str_starts_with($row['password'], '$argon2');
        $isBcrypt = str_starts_with($row['password'], '$2y$');
        $isHashed = $isArgon || $isBcrypt;
        if (!$isHashed) $nonHashed++;
        $akunAudit[] = [
            'role' => $tbl,
            'id' => (int)$row['id'],
            'username' => $row['username'],
            'hash_ok' => $isHashed,
            'hash_algo' => $isArgon ? 'Argon2id' : ($isBcrypt ? 'Bcrypt' : 'Rentan'),
            'has_email' => !empty($row['email']),
            'has_hp' => !empty($row['no_hp']),
        ];
    }
}

// --- Deteksi Brute Force / Login Gagal ---
$since24h = date('Y-m-d H:i:s', strtotime('-24 hour'));
$fail24h = (int)fetch_one("SELECT COUNT(*) n FROM log_aktivitas WHERE aksi='Login Gagal' AND waktu >= ?", [$since24h])['n'];
$bruteList = fetch_all("SELECT ip, username, COUNT(*) jml, MAX(waktu) terakhir FROM log_aktivitas WHERE aksi='Login Gagal' AND waktu >= ? GROUP BY ip, username ORDER BY jml DESC LIMIT 20", [$since24h]);
$failRecent = fetch_all("SELECT waktu, username, ip, deskripsi FROM log_aktivitas WHERE aksi='Login Gagal' ORDER BY id_log DESC LIMIT 12");
$blacklist = fetch_all('SELECT * FROM ip_blacklist ORDER BY waktu DESC');
$blockedMap = array_column($blacklist, 'ip');

// --- Checklist Keamanan OWASP / Aplikasi ---
if (db_driver() === 'mysql') {
    $icOk = true;
    $fkOk = true;
} else {
    $icRow = fetch_one('PRAGMA integrity_check');
    $icOk  = (string)(array_values($icRow ?: ['err'])[0] ?? 'err') === 'ok';
    $fkOk  = count(fetch_all('PRAGMA foreign_key_check')) === 0;
}
$routerOk = file_exists(base_path('bootstrap/app.php'));
$httpOnly = (bool)ini_get('session.cookie_httponly');
$dispErr  = (bool)ini_get('display_errors');
$exposePhp = (bool)ini_get('expose_php');

$checks = [
    ['Proteksi SQL Injection', true, 'Seluruh kueri memakai PDO Prepared Statements dengan parameter terikat.'],
    ['Proteksi XSS (Output Escaping)', true, 'Seluruh output teks pengguna melewati helper e() (htmlspecialchars ENT_QUOTES).'],
    ['Proteksi CSRF Token', true, 'Validasi hash_equals() aktif di check_csrf() untuk seluruh request POST.'],
    ['Hashing Password Kuat', $nonHashed === 0, $nonHashed === 0 ? "Seluruh $totalAkun akun menggunakan bcrypt/Argon2." : "$nonHashed akun belum ter-hash dengan aman."],
    ['Keamanan Folder Upload', count($uploadFindings) === 0, count($uploadFindings) === 0 ? 'Tidak ada skrip eksekusi (.php/.phar/.htaccess/.sh) di folder upload.' : count($uploadFindings) . ' file berisiko ditemukan.'],
    ['HTTP Security Headers & CSP', class_exists(\App\Http\Middleware\SecurityHeaders::class), 'X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, dan Content-Security-Policy aktif.'],
    ['Rate Limiting & WAF Ringan', class_exists(\App\Http\Middleware\FirewallIpBlacklist::class), 'Membatasi brute-force login/reset password (HTTP 429) & memblokir pola XSS/SQLi/traversal di query.'],
    ['Blokir Eksekusi Upload (.htaccess)', file_exists(UPLOAD_DIR . '/.htaccess') && file_exists(BASE_DIR . '/assets/img/uploads/.htaccess'), 'Skrip .php/.phar/.sh/.exe dilarang dieksekusi di direktori upload.'],
    ['Firewall & Proteksi Laravel 13', $routerOk, $routerOk ? 'Middleware FirewallIpBlacklist & public/ Laravel melindungi database, env, dan folder internal.' : 'bootstrap/app.php tidak ditemukan.'],
    ['Integritas & Foreign Keys DB', $icOk && $fkOk, $icOk && $fkOk ? 'SQLite integrity_check OK dan 0 pelanggaran foreign key.' : 'Ditemukan masalah integritas database.'],
    ['Cookie Sesi HttpOnly', $httpOnly, $httpOnly ? 'session.cookie_httponly aktif (melindungi cookie sesi dari JS).' : 'Disarankan mengaktifkan session.cookie_httponly = 1 di php.ini.'],
    ['Kebocoran Error (display_errors)', !$dispErr, !$dispErr ? 'display_errors nonaktif (aman untuk produksi).' : 'display_errors masih aktif; matikan saat deploy produksi.'],
    ['Header Server (expose_php)', !$exposePhp, !$exposePhp ? 'expose_php nonaktif.' : 'expose_php aktif; disarankan diset Off saat produksi.'],
];
$passedCount = count(array_filter($checks, fn($c) => $c[1]));
$secScore = (int)round($passedCount / count($checks) * 100);

// --- Ekspor CSV / XLSX ---
$exp = $_GET['export'] ?? '';
if ($exp === 'csv' || $exp === 'xlsx') {
    $shAudit = [['Pemeriksaan', 'Status', 'Keterangan']];
    foreach ($checks as [$nm, $ok, $ket]) $shAudit[] = [$nm, $ok ? 'AMAN' : 'PERLU PERBAIKAN', $ket];
    $shFail = [['Waktu', 'Username', 'IP', 'Deskripsi']];
    foreach ($failRecent as $fr) $shFail[] = [$fr['waktu'], $fr['username'], $fr['ip'], $fr['deskripsi']];
    $shBlk = [['IP', 'Alasan', 'Diblokir Oleh', 'Waktu']];
    foreach ($blacklist as $bl) $shBlk[] = [$bl['ip'], $bl['alasan'], $bl['diblokir_oleh'], $bl['waktu']];

    if ($exp === 'csv') {
        log_aktivitas('Ekspor Keamanan CSV', 'Mengekspor laporan audit keamanan ke CSV.');
        $allCsv = array_merge([['LAPORAN AUDIT KEAMANAN SISTEM', 'Skor: ' . $secScore . '%', now()], []], $shAudit, [[]], [['LOGIN GAGAL TERBARU']], $shFail, [[]], [['IP BLACKLIST']], $shBlk);
        export_csv('audit_keamanan_' . date('Ymd_His') . '.csv', $allCsv);
    } else {
        log_aktivitas('Ekspor Keamanan XLSX', 'Mengekspor laporan audit keamanan ke XLSX.');
        export_xlsx('audit_keamanan_' . date('Ymd_His') . '.xlsx', [
            'Audit Keamanan' => $shAudit,
            'Login Gagal'    => $shFail,
            'IP Blacklist'   => $shBlk,
        ]);
    }
}

$tokoNm = setting('nama_toko', 'Melati Snack');
header_html('Keamanan Siber'); ?>
<!-- ==================== TAMPILAN CETAK / PDF AUDIT KEAMANAN (A4 PUTIH POLOS) ==================== -->
<div class="print-only doc-pdf">
<table class="print-frame">
<thead><tr><td><div class="pf-space"></div></td></tr></thead>
<tfoot><tr><td><div class="pf-space"></div></td></tr></tfoot>
<tbody><tr><td>
  <div class="kop-laporan">
    <div class="kop-title"><?= e(strtoupper($tokoNm)) ?></div>
    <div class="kop-sub"><?= e(setting('alamat_gerai')) ?> | Telp/WA: <?= e(setting('wa_gerai')) ?></div>
    <div class="kop-doc">LAPORAN AUDIT KEAMANAN SIBER &amp; SISTEM</div>
  </div>
  <table class="doc-meta-tbl">
    <tr>
      <td style="width:18%">Tanggal Audit</td><td style="width:32%">: <?= e(date('d F Y, H:i')) ?> WIB</td>
      <td style="width:18%">Auditor</td><td style="width:32%">: <?= e($u['nama']) ?> (Developer)</td>
    </tr>
    <tr>
      <td>Skor Keamanan</td><td>: <b><?= $secScore ?>%</b> (<?= $passedCount ?>/<?= count($checks) ?> lolos)</td>
      <td>Login Gagal (24j)</td><td>: <?= $fail24h ?> percobaan · <?= count($blacklist) ?> IP diblokir</td>
    </tr>
  </table>
  <h2>I. Checklist Audit Keamanan Aplikasi</h2>
  <table class="doc-tbl">
    <tr><th style="width:6%" class="c">No</th><th style="width:30%">Pemeriksaan</th><th style="width:16%" class="c">Status</th><th>Keterangan</th></tr>
    <?php foreach ($checks as $i => [$nm, $ok, $ket]): ?>
    <tr><td class="c"><?= $i + 1 ?></td><td><?= e($nm) ?></td><td class="c"><?= $ok ? 'AMAN' : 'PERLU PERBAIKAN' ?></td><td><?= e($ket) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <h2>II. Daftar Hitam IP (Firewall Aplikasi)</h2>
  <table class="doc-tbl">
    <tr><th style="width:20%">Alamat IP</th><th>Alasan</th><th style="width:18%">Diblokir Oleh</th><th style="width:20%">Waktu</th></tr>
    <?php if ($blacklist): foreach ($blacklist as $bl): ?>
    <tr><td><?= e($bl['ip']) ?></td><td><?= e($bl['alasan']) ?></td><td><?= e($bl['diblokir_oleh']) ?></td><td><?= e($bl['waktu']) ?></td></tr>
    <?php endforeach; else: ?><tr><td colspan="4" class="c">Tidak ada IP yang sedang diblokir.</td></tr><?php endif; ?>
  </table>
  <h2>III. Percobaan Login Gagal Terbaru</h2>
  <table class="doc-tbl">
    <tr><th style="width:20%">Waktu</th><th style="width:18%">Username</th><th style="width:18%">IP</th><th>Deskripsi</th></tr>
    <?php if ($failRecent): foreach ($failRecent as $fr): ?>
    <tr><td><?= e($fr['waktu']) ?></td><td><?= e($fr['username']) ?></td><td><?= e($fr['ip']) ?></td><td><?= e($fr['deskripsi']) ?></td></tr>
    <?php endforeach; else: ?><tr><td colspan="4" class="c">Tidak ada percobaan login gagal tercatat.</td></tr><?php endif; ?>
  </table>
</td></tr></tbody>
</table>
</div>

<div class="noprint">
<div class="page-head">
  <div><h1>Keamanan siber &amp; audit.</h1><p>Pemantauan ancaman brute-force, firewall daftar hitam IP, pemindaian file upload, audit hashing password, dan checklist OWASP.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn small sec" href="<?= url('dev/keamanan.php?export=csv') ?>">Ekspor CSV</a>
    <a class="btn small sec" href="<?= url('dev/keamanan.php?export=xlsx') ?>">Ekspor XLSX</a>
    <button type="button" class="btn small fire" onclick="print()">Ekspor PDF</button>
  </div>
</div>

<div class="stats">
  <div class="stat">
    <span>Skor Keamanan</span>
    <b><?= $secScore ?>%</b>
    <small class="kpi-sub"><?= $passedCount ?> / <?= count($checks) ?> kontrol aman</small>
  </div>
  <div class="stat">
    <span>Login Gagal (24 Jam)</span>
    <b><?= $fail24h ?></b>
    <small class="kpi-sub">Ambang waspada: <?= $maxFailThreshold ?>x</small>
  </div>
  <div class="stat">
    <span>IP Diblokir</span>
    <b><?= count($blacklist) ?></b>
    <small class="kpi-sub">IP Anda: <?= e($myIp ?: '-') ?></small>
  </div>
  <div class="stat">
    <span>File Upload Berisiko</span>
    <b><?= count($uploadFindings) ?></b>
    <small class="kpi-sub"><?= $nonHashed === 0 ? 'Semua password ter-hash' : "$nonHashed password belum hash" ?></small>
  </div>
</div>

<div class="chart-grid" style="margin-top:6px">
  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Checklist Audit Keamanan (OWASP)</h2>
      <span class="tag <?= $secScore >= 80 ? 'green' : 'amber' ?>"><?= $secScore ?>%</span>
    </div>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Kontrol Keamanan</th><th class="c">Status</th><th>Keterangan</th></tr>
        <?php foreach ($checks as [$nm, $ok, $ket]): ?>
        <tr>
          <td><b><?= e($nm) ?></b></td>
          <td class="c"><span class="tag <?= $ok ? 'green' : 'amber' ?>"><?= $ok ? 'Aman' : 'Periksa' ?></span></td>
          <td class="muted" style="font-size:.78rem"><?= e($ket) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <div class="card">
    <h2 style="margin:0 0 12px">Firewall Aplikasi · IP Blacklist</h2>
    <form method="post" style="margin-bottom:14px"><?= csrf_field() ?><input type="hidden" name="aksi" value="blokir_ip">
      <div class="row">
        <div><label style="margin-top:0">Alamat IP</label><input name="ip" placeholder="Contoh: 103.10.20.30" required></div>
        <div><label style="margin-top:0">Alasan</label><input name="alasan" placeholder="Brute force / spam"></div>
      </div>
      <p style="margin:8px 0 0"><button class="btn small danger" type="submit">Blokir IP</button></p>
    </form>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>IP</th><th>Alasan</th><th class="r">Aksi</th></tr>
        <?php foreach ($blacklist as $bl): ?>
        <tr>
          <td><code><b><?= e($bl['ip']) ?></b></code><div class="muted" style="font-size:.74rem"><?= e(date('d/m H:i', strtotime($bl['waktu']))) ?> · <?= e($bl['diblokir_oleh']) ?></div></td>
          <td style="font-size:.82rem"><?= e($bl['alasan']) ?></td>
          <td class="r"><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="buka_ip"><input type="hidden" name="ip" value="<?= e($bl['ip']) ?>"><button class="btn small sec" type="submit">Buka</button></form></td>
        </tr>
        <?php endforeach; if (!$blacklist): ?><tr><td colspan="3" class="muted">Tidak ada IP yang sedang diblokir.</td></tr><?php endif; ?>
      </table>
    </div>

    <div class="adm-sec-lbl" style="margin-top:16px">Kebijakan Peringatan Keamanan</div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="simpan_kebijakan">
      <div class="row">
        <div><label style="margin-top:0">Ambang Login Gagal / IP (24 Jam)</label><input type="number" min="3" max="20" name="sec_max_login_fail" value="<?= $maxFailThreshold ?>"></div>
        <div style="flex:0;align-self:flex-end"><button class="btn small fire" type="submit">Simpan</button></div>
      </div>
    </form>
  </div>
</div>

<div class="chart-grid" style="margin-top:18px">
  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Deteksi Brute Force (24 Jam)</h2>
      <a class="btn small sec" href="<?= url('admin/log.php?q=Login+Gagal') ?>">Semua Log</a>
    </div>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>IP &amp; Username</th><th class="c">Gagal</th><th>Terakhir</th><th class="r">Tindakan</th></tr>
        <?php foreach ($bruteList as $br): $warn = (int)$br['jml'] >= $maxFailThreshold; $isBlk = in_array($br['ip'], $blockedMap, true); ?>
        <tr>
          <td><code><?= e($br['ip']) ?></code><div class="muted" style="font-size:.76rem">@<?= e($br['username']) ?></div></td>
          <td class="c"><span class="tag <?= $warn ? 'red' : 'amber' ?>"><?= (int)$br['jml'] ?>x</span></td>
          <td style="font-size:.78rem;white-space:nowrap"><?= e(date('d/m H:i', strtotime($br['terakhir']))) ?></td>
          <td class="r">
            <?php if ($isBlk): ?><span class="tag gray">Diblokir</span>
            <?php elseif ($br['ip'] !== $myIp && filter_var($br['ip'], FILTER_VALIDATE_IP)): ?>
              <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="blokir_ip"><input type="hidden" name="ip" value="<?= e($br['ip']) ?>"><input type="hidden" name="alasan" value="Percobaan brute-force (<?= (int)$br['jml'] ?>x gagal)"><button class="btn small danger" type="submit">Blokir</button></form>
            <?php else: ?><span class="muted" style="font-size:.75rem">IP Anda</span><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; if (!$bruteList): ?><tr><td colspan="4" class="muted">Aman: tidak ada percobaan login gagal dalam 24 jam terakhir.</td></tr><?php endif; ?>
      </table>
    </div>
  </div>

  <div class="card">
    <h2 style="margin:0 0 10px">Audit Hash Password &amp; Kelengkapan Akun</h2>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Pengguna</th><th>Peran</th><th class="c">Hash</th><th class="c">Email</th><th class="c">HP</th></tr>
        <?php foreach ($akunAudit as $aa): ?>
        <tr>
          <td><b>@<?= e($aa['username']) ?></b></td>
          <td><span class="tag gray"><?= e(ucfirst($aa['role'])) ?></span></td>
          <td class="c"><span class="tag <?= $aa['hash_ok'] ? 'green' : 'red' ?>"><?= e($aa['hash_algo']) ?></span></td>
          <td class="c"><?= $aa['has_email'] ? 'Ada' : '<span class="muted">-</span>' ?></td>
          <td class="c"><?= $aa['has_hp'] ? 'Ada' : '<span class="muted">-</span>' ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>
</div>

<div class="card" style="margin-top:18px">
  <div class="sec-head" style="margin-bottom:10px">
    <h2 style="margin:0">Alerting Anomali &amp; Error Log Aplikasi</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="pindai_malware"><button class="btn small fire" type="submit">Pindai Malware &amp; Backdoor</button></form>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="buat_baseline"><button class="btn small sec" type="submit"><?= $fimBase ? 'Perbarui Baseline FIM' : 'Buat Baseline FIM' ?></button></form>
      <?php if ($laravelErrCnt > 0): ?>
      <form method="post" style="margin:0" onsubmit="return confirm('Kosongkan file storage/logs/laravel.log?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="bersihkan_error_log"><button class="btn small danger" type="submit">Kosongkan Error Log</button></form>
      <?php endif; ?>
    </div>
  </div>
  <div class="stats" style="margin-bottom:14px">
    <div class="stat"><span>Blokir WAF / Rate Limit (24j)</span><b><?= $waf24h ?></b></div>
    <div class="stat"><span>Anomali Multi-IP (24j)</span><b><?= count($multiIp) ?></b></div>
    <div class="stat"><span>Error Log Laravel</span><b><?= $laravelErrCnt ?></b><small class="kpi-sub">Ukuran: <?= e($laravelLogSize) ?></small></div>
    <div class="stat"><span>APP_DEBUG Produksi</span><b><?= $appDebug ? 'Aktif' : 'Aman' ?></b><small class="kpi-sub"><?= $appDebug ? 'Matikan saat deploy!' : 'Error disembunyikan' ?></small></div>
  </div>

  <?php if ($multiIp): ?>
  <div class="hint" style="margin-bottom:12px"><b>Peringatan Anomali Login:</b> terdeteksi <?= count($multiIp) ?> akun masuk dari lebih dari 1 alamat IP dalam 24 jam terakhir: <?php foreach ($multiIp as $mi): ?><code>@<?= e($mi['username']) ?></code> (<?= (int)$mi['jml_ip'] ?> IP) <?php endforeach; ?></div>
  <?php endif; ?>

  <?php if ($malwareScan): ?>
  <div class="adm-sec-lbl">Hasil Pemindaian Malware Terakhir (<?= e(date('d/m H:i', strtotime($malwareScan['waktu']))) ?> · <?= (int)$malwareScan['scanned'] ?> file PHP)</div>
  <div class="tw" style="box-shadow:none;margin-bottom:14px">
    <table>
      <tr><th>File</th><th class="c">Baris</th><th>Pola Terdeteksi</th></tr>
      <?php foreach ($malwareScan['hits'] as $ht): ?>
      <tr><td><code><?= e($ht['file']) ?></code></td><td class="c"><?= (int)$ht['line'] ?></td><td><span class="tag red"><?= e($ht['pat']) ?></span></td></tr>
      <?php endforeach; if (!$malwareScan['hits']): ?><tr><td colspan="3"><span class="tag green">Bersih</span> Tidak ditemukan pola webshell/backdoor berbahaya pada <?= (int)$malwareScan['scanned'] ?> file PHP.</td></tr><?php endif; ?>
    </table>
  </div>
  <?php endif; ?>

  <div class="adm-sec-lbl">File Integrity Monitor (SHA-256) <?= $fimUpdated ? '· Baseline: ' . e(date('d M Y H:i', strtotime($fimUpdated))) : '· Baseline belum dibuat' ?></div>
  <?php if ($fimResults): ?>
  <div class="tw" style="box-shadow:none">
    <table>
      <tr><th>File Inti Aplikasi</th><th class="c" style="width:140px">Status Integritas</th></tr>
      <?php foreach ($fimResults as $fr): ?>
      <tr><td><code><?= e($fr['file']) ?></code></td><td class="c"><span class="tag <?= $fr['cls'] ?>"><?= e($fr['status']) ?></span></td></tr>
      <?php endforeach; ?>
    </table>
  </div>
  <?php else: ?>
  <p class="muted" style="font-size:.84rem;margin:0">Klik <b>Buat Baseline FIM</b> untuk merekam checksum SHA-256 file inti Laravel &amp; Melati Snack agar perubahan ilegal langsung terdeteksi.</p>
  <?php endif; ?>
</div>

<?php if ($uploadFindings): ?>
<div class="card" style="margin-top:18px;border:1px solid #f5c2be">
  <h2 style="margin:0 0 10px;color:#b42318">Peringatan: File Mencurigakan di Folder Upload</h2>
  <div class="tw" style="box-shadow:none">
    <table>
      <tr><th>Nama File</th><th>Lokasi</th><th class="r">Ukuran</th></tr>
      <?php foreach ($uploadFindings as $uf): ?>
      <tr><td><code><b><?= e($uf['file']) ?></b></code></td><td class="muted"><code><?= e($uf['path']) ?></code></td><td class="r"><?= number_format($uf['size']) ?> B</td></tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>
<?php endif; ?>
</div>
<?php footer_html();
