<?php
require __DIR__ . '/inc/layout.php';
$u = user();
$prof = ($u && $u['role'] === 'customer') ? Auth::profil('customer', (int)$u['id']) : null;

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama   = trim($_POST['nama'] ?? '');
    $kontak = trim($_POST['kontak'] ?? '');
    $subjek = trim($_POST['subjek'] ?? '');
    $pesan  = trim($_POST['pesan'] ?? '');
    if ($nama === '' || $kontak === '' || $subjek === '' || mb_strlen($pesan) < 5) {
        $err = 'Lengkapi nama, nomor HP/email, subjek, dan pesan (minimal 5 karakter).';
    } else {
        run('INSERT INTO pesan_kontak(nama,kontak,subjek,pesan,waktu) VALUES(?,?,?,?,?)',
            [$nama, $kontak, $subjek, mb_substr($pesan, 0, 1000), now()]);
        log_aktivitas('Pesan Kontak', "Pesan dari $nama ($kontak) — Subjek: $subjek.");
        flash('Pesan Anda berhasil dikirim. Kami akan segera menghubungi Anda.');
        ms_redirect('kontak.php');
    }
}

$toko = setting('nama_toko', 'Melati Snack');
$gLat = (float)setting('gerai_lat', '-6.200000');
$gLng = (float)setting('gerai_lng', '106.816666');
$rad  = (float)setting('radius_gratis_km', '1');
$tarif = (float)setting('ongkir_per_km', '2500');

$gmapsQuery = setting('gmaps_query', 'Melati Snack Kebrengan Mojotengah');
$gmapsEmbed = 'https://maps.google.com/maps?q=' . urlencode($gmapsQuery) . '&t=&z=16&ie=UTF8&iwloc=&output=embed';
$gmapsLink  = setting('gmaps_link', 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7');
header_html('Kontak'); ?>
<div class="page-head">
  <div><h1>Kontak &amp; gerai.</h1><p>Informasi seputar <?= e($toko) ?> serta formulir untuk menghubungi kami.</p></div>
  <a class="btn small sec" href="<?= url('katalog.php') ?>">Lihat Katalog</a>
</div>

<section class="trust-grid" style="margin:0 0 22px">
  <div class="trust-card"><span class="t-ico"><?= icon('pin', 20) ?></span><div><b>Alamat Gerai</b><small><?= e(setting('alamat_gerai')) ?></small></div></div>
  <div class="trust-card"><span class="t-ico"><?= icon('clock', 20) ?></span><div><b>Jam Operasional</b><small><?= e(setting('jam_operasional')) ?></small></div></div>
  <div class="trust-card"><span class="t-ico"><?= icon('bag', 20) ?></span><div><b>WhatsApp / Kontak</b><small><?= e(setting('wa_gerai')) ?></small></div></div>
  <div class="trust-card"><span class="t-ico"><?= icon('truck', 20) ?></span><div><b>Layanan Delivery</b><small>Gratis &le; <?= e($rad) ?> km · <?= rp($tarif) ?>/km</small></div></div>
</section>

<div class="kontak-grid" id="gerai">
  <section class="card" style="display:flex;flex-direction:column;gap:14px">
    <div class="sec-head" style="margin-bottom:0">
      <h2 style="margin:0">Lokasi gerai</h2>
      <span class="tag orange">Radius gratis <?= e($rad) ?> km</span>
    </div>
    <div style="height:310px;border-radius:calc(var(--rad,16px) - 4px);border:1px solid var(--bd);overflow:hidden;background:#f4ece2">
      <iframe src="<?= e($gmapsEmbed) ?>" title="Lokasi <?= e($toko) ?> di Google Maps" style="width:100%;height:100%;border:0" loading="lazy" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn small fire" href="<?= e($gmapsLink) ?>" target="_blank" rel="noopener"><?= icon('pin', 14) ?> Buka di Google Maps</a>
    </div>
    <div class="info-rows">
      <div><span>Estimasi Siap Ambil</span><b><?= e(setting('estimasi_ambil')) ?></b></div>
      <div><span>Metode Pembayaran</span><b>E-Wallet &amp; Tunai</b></div>
      <div><span>Koordinat Gerai</span><b><?= number_format($gLat, 5) ?>, <?= number_format($gLng, 5) ?></b></div>
    </div>
    <p class="muted" style="font-size:.84rem;margin:0"><?= e(setting('tagline')) ?></p>
  </section>

  <section class="card" id="hubungi">
    <h2 style="margin:0 0 4px">Hubungi kami</h2>
    <p class="muted" style="font-size:.86rem;margin:0 0 12px">Ada pertanyaan seputar produk, pesanan besar/arisan, atau pengiriman? <span class="req">*</span> wajib diisi.</p>
    <?php if ($err): ?><div class="alert err"><?= e($err) ?></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?>
      <div class="row">
        <div><label>Nama Lengkap <span class="req">*</span></label><input name="nama" value="<?= e($_POST['nama'] ?? ($prof['nama'] ?? '')) ?>" placeholder="Nama Anda" required></div>
        <div><label>No. HP / Email <span class="req">*</span></label><input name="kontak" value="<?= e($_POST['kontak'] ?? ($prof['no_hp'] ?? '')) ?>" placeholder="081234567890 atau email" required></div>
      </div>
      <label>Subjek <span class="req">*</span></label>
      <input name="subjek" value="<?= e($_POST['subjek'] ?? '') ?>" placeholder="mis. Pertanyaan Pesanan Arisan" required>
      <label>Pesan <span class="req">*</span></label>
      <textarea name="pesan" rows="5" maxlength="1000" placeholder="Tulis pesan Anda di sini..." required><?= e($_POST['pesan'] ?? '') ?></textarea>
      <p style="margin:16px 0 0"><button class="btn fire block" type="submit">Kirim Pesan</button></p>
    </form>
  </section>
</div>

<?php footer_html();
