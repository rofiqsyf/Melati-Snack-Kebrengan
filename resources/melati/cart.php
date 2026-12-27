<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'ubah_ajax') {
        header('Content-Type: application/json; charset=utf-8');
        $idk = (int)($_POST['idk'] ?? 0);
        $q = (int)($_POST['qty'] ?? 0);
        $err = Keranjang::ubahJumlah($u['id'], $idk, $q);
        $itemsNow = Keranjang::item($u['id']);
        $subNow = 0; $jmlNow = 0; $rowsOut = [];
        foreach ($itemsNow as $it) {
            $s = DetailPesanan::hitungSubtotal($it['harga'], (int)$it['jumlah']);
            $subNow += $s; $jmlNow += (int)$it['jumlah'];
            $rowsOut[(string)$it['id_keranjang']] = ['qty' => (int)$it['jumlah'], 'sub' => $s];
        }
        $kode = $_SESSION['promo_kode'] ?? '';
        $disk = 0; $promoMsg = null;
        if ($kode !== '' && $itemsNow) {
            $pr = Promo::hitung($kode, $subNow, (int)$u['id']);
            if (isset($pr['err'])) { $promoMsg = $pr['err']; unset($_SESSION['promo_kode']); $kode = ''; }
            else { $disk = (float)$pr['diskon']; $kode = $pr['promo']['kode']; }
        } elseif (!$itemsNow) {
            unset($_SESSION['promo_kode']); $kode = '';
        }
        echo json_encode([
            'ok' => $err === null,
            'err' => $err,
            'promo_err' => $promoMsg,
            'kode' => $kode,
            'items' => $rowsOut,
            'empty' => empty($itemsNow),
            'jml' => $jmlNow,
            'subtotal' => $subNow,
            'diskon' => $disk,
            'base_total' => max(0, $subNow - $disk),
        ]);
        exit;
    } elseif ($a === 'ubah') {
        $err = null;
        foreach ($_POST['qty'] ?? [] as $idk => $q) { $err = Keranjang::ubahJumlah($u['id'], (int)$idk, (int)$q) ?? $err; }
        flash($err ?? 'Keranjang diperbarui.', $err ? 'err' : 'ok');
    } elseif ($a === 'hapus') {
        Keranjang::hapus($u['id'], (int)$_POST['idk']); flash('Item dihapus.');
    } elseif ($a === 'pakai_promo') {
        $kode = strtoupper(trim($_POST['kode_promo'] ?? ''));
        $itemsNow = Keranjang::item($u['id']);
        $subNow = array_sum(array_map(fn($i) => DetailPesanan::hitungSubtotal($i['harga'], (int)$i['jumlah']), $itemsNow));
        $res = Promo::hitung($kode, $subNow, (int)$u['id']);
        if (isset($res['err'])) flash($res['err'], 'err');
        else { $_SESSION['promo_kode'] = $res['promo']['kode']; flash('Voucher ' . $res['promo']['kode'] . ' diterapkan (hemat ' . rp($res['diskon']) . ').'); }
    } elseif ($a === 'hapus_promo') {
        unset($_SESSION['promo_kode']); flash('Voucher dilepas.');
    } elseif ($a === 'checkout') {
        $kodeAktif = $_SESSION['promo_kode'] ?? '';
        $latK = is_numeric($_POST['lat_kirim'] ?? '') ? (float)$_POST['lat_kirim'] : null;
        $lngK = is_numeric($_POST['lng_kirim'] ?? '') ? (float)$_POST['lng_kirim'] : null;
        $r = Pesanan::buat($u['id'], $_POST['waktu_ambil'] ?? '', $_POST['catatan'] ?? '', $kodeAktif, $_POST['metode_ambil'] ?? 'pickup', $_POST['alamat_kirim'] ?? '', $latK, $lngK);
        if (is_int($r)) { unset($_SESSION['promo_kode']); flash('Pesanan berhasil dibuat. Pilih metode pembayaran.'); ms_redirect("pay.php?id=$r"); }
        flash($r, 'err');
    }
    ms_redirect('cart.php');
}

$items = Keranjang::item($u['id']); $subtotal = 0; $jmlTotal = 0;
foreach ($items as $i) { $subtotal += DetailPesanan::hitungSubtotal($i['harga'], (int)$i['jumlah']); $jmlTotal += (int)$i['jumlah']; }
$kodeAktif = $_SESSION['promo_kode'] ?? '';
$diskon = 0; $promoErr = null;
$promoAktifData = null;
if ($kodeAktif !== '' && $items) {
    $res = Promo::hitung($kodeAktif, $subtotal, (int)$u['id']);
    if (isset($res['err'])) { $promoErr = $res['err']; $kodeAktif = ''; unset($_SESSION['promo_kode']); }
    else { $diskon = (float)$res['diskon']; $kodeAktif = $res['promo']['kode']; $promoAktifData = $res['promo']; }
}
$total = max(0, $subtotal - $diskon);
$gLat = (float)setting('gerai_lat', '-6.200000');
$gLng = (float)setting('gerai_lng', '106.816666');
$tarifKm = max(0, (float)setting('ongkir_per_km', '2500'));
$radiusGratis = max(0, (float)setting('radius_gratis_km', '1'));
$profCust = Auth::profil('customer', (int)$u['id']);
$alamatSaved = trim($profCust['alamat'] ?? '');
$cLat = is_numeric($profCust['lat'] ?? null) ? (float)$profCust['lat'] : $gLat;
$cLng = is_numeric($profCust['lng'] ?? null) ? (float)$profCust['lng'] : $gLng;
header_html('Keranjang'); ?>
<div class="page-head"><div><h1>Keranjang belanja</h1><p>Periksa item pesanan dan gunakan voucher sebelum checkout.</p></div><a class="btn small sec" href="<?= url('katalog.php') ?>">Lanjut Belanja</a></div>
<div class="steps"><span class="on">1 · Keranjang</span><span>2 · Pembayaran</span><span>3 · Diproses &amp; Dikemas</span><span>4 · Siap Diambil / Dikirim</span></div>
<?php if ($promoErr): ?><div class="alert err"><?= e($promoErr) ?></div><?php endif; ?>
<?php if (!$items): ?><div class="card empty-state"><h3>Keranjang masih kosong</h3><p class="muted">Yuk, pilih camilan atau paket hemat favorit Anda.</p><a class="btn fire" href="<?= url('katalog.php') ?>">Mulai Belanja</a></div>
<?php else: ?>
<div class="cart-layout">
  <div>
    <div class="tw"><table>
    <tr><th>Item</th><th class="r">Harga</th><th>Jumlah</th><th class="r">Subtotal</th><th></th></tr>
    <?php foreach ($items as $i): $sub = DetailPesanan::hitungSubtotal($i['harga'], (int)$i['jumlah']); ?>
    <tr data-row="<?= $i['id_keranjang'] ?>"><td><div class="prod-cell"><?= $i['gambar'] ? foto($i['gambar'], 'image', 'prod-thumb') : '<span class="prod-thumb">' . icon('gift', 20) . '</span>' ?><div><b><?= e($i['nm_produk']) ?></b> <?= $i['tipe'] === 'Paket' ? '<span class="tag orange">Paket</span>' : '' ?>
    <?= $i['jumlah'] > $i['stok'] ? ' <span class="tag red">stok kurang</span>' : '' ?><div class="muted" style="font-size:.78rem">Stok tersedia: <?= (int)$i['stok'] ?></div></div></div></td>
    <td class="r"><?= rp($i['harga']) ?></td>
    <td><input type="number" class="rt-qty" style="width:74px;text-align:center" data-idk="<?= $i['id_keranjang'] ?>" max="<?= (int)$i['stok'] ?>" value="<?= (int)$i['jumlah'] ?>" min="0" aria-label="Jumlah <?= e($i['nm_produk']) ?>"></td>
    <td class="r"><b data-sub="<?= $i['id_keranjang'] ?>"><?= rp($sub) ?></b></td>
    <td><button class="btn small danger" form="h<?= $i['id_keranjang'] ?>">Hapus</button></td></tr>
    <?php endforeach; ?></table></div>
    <?php foreach ($items as $i): ?><form id="h<?= $i['id_keranjang'] ?>" method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="idk" value="<?= $i['id_keranjang'] ?>"></form><?php endforeach; ?>
  </div>

  <aside class="card cart-summary">
    <h2>Ringkasan belanja</h2>
    <div class="voucher-box">
      <?php if ($kodeAktif): ?>
        <div class="v-applied"><span>Voucher <b><?= e($kodeAktif) ?></b> aktif</span>
          <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_promo"><button class="v-rem" type="submit">Lepas</button></form>
        </div>
      <?php else: ?>
        <form method="post" class="v-form"><?= csrf_field() ?><input type="hidden" name="aksi" value="pakai_promo">
          <input name="kode_promo" placeholder="Kode voucher (mis. MELATI10)" style="text-transform:uppercase">
          <button class="btn small sec">Pakai</button>
        </form>
        <div style="font-size:.76rem;margin-top:6px"><a href="<?= url('promo.php') ?>">Lihat daftar voucher aktif</a></div>
      <?php endif; ?>
    </div>
    <div class="sum-line"><span>Total item</span><b id="jml-lbl"><?= $jmlTotal ?> item</b></div>
    <div class="sum-line"><span>Subtotal</span><b id="sub-lbl"><?= rp($subtotal) ?></b></div>
    <div class="sum-line" id="disk-row" style="color:var(--ok);<?= $diskon > 0 ? '' : 'display:none' ?>"><span>Diskon (<span id="disk-kode"><?= e($kodeAktif) ?></span>)</span><b id="disk-lbl">- <?= rp($diskon) ?></b></div>
    <div class="sum-line"><span>Ongkos kirim</span><b id="ongkir-lbl">Gratis</b></div>
    <div class="sum-line"><span>Biaya layanan</span><b>Gratis</b></div>
    <div class="sum-line tot"><span>Total Bayar</span><span id="total-lbl"><?= rp($total) ?></span></div>
    <form method="post" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="aksi" value="checkout">
      <label>Metode Penerimaan</label>
      <div class="ship-toggle">
        <label class="ship-opt on" id="opt-pickup">
          <input type="radio" name="metode_ambil" value="pickup" checked onchange="setShip('pickup')">
          <?= icon('pin', 16) ?><div><b>Ambil di Tempat</b><small>Gratis di gerai</small></div>
        </label>
        <label class="ship-opt" id="opt-delivery">
          <input type="radio" name="metode_ambil" value="delivery" onchange="setShip('delivery')">
          <?= icon('truck', 16) ?><div><b>Delivery</b><small id="opt-del-sub">Gratis &le; <?= $radiusGratis ?> km · <?= rp($tarifKm) ?>/km</small></div>
        </label>
      </div>
      <div id="wrap-alamat" style="display:none">
        <label for="alamat_kirim">Alamat Pengiriman Lengkap</label>
        <textarea id="alamat_kirim" name="alamat_kirim" rows="2" maxlength="300" placeholder="Nama jalan, nomor rumah, RT/RW, patokan..."><?= e($alamatSaved) ?></textarea>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin:8px 0 6px;flex-wrap:wrap">
          <span style="font-size:.76rem;color:var(--mut);font-weight:600">Klik Lokasi Saya (GPS) atau isi Latitude/Longitude untuk hitung jarak &amp; ongkir:</span>
          <button type="button" class="btn small sec" style="padding:4px 10px;font-size:.74rem" onclick="useGPS()"><?= icon('pin', 13) ?> Lokasi Saya</button>
        </div>
        <div id="map-picker" style="height:190px;border-radius:12px;border:1px solid var(--bd);overflow:hidden;margin-bottom:8px;background:#f4ece2"></div>
        <div class="row" style="gap:8px;margin-bottom:6px">
          <div><label style="margin:0 0 2px;font-size:.72rem">Latitude</label><input type="number" step="0.000001" id="lat_kirim" name="lat_kirim" value="<?= e(number_format($cLat, 6, '.', '')) ?>" style="padding:6px 8px;font-size:.78rem"></div>
          <div><label style="margin:0 0 2px;font-size:.72rem">Longitude</label><input type="number" step="0.000001" id="lng_kirim" name="lng_kirim" value="<?= e(number_format($cLng, 6, '.', '')) ?>" style="padding:6px 8px;font-size:.78rem"></div>
        </div>
        <div id="jarak-info" class="hint" style="padding:7px 10px;font-size:.78rem"></div>
        <div style="font-size:.74rem;margin-top:4px;color:var(--mut)"><?= $alamatSaved ? 'Terisi otomatis dari profil.' : 'Belum ada alamat tersimpan.' ?> <a href="<?= url('profil.php') ?>">Atur di Profil</a></div>
      </div>
      <label id="lbl-waktu">Jadwal ambil di gerai</label>
      <select name="waktu_ambil"><?php foreach (Pesanan::slotAmbil() as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
      <label>Catatan (opsional)</label>
      <textarea name="catatan" rows="2" maxlength="200" placeholder="Contoh: tolong dibungkus terpisah"></textarea>
      <p style="margin-bottom:0"><button class="btn fire block">Checkout Pesanan</button></p>
    </form>
    <p class="muted" id="info-ambil" style="font-size:.76rem;margin:10px 0 0">Ambil di: <?= e(setting('alamat_gerai')) ?> · <a href="<?= e(setting('gmaps_link', 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7')) ?>" target="_blank" rel="noopener">Buka Google Maps</a></p>
    <script>
    (function(){
      var base=<?= (int)$total ?>, csrf='<?= e(csrf()) ?>';
      var gLat=<?= json_encode($gLat) ?>, gLng=<?= json_encode($gLng) ?>;
      var tarif=<?= json_encode($tarifKm) ?>, radiusGratis=<?= json_encode($radiusGratis) ?>;
      var ongPromo=<?= json_encode(($promoAktifData && $promoAktifData['tipe'] === 'ongkir') ? [
          'kode' => $promoAktifData['kode'],
          'maks' => (float)$promoAktifData['maks_diskon'] > 0 ? (float)$promoAktifData['maks_diskon'] : (float)$promoAktifData['nilai'],
          'wilayah' => (string)($promoAktifData['wilayah'] ?? '')
      ] : null) ?>;
      var curOngkir=0, mapInit=false;
      function fmt(n){ return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,'.'); }
      function curDel(){ var el=document.querySelector('input[name="metode_ambil"]:checked'); return el && el.value==='delivery'; }
      function haversine(lat1,lng1,lat2,lng2){
        var R=6371, r=Math.PI/180, dLat=(lat2-lat1)*r, dLng=(lng2-lng1)*r;
        var a=Math.sin(dLat/2)*Math.sin(dLat/2)+Math.cos(lat1*r)*Math.cos(lat2*r)*Math.sin(dLng/2)*Math.sin(dLng/2);
        return Math.round(2*R*Math.asin(Math.min(1,Math.sqrt(a)))*100)/100;
      }
      function updateOngkir(){
        var lat=parseFloat(document.getElementById('lat_kirim').value);
        var lng=parseFloat(document.getElementById('lng_kirim').value);
        if(isNaN(lat)||isNaN(lng)){ curOngkir=0; return; }
        var d=haversine(gLat,gLng,lat,lng);
        var gratis = d <= radiusGratis;
        curOngkir = gratis ? 0 : Math.ceil(d) * tarif;
        var potOng = 0, wilOk = true;
        if(ongPromo && curDel() && curOngkir > 0){
          var alTxt = (document.getElementById('alamat_kirim').value || '').toLowerCase();
          if(ongPromo.wilayah){
            wilOk = ongPromo.wilayah.split(',').some(function(k){ k=k.trim().toLowerCase(); return k && alTxt.indexOf(k) !== -1; });
          }
          if(wilOk) potOng = Math.min(curOngkir, ongPromo.maks);
        }
        var ongAkhir = Math.max(0, curOngkir - potOng);
        var info=document.getElementById('jarak-info');
        if(info) {
          var sameNote = d < 0.01 ? ' <span class="muted">(titik sama dengan gerai — klik Lokasi Saya / ubah koordinat)</span>' : '';
          var vNote = '';
          if(ongPromo && curOngkir > 0){
            vNote = wilOk ? ' · <b style="color:var(--ok)">Voucher '+ongPromo.kode+' (-'+fmt(potOng)+')</b>' : ' · <span style="color:#b42318">Voucher '+ongPromo.kode+' khusus '+ongPromo.wilayah+'</span>';
          }
          info.innerHTML = 'Jarak: <b>'+d.toFixed(2)+' km</b> · Ongkir: <b>'+(gratis ? 'Gratis (radius ≤ '+radiusGratis+' km)' : fmt(ongAkhir)+' ('+Math.ceil(d)+' km × '+fmt(tarif)+')')+'</b>'+vNote+sameNote;
        }
        if(curDel()){
          document.getElementById('ongkir-lbl').textContent = ongAkhir === 0 ? 'Gratis' : fmt(ongAkhir);
          document.getElementById('total-lbl').textContent = fmt(base + ongAkhir);
        }
      }
      function renderMap(lat,lng){
        var box=document.getElementById('map-picker');
        if(!box) return;
        var fr=box.querySelector('iframe');
        var src='https://maps.google.com/maps?q='+encodeURIComponent(lat.toFixed(6)+','+lng.toFixed(6))+'&t=&z=16&ie=UTF8&iwloc=&output=embed';
        if(!fr){
          box.innerHTML='<iframe title="Lokasi Antar Google Maps" style="width:100%;height:100%;border:0" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade" src="'+src+'"></iframe>';
        } else if(fr.src !== src){
          fr.src = src;
        }
      }
      function setPin(lat,lng){
        document.getElementById('lat_kirim').value = lat.toFixed(6);
        document.getElementById('lng_kirim').value = lng.toFixed(6);
        renderMap(lat,lng);
        updateOngkir();
      }
      function initMap(){
        if(mapInit) return;
        mapInit=true;
        var lat=parseFloat(document.getElementById('lat_kirim').value)||gLat;
        var lng=parseFloat(document.getElementById('lng_kirim').value)||gLng;
        renderMap(lat,lng);
      }
      window.useGPS=function(){
        if(!navigator.geolocation){ if(window.msToast) msToast('Browser tidak mendukung GPS.'); return; }
        navigator.geolocation.getCurrentPosition(function(pos){
          setPin(pos.coords.latitude, pos.coords.longitude);
          if(window.msToast) msToast('Titik lokasi GPS diterapkan.');
        },function(){ if(window.msToast) msToast('Izin lokasi ditolak. Masukkan koordinat manual.'); });
      };
      window.setShip=function(m){
        var del=m==='delivery';
        document.getElementById('opt-pickup').classList.toggle('on',!del);
        document.getElementById('opt-delivery').classList.toggle('on',del);
        document.getElementById('wrap-alamat').style.display=del?'block':'none';
        document.getElementById('alamat_kirim').required=del;
        document.getElementById('lbl-waktu').textContent=del?'Estimasi jadwal kirim':'Jadwal ambil di gerai';
        document.getElementById('info-ambil').innerHTML=(del?'Dikirim dari: ':'Ambil di: ')+'<?= e(setting('alamat_gerai')) ?> · <a href="<?= e(setting('gmaps_link', 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7')) ?>" target="_blank" rel="noopener">Buka Google Maps</a>';
        if(del){ initMap(); updateOngkir(); }
        else { document.getElementById('ongkir-lbl').textContent='Gratis'; document.getElementById('total-lbl').textContent=fmt(base); }
      };
      var mapTimer=null;
      function onCoordInput(){
        updateOngkir();
        clearTimeout(mapTimer);
        mapTimer=setTimeout(function(){
          var p=parseFloat(document.getElementById('lat_kirim').value), q=parseFloat(document.getElementById('lng_kirim').value);
          if(!isNaN(p)&&!isNaN(q)) renderMap(p,q);
        }, 450);
      }
      document.getElementById('alamat_kirim').addEventListener('input', function(){ if(ongPromo) updateOngkir(); });
      document.getElementById('lat_kirim').addEventListener('input', onCoordInput);
      document.getElementById('lng_kirim').addEventListener('input', onCoordInput);
      document.getElementById('lat_kirim').addEventListener('change',function(){ var p=parseFloat(this.value), q=parseFloat(document.getElementById('lng_kirim').value); if(!isNaN(p)&&!isNaN(q)) setPin(p,q); });
      document.getElementById('lng_kirim').addEventListener('change',function(){ var p=parseFloat(document.getElementById('lat_kirim').value), q=parseFloat(this.value); if(!isNaN(p)&&!isNaN(q)) setPin(p,q); });
      var timers={};
      function syncQty(inp){
        var idk=inp.dataset.idk, qty=parseInt(inp.value,10);
        if(isNaN(qty) || qty<0) qty=0;
        var fd=new FormData();
        fd.append('_token',csrf); fd.append('csrf',csrf); fd.append('aksi','ubah_ajax'); fd.append('idk',idk); fd.append('qty',qty);
        fetch('cart.php',{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
          if(d.empty){ location.reload(); return; }
          if(!d.ok && d.err){ if(window.msToast) msToast(d.err); }
          if(d.promo_err){ if(window.msToast) msToast(d.promo_err); }
          if(d.items[idk]){
            inp.value=d.items[idk].qty;
            var sEl=document.querySelector('[data-sub="'+idk+'"]');
            if(sEl) sEl.textContent=fmt(d.items[idk].sub);
          } else {
            var tr=document.querySelector('tr[data-row="'+idk+'"]');
            if(tr) tr.remove();
          }
          document.getElementById('jml-lbl').textContent=d.jml+' item';
          document.getElementById('sub-lbl').textContent=fmt(d.subtotal);
          var dr=document.getElementById('disk-row');
          if(d.diskon>0){ dr.style.display=''; document.getElementById('disk-kode').textContent=d.kode; document.getElementById('disk-lbl').textContent='- '+fmt(d.diskon); }
          else { dr.style.display='none'; }
          base=d.base_total;
          document.getElementById('total-lbl').textContent=fmt(base+(curDel()?curOngkir:0));
          var bag=document.querySelector('.ios-right a[href*="cart.php"] .dot-cnt');
          if(bag) bag.textContent=d.jml;
        }).catch(function(){});
      }
      document.querySelectorAll('.rt-qty').forEach(function(inp){
        inp.addEventListener('change',function(){ syncQty(inp); });
        inp.addEventListener('input',function(){ clearTimeout(timers[inp.dataset.idk]); timers[inp.dataset.idk]=setTimeout(function(){ syncQty(inp); },300); });
      });
    })();
    </script>
  </aside>
</div>
<?php endif; footer_html();
