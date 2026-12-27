<?php
require __DIR__ . '/inc/layout.php';
$u = require_role('customer', 'admin', 'pemilik', 'developer');
$role = $u['role']; $id = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'profil') {
        $lat = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : null;
        $lng = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : null;
        $err = Auth::updateProfil($role, $id, $_POST['nama'] ?? '', $_POST['no_hp'] ?? '', $_POST['username'] ?? '', $_POST['alamat'] ?? '', $lat, $lng, $_POST['email'] ?? '');
        flash($err ?? 'Profil akun berhasil diperbarui.', $err ? 'err' : 'ok');
    } elseif ($a === 'password') {
        $err = Auth::updatePassword($role, $id, $_POST['pass_lama'] ?? '', $_POST['pass_baru'] ?? '', $_POST['pass_ulang'] ?? '');
        flash($err ?? 'Password berhasil diperbarui.', $err ? 'err' : 'ok');
    }
    ms_redirect('profil.php');
}

$p = Auth::profil($role, $id);
$namaTampil = $p['nama'] ?: $p['username'];
$inisial = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $namaTampil), 0, 1) ?: 'U');
$roleLabel = ['customer' => 'Pelanggan', 'admin' => 'Administrator', 'pemilik' => 'Pemilik Usaha', 'developer' => 'Tim Developer'][$role] ?? $role;
$roleCls   = ['customer' => 'orange', 'admin' => 'blue', 'pemilik' => 'green', 'developer' => 'gray'][$role] ?? 'gray';

// Statistik ringkas spesifik per peran
if ($role === 'customer') {
    $stats = [
        ['Total Pesanan', (int)fetch_one('SELECT COUNT(*) n FROM pesanan WHERE id_pengguna=?', [$id])['n']],
        ['Pesanan Selesai', (int)fetch_one("SELECT COUNT(*) n FROM pesanan WHERE id_pengguna=? AND status='Selesai'", [$id])['n']],
        ['Ulasan Ditulis', (int)fetch_one('SELECT COUNT(*) n FROM ulasan WHERE id_pengguna=?', [$id])['n']],
        ['Notif Baru', Notifikasi::belumDibaca($id)],
    ];
    $links = [
        ['orders.php', 'Pesanan Saya'],
        ['notifikasi.php', 'Notifikasi'],
        ['favorit.php', 'Favorit Saya'],
        ['cart.php', 'Keranjang'],
    ];
} elseif ($role === 'admin') {
    $stats = [
        ['Sedang Diproses', (int)fetch_one("SELECT COUNT(*) n FROM pesanan WHERE status IN ('Diproses','Dikemas','Menunggu Verifikasi')")['n']],
        ['Siap Diambil', (int)fetch_one("SELECT COUNT(*) n FROM pesanan WHERE status='Siap Diambil'")['n']],
        ['Produk Aktif', count(Produk::semua())],
        ['Promo Aktif', count(Promo::semua(true))],
    ];
    $links = [
        ['admin/index.php', 'Dasbor Admin'],
        ['admin/pesanan.php', 'Pesanan Masuk'],
        ['admin/produk.php', 'Kelola Produk'],
        ['admin/pengaturan.php', 'Pengaturan Toko'],
    ];
} elseif ($role === 'developer') {
    $dbSize = file_exists(DB_FILE) ? round(filesize(DB_FILE) / 1024, 1) . ' KB' : '0 KB';
    $stats = [
        ['Versi PHP', PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION],
        ['Ukuran DB', $dbSize],
        ['Total Log', (int)fetch_one('SELECT COUNT(*) n FROM log_aktivitas')['n']],
        ['Total Pesan', (int)fetch_one('SELECT COUNT(*) n FROM pesan_kontak')['n']],
    ];
    $links = [
        ['dev/index.php', 'Dasbor Developer'],
        ['admin/log.php', 'Log Aktivitas'],
        ['admin/akun.php', 'Kelola Akun'],
        ['admin/backup.php', 'Backup Database'],
    ];
} else {
    $hari = Laporan::rekap(date('Y-m-d'), date('Y-m-d'));
    $bln  = Laporan::rekap(date('Y-m-01'), date('Y-m-d'));
    $low  = (int)fetch_one('SELECT COUNT(*) n FROM produk WHERE stok <= 5')['n'];
    $rst  = Ulasan::statistik();
    $stats = [
        ['Omzet Hari Ini', rp($hari['total'])],
        ['Omzet Bulan Ini', rp($bln['total'])],
        ['Stok Menipis', $low],
        ['Rating Toko', $rst['jml'] ? number_format($rst['avg'], 1) . ' / 5' : '-'],
    ];
    $links = [
        ['owner/index.php', 'Ringkasan & Stok'],
        ['owner/laporan.php', 'Laporan Penjualan'],
    ];
}

header_html('Profil Akun'); ?>
<div class="page-head">
  <div><h1>Profil akun.</h1><p>Kelola informasi pribadi, keamanan password, dan rincian hak akses peran Anda.</p></div>
  <a class="btn small btn-logout" href="<?= url('logout.php') ?>">Keluar dari Akun</a>
</div>

<div class="profile-layout">
  <aside class="profile-side">
    <div class="card p-summary">
      <div class="avatar-circle"><?= e($inisial) ?></div>
      <h2><?= e($namaTampil) ?></h2>
      <div class="muted" style="font-size:.86rem">@<?= e($p['username']) ?></div>
      <div style="margin-top:8px"><span class="tag <?= $roleCls ?>"><?= e($roleLabel) ?></span></div>
      <div class="p-contact">
        <div><span>Nomor HP</span><b><?= e($p['no_hp'] ?: 'Belum diisi') ?></b></div>
        <div><span>ID Akun</span><b>#<?= (int)$p['id'] ?></b></div>
        <?php if ($role === 'customer'): ?>
        <div style="grid-column:1/-1"><span>Alamat Pengiriman</span><b><?= e($p['alamat'] ?: 'Belum diisi') ?></b></div>
        <?php endif; ?>
      </div>
      <div class="p-links">
        <?php foreach ($links as [$href, $lbl]): ?>
          <a class="btn small sec block" href="<?= url($href) ?>"><?= e($lbl) ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <h3>Hak Akses Peran</h3>
      <p class="muted" style="font-size:.8rem;margin:4px 0 12px">Otorisasi aktif untuk akun <b><?= e($roleLabel) ?></b>:</p>
      <ul class="role-perms">
        <?php foreach (Auth::hakAkses($role) as [$judul, $ket]): ?>
          <li><span class="perm-ico"><?= icon('check', 13) ?></span><div><b><?= e($judul) ?></b><small><?= e($ket) ?></small></div></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </aside>

  <section class="profile-main">
    <div class="stats p-stats">
      <?php foreach ($stats as [$lbl, $val]): ?>
        <div class="stat"><span><?= e($lbl) ?></span><b><?= e($val) ?></b></div>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <h2>Informasi Pribadi</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="profil">
        <div class="row">
          <div><label>Nama Lengkap</label><input name="nama" value="<?= e($p['nama'] ?? '') ?>" required></div>
          <div><label>Username</label><input name="username" value="<?= e($p['username']) ?>" required></div>
        </div>
        <div class="row">
          <div><label>Nomor HP / WhatsApp</label><input name="no_hp" value="<?= e($p['no_hp'] ?? '') ?>" placeholder="mis. 081234567890"></div>
          <div><label>Email</label><input type="email" name="email" value="<?= e($p['email'] ?? '') ?>" placeholder="nama@email.com"></div>
        </div>
        <?php if ($role === 'customer'):
          $gLat = (float)setting('gerai_lat', '-6.200000');
          $gLng = (float)setting('gerai_lng', '106.816666');
          $cLat = isset($p['lat']) && $p['lat'] !== null ? (float)$p['lat'] : $gLat;
          $cLng = isset($p['lng']) && $p['lng'] !== null ? (float)$p['lng'] : $gLng;
          $tarifKm = max(0, (float)setting('ongkir_per_km', '2500'));
          $radGratis = max(0, (float)setting('radius_gratis_km', '1'));
        ?>
        <label>Alamat Pengiriman Default</label>
        <textarea name="alamat" rows="2" maxlength="300" placeholder="Nama jalan, nomor rumah, RT/RW, patokan..."><?= e($p['alamat'] ?? '') ?></textarea>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin:12px 0 6px;flex-wrap:wrap">
          <span style="font-size:.82rem;font-weight:700;color:var(--brown)">Lokasi di Google Maps</span>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <button type="button" class="btn small sec" style="padding:5px 12px;font-size:.78rem" onclick="profUseGPS()"><?= icon('pin', 14) ?> Gunakan Lokasi Saya</button>
            <a class="btn small fire" id="prof-gmap-link" style="padding:5px 12px;font-size:.78rem" href="https://maps.google.com/?q=<?= e(number_format($cLat, 6, '.', '') . ',' . number_format($cLng, 6, '.', '')) ?>" target="_blank" rel="noopener">Buka Google Maps</a>
          </div>
        </div>
        <div id="prof-map" style="height:240px;border-radius:14px;border:1px solid var(--bd);overflow:hidden;margin-bottom:10px;background:#f4ece2">
          <iframe id="prof-gmap-frame" title="Lokasi Pelanggan di Google Maps" src="https://maps.google.com/maps?q=<?= e(urlencode(number_format($cLat, 6, '.', '') . ',' . number_format($cLng, 6, '.', ''))) ?>&amp;t=&amp;z=16&amp;ie=UTF8&amp;iwloc=&amp;output=embed" style="width:100%;height:100%;border:0" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>
        </div>
        <div id="prof-jarak" class="hint" style="margin-bottom:10px;font-size:.82rem"></div>
        <div class="row">
          <div><label>Latitude Default</label><input type="number" step="0.000001" id="prof-lat" name="lat" value="<?= e(number_format($cLat, 6, '.', '')) ?>"></div>
          <div><label>Longitude Default</label><input type="number" step="0.000001" id="prof-lng" name="lng" value="<?= e(number_format($cLng, 6, '.', '')) ?>"></div>
        </div>
        <script>
        (function(){
          var gLat=<?= json_encode($gLat) ?>, gLng=<?= json_encode($gLng) ?>;
          var tarif=<?= json_encode($tarifKm) ?>, rad=<?= json_encode($radGratis) ?>;
          var latEl=document.getElementById('prof-lat'), lngEl=document.getElementById('prof-lng');
          var frame=document.getElementById('prof-gmap-frame'), glink=document.getElementById('prof-gmap-link');
          function fmt(n){ return 'Rp '+Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g,'.'); }
          function haversine(a1,o1,a2,o2){
            var R=6371, r=Math.PI/180, da=(a2-a1)*r, do2=(o2-o1)*r;
            var x=Math.sin(da/2)*Math.sin(da/2)+Math.cos(a1*r)*Math.cos(a2*r)*Math.sin(do2/2)*Math.sin(do2/2);
            return Math.round(2*R*Math.asin(Math.min(1,Math.sqrt(x)))*100)/100;
          }
          function updInfo(){
            var la=parseFloat(latEl.value), ln=parseFloat(lngEl.value);
            if(isNaN(la)||isNaN(ln)) return;
            var d=haversine(gLat,gLng,la,ln), gratis=d<=rad, ong=gratis?0:Math.ceil(d)*tarif;
            document.getElementById('prof-jarak').innerHTML='Jarak dari gerai: <b>'+d.toFixed(2)+' km</b> · Estimasi ongkir: <b>'+(gratis?'Gratis (radius ≤ '+rad+' km)':fmt(ong)+' ('+Math.ceil(d)+' km × '+fmt(tarif)+')')+'</b>';
          }
          function setPin(la,ln){
            latEl.value=la.toFixed(6); lngEl.value=ln.toFixed(6);
            var q=la.toFixed(6)+','+ln.toFixed(6);
            if(frame) frame.src='https://maps.google.com/maps?q='+encodeURIComponent(q)+'&t=&z=16&ie=UTF8&iwloc=&output=embed';
            if(glink) glink.href='https://maps.google.com/?q='+encodeURIComponent(q);
            updInfo();
          }
          window.profUseGPS=function(){
            if(!navigator.geolocation){ if(window.msToast) msToast('Browser tidak mendukung GPS.'); return; }
            navigator.geolocation.getCurrentPosition(function(pos){
              setPin(pos.coords.latitude,pos.coords.longitude);
              if(window.msToast) msToast('Titik lokasi GPS diterapkan.');
            },function(){ if(window.msToast) msToast('Izin lokasi ditolak. Masukkan koordinat manual.'); });
          };
          latEl.addEventListener('change',function(){ var a=parseFloat(this.value), b=parseFloat(lngEl.value); if(!isNaN(a)&&!isNaN(b)) setPin(a,b); });
          lngEl.addEventListener('change',function(){ var a=parseFloat(latEl.value), b=parseFloat(this.value); if(!isNaN(a)&&!isNaN(b)) setPin(a,b); });
          updInfo();
        })();
        </script>
        <?php endif; ?>
        <p style="margin-bottom:0"><button class="btn fire">Simpan Profil</button></p>
      </form>
    </div>

    <div class="card">
      <h2>Ubah Password</h2>
      <p class="muted" style="font-size:.85rem;margin:-4px 0 10px">Gunakan minimal 6 karakter yang mudah diingat namun aman.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="password">
        <label>Password Saat Ini</label>
        <input type="password" name="pass_lama" required>
        <div class="row">
          <div><label>Password Baru</label><input type="password" name="pass_baru" minlength="6" required></div>
          <div><label>Ulangi Password Baru</label><input type="password" name="pass_ulang" minlength="6" required></div>
        </div>
        <p style="margin-bottom:0"><button class="btn">Perbarui Password</button></p>
      </form>
    </div>
  </section>
</div>
<?php footer_html();
