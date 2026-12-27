<?php
require __DIR__ . '/../inc/layout.php';
require_once __DIR__ . '/../inc/export_helper.php';
$u = require_role('developer');

$availDrivers = PDO::getAvailableDrivers();

// --- Koneksi Eksternal (opsional, disimpan hanya di sesi) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'connect_ext') {
        $drv = $_POST['driver'] ?? 'mysql';
        $host = trim($_POST['host'] ?? '127.0.0.1');
        $port = trim($_POST['port'] ?? ($drv === 'pgsql' ? '5432' : '3306'));
        $dbname = trim($_POST['dbname'] ?? '');
        $user = trim($_POST['dbuser'] ?? '');
        $pass = $_POST['dbpass'] ?? '';
        $sqlitePath = trim($_POST['sqlite_path'] ?? '');
        try {
            if (!in_array($drv, $availDrivers, true)) throw new RuntimeException("Driver PDO '$drv' tidak aktif di server ini.");
            if ($drv === 'sqlite') {
                if ($sqlitePath === '' || !file_exists($sqlitePath)) throw new RuntimeException('File SQLite tidak ditemukan.');
                $test = new PDO('sqlite:' . $sqlitePath);
                $_SESSION['dev_ext_db'] = ['driver' => 'sqlite', 'path' => $sqlitePath, 'label' => basename($sqlitePath)];
            } elseif ($drv === 'mysql') {
                $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
                $test = new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 4, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $_SESSION['dev_ext_db'] = ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'dbname' => $dbname, 'user' => $user, 'pass' => $pass, 'label' => "MySQL: $dbname@$host"];
            } elseif ($drv === 'pgsql') {
                $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
                $test = new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 4, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                $_SESSION['dev_ext_db'] = ['driver' => 'pgsql', 'host' => $host, 'port' => $port, 'dbname' => $dbname, 'user' => $user, 'pass' => $pass, 'label' => "PostgreSQL: $dbname@$host"];
            } else {
                throw new RuntimeException('Driver belum didukung.');
            }
            log_aktivitas('DB Viewer', 'Terhubung ke database eksternal: ' . $_SESSION['dev_ext_db']['label']);
            flash('Berhasil terhubung ke database eksternal: ' . $_SESSION['dev_ext_db']['label']);
        } catch (Throwable $ex) {
            flash('Gagal terhubung: ' . $ex->getMessage(), 'err');
        }
        ms_redirect('dev/database.php?mode=ext');
    } elseif ($a === 'disconnect_ext') {
        unset($_SESSION['dev_ext_db']);
        flash('Koneksi database eksternal diputuskan.');
        ms_redirect('dev/database.php?mode=local');
    }
}

$mode = ($_GET['mode'] ?? 'local') === 'ext' && !empty($_SESSION['dev_ext_db']) ? 'ext' : 'local';
$extCfg = $_SESSION['dev_ext_db'] ?? null;

$connError = '';
$targetDriver = db_driver();
$targetLabel = $targetDriver === 'mysql' ? ('MySQL · ' . (fetch_one('SELECT DATABASE() d')['d'] ?? 'melatisnack')) : 'SQLite · database.sqlite';
$pdo = db();

if ($mode === 'ext' && $extCfg) {
    try {
        $targetDriver = $extCfg['driver'];
        $targetLabel = $extCfg['label'];
        if ($targetDriver === 'sqlite') {
            $pdo = new PDO('sqlite:' . $extCfg['path']);
        } elseif ($targetDriver === 'mysql') {
            $pdo = new PDO("mysql:host={$extCfg['host']};port={$extCfg['port']};dbname={$extCfg['dbname']};charset=utf8mb4", $extCfg['user'], $extCfg['pass'], [PDO::ATTR_TIMEOUT => 4]);
        } elseif ($targetDriver === 'pgsql') {
            $pdo = new PDO("pgsql:host={$extCfg['host']};port={$extCfg['port']};dbname={$extCfg['dbname']}", $extCfg['user'], $extCfg['pass'], [PDO::ATTR_TIMEOUT => 4]);
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    } catch (Throwable $ex) {
        $connError = 'Koneksi eksternal gagal: ' . $ex->getMessage();
        $mode = 'local';
        $targetDriver = 'sqlite';
        $targetLabel = 'SQLite · melatisnack.sqlite';
        $pdo = db();
    }
}

function q_ident(string $name, string $driver): string {
    return $driver === 'mysql' ? '`' . str_replace('`', '``', $name) . '`' : '"' . str_replace('"', '""', $name) . '"';
}

// --- Ambil daftar tabel ---
$tables = [];
try {
    if ($targetDriver === 'sqlite') {
        $rawT = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    } elseif ($targetDriver === 'mysql') {
        $rawT = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $rawT = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema='public' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    }
    foreach ($rawT as $tn) {
        $cnt = 0;
        try { $cnt = (int)$pdo->query('SELECT COUNT(*) FROM ' . q_ident((string)$tn, $targetDriver))->fetchColumn(); } catch (Throwable $e) {}
        $tables[] = ['name' => (string)$tn, 'rows' => $cnt];
    }
} catch (Throwable $ex) {
    $connError = $ex->getMessage();
}

$tableNames = array_column($tables, 'name');
$selTable = $_GET['tbl'] ?? '';
if ($selTable !== '' && !in_array($selTable, $tableNames, true)) $selTable = '';
if ($selTable === '' && $tableNames && empty($_GET['sql'])) $selTable = $tableNames[0];

// --- Eksekusi SQL Console (Hanya Baca / Read-Only demi keamanan) ---
$sqlInput = trim($_GET['sql'] ?? '');
$sqlRows = []; $sqlCols = []; $sqlErr = ''; $sqlRan = false;
if ($sqlInput !== '') {
    $sqlRan = true;
    $firstWord = strtoupper(strtok($sqlInput, " \t\r\n;(") ?: '');
    $allowed = ['SELECT', 'PRAGMA', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH'];
    if (!in_array($firstWord, $allowed, true)) {
        $sqlErr = "Demi keamanan, SQL Console hanya mengizinkan kueri baca: " . implode(', ', $allowed) . '.';
    } else {
        try {
            $st = $pdo->query($sqlInput);
            $sqlRows = $st ? $st->fetchAll() : [];
            if ($sqlRows) $sqlCols = array_keys($sqlRows[0]);
            log_aktivitas('SQL Viewer', "Menjalankan kueri baca di $targetLabel: " . mb_substr($sqlInput, 0, 120));
        } catch (Throwable $ex) {
            $sqlErr = $ex->getMessage();
        }
    }
}

// --- Data & Struktur Tabel Terpilih ---
$schema = []; $rows = []; $cols = []; $totalRows = 0;
$page = max(1, (int)($_GET['p'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;
if ($selTable !== '' && !$sqlRan) {
    $qi = q_ident($selTable, $targetDriver);
    try {
        if ($targetDriver === 'sqlite') {
            $schema = $pdo->query("PRAGMA table_info($qi)")->fetchAll();
        } elseif ($targetDriver === 'mysql') {
            $schema = $pdo->query("DESCRIBE $qi")->fetchAll();
        } else {
            $stS = $pdo->prepare("SELECT column_name AS name, data_type AS type, is_nullable, column_default FROM information_schema.columns WHERE table_schema='public' AND table_name=? ORDER BY ordinal_position");
            $stS->execute([$selTable]);
            $schema = $stS->fetchAll();
        }
        $totalRows = (int)$pdo->query("SELECT COUNT(*) FROM $qi")->fetchColumn();
        $rows = $pdo->query("SELECT * FROM $qi LIMIT $perPage OFFSET $offset")->fetchAll();
        if ($rows) $cols = array_keys($rows[0]);
        elseif ($schema) $cols = array_map(fn($s) => $s['name'] ?? $s['Field'] ?? '', $schema);
    } catch (Throwable $ex) {
        $sqlErr = $ex->getMessage();
    }
}

// --- Ekspor CSV / XLSX untuk Tabel Terpilih atau Hasil Query ---
$exp = $_GET['export'] ?? '';
if (($exp === 'csv' || $exp === 'xlsx') && !$sqlErr) {
    if ($sqlRan) {
        $expName = 'query_result_' . date('Ymd_His');
        $expRows = $sqlCols ? [$sqlCols] : [['Info']];
        foreach ($sqlRows as $r) $expRows[] = array_map(fn($v) => $v === null ? '' : (string)$v, array_values($r));
        if (!$sqlCols) $expRows[] = ['Tidak ada hasil'];
    } elseif ($selTable !== '') {
        $expName = 'tabel_' . $selTable . '_' . date('Ymd_His');
        $allT = $pdo->query('SELECT * FROM ' . q_ident($selTable, $targetDriver))->fetchAll();
        $expCols = $allT ? array_keys($allT[0]) : $cols;
        $expRows = $expCols ? [$expCols] : [['Kosong']];
        foreach ($allT as $r) $expRows[] = array_map(fn($v) => $v === null ? '' : (string)$v, array_values($r));
    } else {
        $expName = 'database_export';
        $expRows = [['Info'], ['Pilih tabel atau jalankan query.']];
    }
    log_aktivitas('Ekspor DB ' . strtoupper($exp), "Mengekspor $expName dari $targetLabel.");
    if ($exp === 'csv') export_csv($expName . '.csv', $expRows);
    export_xlsx($expName . '.xlsx', [$selTable ?: 'Hasil Query' => $expRows]);
}

$baseQs = array_filter(['mode' => $mode === 'ext' ? 'ext' : null, 'tbl' => $sqlRan ? null : $selTable, 'sql' => $sqlRan ? $sqlInput : null]);
$csvUrl  = url('dev/database.php?' . http_build_query($baseQs + ['export' => 'csv']));
$xlsxUrl = url('dev/database.php?' . http_build_query($baseQs + ['export' => 'xlsx']));
$totalPages = max(1, (int)ceil($totalRows / $perPage));

header_html('Database Viewer'); ?>
<div class="page-head">
  <div>
    <h1>Database viewer.</h1>
    <p>Aktif: <b><?= e($targetLabel) ?></b> · Driver tersedia: <code><?= e(implode(', ', $availDrivers)) ?></code></p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <?php if ($extCfg): ?>
      <a class="btn small <?= $mode === 'local' ? 'fire' : 'sec' ?>" href="<?= url('dev/database.php?mode=local') ?>">SQLite Aplikasi</a>
      <a class="btn small <?= $mode === 'ext' ? 'fire' : 'sec' ?>" href="<?= url('dev/database.php?mode=ext') ?>">DB Eksternal</a>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="disconnect_ext"><button class="btn small danger" type="submit">Putuskan Eksternal</button></form>
    <?php endif; ?>
    <a class="btn small sec" href="<?= e($csvUrl) ?>">Ekspor CSV</a>
    <a class="btn small sec" href="<?= e($xlsxUrl) ?>">Ekspor XLSX</a>
    <a class="btn small fire" href="<?= url('admin/backup.php') ?>"><?= $targetDriver === 'mysql' ? 'Backup MySQL (.sql)' : 'Backup SQLite' ?></a>
  </div>
</div>

<?php if ($connError): ?><div class="alert err"><?= e($connError) ?></div><?php endif; ?>

<div class="adm-prod-layout" style="grid-template-columns:250px 1fr;align-items:start">
  <aside class="card" style="padding:14px">
    <h3 style="margin:0 0 10px;font-size:.95rem">Daftar Tabel (<?= count($tables) ?>)</h3>
    <div style="display:flex;flex-direction:column;gap:4px">
      <?php foreach ($tables as $t): $on = (!$sqlRan && $selTable === $t['name']); ?>
        <a href="<?= url('dev/database.php?' . http_build_query(array_filter(['mode' => $mode === 'ext' ? 'ext' : null, 'tbl' => $t['name']]))) ?>"
           style="display:flex;justify-content:space-between;align-items:center;padding:7px 10px;border-radius:10px;font-size:.82rem;text-decoration:none;background:<?= $on ? 'var(--fire)' : 'transparent' ?>;color:<?= $on ? '#fff' : 'var(--ink)' ?>;font-weight:<?= $on ? '700' : '500' ?>">
          <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($t['name']) ?></span>
          <span style="font-size:.72rem;opacity:.85;margin-left:6px"><?= (int)$t['rows'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </aside>

  <section style="display:flex;flex-direction:column;gap:16px;min-width:0">
    <!-- SQL Console (Read-Only) -->
    <div class="card">
      <h2 style="margin:0 0 8px;font-size:1rem">SQL Console (Mode Baca / Read-Only)</h2>
      <form method="get" style="margin:0">
        <?php if ($mode === 'ext'): ?><input type="hidden" name="mode" value="ext"><?php endif; ?>
        <textarea name="sql" rows="2" placeholder="SELECT * FROM produk LIMIT 10" style="font-family:monospace;font-size:.85rem"><?= e($sqlInput) ?></textarea>
        <div style="display:flex;gap:8px;margin-top:8px;align-items:center;flex-wrap:wrap">
          <button class="btn small fire" type="submit">Jalankan Query</button>
          <?php if ($sqlRan): ?><a class="btn small sec" href="<?= url('dev/database.php' . ($mode === 'ext' ? '?mode=ext' : '')) ?>">Kembali ke Tabel</a><?php endif; ?>
          <span class="muted" style="font-size:.76rem">Mendukung: <code>SELECT</code>, <code>PRAGMA</code>, <code>SHOW</code>, <code>DESCRIBE</code>, <code>EXPLAIN</code>, <code>WITH</code>.</span>
        </div>
      </form>
    </div>

    <?php if ($sqlErr): ?>
      <div class="alert err"><?= e($sqlErr) ?></div>
    <?php elseif ($sqlRan): ?>
      <div class="card">
        <div class="sec-head" style="margin-bottom:10px">
          <h2 style="margin:0;font-size:1rem">Hasil Query (<?= count($sqlRows) ?> baris)</h2>
        </div>
        <div class="tw" style="box-shadow:none;overflow-x:auto">
          <table>
            <?php if ($sqlCols): ?>
            <tr><?php foreach ($sqlCols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr>
            <?php foreach ($sqlRows as $r): ?>
            <tr><?php foreach ($sqlCols as $c): $v = $r[$c] ?? null; ?><td style="font-size:.8rem;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $v === null ? '<span class="muted">NULL</span>' : e(mb_substr((string)$v, 0, 120)) ?></td><?php endforeach; ?></tr>
            <?php endforeach; else: ?><tr><td class="muted">Query selesai, 0 baris dikembalikan.</td></tr><?php endif; ?>
          </table>
        </div>
      </div>
    <?php elseif ($selTable !== ''): ?>
      <!-- Data Tabel -->
      <div class="card">
        <div class="sec-head" style="margin-bottom:10px">
          <h2 style="margin:0;font-size:1rem">Data Tabel: <code><?= e($selTable) ?></code></h2>
          <span class="muted" style="font-size:.8rem"><?= $totalRows ?> baris · Hal <?= $page ?>/<?= $totalPages ?></span>
        </div>
        <div class="tw" style="box-shadow:none;overflow-x:auto">
          <table>
            <?php if ($cols): ?>
            <tr><?php foreach ($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr>
            <?php foreach ($rows as $r): ?>
            <tr><?php foreach ($cols as $c): $v = $r[$c] ?? null; ?><td style="font-size:.8rem;max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e((string)($v ?? '')) ?>"><?= $v === null ? '<span class="muted">NULL</span>' : e(mb_substr((string)$v, 0, 90)) ?></td><?php endforeach; ?></tr>
            <?php endforeach; if (!$rows): ?><tr><td colspan="<?= count($cols) ?>" class="muted">Tabel masih kosong.</td></tr><?php endif; endif; ?>
          </table>
        </div>
        <?php if ($totalPages > 1): ?>
        <div style="display:flex;gap:6px;margin-top:12px;flex-wrap:wrap">
          <?php if ($page > 1): ?><a class="btn small sec" href="<?= url('dev/database.php?' . http_build_query(array_filter(['mode' => $mode === 'ext' ? 'ext' : null, 'tbl' => $selTable, 'p' => $page - 1]))) ?>">Sebelumnya</a><?php endif; ?>
          <?php if ($page < $totalPages): ?><a class="btn small sec" href="<?= url('dev/database.php?' . http_build_query(array_filter(['mode' => $mode === 'ext' ? 'ext' : null, 'tbl' => $selTable, 'p' => $page + 1]))) ?>">Berikutnya</a><?php endif; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Struktur Tabel -->
      <div class="card">
        <h2 style="margin:0 0 10px;font-size:1rem">Struktur Tabel: <code><?= e($selTable) ?></code></h2>
        <div class="tw" style="box-shadow:none;overflow-x:auto">
          <table>
            <?php if ($targetDriver === 'sqlite'): ?>
              <tr><th>Kolom</th><th>Tipe</th><th class="c">PK</th><th class="c">Not Null</th><th>Default</th></tr>
              <?php foreach ($schema as $s): ?>
              <tr><td><code><b><?= e($s['name']) ?></b></code></td><td><?= e($s['type'] ?: '-') ?></td><td class="c"><?= $s['pk'] ? 'Ya' : '-' ?></td><td class="c"><?= $s['notnull'] ? 'Ya' : '-' ?></td><td class="muted"><?= e($s['dflt_value'] ?? 'NULL') ?></td></tr>
              <?php endforeach; ?>
            <?php elseif ($targetDriver === 'mysql'): ?>
              <tr><th>Kolom</th><th>Tipe</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>
              <?php foreach ($schema as $s): ?>
              <tr><td><code><b><?= e($s['Field']) ?></b></code></td><td><?= e($s['Type']) ?></td><td><?= e($s['Null']) ?></td><td><?= e($s['Key']) ?></td><td class="muted"><?= e($s['Default'] ?? 'NULL') ?></td><td class="muted"><?= e($s['Extra']) ?></td></tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr><th>Kolom</th><th>Tipe</th><th>Nullable</th><th>Default</th></tr>
              <?php foreach ($schema as $s): ?>
              <tr><td><code><b><?= e($s['name']) ?></b></code></td><td><?= e($s['type']) ?></td><td><?= e($s['is_nullable']) ?></td><td class="muted"><?= e($s['column_default'] ?? 'NULL') ?></td></tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <!-- Konektor Database Eksternal (MySQL / MariaDB / PostgreSQL / SQLite lain) -->
    <div class="card">
      <h2 style="margin:0 0 6px;font-size:1rem">Hubungkan Database Lain (MySQL / MariaDB / PostgreSQL / SQLite)</h2>
      <p class="muted" style="font-size:.82rem;margin:0 0 12px">Kredensial hanya disimpan sementara di sesi browser Anda (tidak ditulis ke disk/database). Driver aktif di PHP server: <b><?= e(implode(', ', $availDrivers)) ?></b>.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="connect_ext">
        <div class="row">
          <div style="max-width:170px"><label style="margin-top:0">Driver</label>
            <select name="driver" id="ext-drv" onchange="toggleExtFields()">
              <?php foreach ($availDrivers as $dv): ?><option value="<?= e($dv) ?>"><?= e(strtoupper($dv)) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div id="ext-sqlite-wrap" style="display:none"><label style="margin-top:0">Path File SQLite</label><input name="sqlite_path" placeholder="D:\data\lain.sqlite"></div>
          <div class="ext-net"><label style="margin-top:0">Host</label><input name="host" value="127.0.0.1"></div>
          <div class="ext-net" style="max-width:110px"><label style="margin-top:0">Port</label><input name="port" value="3306"></div>
          <div class="ext-net"><label style="margin-top:0">Nama Database</label><input name="dbname" placeholder="nama_db"></div>
        </div>
        <div class="row ext-net" style="margin-top:8px">
          <div><label style="margin-top:0">Username</label><input name="dbuser" placeholder="root"></div>
          <div><label style="margin-top:0">Password</label><input type="password" name="dbpass" placeholder="(opsional)"></div>
          <div style="flex:0;align-self:flex-end"><button class="btn small fire" type="submit">Hubungkan</button></div>
        </div>
        <div id="ext-sqlite-btn" style="display:none;margin-top:10px"><button class="btn small fire" type="submit">Buka SQLite</button></div>
      </form>
    </div>
  </section>
</div>

<script>
function toggleExtFields(){
  var drv=document.getElementById('ext-drv').value;
  var isSq = drv==='sqlite';
  document.getElementById('ext-sqlite-wrap').style.display = isSq ? 'block' : 'none';
  document.getElementById('ext-sqlite-btn').style.display = isSq ? 'block' : 'none';
  document.querySelectorAll('.ext-net').forEach(function(el){ el.style.display = isSq ? 'none' : ''; });
}
toggleExtFields();
</script>
<?php footer_html();
