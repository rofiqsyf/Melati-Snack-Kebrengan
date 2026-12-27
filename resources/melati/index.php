<?php
require __DIR__ . '/inc/layout.php';
$u = user();
if ($u && $u['role'] === 'admin') ms_redirect('admin/index.php');
if ($u && $u['role'] === 'pemilik') ms_redirect('owner/index.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$u) { flash('Silakan login untuk memesan.', 'err'); ms_redirect('login.php'); }
    $isPaket = isset($_POST['id_paket']);
    $err = Keranjang::tambah($u['id'], (int)($isPaket ? $_POST['id_paket'] : $_POST['id_produk']), (int)($_POST['jumlah'] ?? 1), $isPaket);
    flash($err ?? ($isPaket ? 'Paket' : 'Produk') . ' ditambahkan ke keranjang.', $err ? 'err' : 'ok');
    ms_redirect(!$err && $isPaket && ($_POST['go_cart'] ?? '') === '1' ? 'cart.php' : 'index.php');
}

$semuaProduk = Produk::semua();
$produkPilihan = array_slice(Produk::filter('', '', true, null, null, 'stok_desc'), 0, 4);
$paketAll = Paket::semua();
$kats = Produk::kategori();

// Ambil foto pertama tiap kategori secara dinamis dari DB
$katThumb = [];
foreach ($semuaProduk as $pr) {
    $kn = $pr['kategori'] ?? 'Camilan';
    if (!isset($katThumb[$kn]) && !empty($pr['gambar'])) $katThumb[$kn] = $pr['gambar'];
}

// Hitung diskon paket terbesar secara dinamis
$maxDiskon = 0; $topPaket = null;
foreach ($paketAll as $pk) {
    $d = ($pk['normal'] > 0) ? (int)round((1 - $pk['harga'] / $pk['normal']) * 100) : 0;
    if ($d >= $maxDiskon) { $maxDiskon = $d; $topPaket = $pk; }
}

$sapaNama = $u ? $u['nama'] : 'Pelanggan';
$imgHero  = setting('gambar_hero', 'assets/img/hero.jpg');
$imgTim   = setting('gambar_tim', 'assets/img/friends.jpg');
$rst      = Ulasan::statistik();
$jmlReady = count(array_filter($semuaProduk, fn($x) => (int)$x['stok'] > 0));
// Cari jumlah terjual tertinggi agar badge Terlaris 100% nyata dari DB
$maxTerjual = 0;
foreach ($produkPilihan as $px) {
    $tpx = Produk::terjual((int)$px['id_produk']);
    if ($tpx > $maxTerjual) $maxTerjual = $tpx;
}
header_html('Beranda'); ?>

<section class="greet-row">
  <div>
    <div class="greet-hi">Halo, <?= e($sapaNama) ?></div>
    <h1 class="greet-title"><?= e(setting('promo_judul')) ?></h1>
  </div>
</section>

<div class="search-row">
  <form class="pill-search" action="<?= url('katalog.php') ?>" method="get">
    <?= icon('search', 18) ?>
    <input name="q" placeholder="Cari produk di <?= e(setting('nama_toko')) ?>..." aria-label="Cari produk">
  </form>
  <a class="sq-btn filter-btn" href="<?= url('katalog.php') ?>" aria-label="Filter katalog"><?= icon('sliders', 18) ?></a>
</div>

<section class="hero-card" id="hero-carousel">
  <div class="hc-slide camp-0 on" data-slide="0">
    <div class="hc-copy">
      <span class="hc-badge"><?= e(strtoupper(setting('estimasi_ambil'))) ?></span>
      <h2><?= e(setting('nama_toko')) ?></h2>
      <p><?= e(setting('promo_deskripsi')) ?></p>
      <a class="btn w" href="<?= url('katalog.php') ?>"><?= e(setting('label_cta_hero', 'Pesan Sekarang')) ?> <?= icon('arrow-right', 15) ?></a>
    </div>
    <div class="hc-media"><?= foto($imgHero, 'image', 'hc-img') ?></div>
  </div>
  <?php if ($topPaket): ?>
  <div class="hc-slide camp-1" data-slide="1">
    <div class="hc-copy">
      <span class="hc-badge">PAKET HEMAT</span>
      <h2><?= e($topPaket['nama']) ?><?= $maxDiskon > 0 ? ' · Hemat ' . $maxDiskon . '%' : '' ?></h2>
      <p><?= e($topPaket['deskripsi']) ?></p>
      <a class="btn w" href="<?= url('produk.php?paket=' . (int)$topPaket['id_paket']) ?>">Ambil Paket <?= icon('arrow-right', 15) ?></a>
    </div>
    <div class="hc-media"><?= foto($imgTim, 'gift', 'hc-img') ?></div>
  </div>
  <button type="button" class="hc-nav prev" aria-label="Slide sebelumnya" onclick="stepCarousel('hero-carousel',-1)"><?= icon('chev-l', 18) ?></button>
  <button type="button" class="hc-nav next" aria-label="Slide berikutnya" onclick="stepCarousel('hero-carousel',1)"><?= icon('chev-r', 18) ?></button>
  <div class="hc-dots" role="tablist">
    <button type="button" class="on" aria-label="Slide 1" onclick="goCarousel('hero-carousel',0)"></button>
    <button type="button" aria-label="Slide 2" onclick="goCarousel('hero-carousel',1)"></button>
  </div>
  <?php endif; ?>
</section>

<section class="cat-circles">
  <a class="cat-c on" href="<?= url('katalog.php') ?>">
    <span class="cat-ring"><?= foto($imgHero, 'grid', 'cat-img') ?></span>
    <small>Semua</small>
  </a>
  <?php foreach ($kats as $k): $kn = $k['kategori']; ?>
  <a class="cat-c" href="<?= url('katalog.php?kat=' . urlencode($kn)) ?>">
    <span class="cat-ring"><?= foto($katThumb[$kn] ?? null, 'image', 'cat-img') ?></span>
    <small><?= e($kn) ?></small>
  </a>
  <?php endforeach; ?>
</section>

<section class="home-sec">
  <div class="sec-head">
    <h2>Produk Populer</h2>
    <a class="view-all" href="<?= url('katalog.php') ?>">Lihat Semua <?= icon('arrow-right', 15) ?></a>
  </div>
  <div class="prod-grid">
    <?php foreach ($produkPilihan as $p):
      $link = url('produk.php?id=' . $p['id_produk']);
      $tj = Produk::terjual((int)$p['id_produk']);
      $rt = Ulasan::ringkasan((int)$p['id_produk']);
      if ($p['stok'] <= 0) { $badgeText = 'HABIS'; $badgeCls = 'b-red'; }
      elseif ($p['stok'] <= 5) { $badgeText = 'SISA ' . (int)$p['stok']; $badgeCls = 'b-yel'; }
      elseif ($maxTerjual > 0 && $tj === $maxTerjual) { $badgeText = 'TERLARIS'; $badgeCls = 'b-dark'; }
      else { $badgeText = strtoupper($p['kategori'] ?? 'CAMILAN'); $badgeCls = 'b-fire'; }
    ?>
    <article class="ecard">
      <div class="ecard-img-wrap">
        <a class="ecard-img" href="<?= $link ?>"><?= foto($p['gambar'], 'image') ?></a>
        <span class="pill-tag <?= $badgeCls ?>"><?= e($badgeText) ?></span>
        <button type="button" class="fav-btn" data-id="<?= (int)$p['id_produk'] ?>" aria-label="Simpan favorit"><?= icon('heart', 15) ?></button>
      </div>
      <div class="ecard-body">
        <a class="ecard-title" href="<?= $link ?>"><?= e($p['nama']) ?></a>
        <div class="ecard-desc"><?= e($p['deskripsi']) ?></div>
        <div class="ecard-rating"><?= stars_html($rt['avg']) ?> <span><?= $rt['jml'] ? number_format($rt['avg'], 1) . ' (' . $rt['jml'] . ')' : 'Baru' ?></span></div>
        <div class="ecard-meta-sub"><?= e($p['kategori'] ?? 'Camilan') ?> · <?= $tj ?> terjual · Stok <?= (int)$p['stok'] ?></div>
        <div class="ecard-bottom">
          <span class="ecard-price"><?= rp($p['harga']) ?></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id_produk" value="<?= $p['id_produk'] ?>"><input type="hidden" name="jumlah" value="1">
            <button class="add-fab" aria-label="Tambah ke keranjang"><?= icon('plus', 17) ?></button>
          </form>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<?php $promoAktif = array_slice(Promo::semua(true), 0, 3); if ($promoAktif): ?>
<section class="home-sec">
  <div class="sec-head">
    <h2>Promo &amp; Voucher Aktif</h2>
    <a class="view-all" href="<?= url('promo.php') ?>">Semua Promo <?= icon('arrow-right', 15) ?></a>
  </div>
  <div class="promo-strip-grid">
    <?php foreach ($promoAktif as $pi => $pm):
      $isPct = $pm['tipe'] === 'persen';
      $valBig = $isPct ? (int)$pm['nilai'] . '%' : 'Rp ' . number_format($pm['nilai'] / 1000, 0, ',', '.') . 'rb';
      $valSub = $isPct ? 'OFF' : 'HEMAT';
      $tc = 'tc-' . ($pi % 4);
    ?>
    <article class="ticket <?= $tc ?>">
      <div class="tk-stub">
        <b><?= e($valBig) ?></b>
        <small><?= $valSub ?></small>
      </div>
      <div class="tk-body">
        <div class="tk-title"><?= e($pm['judul']) ?></div>
        <div class="tk-meta">Min. <?= rp($pm['min_belanja']) ?><?php if ($pm['berlaku_sampai']): ?> · s.d. <?= e(date('d M', strtotime($pm['berlaku_sampai']))) ?><?php endif; ?></div>
        <div class="tk-foot">
          <code><?= e($pm['kode']) ?></code>
          <button type="button" class="tk-copy" onclick="copyKode('<?= e($pm['kode']) ?>')">Salin</button>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($paketAll): ?>
<section class="home-sec">
  <div class="sec-head">
    <h2>Penawaran Bundling</h2>
    <a class="view-all" href="<?= url('katalog.php?kat=Paket+Hemat') ?>">Lihat di Katalog <?= icon('arrow-right', 15) ?></a>
  </div>
  <div class="hero-card" id="bundle-carousel">
    <?php foreach ($paketAll as $bi => $pk):
      $d = ($pk['normal'] > 0) ? (int)round((1 - $pk['harga'] / $pk['normal']) * 100) : 0;
      $cIdx = ($bi + 1) % 4;
    ?>
    <div class="hc-slide camp-<?= $cIdx ?> <?= $bi === 0 ? 'on' : '' ?>" data-bslide="<?= $bi ?>">
      <div class="hc-copy">
        <span class="hc-badge"><?= $d > 0 ? 'HEMAT ' . $d . '%' : 'PAKET HEMAT' ?> · <?= $pk['stok'] > 0 ? 'STOK ' . (int)$pk['stok'] : 'HABIS' ?></span>
        <h2><?= e($pk['nama']) ?></h2>
        <p><?= e($pk['deskripsi']) ?> — <b><?= rp($pk['harga']) ?></b><?php if ($pk['normal'] > $pk['harga']): ?> <s style="opacity:.7"><?= rp($pk['normal']) ?></s><?php endif; ?></p>
        <?php if ($pk['stok'] > 0): ?>
        <a class="btn w" href="<?= url('produk.php?paket=' . (int)$pk['id_paket']) ?>">Ambil Paket <?= icon('arrow-right', 15) ?></a>
        <?php else: ?>
        <a class="btn w" href="<?= url('katalog.php?kat=Paket+Hemat') ?>">Lihat Katalog</a>
        <?php endif; ?>
      </div>
      <div class="hc-media"><?= foto($imgTim, 'gift', 'hc-img') ?></div>
    </div>
    <?php endforeach; ?>
    <?php if (count($paketAll) > 1): ?>
    <button type="button" class="hc-nav prev" aria-label="Paket sebelumnya" onclick="stepCarousel('bundle-carousel',-1)"><?= icon('chev-l', 18) ?></button>
    <button type="button" class="hc-nav next" aria-label="Paket berikutnya" onclick="stepCarousel('bundle-carousel',1)"><?= icon('chev-r', 18) ?></button>
    <div class="hc-dots" role="tablist" aria-label="Slide penawaran bundling">
      <?php foreach ($paketAll as $bi => $_): ?>
      <button type="button" class="<?= $bi === 0 ? 'on' : '' ?>" aria-label="Paket <?= $bi + 1 ?>" onclick="goCarousel('bundle-carousel',<?= $bi ?>)"></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="trust-grid">
  <a class="trust-card" href="<?= url('katalog.php?ready=1') ?>"><span class="t-ico"><?= icon('bag', 20) ?></span><div><b><?= $jmlReady ?> Produk Tersedia</b><small>Dari <?= count($semuaProduk) ?> total varian</small></div></a>
  <a class="trust-card" href="<?= url('katalog.php?kat=Paket+Hemat') ?>"><span class="t-ico"><?= icon('tag', 20) ?></span><div><b><?= count($paketAll) ?> Paket Hemat</b><small><?= $maxDiskon > 0 ? 'Hemat hingga ' . $maxDiskon . '%' : 'Pilihan bundling' ?></small></div></a>
  <a class="trust-card" href="#ulasan-terbaru"><span class="t-ico"><?= icon('star', 20) ?></span><div><b><?= $rst['jml'] ? number_format($rst['avg'], 1) . ' / 5 Rating' : 'Ulasan Baru' ?></b><small><?= $rst['jml'] ?> ulasan pelanggan</small></div></a>
  <a class="trust-card" href="<?= url('kontak.php#gerai') ?>"><span class="t-ico"><?= icon('clock', 20) ?></span><div><b><?= e(setting('estimasi_ambil')) ?></b><small><?= e(setting('jam_operasional')) ?></small></div></a>
</section>

<?php $ulasanTerbaru = Ulasan::terbaru(3); if ($ulasanTerbaru): ?>
<section class="home-sec" id="ulasan-terbaru">
  <div class="sec-head">
    <h2>Kata Pelanggan</h2>
    <a class="view-all" href="<?= url('katalog.php') ?>">Belanja Sekarang <?= icon('arrow-right', 15) ?></a>
  </div>
  <div class="rev-grid">
    <?php foreach ($ulasanTerbaru as $rv): ?>
    <a class="rev-card" href="<?= url('produk.php?id=' . (int)$rv['id_produk'] . '#ulasan') ?>">
      <div class="rev-top"><?= stars_html((float)$rv['rating'], 14) ?><small><?= e(date('d M Y', strtotime($rv['tgl_ulasan']))) ?></small></div>
      <p>"<?= e($rv['komentar']) ?>"</p>
      <div class="rev-foot"><b><?= e($rv['nama']) ?></b><span><?= e($rv['nm_produk']) ?></span></div>
    </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<script>
window._car = {};
function goCarousel(id, i){
  var box=document.getElementById(id); if(!box) return;
  var slides=box.querySelectorAll('.hc-slide'), dots=box.querySelectorAll('.hc-dots button');
  if(!slides.length) return;
  var idx=(i+slides.length)%slides.length;
  slides.forEach(function(s,k){s.classList.toggle('on',k===idx);});
  dots.forEach(function(b,k){b.classList.toggle('on',k===idx);});
  window._car[id]=idx;
}
function stepCarousel(id, delta){ goCarousel(id, (window._car[id]||0)+delta); }
['hero-carousel','bundle-carousel'].forEach(function(id, n){
  var box=document.getElementById(id); if(!box) return;
  var len=box.querySelectorAll('.hc-slide').length;
  window._car[id]=0; if(len<2) return;
  var paused=false, sx=0;
  box.addEventListener('mouseenter',function(){paused=true;});
  box.addEventListener('mouseleave',function(){paused=false;});
  box.addEventListener('touchstart',function(e){sx=e.touches[0].clientX; paused=true;},{passive:true});
  box.addEventListener('touchend',function(e){
    var dx=e.changedTouches[0].clientX-sx;
    if(Math.abs(dx)>40) stepCarousel(id, dx<0?1:-1);
    paused=false;
  },{passive:true});
  setInterval(function(){if(!paused) stepCarousel(id,1);}, n===0?5500:5000);
});
</script>
<?php footer_html();
