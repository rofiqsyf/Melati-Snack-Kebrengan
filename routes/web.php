<?php

use App\Http\Controllers\MelatiController;
use Illuminate\Support\Facades\Route;

$pages = [
    // Storefront & Pelanggan (clean URLs)
    '/'                => 'index.php',
    '/beranda'         => 'index.php',
    '/katalog'         => 'katalog.php',
    '/produk'          => 'produk.php',
    '/paket'           => 'paket.php',
    '/promo'           => 'promo.php',
    '/favorit'         => 'favorit.php',
    '/cart'            => 'cart.php',
    '/keranjang'       => 'cart.php',
    '/pay'             => 'pay.php',
    '/orders'          => 'orders.php',
    '/pesanan'         => 'pesanan.php',
    '/nota'            => 'nota.php',
    '/notifikasi'      => 'notifikasi.php',
    '/kontak'          => 'kontak.php',
    '/tim'             => 'tim.php',
    '/gerai'           => 'gerai.php',
    '/profil'          => 'profil.php',
    '/login'           => 'login.php',
    '/register'        => 'register.php',
    '/lupa-password'   => 'lupa_password.php',
    '/logout'          => 'logout.php',

    // Admin
    '/admin'            => 'admin/index.php',
    '/admin/pesanan'    => 'admin/pesanan.php',
    '/admin/produk'     => 'admin/produk.php',
    '/admin/paket'      => 'admin/paket.php',
    '/admin/promo'      => 'admin/promo.php',
    '/admin/akun'       => 'admin/akun.php',
    '/admin/laporan'    => 'admin/laporan.php',
    '/admin/log'        => 'admin/log.php',
    '/admin/pengaturan' => 'admin/pengaturan.php',
    '/admin/backup'     => 'admin/backup.php',

    // Owner / Pemilik
    '/owner'           => 'owner/index.php',
    '/owner/laporan'   => 'owner/laporan.php',

    // Tim Developer
    '/dev'             => 'dev/index.php',
    '/dev/database'    => 'dev/database.php',
    '/dev/keamanan'    => 'dev/keamanan.php',
];

foreach ($pages as $uri => $script) {
    Route::match(['get', 'post'], $uri, fn (\Illuminate\Http\Request $request) => app(MelatiController::class)->dispatchPage($request, $script));
}

// Kompatibilitas penuh untuk seluruh URL .php (e.g., /admin/akun.php, /dev/keamanan.php)
Route::redirect('/index.php', '/');
Route::match(['get', 'post'], '/{script}', function (\Illuminate\Http\Request $request, string $script) {
    return app(MelatiController::class)->dispatchPage($request, $script);
})->where('script', '(?!inc/)[A-Za-z0-9_/-]+\.php$');
