<?php
require __DIR__ . '/../inc/layout.php';
$uSet = require_role('admin', 'developer');
$isDev = ($uSet['role'] === 'developer');

$adminFields = [
    'nama_toko'       => 'Nama Toko',
    'tagline'         => 'Tagline Footer',
    'alamat_gerai'    => 'Alamat Gerai',
    'jam_operasional' => 'Teks Jam Operasional',
    'jam_buka'        => 'Jam Buka Slot Ambil (0–23)',
    'jam_tutup'       => 'Jam Tutup Slot Ambil (0–23)',
    'wa_gerai'        => 'Nomor WhatsApp / Kontak',
    'estimasi_ambil'  => 'Estimasi Siap Ambil',
    'promo_judul'     => 'Judul Banner Utama',
    'promo_deskripsi' => 'Deskripsi Banner Utama',
    'label_cta_hero'  => 'Label Tombol Utama Hero',
    'cerita_judul'    => 'Judul Halaman Tentang',
    'cerita_isi'      => 'Deskripsi Halaman Tentang',
];

$devFields = [
    'ongkir_delivery'  => 'Ongkos Kirim Delivery (Rp)',
    'ewallet_info'     => 'Informasi Rekening / E-Wallet Tujuan',
    'ongkir_per_km'    => 'Tarif Ongkir per Km (Rp)',
    'radius_gratis_km' => 'Radius Gratis Ongkir (Km)',
    'gerai_lat'        => 'Latitude Gerai',
    'gerai_lng'        => 'Longitude Gerai',
    'gmaps_query'      => 'Query Embed Google Maps',
    'gmaps_link'       => 'Tautan Google Maps',
    'warna_utama'      => 'Warna Utama',
    'warna_gelap'      => 'Warna Hover Utama',
    'warna_latar'      => 'Warna Latar Halaman',
    'warna_gelap_ui'   => 'Warna Kontras Gelap',
    'radius_kartu'     => 'Radius Sudut Kartu (px)',
];

$allowedFields = $isDev ? array_merge($adminFields, $devFields) : $adminFields;

function upload_asset(?array $file, string $prefix): array {
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, 'Gagal mengunggah gambar.'];
    $mime = mime_content_type($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || $file['size'] > 3 * 1024 * 1024) return [null, 'Gambar harus JPG/PNG/WEBP maksimal 3 MB.'];
    $dir = BASE_DIR . '/assets/img/uploads';
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $name = $prefix . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return [null, 'Tidak dapat menyimpan gambar.'];
    return ['assets/img/uploads/' . $name, null];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['aksi'] ?? '';
    if ($a === 'simpan_toko') {
        foreach ($allowedFields as $k => $_) {
            $v = trim($_POST[$k] ?? '');
            if (str_starts_with($k, 'warna_') && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) continue;
            if ($k === 'radius_kartu') $v = (string)max(4, min(28, (int)$v));
            set_setting($k, $v);
        }
        [$gHero, $eHero] = upload_asset($_FILES['gambar_hero'] ?? null, 'hero');
        [$gTim, $eTim]   = upload_asset($_FILES['gambar_tim'] ?? null, 'tim');
        if ($gHero) set_setting('gambar_hero', $gHero);
        if ($gTim) set_setting('gambar_tim', $gTim);
        if ($eHero || $eTim) flash(trim("$eHero $eTim"), 'err');
        else {
            log_aktivitas('Pengaturan Toko', $isDev ? 'Memperbarui pengaturan toko, tema, tarif, dan koordinat gerai.' : 'Memperbarui informasi operasional toko.');
            flash($isDev ? 'Pengaturan toko dan konfigurasi sistem diperbarui.' : 'Informasi operasional toko berhasil diperbarui.');
        }
        ms_redirect('admin/pengaturan.php');
    }
}
header_html('Pengaturan Toko'); ?>
<div class="page-head">
  <div>
    <h1><?= $isDev ? 'Pengaturan sistem &amp; toko.' : 'Pengaturan toko.' ?></h1>
    <p><?= $isDev ? 'Mode Developer: akses penuh ke identitas toko, tarif ongkir, koordinat Google Maps, palet warna, dan radius tampilan.' : 'Kelola informasi operasional harian toko seperti kontak, alamat, jam buka, rekening e-wallet, dan konten banner.' ?></p>
  </div>
</div>

<?php if (!$isDev): ?>
<div class="hint" style="margin-bottom:16px">Pengaturan sensitif &amp; teknis seperti <b>rekening/e-wallet tujuan bayar</b>, <b>tarif ongkir per km</b>, <b>koordinat Google Maps</b>, serta <b>palet warna/radius tema</b> dikunci dan hanya dapat diubah oleh role <b>Tim Developer</b>.</div>
<?php endif; ?>

<div class="card" style="margin-bottom:28px">
  <h2><?= $isDev ? 'Identitas, Tampilan &amp; Konfigurasi Sistem' : 'Informasi Operasional Toko' ?></h2>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="aksi" value="simpan_toko">
    <div class="row">
      <div><label>Nama Toko</label><input name="nama_toko" value="<?= e(setting('nama_toko')) ?>" required></div>
      <div><label>Nomor WhatsApp / Kontak</label><input name="wa_gerai" value="<?= e(setting('wa_gerai')) ?>"></div>
    </div>
    <div class="row">
      <div><label>Alamat Gerai</label><input name="alamat_gerai" value="<?= e(setting('alamat_gerai')) ?>"></div>
      <div><label>Estimasi Siap Ambil</label><input name="estimasi_ambil" value="<?= e(setting('estimasi_ambil')) ?>"></div>
      <?php if ($isDev): ?>
      <div style="max-width:220px"><label>Ongkir Delivery (Rp)</label><input type="number" min="0" step="1000" name="ongkir_delivery" value="<?= e(setting('ongkir_delivery', '10000')) ?>"></div>
      <?php endif; ?>
    </div>
    <div class="row">
      <div><label>Teks Jam Operasional</label><input name="jam_operasional" value="<?= e(setting('jam_operasional')) ?>"></div>
      <div><label>Jam Buka Slot (0–23)</label><input type="number" min="0" max="23" name="jam_buka" value="<?= e(setting('jam_buka')) ?>"></div>
      <div><label>Jam Tutup Slot (0–23)</label><input type="number" min="0" max="23" name="jam_tutup" value="<?= e(setting('jam_tutup')) ?>"></div>
    </div>
    <?php if ($isDev): ?>
    <div class="adm-sec-lbl" style="margin-top:16px">Khusus Developer · Tarif Ongkir &amp; Koordinat Google Maps</div>
    <div class="row">
      <div><label>Tarif Ongkir / Km (Rp)</label><input type="number" min="0" step="500" name="ongkir_per_km" value="<?= e(setting('ongkir_per_km', '2500')) ?>"></div>
      <div><label>Radius Gratis (Km)</label><input type="number" min="0" step="0.1" id="adm-rad" name="radius_gratis_km" value="<?= e(setting('radius_gratis_km', '1')) ?>"></div>
      <div><label>Latitude Gerai</label><input type="number" step="0.000001" id="adm-lat" name="gerai_lat" value="<?= e(setting('gerai_lat', '-7.402052')) ?>"></div>
      <div><label>Longitude Gerai</label><input type="number" step="0.000001" id="adm-lng" name="gerai_lng" value="<?= e(setting('gerai_lng', '109.891674')) ?>"></div>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin:10px 0 6px;flex-wrap:wrap">
      <span style="font-size:.82rem;font-weight:700;color:var(--brown)">Pratinjau Lokasi Gerai di Google Maps (otomatis mengikuti Query / Koordinat):</span>
      <div style="display:flex;gap:6px;flex-wrap:wrap">
        <button type="button" class="btn small sec" style="padding:5px 12px;font-size:.78rem" onclick="admResetOfficial()"><?= icon('pin', 14) ?> Titik Resmi Melati Snack</button>
        <button type="button" class="btn small sec" style="padding:5px 12px;font-size:.78rem" onclick="admUseGPS()"><?= icon('pin', 14) ?> Gunakan Lokasi Saya</button>
        <a class="btn small fire" id="adm-gmaps-btn" style="padding:5px 12px;font-size:.78rem" href="<?= e(setting('gmaps_link', 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7')) ?>" target="_blank" rel="noopener">Buka di Google Maps</a>
      </div>
    </div>
    <div style="height:260px;border-radius:14px;border:1px solid var(--bd);overflow:hidden;margin:0 0 12px;background:#f4ece2">
      <iframe id="adm-gmap-frame" src="<?= e('https://maps.google.com/maps?q=' . urlencode(setting('gmaps_query', 'Melati Snack Kebrengan Mojotengah')) . '&t=&z=16&ie=UTF8&iwloc=&output=embed') ?>" title="Lokasi Gerai di Google Maps" style="width:100%;height:100%;border:0" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>
    </div>
    <div class="row">
      <div><label>Query Embed Google Maps</label><input id="adm-gmaps-q" name="gmaps_query" value="<?= e(setting('gmaps_query', 'Melati Snack Kebrengan Mojotengah')) ?>" placeholder="Melati Snack Kebrengan Mojotengah"></div>
      <div><label>Tautan Tombol Google Maps</label><input id="adm-gmaps-link" name="gmaps_link" value="<?= e(setting('gmaps_link', 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7')) ?>" placeholder="https://maps.app.goo.gl/..."></div>
    </div>
    <script>
    (function(){
      var laEl=document.getElementById('adm-lat'), lnEl=document.getElementById('adm-lng');
      var qEl=document.getElementById('adm-gmaps-q'), linkEl=document.getElementById('adm-gmaps-link');
      var frame=document.getElementById('adm-gmap-frame'), btn=document.getElementById('adm-gmaps-btn');
      function updateFrame(q){
        var query = (q || '').trim();
        if(!query){
          var a=parseFloat(laEl.value), b=parseFloat(lnEl.value);
          query = (!isNaN(a) && !isNaN(b)) ? (a.toFixed(6)+','+b.toFixed(6)) : 'Melati Snack Kebrengan Mojotengah';
        }
        frame.src = 'https://maps.google.com/maps?q=' + encodeURIComponent(query) + '&t=&z=16&ie=UTF8&iwloc=&output=embed';
      }
      qEl.addEventListener('change', function(){ updateFrame(this.value); });
      linkEl.addEventListener('input', function(){ if(this.value.trim()) btn.href = this.value.trim(); });
      laEl.addEventListener('change', function(){
        var a=parseFloat(this.value), b=parseFloat(lnEl.value);
        if(!isNaN(a)&&!isNaN(b)) updateFrame(a.toFixed(6)+','+b.toFixed(6));
      });
      lnEl.addEventListener('change', function(){
        var a=parseFloat(laEl.value), b=parseFloat(this.value);
        if(!isNaN(a)&&!isNaN(b)) updateFrame(a.toFixed(6)+','+b.toFixed(6));
      });
      window.admResetOfficial=function(){
        laEl.value = '-7.402052';
        lnEl.value = '109.891674';
        qEl.value = 'Melati Snack Kebrengan Mojotengah';
        linkEl.value = 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7';
        btn.href = 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7';
        updateFrame(qEl.value);
        if(window.msToast) msToast('Lokasi dikembalikan ke titik resmi Melati Snack. Klik Simpan.');
      };
      window.admUseGPS=function(){
        if(!navigator.geolocation){ if(window.msToast) msToast('Browser tidak mendukung GPS.'); return; }
        navigator.geolocation.getCurrentPosition(function(pos){
          var a=pos.coords.latitude, b=pos.coords.longitude;
          laEl.value=a.toFixed(6); lnEl.value=b.toFixed(6);
          updateFrame(a.toFixed(6)+','+b.toFixed(6));
          if(window.msToast) msToast('Koordinat gerai diperbarui dari GPS. Klik Simpan.');
        },function(){ if(window.msToast) msToast('Izin lokasi ditolak. Atur koordinat secara manual.'); });
      };
    })();
    </script>
    <?php endif; ?>
    <?php if ($isDev): ?>
    <label>Informasi Rekening / E-Wallet Tujuan <span class="tag gray" style="margin-left:4px">Khusus Developer</span></label>
    <input name="ewallet_info" value="<?= e(setting('ewallet_info')) ?>">
    <?php endif; ?>
    <label>Tagline Footer</label>
    <textarea name="tagline" rows="2"><?= e(setting('tagline')) ?></textarea>

    <div class="row" style="margin-top:8px">
      <div><label>Judul Banner Utama</label><input name="promo_judul" value="<?= e(setting('promo_judul')) ?>"></div>
      <div style="max-width:260px"><label>Label Tombol Hero</label><input name="label_cta_hero" value="<?= e(setting('label_cta_hero', 'Pesan Sekarang')) ?>"></div>
    </div>
    <label>Deskripsi Banner Utama</label>
    <textarea name="promo_deskripsi" rows="2"><?= e(setting('promo_deskripsi')) ?></textarea>

    <div class="row">
      <div><label>Ganti Foto Hero (JPG/PNG/WEBP)</label><input type="file" name="gambar_hero" accept="image/jpeg,image/png,image/webp"></div>
      <div><label>Ganti Foto Tim (JPG/PNG/WEBP)</label><input type="file" name="gambar_tim" accept="image/jpeg,image/png,image/webp"></div>
    </div>

    <?php if ($isDev): ?>
    <div class="adm-sec-lbl" style="margin-top:16px">Khusus Developer · Palet Warna &amp; Radius Tema</div>
    <div class="row" style="margin-top:8px">
      <div><label>Warna Utama</label><input type="color" name="warna_utama" value="<?= e(setting('warna_utama', '#f06711')) ?>" style="height:42px;padding:4px"></div>
      <div><label>Warna Hover</label><input type="color" name="warna_gelap" value="<?= e(setting('warna_gelap', '#d45408')) ?>" style="height:42px;padding:4px"></div>
      <div><label>Warna Latar</label><input type="color" name="warna_latar" value="<?= e(setting('warna_latar', '#fcf6f0')) ?>" style="height:42px;padding:4px"></div>
      <div><label>Warna Gelap UI</label><input type="color" name="warna_gelap_ui" value="<?= e(setting('warna_gelap_ui', '#2d1b12')) ?>" style="height:42px;padding:4px"></div>
      <div><label>Radius Kartu (4–28 px)</label><input type="number" min="4" max="28" name="radius_kartu" value="<?= e(setting('radius_kartu', '16')) ?>"></div>
    </div>
    <?php endif; ?>

    <label>Judul Halaman Tentang</label>
    <input name="cerita_judul" value="<?= e(setting('cerita_judul')) ?>">
    <label>Deskripsi Halaman Tentang</label>
    <textarea name="cerita_isi" rows="3"><?= e(setting('cerita_isi')) ?></textarea>
    <p><button class="btn fire"><?= $isDev ? 'Simpan Pengaturan &amp; Tema' : 'Simpan Pengaturan Toko' ?></button></p>
  </form>
</div>
<?php footer_html();
