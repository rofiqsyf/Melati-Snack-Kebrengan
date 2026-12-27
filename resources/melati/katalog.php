<?php
require __DIR__ . '/inc/layout.php';
$u = user();
if ($u && $u['role'] === 'admin') ms_redirect('admin/index.php');
if ($u && $u['role'] === 'pemilik') ms_redirect('owner/index.php');

$q     = trim($_GET['q'] ?? '');
$kat   = trim($_GET['kat'] ?? '');
$ready = isset($_GET['ready']) && $_GET['ready'] === '1';
$min   = is_numeric($_GET['min'] ?? '') ? (float)$_GET['min'] : null;
$max   = is_numeric($_GET['max'] ?? '') ? (float)$_GET['max'] : null;
$sort  = $_GET['sort'] ?? 'terbaru';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$u) { flash('Silakan login untuk memesan.', 'err'); ms_redirect('login.php'); }
    $isPaket = isset($_POST['id_paket']);
    $err = Keranjang::tambah($u['id'], (int)($isPaket ? $_POST['id_paket'] : $_POST['id_produk']), (int)($_POST['jumlah'] ?? 1), $isPaket);
    flash($err ?? ($isPaket ? 'Paket' : 'Produk') . ' ditambahkan ke keranjang.', $err ? 'err' : 'ok');
    if (!$err && ($_POST['aksi'] ?? '') === 'beli') ms_redirect('cart.php');
    $qs = http_build_query(array_filter(['q' => $q, 'kat' => $kat, 'ready' => $ready ? '1' : '', 'min' => $min, 'max' => $max, 'sort' => $sort !== 'terbaru' ? $sort : '']));
    ms_redirect('katalog.php' . ($qs ? "?$qs" : ''));
}

$isPaketFilter = strcasecmp($kat, 'Paket Hemat') === 0;
$produk = $isPaketFilter ? [] : Produk::filter($q, $kat, $ready, $min, $max, $sort);
$paketAll = Paket::semua();
$paketList = [];
if ($kat === '' || $isPaketFilter) {
    foreach ($paketAll as $pk) {
        if ($q !== '' && stripos($pk['nama'] . ' ' . $pk['deskripsi'], $q) === false) continue;
        if ($ready && $pk['stok'] <= 0) continue;
        if ($min !== null && $min > 0 && $pk['harga'] < $min) continue;
        if ($max !== null && $max > 0 && $pk['harga'] > $max) continue;
        $paketList[] = $pk;
    }
    if ($sort === 'harga_asc') usort($paketList, fn($a, $b) => $a['harga'] <=> $b['harga']);
    elseif ($sort === 'harga_desc') usort($paketList, fn($a, $b) => $b['harga'] <=> $a['harga']);
    elseif ($sort === 'stok_desc') usort($paketList, fn($a, $b) => $b['stok'] <=> $a['stok']);
    elseif ($sort === 'nama_asc') usort($paketList, fn($a, $b) => strcmp($a['nama'], $b['nama']));
}
$kats   = Produk::kategori();
$totalSemua = array_sum(array_column($kats, 'jml')) + count($paketAll);
$totalTampil = count($produk) + count($paketList);
$hasFilter = $q !== '' || $kat !== '' || $ready || $min || $max;

function qs_with(array $over): string {
    $cur = [
        'q' => trim($_GET['q'] ?? ''),
        'kat' => trim($_GET['kat'] ?? ''),
        'ready' => ($_GET['ready'] ?? '') === '1' ? '1' : '',
        'min' => $_GET['min'] ?? '',
        'max' => $_GET['max'] ?? '',
        'sort' => $_GET['sort'] ?? '',
    ];
    foreach ($over as $k => $v) $cur[$k] = $v;
    $cur = array_filter($cur, fn($v) => $v !== '' && $v !== null);
    return url('katalog.php' . ($cur ? '?' . http_build_query($cur) : ''));
}

header_html('Katalog Produk'); ?>
<div class="page-head">
  <div><h1>Katalog produk</h1><p>Pilih camilan favorit dengan stok terpantau real-time.</p></div>
  <a class="btn small sec" href="<?= url('katalog.php?kat=Paket+Hemat') ?>">Paket Hemat</a>
</div>

<div class="shop-layout">
  <aside class="sidebar">
    <div class="sb-group">
      <div class="sb-title">Kategori</div>
      <div class="cat-list">
        <a href="<?= e(qs_with(['kat' => ''])) ?>" class="<?= $kat === '' ? 'on' : '' ?>">Semua Produk <span><?= $totalSemua ?></span></a>
        <a href="<?= e(qs_with(['kat' => 'Paket Hemat'])) ?>" class="<?= $isPaketFilter ? 'on' : '' ?>">Paket Hemat <span><?= count($paketAll) ?></span></a>
        <?php foreach ($kats as $k): ?>
          <a href="<?= e(qs_with(['kat' => $k['kategori']])) ?>" class="<?= $kat === $k['kategori'] ? 'on' : '' ?>"><?= e($k['kategori']) ?> <span><?= (int)$k['jml'] ?></span></a>
        <?php endforeach; ?>
      </div>
    </div>

    <form method="get" action="<?= url('katalog.php') ?>">
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <?php if ($kat !== ''): ?><input type="hidden" name="kat" value="<?= e($kat) ?>"><?php endif; ?>
      <?php if ($sort !== 'terbaru'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
      <div class="sb-group">
        <div class="sb-title">Ketersediaan</div>
        <label class="chk"><input type="checkbox" name="ready" value="1" <?= $ready ? 'checked' : '' ?> onchange="this.form.submit()"> Hanya stok tersedia</label>
      </div>
      <div class="sb-group">
        <div class="sb-title">Rentang Harga (Rp)</div>
        <div class="price-range">
          <input type="number" name="min" min="0" step="1000" value="<?= $min ? (int)$min : '' ?>" placeholder="Min">
          <input type="number" name="max" min="0" step="1000" value="<?= $max ? (int)$max : '' ?>" placeholder="Maks">
        </div>
      </div>
      <button class="btn small block">Terapkan</button>
      <?php if ($hasFilter): ?><a class="btn small sec block" style="margin-top:8px" href="<?= url('katalog.php') ?>">Reset</a><?php endif; ?>
    </form>
  </aside>

  <section>
    <div class="shop-bar">
      <div class="cnt">Menampilkan <b><?= $totalTampil ?></b> item<?= $kat ? ' · <b>' . e($kat) . '</b>' : '' ?><?= $q ? ' · "<b>' . e($q) . '</b>"' : '' ?></div>
      <form class="sort-form" method="get" action="<?= url('katalog.php') ?>">
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <?php if ($kat !== ''): ?><input type="hidden" name="kat" value="<?= e($kat) ?>"><?php endif; ?>
        <?php if ($ready): ?><input type="hidden" name="ready" value="1"><?php endif; ?>
        <?php if ($min): ?><input type="hidden" name="min" value="<?= (int)$min ?>"><?php endif; ?>
        <?php if ($max): ?><input type="hidden" name="max" value="<?= (int)$max ?>"><?php endif; ?>
        <label for="sort" style="margin:0">Urutkan</label>
        <select id="sort" name="sort" onchange="this.form.submit()">
          <option value="terbaru" <?= $sort === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
          <option value="harga_asc" <?= $sort === 'harga_asc' ? 'selected' : '' ?>>Harga Terendah</option>
          <option value="harga_desc" <?= $sort === 'harga_desc' ? 'selected' : '' ?>>Harga Tertinggi</option>
          <option value="stok_desc" <?= $sort === 'stok_desc' ? 'selected' : '' ?>>Stok Terbanyak</option>
          <option value="nama_asc" <?= $sort === 'nama_asc' ? 'selected' : '' ?>>Nama A–Z</option>
        </select>
      </form>
    </div>

    <?php if ($hasFilter): ?>
    <div class="chips">
      <?php if ($q !== ''): ?><a class="chip" href="<?= e(qs_with(['q' => ''])) ?>">Cari: <?= e($q) ?> <?= icon('x', 12) ?></a><?php endif; ?>
      <?php if ($kat !== ''): ?><a class="chip" href="<?= e(qs_with(['kat' => ''])) ?>"><?= e($kat) ?> <?= icon('x', 12) ?></a><?php endif; ?>
      <?php if ($ready): ?><a class="chip" href="<?= e(qs_with(['ready' => ''])) ?>">Stok tersedia <?= icon('x', 12) ?></a><?php endif; ?>
      <?php if ($min): ?><a class="chip" href="<?= e(qs_with(['min' => ''])) ?>">Min <?= rp($min) ?> <?= icon('x', 12) ?></a><?php endif; ?>
      <?php if ($max): ?><a class="chip" href="<?= e(qs_with(['max' => ''])) ?>">Maks <?= rp($max) ?> <?= icon('x', 12) ?></a><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($produk || $paketList): ?>
    <div class="prod-grid">
      <?php foreach ($paketList as $pk):
        $d = ($pk['normal'] > 0) ? (int)round((1 - $pk['harga'] / $pk['normal']) * 100) : 0;
        $pkLink = url('produk.php?paket=' . (int)$pk['id_paket']);
      ?>
      <article class="ecard <?= $pk['stok'] <= 0 ? 'soldout' : '' ?>">
        <div class="ecard-img-wrap">
          <a class="ecard-img" href="<?= $pkLink ?>"><?= foto(setting('gambar_tim', 'assets/img/friends.jpg'), 'gift') ?></a>
          <span class="pill-tag b-fire"><?= $d > 0 ? 'HEMAT ' . $d . '%' : 'PAKET' ?></span>
        </div>
        <div class="ecard-body">
          <a class="ecard-title" href="<?= $pkLink ?>"><?= e($pk['nama']) ?></a>
          <div class="ecard-desc"><?= e($pk['deskripsi']) ?></div>
          <div class="ecard-meta-sub">Paket Hemat · Stok <?= (int)$pk['stok'] ?></div>
          <div class="ecard-bottom">
            <div><span class="ecard-price"><?= rp($pk['harga']) ?></span><?php if ($pk['normal'] > $pk['harga']): ?> <s class="muted" style="font-size:.76rem"><?= rp($pk['normal']) ?></s><?php endif; ?></div>
            <?php if ($pk['stok'] > 0): ?>
            <form method="post" class="inline-add"><?= csrf_field() ?><input type="hidden" name="id_paket" value="<?= (int)$pk['id_paket'] ?>">
              <input type="number" name="jumlah" value="1" min="1" max="<?= (int)$pk['stok'] ?>" aria-label="Jumlah" class="mini-qty">
              <button class="add-fab" aria-label="Tambah paket ke keranjang"><?= icon('plus', 17) ?></button>
            </form>
            <?php else: ?>
            <span class="tag red">Habis</span>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
      <?php foreach ($produk as $p): $link = url('produk.php?id=' . $p['id_produk']); $rt = Ulasan::ringkasan((int)$p['id_produk']); ?>
      <article class="ecard <?= $p['stok'] <= 0 ? 'soldout' : '' ?>">
        <div class="ecard-img-wrap">
          <a class="ecard-img" href="<?= $link ?>"><?= foto($p['gambar'], 'image') ?></a>
          <?php if ($p['stok'] <= 0): ?><span class="pill-tag b-red">HABIS</span>
          <?php elseif ($p['stok'] <= 5): ?><span class="pill-tag b-yel">SISA <?= (int)$p['stok'] ?></span>
          <?php else: ?><span class="pill-tag b-dark"><?= e($p['kategori'] ?? 'Camilan') ?></span><?php endif; ?>
          <button type="button" class="fav-btn" data-id="<?= (int)$p['id_produk'] ?>" aria-label="Simpan favorit"><?= icon('heart', 15) ?></button>
        </div>
        <div class="ecard-body">
          <a class="ecard-title" href="<?= $link ?>"><?= e($p['nama']) ?></a>
          <div class="ecard-desc"><?= e($p['deskripsi']) ?></div>
          <div class="ecard-rating"><?= stars_html($rt['avg']) ?> <span><?= $rt['jml'] ? number_format($rt['avg'], 1) . ' (' . $rt['jml'] . ')' : 'Baru' ?></span></div>
          <div class="ecard-meta-sub"><?= e($p['kategori'] ?? 'Camilan') ?> · Stok <?= (int)$p['stok'] ?></div>
          <div class="ecard-bottom">
            <span class="ecard-price"><?= rp($p['harga']) ?></span>
            <?php if ($p['stok'] > 0): ?>
            <form method="post" class="inline-add"><?= csrf_field() ?><input type="hidden" name="id_produk" value="<?= $p['id_produk'] ?>">
              <input type="number" name="jumlah" value="1" min="1" max="<?= $p['stok'] ?>" aria-label="Jumlah" class="mini-qty">
              <button class="add-fab" aria-label="Tambah ke keranjang"><?= icon('plus', 17) ?></button>
            </form>
            <?php else: ?>
            <a class="btn small sec" href="<?= $link ?>">Detail</a>
            <?php endif; ?>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="card empty-state">
      <h3>Produk tidak ditemukan</h3>
      <p class="muted">Coba ubah kata kunci pencarian atau hapus beberapa filter.</p>
      <a class="btn small" href="<?= url('katalog.php') ?>">Tampilkan Semua</a>
    </div>
    <?php endif; ?>
  </section>
</div>
<?php footer_html();
