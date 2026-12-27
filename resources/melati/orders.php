<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer');
$uid = (int)$u['id'];
$filter = trim($_GET['status'] ?? '');

$rows = fetch_all(
    'SELECT * FROM pesanan WHERE id_pengguna=?' . ($filter !== '' ? ' AND status=?' : '') . ' ORDER BY id_pesanan DESC',
    $filter !== '' ? [$uid, $filter] : [$uid]
);

$phaseMap = [
    'Menunggu Pembayaran' => 1,
    'Menunggu Verifikasi' => 2,
    'Dibayar'             => 2,
    'Diproses'            => 3,
    'Dikemas'             => 4,
    'Siap Diambil'        => 5,
    'Dikirim'             => 5,
    'Selesai'             => 6,
];

header_html('Pesanan Saya'); ?>
<div class="page-head">
  <div><h1>Pesanan saya.</h1><p>Klik pesanan mana pun untuk melihat pelacakan fase secara lengkap.</p></div>
  <a class="btn small fire" href="<?= url('katalog.php') ?>">Belanja Lagi</a>
</div>

<div class="notif-tabs">
  <a href="<?= url('orders.php') ?>" class="<?= $filter === '' ? 'on' : '' ?>">Semua</a>
  <?php foreach (Pesanan::STATUS as $st): ?>
    <a href="<?= url('orders.php?status=' . urlencode($st)) ?>" class="<?= $filter === $st ? 'on' : '' ?>"><?= e($st) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($rows): ?>
<div class="ord-list">
  <?php foreach ($rows as $r):
    $id = (int)$r['id_pesanan'];
    $st = $r['status'];
    $step = $phaseMap[$st] ?? 0;
    $pct = $step > 0 ? round(($step - 1) / 5 * 100) : 0;
    $det = Pesanan::getDetail($id);
    $first = $det[0]['nm_produk'] ?? 'Pesanan';
    $extraCnt = max(0, count($det) - 1);
    $trackUrl = url("pesanan.php?id=$id");
  ?>
  <article class="ord-card" onclick="if(!event.target.closest('a,button'))location.href='<?= e($trackUrl) ?>'">
    <div class="ord-head">
      <div>
        <a class="ord-id" href="<?= e($trackUrl) ?>">Pesanan #<?= $id ?></a>
        <div class="muted" style="font-size:.78rem"><?= e(date('d M Y, H:i', strtotime($r['tgl_pesanan']))) ?> · <span class="tag <?= ($r['metode_ambil'] ?? 'pickup') === 'delivery' ? 'blue' : 'gray' ?>"><?= ($r['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Ambil di Tempat' ?></span> · <?= e($r['waktu_ambil']) ?></div>
      </div>
      <?= badge_status($st) ?>
    </div>

    <div class="ord-item-line">
      <b><?= e($first) ?></b><?= $extraCnt ? " <span class='muted'>+ $extraCnt item lainnya</span>" : '' ?>
    </div>

    <?php if ($st !== 'Dibatalkan'): ?>
    <div class="mini-track" aria-label="Progres pesanan">
      <div class="mt-bar"><i style="width:<?= $pct ?>%"></i></div>
      <div class="mt-labels">
        <span class="<?= $step >= 1 ? 'done' : '' ?>">Dibuat</span>
        <span class="<?= $step >= 2 ? 'done' : '' ?>">Bayar</span>
        <span class="<?= $step >= 3 ? 'done' : '' ?>">Diproses</span>
        <span class="<?= $step >= 4 ? 'done' : '' ?>">Dikemas</span>
        <span class="<?= $step >= 5 ? 'done' : '' ?>"><?= ($r['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Dikirim' : 'Siap' ?></span>
        <span class="<?= $step >= 6 ? 'done' : '' ?>">Selesai</span>
      </div>
    </div>
    <?php else: ?>
    <div class="ord-cancel-note">Pesanan ini telah dibatalkan.</div>
    <?php endif; ?>

    <div class="ord-foot">
      <div><span class="muted" style="font-size:.76rem">Total</span><br><b class="ord-total"><?= rp($r['tot_harga']) ?></b></div>
      <div class="ord-btns">
        <a class="btn small sec" href="<?= e($trackUrl) ?>">Lacak Fase <?= icon('arrow-right', 13) ?></a>
        <?php if ($st === 'Menunggu Pembayaran'): ?>
          <a class="btn small fire" href="<?= url("pay.php?id=$id") ?>">Bayar</a>
        <?php elseif (is_paid($st)): ?>
          <a class="btn small" href="<?= url("nota.php?id=$id") ?>">Nota</a>
        <?php endif; ?>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card empty-state">
  <div class="notif-empty-ico"><?= icon('receipt', 24) ?></div>
  <h3><?= $filter ? 'Tidak ada pesanan dengan status ini' : 'Belum ada pesanan' ?></h3>
  <p class="muted">Mulai pilih camilan favorit Anda di katalog.</p>
  <a class="btn small fire" href="<?= url('katalog.php') ?>">Mulai Belanja</a>
</div>
<?php endif; footer_html();
