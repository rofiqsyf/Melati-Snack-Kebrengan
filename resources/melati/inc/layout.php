<?php
require_once __DIR__ . '/bootstrap.php';
check_csrf();

function icon(string $name, int $size = 18): string {
    $a = 'width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:0 0 auto;vertical-align:middle"';
    $paths = [
        'cart'        => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>',
        'bag'         => '<path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'bell'        => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'search'      => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'sliders'     => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'plus'        => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'menu'        => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'pin'         => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'gift'        => '<polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>',
        'image'       => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
        'check'       => '<polyline points="20 6 9 17 4 12"/>',
        'x'           => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'home'        => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'grid'        => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
        'receipt'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>',
        'tag'         => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'user'        => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'heart'       => '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>',
        'star'        => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'shield'      => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/>',
        'clock'       => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'award'       => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
        'eye'         => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'     => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'lock'        => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'truck'       => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
        'chev-l'      => '<polyline points="15 18 9 12 15 6"/>',
        'chev-r'      => '<polyline points="9 18 15 12 9 6"/>',
    ];
    return '<svg ' . $a . '>' . ($paths[$name] ?? $paths['image']) . '</svg>';
}

function brand_html(string $cls = 'brand'): string {
    $parts = preg_split('/\s+/', trim(setting('nama_toko', 'Melati Snack')), 2);
    $first = strtoupper($parts[0] ?? 'MELATI');
    $rest = strtoupper($parts[1] ?? '');
    $logoFile = setting('logo_toko', 'assets/img/logo-melatisnack.png');
    $logoHtml = '';
    if ($logoFile && file_exists(BASE_DIR . '/' . $logoFile)) {
        $sz = strpos($cls, 'sm') !== false ? ' sm' : '';
        $logoHtml = '<span class="brand-logo' . $sz . '"><img src="' . e(url($logoFile)) . '" alt="' . e(setting('nama_toko', 'Melati Snack')) . '"></span>';
    }
    return '<span class="brand-wrap">' . $logoHtml . '<span class="' . $cls . '">' . e($first) . ($rest !== '' ? ' <em>' . e($rest) . '</em>' : '') . '</span></span>';
}

function cur_path(): string {
    return $GLOBALS['__melati_script'] ?? ltrim(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/');
}

function nav_link(string $path, string $label, string $extra = ''): string {
    $cls = cur_path() === $path ? ' class="active"' : '';
    $href = ($path === 'index.php' || $path === '') ? url('/') : url($path);
    return '<a href="' . $href . '"' . $cls . '>' . $label . $extra . '</a>';
}

function header_html(string $title, string $hero = ''): void {
    $u = user(); $f = flash(); $cust = $u && $u['role'] === 'customer';
    $notif = $cust ? Notifikasi::belumDibaca($u['id']) : 0;
    $cart = $cust ? Keranjang::jumlahItem($u['id']) : 0;
    $toko = setting('nama_toko', 'Melati Snack');
    ?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> – <?= e($toko) ?></title>
<link rel="icon" type="image/png" href="<?= url(setting('logo_toko', 'assets/img/logo-melatisnack.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('assets/style.css') ?>">
<?php
$wUtama = preg_match('/^#[0-9a-fA-F]{6}$/', setting('warna_utama')) ? setting('warna_utama') : '#e86a24';
$wGelap = preg_match('/^#[0-9a-fA-F]{6}$/', setting('warna_gelap')) ? setting('warna_gelap') : '#cf5614';
$wLatar = preg_match('/^#[0-9a-fA-F]{6}$/', setting('warna_latar')) ? setting('warna_latar') : '#faf6f1';
$wUi    = preg_match('/^#[0-9a-fA-F]{6}$/', setting('warna_gelap_ui')) ? setting('warna_gelap_ui') : '#5a4236';
$rad    = max(4, min(28, (int)setting('radius_kartu', '16')));
?>
<style>:root{--red:<?= $wUtama ?>;--red2:<?= $wGelap ?>;--fire:<?= $wUtama ?>;--fire2:<?= $wGelap ?>;--cream:<?= $wLatar ?>;--brown:<?= $wUi ?>;--rad:<?= $rad ?>px}</style>
</head><body>
<header class="ios-head">
  <div class="wrap ios-bar">
    <div class="ios-left">
      <button class="sq-btn mob-only" onclick="document.getElementById('desk-nav').classList.toggle('open')" aria-label="Menu"><?= icon('menu', 19) ?></button>
      <a href="<?= url('/') ?>" class="brand-link"><?= brand_html('brand') ?></a>
    </div>
    <nav class="desk-nav" id="desk-nav">
      <?php if (!$u || $cust): ?>
        <?= nav_link('index.php', 'Beranda') ?>
        <?= nav_link('katalog.php', 'Katalog') ?>
        <?= nav_link('promo.php', 'Promo') ?>
        <?php if ($cust): ?><?= nav_link('orders.php', 'Pesanan') ?><?php endif; ?>
        <?= nav_link('kontak.php', 'Kontak') ?>
      <?php elseif ($u['role'] === 'admin'):
        $admPes = (int)fetch_one("SELECT COUNT(*) n FROM pesanan WHERE status IN ('Diproses','Dikemas','Siap Diambil','Dikirim','Menunggu Verifikasi')")['n'];
        $admLow = (int)fetch_one('SELECT COUNT(*) n FROM produk WHERE stok <= 5')['n'];
        $admMsg = (int)fetch_one('SELECT COUNT(*) n FROM pesan_kontak WHERE dibaca = 0')['n'];
      ?>
        <?= nav_link('admin/index.php', 'Dasbor') ?>
        <?= nav_link('admin/pesanan.php', 'Pesanan', $admPes ? " <span class='nav-badge'>$admPes</span>" : '') ?>
        <?= nav_link('admin/produk.php', 'Produk', $admLow ? " <span class='nav-badge warn'>$admLow</span>" : '') ?>
        <?= nav_link('admin/paket.php', 'Paket') ?>
        <?= nav_link('admin/promo.php', 'Promo') ?>
        <?= nav_link('admin/akun.php', 'Pelanggan') ?>
        <?= nav_link('admin/laporan.php', 'Laporan') ?>
        <?= nav_link('admin/log.php', 'Pesan', $admMsg ? " <span class='nav-badge'>$admMsg</span>" : '') ?>
        <?= nav_link('admin/pengaturan.php', 'Pengaturan') ?>
      <?php elseif ($u['role'] === 'developer'): ?>
        <?= nav_link('dev/index.php', 'Dasbor Dev') ?>
        <?= nav_link('dev/database.php', 'Database') ?>
        <?= nav_link('dev/keamanan.php', 'Keamanan') ?>
        <?= nav_link('admin/akun.php', 'Akun') ?>
        <?= nav_link('admin/log.php', 'Log') ?>
        <?= nav_link('admin/pengaturan.php', 'Pengaturan') ?>
        <a href="<?= url('admin/backup.php') ?>">Backup DB</a>
      <?php else: ?>
        <?= nav_link('owner/index.php', 'Ringkasan') ?>
        <?= nav_link('owner/laporan.php', 'Laporan') ?>
      <?php endif; ?>
    </nav>
    <div class="ios-right">
      <?php if ($cust): ?>
        <a class="sq-btn" href="<?= url('notifikasi.php') ?>" aria-label="Notifikasi"><?= icon('bell', 18) ?><?php if ($notif): ?><span class="dot-cnt"><?= $notif ?></span><?php endif; ?></a>
        <a class="sq-btn" href="<?= url('cart.php') ?>" aria-label="Keranjang"><?= icon('bag', 18) ?><?php if ($cart): ?><span class="dot-cnt"><?= $cart ?></span><?php endif; ?></a>
        <a class="sq-btn desk-only" href="<?= url('profil.php') ?>" aria-label="Profil" title="Profil"><?= icon('user', 18) ?></a>
      <?php elseif ($u): ?>
        <a class="sq-btn desk-only" href="<?= url('profil.php') ?>" aria-label="Profil <?= e($u['nama']) ?>" title="<?= e($u['nama'] . ' (' . $u['role'] . ')') ?>"><?= icon('user', 18) ?></a>
        <a class="btn small btn-logout" href="<?= url('logout.php') ?>">Keluar</a>
      <?php else: ?>
        <a class="btn small sec desk-only" href="<?= url('login.php') ?>">Masuk</a>
        <a class="btn small fire" href="<?= url('register.php') ?>">Daftar</a>
      <?php endif; ?>
    </div>
  </div>
</header>
<?= $hero ?>
<main class="wrap content">
<?php if ($f): ?><div class="alert <?= $f[1] ?> auto-alert" data-ms="<?= $f[1] === 'err' ? 6000 : 4500 ?>" role="alert"><span><?= e($f[0]) ?></span><button type="button" class="alert-close" aria-label="Tutup notifikasi" onclick="dismissAlert(this.parentElement)"><?= icon('x', 15) ?></button><i class="alert-prog" style="animation-duration:<?= $f[1] === 'err' ? '6s' : '4.5s' ?>"></i></div><?php endif;
}

function footer_html(): void {
    $u = user(); $cust = $u && $u['role'] === 'customer'; $cp = cur_path();
    ?></main>
<footer class="site-foot">
  <div class="wrap foot-grid">
    <div><?= brand_html('brand sm') ?><p class="fm"><?= e(setting('tagline')) ?></p></div>
    <div><h4>Belanja</h4><a href="<?= url('index.php') ?>">Beranda</a><a href="<?= url('katalog.php') ?>">Katalog Produk</a><a href="<?= url('katalog.php?kat=Paket+Hemat') ?>">Paket Hemat</a><a href="<?= url('promo.php') ?>">Promo &amp; Voucher</a></div>
    <div><h4>Informasi</h4><a href="<?= url('favorit.php') ?>">Favorit Saya</a><a href="<?= url('kontak.php') ?>">Kontak &amp; Gerai</a><a href="<?= url('login.php') ?>">Masuk Akun</a></div>
    <div><h4>Gerai</h4><p class="fm"><?= e(setting('alamat_gerai')) ?><br><?= e(setting('jam_operasional')) ?><br>WA: <?= e(setting('wa_gerai')) ?></p></div>
  </div>
  <div class="foot-bar">&copy; <?= date('Y') ?> <?= e(setting('nama_toko', 'Melati Snack')) ?> · Sistem Informasi Pemasaran &amp; Administrasi Penjualan</div>
</footer>
<?php if (!$u || $cust): ?>
<nav class="mob-tab" aria-label="Navigasi bawah">
  <a href="<?= url('index.php') ?>" class="<?= $cp === 'index.php' ? 'on' : '' ?>"><?= icon('home', 20) ?><span>Beranda</span></a>
  <a href="<?= url('katalog.php') ?>" class="<?= $cp === 'katalog.php' ? 'on' : '' ?>"><?= icon('grid', 20) ?><span>Katalog</span></a>
  <a href="<?= url($cust ? 'orders.php' : 'cart.php') ?>" class="mid<?= in_array($cp, ['orders.php', 'cart.php'], true) ? ' on' : '' ?>"><span class="mid-ico"><?= icon('receipt', 21) ?></span><span>Pesanan</span></a>
  <a href="<?= url('promo.php') ?>" class="<?= $cp === 'promo.php' ? 'on' : '' ?>"><?= icon('tag', 20) ?><span>Promo</span></a>
  <a href="<?= url($cust ? 'profil.php' : 'login.php') ?>" class="<?= in_array($cp, ['profil.php', 'login.php'], true) ? 'on' : '' ?>"><?= icon('user', 20) ?><span><?= $cust ? 'Profil' : 'Masuk' ?></span></a>
</nav>
<?php endif; ?>
<div id="ms-toast" class="ms-toast" role="status" aria-live="polite"></div>
<script>
window.dismissAlert=function(el){
  if(!el || el.classList.contains('hiding')) return;
  el.classList.add('hiding');
  setTimeout(function(){ el.remove(); },260);
};
(function(){
  document.querySelectorAll('.auto-alert').forEach(function(el){
    var ms=parseInt(el.dataset.ms,10)||4500;
    var prog=el.querySelector('.alert-prog');
    var timer=setTimeout(function(){ dismissAlert(el); }, ms);
    el.addEventListener('mouseenter',function(){ clearTimeout(timer); if(prog) prog.style.animationPlayState='paused'; });
    el.addEventListener('mouseleave',function(){ if(prog) prog.style.animationPlayState='running'; timer=setTimeout(function(){ dismissAlert(el); }, 2500); });
  });
})();
window.msToast=function(msg){var t=document.getElementById('ms-toast');if(!t)return;t.textContent=msg;t.classList.add('show');clearTimeout(window._mst);window._mst=setTimeout(function(){t.classList.remove('show');},2200);};
window.copyKode=function(k){if(navigator.clipboard){navigator.clipboard.writeText(k).then(function(){msToast('Kode '+k+' disalin.');});}else{var i=document.createElement('input');i.value=k;document.body.appendChild(i);i.select();document.execCommand('copy');i.remove();msToast('Kode '+k+' disalin.');}};
window.togglePw=function(id,btn){var el=document.getElementById(id);if(!el)return;var show=el.type==='password';el.type=show?'text':'password';btn.classList.toggle('showing',show);btn.setAttribute('aria-label',show?'Sembunyikan password':'Lihat password');};
document.addEventListener('click',function(e){
  var b=e.target.closest('.fav-btn'); if(!b) return; e.preventDefault();
  var id=b.dataset.id, k='ms_favs', s=JSON.parse(localStorage.getItem(k)||'[]'), i=s.indexOf(id);
  if(i>=0){s.splice(i,1);b.classList.remove('liked');msToast('Dihapus dari favorit.');}else{s.push(id);b.classList.add('liked');msToast('Disimpan ke favorit.');}
  localStorage.setItem(k,JSON.stringify(s));
});
(function(){var s=JSON.parse(localStorage.getItem('ms_favs')||'[]');document.querySelectorAll('.fav-btn').forEach(function(b){if(s.indexOf(b.dataset.id)>=0)b.classList.add('liked');});})();
</script>
</body></html><?php }

function badge_status(string $s): string {
    $c = [
        'Dibayar' => 'green', 'Selesai' => 'green',
        'Diproses' => 'blue', 'Dikemas' => 'amber',
        'Siap Diambil' => 'orange', 'Dikirim' => 'orange', 'Dibatalkan' => 'red',
        'Menunggu Verifikasi' => 'blue', 'Menunggu Pembayaran' => 'amber',
    ][$s] ?? 'gray';
    return "<span class='tag $c'>" . e($s) . '</span>';
}
function foto(?string $g, string $iconName = 'image', string $cls = 'ph'): string {
    if ($g && file_exists(BASE_DIR . '/' . $g)) {
        return '<img class="' . $cls . '" src="' . e(img_url($g)) . '" alt="" loading="lazy">';
    }
    $sz = $cls === 'thumb' ? 20 : ($cls === 'cat-img' ? 22 : 38);
    return '<div class="' . $cls . ' emo">' . icon($iconName, $sz) . '</div>';
}
function stars_html(float $rating, int $size = 13): string {
    $out = '<span class="stars" aria-label="Rating ' . e($rating) . ' dari 5">';
    for ($i = 1; $i <= 5; $i++) {
        $fill = $i <= round($rating) ? '#f59e0b' : 'none';
        $stroke = $i <= round($rating) ? '#f59e0b' : '#d6c7b4';
        $out .= '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="' . $fill . '" stroke="' . $stroke . '" stroke-width="2" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';
    }
    return $out . '</span>';
}
