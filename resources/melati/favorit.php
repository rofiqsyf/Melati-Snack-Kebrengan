<?php
require __DIR__ . '/inc/layout.php';
$u = user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$u) { flash('Silakan login untuk memesan.', 'err'); ms_redirect('login.php'); }
    $err = Keranjang::tambah($u['id'], (int)$_POST['id_produk'], (int)($_POST['jumlah'] ?? 1), false);
    flash($err ?? 'Produk ditambahkan ke keranjang.', $err ? 'err' : 'ok');
    ms_redirect('favorit.php' . (isset($_GET['ids']) ? '?ids=' . urlencode($_GET['ids']) : ''));
}
$ids = array_values(array_filter(array_map('intval', explode(',', $_GET['ids'] ?? ''))));
$produk = [];
if ($ids) {
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $produk = fetch_all("SELECT * FROM produk WHERE id_produk IN ($ph) ORDER BY nama", $ids);
}
header_html('Favorit Saya'); ?>
<div class="page-head">
  <div><h1>Favorit saya</h1><p>Daftar produk pilihan yang Anda simpan.</p></div>
  <a class="btn small sec" href="<?= url('katalog.php') ?>">Jelajahi Katalog</a>
</div>

<?php if ($produk): ?>
<div class="prod-grid">
  <?php foreach ($produk as $p): $link = url('produk.php?id=' . $p['id_produk']); $rt = Ulasan::ringkasan((int)$p['id_produk']); ?>
  <article class="ecard <?= $p['stok'] <= 0 ? 'soldout' : '' ?>">
    <div class="ecard-img-wrap">
      <a class="ecard-img" href="<?= $link ?>"><?= foto($p['gambar'], 'image') ?></a>
      <button type="button" class="fav-btn liked" data-id="<?= (int)$p['id_produk'] ?>" aria-label="Hapus favorit"><?= icon('heart', 15) ?></button>
    </div>
    <div class="ecard-body">
      <a class="ecard-title" href="<?= $link ?>"><?= e($p['nama']) ?></a>
      <div class="ecard-rating"><?= stars_html($rt['avg']) ?> <span><?= $rt['jml'] ? number_format($rt['avg'], 1) . ' (' . $rt['jml'] . ')' : 'Baru' ?></span></div>
      <div class="ecard-bottom">
        <span class="ecard-price"><?= rp($p['harga']) ?></span>
        <?php if ($p['stok'] > 0): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id_produk" value="<?= $p['id_produk'] ?>"><input type="hidden" name="jumlah" value="1">
          <button class="add-fab" aria-label="Tambah ke keranjang"><?= icon('plus', 17) ?></button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="card empty-state" id="fav-empty">
  <h3>Belum ada produk favorit</h3>
  <p class="muted">Tekan ikon hati pada produk di Beranda atau Katalog untuk menyimpannya di sini.</p>
  <a class="btn fire" href="<?= url('katalog.php') ?>">Mulai Belanja</a>
</div>
<?php endif; ?>
<script>
(function(){
  if(location.search.indexOf('ids=')===-1){
    var s=JSON.parse(localStorage.getItem('ms_favs')||'[]');
    if(s.length) location.replace('favorit.php?ids='+encodeURIComponent(s.join(',')));
  }
})();
</script>
<?php footer_html();
