<?php
require __DIR__ . '/../inc/layout.php';
require_role('pemilik');
$hari = Laporan::rekap(date('Y-m-d'), date('Y-m-d'));
$bln  = Laporan::rekap(date('Y-m-01'), date('Y-m-d'));
$prod = Produk::semua();
$terbaru = fetch_all('SELECT p.*, c.nama FROM pesanan p JOIN customer c USING(id_pengguna) ORDER BY p.id_pesanan DESC LIMIT 6');

header_html('Ringkasan Pemilik'); ?>
<div class="page-head">
  <div><h1>Ringkasan bisnis.</h1><p>Pantau performa penjualan, pesanan terbaru, dan stok produk secara real-time.</p></div>
  <a class="btn small fire" href="<?= url('owner/laporan.php') ?>">Buka Laporan Penjualan</a>
</div>

<div class="stats">
  <div class="stat"><span>Penjualan Hari Ini</span><b><?= rp($hari['total']) ?></b></div>
  <div class="stat"><span>Pesanan Hari Ini</span><b><?= (int)$hari['jumlah'] ?></b></div>
  <div class="stat"><span>Penjualan Bulan Ini</span><b><?= rp($bln['total']) ?></b></div>
  <div class="stat"><span>Pesanan Bulan Ini</span><b><?= (int)$bln['jumlah'] ?></b></div>
</div>

<div class="card" style="margin-bottom:20px">
  <div class="sec-head" style="margin-bottom:10px">
    <h2 style="margin:0">Pesanan Terbaru</h2>
    <span class="muted" style="font-size:.82rem">Akses baca &amp; audit nota</span>
  </div>
  <?php if ($terbaru): ?>
  <div class="tw"><table>
    <tr><th>#</th><th>Tanggal</th><th>Pelanggan</th><th>Metode</th><th class="r">Total</th><th>Status</th><th></th></tr>
    <?php foreach ($terbaru as $o): ?>
    <tr>
      <td><b>#<?= $o['id_pesanan'] ?></b></td>
      <td><?= e(date('d M Y, H:i', strtotime($o['tgl_pesanan']))) ?></td>
      <td><?= e($o['nama']) ?></td>
      <td><span class="tag <?= ($o['metode_ambil'] ?? 'pickup') === 'delivery' ? 'blue' : 'gray' ?>"><?= ($o['metode_ambil'] ?? 'pickup') === 'delivery' ? 'Delivery' : 'Pickup' ?></span></td>
      <td class="r"><b><?= rp($o['tot_harga']) ?></b></td>
      <td><?= badge_status($o['status']) ?></td>
      <td class="r"><a class="btn small sec" href="<?= url('pesanan.php?id=' . $o['id_pesanan']) ?>">Lacak</a></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php else: ?><p class="muted" style="margin:0">Belum ada pesanan.</p><?php endif; ?>
</div>

<div class="card">
  <div class="sec-head" style="margin-bottom:10px">
    <h2 style="margin:0">Stok Produk (Real-Time)</h2>
    <span class="muted" style="font-size:.82rem">Hanya lihat</span>
  </div>
  <div class="tw"><table>
    <tr><th>Produk</th><th class="r">Harga</th><th class="r">Stok</th><th>Status</th></tr>
    <?php foreach ($prod as $p): ?>
    <tr>
      <td><div class="prod-cell"><?= foto($p['gambar'], 'image', 'prod-thumb') ?><b><?= e($p['nama']) ?></b></div></td>
      <td class="r"><?= rp($p['harga']) ?></td>
      <td class="r"><?= (int)$p['stok'] ?></td>
      <td><?= $p['stok'] <= 0 ? '<span class="tag red">Habis</span>' : ($p['stok'] <= 5 ? '<span class="tag amber">Menipis</span>' : '<span class="tag green">Aman</span>') ?></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php footer_html();
