<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$ps = Pesanan::cari($id);
if (!$ps || (int)$ps['id_pengguna'] !== (int)$u['id']) {
    http_response_code(404);
    header_html('Pesanan Tidak Ditemukan');
    echo '<div class="card empty-state"><h2>Pesanan tidak ditemukan</h2><a class="btn small fire" href="' . url('orders.php') . '">Kembali ke Pesanan</a></div>';
    footer_html(); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $err = Pembayaran::ajukan($ps, $_POST['metode'] ?? '', $_POST, $_FILES['bukti'] ?? null);
    if ($err) flash($err, 'err'); else flash('Pembayaran berhasil! Pesanan Anda langsung disiapkan & dikemas.');
    ms_redirect($err ? "pay.php?id=$id" : "nota.php?id=$id");
}
$pb = Pembayaran::cari($id);
$det = Pesanan::getDetail($id);
$isDel = ($ps['metode_ambil'] ?? 'pickup') === 'delivery';

header_html("Pembayaran #$id"); ?>
<div class="crumb"><a href="<?= url('orders.php') ?>">Pesanan</a> / Pembayaran #<?= $id ?></div>
<div class="page-head">
  <div><h1>Pembayaran pesanan #<?= $id ?></h1><p>Selesaikan pembayaran agar pesanan langsung diproses dan dikemas otomatis oleh sistem.</p></div>
  <?= badge_status($ps['status']) ?>
</div>
<div class="steps"><span>1 · Keranjang</span><span class="on">2 · Pembayaran</span><span>3 · Diproses &amp; Dikemas</span><span>4 · <?= $isDel ? 'Dikirim' : 'Siap Diambil' ?></span></div>

<div class="cart-layout">
  <div class="card">
    <h2>Rincian Pesanan</h2>
    <div class="tw" style="box-shadow:none;margin-bottom:16px">
      <table>
        <tr><th>Item</th><th class="r">Qty</th><th class="r">Subtotal</th></tr>
        <?php foreach ($det as $d): ?>
        <tr>
          <td><b><?= e($d['nm_produk']) ?></b><?= $d['id_paket'] ? ' <span class="tag orange">Paket</span>' : '' ?></td>
          <td class="r"><?= (int)$d['jumlah'] ?></td>
          <td class="r"><b><?= rp($d['subtotal']) ?></b></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!empty($ps['diskon']) && (float)$ps['diskon'] > 0): ?>
        <tr><td colspan="2" class="r" style="color:var(--ok)">Diskon Voucher (<?= e($ps['kode_promo']) ?>)</td><td class="r" style="color:var(--ok)"><b>- <?= rp($ps['diskon']) ?></b></td></tr>
        <?php endif; ?>
        <?php if ($isDel): ?>
        <tr><td colspan="2" class="r">Ongkos Kirim (<?= number_format((float)($ps['jarak_km'] ?? 0), 2) ?> km)</td><td class="r"><b><?= (float)($ps['ongkir'] ?? 0) > 0 ? rp($ps['ongkir']) : 'Gratis' ?></b></td></tr>
        <?php endif; ?>
        <tr><th colspan="2" class="r">Total Pembayaran</th><th class="r"><?= rp($ps['tot_harga']) ?></th></tr>
      </table>
    </div>
    <div class="info-rows">
      <div><span>Metode Penerimaan</span><b><?= $isDel ? 'Delivery / Antar' : 'Ambil di Tempat' ?></b></div>
      <div><span>Jadwal</span><b><?= e($ps['waktu_ambil']) ?></b></div>
      <?php if ($isDel): ?>
        <div><span>Alamat Tujuan</span><b><?= e($ps['alamat_kirim'] ?: '-') ?></b></div>
      <?php else: ?>
        <div><span>Lokasi Gerai</span><b><?= e(setting('alamat_gerai')) ?></b></div>
      <?php endif; ?>
      <?php if ($ps['catatan']): ?><div><span>Catatan</span><b><?= e($ps['catatan']) ?></b></div><?php endif; ?>
    </div>
  </div>

  <div>
    <?php if ($ps['status'] === 'Menunggu Pembayaran'): ?>
    <div class="card">
      <h2>Pilih Metode Pembayaran</h2>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <div class="ship-toggle" style="margin-bottom:14px">
          <label class="ship-opt on" id="pay-ew">
            <input type="radio" name="metode" value="e wallet" checked onchange="setPay('ew')">
            <?= icon('shield', 16) ?><div><b>E-Wallet</b><small>Transfer &amp; bukti</small></div>
          </label>
          <label class="ship-opt" id="pay-cash">
            <input type="radio" name="metode" value="cash" onchange="setPay('cash')">
            <?= icon('bag', 16) ?><div><b>Tunai (Cash)</b><small>Bayar langsung</small></div>
          </label>
        </div>

        <div id="ew">
          <div class="hint" style="margin-bottom:12px">Transfer <b><?= rp($ps['tot_harga']) ?></b> ke:<br><b><?= e(setting('ewallet_info')) ?></b></div>
          <label>Nama E-Wallet / Bank Pengirim</label>
          <input name="nama_mbanking" placeholder="mis. DANA, OVO, GoPay, BCA">
          <label>No. Rekening / Akun Pengirim</label>
          <input name="no_rek" inputmode="numeric" placeholder="mis. 081234567890">
          <label>Unggah Bukti Transfer (JPG/PNG, maks 2 MB)</label>
          <input type="file" name="bukti" accept="image/png,image/jpeg">
        </div>

        <div id="cash-note" class="hint" style="display:none;margin-bottom:12px">
          Siapkan uang pas sebesar <b><?= rp($ps['tot_harga']) ?></b> saat <?= $isDel ? 'kurir tiba di alamat Anda.' : 'mengambil pesanan di gerai.' ?>
        </div>

        <p style="margin:16px 0 0"><button class="btn fire block" type="submit">Konfirmasi Pembayaran</button></p>
      </form>
    </div>
    <script>
    function setPay(m){
      var ew=m==='ew';
      document.getElementById('pay-ew').classList.toggle('on',ew);
      document.getElementById('pay-cash').classList.toggle('on',!ew);
      document.getElementById('ew').style.display=ew?'block':'none';
      document.getElementById('cash-note').style.display=ew?'none':'block';
    }
    </script>
    <?php elseif ($pb): ?>
    <div class="card">
      <h2>Status Pembayaran</h2>
      <div class="info-rows" style="margin-bottom:16px">
        <div><span>Metode</span><b><?= e(ucfirst($pb['metode_pembayaran'])) ?></b></div>
        <div><span>Status Bayar</span><b><?= e($pb['status']) ?></b></div>
        <div><span>Waktu</span><b><?= e(date('d M Y, H:i', strtotime($pb['waktu']))) ?></b></div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn small sec" href="<?= url("pesanan.php?id=$id") ?>">Lacak Pesanan</a>
        <?php if (is_paid($ps['status'])): ?><a class="btn small fire" href="<?= url("nota.php?id=$id") ?>">Lihat Nota Digital</a><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php footer_html();
