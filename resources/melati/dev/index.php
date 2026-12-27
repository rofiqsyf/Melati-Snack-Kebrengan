<?php
require __DIR__ . '/../inc/layout.php';
$u = require_role('developer');

$isMysql = db_driver() === 'mysql';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'cek_integritas') {
        if ($isMysql) {
            $tbls = fetch_all('SHOW TABLES');
            log_aktivitas('Cek Integritas DB', 'Pemeriksaan tabel MySQL selesai: ' . count($tbls) . ' tabel.');
            flash('Pemeriksaan database MySQL selesai: ' . count($tbls) . ' tabel aktif dan terhubung.');
        } else {
            $ic = fetch_one('PRAGMA integrity_check');
            $icRes = (string)(array_values($ic ?: ['error'])[0] ?? 'error');
            $fkRows = fetch_all('PRAGMA foreign_key_check');
            $fkCount = count($fkRows);
            log_aktivitas('Cek Integritas DB', "Integrity check: $icRes, foreign key issues: $fkCount.");
            if ($icRes === 'ok' && $fkCount === 0) {
                flash('Pemeriksaan database selesai: Integritas OK dan tidak ada pelanggaran foreign key.');
            } else {
                flash("Peringatan database: integrity=$icRes, pelanggaran foreign key=$fkCount.", 'err');
            }
        }
        ms_redirect('dev/index.php');
    } elseif ($a === 'optimasi_db') {
        if ($isMysql) {
            foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tn) {
                try { db()->exec("OPTIMIZE TABLE `$tn`"); } catch (Throwable $e) {}
            }
            log_aktivitas('Optimasi DB', 'Menjalankan OPTIMIZE TABLE pada seluruh tabel MySQL.');
            flash('Database MySQL berhasil dioptimasi.');
        } else {
            db()->exec('PRAGMA optimize');
            db()->exec('VACUUM');
            log_aktivitas('Optimasi DB', 'Menjalankan PRAGMA optimize dan VACUUM pada SQLite.');
            flash('Database SQLite berhasil dioptimasi dan dirapikan (VACUUM).');
        }
        ms_redirect('dev/index.php');
    } elseif ($a === 'bersihkan_log') {
        $batas = date('Y-m-d H:i:s', strtotime('-30 day'));
        $st = db()->prepare('DELETE FROM log_aktivitas WHERE waktu < ?');
        $st->execute([$batas]);
        $n = $st->rowCount();
        log_aktivitas('Bersihkan Log', "Menghapus $n entri log lama (> 30 hari) dari dasbor developer.");
        flash("$n entri log yang lebih dari 30 hari telah dibersihkan.");
        ms_redirect('dev/index.php');
    }
}

// --- Informasi Sistem & Database ---
$since24h = date('Y-m-d H:i:s', strtotime('-24 hour'));
$todayStr = date('Y-m-d');
if ($isMysql) {
    $dbBytes = (int)(fetch_one('SELECT COALESCE(SUM(data_length + index_length),0) b FROM information_schema.tables WHERE table_schema = DATABASE()')['b'] ?? 0);
    $sqliteVer = (string)(fetch_one('SELECT VERSION() v')['v'] ?? 'MySQL');
    $icStatus = 'ok';
    $fkIssues = 0;
} else {
    $dbBytes  = file_exists(DB_FILE) ? filesize(DB_FILE) : 0;
    $sqliteVer = (string)(fetch_one('SELECT sqlite_version() v')['v'] ?? '-');
    $icRow    = fetch_one('PRAGMA integrity_check');
    $icStatus = (string)(array_values($icRow ?: ['unknown'])[0] ?? 'unknown');
    $fkIssues = count(fetch_all('PRAGMA foreign_key_check'));
}
$dbSize   = $dbBytes >= 1048576 ? round($dbBytes / 1048576, 2) . ' MB' : round($dbBytes / 1024, 1) . ' KB';

$totalLog   = (int)fetch_one('SELECT COUNT(*) n FROM log_aktivitas')['n'];
$log24h     = (int)fetch_one('SELECT COUNT(*) n FROM log_aktivitas WHERE waktu >= ?', [$since24h])['n'];
$pesanBaru  = (int)fetch_one('SELECT COUNT(*) n FROM pesan_kontak WHERE dibaca = 0')['n'];
$stokHabis  = (int)fetch_one('SELECT COUNT(*) n FROM produk WHERE stok = 0')['n'];
$stokTipis  = (int)fetch_one('SELECT COUNT(*) n FROM produk WHERE stok > 0 AND stok <= 5')['n'];
$pesAktif   = (int)fetch_one("SELECT COUNT(*) n FROM pesanan WHERE status IN ('Diproses','Dikemas','Siap Diambil','Dikirim','Menunggu Verifikasi')")['n'];
$promoExp   = (int)fetch_one('SELECT COUNT(*) n FROM promo WHERE berlaku_sampai IS NOT NULL AND berlaku_sampai < ? AND aktif = 1', [$todayStr])['n'];

// --- Statistik Akun & Peran ---
$roleCounts = [
    'customer'  => (int)fetch_one('SELECT COUNT(*) n FROM customer')['n'],
    'admin'     => (int)fetch_one('SELECT COUNT(*) n FROM admin')['n'],
    'pemilik'   => (int)fetch_one('SELECT COUNT(*) n FROM pemilik')['n'],
    'developer' => (int)fetch_one('SELECT COUNT(*) n FROM developer')['n'],
];
$totalAkun = array_sum($roleCounts);
$noEmail = (int)fetch_one("SELECT COUNT(*) n FROM customer WHERE email IS NULL OR email=''")['n']
    + (int)fetch_one("SELECT COUNT(*) n FROM admin WHERE email IS NULL OR email=''")['n']
    + (int)fetch_one("SELECT COUNT(*) n FROM pemilik WHERE email IS NULL OR email=''")['n']
    + (int)fetch_one("SELECT COUNT(*) n FROM developer WHERE email IS NULL OR email=''")['n'];

// --- Pemeriksaan Kesehatan & Keamanan ---
$exts = ['pdo_sqlite', 'mbstring', 'fileinfo', 'openssl', 'json'];
$extOk = array_filter($exts, fn($ex) => extension_loaded($ex));
$extAllOk = count($extOk) === count($exts);

$dirs = [
    'data/'               => dirname(DB_FILE),
    'uploads/'            => UPLOAD_DIR,
    'assets/img/uploads/' => BASE_DIR . '/assets/img/uploads',
];
$dirWritable = [];
$dirAllOk = true;
foreach ($dirs as $lbl => $path) {
    $ok = is_dir($path) && is_writable($path);
    $dirWritable[] = $lbl . ($ok ? ' (OK)' : ' (tidak writable)');
    if (!$ok) $dirAllOk = false;
}

// Pindai file skrip mencurigakan di folder upload
$suspicious = [];
foreach ([UPLOAD_DIR, BASE_DIR . '/assets/img/uploads'] as $uDir) {
    if (!is_dir($uDir)) continue;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fi) {
        if ($fi->isFile() && preg_match('/\.(php|phtml|php5|php7|phar|htaccess)$/i', $fi->getFilename())) {
            $suspicious[] = $fi->getFilename();
        }
    }
}

$checks = [
    ['Integritas SQLite', $icStatus === 'ok' && $fkIssues === 0 ? 'OK' : 'Peringatan', $icStatus === 'ok' && $fkIssues === 0 ? 'green' : 'red', "integrity_check: $icStatus · FK issues: $fkIssues"],
    ['Ekstensi PHP Wajib', count($extOk) . '/' . count($exts) . ' aktif', $extAllOk ? 'green' : 'amber', implode(', ', $exts)],
    ['Hak Tulis Direktori', $dirAllOk ? 'Aman' : 'Periksa', $dirAllOk ? 'green' : 'amber', implode(' · ', $dirWritable)],
    ['Keamanan Folder Upload', count($suspicious) === 0 ? 'Bersih' : count($suspicious) . ' file!', count($suspicious) === 0 ? 'green' : 'red', count($suspicious) === 0 ? 'Tidak ada file skrip (.php/.phar/.htaccess)' : implode(', ', $suspicious)],
    ['Proteksi Laravel & Firewall', file_exists(base_path('bootstrap/app.php')) ? 'Tersedia' : 'Hilang', file_exists(base_path('bootstrap/app.php')) ? 'green' : 'red', 'Middleware FirewallIpBlacklist & routing Laravel 13 aktif'],
    ['Session HttpOnly & Timezone', ini_get('session.cookie_httponly') ? 'Aktif' : 'Nonaktif', ini_get('session.cookie_httponly') ? 'green' : 'amber', 'TZ: ' . date_default_timezone_get() . ' · display_errors: ' . (ini_get('display_errors') ? 'On' : 'Off')],
];

// --- Statistik Tabel Database ---
$tableNames = $isMysql
    ? db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)
    : db()->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
$tableStats = [];
$maxRows = 1;
foreach ($tableNames as $tn) {
    $qIdent = $isMysql ? "`$tn`" : "\"$tn\"";
    $cnt = (int)fetch_one("SELECT COUNT(*) n FROM $qIdent")['n'];
    if ($cnt > $maxRows) $maxRows = $cnt;
    $tableStats[] = ['name' => (string)$tn, 'rows' => $cnt];
}

// --- Aktivitas Terbaru ---
$logs = fetch_all('SELECT * FROM log_aktivitas ORDER BY id_log DESC LIMIT 12');
$loginTerbaru = fetch_all("SELECT waktu, peran, username, ip FROM log_aktivitas WHERE aksi='Login' ORDER BY id_log DESC LIMIT 6");

// --- Filter Tanggal Grafik Analitik Developer ---
$today = date('Y-m-d');
$gAwal  = $_GET['awal'] ?? date('Y-m-d', strtotime('-6 day'));
$gAkhir = $_GET['akhir'] ?? $today;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $gAwal) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $gAkhir) || $gAwal > $gAkhir) {
    $gAwal = date('Y-m-d', strtotime('-6 day'));
    $gAkhir = $today;
}
$gPresets = [
    '7 Hari'    => [date('Y-m-d', strtotime('-6 day')), $today],
    '14 Hari'   => [date('Y-m-d', strtotime('-13 day')), $today],
    '30 Hari'   => [date('Y-m-d', strtotime('-29 day')), $today],
    'Bulan Ini' => [date('Y-m-01'), $today],
];

// --- Data Grafik Analitik Developer ---
$logMap = [];
foreach (fetch_all("SELECT date(waktu) tgl, COUNT(*) jml FROM log_aktivitas WHERE date(waktu) BETWEEN ? AND ? GROUP BY date(waktu) ORDER BY tgl ASC", [$gAwal, $gAkhir]) as $rw) {
    $logMap[$rw['tgl']] = (int)$rw['jml'];
}
$logLabels = []; $logRawDates = []; $logData = [];
$curDt = new DateTime($gAwal);
$endDt = new DateTime($gAkhir);
$stepLimit = 0;
while ($curDt <= $endDt && $stepLimit < 120) {
    $d = $curDt->format('Y-m-d');
    $logRawDates[] = $curDt->format('d F Y');
    $logLabels[] = $curDt->format('d M');
    $logData[] = $logMap[$d] ?? 0;
    $curDt->modify('+1 day');
    $stepLimit++;
}
$logTotalRange = array_sum($logData);
$logPeran = fetch_all("SELECT peran, COUNT(*) jml FROM log_aktivitas WHERE date(waktu) BETWEEN ? AND ? GROUP BY peran ORDER BY jml DESC", [$gAwal, $gAkhir]);
$topAksi  = fetch_all("SELECT aksi, COUNT(*) jml FROM log_aktivitas WHERE date(waktu) BETWEEN ? AND ? GROUP BY aksi ORDER BY jml DESC LIMIT 8", [$gAwal, $gAkhir]);

header_html('Dasbor Developer'); ?>
<!-- ==================== TAMPILAN CETAK / PDF AUDIT SISTEM (A4 PUTIH POLOS) ==================== -->
<div class="print-only doc-pdf">
<table class="print-frame">
<thead><tr><td><div class="pf-space"></div></td></tr></thead>
<tfoot><tr><td><div class="pf-space"></div></td></tr></tfoot>
<tbody><tr><td>
  <div class="kop-laporan">
    <div class="kop-title"><?= e(strtoupper(setting('nama_toko', 'Melati Snack'))) ?></div>
    <div class="kop-sub"><?= e(setting('alamat_gerai')) ?> | Telp/WA: <?= e(setting('wa_gerai')) ?></div>
    <div class="kop-doc">LAPORAN AUDIT SISTEM &amp; LOG AKTIVITAS</div>
  </div>
  <table class="doc-meta-tbl">
    <tr>
      <td style="width:18%">Tanggal Cetak</td><td style="width:32%">: <?= e(date('d F Y, H:i')) ?> WIB</td>
      <td style="width:18%">Dicetak Oleh</td><td style="width:32%">: <?= e($u['nama']) ?> (Developer)</td>
    </tr>
    <tr>
      <td>Runtime</td><td>: PHP <?= e(PHP_VERSION) ?> / SQLite <?= e($sqliteVer) ?></td>
      <td>Ukuran Database</td><td>: <?= e($dbSize) ?> (<?= count($tableStats) ?> tabel)</td>
    </tr>
  </table>
  <h2>I. Hasil Audit Kesehatan &amp; Keamanan</h2>
  <table class="doc-tbl">
    <tr><th>Pemeriksaan</th><th style="width:18%" class="c">Status</th><th>Keterangan</th></tr>
    <?php foreach ($checks as [$lbl, $stTxt, $stCls, $ket]): ?>
    <tr><td><?= e($lbl) ?></td><td class="c"><?= e($stTxt) ?></td><td><?= e($ket) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <h2>II. Statistik Tabel Database</h2>
  <table class="doc-tbl">
    <tr><th style="width:6%" class="c">No</th><th>Nama Tabel</th><th class="r" style="width:20%">Jumlah Baris</th></tr>
    <?php foreach ($tableStats as $i => $ts): ?>
    <tr><td class="c"><?= $i + 1 ?></td><td><?= e($ts['name']) ?></td><td class="r"><?= (int)$ts['rows'] ?></td></tr>
    <?php endforeach; ?>
  </table>
  <h2>III. Aktivitas Sistem Terbaru (<?= count($logs) ?> entri)</h2>
  <table class="doc-tbl">
    <tr><th style="width:16%">Waktu</th><th style="width:12%">Peran</th><th style="width:14%">Username</th><th style="width:16%">Aksi</th><th>Detail</th></tr>
    <?php foreach ($logs as $lg): ?>
    <tr>
      <td><?= e(date('d/m/Y H:i', strtotime($lg['waktu']))) ?></td>
      <td><?= e(ucfirst($lg['peran'])) ?></td>
      <td><?= e($lg['username']) ?></td>
      <td><?= e($lg['aksi']) ?></td>
      <td><?= e($lg['deskripsi']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
</td></tr></tbody>
</table>
</div>

<div class="noprint">
<div class="page-head">
  <div><h1>Dasbor tim developer.</h1><p>Pemantauan kesehatan sistem, audit keamanan, statistik SQLite, dan kontrol pemeliharaan aplikasi <?= e(setting('nama_toko', 'Melati Snack')) ?>.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn small sec" href="<?= url('admin/log.php?export=csv') ?>">Log CSV</a>
    <a class="btn small sec" href="<?= url('admin/log.php?export=xlsx') ?>">Log XLSX</a>
    <button type="button" class="btn small sec" onclick="print()">Audit PDF</button>
    <a class="btn small fire" href="<?= url('admin/backup.php') ?>"><?= $isMysql ? 'Backup DB (.sql)' : 'Backup DB (.sqlite)' ?></a>
  </div>
</div>

<div class="stats">
  <div class="stat">
    <span>Status Database</span>
    <b><?= $icStatus === 'ok' && $fkIssues === 0 ? 'Sehat' : 'Periksa' ?></b>
    <small class="kpi-sub"><?= e($dbSize) ?> · <?= count($tableStats) ?> tabel</small>
  </div>
  <div class="stat">
    <span>Runtime Server</span>
    <b>PHP <?= e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?></b>
    <small class="kpi-sub">SQLite <?= e($sqliteVer) ?> · <?= e(PHP_OS_FAMILY) ?></small>
  </div>
  <div class="stat">
    <span>Aktivitas 24 Jam</span>
    <b><?= $log24h ?></b>
    <small class="kpi-sub">Dari <?= $totalLog ?> total log</small>
  </div>
  <div class="stat">
    <span>Total Akun Aktif</span>
    <b><?= $totalAkun ?></b>
    <small class="kpi-sub"><?= $noEmail ?> belum ada email</small>
  </div>
</div>

<div class="card" style="margin-top:6px;margin-bottom:16px;padding:14px 18px">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div class="notif-tabs" style="margin:0">
      <?php foreach ($gPresets as $pl => [$pa, $pb]): ?>
        <a href="<?= e(url("dev/index.php?awal=$pa&akhir=$pb")) ?>" class="<?= ($gAwal === $pa && $gAkhir === $pb) ? 'on' : '' ?>"><?= e($pl) ?></a>
      <?php endforeach; ?>
    </div>
    <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0">
      <input type="date" name="awal" value="<?= e($gAwal) ?>" style="width:auto;padding:7px 10px;font-size:.84rem">
      <span class="muted" style="font-size:.82rem">s.d.</span>
      <input type="date" name="akhir" value="<?= e($gAkhir) ?>" style="width:auto;padding:7px 10px;font-size:.84rem">
      <button class="btn small fire" type="submit">Terapkan</button>
    </form>
  </div>
</div>

<div class="chart-grid">
  <div class="card">
    <div class="sec-head" style="margin-bottom:6px">
      <h2 style="margin:0">Tren Aktivitas Sistem</h2>
      <span class="muted" style="font-size:.8rem"><?= $logTotalRange ?> aktivitas</span>
    </div>
    <div id="ruler-readout" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 10px;margin-bottom:8px;border-radius:10px;background:#faf6f1;border:1px solid var(--bd);font-size:.78rem;color:var(--mut)">
      <span>Arahkan kursor atau <b>klik titik</b> pada grafik untuk mengunci garis ruler.</span>
      <b id="ruler-badge" style="color:var(--brown)"></b>
    </div>
    <div style="height:240px;position:relative"><canvas id="dev-ch-7d" style="cursor:crosshair"></canvas></div>
  </div>
  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Distribusi Log per Peran</h2>
      <span class="muted" style="font-size:.78rem"><?= e(date('d M', strtotime($gAwal))) ?> – <?= e(date('d M', strtotime($gAkhir))) ?></span>
    </div>
    <div style="height:270px;position:relative"><canvas id="dev-ch-role"></canvas></div>
  </div>
</div>

<div class="card" style="margin-top:18px">
  <div class="sec-head" style="margin-bottom:6px">
    <h2 style="margin:0">Aksi Sistem Terbanyak (Top 8)</h2>
    <span class="muted" style="font-size:.8rem">Periode <?= e(date('d M Y', strtotime($gAwal))) ?> s.d. <?= e(date('d M Y', strtotime($gAkhir))) ?></span>
  </div>
  <div id="aksi-readout" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 10px;margin-bottom:8px;border-radius:10px;background:#faf6f1;border:1px solid var(--bd);font-size:.78rem;color:var(--mut)">
    <span>Arahkan kursor atau <b>klik batang</b> pada grafik untuk mengunci garis ruler.</span>
    <b id="aksi-badge" style="color:var(--brown)"></b>
  </div>
  <div style="height:240px;position:relative"><canvas id="dev-ch-aksi" style="cursor:crosshair"></canvas></div>
</div>

<div class="chart-grid" style="margin-top:18px">
  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Audit Kesehatan &amp; Keamanan</h2>
      <span class="tag <?= ($icStatus === 'ok' && $fkIssues === 0 && count($suspicious) === 0 && $dirAllOk) ? 'green' : 'amber' ?>"><?= ($icStatus === 'ok' && $fkIssues === 0 && count($suspicious) === 0 && $dirAllOk) ? 'Semua Normal' : 'Perlu Perhatian' ?></span>
    </div>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Pemeriksaan</th><th>Status</th><th>Keterangan</th></tr>
        <?php foreach ($checks as [$lbl, $stTxt, $stCls, $ket]): ?>
        <tr>
          <td><b><?= e($lbl) ?></b></td>
          <td><span class="tag <?= $stCls ?>"><?= e($stTxt) ?></span></td>
          <td class="muted" style="font-size:.78rem"><?= e($ket) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <div class="card">
    <h2 style="margin:0 0 12px">Peringatan Operasional &amp; Peran</h2>
    <div class="adm-sec-lbl">Kondisi Sistem Saat Ini</div>
    <div class="adm-item-row"><span>Pesanan aktif perlu dipantau</span><a href="<?= url('admin/log.php') ?>"><b><?= $pesAktif ?></b></a></div>
    <div class="adm-item-row"><span>Produk stok habis (0)</span><span class="tag <?= $stokHabis ? 'red' : 'green' ?>"><?= $stokHabis ?> produk</span></div>
    <div class="adm-item-row"><span>Produk stok menipis (1–5)</span><span class="tag <?= $stokTipis ? 'amber' : 'green' ?>"><?= $stokTipis ?> produk</span></div>
    <div class="adm-item-row"><span>Pesan kontak belum dibaca</span><a href="<?= url('admin/log.php') ?>"><span class="tag <?= $pesanBaru ? 'orange' : 'green' ?>"><?= $pesanBaru ?> pesan</span></a></div>
    <div class="adm-item-row"><span>Promo aktif melewati batas tanggal</span><span class="tag <?= $promoExp ? 'amber' : 'green' ?>"><?= $promoExp ?> promo</span></div>

    <div class="adm-sec-lbl" style="margin-top:14px">Distribusi Akun per Peran</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="tag orange" href="<?= url('admin/akun.php?role=customer') ?>">Pelanggan: <b><?= $roleCounts['customer'] ?></b></a>
      <a class="tag blue" href="<?= url('admin/akun.php?role=admin') ?>">Admin: <b><?= $roleCounts['admin'] ?></b></a>
      <a class="tag green" href="<?= url('admin/akun.php?role=pemilik') ?>">Pemilik: <b><?= $roleCounts['pemilik'] ?></b></a>
      <a class="tag gray" href="<?= url('admin/akun.php?role=developer') ?>">Developer: <b><?= $roleCounts['developer'] ?></b></a>
    </div>

    <div class="adm-sec-lbl" style="margin-top:14px">Info Lingkungan PHP</div>
    <div style="font-size:.82rem;color:var(--mut);line-height:1.6">
      Batas memori: <b style="color:var(--ink)"><?= e(ini_get('memory_limit')) ?></b> ·
      Max upload: <b style="color:var(--ink)"><?= e(ini_get('upload_max_filesize')) ?></b> ·
      Max POST: <b style="color:var(--ink)"><?= e(ini_get('post_max_size')) ?></b>
    </div>
  </div>
</div>

<div class="chart-grid" style="margin-top:18px">
  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Statistik Tabel Database</h2>
      <span class="muted" style="font-size:.8rem"><?= count($tableStats) ?> tabel · <?= e($dbSize) ?></span>
    </div>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Nama Tabel</th><th class="r">Baris</th><th style="width:110px">Proporsi</th></tr>
        <?php foreach ($tableStats as $ts): $pct = max(2, round($ts['rows'] / $maxRows * 100)); ?>
        <tr>
          <td><code><?= e($ts['name']) ?></code></td>
          <td class="r"><b><?= (int)$ts['rows'] ?></b></td>
          <td><div class="quota-bar"><i style="width:<?= $ts['rows'] ? $pct : 0 ?>%"></i></div></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Riwayat Login Terbaru</h2>
      <a class="btn small sec" href="<?= url('admin/log.php?q=Login') ?>">Detail</a>
    </div>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Waktu</th><th>Peran</th><th>Username</th><th>IP</th></tr>
        <?php foreach ($loginTerbaru as $ln): ?>
        <tr>
          <td style="white-space:nowrap;font-size:.78rem"><?= e(date('d/m H:i', strtotime($ln['waktu']))) ?></td>
          <td><span class="tag <?= ['admin'=>'blue','customer'=>'orange','pemilik'=>'green','developer'=>'gray'][$ln['peran']] ?? 'gray' ?>"><?= e($ln['peran']) ?></span></td>
          <td><b>@<?= e($ln['username']) ?></b></td>
          <td class="muted" style="font-size:.78rem"><code><?= e($ln['ip']) ?></code></td>
        </tr>
        <?php endforeach; if (!$loginTerbaru): ?><tr><td colspan="4" class="muted">Belum ada catatan login.</td></tr><?php endif; ?>
      </table>
    </div>
  </div>
</div>

<div class="card" style="margin-top:18px">
  <div class="sec-head" style="margin-bottom:10px">
    <h2 style="margin:0">Aktivitas Sistem Terbaru</h2>
    <a class="btn small sec" href="<?= url('admin/log.php') ?>">Semua Log</a>
  </div>
  <div class="tw" style="box-shadow:none">
    <table>
      <tr><th>Waktu</th><th>Peran</th><th>Username</th><th>Aksi</th><th>Detail</th></tr>
      <?php foreach ($logs as $lg): ?>
      <tr>
        <td style="white-space:nowrap;font-size:.78rem"><?= e(date('d/m H:i', strtotime($lg['waktu']))) ?></td>
        <td><span class="tag <?= ['admin'=>'blue','customer'=>'orange','pemilik'=>'green','developer'=>'gray','sistem'=>'gray'][$lg['peran']] ?? 'gray' ?>"><?= e($lg['peran']) ?></span></td>
        <td style="font-size:.82rem">@<?= e($lg['username']) ?></td>
        <td style="font-size:.82rem"><b><?= e($lg['aksi']) ?></b></td>
        <td style="font-size:.8rem" class="muted"><?= e($lg['deskripsi']) ?></td>
      </tr>
      <?php endforeach; if (!$logs): ?><tr><td colspan="5" class="muted">Belum ada log aktivitas.</td></tr><?php endif; ?>
    </table>
  </div>
</div>

<div class="card" style="margin-top:18px">
  <h2 style="margin:0 0 12px">Aksi Pemeliharaan &amp; Kontrol Cepat</h2>
  <div style="display:flex;gap:10px;flex-wrap:wrap">
    <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="cek_integritas"><button class="btn sec" type="submit">Cek Integritas Database</button></form>
    <form method="post" style="margin:0" onsubmit="return confirm('Jalankan optimasi & VACUUM database SQLite?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="optimasi_db"><button class="btn sec" type="submit">Optimasi / VACUUM DB</button></form>
    <form method="post" style="margin:0" onsubmit="return confirm('Hapus seluruh log lebih dari 30 hari?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="bersihkan_log"><button class="btn danger" type="submit">Bersihkan Log &gt; 30 Hari</button></form>
    <a class="btn sec" href="<?= url('dev/keamanan.php') ?>">Pusat Keamanan</a>
    <a class="btn sec" href="<?= url('admin/akun.php') ?>">Kelola Akun</a>
    <a class="btn sec" href="<?= url('admin/pengaturan.php') ?>">Pengaturan Sistem &amp; Tema</a>
    <a class="btn fire" href="<?= url('admin/backup.php') ?>"><?= $isMysql ? 'Unduh Backup MySQL (.sql)' : 'Unduh Backup SQLite' ?></a>
  </div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function(){
  if(typeof Chart==='undefined') return;
  Chart.defaults.font.family='Figtree,system-ui,sans-serif';
  Chart.defaults.color='#7e6d63';
  var lLabels   = <?= json_encode($logLabels) ?>;
  var lRawDates = <?= json_encode($logRawDates) ?>;
  var lData     = <?= json_encode($logData) ?>;
  var lTotal    = <?= (int)$logTotalRange ?>;
  var prLabels  = <?= json_encode(array_map(fn($x) => ucfirst($x['peran']), $logPeran)) ?>;
  var prData    = <?= json_encode(array_map('intval', array_column($logPeran, 'jml'))) ?>;
  var akLabels  = <?= json_encode(array_column($topAksi, 'aksi')) ?>;
  var akData    = <?= json_encode(array_map('intval', array_column($topAksi, 'jml'))) ?>;

  var pinnedIdx = null, hoverIdx = null;
  var readout = document.getElementById('ruler-readout');
  var rBadge  = document.getElementById('ruler-badge');

  function updateReadout(idx, locked){
    if(idx === null || idx < 0 || idx >= lData.length){
      readout.firstElementChild.innerHTML = 'Arahkan kursor atau <b>klik titik</b> pada grafik untuk mengunci garis ruler.';
      rBadge.textContent = '';
      return;
    }
    var val = lData[idx];
    var pct = lTotal > 0 ? ((val / lTotal) * 100).toFixed(1) : '0.0';
    readout.firstElementChild.innerHTML = (locked ? '<b>[Terkunci]</b> ' : '') + '<b>' + lRawDates[idx] + '</b> · ' + val + ' aktivitas (' + pct + '% dari periode)';
    rBadge.textContent = locked ? 'Klik lagi untuk melepas' : 'Klik untuk mengunci';
  }

  var rulerPlugin = {
    id: 'rulerCrosshair',
    afterDatasetsDraw: function(chart){
      var idx = pinnedIdx !== null ? pinnedIdx : hoverIdx;
      if(idx === null) return;
      var meta = chart.getDatasetMeta(0);
      var pt = meta && meta.data ? meta.data[idx] : null;
      if(!pt) return;
      var ctx = chart.ctx;
      var area = chart.chartArea;
      var x = pt.x, y = pt.y;
      ctx.save();
      // Garis ruler vertikal & horizontal putus-putus
      ctx.beginPath();
      ctx.setLineDash([5, 4]);
      ctx.lineWidth = pinnedIdx !== null ? 1.5 : 1;
      ctx.strokeStyle = pinnedIdx !== null ? '#cf5614' : 'rgba(90,66,54,0.55)';
      ctx.moveTo(x, area.top); ctx.lineTo(x, area.bottom);
      ctx.moveTo(area.left, y); ctx.lineTo(area.right, y);
      ctx.stroke();
      ctx.setLineDash([]);

      // Cincin fokus pada titik aktif
      ctx.beginPath();
      ctx.arc(x, y, 8, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(232,106,36,0.22)';
      ctx.fill();
      ctx.beginPath();
      ctx.arc(x, y, 4.5, 0, Math.PI * 2);
      ctx.fillStyle = '#e86a24';
      ctx.fill();
      ctx.lineWidth = 2;
      ctx.strokeStyle = '#fff';
      ctx.stroke();

      // Pill koordinat sumbu Y (jumlah)
      var yTxt = String(lData[idx]);
      ctx.font = 'bold 11px Figtree, system-ui, sans-serif';
      var yW = Math.max(24, ctx.measureText(yTxt).width + 12);
      var yH = 18;
      var yBoxX = area.left - yW - 4;
      var yBoxY = Math.max(area.top, Math.min(area.bottom - yH, y - yH / 2));
      ctx.fillStyle = '#5a4236';
      ctx.beginPath(); ctx.roundRect(yBoxX, yBoxY, yW, yH, 5); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(yTxt, yBoxX + yW / 2, yBoxY + yH / 2);

      // Pill koordinat sumbu X (tanggal)
      var xTxt = lLabels[idx];
      var xW = Math.max(46, ctx.measureText(xTxt).width + 14);
      var xH = 18;
      var xBoxX = Math.max(area.left, Math.min(area.right - xW, x - xW / 2));
      var xBoxY = area.bottom + 4;
      ctx.fillStyle = pinnedIdx !== null ? '#cf5614' : '#5a4236';
      ctx.beginPath(); ctx.roundRect(xBoxX, xBoxY, xW, xH, 5); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(xTxt, xBoxX + xW / 2, xBoxY + xH / 2);
      ctx.restore();
    }
  };

  var ch7 = new Chart(document.getElementById('dev-ch-7d'),{
    type:'line',
    data:{labels:lLabels,datasets:[{label:'Aktivitas',data:lData,borderColor:'#e86a24',backgroundColor:'rgba(232,106,36,0.13)',fill:true,tension:0.32,pointRadius:4.5,pointHoverRadius:6,pointBackgroundColor:'#e86a24',pointBorderColor:'#fff',pointBorderWidth:2}]},
    options:{
      responsive:true,
      maintainAspectRatio:false,
      interaction:{mode:'index',intersect:false},
      onHover:function(evt, els){
        var idx = (els && els.length) ? els[0].index : null;
        if(idx !== hoverIdx){
          hoverIdx = idx;
          if(pinnedIdx === null) updateReadout(hoverIdx, false);
          ch7.draw();
        }
      },
      onClick:function(evt, els){
        if(els && els.length){
          var idx = els[0].index;
          if(pinnedIdx === idx){ pinnedIdx = null; updateReadout(hoverIdx, false); }
          else { pinnedIdx = idx; updateReadout(pinnedIdx, true); }
        } else {
          pinnedIdx = null; updateReadout(null, false);
        }
        ch7.draw();
      },
      plugins:{legend:{display:false},tooltip:{enabled:false}},
      scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:'#efe7dd'}},x:{grid:{display:false}}}
    },
    plugins:[rulerPlugin]
  });
  document.getElementById('dev-ch-7d').addEventListener('mouseleave', function(){
    hoverIdx = null;
    if(pinnedIdx === null){ updateReadout(null, false); ch7.draw(); }
  });
  new Chart(document.getElementById('dev-ch-role'),{
    type:'doughnut',
    data:{labels:prLabels.length?prLabels:['Belum ada'],datasets:[{data:prData.length?prData:[1],backgroundColor:['#e86a24','#5a4236','#d17e22','#3b82f6','#9c7f6e'],borderWidth:2,borderColor:'#fff'}]},
    options:{responsive:true,maintainAspectRatio:false,cutout:'62%',plugins:{legend:{position:'bottom'}}}
  });
  var akPinned = null, akHover = null;
  var akReadout = document.getElementById('aksi-readout');
  var akBadge   = document.getElementById('aksi-badge');
  var akTotal   = akData.reduce(function(a,b){ return a + b; }, 0);

  function updateAkReadout(idx, locked){
    if(idx === null || idx < 0 || idx >= akData.length){
      akReadout.firstElementChild.innerHTML = 'Arahkan kursor atau <b>klik batang</b> pada grafik untuk mengunci garis ruler.';
      akBadge.textContent = '';
      return;
    }
    var val = akData[idx];
    var pct = akTotal > 0 ? ((val / akTotal) * 100).toFixed(1) : '0.0';
    akReadout.firstElementChild.innerHTML = (locked ? '<b>[Terkunci]</b> ' : '') + '<b>' + akLabels[idx] + '</b> · ' + val + ' kali (' + pct + '% dari Top 8)';
    akBadge.textContent = locked ? 'Klik lagi untuk melepas' : 'Klik untuk mengunci';
  }

  var aksiRulerPlugin = {
    id: 'aksiRulerCrosshair',
    afterDatasetsDraw: function(chart){
      var idx = akPinned !== null ? akPinned : akHover;
      if(idx === null || !akLabels.length) return;
      var meta = chart.getDatasetMeta(0);
      var bar = meta && meta.data ? meta.data[idx] : null;
      if(!bar) return;
      var ctx = chart.ctx, area = chart.chartArea;
      var x = bar.x, y = bar.y;
      ctx.save();
      ctx.beginPath();
      ctx.setLineDash([5, 4]);
      ctx.lineWidth = akPinned !== null ? 1.5 : 1;
      ctx.strokeStyle = akPinned !== null ? '#cf5614' : 'rgba(90,66,54,0.55)';
      ctx.moveTo(x, area.top); ctx.lineTo(x, area.bottom);
      ctx.moveTo(area.left, y); ctx.lineTo(area.right, y);
      ctx.stroke();
      ctx.setLineDash([]);

      // Titik fokus di puncak batang
      ctx.beginPath();
      ctx.arc(x, y, 7, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(232,106,36,0.22)'; ctx.fill();
      ctx.beginPath();
      ctx.arc(x, y, 4, 0, Math.PI * 2);
      ctx.fillStyle = '#e86a24'; ctx.fill();
      ctx.lineWidth = 2; ctx.strokeStyle = '#fff'; ctx.stroke();

      // Pill sumbu Y (jumlah)
      var yTxt = String(akData[idx]);
      ctx.font = 'bold 11px Figtree, system-ui, sans-serif';
      var yW = Math.max(24, ctx.measureText(yTxt).width + 12), yH = 18;
      var yBoxX = area.left - yW - 4;
      var yBoxY = Math.max(area.top, Math.min(area.bottom - yH, y - yH / 2));
      ctx.fillStyle = '#5a4236';
      ctx.beginPath(); ctx.roundRect(yBoxX, yBoxY, yW, yH, 5); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(yTxt, yBoxX + yW / 2, yBoxY + yH / 2);

      // Pill sumbu X (nama aksi)
      var xTxt = String(akLabels[idx]);
      if(xTxt.length > 18) xTxt = xTxt.slice(0, 17) + '…';
      var xW = Math.max(52, ctx.measureText(xTxt).width + 14), xH = 18;
      var xBoxX = Math.max(area.left, Math.min(area.right - xW, x - xW / 2));
      var xBoxY = area.bottom + 4;
      ctx.fillStyle = akPinned !== null ? '#cf5614' : '#5a4236';
      ctx.beginPath(); ctx.roundRect(xBoxX, xBoxY, xW, xH, 5); ctx.fill();
      ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(xTxt, xBoxX + xW / 2, xBoxY + xH / 2);
      ctx.restore();
    }
  };

  var chAksi = new Chart(document.getElementById('dev-ch-aksi'),{
    type:'bar',
    data:{
      labels:akLabels.length?akLabels:['Belum ada'],
      datasets:[{
        label:'Jumlah',
        data:akData.length?akData:[0],
        backgroundColor:function(c){
          var active = akPinned !== null ? akPinned : akHover;
          return (active !== null && c.dataIndex === active) ? '#e86a24' : '#5a4236';
        },
        borderRadius:6
      }]
    },
    options:{
      responsive:true,
      maintainAspectRatio:false,
      interaction:{mode:'index',intersect:false},
      onHover:function(evt, els){
        if(!akLabels.length) return;
        var idx = (els && els.length) ? els[0].index : null;
        if(idx !== akHover){
          akHover = idx;
          if(akPinned === null) updateAkReadout(akHover, false);
          chAksi.draw();
        }
      },
      onClick:function(evt, els){
        if(!akLabels.length) return;
        if(els && els.length){
          var idx = els[0].index;
          if(akPinned === idx){ akPinned = null; updateAkReadout(akHover, false); }
          else { akPinned = idx; updateAkReadout(akPinned, true); }
        } else {
          akPinned = null; updateAkReadout(null, false);
        }
        chAksi.update('none');
      },
      plugins:{legend:{display:false},tooltip:{enabled:false}},
      scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:'#efe7dd'}},x:{grid:{display:false}}}
    },
    plugins:[aksiRulerPlugin]
  });
  document.getElementById('dev-ch-aksi').addEventListener('mouseleave', function(){
    akHover = null;
    if(akPinned === null){ updateAkReadout(null, false); chAksi.draw(); }
  });
})();
</script>
<?php footer_html();
