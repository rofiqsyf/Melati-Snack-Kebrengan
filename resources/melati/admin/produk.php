<?php
require __DIR__ . '/../inc/layout.php';
require_role('admin');
$edit = null;

function upload_foto_produk(?array $file): array {
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, 'Gagal mengunggah gambar produk.'];
    $mime = mime_content_type($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || $file['size'] > 2 * 1024 * 1024) return [null, 'Foto produk harus JPG/PNG/WEBP maksimal 2 MB.'];
    $dir = BASE_DIR . '/assets/img/uploads';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $name = 'prod_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return [null, 'Tidak dapat menyimpan gambar produk.'];
    return ['assets/img/uploads/' . $name, null];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($a === 'hapus') {
        if (Produk::hapus($id)) flash('Produk dihapus.');
        else flash('Produk tidak dapat dihapus karena sudah ada di riwayat pesanan atau paket. Set stok 0 sebagai gantinya.', 'err');
    } elseif ($a === 'simpan') {
        $err = Produk::validasi($_POST);
        [$gambar, $gErr] = upload_foto_produk($_FILES['gambar'] ?? null);
        if ($gErr) $err[] = $gErr;
        if ($err) { flash(implode(' ', $err), 'err'); $edit = $_POST + ['id_produk' => $id]; }
        else {
            if ($id) { Produk::ubah($id, $_POST, $gambar); flash('Produk diperbarui.'); }
            else { Produk::tambah($_POST, $gambar); flash('Produk ditambahkan.'); }
        }
    }
    if (!$edit) ms_redirect('admin/produk.php');
}
if (!$edit && isset($_GET['edit'])) $edit = Produk::cari((int)$_GET['edit']);

$semua = Produk::semua();
$kats  = Produk::kategori();
$qFilter = trim($_GET['q'] ?? '');
$kFilter = trim($_GET['kat'] ?? '');
$daftar = array_filter($semua, function ($p) use ($qFilter, $kFilter) {
    if ($kFilter !== '' && ($p['kategori'] ?? '') !== $kFilter) return false;
    if ($qFilter !== '' && stripos($p['nama'] . ' ' . $p['deskripsi'] . ' ' . ($p['kategori'] ?? ''), $qFilter) === false) return false;
    return true;
});

$jmlAman = count(array_filter($semua, fn($p) => (int)$p['stok'] > 5));
$jmlLow  = count(array_filter($semua, fn($p) => (int)$p['stok'] > 0 && (int)$p['stok'] <= 5));
$jmlOut  = count(array_filter($semua, fn($p) => (int)$p['stok'] <= 0));

header_html('Kelola Produk'); ?>
<div class="page-head">
  <div><h1>Kelola produk.</h1><p>Tambah, perbarui, atur kategori, foto, dan ketersediaan stok katalog.</p></div>
  <a class="btn small sec" href="<?= url('admin/paket.php') ?>">Kelola Paket</a>
</div>

<div class="stats">
  <div class="stat"><span>Total Produk</span><b><?= count($semua) ?></b></div>
  <div class="stat"><span>Stok Aman</span><b><?= $jmlAman ?></b></div>
  <div class="stat"><span>Stok Menipis</span><b><?= $jmlLow ?></b></div>
  <div class="stat"><span>Stok Habis</span><b><?= $jmlOut ?></b></div>
</div>

<div class="adm-prod-layout">
  <aside class="card adm-prod-form">
    <div class="sec-head" style="margin-bottom:8px">
      <h2 style="margin:0"><?= $edit ? 'Ubah Produk #' . (int)$edit['id_produk'] : 'Tambah Produk Baru' ?></h2>
      <?php if ($edit): ?><a class="btn small sec" href="<?= url('admin/produk.php') ?>">Batal</a><?php endif; ?>
    </div>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" value="<?= (int)($edit['id_produk'] ?? 0) ?>">

      <label>Nama Produk</label>
      <input name="nama" value="<?= e($edit['nama'] ?? '') ?>" placeholder="mis. Keripik Pisang Cokelat" required>

      <label>Kategori</label>
      <input name="kategori" list="kat-list" value="<?= e($edit['kategori'] ?? '') ?>" placeholder="mis. Keripik" required>
      <datalist id="kat-list"><?php foreach ($kats as $kt): ?><option value="<?= e($kt['kategori']) ?>"><?php endforeach; ?></datalist>

      <div class="row">
        <div><label>Harga (Rp)</label><input type="number" step="100" min="1" name="harga" value="<?= e($edit['harga'] ?? '') ?>" placeholder="15000" required></div>
        <div><label>Stok</label><input type="number" min="0" name="stok" value="<?= e($edit['stok'] ?? '') ?>" placeholder="20" required></div>
      </div>

      <label>Deskripsi</label>
      <textarea name="deskripsi" rows="3" placeholder="Jelaskan rasa, berat, atau keunggulan produk..."><?= e($edit['deskripsi'] ?? '') ?></textarea>

      <label>Foto Produk (JPG/PNG/WEBP, maks 2 MB)</label>
      <input type="file" name="gambar" accept="image/jpeg,image/png,image/webp" onchange="previewProdImg(this)">
      <div class="prod-preview" id="prod-preview">
        <?php if (!empty($edit['gambar']) && file_exists(BASE_DIR . '/' . $edit['gambar'])): ?>
          <img src="<?= e(img_url($edit['gambar'])) ?>" alt="Preview">
        <?php else: ?>
          <span class="muted" style="font-size:.8rem">Pratinjau foto akan tampil di sini</span>
        <?php endif; ?>
      </div>

      <p style="margin:14px 0 0"><button class="btn fire block" type="submit"><?= $edit ? 'Simpan Perubahan' : 'Tambah Produk' ?></button></p>
    </form>
  </aside>

  <section class="card adm-prod-list">
    <div class="adm-toolbar">
      <form method="get" class="adm-search-form">
        <?php if ($kFilter !== ''): ?><input type="hidden" name="kat" value="<?= e($kFilter) ?>"><?php endif; ?>
        <input name="q" value="<?= e($qFilter) ?>" placeholder="Cari nama atau deskripsi produk...">
        <button class="btn small" type="submit">Cari</button>
      </form>
      <span class="muted" style="font-size:.82rem;white-space:nowrap"><b><?= count($daftar) ?></b> ditampilkan</span>
    </div>

    <div class="notif-tabs" style="margin-bottom:14px">
      <a href="<?= url('admin/produk.php') ?>" class="<?= $kFilter === '' ? 'on' : '' ?>">Semua</a>
      <?php foreach ($kats as $kt): ?>
        <a href="<?= url('admin/produk.php?kat=' . urlencode($kt['kategori'])) ?>" class="<?= $kFilter === $kt['kategori'] ? 'on' : '' ?>"><?= e($kt['kategori']) ?> <span><?= (int)$kt['jml'] ?></span></a>
      <?php endforeach; ?>
    </div>

    <?php if ($daftar): ?>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Produk</th><th class="r">Harga</th><th class="r">Stok</th><th class="r">Aksi</th></tr>
        <?php foreach ($daftar as $p):
          $stk = (int)$p['stok'];
          $stkCls = $stk <= 0 ? 'red' : ($stk <= 5 ? 'amber' : 'green');
          $stkLbl = $stk <= 0 ? 'Habis' : ($stk <= 5 ? "Sisa $stk" : $stk);
        ?>
        <tr>
          <td>
            <div class="prod-cell">
              <?= foto($p['gambar'], 'image', 'prod-thumb') ?>
              <div class="prod-cell-txt">
                <div class="prod-cell-top"><b><?= e($p['nama']) ?></b> <span class="tag gray"><?= e($p['kategori'] ?? 'Camilan') ?></span></div>
                <div class="prod-cell-desc"><?= e($p['deskripsi'] ?: 'Belum ada deskripsi.') ?></div>
              </div>
            </div>
          </td>
          <td class="r" style="white-space:nowrap"><b><?= rp($p['harga']) ?></b></td>
          <td class="r"><span class="tag <?= $stkCls ?>"><?= $stkLbl ?></span></td>
          <td class="r">
            <div class="tbl-acts">
              <a class="btn small sec" href="?edit=<?= $p['id_produk'] ?>">Ubah</a>
              <form method="post" style="margin:0" onsubmit="return confirm('Hapus produk <?= e(addslashes($p['nama'])) ?>?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $p['id_produk'] ?>"><button class="btn small danger">Hapus</button></form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:36px 16px">
      <h3>Produk tidak ditemukan</h3>
      <p class="muted">Coba ubah kata kunci pencarian atau pilih kategori lain.</p>
      <a class="btn small sec" href="<?= url('admin/produk.php') ?>">Reset Filter</a>
    </div>
    <?php endif; ?>
  </section>
</div>

<script>
function previewProdImg(inp){
  var box=document.getElementById('prod-preview');
  if(!inp.files || !inp.files[0]) return;
  var r=new FileReader();
  r.onload=function(e){ box.innerHTML='<img src="'+e.target.result+'" alt="Preview">'; };
  r.readAsDataURL(inp.files[0]);
}
</script>
<?php footer_html();
