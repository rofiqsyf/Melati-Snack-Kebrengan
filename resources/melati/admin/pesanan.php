<?php
require __DIR__ . '/../inc/layout.php';
$u = require_role('admin');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $a  = $_POST['aksi'] ?? '';
    if ($a === 'batal') {
        $ps = Pesanan::cari($id);
        if (!$ps || $ps['status'] !== 'Menunggu Pembayaran') {
            flash('Hanya pesanan belum dibayar yang dapat dibatalkan.', 'err');
        } else {
            Pesanan::updateStatus($id, 'Dibatalkan', $u['id']);
            Notifikasi::kirim((int)$ps['id_pengguna'], 'pesanan', "Pesanan #$id Dibatalkan", 'Pesanan dibatalkan oleh Admin karena belum ada pembayaran.');
            log_aktivitas('Batal Pesanan', "Admin membatalkan pesanan #$id (belum dibayar).");
            flash("Pesanan #$id dibatalkan.");
        }
    } else {
        $err = in_array($a, ['terima', 'tolak'], true)
            ? Pembayaran::verifikasi($id, $u['id'], $a === 'terima')
            : ($a === 'lanjut' ? Pesanan::lanjutkan($id, $u['id']) : 'Aksi tidak dikenal.');
        flash($err ?? ($a === 'terima' ? "Pesanan #$id diverifikasi, stok diperbarui, notifikasi terkirim." : ($a === 'lanjut' ? "Status pesanan #$id diperbarui." : "Pesanan #$id ditolak.")), $err ? 'err' : 'ok');
    }
    $qs = isset($_GET['status']) && $_GET['status'] !== '' ? '?status=' . urlencode($_GET['status']) : '';
    ms_redirect('admin/pesanan.php' . $qs);
}

$f = trim($_GET['status'] ?? '');
$cntRows = fetch_all('SELECT status, COUNT(*) n FROM pesanan GROUP BY status');
$counts = array_column($cntRows, 'n', 'status');
$totalAll = array_sum($counts);

$rows = fetch_all(
    'SELECT p.*, c.nama, c.username, c.no_hp FROM pesanan p JOIN customer c USING(id_pengguna)'
    . ($f !== '' ? ' WHERE p.status=?' : '')
    . " ORDER BY CASE p.status
        WHEN 'Diproses' THEN 1
        WHEN 'Dikemas' THEN 2
        WHEN 'Menunggu Verifikasi' THEN 2
        WHEN 'Siap Diambil' THEN 3
        WHEN 'Dikirim' THEN 3
        WHEN 'Menunggu Pembayaran' THEN 4
        WHEN 'Selesai' THEN 5
        ELSE 6 END, p.id_pesanan DESC",
    $f !== '' ? [$f] : []
);

header_html('Pesanan Masuk'); ?>
<div class="page-head">
  <div><h1>Pesanan masuk.</h1><p>Pantau dan perbarui status penyiapan, pengemasan, serta pengiriman pesanan.</p></div>
  <a class="btn small sec" href="<?= url('admin/index.php') ?>">Kembali ke Dasbor</a>
</div>

<div class="notif-tabs noprint">
  <a href="<?= url('admin/pesanan.php') ?>" class="<?= $f === '' ? 'on' : '' ?>">Semua <span><?= $totalAll ?></span></a>
  <?php foreach (Pesanan::STATUS as $s): $n = (int)($counts[$s] ?? 0); ?>
    <a href="<?= url('admin/pesanan.php?status=' . urlencode($s)) ?>" class="<?= $f === $s ? 'on' : '' ?>"><?= e($s) ?><?= $n ? " <span>$n</span>" : '' ?></a>
  <?php endforeach; ?>
</div>

<?php if ($rows): ?>
<div class="ord-list">
  <?php foreach ($rows as $r):
    $id = (int)$r['id_pesanan'];
    $pb = Pembayaran::cari($id);
    $ew = $pb ? Pembayaran::ewallet((int)$pb['id_pembayaran']) : null;
    $det = Pesanan::getDetail($id);
    $isDel = ($r['metode_ambil'] ?? 'pickup') === 'delivery';
    $nextLbl = [
        'Diproses'     => 'Tandai Dikemas',
        'Dibayar'      => 'Tandai Dikemas',
        'Dikemas'      => ($isDel ? 'Tandai Dikirim' : 'Tandai Siap Diambil'),
        'Siap Diambil' => 'Tandai Selesai',
        'Dikirim'      => 'Tandai Selesai',
    ][$r['status']] ?? null;
  ?>
  <article class="ord-card adm-ord">
    <div class="ord-head">
      <div>
        <a class="ord-id" href="<?= url("pesanan.php?id=$id") ?>">Pesanan #<?= $id ?></a>
        <div class="muted" style="font-size:.8rem"><b><?= e($r['nama']) ?></b> (@<?= e($r['username']) ?>) · <?= e(date('d M Y, H:i', strtotime($r['tgl_pesanan']))) ?></div>
      </div>
      <div class="ord-badges">
        <span class="tag <?= $isDel ? 'blue' : 'gray' ?>"><?= $isDel ? 'Delivery' : 'Ambil di Tempat' ?></span>
        <?= badge_status($r['status']) ?>
      </div>
    </div>

    <div class="adm-ord-grid">
      <div class="adm-ord-items">
        <div class="adm-sec-lbl">Rincian Item</div>
        <?php foreach ($det as $d): ?>
          <div class="adm-item-row">
            <span><?= e($d['nm_produk']) ?> <span class="muted">× <?= (int)$d['jumlah'] ?></span></span>
            <b><?= rp($d['subtotal']) ?></b>
          </div>
        <?php endforeach; ?>
        <?php if (!empty($r['diskon']) && (float)$r['diskon'] > 0): ?>
          <div class="adm-item-row" style="color:var(--ok)">
            <span>Diskon Voucher (<?= e($r['kode_promo']) ?>)</span>
            <b>- <?= rp($r['diskon']) ?></b>
          </div>
        <?php endif; ?>
        <?php if ($isDel): ?>
          <div class="adm-item-row">
            <span class="muted">Ongkos Kirim (<?= number_format((float)($r['jarak_km'] ?? 0), 2) ?> km)</span>
            <b><?= (float)($r['ongkir'] ?? 0) > 0 ? rp($r['ongkir']) : 'Gratis' ?></b>
          </div>
        <?php endif; ?>
      </div>

      <div class="adm-ord-meta">
        <div class="adm-sec-lbl">Detail Pelanggan &amp; Pembayaran</div>
        <div class="adm-kv"><span>No. HP</span><b><?= e($r['no_hp'] ?: '-') ?></b></div>
        <div class="adm-kv"><span>Jadwal</span><b><?= e($r['waktu_ambil']) ?></b></div>
        <?php if ($isDel): ?>
          <div class="adm-kv"><span>Alamat Kirim</span><b><?= e($r['alamat_kirim'] ?: '-') ?></b></div>
        <?php endif; ?>
        <?php if ($r['catatan']): ?>
          <div class="adm-kv"><span>Catatan</span><b><?= e($r['catatan']) ?></b></div>
        <?php endif; ?>
        <div class="adm-kv">
          <span>Pembayaran</span>
          <b><?= $pb ? e(ucfirst($pb['metode_pembayaran'])) . ' · ' . e($pb['status']) : 'Belum dibayar' ?></b>
        </div>
        <?php if ($ew): ?>
          <div class="adm-kv"><span>Pengirim</span><b><?= e($ew['nama_mbanking']) ?> · <?= e($ew['no_rek']) ?></b></div>
        <?php endif; ?>
        <?php if ($pb && !empty($pb['bukti'])): ?>
          <div class="adm-kv"><span>Bukti Bayar</span><a target="_blank" href="<?= url('uploads/' . rawurlencode($pb['bukti'])) ?>">Lihat bukti</a></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="ord-foot">
      <div><span class="muted" style="font-size:.75rem">Total Pembayaran</span><br><b class="ord-total"><?= rp($r['tot_harga']) ?></b></div>
      <div class="ord-btns">
        <a class="btn small sec" href="<?= url("pesanan.php?id=$id") ?>">Lacak</a>
        <?php if ($r['status'] === 'Menunggu Pembayaran'): ?>
          <form method="post" style="margin:0" onsubmit="return confirm('Batalkan pesanan #<?= $id ?>?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="aksi" value="batal" class="btn small danger">Batalkan</button></form>
        <?php elseif ($r['status'] === 'Menunggu Verifikasi'): ?>
          <form method="post" style="margin:0;display:flex;gap:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <button name="aksi" value="terima" class="btn small fire"><?= icon('check', 14) ?> Terima</button>
            <button name="aksi" value="tolak" class="btn small danger" onclick="return confirm('Tolak pembayaran ini?')"><?= icon('x', 14) ?> Tolak</button>
          </form>
        <?php elseif (is_paid($r['status'])): ?>
          <a class="btn small sec" href="<?= url("nota.php?id=$id") ?>">Nota</a>
          <?php if ($nextLbl): ?>
            <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="aksi" value="lanjut" class="btn small fire"><?= e($nextLbl) ?></button></form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card empty-state">
  <div class="notif-empty-ico"><?= icon('receipt', 24) ?></div>
  <h3><?= $f ? 'Tidak ada pesanan berstatus ' . e($f) : 'Belum ada pesanan masuk' ?></h3>
  <p class="muted">Pesanan pelanggan akan muncul otomatis di sini.</p>
</div>
<?php endif; footer_html();
