<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer', 'admin', 'pemilik');
$id = (int)($_GET['id'] ?? 0);
$ps = Pesanan::cari($id);
if (!$ps || ($u['role'] === 'customer' && (int)$ps['id_pengguna'] !== (int)$u['id']) || !is_paid($ps['status'])) {
    http_response_code(404);
    header_html('Nota Tidak Tersedia');
    echo '<div class="card empty-state"><h2>Nota tidak tersedia</h2><p class="muted">Nota digital hanya tersedia untuk pesanan yang sudah dibayar.</p><a class="btn small fire" href="' . url('orders.php') . '">Kembali</a></div>';
    footer_html(); exit;
}
$pb = Pembayaran::cari($id);
$ew = $pb ? Pembayaran::ewallet((int)$pb['id_pembayaran']) : null;
$isDel = ($ps['metode_ambil'] ?? 'pickup') === 'delivery';
$backUrl = $u['role'] === 'admin' ? 'admin/pesanan.php' : ($u['role'] === 'pemilik' ? 'owner/index.php' : 'orders.php');

header_html("Nota #$id"); ?>
<div class="print-only kop-laporan">
  <div class="kop-title"><?= e(strtoupper(setting('nama_toko', 'Melati Snack'))) ?></div>
  <div class="kop-sub"><?= e(setting('alamat_gerai')) ?> · Telp/WA: <?= e(setting('wa_gerai')) ?></div>
  <div class="kop-doc">NOTA PEMBAYARAN DIGITAL</div>
  <div class="kop-meta">No. Pesanan: #<?= $id ?> · Dicetak: <?= e(date('d/m/Y H:i')) ?> WIB</div>
</div>
<div class="card nota">
  <div class="noprint" style="text-align:center;padding-bottom:16px;border-bottom:1px dashed var(--bd);margin-bottom:16px">
    <?php $lf = setting('logo_toko', 'assets/img/logo-melatisnack.png'); if ($lf && file_exists(BASE_DIR . '/' . $lf)): ?><div class="auth-logo" style="margin:0 auto 10px"><img src="<?= e(url($lf)) ?>" alt="Logo"></div><?php endif; ?>
    <h2 style="margin:0 0 4px;letter-spacing:.03em"><?= e(strtoupper(setting('nama_toko'))) ?></h2>
    <div class="muted" style="font-size:.82rem"><?= e(setting('alamat_gerai')) ?> · WA: <?= e(setting('wa_gerai')) ?></div>
    <div style="margin-top:8px"><span class="tag orange">Nota Pembayaran Digital</span></div>
  </div>

  <div class="info-rows" style="margin-bottom:16px">
    <div><span>No. Pesanan</span><b>#<?= $id ?></b></div>
    <div><span>Tanggal</span><b><?= e(date('d M Y, H:i', strtotime($ps['tgl_pesanan']))) ?></b></div>
    <div><span>Pelanggan</span><b><?= e($ps['nama']) ?></b></div>
    <div><span>Metode Terima</span><b><?= $isDel ? 'Delivery' : 'Ambil di Tempat' ?></b></div>
    <?php if ($isDel): ?>
      <div><span>Alamat Tujuan</span><b><?= e($ps['alamat_kirim'] ?: '-') ?></b></div>
    <?php else: ?>
      <div><span>Jadwal Ambil</span><b><?= e($ps['waktu_ambil']) ?></b></div>
    <?php endif; ?>
    <div><span>Pembayaran</span><b><?= e(ucfirst($pb['metode_pembayaran'] ?? '-')) ?><?= $ew ? ' (' . e($ew['nama_mbanking']) . ')' : '' ?></b></div>
    <div><span>Status Pesanan</span><?= badge_status($ps['status']) ?></div>
  </div>

  <div class="tw" style="box-shadow:none;margin-bottom:16px">
    <table>
      <tr><th>Produk / Paket</th><th class="r">Harga</th><th class="r">Qty</th><th class="r">Subtotal</th></tr>
      <?php foreach (Pesanan::getDetail($id) as $d): ?>
      <tr>
        <td><b><?= e($d['nm_produk']) ?></b></td>
        <td class="r"><?= rp($d['harga']) ?></td>
        <td class="r"><?= (int)$d['jumlah'] ?></td>
        <td class="r"><b><?= rp($d['subtotal']) ?></b></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!empty($ps['diskon']) && (float)$ps['diskon'] > 0): ?>
      <tr><td colspan="3" class="r" style="color:var(--ok)">Diskon Voucher (<?= e($ps['kode_promo']) ?>)</td><td class="r" style="color:var(--ok)"><b>- <?= rp($ps['diskon']) ?></b></td></tr>
      <?php endif; ?>
      <?php if ($isDel): ?>
      <tr><td colspan="3" class="r">Ongkos Kirim (<?= number_format((float)($ps['jarak_km'] ?? 0), 2) ?> km)</td><td class="r"><b><?= (float)($ps['ongkir'] ?? 0) > 0 ? rp($ps['ongkir']) : 'Gratis' ?></b></td></tr>
      <?php endif; ?>
      <tr><th colspan="3" class="r">Total Pembayaran</th><th class="r"><?= rp($ps['tot_harga']) ?></th></tr>
    </table>
  </div>

  <p class="muted" style="text-align:center;font-size:.82rem;margin:0 0 16px">Terima kasih telah berbelanja di <?= e(setting('nama_toko')) ?>. Simpan nota ini sebagai bukti transaksi sah.</p>
  <div class="noprint" style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">
    <a class="btn small sec" href="<?= url($backUrl) ?>">Kembali</a>
    <a class="btn small sec" href="<?= url("pesanan.php?id=$id") ?>">Lacak Pesanan</a>
    <button class="btn small fire" type="button" onclick="print()">Cetak / Simpan PDF</button>
  </div>
</div>
<?php footer_html();
