<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer');
$uid = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    $idn = (int)($_POST['id'] ?? 0);
    if ($a === 'baca_semua') {
        run('UPDATE notifikasi SET dibaca=1 WHERE id_pengguna=?', [$uid]);
        flash('Semua notifikasi ditandai sudah dibaca.');
    } elseif ($a === 'baca' && $idn) {
        run('UPDATE notifikasi SET dibaca=1 WHERE id_notifikasi=? AND id_pengguna=?', [$idn, $uid]);
    } elseif ($a === 'hapus' && $idn) {
        run('DELETE FROM notifikasi WHERE id_notifikasi=? AND id_pengguna=?', [$idn, $uid]);
        flash('Notifikasi dihapus.');
    } elseif ($a === 'hapus_baca') {
        run('DELETE FROM notifikasi WHERE id_pengguna=? AND dibaca=1', [$uid]);
        flash('Notifikasi yang sudah dibaca dibersihkan.');
    }
    ms_redirect('notifikasi.php' . (isset($_GET['f']) ? '?f=' . urlencode($_GET['f']) : ''));
}

$filter = $_GET['f'] ?? 'semua';
$where = 'id_pengguna=?';
$args = [$uid];
if ($filter === 'baru') { $where .= ' AND dibaca=0'; }
elseif ($filter === 'pesanan') { $where .= " AND jenis='pesanan'"; }
elseif ($filter === 'sistem') { $where .= " AND jenis='sistem'"; }

$rows = fetch_all("SELECT * FROM notifikasi WHERE $where ORDER BY dibaca ASC, id_notifikasi DESC", $args);
$jmlSemua = (int)fetch_one('SELECT COUNT(*) n FROM notifikasi WHERE id_pengguna=?', [$uid])['n'];
$jmlBaru  = Notifikasi::belumDibaca($uid);
$jmlBaca  = max(0, $jmlSemua - $jmlBaru);

header_html('Notifikasi'); ?>
<div class="page-head">
  <div>
    <h1>Notifikasi.</h1>
    <p><?= $jmlBaru > 0 ? "Anda memiliki <b>$jmlBaru</b> pemberitahuan baru yang belum dibaca." : 'Semua pemberitahuan sudah dibaca.' ?></p>
  </div>
  <div class="notif-actions">
    <?php if ($jmlBaru > 0): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="baca_semua"><button class="btn small fire"><?= icon('check', 14) ?> Tandai Semua Dibaca</button></form>
    <?php endif; ?>
    <?php if ($jmlBaca > 0): ?>
    <form method="post" onsubmit="return confirm('Hapus semua notifikasi yang sudah dibaca?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_baca"><button class="btn small sec">Bersihkan</button></form>
    <?php endif; ?>
  </div>
</div>

<div class="notif-tabs">
  <a href="?f=semua" class="<?= $filter === 'semua' ? 'on' : '' ?>">Semua <span><?= $jmlSemua ?></span></a>
  <a href="?f=baru" class="<?= $filter === 'baru' ? 'on' : '' ?>">Belum Dibaca <span><?= $jmlBaru ?></span></a>
  <a href="?f=pesanan" class="<?= $filter === 'pesanan' ? 'on' : '' ?>">Pesanan</a>
  <a href="?f=sistem" class="<?= $filter === 'sistem' ? 'on' : '' ?>">Sistem</a>
</div>

<?php if ($rows): ?>
<div class="notif-list">
  <?php foreach ($rows as $r):
    $isUnread = !(int)$r['dibaca'];
    $icoName = ($r['jenis'] ?? 'pesanan') === 'pesanan' ? 'receipt' : 'bell';
    $hasOrder = preg_match('/#(\d+)/', $r['judul'], $m);
    $orderId = $hasOrder ? (int)$m[1] : 0;
  ?>
  <article class="notif-item <?= $isUnread ? 'unread' : '' ?>">
    <div class="notif-ico <?= $isUnread ? 'on' : '' ?>"><?= icon($icoName, 19) ?></div>
    <div class="notif-body">
      <div class="notif-top">
        <div class="notif-title">
          <?php if ($isUnread): ?><span class="n-dot" aria-label="Belum dibaca"></span><?php endif; ?>
          <b><?= e($r['judul']) ?></b>
          <span class="tag <?= ($r['jenis'] ?? 'pesanan') === 'pesanan' ? 'orange' : 'gray' ?>"><?= e(ucfirst($r['jenis'] ?? 'pesanan')) ?></span>
        </div>
        <time><?= e(date('d M Y, H:i', strtotime($r['waktu_kirim']))) ?></time>
      </div>
      <p><?= e($r['isi']) ?></p>
      <div class="notif-foot">
        <?php if ($orderId): ?><a class="n-link" href="<?= url('orders.php') ?>">Lihat Pesanan #<?= $orderId ?> <?= icon('arrow-right', 13) ?></a><?php endif; ?>
        <?php if ($isUnread): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="baca"><input type="hidden" name="id" value="<?= $r['id_notifikasi'] ?>"><button class="n-btn" type="submit">Tandai dibaca</button></form>
        <?php endif; ?>
        <form method="post" class="n-del"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $r['id_notifikasi'] ?>"><button class="n-btn danger" type="submit" aria-label="Hapus notifikasi"><?= icon('x', 14) ?></button></form>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card empty-state">
  <div class="notif-empty-ico"><?= icon('bell', 26) ?></div>
  <h3><?= $filter === 'baru' ? 'Tidak ada notifikasi baru' : 'Belum ada notifikasi' ?></h3>
  <p class="muted">Pembaruan status pesanan, verifikasi pembayaran, dan info sistem akan muncul di sini.</p>
  <a class="btn small fire" href="<?= url('katalog.php') ?>">Belanja Sekarang</a>
</div>
<?php endif; footer_html();
