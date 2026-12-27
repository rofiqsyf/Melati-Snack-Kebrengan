<?php
require __DIR__ . '/../inc/layout.php';
require_role('admin');
$edit = null;
$semuaProduk = Produk::semua();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($a === 'hapus') {
        if (Paket::hapus($id)) flash('Paket dihapus.');
        else flash('Paket sudah ada di riwayat pesanan, sehingga dinonaktifkan agar riwayat tetap utuh.');
    } elseif ($a === 'simpan') {
        $err = Paket::simpan($id, $_POST, $_POST['qty'] ?? []);
        if ($err) { flash($err, 'err'); $edit = $_POST + ['id_paket' => $id, 'items' => []]; }
        else flash($id ? 'Paket diperbarui.' : 'Paket ditambahkan.');
    }
    if (!$edit) ms_redirect('admin/paket.php');
}
if (!$edit && isset($_GET['edit'])) $edit = Paket::cari((int)$_GET['edit']);
$qtyMap = [];
if ($edit && !empty($edit['items'])) {
    foreach ($edit['items'] as $it) $qtyMap[$it['id_produk']] = (int)$it['qty'];
} elseif ($edit && isset($_POST['qty'])) {
    $qtyMap = array_map('intval', $_POST['qty']);
}

$semuaPaket = Paket::semua(false);
$statusF = $_GET['status'] ?? '';
$qF = trim($_GET['q'] ?? '');
$daftar = array_filter($semuaPaket, function ($k) use ($statusF, $qF) {
    if ($statusF === 'aktif' && !(int)$k['aktif']) return false;
    if ($statusF === 'nonaktif' && (int)$k['aktif']) return false;
    if ($qF !== '' && stripos($k['nama'] . ' ' . $k['deskripsi'], $qF) === false) return false;
    return true;
});

$jmlAktif = count(array_filter($semuaPaket, fn($k) => (int)$k['aktif']));
$jmlReady = count(array_filter($semuaPaket, fn($k) => (int)$k['aktif'] && (int)$k['stok'] > 0));
$maxDiskon = 0;
foreach ($semuaPaket as $k) {
    if ($k['normal'] > 0) $maxDiskon = max($maxDiskon, (int)round((1 - $k['harga'] / $k['normal']) * 100));
}

header_html('Kelola Paket'); ?>
<div class="page-head">
  <div><h1>Kelola paket hemat.</h1><p>Atur bundling produk, harga hemat, serta status tampil di Beranda dan Katalog.</p></div>
  <a class="btn small sec" href="<?= url('admin/produk.php') ?>">Kelola Produk</a>
</div>

<div class="stats">
  <div class="stat"><span>Total Paket</span><b><?= count($semuaPaket) ?></b></div>
  <div class="stat"><span>Paket Aktif</span><b><?= $jmlAktif ?></b></div>
  <div class="stat"><span>Stok Tersedia</span><b><?= $jmlReady ?></b></div>
  <div class="stat"><span>Diskon Tertinggi</span><b><?= $maxDiskon ?>%</b></div>
</div>

<div class="adm-prod-layout">
  <aside class="card adm-prod-form">
    <div class="sec-head" style="margin-bottom:8px">
      <h2 style="margin:0"><?= $edit ? 'Ubah Paket #' . (int)$edit['id_paket'] : 'Tambah Paket Baru' ?></h2>
      <?php if ($edit): ?><a class="btn small sec" href="<?= url('admin/paket.php') ?>">Batal</a><?php endif; ?>
    </div>
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" value="<?= (int)($edit['id_paket'] ?? 0) ?>">

      <label>Nama Paket</label>
      <input name="nama" value="<?= e($edit['nama'] ?? '') ?>" placeholder="mis. Paket Arisan" required>

      <div class="row">
        <div><label>Harga Paket (Rp)</label><input type="number" step="500" min="1" id="pk-harga" name="harga" value="<?= e($edit['harga'] ?? '') ?>" placeholder="25000" required></div>
        <div>
          <label style="margin-top:34px;display:flex;align-items:center;gap:8px;cursor:pointer">
            <input type="checkbox" name="aktif" style="width:auto;margin:0" <?= !isset($edit['aktif']) || $edit['aktif'] ? 'checked' : '' ?>> Aktifkan
          </label>
        </div>
      </div>

      <label>Deskripsi</label>
      <textarea name="deskripsi" rows="2" placeholder="Deskripsi singkat isi &amp; keunggulan paket..."><?= e($edit['deskripsi'] ?? '') ?></textarea>

      <label>Komposisi Produk (isi qty &gt; 0)</label>
      <div class="tw" style="box-shadow:none;margin-top:6px;max-height:260px;overflow-y:auto">
        <table>
          <tr><th>Produk</th><th class="r">Stok</th><th style="width:74px" class="r">Qty</th></tr>
          <?php foreach ($semuaProduk as $pr): ?>
          <tr>
            <td style="padding:8px 10px">
              <b style="font-size:.84rem"><?= e($pr['nama']) ?></b>
              <div class="muted" style="font-size:.73rem"><?= rp($pr['harga']) ?></div>
            </td>
            <td class="r" style="padding:8px 8px;font-size:.8rem"><?= (int)$pr['stok'] ?></td>
            <td style="padding:6px 8px"><input type="number" min="0" class="pk-qty" data-harga="<?= (float)$pr['harga'] ?>" data-stok="<?= (int)$pr['stok'] ?>" name="qty[<?= $pr['id_produk'] ?>]" value="<?= (int)($qtyMap[$pr['id_produk']] ?? 0) ?>" style="padding:5px 6px;font-size:.84rem;text-align:center"></td>
          </tr>
          <?php endforeach; ?>
        </table>
      </div>

      <div id="pk-calc" class="hint" style="margin-top:12px;font-size:.8rem">Pilih minimal 1 produk untuk melihat simulasi harga normal &amp; hemat.</div>
      <p style="margin:14px 0 0"><button class="btn fire block" type="submit"><?= $edit ? 'Simpan Perubahan' : 'Simpan Paket' ?></button></p>
    </form>
  </aside>

  <section class="card adm-prod-list">
    <div class="adm-toolbar">
      <form method="get" class="adm-search-form">
        <?php if ($statusF !== ''): ?><input type="hidden" name="status" value="<?= e($statusF) ?>"><?php endif; ?>
        <input name="q" value="<?= e($qF) ?>" placeholder="Cari nama atau deskripsi paket...">
        <button class="btn small" type="submit">Cari</button>
      </form>
      <span class="muted" style="font-size:.82rem;white-space:nowrap"><b><?= count($daftar) ?></b> paket</span>
    </div>

    <div class="notif-tabs" style="margin-bottom:14px">
      <a href="<?= url('admin/paket.php') ?>" class="<?= $statusF === '' ? 'on' : '' ?>">Semua <span><?= count($semuaPaket) ?></span></a>
      <a href="<?= url('admin/paket.php?status=aktif') ?>" class="<?= $statusF === 'aktif' ? 'on' : '' ?>">Aktif <span><?= $jmlAktif ?></span></a>
      <a href="<?= url('admin/paket.php?status=nonaktif') ?>" class="<?= $statusF === 'nonaktif' ? 'on' : '' ?>">Nonaktif <span><?= count($semuaPaket) - $jmlAktif ?></span></a>
    </div>

    <?php if ($daftar): ?>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Paket</th><th>Isi Komposisi</th><th class="r">Harga</th><th class="r">Stok</th><th>Status</th><th class="r">Aksi</th></tr>
        <?php foreach ($daftar as $k):
          $d = $k['normal'] > 0 ? (int)round((1 - $k['harga'] / $k['normal']) * 100) : 0;
          $stk = (int)$k['stok'];
          $stkCls = $stk <= 0 ? 'red' : ($stk <= 3 ? 'amber' : 'green');
        ?>
        <tr>
          <td>
            <b style="font-family:var(--hf);color:var(--ink)"><?= e($k['nama']) ?></b>
            <div class="prod-cell-desc"><?= e($k['deskripsi'] ?: 'Belum ada deskripsi.') ?></div>
          </td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <?php foreach ($k['items'] as $it): ?>
                <span class="tag gray" style="font-weight:600"><?= e($it['nama']) ?> × <?= (int)$it['qty'] ?></span>
              <?php endforeach; ?>
            </div>
          </td>
          <td class="r" style="white-space:nowrap">
            <b><?= rp($k['harga']) ?></b>
            <?php if ($k['normal'] > $k['harga']): ?>
              <div class="muted" style="font-size:.74rem"><s><?= rp($k['normal']) ?></s><?php if ($d > 0): ?> · <span style="color:var(--ok);font-weight:700">-<?= $d ?>%</span><?php endif; ?></div>
            <?php endif; ?>
          </td>
          <td class="r"><span class="tag <?= $stkCls ?>"><?= $stk <= 0 ? 'Habis' : $stk ?></span></td>
          <td><?= $k['aktif'] ? '<span class="tag green">Aktif</span>' : '<span class="tag gray">Nonaktif</span>' ?></td>
          <td class="r">
            <div class="tbl-acts">
              <a class="btn small sec" href="?edit=<?= $k['id_paket'] ?>">Ubah</a>
              <form method="post" style="margin:0" onsubmit="return confirm('Hapus paket <?= e(addslashes($k['nama'])) ?>?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $k['id_paket'] ?>"><button class="btn small danger">Hapus</button></form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:36px 16px">
      <h3>Paket tidak ditemukan</h3>
      <p class="muted">Coba ubah filter atau tambahkan paket hemat baru di panel kiri.</p>
      <a class="btn small sec" href="<?= url('admin/paket.php') ?>">Reset Filter</a>
    </div>
    <?php endif; ?>
  </section>
</div>

<script>
(function(){
  var hEl=document.getElementById('pk-harga'), box=document.getElementById('pk-calc');
  function fmt(n){ return 'Rp '+Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,'.'); }
  function calc(){
    var norm=0, stk=null, ada=false;
    document.querySelectorAll('.pk-qty').forEach(function(inp){
      var q=parseInt(inp.value,10)||0;
      if(q>0){
        ada=true;
        norm += q * (parseFloat(inp.dataset.harga)||0);
        var s = Math.floor((parseInt(inp.dataset.stok,10)||0)/q);
        stk = (stk===null) ? s : Math.min(stk,s);
      }
    });
    if(!ada){ box.innerHTML='Pilih minimal 1 produk untuk melihat simulasi harga normal &amp; hemat.'; return; }
    var h = parseFloat(hEl.value)||0;
    var diff = norm - h;
    var pct = (norm>0 && h>0) ? Math.round((1 - h/norm)*100) : 0;
    var info = 'Harga normal: <b>'+fmt(norm)+'</b> · Estimasi stok paket: <b>'+stk+'</b>';
    if(h>0){
      info += diff>0 ? '<br>Hemat: <b style="color:var(--ok)">'+fmt(diff)+' ('+pct+'%)</b>' : '<br><span style="color:var(--er)">Harga paket lebih tinggi/sama dengan harga normal.</span>';
    }
    box.innerHTML=info;
  }
  document.querySelectorAll('.pk-qty').forEach(function(i){ i.addEventListener('input',calc); i.addEventListener('change',calc); });
  hEl.addEventListener('input',calc);
  calc();
})();
</script>
<?php footer_html();
