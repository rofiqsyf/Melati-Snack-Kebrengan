<?php
require __DIR__ . '/inc/layout.php';
$u = user();
if ($u && $u['role'] === 'admin') ms_redirect('admin/produk.php');
if ($u && $u['role'] === 'pemilik') ms_redirect('owner/index.php');

// --- Mode Detail Paket Hemat / Bundling (?paket=ID) ---
$idPaket = (int)($_GET['paket'] ?? $_POST['id_paket'] ?? 0);
if ($idPaket > 0) {
    $pk = Paket::cari($idPaket);
    if (!$pk) { http_response_code(404); header_html('Paket tidak ditemukan'); echo '<div class="card"><h2>Paket tidak ditemukan</h2><a class="btn small" href="' . url('katalog.php?kat=Paket+Hemat') . '">Kembali ke paket hemat</a></div>'; footer_html(); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$u) { flash('Silakan login untuk melanjutkan.', 'err'); ms_redirect('login.php'); }
        $err = Keranjang::tambah($u['id'], $idPaket, (int)($_POST['jumlah'] ?? 1), true);
        flash($err ?? 'Paket hemat ditambahkan ke keranjang.', $err ? 'err' : 'ok');
        ms_redirect(!$err && ($_POST['aksi'] ?? '') === 'beli' ? 'cart.php' : "produk.php?paket=$idPaket");
    }
    $isiPaket = Paket::items($idPaket);
    $pk['stok'] = Paket::stok($isiPaket);
    $pk['normal'] = 0.0;
    foreach ($isiPaket as $it) $pk['normal'] += (float)$it['harga'] * (int)$it['qty'];
    $diskonPct = ($pk['normal'] > 0 && $pk['normal'] > $pk['harga']) ? (int)round((1 - $pk['harga'] / $pk['normal']) * 100) : 0;
    $hematRp = max(0, (float)$pk['normal'] - (float)$pk['harga']);
    $paketLain = array_filter(Paket::semua(), fn($x) => (int)$x['id_paket'] !== $idPaket);
    $produkLain = array_slice(Produk::semua(), 0, 4);
    header_html($pk['nama']); ?>

<div class="crumb"><a href="<?= url('katalog.php') ?>">Katalog</a> / <a href="<?= url('katalog.php?kat=Paket+Hemat') ?>">Paket Hemat</a> / <?= e($pk['nama']) ?></div>

<section class="pd-grid">
  <div class="pd-img"><?= foto(setting('gambar_tim', 'assets/img/friends.jpg'), 'gift') ?></div>
  <div class="pd-info">
    <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
      <span class="tag orange">Paket Hemat</span>
      <?php if ($diskonPct > 0): ?><span class="tag green">Hemat <?= $diskonPct ?>%</span><?php endif; ?>
    </div>
    <h1><?= e($pk['nama']) ?></h1>
    <div style="font-size:.86rem;color:var(--mut);margin:4px 0 8px">
      Status:
      <?php if ($pk['stok'] <= 0): ?><span class="tag red">Stok habis</span>
      <?php elseif ($pk['stok'] <= 5): ?><span class="tag amber">Stok menipis (<?= (int)$pk['stok'] ?>)</span>
      <?php else: ?><span class="tag green">Tersedia (<?= (int)$pk['stok'] ?>)</span><?php endif; ?>
      · Berisi <b><?= count($isiPaket) ?></b> varian produk
    </div>
    <div class="pd-price" style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap">
      <span><?= rp($pk['harga']) ?></span>
      <?php if ($pk['normal'] > $pk['harga']): ?>
        <s class="muted" style="font-size:1.05rem;font-weight:600"><?= rp($pk['normal']) ?></s>
        <span class="tag green" style="font-size:.76rem">Hemat <?= rp($hematRp) ?></span>
      <?php endif; ?>
    </div>
    <div class="pd-desc"><?= nl2br(e($pk['deskripsi'] ?: 'Paket bundling hemat Melati Snack yang praktis dan lebih terjangkau.')) ?></div>
    <div class="pd-meta">
      <div class="pd-box">Pengambilan<b>Gerai (<?= e(setting('estimasi_ambil')) ?>)</b></div>
      <div class="pd-box">Pembayaran<b>E-Wallet &amp; Tunai</b></div>
      <div class="pd-box">Jam Layanan<b><?= e(setting('jam_operasional')) ?></b></div>
    </div>
    <?php if ($pk['stok'] > 0): ?>
    <form method="post" class="pd-actions"><?= csrf_field() ?><input type="hidden" name="id_paket" value="<?= $idPaket ?>">
      <label for="qty-pk" style="margin:0">Jumlah:</label>
      <input id="qty-pk" type="number" name="jumlah" value="1" min="1" max="<?= (int)$pk['stok'] ?>">
      <button class="btn" name="aksi" value="tambah">+ Keranjang</button>
      <button class="btn o" name="aksi" value="beli">Beli Langsung</button>
    </form>
    <?php else: ?>
    <p class="hint">Maaf, stok salah satu produk dalam paket ini sedang habis. Cek paket atau produk lainnya di bawah.</p>
    <?php endif; ?>
  </div>
</section>

<section class="home-sec" style="margin-bottom:34px">
  <div class="sec-head">
    <h2>Isi Paket Hemat</h2>
    <span class="muted" style="font-size:.86rem">Total harga normal: <b><?= rp($pk['normal']) ?></b></span>
  </div>
  <div class="prod-grid">
    <?php foreach ($isiPaket as $it): $itLink = url('produk.php?id=' . (int)$it['id_produk']); ?>
    <article class="ecard">
      <div class="ecard-img-wrap">
        <a class="ecard-img" href="<?= $itLink ?>"><?= foto($it['gambar'] ?? null, 'image') ?></a>
        <span class="pill-tag b-fire"><?= (int)$it['qty'] ?>x</span>
      </div>
      <div class="ecard-body">
        <a class="ecard-title" href="<?= $itLink ?>"><?= e($it['nama']) ?></a>
        <div class="ecard-meta-sub">Stok satuan: <?= (int)$it['stok'] ?></div>
        <div class="ecard-bottom">
          <span class="ecard-price"><?= rp($it['harga']) ?></span>
          <span class="muted" style="font-size:.78rem">Subtotal <?= rp((float)$it['harga'] * (int)$it['qty']) ?></span>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($paketLain): ?>
<h2 style="margin-bottom:14px">Paket hemat lainnya</h2>
<div class="prod-grid" style="margin-bottom:30px">
  <?php foreach ($paketLain as $pl): $dl = ($pl['normal'] > 0 && $pl['normal'] > $pl['harga']) ? (int)round((1 - $pl['harga'] / $pl['normal']) * 100) : 0; $pll = url('produk.php?paket=' . (int)$pl['id_paket']); ?>
  <article class="ecard <?= $pl['stok'] <= 0 ? 'soldout' : '' ?>">
    <div class="ecard-img-wrap">
      <a class="ecard-img" href="<?= $pll ?>"><?= foto(setting('gambar_tim', 'assets/img/friends.jpg'), 'gift') ?></a>
      <span class="pill-tag b-fire"><?= $dl > 0 ? 'HEMAT ' . $dl . '%' : 'PAKET' ?></span>
    </div>
    <div class="ecard-body">
      <a class="ecard-title" href="<?= $pll ?>"><?= e($pl['nama']) ?></a>
      <div class="ecard-meta"><span class="ecard-price"><?= rp($pl['harga']) ?></span><span class="ecard-stock">Stok: <?= (int)$pl['stok'] ?></span></div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($produkLain): ?>
<h2 style="margin-bottom:14px">Produk satuan lainnya</h2>
<div class="prod-grid">
  <?php foreach ($produkLain as $x): $link = url('produk.php?id=' . $x['id_produk']); ?>
  <article class="ecard <?= $x['stok'] <= 0 ? 'soldout' : '' ?>">
    <a class="ecard-img" href="<?= $link ?>"><?= foto($x['gambar'], 'image') ?><span class="ecard-cat"><?= e($x['kategori'] ?? 'Camilan') ?></span></a>
    <div class="ecard-body">
      <a class="ecard-title" href="<?= $link ?>"><?= e($x['nama']) ?></a>
      <div class="ecard-meta"><span class="ecard-price"><?= rp($x['harga']) ?></span><span class="ecard-stock">Stok: <?= (int)$x['stok'] ?></span></div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; footer_html(); exit; }

$id = (int)($_GET['id'] ?? $_POST['id_produk'] ?? 0);
$p = Produk::cari($id);
if (!$p) { http_response_code(404); header_html('Produk tidak ditemukan'); echo '<div class="card"><h2>Produk tidak ditemukan</h2><a class="btn small" href="' . url('katalog.php') . '">Kembali ke katalog</a></div>'; footer_html(); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$u) { flash('Silakan login untuk melanjutkan.', 'err'); ms_redirect('login.php'); }
    if (($_POST['aksi'] ?? '') === 'ulasan') {
        $err = Ulasan::tambah($id, $u['id'], (int)($_POST['rating'] ?? 0), $_POST['komentar'] ?? '');
        flash($err ?? 'Terima kasih, ulasan Anda telah ditambahkan.', $err ? 'err' : 'ok');
        ms_redirect("produk.php?id=$id#ulasan");
    }
    $err = Keranjang::tambah($u['id'], $id, (int)($_POST['jumlah'] ?? 1), false);
    flash($err ?? 'Produk ditambahkan ke keranjang.', $err ? 'err' : 'ok');
    ms_redirect(!$err && ($_POST['aksi'] ?? '') === 'beli' ? 'cart.php' : "produk.php?id=$id");
}
$terjual = Produk::terjual($id);
$rt = Ulasan::ringkasan($id);
$ulasanList = Ulasan::perProduk($id);
$lain = array_slice(array_filter(Produk::semua(), fn($x) => (int)$x['id_produk'] !== $id), 0, 4);
header_html($p['nama']); ?>

<div class="crumb"><a href="<?= url('katalog.php') ?>">Katalog</a> / <a href="<?= url('katalog.php?kat=' . urlencode($p['kategori'] ?? 'Camilan')) ?>"><?= e($p['kategori'] ?? 'Camilan') ?></a> / <?= e($p['nama']) ?></div>

<section class="pd-grid">
  <div class="pd-img"><?= foto($p['gambar'], 'image') ?></div>
  <div class="pd-info">
    <span class="tag amber"><?= e($p['kategori'] ?? 'Camilan') ?></span>
    <h1><?= e($p['nama']) ?></h1>
    <div class="ecard-rating" style="margin:4px 0 8px"><?= stars_html($rt['avg'], 16) ?> <span><b><?= $rt['jml'] ? number_format($rt['avg'], 1) : '0.0' ?></b> (<?= $rt['jml'] ?> ulasan)</span> · Terjual <b><?= $terjual ?></b></div>
    <div style="font-size:.86rem;color:var(--mut)">
      Status:
      <?php if ($p['stok'] <= 0): ?><span class="tag red">Stok habis</span>
      <?php elseif ($p['stok'] <= 5): ?><span class="tag amber">Stok menipis (<?= (int)$p['stok'] ?>)</span>
      <?php else: ?><span class="tag green">Tersedia (<?= (int)$p['stok'] ?>)</span><?php endif; ?>
    </div>
    <div class="pd-price"><?= rp($p['harga']) ?></div>
    <div class="pd-desc"><?= nl2br(e($p['deskripsi'] ?: 'Camilan rumahan Melati Snack yang dibuat segar dan renyah.')) ?></div>
    <div class="pd-meta">
      <div class="pd-box">Pengambilan<b>Gerai (<?= e(setting('estimasi_ambil')) ?>)</b></div>
      <div class="pd-box">Pembayaran<b>E-Wallet &amp; Tunai</b></div>
      <div class="pd-box">Jam Layanan<b><?= e(setting('jam_operasional')) ?></b></div>
    </div>
    <?php if ($p['stok'] > 0): ?>
    <form method="post" class="pd-actions"><?= csrf_field() ?><input type="hidden" name="id_produk" value="<?= $id ?>">
      <label for="qty" style="margin:0">Jumlah:</label>
      <input id="qty" type="number" name="jumlah" value="1" min="1" max="<?= (int)$p['stok'] ?>">
      <button class="btn" name="aksi" value="tambah">+ Keranjang</button>
      <button class="btn o" name="aksi" value="beli">Beli Langsung</button>
    </form>
    <?php else: ?>
    <p class="hint">Maaf, stok produk ini sedang habis. Silakan cek produk lainnya di bawah.</p>
    <?php endif; ?>
  </div>
</section>

<section class="home-sec" id="ulasan" style="margin-bottom:34px">
  <div class="sec-head">
    <h2>Ulasan Pelanggan (<?= $rt['jml'] ?>)</h2>
    <div class="ecard-rating"><?= stars_html($rt['avg'], 15) ?> <span><b><?= $rt['jml'] ? number_format($rt['avg'], 1) : '-' ?></b> / 5</span></div>
  </div>
  <?php if ($u && $u['role'] === 'customer'): ?>
  <div class="card" style="margin-bottom:16px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id_produk" value="<?= $id ?>"><input type="hidden" name="aksi" value="ulasan">
      <div class="row">
        <div style="max-width:200px"><label>Rating</label>
          <select name="rating"><option value="5">5 - Sangat Baik</option><option value="4">4 - Baik</option><option value="3">3 - Cukup</option><option value="2">2 - Kurang</option><option value="1">1 - Buruk</option></select>
        </div>
        <div><label>Ulasan Anda</label><input name="komentar" maxlength="400" placeholder="Bagikan pengalaman rasa dan layanan..."></div>
        <div style="flex:0"><button class="btn fire">Kirim Ulasan</button></div>
      </div>
    </form>
  </div>
  <?php else: ?>
  <p class="muted" style="margin:-6px 0 14px"><a href="<?= url('login.php') ?>">Masuk</a> untuk menulis ulasan produk ini.</p>
  <?php endif; ?>

  <?php if ($ulasanList): ?>
  <div class="rev-grid">
    <?php foreach ($ulasanList as $rv): ?>
    <div class="rev-card">
      <div class="rev-top"><?= stars_html((float)$rv['rating'], 14) ?><small><?= e(date('d M Y', strtotime($rv['tgl_ulasan']))) ?></small></div>
      <p>"<?= e($rv['komentar']) ?>"</p>
      <div class="rev-foot"><b><?= e($rv['nama']) ?></b><span>Pelanggan Terverifikasi</span></div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="card empty-state"><p class="muted" style="margin:0">Belum ada ulasan untuk produk ini.</p></div>
  <?php endif; ?>
</section>

<?php if ($lain): ?>
<h2 style="margin-bottom:14px">Produk lainnya</h2>
<div class="prod-grid">
  <?php foreach ($lain as $x): $link = url('produk.php?id=' . $x['id_produk']); ?>
  <article class="ecard <?= $x['stok'] <= 0 ? 'soldout' : '' ?>">
    <a class="ecard-img" href="<?= $link ?>"><?= foto($x['gambar'], 'image') ?><span class="ecard-cat"><?= e($x['kategori'] ?? 'Camilan') ?></span></a>
    <div class="ecard-body">
      <a class="ecard-title" href="<?= $link ?>"><?= e($x['nama']) ?></a>
      <div class="ecard-meta"><span class="ecard-price"><?= rp($x['harga']) ?></span><span class="ecard-stock">Stok: <?= (int)$x['stok'] ?></span></div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; footer_html();
