<?php
require __DIR__ . '/../inc/layout.php';
require_role('admin');
$st = fetch_all('SELECT status, COUNT(*) n FROM pesanan GROUP BY status');
$s = array_column($st, 'n', 'status');
$hari = Laporan::rekap(date('Y-m-d'), date('Y-m-d'));
$low = fetch_all('SELECT * FROM produk WHERE stok <= 5 ORDER BY stok ASC, nama ASC');
$terbaru = fetch_all('SELECT p.*, c.nama FROM pesanan p JOIN customer c USING(id_pengguna) ORDER BY p.id_pesanan DESC LIMIT 5');
$rst = Ulasan::statistik();

header_html('Dasbor Admin'); ?>
<div class="page-head">
  <div><h1>Dasbor admin.</h1><p>Ringkasan operasional harian, antrean pesanan, dan ketersediaan stok.</p></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="btn small fire" href="<?= url('admin/pesanan.php') ?>">Kelola Pesanan</a>
    <a class="btn small sec" href="<?= url('admin/laporan.php') ?>">Laporan Penjualan</a>
  </div>
</div>

<div class="stats">
  <div class="stat"><span>Perlu Diproses</span><b><?= (int)(($s['Diproses'] ?? 0) + ($s['Dikemas'] ?? 0) + ($s['Menunggu Verifikasi'] ?? 0)) ?></b></div>
  <div class="stat"><span>Siap / Dikirim</span><b><?= (int)(($s['Siap Diambil'] ?? 0) + ($s['Dikirim'] ?? 0)) ?></b></div>
  <div class="stat"><span>Penjualan Hari Ini</span><b><?= rp($hari['total']) ?></b></div>
  <div class="stat"><span>Rating Pelanggan</span><b><?= $rst['jml'] ? number_format($rst['avg'], 1) . ' / 5' : '-' ?></b></div>
</div>

<div class="track-split">
  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Pesanan Terbaru</h2>
      <a class="view-all" href="<?= url('admin/pesanan.php') ?>">Semua <?= icon('arrow-right', 14) ?></a>
    </div>
    <?php if ($terbaru): ?>
    <div class="tw"><table>
      <tr><th>#</th><th>Pelanggan</th><th>Metode</th><th class="r">Total</th><th>Status</th></tr>
      <?php foreach ($terbaru as $p): ?>
      <tr>
        <td><a href="<?= url('pesanan.php?id=' . $p['id_pesanan']) ?>"><b>#<?= $p['id_pesanan'] ?></b></a></td>
        <td><?= e($p['nama']) ?></td>
        <td><span class="tag <?= ($p['metode_ambil'] ?? 'pickup') === 'delivery' ? 'blue' : 'gray' ?>"><?= ($p['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Pickup' ?></span></td>
        <td class="r"><b><?= rp($p['tot_harga']) ?></b></td>
        <td><?= badge_status($p['status']) ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div>
    <?php else: ?>
    <p class="muted" style="margin:0">Belum ada pesanan.</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="sec-head" style="margin-bottom:10px">
      <h2 style="margin:0">Stok Menipis / Habis</h2>
      <a class="view-all" href="<?= url('admin/produk.php') ?>">Produk <?= icon('arrow-right', 14) ?></a>
    </div>
    <?php if ($low): ?>
    <div class="tw"><table>
      <tr><th>Produk</th><th class="r">Stok</th><th></th></tr>
      <?php foreach ($low as $p): ?>
      <tr>
        <td><div class="prod-cell"><?= foto($p['gambar'], 'image', 'prod-thumb') ?><b><?= e($p['nama']) ?></b></div></td>
        <td class="r"><span class="tag <?= (int)$p['stok'] <= 0 ? 'red' : 'amber' ?>"><?= (int)$p['stok'] ?></span></td>
        <td class="r"><a class="btn small sec" href="<?= url('admin/produk.php?edit=' . $p['id_produk']) ?>">Ubah</a></td>
      </tr>
      <?php endforeach; ?>
    </table></div>
    <?php else: ?>
    <p class="muted" style="margin:0">Semua stok produk aman.</p>
    <?php endif; ?>
  </div>
</div>
<?php footer_html();
