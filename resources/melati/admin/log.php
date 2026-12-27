<?php
require __DIR__ . '/../inc/layout.php';
require_once __DIR__ . '/../inc/export_helper.php';
$uLog = require_role('admin', 'developer');
$isDevLog = ($uLog['role'] === 'developer');
$restrictedActions = ['WAF Blokir', 'Rate Limit', 'SQL Viewer', 'DB Viewer', 'Blokir IP', 'Buka Blokir IP', 'Kebijakan Keamanan', 'Backup DB', 'Optimasi DB', 'Cek Integritas DB', 'Bersihkan Log', 'Ekspor Keamanan CSV', 'Ekspor Keamanan XLSX'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'bersihkan') {
        if (!$isDevLog) {
            flash('Hanya Tim Developer yang dapat menghapus log aktivitas (immutable audit trail).', 'err');
            ms_redirect('admin/log.php');
        }
        $batas = date('Y-m-d H:i:s', strtotime('-30 day'));
        $st = db()->prepare('DELETE FROM log_aktivitas WHERE waktu < ?');
        $st->execute([$batas]);
        $n = $st->rowCount();
        log_aktivitas('Bersihkan Log', "Menghapus $n entri log lebih dari 30 hari.");
        flash("$n log lama (> 30 hari) dibersihkan.");
    } elseif ($a === 'baca_pesan') {
        $idp = (int)($_POST['id_pesan'] ?? 0);
        if ($idp) run('UPDATE pesan_kontak SET dibaca=1 WHERE id_pesan=?', [$idp]);
        else run('UPDATE pesan_kontak SET dibaca=1');
        flash('Pesan kontak ditandai sudah dibaca.');
    } elseif ($a === 'hapus_pesan') {
        run('DELETE FROM pesan_kontak WHERE id_pesan=?', [(int)($_POST['id_pesan'] ?? 0)]);
        flash('Pesan kontak dihapus.');
    }
    ms_redirect('admin/log.php');
}

$pesanKontak = fetch_all('SELECT * FROM pesan_kontak ORDER BY dibaca ASC, id_pesan DESC LIMIT 20');
$pesanBaru = (int)fetch_one('SELECT COUNT(*) n FROM pesan_kontak WHERE dibaca=0')['n'];

$peran = trim($_GET['peran'] ?? '');
$q     = trim($_GET['q'] ?? '');
$tgl   = trim($_GET['tgl'] ?? '');

$where = []; $args = [];
if (!$isDevLog) {
    $ph = implode(',', array_fill(0, count($restrictedActions), '?'));
    $where[] = "aksi NOT IN ($ph)";
    $args = array_merge($args, $restrictedActions);
}
if ($peran !== '') { $where[] = 'peran = ?'; $args[] = $peran; }
if ($tgl !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) { $where[] = 'date(waktu) = ?'; $args[] = $tgl; }
if ($q !== '') { $where[] = '(aksi LIKE ? OR deskripsi LIKE ? OR username LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; $args[] = "%$q%"; }
$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$exp = $_GET['export'] ?? '';
if ($exp === 'csv' || $exp === 'xlsx') {
    $pesanAll = fetch_all('SELECT * FROM pesan_kontak ORDER BY id_pesan DESC');
    $pesanRows = [['ID', 'Waktu', 'Nama', 'Kontak', 'Subjek', 'Pesan', 'Status']];
    foreach ($pesanAll as $p) {
        $pesanRows[] = [(int)$p['id_pesan'], $p['waktu'], $p['nama'], $p['kontak'], $p['subjek'], $p['pesan'], $p['dibaca'] ? 'Dibaca' : 'Baru'];
    }
    if (!$isDevLog) {
        if ($exp === 'csv') {
            log_aktivitas('Ekspor CSV', 'Mengekspor pesan masuk kontak ke CSV.');
            export_csv('pesan_masuk_' . date('Ymd_His') . '.csv', $pesanRows);
        } else {
            log_aktivitas('Ekspor XLSX', 'Mengekspor pesan masuk kontak ke XLSX.');
            export_xlsx('pesan_masuk_' . date('Ymd_His') . '.xlsx', ['Pesan Masuk' => $pesanRows]);
        }
    }
    $all = fetch_all("SELECT * FROM log_aktivitas $sqlWhere ORDER BY id_log DESC", $args);
    $logRows = [['ID', 'Waktu', 'Peran', 'Username', 'Aksi', 'Deskripsi', 'IP']];
    foreach ($all as $r) {
        $logRows[] = [(int)$r['id_log'], $r['waktu'], $r['peran'], $r['username'], $r['aksi'], $r['deskripsi'], $r['ip']];
    }
    if ($exp === 'csv') {
        log_aktivitas('Ekspor CSV', 'Mengekspor log aktivitas ke CSV.');
        export_csv('log_aktivitas_' . date('Ymd_His') . '.csv', $logRows);
    } else {
        log_aktivitas('Ekspor XLSX', 'Mengekspor log aktivitas & pesan masuk ke XLSX.');
        export_xlsx('log_aktivitas_' . date('Ymd_His') . '.xlsx', [
            'Log Aktivitas' => $logRows,
            'Pesan Masuk'   => $pesanRows,
        ]);
    }
}

$rows = fetch_all("SELECT * FROM log_aktivitas $sqlWhere ORDER BY id_log DESC LIMIT 300", $args);
$totAll   = (int)fetch_one('SELECT COUNT(*) n FROM log_aktivitas')['n'];
$totToday = (int)fetch_one('SELECT COUNT(*) n FROM log_aktivitas WHERE date(waktu)=?', [date('Y-m-d')])['n'];
$totAdm   = (int)fetch_one("SELECT COUNT(*) n FROM log_aktivitas WHERE peran='admin'")['n'];
$totCust  = (int)fetch_one("SELECT COUNT(*) n FROM log_aktivitas WHERE peran='customer'")['n'];

$csvQs  = http_build_query(array_filter(['peran' => $peran, 'q' => $q, 'tgl' => $tgl, 'export' => 'csv']));
$xlsxQs = http_build_query(array_filter(['peran' => $peran, 'q' => $q, 'tgl' => $tgl, 'export' => 'xlsx']));
$roleCls = ['admin' => 'blue', 'customer' => 'orange', 'pemilik' => 'green', 'developer' => 'gray', 'sistem' => 'gray'];
$tokoNmLog = setting('nama_toko', 'Melati Snack');
$pemilikNmLog = fetch_one('SELECT nama FROM pemilik LIMIT 1')['nama'] ?? 'Pemilik Usaha';

header_html($isDevLog ? 'Log Aktivitas Sistem' : 'Pesan Masuk'); ?>
<!-- ==================== TAMPILAN CETAK / PDF (A4 PUTIH POLOS) ==================== -->
<div class="print-only doc-pdf">
<table class="print-frame">
<thead><tr><td><div class="pf-space"></div></td></tr></thead>
<tfoot><tr><td><div class="pf-space"></div></td></tr></tfoot>
<tbody><tr><td>
  <div class="kop-laporan">
    <div class="kop-title"><?= e(strtoupper($tokoNmLog)) ?></div>
    <div class="kop-sub"><?= e(setting('alamat_gerai')) ?> | Telp/WA: <?= e(setting('wa_gerai')) ?></div>
    <div class="kop-doc"><?= $isDevLog ? 'LAPORAN LOG AKTIVITAS &amp; PESAN MASUK' : 'LAPORAN PESAN MASUK PELANGGAN' ?></div>
  </div>
  <table class="doc-meta-tbl">
    <tr>
      <td style="width:18%">Tanggal Cetak</td><td style="width:32%">: <?= e(date('d F Y, H:i')) ?> WIB</td>
      <td style="width:18%">Dicetak Oleh</td><td style="width:32%">: <?= e($uLog['nama']) ?> (<?= e(ucfirst($uLog['role'])) ?>)</td>
    </tr>
    <?php if ($isDevLog): ?>
    <tr>
      <td>Filter Peran</td><td>: <?= e($peran !== '' ? ucfirst($peran) : 'Semua Peran') ?></td>
      <td>Filter Tanggal</td><td>: <?= e($tgl !== '' ? date('d F Y', strtotime($tgl)) : 'Semua Tanggal') ?></td>
    </tr>
    <?php endif; ?>
  </table>

  <?php if ($isDevLog): ?>
  <h2>I. Rekapitulasi Log Aktivitas (<?= count($rows) ?> entri)</h2>
  <table class="doc-tbl">
    <tr><th style="width:5%" class="c">No</th><th style="width:16%">Waktu</th><th style="width:13%">Username</th><th style="width:10%">Peran</th><th style="width:14%">Aksi</th><th>Deskripsi</th><th style="width:11%">IP</th></tr>
    <?php if ($rows): foreach ($rows as $i => $r): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td><?= e(date('d/m/Y H:i', strtotime($r['waktu']))) ?></td>
      <td><?= e($r['username'] ?: '-') ?></td>
      <td><?= e(ucfirst($r['peran'])) ?></td>
      <td><?= e($r['aksi']) ?></td>
      <td><?= e($r['deskripsi']) ?></td>
      <td><?= e($r['ip'] ?: '-') ?></td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="7" class="c">Tidak ada data log aktivitas.</td></tr><?php endif; ?>
  </table>

  <h2>II. Daftar Pesan Masuk Kontak (<?= count($pesanKontak) ?> pesan)</h2>
  <?php else: ?>
  <h2>I. Daftar Pesan Masuk Kontak (<?= count($pesanKontak) ?> pesan)</h2>
  <?php endif; ?>
  <table class="doc-tbl">
    <tr><th style="width:5%" class="c">No</th><th style="width:16%">Waktu</th><th style="width:18%">Pengirim</th><th style="width:18%">Subjek</th><th>Pesan</th><th style="width:10%" class="c">Status</th></tr>
    <?php if ($pesanKontak): foreach ($pesanKontak as $i => $pk): ?>
    <tr>
      <td class="c"><?= $i + 1 ?></td>
      <td><?= e(date('d/m/Y H:i', strtotime($pk['waktu']))) ?></td>
      <td><?= e($pk['nama']) ?> (<?= e($pk['kontak']) ?>)</td>
      <td><?= e($pk['subjek']) ?></td>
      <td><?= e($pk['pesan']) ?></td>
      <td class="c"><?= $pk['dibaca'] ? 'Dibaca' : 'Baru' ?></td>
    </tr>
    <?php endforeach; else: ?><tr><td colspan="6" class="c">Tidak ada pesan masuk.</td></tr><?php endif; ?>
  </table>

  <div class="ttd-wrap" style="display:flex!important;justify-content:flex-end">
    <div class="ttd-box" style="min-width:220px">
      <div>Wonosobo, <?= e(date('d F Y')) ?></div>
      <div>Mengetahui, Pemilik <?= e($tokoNmLog) ?></div>
      <div class="ttd-space"></div>
      <b><?= e($pemilikNmLog) ?></b>
    </div>
  </div>
</td></tr></tbody>
</table>
</div>

<div class="noprint">
<div class="page-head">
  <div>
    <h1><?= $isDevLog ? 'Log aktivitas.' : 'Pesan masuk.' ?></h1>
    <p><?= $isDevLog ? 'Seluruh riwayat aktivitas pengguna, perubahan data, transaksi, pesan masuk, dan sistem tercatat di sini.' : 'Kelola pesan pelanggan dari formulir Hubungi Kami dan balas langsung lewat WhatsApp atau Email.' ?></p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn small sec" href="<?= url('admin/log.php?' . $csvQs) ?>">Ekspor CSV</a>
    <a class="btn small sec" href="<?= url('admin/log.php?' . $xlsxQs) ?>">Ekspor XLSX</a>
    <button type="button" class="btn small fire" onclick="print()">Ekspor PDF</button>
    <?php if ($isDevLog): ?>
    <form method="post" style="margin:0" onsubmit="return confirm('Hapus seluruh log yang berusia lebih dari 30 hari?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="bersihkan"><button class="btn small danger">Bersihkan &gt; 30 Hari</button></form>
    <?php endif; ?>
  </div>
</div>

<?php if ($isDevLog): ?>
<div class="stats">
  <div class="stat"><span>Total Log</span><b><?= $totAll ?></b></div>
  <div class="stat"><span>Hari Ini</span><b><?= $totToday ?></b></div>
  <div class="stat"><span>Aksi Admin</span><b><?= $totAdm ?></b></div>
  <div class="stat"><span>Aksi Pelanggan</span><b><?= $totCust ?></b></div>
</div>
<?php endif; ?>

<?php if ($pesanKontak): ?>
<div class="card" style="margin-bottom:18px" id="pesan-kontak">
  <div class="sec-head" style="margin-bottom:10px">
    <h2 style="margin:0">Pesan Masuk (Hubungi Kami)<?= $pesanBaru ? " <span class='nav-badge'>$pesanBaru</span>" : '' ?></h2>
    <?php if ($pesanBaru): ?>
    <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="baca_pesan"><button class="btn small sec">Tandai Semua Dibaca</button></form>
    <?php endif; ?>
  </div>
  <div class="tw" style="box-shadow:none"><table>
    <tr><th>Waktu</th><th>Pengirim</th><th>Subjek &amp; Pesan</th><th>Status</th><th class="r">Aksi</th></tr>
    <?php foreach ($pesanKontak as $pk): ?>
    <tr>
      <td style="white-space:nowrap;font-size:.8rem"><?= e(date('d M Y, H:i', strtotime($pk['waktu']))) ?></td>
      <td style="white-space:nowrap"><b><?= e($pk['nama']) ?></b><div class="muted" style="font-size:.76rem"><?= e($pk['kontak']) ?></div></td>
      <td style="font-size:.86rem"><b><?= e($pk['subjek']) ?></b><div class="muted" style="font-size:.82rem"><?= e($pk['pesan']) ?></div></td>
      <td><?= $pk['dibaca'] ? '<span class="tag gray">Dibaca</span>' : '<span class="tag orange">Baru</span>' ?></td>
      <td class="r"><div class="tbl-acts" style="flex-wrap:wrap;justify-content:flex-end">
        <?php
          $rawK = trim($pk['kontak'] ?? '');
          $emailOut = filter_var($rawK, FILTER_VALIDATE_EMAIL) ? $rawK : '';
          $digits = $emailOut ? '' : preg_replace('/[^0-9]/', '', $rawK);
          // Otomatis lengkapi WA & Email dari akun customer bila terdaftar
          if ($pk['nama'] || $digits !== '' || $emailOut !== '') {
              $matchC = fetch_one('SELECT no_hp, email FROM customer WHERE LOWER(nama)=LOWER(?) OR (?<>"" AND no_hp=?) OR (?<>"" AND LOWER(email)=LOWER(?)) LIMIT 1',
                  [$pk['nama'], $rawK, $rawK, $emailOut, $emailOut]);
              if ($matchC) {
                  if (!$digits && !empty($matchC['no_hp'])) $digits = preg_replace('/[^0-9]/', '', $matchC['no_hp']);
                  if (!$emailOut && !empty($matchC['email'])) $emailOut = $matchC['email'];
              }
          }
          if ($digits !== '' && str_starts_with($digits, '0')) $digits = '62' . substr($digits, 1);
          $tokoNm = setting('nama_toko', 'Melati Snack');
          $replyTxt = "Halo {$pk['nama']},\n\nTerima kasih telah menghubungi {$tokoNm} terkait \"{$pk['subjek']}\".\n\n";
          if ($digits !== '' && strlen($digits) >= 10):
        ?>
          <a class="btn small fire" target="_blank" rel="noopener" href="https://wa.me/<?= e($digits) ?>?text=<?= rawurlencode($replyTxt) ?>">Balas WA</a>
        <?php endif; if ($emailOut !== ''): ?>
          <a class="btn small sec" href="mailto:<?= e($emailOut) ?>?subject=<?= rawurlencode('Re: ' . $pk['subjek']) ?>&amp;body=<?= rawurlencode($replyTxt) ?>">Balas Email</a>
        <?php endif; ?>
        <?php if (!$pk['dibaca']): ?><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="baca_pesan"><input type="hidden" name="id_pesan" value="<?= (int)$pk['id_pesan'] ?>"><button class="btn small sec">Dibaca</button></form><?php endif; ?>
        <form method="post" style="margin:0" onsubmit="return confirm('Hapus pesan ini?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_pesan"><input type="hidden" name="id_pesan" value="<?= (int)$pk['id_pesan'] ?>"><button class="btn small danger">Hapus</button></form>
      </div></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php endif; ?>

<?php if (!$isDevLog && !$pesanKontak): ?>
<div class="card empty-state" style="padding:36px 16px">
  <h3>Belum ada pesan masuk</h3>
  <p class="muted">Pesan yang dikirim pelanggan lewat halaman Kontak akan muncul di sini.</p>
</div>
<?php endif; ?>

<?php if ($isDevLog): ?>
<div class="card" style="margin-bottom:16px">
  <form method="get" class="row">
    <div><label style="margin-top:0">Cari Aktivitas</label><input name="q" value="<?= e($q) ?>" placeholder="aksi, deskripsi, atau username..."></div>
    <div style="max-width:190px"><label style="margin-top:0">Tanggal</label><input type="date" name="tgl" value="<?= e($tgl) ?>"></div>
    <div style="max-width:180px"><label style="margin-top:0">Peran</label>
      <select name="peran">
        <option value="">Semua Peran</option>
        <?php foreach (['admin', 'customer', 'pemilik', 'developer', 'sistem'] as $pr): ?>
          <option value="<?= $pr ?>" <?= $peran === $pr ? 'selected' : '' ?>><?= ucfirst($pr) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div style="flex:0"><button class="btn fire">Filter</button></div>
    <?php if ($q || $tgl || $peran): ?><div style="flex:0"><a class="btn sec" href="<?= url('admin/log.php') ?>">Reset</a></div><?php endif; ?>
  </form>
</div>

<div class="tw">
  <table>
    <tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Deskripsi</th><th>IP</th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td style="white-space:nowrap;font-size:.82rem"><?= e(date('d M Y, H:i:s', strtotime($r['waktu']))) ?></td>
      <td style="white-space:nowrap"><b><?= e($r['username'] ?: '-') ?></b><br><span class="tag <?= $roleCls[$r['peran']] ?? 'gray' ?>"><?= e($r['peran']) ?></span></td>
      <td><span class="tag gray"><?= e($r['aksi']) ?></span></td>
      <td style="font-size:.88rem"><?= e($r['deskripsi']) ?></td>
      <td class="muted" style="font-size:.78rem;white-space:nowrap"><?= e($r['ip'] ?: '-') ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:28px">Belum ada log aktivitas yang sesuai filter.</td></tr><?php endif; ?>
  </table>
</div>
<?php if (count($rows) === 300): ?><p class="muted" style="font-size:.8rem;margin-top:8px">Menampilkan 300 entri terbaru. Gunakan filter atau ekspor CSV / XLSX untuk melihat lebih banyak.</p><?php endif; ?>
<?php endif; ?>
</div>
<?php footer_html();
