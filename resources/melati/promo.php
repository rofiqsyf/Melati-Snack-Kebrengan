<?php
require __DIR__ . '/inc/layout.php';
$u = user();
$isCust = $u && $u['role'] === 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$u) { flash('Silakan login untuk mengklaim atau menggunakan voucher.', 'err'); ms_redirect('login.php'); }
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'klaim') {
        if (!$isCust) { flash('Hanya akun pelanggan yang dapat mengklaim voucher.', 'err'); ms_redirect('promo.php'); }
        $err = Promo::klaim((int)($_POST['id_promo'] ?? 0), (int)$u['id']);
        flash($err ?? 'Voucher berhasil diklaim! Gunakan 1x di keranjang.', $err ? 'err' : 'ok');
        ms_redirect('promo.php');
    } elseif ($aksi === 'pakai') {
        $kode = strtoupper(trim($_POST['kode'] ?? ''));
        $p = Promo::cariKode($kode);
        if (!$p || !(int)$p['aktif']) { flash('Voucher tidak aktif.', 'err'); ms_redirect('promo.php'); }
        if (($p['mode'] ?? 'kuota') === 'klaim') {
            $kl = Promo::statusKlaim((int)$p['id_promo'], (int)$u['id']);
            if (!$kl) { flash('Klaim voucher ini terlebih dahulu sebelum digunakan.', 'err'); ms_redirect('promo.php'); }
            if ((int)$kl['terpakai'] === 1) { flash('Voucher ini sudah pernah dipakai oleh akun Anda.', 'err'); ms_redirect('promo.php'); }
        }
        $_SESSION['promo_kode'] = $p['kode'];
        flash("Voucher {$p['kode']} dipilih. Lanjutkan checkout di keranjang.");
        ms_redirect('cart.php');
    }
}

$allPromos = Promo::semua(true);

$fJenis = $_GET['jenis'] ?? '';
$fWil   = trim($_GET['wilayah'] ?? '');
$fKec   = trim($_GET['kec'] ?? '');
$fDesa  = trim($_GET['desa'] ?? '');
$fQ     = trim($_GET['q'] ?? '');

$cntJenis = ['all' => count($allPromos), 'produk' => 0, 'ongkir' => 0, 'kuota' => 0, 'klaim' => 0];
foreach ($allPromos as $px) {
    if ($px['tipe'] === 'ongkir') $cntJenis['ongkir']++;
    else $cntJenis['produk']++;
    if (($px['mode'] ?? 'kuota') === 'klaim') $cntJenis['klaim']++;
    else $cntJenis['kuota']++;
}

$promos = array_values(array_filter($allPromos, function ($px) use ($fJenis, $fWil, $fQ) {
    $isOng = $px['tipe'] === 'ongkir';
    $mode  = ($px['mode'] ?? 'kuota') === 'klaim' ? 'klaim' : 'kuota';
    if ($fJenis === 'produk' && $isOng) return false;
    if ($fJenis === 'ongkir' && !$isOng) return false;
    if ($fJenis === 'kuota' && $mode !== 'kuota') return false;
    if ($fJenis === 'klaim' && $mode !== 'klaim') return false;
    if ($fWil !== '') {
        // Cocokkan voucher tanpa batasan wilayah (berlaku semua) ATAU wilayah yang cocok dengan filter
        if (!empty($px['wilayah']) && !Promo::cocokWilayah($px['wilayah'], $fWil) && stripos($px['wilayah'], $fWil) === false) {
            return false;
        }
    }
    if ($fQ !== '' && stripos($px['kode'] . ' ' . $px['judul'] . ' ' . ($px['deskripsi'] ?? '') . ' ' . ($px['wilayah'] ?? ''), $fQ) === false) return false;
    return true;
}));

header_html('Promo & Campaign'); ?>
<div class="page-head">
  <div><h1>Promo &amp; campaign aktif</h1><p>Tersedia 2 jenis voucher: <b>Berbasis Kuota</b> (bisa dipakai selama kuota tersedia) dan <b>Klaim 1x Pakai</b> (khusus 1x per akun), termasuk <b>Gratis Ongkir</b> khusus wilayah.</p></div>
</div>

<div class="card" style="padding:14px 18px;margin-bottom:16px">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div class="notif-tabs" style="margin:0">
      <?php
      $tabs = [
          ''       => ['Semua', $cntJenis['all']],
          'produk' => ['Diskon Produk', $cntJenis['produk']],
          'ongkir' => ['Gratis Ongkir', $cntJenis['ongkir']],
          'kuota'  => ['Kuota', $cntJenis['kuota']],
          'klaim'  => ['Klaim 1x', $cntJenis['klaim']],
      ];
      foreach ($tabs as $tk => [$tl, $tcCnt]):
          $tqs = http_build_query(array_filter(['jenis' => $tk, 'wilayah' => $fWil, 'kec' => $fKec, 'desa' => $fDesa, 'q' => $fQ]));
      ?>
        <a href="<?= url('promo.php' . ($tqs ? "?$tqs" : '')) ?>" class="<?= $fJenis === $tk ? 'on' : '' ?>"><?= e($tl) ?> <span><?= $tcCnt ?></span></a>
      <?php endforeach; ?>
    </div>
    <form method="get" id="promo-filter-form" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:0">
      <?php if ($fJenis !== ''): ?><input type="hidden" name="jenis" value="<?= e($fJenis) ?>"><?php endif; ?>
      <input type="hidden" name="wilayah" id="pf-wilayah" value="<?= e($fWil) ?>">
      <input name="q" value="<?= e($fQ) ?>" placeholder="Cari kode atau judul..." style="width:190px;padding:7px 10px;font-size:.84rem">
      <button class="btn small fire" type="submit">Cari</button>
      <?php if ($fJenis !== '' || $fWil !== '' || $fQ !== ''): ?><a class="btn small sec" href="<?= url('promo.php') ?>">Reset</a><?php endif; ?>
    </form>
  </div>

  <!-- Filter Wilayah Berjenjang (Kab. Wonosobo -> Kecamatan -> Desa) via emsifa/api-wilayah-indonesia -->
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:12px;padding-top:12px;border-top:1px solid var(--bd)">
    <span style="font-size:.78rem;font-weight:700;color:var(--brown)">Filter Wilayah:</span>
    <button type="button" class="btn small <?= strcasecmp($fWil, 'Wonosobo') === 0 && !$fKec ? 'fire' : 'sec' ?>" onclick="setWilKab()">Kab. Wonosobo</button>
    <select id="pf-kec" name="kec" form="promo-filter-form" style="width:auto;min-width:170px;padding:6px 10px;font-size:.82rem">
      <option value="">Semua Kecamatan</option>
    </select>
    <select id="pf-desa" name="desa" form="promo-filter-form" style="width:auto;min-width:170px;padding:6px 10px;font-size:.82rem" disabled>
      <option value="">Semua Desa / Kelurahan</option>
    </select>
    <button type="button" class="btn small fire" onclick="applyWilFilter()">Terapkan Wilayah</button>
    <?php if ($fWil !== ''): ?>
      <span class="tag green" style="font-size:.72rem">Aktif: <?= e($fWil) ?></span>
    <?php endif; ?>
  </div>
</div>

<script>
(function(){
  var API = 'https://www.emsifa.com/api-wilayah-indonesia/api';
  var kecSel = document.getElementById('pf-kec');
  var desaSel = document.getElementById('pf-desa');
  var wilInp = document.getElementById('pf-wilayah');
  var form = document.getElementById('promo-filter-form');
  var initKec = <?= json_encode($fKec) ?>;
  var initDesa = <?= json_encode($fDesa) ?>;

  function toTitle(s){
    return String(s||'').toLowerCase().replace(/\b\w/g, function(c){ return c.toUpperCase(); });
  }

  function loadDesa(kecId, selectedName){
    desaSel.innerHTML = '<option value="">Semua Desa / Kelurahan</option>';
    desaSel.disabled = true;
    if(!kecId) return;
    fetch(API + '/villages/' + encodeURIComponent(kecId) + '.json')
      .then(function(r){ return r.json(); })
      .then(function(list){
        list.forEach(function(d){
          var nm = toTitle(d.name);
          var opt = document.createElement('option');
          opt.value = nm;
          opt.textContent = nm;
          if(selectedName && selectedName.toLowerCase() === nm.toLowerCase()) opt.selected = true;
          desaSel.appendChild(opt);
        });
        desaSel.disabled = false;
      }).catch(function(){});
  }

  fetch(API + '/districts/3307.json')
    .then(function(r){ return r.json(); })
    .then(function(list){
      var matchedId = '';
      list.forEach(function(k){
        var nm = toTitle(k.name);
        var opt = document.createElement('option');
        opt.value = nm;
        opt.dataset.id = k.id;
        opt.textContent = 'Kec. ' + nm;
        if(initKec && initKec.toLowerCase() === nm.toLowerCase()){ opt.selected = true; matchedId = k.id; }
        kecSel.appendChild(opt);
      });
      if(matchedId) loadDesa(matchedId, initDesa);
    }).catch(function(){});

  kecSel.addEventListener('change', function(){
    var opt = kecSel.options[kecSel.selectedIndex];
    var id = opt ? (opt.dataset.id || '') : '';
    wilInp.value = kecSel.value || '';
    loadDesa(id, '');
  });
  desaSel.addEventListener('change', function(){
    wilInp.value = desaSel.value || kecSel.value || '';
  });

  window.setWilKab = function(){
    kecSel.value = '';
    desaSel.value = '';
    wilInp.value = 'Wonosobo';
    form.submit();
  };
  window.applyWilFilter = function(){
    wilInp.value = desaSel.value || kecSel.value || wilInp.value || '';
    form.submit();
  };
})();
</script>

<?php
$promoProduk = array_values(array_filter($promos, fn($x) => $x['tipe'] !== 'ongkir'));
$promoOngkir = array_values(array_filter($promos, fn($x) => $x['tipe'] === 'ongkir'));

$renderVoucher = function (array $p, int $pi) use ($u, $isCust): void {
    $mode = ($p['mode'] ?? 'kuota') === 'klaim' ? 'klaim' : 'kuota';
    $kuota = (int)$p['kuota']; $terpakai = (int)$p['terpakai'];
    $jmlKlaim = $mode === 'klaim' ? Promo::jumlahKlaim((int)$p['id_promo']) : 0;
    $kl = ($mode === 'klaim' && $isCust) ? Promo::statusKlaim((int)$p['id_promo'], (int)$u['id']) : null;
    $sisa = $kuota > 0 ? max(0, $kuota - ($mode === 'klaim' ? $jmlKlaim : $terpakai)) : null;
    $pct = $kuota > 0 ? min(100, round(($mode === 'klaim' ? $jmlKlaim : $terpakai) / $kuota * 100)) : 0;
    $isPct = $p['tipe'] === 'persen';
    $isOng = $p['tipe'] === 'ongkir';
    $valBig = $isOng ? 'GRATIS' : ($isPct ? (int)$p['nilai'] . '%' : 'Rp ' . number_format($p['nilai'] / 1000, 0, ',', '.') . 'rb');
    $valSub = $isOng ? 'ONGKIR' : ($isPct ? 'OFF' : 'HEMAT');
    $tc = 'tc-' . ($pi % 4);
    $habis = ($sisa !== null && $sisa <= 0 && !$kl);
?>
  <article class="ticket ticket-lg <?= $tc ?>">
    <div class="tk-stub">
      <b><?= e($valBig) ?></b>
      <small><?= $valSub ?></small>
    </div>
    <div class="tk-body">
      <div class="tk-top-row" style="gap:8px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
          <div class="tk-title" style="font-size:1.08rem"><?= e($p['judul']) ?></div>
          <span class="tag <?= $mode === 'klaim' ? 'blue' : 'orange' ?>" style="font-size:.66rem"><?= $mode === 'klaim' ? 'KLAIM 1X' : 'KUOTA' ?></span>
        </div>
        <?php if ($p['berlaku_sampai']): ?><small class="muted" style="white-space:nowrap">s.d. <?= e(date('d M Y', strtotime($p['berlaku_sampai']))) ?></small><?php endif; ?>
      </div>
      <div class="tk-meta" style="font-weight:400;line-height:1.45"><?= e($p['deskripsi']) ?></div>
      <div class="tk-meta">
        Min. belanja <b><?= rp($p['min_belanja']) ?></b>
        <?php if ($isOng): ?> · Potongan ongkir maks. <b><?= rp((float)$p['maks_diskon'] > 0 ? $p['maks_diskon'] : $p['nilai']) ?></b>
        <?php elseif ($isPct && (float)$p['maks_diskon'] > 0): ?> · Maks. <b><?= rp($p['maks_diskon']) ?></b><?php endif; ?>
        <?php if (!empty($p['wilayah'])): ?><br><span class="tag green" style="font-size:.66rem;margin-top:4px">Khusus wilayah: <?= e($p['wilayah']) ?></span><?php endif; ?>
      </div>
      <?php if ($kuota > 0): ?>
      <div class="quota-wrap" style="margin:4px 0">
        <div class="quota-meta"><span><?= $mode === 'klaim' ? 'Diklaim ' . $pct . '%' : 'Terpakai ' . $pct . '%' ?></span><span>Sisa <?= max(0, $kuota - ($mode === 'klaim' ? $jmlKlaim : $terpakai)) ?></span></div>
        <div class="quota-bar"><i style="width:<?= $pct ?>%"></i></div>
      </div>
      <?php endif; ?>
      <div class="tk-foot" style="flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:8px">
          <?php if ($mode === 'kuota' || ($kl && !(int)$kl['terpakai'])): ?>
            <code><?= e($p['kode']) ?></code>
            <button type="button" class="tk-copy" onclick="copyKode('<?= e($p['kode']) ?>')">Salin</button>
          <?php elseif ($kl && (int)$kl['terpakai'] === 1): ?>
            <span class="tag gray">Sudah Dipakai</span>
          <?php else: ?>
            <span class="muted" style="font-size:.76rem">Klaim dulu untuk membuka kode</span>
          <?php endif; ?>
        </div>

        <?php if ($mode === 'klaim'): ?>
          <?php if (!$u): ?>
            <a class="btn small fire" href="<?= url('login.php') ?>">Login untuk Klaim</a>
          <?php elseif ($kl && (int)$kl['terpakai'] === 1): ?>
            <button class="btn small sec" disabled>Sudah Dipakai</button>
          <?php elseif ($kl): ?>
            <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="pakai"><input type="hidden" name="kode" value="<?= e($p['kode']) ?>">
              <button class="btn fire small" type="submit">Pakai di Keranjang</button>
            </form>
          <?php elseif ($habis): ?>
            <button class="btn small sec" disabled>Kuota Klaim Habis</button>
          <?php else: ?>
            <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="klaim"><input type="hidden" name="id_promo" value="<?= (int)$p['id_promo'] ?>">
              <button class="btn fire small" type="submit">Klaim Voucher</button>
            </form>
          <?php endif; ?>
        <?php else: ?>
          <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="pakai"><input type="hidden" name="kode" value="<?= e($p['kode']) ?>">
            <button class="btn fire small" type="submit" <?= $habis ? 'disabled' : '' ?>><?= $habis ? 'Kuota Habis' : 'Pakai di Keranjang' ?></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </article>
<?php }; ?>

<?php if ($promoProduk || $promoOngkir): ?>
  <?php if ($promoProduk): ?>
  <section style="margin-top:8px">
    <div class="sec-head" style="margin-bottom:12px">
      <h2 style="margin:0">Voucher Diskon Produk</h2>
      <span class="tag orange"><?= count($promoProduk) ?> voucher</span>
    </div>
    <div class="ticket-grid-lg">
      <?php foreach ($promoProduk as $pi => $p) $renderVoucher($p, $pi); ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($promoOngkir): ?>
  <section style="margin-top:<?= $promoProduk ? '34px' : '8px' ?>;<?= $promoProduk ? 'padding-top:26px;border-top:1px dashed var(--bd)' : '' ?>">
    <div class="sec-head" style="margin-bottom:12px">
      <h2 style="margin:0">Voucher Gratis Ongkir</h2>
      <span class="tag green"><?= count($promoOngkir) ?> voucher</span>
    </div>
    <div class="ticket-grid-lg">
      <?php foreach ($promoOngkir as $oi => $p) $renderVoucher($p, $oi + 2); ?>
    </div>
  </section>
  <?php endif; ?>
<?php else: ?>
<div class="card empty-state"><h3>Belum ada campaign aktif</h3><p class="muted">Cek kembali nanti atau reset filter untuk melihat voucher lainnya.</p><a class="btn small sec" href="<?= url('promo.php') ?>">Reset Filter</a></div>
<?php endif; ?>
<?php footer_html();
