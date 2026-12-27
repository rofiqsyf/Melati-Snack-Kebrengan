<?php
// Bootstrap Laravel 13 adapter: menggunakan koneksi DB, session, CSRF, dan path milik Laravel.
if (session_status() === PHP_SESSION_NONE && !function_exists('app')) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

if (!defined('BASE_DIR')) {
    define('BASE_DIR', function_exists('public_path') ? public_path() : dirname(__DIR__));
}
if (!defined('DB_FILE')) {
    define('DB_FILE', function_exists('database_path') ? database_path('database.sqlite') : dirname(__DIR__) . '/data/melatisnack.sqlite');
}
if (!defined('UPLOAD_DIR')) {
    define('UPLOAD_DIR', BASE_DIR . '/uploads');
}
if (!defined('BASE_URL')) {
    define('BASE_URL', '');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(dirname(DB_FILE))) mkdir(dirname(DB_FILE), 0777, true);
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0777, true);
    if (function_exists('app') && class_exists(\Illuminate\Support\Facades\DB::class)) {
        $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
    } else {
        $pdo = new PDO('sqlite:' . DB_FILE);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    static $migrated = false;
    if (!$migrated) {
        $migrated = true;
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $hasProduk = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='produk'")->fetchColumn();
            if (!$hasProduk) { install_schema($pdo); seed($pdo); }
            else { migrate_schema($pdo); }
        }
    }
    return $pdo;
}
function db_driver(): string {
    return (string)db()->getAttribute(PDO::ATTR_DRIVER_NAME);
}

function default_settings(): array {
    return [
        'nama_toko'       => 'Melati Snack',
        'tagline'         => 'Camilan rumahan renyah dengan pemesanan online real-time, pembayaran e-wallet/tunai, dan pengambilan cepat di gerai.',
        'alamat_gerai'    => 'Kebrengan, Mojotengah, Wonosobo',
        'jam_operasional' => '08.00 – 20.00 WIB, setiap hari',
        'jam_buka'        => '8',
        'jam_tutup'       => '20',
        'wa_gerai'        => '0812-3456-7890',
        'estimasi_ambil'  => '25–35 menit',
        'ewallet_info'    => 'DANA / OVO / GoPay 0812-3456-7890 a.n. Melati Snack',
        'promo_judul'     => 'Belanja camilan segar & renyah langsung dari gerai.',
        'promo_deskripsi' => 'Stok terpantau real-time, pembayaran e-wallet atau tunai, dan siap diambil dalam 25–35 menit. Hemat lebih banyak lewat Paket Bundling.',
        'cerita_judul'    => 'Ngemil bareng, makin seru.',
        'cerita_isi'      => 'Bawa sekotak camilan ke arisan, nonton bareng, atau kumpul keluarga. Melati Snack dikelola dengan resep rumahan, dan kini pemesanannya serba digital: katalog real-time, stok akurat, dan nota otomatis.',
        'warna_utama'     => '#e86a24',
        'warna_gelap'     => '#cf5614',
        'warna_latar'     => '#faf6f1',
        'warna_gelap_ui'  => '#5a4236',
        'radius_kartu'    => '16',
        'label_cta_hero'  => 'Pesan Sekarang',
        'gambar_hero'     => 'assets/img/hero.jpg',
        'gambar_tim'      => 'assets/img/friends.jpg',
        'ongkir_delivery' => '10000',
        'gerai_lat'       => '-7.402052',
        'gerai_lng'       => '109.891674',
        'ongkir_per_km'   => '2500',
        'radius_gratis_km'=> '1',
        'gmaps_query'     => 'Melati Snack Kebrengan Mojotengah',
        'gmaps_link'      => 'https://maps.app.goo.gl/4pRWcmssmRGdd3WS7',
    ];
}

function seed_ulasan(PDO $p): void {
    $cid = (int)$p->query('SELECT id_pengguna FROM customer LIMIT 1')->fetchColumn();
    if (!$cid) return;
    $u = $p->prepare('INSERT INTO ulasan(id_produk,id_pengguna,rating,komentar,tgl_ulasan) VALUES(?,?,?,?,?)');
    $u->execute([1, $cid, 5, 'Brownies basahnya lembut dan nyoklat banget, tidak enek. Anak-anak suka sekali.', date('Y-m-d H:i:s', strtotime('-2 day'))]);
    $u->execute([2, $cid, 5, 'Brownies kering toplesnya renyah tahan lama, pas buat teman kerja.', date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $u->execute([3, $cid, 5, 'Pukis basahnya empuk dan harum, manisnya pas. Selalu repeat order.', date('Y-m-d H:i:s', strtotime('-3 day'))]);
    $u->execute([8, $cid, 5, 'Nastar lumer di mulut, selai nanasnya terasa asli buatan rumah.', date('Y-m-d H:i:s', strtotime('-4 day'))]);
    $u->execute([10, $cid, 5, 'Kastengel kejunya gurih banget dan super renyah.', date('Y-m-d H:i:s', strtotime('-2 day'))]);
}

function migrate_schema(PDO $p): void {
    $cols = array_column($p->query('PRAGMA table_info(produk)')->fetchAll(), 'name');
    if (!in_array('kategori', $cols, true)) {
        $p->exec("ALTER TABLE produk ADD COLUMN kategori VARCHAR(40) NOT NULL DEFAULT 'Camilan'");
        $map = [
            'Keripik Pisang' => 'Keripik',
            'Keripik Singkong Balado' => 'Keripik',
            'Kacang Bawang' => 'Kacang & Goreng',
            'Rempeyek Kacang' => 'Kacang & Goreng',
            'Stik Keju' => 'Camilan Gurih',
            'Makaroni Pedas' => 'Camilan Gurih',
            'Kue Kering Nastar' => 'Kue Kering',
    ];
        $u = $p->prepare('UPDATE produk SET kategori=? WHERE nama=?');
        foreach ($map as $n => $k) $u->execute([$k, $n]);
    }
    $p->exec("CREATE TABLE IF NOT EXISTS pengaturan (kunci VARCHAR(50) PRIMARY KEY, nilai TEXT NOT NULL)");
    $ins = $p->prepare('INSERT OR IGNORE INTO pengaturan(kunci,nilai) VALUES(?,?)');
    foreach (default_settings() as $k => $v) $ins->execute([$k, $v]);

    $p->exec("CREATE TABLE IF NOT EXISTS tim (id_tim INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, jabatan VARCHAR(100) NOT NULL, deskripsi TEXT, urutan INT NOT NULL DEFAULT 0)");
    if ((int)$p->query('SELECT COUNT(*) FROM tim')->fetchColumn() === 0) {
        $t = $p->prepare('INSERT INTO tim(nama,jabatan,deskripsi,urutan) VALUES(?,?,?,?)');
        $t->execute(['Ibu Solekhah', 'Pemilik Melati Snack', 'Mengawasi kualitas resep, stok, dan laporan penjualan.', 1]);
        $t->execute(['Choirur Ridwan', 'Admin & Verifikasi Pesanan', 'Mengelola produk, paket hemat, pesanan masuk, dan verifikasi pembayaran.', 2]);
        $t->execute(['Tim Developer', 'Pemeliharaan Sistem', 'Menjaga keandalan, keamanan, dan pencadangan data aplikasi.', 3]);
    }

    $p->exec("CREATE TABLE IF NOT EXISTS ulasan (id_ulasan INTEGER PRIMARY KEY AUTOINCREMENT, id_produk INT NOT NULL REFERENCES produk(id_produk) ON DELETE CASCADE, id_pengguna INT NOT NULL REFERENCES customer(id_pengguna) ON DELETE CASCADE, rating INT NOT NULL CHECK(rating BETWEEN 1 AND 5), komentar TEXT, tgl_ulasan DATETIME NOT NULL)");
    if ((int)$p->query('SELECT COUNT(*) FROM ulasan')->fetchColumn() === 0) seed_ulasan($p);

    $pcols = array_column($p->query('PRAGMA table_info(pesanan)')->fetchAll(), 'name');
    if (!in_array('kode_promo', $pcols, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN kode_promo VARCHAR(30)");
    if (!in_array('diskon', $pcols, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN diskon DECIMAL(10,2) NOT NULL DEFAULT 0");
    if (!in_array('metode_ambil', $pcols, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN metode_ambil VARCHAR(20) NOT NULL DEFAULT 'pickup'");
    if (!in_array('alamat_kirim', $pcols, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN alamat_kirim TEXT");
    if (!in_array('ongkir', $pcols, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN ongkir DECIMAL(10,2) NOT NULL DEFAULT 0");

    $p->exec("CREATE TABLE IF NOT EXISTS promo (id_promo INTEGER PRIMARY KEY AUTOINCREMENT, kode VARCHAR(30) UNIQUE NOT NULL, judul VARCHAR(100) NOT NULL, deskripsi TEXT, tipe VARCHAR(10) NOT NULL DEFAULT 'persen', nilai DECIMAL(10,2) NOT NULL, min_belanja DECIMAL(10,2) NOT NULL DEFAULT 0, maks_diskon DECIMAL(10,2) NOT NULL DEFAULT 0, kuota INT NOT NULL DEFAULT 100, terpakai INT NOT NULL DEFAULT 0, berlaku_sampai DATE, aktif INT NOT NULL DEFAULT 1)");
    if ((int)$p->query('SELECT COUNT(*) FROM promo')->fetchColumn() === 0) seed_promo($p);

    foreach (['admin' => 'Choirur Ridwan', 'pemilik' => 'Ibu Solekhah'] as $tbl => $defNama) {
        $tc = array_column($p->query("PRAGMA table_info($tbl)")->fetchAll(), 'name');
        if (!in_array('nama', $tc, true)) {
            $p->exec("ALTER TABLE $tbl ADD COLUMN nama VARCHAR(100)");
            $p->prepare("UPDATE $tbl SET nama=? WHERE nama IS NULL OR nama=''")->execute([$defNama]);
        }
        if (!in_array('no_hp', $tc, true)) {
            $p->exec("ALTER TABLE $tbl ADD COLUMN no_hp VARCHAR(20)");
        }
        if (!in_array('email', $tc, true)) {
            $p->exec("ALTER TABLE $tbl ADD COLUMN email VARCHAR(120)");
        }
    }
    $cc = array_column($p->query('PRAGMA table_info(customer)')->fetchAll(), 'name');
    if (!in_array('email', $cc, true)) $p->exec("ALTER TABLE customer ADD COLUMN email VARCHAR(120)");
    if (!in_array('alamat', $cc, true)) {
        $p->exec("ALTER TABLE customer ADD COLUMN alamat TEXT");
        $p->exec("UPDATE customer SET alamat='Jl. Mawar No. 18, RT 03/RW 02, Kota Anda' WHERE username='pelanggan' AND (alamat IS NULL OR alamat='')");
    }
    if (!in_array('lat', $cc, true)) {
        $p->exec("ALTER TABLE customer ADD COLUMN lat DOUBLE");
        $p->exec("UPDATE customer SET lat=-6.218000 WHERE username='pelanggan' AND lat IS NULL");
    }
    if (!in_array('lng', $cc, true)) {
        $p->exec("ALTER TABLE customer ADD COLUMN lng DOUBLE");
        $p->exec("UPDATE customer SET lng=106.828000 WHERE username='pelanggan' AND lng IS NULL");
    }
    $pc2 = array_column($p->query('PRAGMA table_info(pesanan)')->fetchAll(), 'name');
    if (!in_array('jarak_km', $pc2, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN jarak_km DECIMAL(8,2) NOT NULL DEFAULT 0");
    if (!in_array('lat_kirim', $pc2, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN lat_kirim DOUBLE");
    if (!in_array('lng_kirim', $pc2, true)) $p->exec("ALTER TABLE pesanan ADD COLUMN lng_kirim DOUBLE");

    $p->exec("CREATE TABLE IF NOT EXISTS developer (id_dev INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50) UNIQUE NOT NULL, password VARCHAR(255) NOT NULL, nama VARCHAR(100), no_hp VARCHAR(20), email VARCHAR(120))");
    if ((int)$p->query('SELECT COUNT(*) FROM developer')->fetchColumn() === 0) {
        $p->prepare('INSERT INTO developer(username,password,nama,no_hp) VALUES(?,?,?,?)')->execute(['developer', password_hash('developer123', PASSWORD_DEFAULT), 'Tim Developer', '081234567893']);
    }
    $p->exec("CREATE TABLE IF NOT EXISTS ip_blacklist (ip VARCHAR(45) PRIMARY KEY, alasan TEXT, diblokir_oleh VARCHAR(60), waktu DATETIME NOT NULL)");

    $p->exec("CREATE TABLE IF NOT EXISTS log_aktivitas (id_log INTEGER PRIMARY KEY AUTOINCREMENT, waktu DATETIME NOT NULL, peran VARCHAR(20) NOT NULL, id_user INT, username VARCHAR(60), aksi VARCHAR(50) NOT NULL, deskripsi TEXT NOT NULL, ip VARCHAR(45))");
    $p->exec("CREATE TABLE IF NOT EXISTS pesan_kontak (id_pesan INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, kontak VARCHAR(100) NOT NULL, subjek VARCHAR(120) NOT NULL, pesan TEXT NOT NULL, waktu DATETIME NOT NULL, dibaca INT NOT NULL DEFAULT 0)");
    $pkc = array_column($p->query('PRAGMA table_info(pesan_kontak)')->fetchAll(), 'name');
    if (!in_array('dibaca', $pkc, true)) $p->exec('ALTER TABLE pesan_kontak ADD COLUMN dibaca INT NOT NULL DEFAULT 0');
}

function seed_promo(PDO $p): void {
    $pr = $p->prepare('INSERT INTO promo(kode,judul,deskripsi,tipe,nilai,min_belanja,maks_diskon,kuota,terpakai,berlaku_sampai,aktif) VALUES(?,?,?,?,?,?,?,?,?,?,1)');
    $exp = fn($d) => date('Y-m-d', strtotime("+$d day"));
    $pr->execute(['MELATI10', 'Diskon 10% Semua Menu', 'Potongan 10% untuk semua produk satuan maupun paket hemat.', 'persen', 10, 25000, 15000, 100, 12, $exp(30)]);
    $pr->execute(['HEMAT5K', 'Voucher Hemat Rp 5.000', 'Potongan langsung Rp 5.000 tanpa ribet untuk belanja harian.', 'nominal', 5000, 20000, 5000, 80, 19, $exp(21)]);
    $pr->execute(['ARISAN20', 'Spesial Arisan 20%', 'Belanja ramai-ramai makin hemat 20% hingga Rp 30.000.', 'persen', 20, 80000, 30000, 50, 7, $exp(45)]);
    $pr->execute(['WEEKEND15', 'Promo Akhir Pekan 15%', 'Nikmati diskon 15% untuk stok camilan kumpul keluarga.', 'persen', 15, 40000, 20000, 60, 24, $exp(14)]);
}

function install_schema(PDO $p): void {
    $p->exec("
    CREATE TABLE admin (id_admin INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50) UNIQUE NOT NULL, password VARCHAR(255) NOT NULL, nama VARCHAR(100), no_hp VARCHAR(20), email VARCHAR(120));
    CREATE TABLE pemilik (id_pemilik INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50) UNIQUE NOT NULL, password VARCHAR(255) NOT NULL, nama VARCHAR(100), no_hp VARCHAR(20), email VARCHAR(120));
    CREATE TABLE developer (id_dev INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50) UNIQUE NOT NULL, password VARCHAR(255) NOT NULL, nama VARCHAR(100), no_hp VARCHAR(20), email VARCHAR(120));
    CREATE TABLE customer (id_pengguna INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(50) UNIQUE NOT NULL, password VARCHAR(255) NOT NULL,
        nama VARCHAR(100), no_hp VARCHAR(20), email VARCHAR(120), alamat TEXT, lat DOUBLE, lng DOUBLE);
    CREATE TABLE produk (id_produk INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, kategori VARCHAR(40) NOT NULL DEFAULT 'Camilan', harga DECIMAL(10,2) NOT NULL,
        stok INT NOT NULL DEFAULT 0, deskripsi TEXT, gambar VARCHAR(255));
    CREATE TABLE paket (id_paket INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, deskripsi TEXT, harga DECIMAL(10,2) NOT NULL, aktif INT NOT NULL DEFAULT 1);
    CREATE TABLE paket_item (id_paket INT NOT NULL REFERENCES paket(id_paket) ON DELETE CASCADE, id_produk INT NOT NULL REFERENCES produk(id_produk), qty INT NOT NULL, PRIMARY KEY(id_paket,id_produk));
    CREATE TABLE keranjang (id_keranjang INTEGER PRIMARY KEY AUTOINCREMENT,
        id_pengguna INT NOT NULL REFERENCES customer(id_pengguna) ON DELETE CASCADE,
        id_produk INT REFERENCES produk(id_produk) ON DELETE CASCADE, id_paket INT REFERENCES paket(id_paket) ON DELETE CASCADE,
        nm_produk VARCHAR(100), jumlah DECIMAL(10,2) NOT NULL, tgl_update DATETIME);
    CREATE TABLE pesanan (id_pesanan INTEGER PRIMARY KEY AUTOINCREMENT,
        id_pengguna INT NOT NULL REFERENCES customer(id_pengguna), id_admin INT REFERENCES admin(id_admin),
        tgl_pesanan DATETIME NOT NULL, tot_harga DECIMAL(10,2) NOT NULL, status VARCHAR(25) NOT NULL, waktu_ambil VARCHAR(40), catatan TEXT, kode_promo VARCHAR(30), diskon DECIMAL(10,2) NOT NULL DEFAULT 0, metode_ambil VARCHAR(20) NOT NULL DEFAULT 'pickup', alamat_kirim TEXT, ongkir DECIMAL(10,2) NOT NULL DEFAULT 0, jarak_km DECIMAL(8,2) NOT NULL DEFAULT 0, lat_kirim DOUBLE, lng_kirim DOUBLE);
    CREATE TABLE detail_pesanan (id_detail INTEGER PRIMARY KEY AUTOINCREMENT,
        id_pesanan INT NOT NULL REFERENCES pesanan(id_pesanan) ON DELETE CASCADE,
        id_produk INT REFERENCES produk(id_produk), id_paket INT REFERENCES paket(id_paket),
        nm_produk VARCHAR(100), jumlah DECIMAL(10,2) NOT NULL, subtotal DECIMAL(10,2) NOT NULL);
    CREATE TABLE pembayaran (id_pembayaran INTEGER PRIMARY KEY AUTOINCREMENT,
        id_pesanan INT NOT NULL REFERENCES pesanan(id_pesanan) ON DELETE CASCADE,
        metode_pembayaran VARCHAR(20) NOT NULL, waktu DATETIME, status VARCHAR(20) NOT NULL, bukti VARCHAR(255));
    CREATE TABLE pembayaran_ewallet (id_ewallet INTEGER PRIMARY KEY AUTOINCREMENT,
        id_pembayaran INT NOT NULL REFERENCES pembayaran(id_pembayaran) ON DELETE CASCADE,
        nama_mbanking VARCHAR(50), no_rek VARCHAR(30), jumlah_bayar DECIMAL(10,2), waktu_bayar DATETIME);
    CREATE TABLE notifikasi (id_notifikasi INTEGER PRIMARY KEY AUTOINCREMENT,
        id_pengguna INT NOT NULL REFERENCES customer(id_pengguna) ON DELETE CASCADE,
        jenis VARCHAR(20) DEFAULT 'pesanan', judul VARCHAR(100), isi TEXT, waktu_kirim DATETIME, dibaca INT DEFAULT 0);
    CREATE TABLE laporan (id_laporan INTEGER PRIMARY KEY AUTOINCREMENT, id_admin INT REFERENCES admin(id_admin),
        tanggal DATETIME, periode_awal DATE, periode_akhir DATE, tot_penjualan DECIMAL(10,2), jml_pesanan INT);
    CREATE TABLE pengaturan (kunci VARCHAR(50) PRIMARY KEY, nilai TEXT NOT NULL);
    CREATE TABLE tim (id_tim INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, jabatan VARCHAR(100) NOT NULL, deskripsi TEXT, urutan INT NOT NULL DEFAULT 0);
    CREATE TABLE ulasan (id_ulasan INTEGER PRIMARY KEY AUTOINCREMENT, id_produk INT NOT NULL REFERENCES produk(id_produk) ON DELETE CASCADE, id_pengguna INT NOT NULL REFERENCES customer(id_pengguna) ON DELETE CASCADE, rating INT NOT NULL CHECK(rating BETWEEN 1 AND 5), komentar TEXT, tgl_ulasan DATETIME NOT NULL);
    CREATE TABLE promo (id_promo INTEGER PRIMARY KEY AUTOINCREMENT, kode VARCHAR(30) UNIQUE NOT NULL, judul VARCHAR(100) NOT NULL, deskripsi TEXT, tipe VARCHAR(10) NOT NULL DEFAULT 'persen', nilai DECIMAL(10,2) NOT NULL, min_belanja DECIMAL(10,2) NOT NULL DEFAULT 0, maks_diskon DECIMAL(10,2) NOT NULL DEFAULT 0, kuota INT NOT NULL DEFAULT 100, terpakai INT NOT NULL DEFAULT 0, berlaku_sampai DATE, aktif INT NOT NULL DEFAULT 1);
    CREATE TABLE log_aktivitas (id_log INTEGER PRIMARY KEY AUTOINCREMENT, waktu DATETIME NOT NULL, peran VARCHAR(20) NOT NULL, id_user INT, username VARCHAR(60), aksi VARCHAR(50) NOT NULL, deskripsi TEXT NOT NULL, ip VARCHAR(45));
    CREATE TABLE ip_blacklist (ip VARCHAR(45) PRIMARY KEY, alasan TEXT, diblokir_oleh VARCHAR(60), waktu DATETIME NOT NULL);
    CREATE TABLE pesan_kontak (id_pesan INTEGER PRIMARY KEY AUTOINCREMENT, nama VARCHAR(100) NOT NULL, kontak VARCHAR(100) NOT NULL, subjek VARCHAR(120) NOT NULL, pesan TEXT NOT NULL, waktu DATETIME NOT NULL, dibaca INT NOT NULL DEFAULT 0);
    ");
}

function seed(PDO $p): void {
    $h = fn($s) => password_hash($s, PASSWORD_DEFAULT);
    $p->prepare('INSERT INTO admin(username,password,nama,no_hp) VALUES(?,?,?,?)')->execute(['admin', $h('admin123'), 'Choirur Ridwan', '081234567891']);
    $p->prepare('INSERT INTO pemilik(username,password,nama,no_hp) VALUES(?,?,?,?)')->execute(['pemilik', $h('pemilik123'), 'Ibu Solekhah', '081234567892']);
    $p->prepare('INSERT INTO developer(username,password,nama,no_hp) VALUES(?,?,?,?)')->execute(['developer', $h('developer123'), 'Tim Developer', '081234567893']);
    $p->prepare('INSERT INTO customer(username,password,nama,no_hp,alamat,lat,lng) VALUES(?,?,?,?,?,?,?)')->execute(['pelanggan', $h('pelanggan123'), 'Pelanggan Demo', '081234567890', 'Jl. Mawar No. 18, RT 03/RW 02, Kota Anda', -6.218000, 106.828000]);
    $items = [
        ['Brownies Basah', 'Brownies & Bolu', 35000, 28, 'Brownies panggang lembut & fudgy dengan cokelat asli premium.'],
        ['Brownies Kering Toples', 'Kue Kering', 28000, 32, 'Brownies kering renyah rasa cokelat pekat dalam kemasan toples praktis.'],
        ['Pukis Basah', 'Kue Basah', 18000, 40, 'Pukis empuk lembut rasa manis gurih, pas untuk teman minum teh sore.'],
        ['Pukis Kering Toples', 'Kue Kering', 25000, 26, 'Pukis kering garing tahan lama dalam kemasan toples rapat.'],
        ['Bolu Coklat', 'Brownies & Bolu', 32000, 22, 'Bolu lembut aroma cokelat klasik dengan tekstur halus dan moist.'],
        ['Bolu Keju', 'Brownies & Bolu', 34000, 18, 'Bolu panggang lembut bertabur parutan keju cheddar gurih melimpah.'],
        ['Bolu Pisang', 'Brownies & Bolu', 30000, 20, 'Bolu pisang harum manis alami dari pisang pilihan tanpa pengawet.'],
        ['Nastar', 'Kue Kering', 45000, 24, 'Kue kering nastar lumer dengan isian selai nanas rumahan.'],
        ['Roti Kacang', 'Kue Kering', 30000, 30, 'Roti kacang klasik renyah gurih dari kacang tanah sangrai pilihan.'],
        ['Kastengel', 'Kue Kering', 48000, 15, 'Kue kering keju edam & cheddar gurih renyah, favorit segala acara.'],
    ];
    $s = $p->prepare('INSERT INTO produk(nama,kategori,harga,stok,deskripsi,gambar) VALUES(?,?,?,?,?,?)');
    foreach ($items as $k => $i) { $i[] = 'assets/img/p' . ($k + 1) . '.jpg'; $s->execute($i); }
    $pk = [
        ['Paket Ngopi Santai', '1 Brownies Basah + 1 Pukis Basah, pas untuk menemani teh atau kopi sore.', 45000, [[1,1],[3,1]]],
        ['Paket Toples Favorit', '1 Brownies Kering Toples + 1 Pukis Kering Toples + 1 Roti Kacang untuk stok camilan di rumah.', 72000, [[2,1],[4,1],[9,1]]],
        ['Paket Lebaran & Arisan', '1 Nastar + 1 Kastengel + 1 Bolu Keju + 1 Bolu Coklat untuk jamuan keluarga & arisan.', 139000, [[8,1],[10,1],[6,1],[5,1]]],
    ];
    foreach ($pk as $x) {
        $p->prepare('INSERT INTO paket(nama,deskripsi,harga) VALUES(?,?,?)')->execute([$x[0], $x[1], $x[2]]);
        $id = (int)$p->lastInsertId();
        foreach ($x[3] as [$pr, $q]) $p->prepare('INSERT INTO paket_item VALUES(?,?,?)')->execute([$id, $pr, $q]);
    }
    $ins = $p->prepare('INSERT OR IGNORE INTO pengaturan(kunci,nilai) VALUES(?,?)');
    foreach (default_settings() as $k => $v) $ins->execute([$k, $v]);
    $t = $p->prepare('INSERT INTO tim(nama,jabatan,deskripsi,urutan) VALUES(?,?,?,?)');
    $t->execute(['Ibu Solekhah', 'Pemilik Melati Snack', 'Mengawasi kualitas resep, stok, dan laporan penjualan.', 1]);
    $t->execute(['Choirur Ridwan', 'Admin & Verifikasi Pesanan', 'Mengelola produk, paket hemat, pesanan masuk, dan verifikasi pembayaran.', 2]);
    $t->execute(['Tim Developer', 'Pemeliharaan Sistem', 'Menjaga keandalan, keamanan, dan pencadangan data aplikasi.', 3]);
    seed_ulasan($p);
    seed_promo($p);
}

/* ---------- Helper ---------- */
if (!function_exists('e')) { function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } }
/** Algoritma password hashing terkuat yang didukung server (Argon2id -> fallback Bcrypt cost 12). */
function ms_pw_algo(): array {
    if (defined('PASSWORD_ARGON2ID')) {
        return [PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]];
    }
    return [PASSWORD_BCRYPT, ['cost' => 12]];
}
function hash_password(string $plain): string {
    [$algo, $opts] = ms_pw_algo();
    return password_hash($plain, $algo, $opts);
}
function rp($n): string { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function melati_sync_session(): void {
    if (function_exists('session')) {
        session()->put('melati_state', $_SESSION ?? []);
    }
}
if (!function_exists('url')) { function url(string $p = ''): string { return BASE_URL . '/' . ltrim($p, '/'); } }
function ms_redirect(string $p): never {
    $p = ltrim($p, '/');
    if ($p === '' || $p === 'index.php') $p = '/';
    melati_sync_session();
    if (function_exists('app') && class_exists(\App\Http\Controllers\MelatiController::class)) {
        throw new \App\Http\Controllers\MelatiRedirectException(url($p));
    }
    header('Location: ' . url($p));
    exit;
}
if (!function_exists('redirect')) { function redirect(string $p): never { ms_redirect($p); } }
function flash(?string $msg = null, string $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function csrf(): string {
    if (function_exists('csrf_token')) {
        return csrf_token();
    }
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
if (!function_exists('csrf_field')) {
    function csrf_field(): string {
        $tok = e(csrf());
        return '<input type="hidden" name="_token" value="' . $tok . '"><input type="hidden" name="csrf" value="' . $tok . '">';
    }
}
function check_csrf(): void {
    if (function_exists('csrf_token')) {
        // Laravel VerifyCsrfToken middleware sudah memvalidasi _token; dukung fallback field csrf untuk AJAX.
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $sent = $_POST['_token'] ?? $_POST['csrf'] ?? '';
            if (!hash_equals(csrf_token(), (string)$sent)) {
                http_response_code(419); exit('Token CSRF tidak valid. Muat ulang halaman.');
            }
        }
        return;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400); exit('Token tidak valid. Muat ulang halaman.');
    }
}
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_role(string ...$roles): array {
    $u = user();
    if (!$u) { flash('Silakan login terlebih dahulu.', 'err'); ms_redirect('login.php'); }
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        $home = $u['role'] === 'admin' ? 'admin/index.php' : ($u['role'] === 'pemilik' ? 'owner/index.php' : ($u['role'] === 'developer' ? 'dev/index.php' : 'index.php'));
        if (function_exists('header_html')) {
            header_html('Akses Ditolak');
            echo '<div class="card empty-state"><h1>403 · Akses Ditolak</h1><p class="muted">Peran Anda (<b>' . e($u['role']) . '</b>) tidak memiliki izin untuk membuka halaman ini.</p><a class="btn fire" href="' . url($home) . '">Kembali ke Halaman Utama</a></div>';
            footer_html();
        } else {
            echo 'Akses ditolak untuk peran Anda (' . e($u['role']) . ').';
        }
        exit;
    }
    return $u;
}
function fetch_all(string $sql, array $a = []): array { $s = db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function fetch_one(string $sql, array $a = []): ?array { $s = db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function run(string $sql, array $a = []): void { db()->prepare($sql)->execute($a); }
function is_paid(string $s): bool { return in_array($s, ['Diproses', 'Dikemas', 'Dibayar', 'Siap Diambil', 'Dikirim', 'Selesai'], true); }
function setting(string $k, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT kunci, nilai FROM pengaturan')->fetchAll() as $r) $cache[$r['kunci']] = $r['nilai'];
    }
    return $cache[$k] ?? $default;
}
function set_setting(string $k, string $v): void {
    if (db_driver() === 'mysql') {
        run('INSERT INTO pengaturan(kunci,nilai) VALUES(?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)', [$k, $v]);
    } else {
        run('INSERT INTO pengaturan(kunci,nilai) VALUES(?,?) ON CONFLICT(kunci) DO UPDATE SET nilai=excluded.nilai', [$k, $v]);
    }
}
function img_url(?string $g): string { return $g ? url($g) : ''; }
/** Hitung jarak garis lurus (Haversine) dalam satuan kilometer. */
function hitung_jarak_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $R = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return round(2 * $R * asin(min(1.0, sqrt($a))), 2);
}
/** Hitung ongkir dinamis: gratis dalam radius <= radius_gratis_km, selain itu ceil(jarak) * ongkir_per_km. */
function hitung_ongkir(float $jarakKm): array {
    $tarif  = max(0, (float)setting('ongkir_per_km', '2500'));
    $radius = max(0, (float)setting('radius_gratis_km', '1'));
    $gratis = $jarakKm <= $radius;
    $ongkir = $gratis ? 0.0 : (ceil($jarakKm) * $tarif);
    return ['jarak_km' => $jarakKm, 'ongkir' => $ongkir, 'gratis' => $gratis, 'tarif_per_km' => $tarif, 'radius_gratis' => $radius];
}
if (!function_exists('now')) { function now(): string { return date('Y-m-d H:i:s'); } }
/** Catat seluruh aktivitas sistem & pengguna ke tabel log_aktivitas. */
function log_aktivitas(string $aksi, string $deskripsi, ?string $peran = null, ?int $idUser = null, ?string $username = null): void {
    try {
        $u = $_SESSION['user'] ?? null;
        $p = $peran ?? ($u['role'] ?? 'sistem');
        $uid = $idUser ?? ($u['id'] ?? null);
        $un = $username ?? ($u['username'] ?? 'tamu');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
        run('INSERT INTO log_aktivitas(waktu,peran,id_user,username,aksi,deskripsi,ip) VALUES(?,?,?,?,?,?,?)',
            [now(), $p, $uid, $un, mb_substr($aksi, 0, 50), mb_substr($deskripsi, 0, 500), $ip]);
    } catch (Throwable $e) { /* jangan hentikan alur utama jika logging gagal */ }
}

require_once __DIR__ . '/models.php';

// Firewall aplikasi: blokir IP yang terdaftar di ip_blacklist (hanya pada request HTTP).
if (PHP_SAPI !== 'cli' && !empty($_SERVER['REMOTE_ADDR'])) {
    try {
        $__blk = fetch_one('SELECT alasan FROM ip_blacklist WHERE ip = ?', [$_SERVER['REMOTE_ADDR']]);
        if ($__blk) {
            http_response_code(403);
            exit('Akses diblokir oleh sistem keamanan. Alasan: ' . e($__blk['alasan'] ?: 'IP masuk daftar hitam.'));
        }
    } catch (Throwable $e) { /* abaikan saat instalasi awal */ }
}
