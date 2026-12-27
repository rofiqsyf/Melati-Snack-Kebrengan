<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer', 'admin', 'pemilik');
$id = (int)($_GET['id'] ?? 0);
$ps = Pesanan::cari($id);
if (!$ps || ($u['role'] === 'customer' && (int)$ps['id_pengguna'] !== (int)$u['id'])) {
    http_response_code(404);
    header_html('Pesanan Tidak Ditemukan');
    echo '<div class="card empty-state"><h2>Pesanan tidak ditemukan</h2><a class="btn small fire" href="' . url($u['role'] === 'admin' ? 'admin/pesanan.php' : 'orders.php') . '">Kembali</a></div>';
    footer_html();
    exit;
}

$det = Pesanan::getDetail($id);
$pb  = Pembayaran::cari($id);
$ew  = $pb ? Pembayaran::ewallet((int)$pb['id_pembayaran']) : null;
$st  = $ps['status'];

$isDelivery = ($ps['metode_ambil'] ?? 'pickup') === 'delivery';
$phases = [
    [1, 'Pesanan Dibuat', 'receipt', 'Pesanan tercatat di sistem beserta rincian item dan jadwal ' . ($isDelivery ? 'pengiriman' : 'pengambilan') . '.'],
    [2, 'Pembayaran', 'shield', $pb ? 'Pembayaran via ' . e($pb['metode_pembayaran']) . ' berstatus ' . e($pb['status']) . '.' : 'Menunggu konfirmasi pembayaran dari pelanggan.'],
    [3, 'Diproses', 'clock', 'Pembayaran terkonfirmasi otomatis. Tim gerai sedang menyiapkan item pesanan Anda.'],
    [4, 'Dikemas', 'gift', 'Produk sedang dikemas rapi dan dicek kelengkapannya.'],
    [5, $isDelivery ? 'Dikirim' : 'Siap Diambil', $isDelivery ? 'truck' : 'pin', $isDelivery ? 'Pesanan sedang dikirim oleh kurir ke alamat: ' . e($ps['alamat_kirim'] ?: '-') : 'Pesanan siap diambil di ' . e(setting('alamat_gerai')) . '. Tunjukkan nota digital Anda.'],
    [6, 'Selesai', 'award', 'Pesanan telah diterima pelanggan. Terima kasih telah berbelanja di ' . e(setting('nama_toko')) . '.'],
];

$stepMap = [
    'Menunggu Pembayaran' => 1,
    'Menunggu Verifikasi' => 2,
    'Dibayar'             => 2,
    'Diproses'            => 3,
    'Dikemas'             => 4,
    'Siap Diambil'        => 5,
    'Dikirim'             => 5,
    'Selesai'             => 6,
];
$curStep = $stepMap[$st] ?? 0;
$pct = $curStep > 0 ? round(($curStep - 1) / 5 * 100) : 0;
$backUrl = $u['role'] === 'admin' ? 'admin/pesanan.php' : ($u['role'] === 'pemilik' ? 'owner/index.php' : 'orders.php');

header_html("Lacak Pesanan #$id"); ?>
<div class="crumb"><a href="<?= url($backUrl) ?>">Pesanan</a> / Pelacakan #<?= $id ?></div>

<div class="page-head">
  <div>
    <h1>Pelacakan pesanan #<?= $id ?></h1>
    <p><?= e(date('d M Y, H:i', strtotime($ps['tgl_pesanan']))) ?> · Jadwal ambil: <b><?= e($ps['waktu_ambil']) ?></b></p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <?= badge_status($st) ?>
    <?php if ($st === 'Menunggu Pembayaran' && $u['role'] === 'customer'): ?>
      <a class="btn small fire" href="<?= url("pay.php?id=$id") ?>">Bayar Sekarang</a>
    <?php elseif (is_paid($st)): ?>
      <a class="btn small sec" href="<?= url("nota.php?id=$id") ?>">Nota Digital</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($st === 'Dibatalkan'): ?>
<div class="alert err">Pesanan ini telah dibatalkan. Silakan buat pesanan baru di katalog bila diperlukan.</div>
<?php else: ?>
<section class="card track-card">
  <div class="tc-head">
    <div>
      <span class="muted" style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em">Progres Pengambilan</span>
      <h2 style="margin:2px 0 0">Tahap <?= $curStep ?> dari 6 — <?= e($phases[$curStep - 1][1] ?? $st) ?></h2>
    </div>
    <b class="tc-pct"><?= $pct ?>%</b>
  </div>

  <div class="tl-bar"><i style="width:<?= $pct ?>%"></i></div>

  <div class="tl-grid">
    <?php foreach ($phases as [$num, $title, $ico, $desc]):
      $state = $num < $curStep ? 'done' : ($num === $curStep ? 'now' : 'todo');
    ?>
    <button type="button" class="tl-step <?= $state ?>" data-title="<?= e($title) ?>" data-desc="<?= e($desc) ?>" data-state="<?= $state === 'done' ? 'Selesai' : ($state === 'now' ? 'Sedang berlangsung' : 'Menunggu giliran') ?>" onclick="showPhase(this)">
      <span class="tl-dot"><?= icon($state === 'done' ? 'check' : $ico, 16) ?></span>
      <span class="tl-lbl"><?= e($title) ?></span>
    </button>
    <?php endforeach; ?>
  </div>

  <div class="tl-detail" id="tl-detail">
    <div class="td-top">
      <b id="td-title"><?= e($phases[max(0, $curStep - 1)][1]) ?></b>
      <span class="tag orange" id="td-state">Sedang berlangsung</span>
    </div>
    <p id="td-desc"><?= e($phases[max(0, $curStep - 1)][3]) ?></p>
  </div>
</section>
<?php endif; ?>

<div class="track-split">
  <div class="card">
    <h2>Rincian Item</h2>
    <div class="tw"><table>
      <tr><th>Produk / Paket</th><th class="r">Harga</th><th class="r">Qty</th><th class="r">Subtotal</th></tr>
      <?php foreach ($det as $d): ?>
      <tr>
        <td><b><?= e($d['nm_produk']) ?></b><?= $d['id_paket'] ? ' <span class="tag orange">Paket</span>' : '' ?></td>
        <td class="r"><?= rp($d['harga']) ?></td>
        <td class="r"><?= (int)$d['jumlah'] ?></td>
        <td class="r"><b><?= rp($d['subtotal']) ?></b></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!empty($ps['diskon']) && $ps['diskon'] > 0): ?>
      <tr><td colspan="3" class="r" style="color:var(--ok)">Diskon Voucher (<?= e($ps['kode_promo']) ?>)</td><td class="r" style="color:var(--ok)"><b>- <?= rp($ps['diskon']) ?></b></td></tr>
      <?php endif; ?>
      <?php if (($ps['metode_ambil'] ?? 'pickup') === 'delivery'): ?>
      <tr><td colspan="3" class="r">Ongkos Kirim (<?= number_format((float)($ps['jarak_km'] ?? 0), 2) ?> km)</td><td class="r"><b><?= (float)($ps['ongkir'] ?? 0) > 0 ? rp($ps['ongkir']) : 'Gratis' ?></b></td></tr>
      <?php endif; ?>
      <tr><th colspan="3" class="r">Total Pembayaran</th><th class="r"><?= rp($ps['tot_harga']) ?></th></tr>
    </table></div>
  </div>

  <div class="card">
    <h2>Informasi <?= $isDelivery ? 'Pengiriman' : 'Pengambilan' ?></h2>
    <div class="info-rows">
      <div><span>Pemesan</span><b><?= e($ps['nama']) ?></b></div>
      <div><span>No. HP</span><b><?= e($ps['no_hp'] ?: '-') ?></b></div>
      <div><span>Metode</span><b><?= $isDelivery ? 'Delivery / Antar' : 'Ambil di Tempat' ?></b></div>
      <div><span>Jadwal</span><b><?= e($ps['waktu_ambil']) ?></b></div>
      <?php if ($isDelivery): ?>
        <div><span>Alamat Tujuan</span><b><?= e($ps['alamat_kirim'] ?: '-') ?></b></div>
        <div><span>Jarak Pengiriman</span><b><?= number_format((float)($ps['jarak_km'] ?? 0), 2) ?> km</b></div>
      <?php else: ?>
        <div><span>Lokasi Gerai</span><b><?= e(setting('alamat_gerai')) ?></b></div>
      <?php endif; ?>
      <div><span>Pembayaran</span><b><?= $pb ? e(ucfirst($pb['metode_pembayaran'])) . ' (' . e($pb['status']) . ')' : 'Belum dibayar' ?></b></div>
      <?php if ($ew): ?><div><span>Pengirim</span><b><?= e($ew['nama_mbanking']) ?> · <?= e($ew['no_rek']) ?></b></div><?php endif; ?>
      <?php if ($ps['catatan']): ?><div><span>Catatan</span><b><?= e($ps['catatan']) ?></b></div><?php endif; ?>
    </div>
    <p style="margin:16px 0 0;display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn small sec" href="<?= url($backUrl) ?>">Kembali</a>
      <?php if (is_paid($st)): ?><a class="btn small fire" href="<?= url("nota.php?id=$id") ?>">Cetak / Simpan Nota</a><?php endif; ?>
    </p>
  </div>
</div>

<script>
function showPhase(btn){
  document.querySelectorAll('.tl-step').forEach(function(el){el.classList.remove('selected');});
  btn.classList.add('selected');
  document.getElementById('td-title').textContent = btn.dataset.title;
  document.getElementById('td-desc').textContent  = btn.dataset.desc;
  var st = document.getElementById('td-state');
  st.textContent = btn.dataset.state;
  st.className = 'tag ' + (btn.classList.contains('done') ? 'green' : (btn.classList.contains('now') ? 'orange' : 'gray'));
}
</script>
<?php footer_html();
