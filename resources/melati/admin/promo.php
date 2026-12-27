<?php
require __DIR__ . '/../inc/layout.php';
require_role('admin');
$edit = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? ''; $id = (int)($_POST['id_promo'] ?? 0);
    if ($a === 'hapus') { Promo::hapus($id); flash('Promo dihapus.'); ms_redirect('admin/promo.php'); }
    if ($a === 'simpan') {
        $tipeP = $_POST['tipe'] ?? 'persen';
        $nilaiP = (float)($_POST['nilai'] ?? 0);
        if ($tipeP === 'persen' && $nilaiP > 50) {
            flash('Batas maksimal diskon persen yang dapat dibuat Admin adalah 50%.', 'err');
            $edit = $_POST + ['id_promo' => $id];
        } else {
            $err = Promo::simpan($id, $_POST);
            if ($err) { flash($err, 'err'); $edit = $_POST + ['id_promo' => $id]; }
            else { flash($id ? 'Campaign promo diperbarui.' : 'Campaign promo ditambahkan.'); ms_redirect('admin/promo.php'); }
        }
    }
}
if (!$edit && isset($_GET['edit'])) $edit = Promo::cari((int)$_GET['edit']);

$semua = Promo::semua(false);
$stF = $_GET['status'] ?? '';
$qF = trim($_GET['q'] ?? '');
$daftar = array_filter($semua, function ($p) use ($stF, $qF) {
    if ($stF === 'aktif' && !(int)$p['aktif']) return false;
    if ($stF === 'nonaktif' && (int)$p['aktif']) return false;
    if ($qF !== '' && stripos($p['kode'] . ' ' . $p['judul'] . ' ' . $p['deskripsi'], $qF) === false) return false;
    return true;
});

$jmlAktif = count(array_filter($semua, fn($p) => (int)$p['aktif']));
$totPakai = array_sum(array_column($semua, 'terpakai'));
$sisaKuota = 0;
foreach ($semua as $p) if ((int)$p['kuota'] > 0) $sisaKuota += max(0, (int)$p['kuota'] - (int)$p['terpakai']);

header_html('Kelola Promo'); ?>
<div class="page-head">
  <div><h1>Kelola promo &amp; campaign.</h1><p>Atur kode voucher, tipe diskon, kuota, dan masa berlaku campaign.</p></div>
  <a class="btn small sec" href="<?= url('promo.php') ?>">Pratinjau Pelanggan</a>
</div>

<div class="stats">
  <div class="stat"><span>Total Campaign</span><b><?= count($semua) ?></b></div>
  <div class="stat"><span>Campaign Aktif</span><b><?= $jmlAktif ?></b></div>
  <div class="stat"><span>Total Terpakai</span><b><?= $totPakai ?></b></div>
  <div class="stat"><span>Sisa Kuota</span><b><?= $sisaKuota ?></b></div>
</div>

<div class="adm-prod-layout">
  <aside class="card adm-prod-form">
    <div class="sec-head" style="margin-bottom:8px">
      <h2 style="margin:0"><?= $edit ? 'Ubah Campaign #' . (int)$edit['id_promo'] : 'Tambah Campaign' ?></h2>
      <?php if ($edit): ?><a class="btn small sec" href="<?= url('admin/promo.php') ?>">Batal</a><?php endif; ?>
    </div>
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id_promo" value="<?= (int)($edit['id_promo'] ?? 0) ?>">

      <label>Kode Voucher</label>
      <input name="kode" value="<?= e($edit['kode'] ?? '') ?>" placeholder="mis. MELATI15" style="text-transform:uppercase" required>

      <label>Judul Campaign</label>
      <input name="judul" value="<?= e($edit['judul'] ?? '') ?>" placeholder="Diskon 15% Spesial" required>

      <label>Sistem Voucher</label>
      <select name="mode">
        <option value="kuota" <?= ($edit['mode'] ?? 'kuota') === 'kuota' ? 'selected' : '' ?>>Berbasis Kuota (sisa kuantitas)</option>
        <option value="klaim" <?= ($edit['mode'] ?? '') === 'klaim' ? 'selected' : '' ?>>Klaim Voucher (1x pakai per akun)</option>
      </select>

      <div class="row">
        <div><label>Tipe</label><select name="tipe"><option value="persen" <?= ($edit['tipe'] ?? '') === 'persen' ? 'selected' : '' ?>>Persen (%)</option><option value="nominal" <?= ($edit['tipe'] ?? '') === 'nominal' ? 'selected' : '' ?>>Nominal (Rp)</option><option value="ongkir" <?= ($edit['tipe'] ?? '') === 'ongkir' ? 'selected' : '' ?>>Gratis Ongkir (Rp)</option></select></div>
        <div><label>Nilai Diskon</label><input type="number" step="100" min="1" name="nilai" value="<?= e($edit['nilai'] ?? '') ?>" required></div>
      </div>

      <label>Wilayah Berlaku <span class="muted" style="font-weight:400">(opsional — pilih dari Kab. Wonosobo di bawah atau ketik manual)</span></label>
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px">
        <button type="button" class="btn small sec" style="padding:4px 9px;font-size:.74rem" onclick="addAdmWil('Wonosobo')">+ Kab. Wonosobo</button>
        <select id="adm-kec" style="width:auto;padding:4px 8px;font-size:.78rem"><option value="">+ Kecamatan</option></select>
        <select id="adm-desa" style="width:auto;padding:4px 8px;font-size:.78rem" disabled><option value="">+ Desa</option></select>
      </div>
      <input id="adm-wil-inp" name="wilayah" value="<?= e($edit['wilayah'] ?? '') ?>" placeholder="Kosongkan jika berlaku untuk semua wilayah">
      <script>
      (function(){
        var API='https://www.emsifa.com/api-wilayah-indonesia/api';
        var ks=document.getElementById('adm-kec'), ds=document.getElementById('adm-desa'), inp=document.getElementById('adm-wil-inp');
        function ttl(s){ return String(s||'').toLowerCase().replace(/\b\w/g,function(c){return c.toUpperCase();}); }
        window.addAdmWil=function(nm){
          if(!nm) return;
          var cur=inp.value.trim();
          if(!cur){ inp.value=nm; return; }
          var arr=cur.split(',').map(function(x){return x.trim().toLowerCase();});
          if(arr.indexOf(nm.toLowerCase())===-1) inp.value=cur+', '+nm;
        };
        fetch(API+'/districts/3307.json').then(function(r){return r.json();}).then(function(list){
          list.forEach(function(k){
            var o=document.createElement('option'); o.value=ttl(k.name); o.dataset.id=k.id; o.textContent='Kec. '+ttl(k.name); ks.appendChild(o);
          });
        }).catch(function(){});
        ks.addEventListener('change',function(){
          var o=ks.options[ks.selectedIndex], id=o?(o.dataset.id||''):'';
          if(ks.value) addAdmWil(ks.value);
          ds.innerHTML='<option value="">+ Desa</option>'; ds.disabled=true;
          if(!id) return;
          fetch(API+'/villages/'+encodeURIComponent(id)+'.json').then(function(r){return r.json();}).then(function(list){
            list.forEach(function(d){
              var od=document.createElement('option'); od.value=ttl(d.name); od.textContent=ttl(d.name); ds.appendChild(od);
            });
            ds.disabled=false;
          }).catch(function(){});
        });
        ds.addEventListener('change',function(){ if(ds.value) addAdmWil(ds.value); });
      })();
      </script>

      <div class="row">
        <div><label>Min. Belanja</label><input type="number" step="1000" min="0" name="min_belanja" value="<?= e($edit['min_belanja'] ?? 0) ?>"></div>
        <div><label>Maks. Diskon</label><input type="number" step="1000" min="0" name="maks_diskon" value="<?= e($edit['maks_diskon'] ?? 0) ?>"></div>
      </div>

      <div class="row">
        <div><label>Kuota (0=bebas)</label><input type="number" min="0" name="kuota" value="<?= e($edit['kuota'] ?? 100) ?>"></div>
        <div><label>Berlaku Sampai</label><input type="date" name="berlaku_sampai" value="<?= e($edit['berlaku_sampai'] ?? date('Y-m-d', strtotime('+30 day'))) ?>"></div>
      </div>

      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-top:12px">
        <input type="checkbox" name="aktif" style="width:auto;margin:0" <?= !isset($edit['aktif']) || $edit['aktif'] ? 'checked' : '' ?>> Aktifkan Campaign
      </label>

      <label>Deskripsi</label>
      <textarea name="deskripsi" rows="2" placeholder="Syarat &amp; keterangan singkat..."><?= e($edit['deskripsi'] ?? '') ?></textarea>

      <p style="margin:14px 0 0"><button class="btn fire block" type="submit"><?= $edit ? 'Simpan Perubahan' : 'Tambah Campaign' ?></button></p>
    </form>
  </aside>

  <section class="card adm-prod-list">
    <div class="adm-toolbar">
      <form method="get" class="adm-search-form">
        <?php if ($stF !== ''): ?><input type="hidden" name="status" value="<?= e($stF) ?>"><?php endif; ?>
        <input name="q" value="<?= e($qF) ?>" placeholder="Cari kode atau judul campaign...">
        <button class="btn small" type="submit">Cari</button>
      </form>
      <span class="muted" style="font-size:.82rem;white-space:nowrap"><b><?= count($daftar) ?></b> campaign</span>
    </div>

    <div class="notif-tabs" style="margin-bottom:14px">
      <a href="<?= url('admin/promo.php') ?>" class="<?= $stF === '' ? 'on' : '' ?>">Semua <span><?= count($semua) ?></span></a>
      <a href="<?= url('admin/promo.php?status=aktif') ?>" class="<?= $stF === 'aktif' ? 'on' : '' ?>">Aktif <span><?= $jmlAktif ?></span></a>
      <a href="<?= url('admin/promo.php?status=nonaktif') ?>" class="<?= $stF === 'nonaktif' ? 'on' : '' ?>">Nonaktif <span><?= count($semua) - $jmlAktif ?></span></a>
    </div>

    <?php if ($daftar): ?>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Campaign</th><th>Diskon</th><th class="r">Kuota</th><th>Status</th><th class="r">Aksi</th></tr>
        <?php foreach ($daftar as $p):
          $exp = !empty($p['berlaku_sampai']) ? date('d M Y', strtotime($p['berlaku_sampai'])) : '-';
        ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <span class="tag orange"><code><?= e($p['kode']) ?></code></span>
              <span class="tag <?= ($p['mode'] ?? 'kuota') === 'klaim' ? 'blue' : 'gray' ?>" style="font-size:.66rem"><?= ($p['mode'] ?? 'kuota') === 'klaim' ? 'Klaim 1x' : 'Kuota' ?></span>
              <b style="font-family:var(--hf);color:var(--ink)"><?= e($p['judul']) ?></b>
            </div>
            <div class="prod-cell-desc"><?= e($p['deskripsi']) ?> · Min. <?= rp($p['min_belanja']) ?> · s.d. <?= e($exp) ?><?= !empty($p['wilayah']) ? ' · Wilayah: <b>' . e($p['wilayah']) . '</b>' : '' ?></div>
          </td>
          <td style="white-space:nowrap"><b><?= $p['tipe'] === 'ongkir' ? 'Ongkir ' . rp($p['nilai']) : ($p['tipe'] === 'persen' ? (int)$p['nilai'] . '%' : rp($p['nilai'])) ?></b><?php if ($p['tipe'] === 'persen' && $p['maks_diskon'] > 0): ?><div class="muted" style="font-size:.73rem">maks <?= rp($p['maks_diskon']) ?></div><?php endif; ?></td>
          <td class="r" style="white-space:nowrap"><?= (int)$p['terpakai'] ?> / <?= (int)$p['kuota'] > 0 ? (int)$p['kuota'] : '∞' ?></td>
          <td><?= $p['aktif'] ? '<span class="tag green">Aktif</span>' : '<span class="tag gray">Nonaktif</span>' ?></td>
          <td class="r">
            <div class="tbl-acts">
              <a class="btn small sec" href="?edit=<?= $p['id_promo'] ?>">Ubah</a>
              <form method="post" style="margin:0" onsubmit="return confirm('Hapus campaign <?= e($p['kode']) ?>?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id_promo" value="<?= $p['id_promo'] ?>"><button class="btn small danger">Hapus</button></form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:36px 16px">
      <h3>Campaign tidak ditemukan</h3>
      <p class="muted">Coba ubah filter atau tambahkan campaign promo baru di panel kiri.</p>
      <a class="btn small sec" href="<?= url('admin/promo.php') ?>">Reset Filter</a>
    </div>
    <?php endif; ?>
  </section>
</div>
<?php footer_html();
