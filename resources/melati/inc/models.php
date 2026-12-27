<?php
// Kelas-kelas domain sesuai Class Diagram.

class Auth {
    private const TABLES = [
        'admin'     => ['admin', 'id_admin'],
        'pemilik'   => ['pemilik', 'id_pemilik'],
        'developer' => ['developer', 'id_dev'],
        'customer'  => ['customer', 'id_pengguna'],
    ];

    /** Auth.login(): bool — mendukung username atau email di seluruh peran. */
    public static function login(string $identifier, string $password): bool {
        $identifier = trim($identifier);
        if ($identifier === '') return false;
        foreach (self::TABLES as $role => [$tbl, $pk]) {
            $r = fetch_one("SELECT * FROM $tbl WHERE username = ? OR (email IS NOT NULL AND email <> '' AND LOWER(email) = LOWER(?)) LIMIT 1", [$identifier, $identifier]);
            if ($r && password_verify($password, $r['password'])) {
                [$__algo, $__opts] = ms_pw_algo();
                if (password_needs_rehash($r['password'], $__algo, $__opts)) {
                    run("UPDATE $tbl SET password=? WHERE $pk=?", [hash_password($password), (int)$r[$pk]]);
                }
                if (function_exists('session')) { session()->regenerate(); } else { session_regenerate_id(true); }
                $_SESSION['user'] = ['id' => (int)$r[$pk], 'username' => $r['username'], 'role' => $role,
                    'nama' => $r['nama'] ?? $r['username']];
                log_aktivitas('Login', "Pengguna {$r['username']} masuk sebagai $role.", $role, (int)$r[$pk], $r['username']);
                return true;
            }
        }
        log_aktivitas('Login Gagal', "Percobaan login gagal untuk '$identifier'.", 'sistem', null, $identifier);
        return false;
    }
    public static function logout(): void {
        if (!empty($_SESSION['user'])) log_aktivitas('Logout', "Pengguna {$_SESSION['user']['username']} keluar dari sistem.");
        $_SESSION = [];
        if (function_exists('session')) {
            session()->forget('melati_state');
            session()->invalidate();
            session()->regenerateToken();
        } else {
            session_destroy();
        }
    }

    /** Customer.registrasi(): void */
    public static function registrasi(string $nama, string $hp, string $username, string $password, string $alamat = '', string $email = ''): int {
        run('INSERT INTO customer(username,password,nama,no_hp,email,alamat) VALUES(?,?,?,?,?,?)',
            [$username, hash_password($password), $nama, $hp, trim($email), trim($alamat)]);
        $nid = (int)db()->lastInsertId();
        log_aktivitas('Registrasi', "Pelanggan baru terdaftar: $nama (@$username).", 'customer', $nid, $username);
        return $nid;
    }
    public static function usernameExists(string $u, ?string $exceptRole = null, int $exceptId = 0): bool {
        foreach (self::TABLES as $role => [$tbl, $pk]) {
            if ($exceptRole === $role && $exceptId > 0) {
                if (fetch_one("SELECT 1 FROM $tbl WHERE username=? AND $pk<>?", [$u, $exceptId])) return true;
            } else {
                if (fetch_one("SELECT 1 FROM $tbl WHERE username=?", [$u])) return true;
            }
        }
        return false;
    }
    public static function profil(string $role, int $id): ?array {
        if (!isset(self::TABLES[$role])) return null;
        [$tbl, $pk] = self::TABLES[$role];
        $cols = $role === 'customer' ? "$pk id, username, nama, no_hp, email, alamat, lat, lng" : "$pk id, username, nama, no_hp, email, '' alamat, NULL lat, NULL lng";
        return fetch_one("SELECT $cols FROM $tbl WHERE $pk=?", [$id]);
    }
    public static function updateProfil(string $role, int $id, string $nama, string $hp, string $username, string $alamat = '', ?float $lat = null, ?float $lng = null, string $email = ''): ?string {
        if (!isset(self::TABLES[$role])) return 'Peran tidak valid.';
        $nama = trim($nama); $hp = trim($hp); $username = trim($username); $alamat = trim($alamat); $email = trim($email);
        if ($nama === '') return 'Nama lengkap wajib diisi.';
        if ($hp !== '' && !preg_match('/^[0-9+\s-]{9,18}$/', $hp)) return 'Nomor HP tidak valid.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Format email tidak valid.';
        if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $username)) return 'Username harus 4–30 karakter (huruf, angka, _ atau .).';
        if (self::usernameExists($username, $role, $id)) return 'Username sudah digunakan akun lain.';
        [$tbl, $pk] = self::TABLES[$role];
        if ($role === 'customer') {
            $okCoord = $lat !== null && $lng !== null && $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180;
            run("UPDATE $tbl SET nama=?, no_hp=?, email=?, username=?, alamat=?, lat=COALESCE(?,lat), lng=COALESCE(?,lng) WHERE $pk=?",
                [$nama, $hp, $email, $username, $alamat, $okCoord ? $lat : null, $okCoord ? $lng : null, $id]);
        } else {
            run("UPDATE $tbl SET nama=?, no_hp=?, email=?, username=? WHERE $pk=?", [$nama, $hp, $email, $username, $id]);
        }
        $_SESSION['user']['nama'] = $nama;
        $_SESSION['user']['username'] = $username;
        log_aktivitas('Update Profil', "Memperbarui profil akun $nama (@$username).");
        return null;
    }
    public static function updatePassword(string $role, int $id, string $lama, string $baru, string $ulang): ?string {
        if (!isset(self::TABLES[$role])) return 'Peran tidak valid.';
        if ($lama === '' || $baru === '') return 'Password lama dan baru wajib diisi.';
        if (strlen($baru) < 6) return 'Password baru minimal 6 karakter.';
        if ($baru !== $ulang) return 'Konfirmasi password baru tidak sama.';
        [$tbl, $pk] = self::TABLES[$role];
        $row = fetch_one("SELECT password FROM $tbl WHERE $pk=?", [$id]);
        if (!$row || !password_verify($lama, $row['password'])) return 'Password lama tidak sesuai.';
        run("UPDATE $tbl SET password=? WHERE $pk=?", [hash_password($baru), $id]);
        log_aktivitas('Ubah Password', "Mengubah password akun.");
        return null;
    }
    public static function hakAkses(string $role): array {
        return [
            'customer' => [
                ['Katalog & Detail Produk', 'Melihat produk, stok real-time, filter, dan ulasan'],
                ['Paket Hemat & Promo', 'Memilih bundling dan menggunakan kode voucher'],
                ['Keranjang & Checkout', 'Mengatur jadwal ambil di gerai, catatan, dan pembayaran'],
                ['Pesanan, Nota & Ulasan', 'Melacak status pesanan, mencetak nota digital, dan memberi rating'],
                ['Notifikasi & Favorit', 'Menerima pembaruan status pesanan dan menyimpan favorit'],
            ],
            'admin' => [
                ['Dasbor Operasional', 'Memantau pesanan perlu verifikasi, stok menipis, dan rating'],
                ['Verifikasi Pembayaran', 'Menerima/menolak bukti bayar & update status Siap Diambil → Selesai'],
                ['Kelola Produk & Paket', 'CRUD produk, unggah foto, kategori, dan komposisi paket hemat'],
                ['Kelola Promo & Campaign', 'CRUD kode voucher, diskon, kuota, dan masa berlaku'],
                ['Laporan & Pengaturan', 'Rekap laporan PDF, backup SQLite, tema warna, & data tim'],
            ],
            'pemilik' => [
                ['Ringkasan Bisnis', 'Memantau omzet harian/bulanan dan jumlah pesanan'],
                ['Pantauan Stok Real-Time', 'Melihat ketersediaan stok seluruh produk (hanya baca)'],
                ['Laporan Penjualan', 'Melihat statistik harian, produk terlaris, arsip, & ekspor PDF'],
                ['Nota Transaksi', 'Akses baca ke nota digital pesanan terbayar untuk audit'],
            ],
            'developer' => [
                ['Dasbor Teknis', 'Memantau kesehatan sistem, versi PHP, ukuran database, & statistik tabel'],
                ['Log Aktivitas & Audit', 'Melihat, memfilter, mengekspor CSV, dan membersihkan log sistem'],
                ['Backup Database', 'Mengunduh cadangan penuh database SQLite secara berkala'],
                ['Manajemen Akun & Konfigurasi', 'Kelola seluruh akun peran dan pengaturan tema/sistem aplikasi'],
            ],
        ][$role] ?? [];
    }
}

class Produk {
    public static function semua(string $q = ''): array {
        return $q === '' ? fetch_all('SELECT * FROM produk ORDER BY nama')
            : fetch_all('SELECT * FROM produk WHERE nama LIKE ? OR deskripsi LIKE ? OR kategori LIKE ? ORDER BY nama', ["%$q%", "%$q%", "%$q%"]);
    }
    public static function filter(string $q = '', string $kat = '', bool $ready = false, ?float $min = null, ?float $max = null, string $sort = 'terbaru'): array {
        $where = []; $args = [];
        if ($q !== '') { $where[] = '(nama LIKE ? OR deskripsi LIKE ? OR kategori LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; $args[] = "%$q%"; }
        if ($kat !== '') { $where[] = 'kategori = ?'; $args[] = $kat; }
        if ($ready) { $where[] = 'stok > 0'; }
        if ($min !== null && $min > 0) { $where[] = 'harga >= ?'; $args[] = $min; }
        if ($max !== null && $max > 0) { $where[] = 'harga <= ?'; $args[] = $max; }
        $order = [
            'harga_asc'  => 'harga ASC',
            'harga_desc' => 'harga DESC',
            'stok_desc'  => 'stok DESC, nama ASC',
            'nama_asc'   => 'nama ASC',
            'terbaru'    => 'id_produk DESC',
        ][$sort] ?? 'id_produk DESC';
        $sql = 'SELECT * FROM produk' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY $order";
        return fetch_all($sql, $args);
    }
    public static function kategori(): array {
        return fetch_all('SELECT kategori, COUNT(*) jml FROM produk GROUP BY kategori ORDER BY kategori');
    }
    public static function terjual(int $id): int {
        $r = fetch_one("SELECT COALESCE(SUM(d.jumlah),0) n FROM detail_pesanan d JOIN pesanan p USING(id_pesanan) WHERE d.id_produk=? AND p.status IN ('Diproses','Dikemas','Dibayar','Siap Diambil','Dikirim','Selesai')", [$id]);
        return (int)($r['n'] ?? 0);
    }
    public static function cari(int $id): ?array { return fetch_one('SELECT * FROM produk WHERE id_produk=?', [$id]); }
    public static function validasi(array $d): array {
        $err = [];
        if (trim($d['nama'] ?? '') === '') $err[] = 'Nama produk wajib diisi.';
        if (!is_numeric($d['harga'] ?? '') || $d['harga'] <= 0) $err[] = 'Harga harus angka lebih dari 0.';
        if (!ctype_digit((string)($d['stok'] ?? '')) ) $err[] = 'Stok harus bilangan bulat ≥ 0.';
        return $err;
    }
    public static function tambah(array $d, ?string $gambar = null): void {
        $kat = trim($d['kategori'] ?? '') ?: 'Camilan';
        run('INSERT INTO produk(nama,kategori,harga,stok,deskripsi,gambar) VALUES(?,?,?,?,?,?)', [trim($d['nama']), $kat, $d['harga'], (int)$d['stok'], trim($d['deskripsi'] ?? ''), $gambar]);
        log_aktivitas('Tambah Produk', "Menambah produk " . trim($d['nama']) . " ($kat), harga " . rp($d['harga']) . ", stok " . (int)$d['stok'] . ".");
    }
    public static function ubah(int $id, array $d, ?string $gambar = null): void {
        $kat = trim($d['kategori'] ?? '') ?: 'Camilan';
        run('UPDATE produk SET nama=?,kategori=?,harga=?,stok=?,deskripsi=?,gambar=COALESCE(?,gambar) WHERE id_produk=?', [trim($d['nama']), $kat, $d['harga'], (int)$d['stok'], trim($d['deskripsi'] ?? ''), $gambar, $id]);
        log_aktivitas('Ubah Produk', "Mengubah produk #$id (" . trim($d['nama']) . "), harga " . rp($d['harga']) . ", stok " . (int)$d['stok'] . ".");
    }
    public static function hapus(int $id): bool {
        if (fetch_one('SELECT 1 FROM detail_pesanan WHERE id_produk=?', [$id]) || fetch_one('SELECT 1 FROM paket_item WHERE id_produk=?', [$id])) return false; // jaga integritas riwayat
        $p = self::cari($id);
        run('DELETE FROM produk WHERE id_produk=?', [$id]);
        log_aktivitas('Hapus Produk', "Menghapus produk #$id (" . ($p['nama'] ?? '-') . ").");
        return true;
    }
    /** Produk.update_stok() */
    public static function updateStok(int $id, int $delta): void { run('UPDATE produk SET stok = stok + ? WHERE id_produk=?', [$delta, $id]); }
}

class Paket {
    public static function semua(bool $hanyaAktif = true): array {
        $r = fetch_all('SELECT * FROM paket' . ($hanyaAktif ? ' WHERE aktif=1' : '') . ' ORDER BY harga');
        foreach ($r as &$p) { $p['items'] = self::items((int)$p['id_paket']); $p['stok'] = self::stok($p['items']); $p['normal'] = array_sum(array_map(fn($i) => $i['harga'] * $i['qty'], $p['items'])); }
        return $r;
    }
    public static function cari(int $id): ?array {
        $p = fetch_one('SELECT * FROM paket WHERE id_paket=?', [$id]);
        if ($p) { $p['items'] = self::items($id); $p['stok'] = self::stok($p['items']); }
        return $p;
    }
    public static function items(int $id): array {
        return fetch_all('SELECT i.qty, p.id_produk, p.nama, p.harga, p.stok, p.gambar FROM paket_item i JOIN produk p USING(id_produk) WHERE i.id_paket=?', [$id]);
    }
    /** Stok paket = jumlah paket yang dapat dibuat dari stok produk penyusun. */
    public static function stok(array $items): int {
        if (!$items) return 0;
        return (int)min(array_map(fn($i) => intdiv((int)$i['stok'], max(1, (int)$i['qty'])), $items));
    }
    public static function simpan(int $id, array $d, array $qty): ?string {
        $nama = trim($d['nama'] ?? '');
        if ($nama === '' || !is_numeric($d['harga'] ?? '') || $d['harga'] <= 0) return 'Nama dan harga paket (angka > 0) wajib diisi.';
        $isi = array_filter(array_map('intval', $qty), fn($q) => $q > 0);
        if (!$isi) return 'Pilih minimal satu produk untuk paket.';
        if ($id) run('UPDATE paket SET nama=?,deskripsi=?,harga=?,aktif=? WHERE id_paket=?', [$nama, trim($d['deskripsi'] ?? ''), $d['harga'], isset($d['aktif']) ? 1 : 0, $id]);
        else { run('INSERT INTO paket(nama,deskripsi,harga,aktif) VALUES(?,?,?,?)', [$nama, trim($d['deskripsi'] ?? ''), $d['harga'], isset($d['aktif']) ? 1 : 0]); $id = (int)db()->lastInsertId(); }
        run('DELETE FROM paket_item WHERE id_paket=?', [$id]);
        foreach ($isi as $pid => $q) run('INSERT INTO paket_item(id_paket,id_produk,qty) VALUES(?,?,?)', [$id, $pid, $q]);
        log_aktivitas('Simpan Paket', "Menyimpan paket #$id ($nama) harga " . rp($d['harga']) . ".");
        return null;
    }
    public static function hapus(int $id): bool {
        $pk = fetch_one('SELECT nama FROM paket WHERE id_paket=?', [$id]);
        if (fetch_one('SELECT 1 FROM detail_pesanan WHERE id_paket=?', [$id])) {
            run('UPDATE paket SET aktif=0 WHERE id_paket=?', [$id]);
            log_aktivitas('Nonaktif Paket', "Menonaktifkan paket #$id (" . ($pk['nama'] ?? '-') . ") karena ada di riwayat.");
            return false;
        }
        run('DELETE FROM paket WHERE id_paket=?', [$id]);
        log_aktivitas('Hapus Paket', "Menghapus paket #$id (" . ($pk['nama'] ?? '-') . ").");
        return true;
    }
}

class Keranjang {
    /** Item keranjang (produk atau paket) lengkap dengan harga & stok terkini. */
    public static function item(int $uid): array {
        $rows = fetch_all('SELECT k.*, p.harga ph, p.stok ps, p.gambar pg, pk.harga pkh FROM keranjang k
            LEFT JOIN produk p ON p.id_produk=k.id_produk LEFT JOIN paket pk ON pk.id_paket=k.id_paket WHERE k.id_pengguna=? ORDER BY k.id_keranjang', [$uid]);
        foreach ($rows as &$r) {
            if ($r['id_paket']) { $r['harga'] = $r['pkh']; $r['stok'] = Paket::stok(Paket::items((int)$r['id_paket'])); $r['gambar'] = null; $r['tipe'] = 'Paket'; }
            else { $r['harga'] = $r['ph']; $r['stok'] = $r['ps']; $r['gambar'] = $r['pg']; $r['tipe'] = 'Produk'; }
        }
        return $rows;
    }
    /** Keranjang.tambah_item() — produk atau paket; mengembalikan pesan error atau null. */
    public static function tambah(int $uid, int $id, int $qty, bool $paket = false): ?string {
        if ($paket) { $p = Paket::cari($id); if ($p && !fetch_one('SELECT aktif FROM paket WHERE id_paket=?', [$id])['aktif']) $p = null; }
        else $p = Produk::cari($id);
        if (!$p) return ($paket ? 'Paket' : 'Produk') . ' tidak ditemukan.';
        if ($p['stok'] <= 0) return "Stok {$p['nama']} habis.";
        if ($qty < 1) return 'Jumlah minimal 1.';
        $col = $paket ? 'id_paket' : 'id_produk';
        $ada = fetch_one("SELECT * FROM keranjang WHERE id_pengguna=? AND $col=?", [$uid, $id]);
        $total = $qty + ($ada['jumlah'] ?? 0);
        if ($total > $p['stok']) return "Stok {$p['nama']} hanya tersisa {$p['stok']}.";
        if ($ada) run('UPDATE keranjang SET jumlah=?, tgl_update=? WHERE id_keranjang=?', [$total, now(), $ada['id_keranjang']]);
        else run("INSERT INTO keranjang(id_pengguna,$col,nm_produk,jumlah,tgl_update) VALUES(?,?,?,?,?)", [$uid, $id, $p['nama'], $qty, now()]);
        return null;
    }
    public static function ubahJumlah(int $uid, int $idk, int $qty): ?string {
        foreach (self::item($uid) as $k) if ((int)$k['id_keranjang'] === $idk) {
            if ($qty < 1) { self::hapus($uid, $idk); return null; }
            if ($qty > $k['stok']) return "Stok {$k['nm_produk']} hanya tersisa {$k['stok']}.";
            run('UPDATE keranjang SET jumlah=?, tgl_update=? WHERE id_keranjang=?', [$qty, now(), $idk]); return null;
        }
        return 'Item tidak ditemukan.';
    }
    public static function hapus(int $uid, int $idk): void { run('DELETE FROM keranjang WHERE id_keranjang=? AND id_pengguna=?', [$idk, $uid]); }
    public static function jumlahItem(int $uid): int { return (int)(fetch_one('SELECT COALESCE(SUM(jumlah),0) n FROM keranjang WHERE id_pengguna=?', [$uid])['n'] ?? 0); }
}

class Pesanan {
    public const STATUS = ['Menunggu Pembayaran', 'Diproses', 'Dikemas', 'Siap Diambil', 'Dikirim', 'Selesai', 'Dibatalkan'];
    public const JAM_BUKA = 8, JAM_TUTUP = 20;

    /** Opsi waktu pengambilan: secepatnya + slot 30 menit hari ini & besok dalam jam operasional dinamis. */
    public static function slotAmbil(): array {
        $est = setting('estimasi_ambil', '25–35 menit');
        $buka = max(0, min(23, (int)setting('jam_buka', '8')));
        $tutup = max($buka, min(23, (int)setting('jam_tutup', '20')));
        $o = ["Secepatnya ($est)" => "Secepatnya ($est)"];
        foreach ([0, 1] as $d) {
            for ($t = $buka * 2; $t <= $tutup * 2; $t++) {
                $ts = strtotime(date('Y-m-d', strtotime("+$d day")) . sprintf(' %02d:%02d', intdiv($t, 2), $t % 2 * 30));
                if ($ts < time() + 1800) continue;
                $o[date('Y-m-d H:i', $ts)] = ($d ? 'Besok ' : 'Hari ini ') . date('H:i', $ts);
            }
        }
        return $o;
    }

    /** Pesanan.buat_pesanan() — checkout dari keranjang, hitung ongkir jarak otomatis (Haversine) & voucher server-side. */
    public static function buat(int $uid, string $waktuAmbil = '', string $catatan = '', string $kodePromo = '', string $metodeAmbil = 'pickup', string $alamatKirim = '', ?float $latKirim = null, ?float $lngKirim = null): int|string {
        $metodeAmbil = $metodeAmbil === 'delivery' ? 'delivery' : 'pickup';
        $alamatKirim = trim($alamatKirim);
        if ($metodeAmbil === 'delivery') {
            if (mb_strlen($alamatKirim) < 8) return 'Alamat pengiriman wajib diisi lengkap (minimal 8 karakter).';
            if ($latKirim === null || $lngKirim === null || $latKirim < -90 || $latKirim > 90 || $lngKirim < -180 || $lngKirim > 180) {
                return 'Tentukan titik koordinat lokasi pengiriman pada peta terlebih dahulu.';
            }
        }
        $slot = self::slotAmbil();
        if (!isset($slot[$waktuAmbil])) return 'Pilih waktu pengambilan/pengiriman yang valid.';
        $items = Keranjang::item($uid);
        if (!$items) return 'Keranjang masih kosong.';
        $pdo = db(); $pdo->beginTransaction();
        try {
            $subtotal = 0;
            foreach ($items as $i) {
                $qty = max(0, (int)$i['jumlah']);
                if ($qty < 1) { $pdo->rollBack(); return "Jumlah {$i['nm_produk']} tidak valid."; }
                if ($qty > $i['stok']) { $pdo->rollBack(); return "Stok {$i['nm_produk']} tidak mencukupi (tersisa {$i['stok']})."; }
                $subtotal += DetailPesanan::hitungSubtotal($i['harga'], $qty);
            }
            $jarakKm = 0.0; $ongkir = 0.0;
            if ($metodeAmbil === 'delivery') {
                $gLat = (float)setting('gerai_lat', '-7.402052');
                $gLng = (float)setting('gerai_lng', '109.891674');
                $jarakKm = hitung_jarak_km($gLat, $gLng, $latKirim, $lngKirim);
                $calc = hitung_ongkir($jarakKm);
                $ongkir = $calc['ongkir'];
            }
            $diskon = 0; $diskonOngkir = 0; $kodePakai = null;
            if ($kodePromo !== '') {
                $res = Promo::hitung($kodePromo, $subtotal, $uid, $alamatKirim, $ongkir, $metodeAmbil);
                if (isset($res['err'])) { $pdo->rollBack(); return $res['err']; }
                $diskon = (float)$res['diskon'];
                $diskonOngkir = (float)($res['diskon_ongkir'] ?? 0);
                $kodePakai = $res['promo']['kode'];
                if (($res['promo']['mode'] ?? 'kuota') === 'klaim') {
                    $upK = $pdo->prepare('UPDATE promo_klaim SET terpakai = 1, waktu_pakai = ? WHERE id_promo = ? AND id_pengguna = ? AND terpakai = 0');
                    $upK->execute([now(), $res['promo']['id_promo'], $uid]);
                    if ($upK->rowCount() === 0) { $pdo->rollBack(); return 'Voucher klaim sudah pernah dipakai oleh akun Anda.'; }
                }
                $upd = $pdo->prepare('UPDATE promo SET terpakai = terpakai + 1 WHERE id_promo = ? AND (kuota <= 0 OR terpakai < kuota)');
                $upd->execute([$res['promo']['id_promo']]);
                if ($upd->rowCount() === 0) { $pdo->rollBack(); return 'Kuota voucher sudah habis.'; }
            }
            $diskonTotal = $diskon + $diskonOngkir;
            $total = max(0, $subtotal - $diskon + max(0, $ongkir - $diskonOngkir));
            run('INSERT INTO pesanan(id_pengguna,tgl_pesanan,tot_harga,status,waktu_ambil,catatan,kode_promo,diskon,metode_ambil,alamat_kirim,ongkir,jarak_km,lat_kirim,lng_kirim) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$uid, now(), $total, 'Menunggu Pembayaran', $waktuAmbil, mb_substr(trim($catatan), 0, 200), $kodePakai, $diskonTotal, $metodeAmbil, $metodeAmbil === 'delivery' ? mb_substr($alamatKirim, 0, 300) : null, $ongkir, $jarakKm, $metodeAmbil === 'delivery' ? $latKirim : null, $metodeAmbil === 'delivery' ? $lngKirim : null]);
            $id = (int)$pdo->lastInsertId();
            foreach ($items as $i) {
                $qty = (int)$i['jumlah'];
                run('INSERT INTO detail_pesanan(id_pesanan,id_produk,id_paket,nm_produk,jumlah,subtotal) VALUES(?,?,?,?,?,?)',
                    [$id, $i['id_produk'], $i['id_paket'], $i['nm_produk'], $qty, DetailPesanan::hitungSubtotal($i['harga'], $qty)]);
            }
            run('DELETE FROM keranjang WHERE id_pengguna=?', [$uid]);
            if ($metodeAmbil === 'delivery') {
                run("UPDATE customer SET alamat=CASE WHEN alamat IS NULL OR alamat='' THEN ? ELSE alamat END, lat=COALESCE(lat,?), lng=COALESCE(lng,?) WHERE id_pengguna=?",
                    [mb_substr($alamatKirim, 0, 300), $latKirim, $lngKirim, $uid]);
            }
            $infoPromo = $kodePakai ? ' (Hemat ' . rp($diskon) . " dengan kode $kodePakai)" : '';
            Notifikasi::kirim($uid, 'pesanan', "Pesanan #$id dibuat", 'Pesanan Anda (' . ($metodeAmbil === 'delivery' ? 'Delivery' : 'Ambil di Tempat') . ') berhasil dibuat. Total ' . rp($total) . $infoPromo . '. Silakan lanjutkan pembayaran.');
            $pdo->commit();
            log_aktivitas('Checkout', "Membuat pesanan #$id ($metodeAmbil), total " . rp($total) . ($kodePakai ? ", voucher $kodePakai" : '') . ".");
            return $id;
        } catch (Throwable $e) { $pdo->rollBack(); return 'Gagal membuat pesanan: ' . $e->getMessage(); }
    }
    public static function cari(int $id): ?array {
        return fetch_one('SELECT p.*, c.username, c.nama, c.no_hp FROM pesanan p JOIN customer c USING(id_pengguna) WHERE id_pesanan=?', [$id]);
    }
    public static function getDetail(int $id): array { return fetch_all('SELECT d.*, (d.subtotal / NULLIF(d.jumlah, 0)) harga FROM detail_pesanan d WHERE id_pesanan=?', [$id]); }
    public static function updateStatus(int $id, string $status, ?int $admin = null): void {
        run('UPDATE pesanan SET status=?, id_admin=COALESCE(?, id_admin) WHERE id_pesanan=?', [$status, $admin, $id]);
    }
    /** Kebutuhan stok per produk (paket diuraikan menjadi produk penyusunnya). */
    public static function kebutuhanStok(int $id): array {
        $n = [];
        foreach (self::getDetail($id) as $d) {
            if ($d['id_paket']) foreach (Paket::items((int)$d['id_paket']) as $i) $n[$i['id_produk']] = ($n[$i['id_produk']] ?? 0) + $i['qty'] * $d['jumlah'];
            else $n[$d['id_produk']] = ($n[$d['id_produk']] ?? 0) + $d['jumlah'];
        }
        return $n;
    }
    /** Admin: Diproses → Dikemas → Siap Diambil (pickup) / Dikirim (delivery) → Selesai. */
    public static function lanjutkan(int $id, int $admin): ?string {
        $ps = self::cari($id);
        $isDelivery = ($ps['metode_ambil'] ?? 'pickup') === 'delivery';
        $next = [
            'Menunggu Verifikasi' => 'Diproses',
            'Dibayar'             => 'Dikemas',
            'Diproses'            => 'Dikemas',
            'Dikemas'             => $isDelivery ? 'Dikirim' : 'Siap Diambil',
            'Siap Diambil'        => 'Selesai',
            'Dikirim'             => 'Selesai',
        ][$ps['status'] ?? ''] ?? null;
        if (!$next) return 'Status pesanan tidak dapat dilanjutkan.';
        $pesan = [
            'Diproses'     => 'Pesanan Anda sedang disiapkan oleh tim gerai.',
            'Dikemas'      => 'Pesanan Anda sedang dikemas dengan rapi.',
            'Siap Diambil' => 'Pesanan Anda siap diambil di gerai ' . setting('nama_toko') . '. Tunjukkan nota digital Anda.',
            'Dikirim'      => 'Pesanan Anda sedang dikirim ke alamat: ' . ($ps['alamat_kirim'] ?: '-'),
            'Selesai'      => 'Pesanan selesai. Terima kasih telah berbelanja!',
        ][$next];
        self::updateStatus($id, $next, $admin);
        Notifikasi::kirim($ps['id_pengguna'], 'pesanan', "Pesanan #$id $next", $pesan);
        log_aktivitas('Update Status', "Pesanan #$id diubah dari {$ps['status']} ke $next.");
        return null;
    }
}

class DetailPesanan {
    public static function hitungSubtotal($harga, $jumlah) { return $harga * $jumlah; }
}

class Pembayaran {
    public static function cari(int $idPesanan): ?array { return fetch_one('SELECT * FROM pembayaran WHERE id_pesanan=?', [$idPesanan]); }
    public static function ewallet(int $idPembayaran): ?array { return fetch_one('SELECT * FROM pembayaran_ewallet WHERE id_pembayaran=?', [$idPembayaran]); }

    /** Pembayaran otomatis oleh sistem: cek & kurangi stok, tandai Berhasil, langsung masuk tahap Diproses. */
    public static function ajukan(array $pesanan, string $metode, array $ew, ?array $file): ?string {
        if (!in_array($metode, ['e wallet', 'cash'], true)) return 'Pilih metode pembayaran.';
        if (!in_array($pesanan['status'], ['Menunggu Pembayaran'], true)) return 'Pesanan ini sudah diproses.';
        $bukti = null;
        if ($metode === 'e wallet') {
            $norek = preg_replace('/[\s-]+/', '', $ew['no_rek'] ?? '');
            if (trim($ew['nama_mbanking'] ?? '') === '' || !preg_match('/^[0-9]{6,30}$/', $norek)) return 'Isi nama e-wallet/bank dan nomor rekening/akun (6–30 digit).';
            if (!$file || $file['error'] !== UPLOAD_ERR_OK) return 'Unggah bukti pembayaran (gambar JPG/PNG).';
            $mime = mime_content_type($file['tmp_name']);
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
            if (!$ext || $file['size'] > 2 * 1024 * 1024) return 'Bukti harus JPG/PNG maksimal 2 MB.';
            $bukti = 'bukti_' . $pesanan['id_pesanan'] . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $bukti)) return 'Gagal menyimpan file bukti pembayaran.';
            $ew['no_rek'] = $norek;
        }
        $pdo = db(); $pdo->beginTransaction();
        try {
            $butuh = Pesanan::kebutuhanStok((int)$pesanan['id_pesanan']);
            foreach ($butuh as $pid => $q) {
                $p = Produk::cari((int)$pid);
                if (!$p || $p['stok'] < $q) {
                    $pdo->rollBack();
                    return 'Stok ' . ($p['nama'] ?? 'produk') . ' tidak mencukupi untuk memproses pesanan.';
                }
            }
            foreach ($butuh as $pid => $q) Produk::updateStok((int)$pid, -(int)$q);

            run('INSERT INTO pembayaran(id_pesanan,metode_pembayaran,waktu,status,bukti) VALUES(?,?,?,?,?)',
                [$pesanan['id_pesanan'], $metode, now(), 'Berhasil', $bukti]);
            $idp = (int)$pdo->lastInsertId();
            if ($metode === 'e wallet')
                run('INSERT INTO pembayaran_ewallet(id_pembayaran,nama_mbanking,no_rek,jumlah_bayar,waktu_bayar) VALUES(?,?,?,?,?)',
                    [$idp, trim($ew['nama_mbanking']), $ew['no_rek'], $pesanan['tot_harga'], now()]);
            Pesanan::updateStatus($pesanan['id_pesanan'], 'Diproses');
            Notifikasi::kirim(
                $pesanan['id_pengguna'],
                'pesanan',
                "Pesanan #{$pesanan['id_pesanan']} Diproses",
                'Pembayaran berhasil dikonfirmasi otomatis oleh sistem. Pesanan Anda sedang disiapkan & dikemas. Nota digital sudah tersedia.'
            );
            $pdo->commit();
            log_aktivitas('Pembayaran', "Pembayaran otomatis pesanan #{$pesanan['id_pesanan']} via $metode sebesar " . rp($pesanan['tot_harga']) . " -> Diproses.");
            return null;
        } catch (Throwable $e) { $pdo->rollBack(); return 'Gagal memproses pembayaran: ' . $e->getMessage(); }
    }

    /** Verifikasi Admin: set status Dibayar, kurangi stok, kirim notifikasi. */
    public static function verifikasi(int $idPesanan, int $adminId, bool $terima): ?string {
        $ps = Pesanan::cari($idPesanan); $pb = self::cari($idPesanan);
        if (!$ps || !$pb || $ps['status'] !== 'Menunggu Verifikasi') return 'Pesanan tidak dalam status menunggu verifikasi.';
        $pdo = db(); $pdo->beginTransaction();
        if ($terima) {
            $butuh = Pesanan::kebutuhanStok($idPesanan);
            foreach ($butuh as $pid => $q) {
                $p = Produk::cari((int)$pid);
                if (!$p || $p['stok'] < $q) { $pdo->rollBack(); return 'Stok ' . ($p['nama'] ?? 'produk') . ' tidak mencukupi untuk verifikasi.'; }
            }
            foreach ($butuh as $pid => $q) Produk::updateStok((int)$pid, -(int)$q);
            run('UPDATE pembayaran SET status=? WHERE id_pembayaran=?', ['Berhasil', $pb['id_pembayaran']]);
            Pesanan::updateStatus($idPesanan, 'Dibayar', $adminId);
            Notifikasi::kirim($ps['id_pengguna'], 'pesanan', "Pembayaran pesanan #$idPesanan berhasil", 'Pembayaran terverifikasi. Nota digital sudah tersedia.');
        } else {
            run('UPDATE pembayaran SET status=? WHERE id_pembayaran=?', ['Ditolak', $pb['id_pembayaran']]);
            Pesanan::updateStatus($idPesanan, 'Dibatalkan', $adminId);
            Notifikasi::kirim($ps['id_pengguna'], 'pesanan', "Pembayaran pesanan #$idPesanan ditolak", 'Pembayaran tidak dapat diverifikasi. Pesanan dibatalkan; silakan pesan ulang.');
        }
        $pdo->commit(); return null;
    }
}

class Notifikasi {
    /** Notifikasi.kirim_notifikasi() */
    public static function kirim(int $uid, string $jenis, string $judul, string $isi): void {
        run('INSERT INTO notifikasi(id_pengguna,jenis,judul,isi,waktu_kirim) VALUES(?,?,?,?,?)', [$uid, $jenis, $judul, $isi, now()]);
    }
    public static function belumDibaca(int $uid): int { return (int)fetch_one('SELECT COUNT(*) n FROM notifikasi WHERE id_pengguna=? AND dibaca=0', [$uid])['n']; }
}

class Laporan {
    private const PAID = "('Diproses','Dikemas','Dibayar','Siap Diambil','Dikirim','Selesai')";

    /** Laporan.buat_laporan(): rekap pesanan terbayar pada periode. */
    public static function buat(int $adminId, string $awal, string $akhir): int {
        $r = self::rekap($awal, $akhir);
        run('INSERT INTO laporan(id_admin,tanggal,periode_awal,periode_akhir,tot_penjualan,jml_pesanan) VALUES(?,?,?,?,?,?)',
            [$adminId, now(), $awal, $akhir, $r['total'], $r['jumlah']]);
        $lid = (int)db()->lastInsertId();
        log_aktivitas('Simpan Laporan', "Menyimpan arsip laporan #$lid periode $awal s.d. $akhir (" . rp($r['total']) . ").");
        return $lid;
    }
    public static function rekap(string $awal, string $akhir): array {
        $p = self::PAID;
        $x = fetch_one("SELECT COALESCE(SUM(tot_harga),0) total, COUNT(*) jumlah, COALESCE(SUM(diskon),0) diskon, COALESCE(SUM(ongkir),0) ongkir FROM pesanan WHERE status IN $p AND date(tgl_pesanan) BETWEEN ? AND ?", [$awal, $akhir]);
        $it = fetch_one("SELECT COALESCE(SUM(d.jumlah),0) item FROM detail_pesanan d JOIN pesanan p USING(id_pesanan) WHERE p.status IN $p AND date(p.tgl_pesanan) BETWEEN ? AND ?", [$awal, $akhir]);
        // Hitung pertumbuhan dibanding periode sebelumnya dengan durasi sama
        $hari = max(1, (int)((strtotime($akhir) - strtotime($awal)) / 86400) + 1);
        $prevAkhir = date('Y-m-d', strtotime($awal . ' -1 day'));
        $prevAwal  = date('Y-m-d', strtotime($prevAkhir . ' -' . ($hari - 1) . ' day'));
        $prev = fetch_one("SELECT COALESCE(SUM(tot_harga),0) total, COUNT(*) jumlah FROM pesanan WHERE status IN $p AND date(tgl_pesanan) BETWEEN ? AND ?", [$prevAwal, $prevAkhir]);
        $prevTot = (float)$prev['total'];
        $growth = $prevTot > 0 ? round(((float)$x['total'] - $prevTot) / $prevTot * 100, 1) : null;
        return [
            'total'   => (float)$x['total'],
            'jumlah'  => (int)$x['jumlah'],
            'diskon'  => (float)$x['diskon'],
            'ongkir'  => (float)$x['ongkir'],
            'item'    => (int)$it['item'],
            'avg'     => (int)$x['jumlah'] > 0 ? (float)$x['total'] / (int)$x['jumlah'] : 0.0,
            'growth'  => $growth,
            'prev_total' => $prevTot,
        ];
    }
    public static function transaksi(string $awal, string $akhir): array {
        $p = self::PAID;
        return fetch_all("SELECT p.*, c.nama, c.username FROM pesanan p JOIN customer c USING(id_pengguna) WHERE p.status IN $p AND date(p.tgl_pesanan) BETWEEN ? AND ? ORDER BY p.tgl_pesanan DESC", [$awal, $akhir]);
    }
    public static function produkTerlaris(string $awal, string $akhir): array {
        $p = self::PAID;
        return fetch_all("SELECT d.nm_produk, MAX(CASE WHEN d.id_paket IS NOT NULL THEN 1 ELSE 0 END) is_paket, SUM(d.jumlah) qty, SUM(d.subtotal) omzet FROM detail_pesanan d JOIN pesanan p USING(id_pesanan)
            WHERE p.status IN $p AND date(p.tgl_pesanan) BETWEEN ? AND ? GROUP BY d.nm_produk ORDER BY omzet DESC, qty DESC", [$awal, $akhir]);
    }
    public static function harian(string $awal, string $akhir): array {
        $p = self::PAID;
        return fetch_all("SELECT date(tgl_pesanan) tgl, COUNT(*) jml, SUM(tot_harga) total FROM pesanan WHERE status IN $p AND date(tgl_pesanan) BETWEEN ? AND ? GROUP BY date(tgl_pesanan) ORDER BY tgl", [$awal, $akhir]);
    }
    public static function perKategori(string $awal, string $akhir): array {
        $p = self::PAID;
        $expr = "CASE WHEN d.id_paket IS NOT NULL THEN 'Paket Hemat' ELSE COALESCE(pr.kategori, 'Lainnya') END";
        return fetch_all("SELECT $expr AS kategori, SUM(d.jumlah) qty, SUM(d.subtotal) omzet
            FROM detail_pesanan d JOIN pesanan p USING(id_pesanan) LEFT JOIN produk pr ON pr.id_produk = d.id_produk
            WHERE p.status IN $p AND date(p.tgl_pesanan) BETWEEN ? AND ? GROUP BY $expr ORDER BY omzet DESC", [$awal, $akhir]);
    }
    public static function perMetodeBayar(string $awal, string $akhir): array {
        $p = self::PAID;
        $expr = "COALESCE(b.metode_pembayaran, 'lainnya')";
        return fetch_all("SELECT $expr AS metode, COUNT(DISTINCT p.id_pesanan) jml, SUM(p.tot_harga) total
            FROM pesanan p LEFT JOIN pembayaran b ON b.id_pesanan = p.id_pesanan
            WHERE p.status IN $p AND date(p.tgl_pesanan) BETWEEN ? AND ? GROUP BY $expr ORDER BY total DESC", [$awal, $akhir]);
    }
    public static function perMetodeAmbil(string $awal, string $akhir): array {
        $p = self::PAID;
        $expr = "COALESCE(metode_ambil, 'pickup')";
        return fetch_all("SELECT $expr AS metode, COUNT(*) jml, SUM(tot_harga) total, SUM(ongkir) ongkir, COALESCE(AVG(NULLIF(jarak_km, 0)), 0) avg_jarak
            FROM pesanan WHERE status IN $p AND date(tgl_pesanan) BETWEEN ? AND ? GROUP BY $expr ORDER BY total DESC", [$awal, $akhir]);
    }
    public static function perJam(string $awal, string $akhir): array {
        $p = self::PAID;
        $hourExpr = db_driver() === 'mysql' ? 'HOUR(tgl_pesanan)' : "CAST(strftime('%H', tgl_pesanan) AS INT)";
        $rows = fetch_all("SELECT $hourExpr jam, COUNT(*) jml, SUM(tot_harga) total
            FROM pesanan WHERE status IN $p AND date(tgl_pesanan) BETWEEN ? AND ? GROUP BY jam ORDER BY jam", [$awal, $akhir]);
        $map = [];
        for ($h = 0; $h < 24; $h++) $map[$h] = ['jam' => $h, 'jml' => 0, 'total' => 0.0];
        foreach ($rows as $r) $map[(int)$r['jam']] = ['jam' => (int)$r['jam'], 'jml' => (int)$r['jml'], 'total' => (float)$r['total']];
        return array_values($map);
    }
    public static function pelangganTeratas(string $awal, string $akhir, int $limit = 5): array {
        $p = self::PAID;
        $lim = max(1, (int)$limit);
        return fetch_all("SELECT c.nama, c.username, COUNT(*) jml, SUM(p.tot_harga) total FROM pesanan p JOIN customer c USING(id_pengguna)
            WHERE p.status IN $p AND date(p.tgl_pesanan) BETWEEN ? AND ? GROUP BY p.id_pengguna, c.nama, c.username ORDER BY total DESC LIMIT $lim", [$awal, $akhir]);
    }
    public static function statusBreakdown(string $awal, string $akhir): array {
        return fetch_all("SELECT status, COUNT(*) jml, SUM(tot_harga) total FROM pesanan WHERE date(tgl_pesanan) BETWEEN ? AND ? GROUP BY status ORDER BY jml DESC", [$awal, $akhir]);
    }
}

class Tim {
    public static function semua(): array { return fetch_all('SELECT * FROM tim ORDER BY urutan ASC, id_tim ASC'); }
    public static function cari(int $id): ?array { return fetch_one('SELECT * FROM tim WHERE id_tim=?', [$id]); }
    public static function simpan(int $id, array $d): ?string {
        $nama = trim($d['nama'] ?? ''); $jab = trim($d['jabatan'] ?? '');
        if ($nama === '' || $jab === '') return 'Nama dan jabatan anggota tim wajib diisi.';
        if ($id) run('UPDATE tim SET nama=?, jabatan=?, deskripsi=?, urutan=? WHERE id_tim=?', [$nama, $jab, trim($d['deskripsi'] ?? ''), (int)($d['urutan'] ?? 0), $id]);
        else run('INSERT INTO tim(nama,jabatan,deskripsi,urutan) VALUES(?,?,?,?)', [$nama, $jab, trim($d['deskripsi'] ?? ''), (int)($d['urutan'] ?? 0)]);
        log_aktivitas('Simpan Tim', "Menyimpan anggota tim $nama ($jab).");
        return null;
    }
    public static function hapus(int $id): void {
        $t = self::cari($id);
        run('DELETE FROM tim WHERE id_tim=?', [$id]);
        log_aktivitas('Hapus Tim', "Menghapus anggota tim #$id (" . ($t['nama'] ?? '-') . ").");
    }
}

class Ulasan {
    public static function perProduk(int $idProduk): array {
        return fetch_all('SELECT u.*, c.nama FROM ulasan u JOIN customer c USING(id_pengguna) WHERE u.id_produk=? ORDER BY u.id_ulasan DESC', [$idProduk]);
    }
    public static function ringkasan(int $idProduk): array {
        $r = fetch_one('SELECT COUNT(*) jml, COALESCE(AVG(rating),0) avg FROM ulasan WHERE id_produk=?', [$idProduk]);
        return ['jml' => (int)($r['jml'] ?? 0), 'avg' => round((float)($r['avg'] ?? 0), 1)];
    }
    public static function terbaru(int $limit = 3): array {
        return fetch_all('SELECT u.*, c.nama, p.nama nm_produk FROM ulasan u JOIN customer c USING(id_pengguna) JOIN produk p USING(id_produk) ORDER BY u.id_ulasan DESC LIMIT ?', [$limit]);
    }
    public static function statistik(): array {
        $r = fetch_one('SELECT COUNT(*) jml, COALESCE(AVG(rating),0) avg FROM ulasan');
        return ['jml' => (int)($r['jml'] ?? 0), 'avg' => round((float)($r['avg'] ?? 0), 1)];
    }
    public static function tambah(int $idProduk, int $idPengguna, int $rating, string $komentar): ?string {
        if (!Produk::cari($idProduk)) return 'Produk tidak ditemukan.';
        if ($rating < 1 || $rating > 5) return 'Pilih rating 1 sampai 5 bintang.';
        $komentar = trim($komentar);
        if (mb_strlen($komentar) < 3) return 'Komentar minimal 3 karakter.';
        run('INSERT INTO ulasan(id_produk,id_pengguna,rating,komentar,tgl_ulasan) VALUES(?,?,?,?,?)',
            [$idProduk, $idPengguna, $rating, mb_substr($komentar, 0, 400), now()]);
        log_aktivitas('Ulasan', "Memberi rating $rating/5 pada produk #$idProduk.");
        return null;
    }
}

class Promo {
    public static function semua(bool $hanyaAktif = false): array {
        if ($hanyaAktif) {
            return fetch_all('SELECT * FROM promo WHERE aktif=1 AND (berlaku_sampai IS NULL OR berlaku_sampai >= ?) ORDER BY id_promo DESC', [date('Y-m-d')]);
        }
        return fetch_all('SELECT * FROM promo ORDER BY id_promo DESC');
    }
    public static function cari(int $id): ?array { return fetch_one('SELECT * FROM promo WHERE id_promo=?', [$id]); }
    public static function cariKode(string $kode): ?array {
        return fetch_one('SELECT * FROM promo WHERE UPPER(kode) = UPPER(?)', [trim($kode)]);
    }
    public static function statusKlaim(int $idPromo, int $idUser): ?array {
        if ($idUser <= 0) return null;
        return fetch_one('SELECT * FROM promo_klaim WHERE id_promo=? AND id_pengguna=?', [$idPromo, $idUser]);
    }
    public static function jumlahKlaim(int $idPromo): int {
        return (int)(fetch_one('SELECT COUNT(*) n FROM promo_klaim WHERE id_promo=?', [$idPromo])['n'] ?? 0);
    }
    public static function klaim(int $idPromo, int $idUser): ?string {
        $p = self::cari($idPromo);
        if (!$p || !(int)$p['aktif']) return 'Voucher tidak ditemukan atau tidak aktif.';
        if (($p['mode'] ?? 'kuota') !== 'klaim') return 'Voucher ini tidak memerlukan klaim, langsung gunakan kodenya di keranjang.';
        if (!empty($p['berlaku_sampai']) && $p['berlaku_sampai'] < date('Y-m-d')) return 'Voucher sudah kedaluwarsa.';
        if ((int)$p['kuota'] > 0 && self::jumlahKlaim($idPromo) >= (int)$p['kuota']) return 'Kuota klaim voucher sudah habis.';
        if (self::statusKlaim($idPromo, $idUser)) return 'Anda sudah pernah mengklaim voucher ini.';
        run('INSERT INTO promo_klaim(id_promo,id_pengguna,waktu_klaim,terpakai) VALUES(?,?,?,0)', [$idPromo, $idUser, now()]);
        log_aktivitas('Klaim Voucher', "Pelanggan #$idUser mengklaim voucher {$p['kode']}.");
        return null;
    }
    public static function cocokWilayah(?string $wilayah, string $alamat): bool {
        $w = trim((string)$wilayah);
        if ($w === '') return true;
        $al = mb_strtolower($alamat);
        foreach (explode(',', $w) as $kw) {
            $kw = mb_strtolower(trim($kw));
            if ($kw !== '' && str_contains($al, $kw)) return true;
        }
        return false;
    }
    /** Hitung diskon voucher secara server-side (mendukung kuota, klaim 1x pakai, dan gratis ongkir per wilayah). */
    public static function hitung(string $kode, float $subtotal, int $idUser = 0, string $alamatKirim = '', float $ongkir = 0.0, string $metodeAmbil = 'pickup'): array {
        $p = self::cariKode($kode);
        if (!$p || !(int)$p['aktif']) return ['err' => 'Kode voucher tidak ditemukan atau tidak aktif.'];
        if (!empty($p['berlaku_sampai']) && $p['berlaku_sampai'] < date('Y-m-d')) return ['err' => 'Kode voucher sudah kedaluwarsa.'];
        if (($p['mode'] ?? 'kuota') === 'klaim') {
            if ($idUser <= 0) return ['err' => 'Silakan login untuk menggunakan voucher klaim ' . $p['kode'] . '.'];
            $kl = self::statusKlaim((int)$p['id_promo'], $idUser);
            if (!$kl) return ['err' => 'Voucher ' . $p['kode'] . ' harus diklaim terlebih dahulu di halaman Promo.'];
            if ((int)$kl['terpakai'] === 1) return ['err' => 'Voucher ' . $p['kode'] . ' sudah pernah dipakai (maksimal 1x pakai per akun).'];
        } else {
            if ((int)$p['kuota'] > 0 && (int)$p['terpakai'] >= (int)$p['kuota']) return ['err' => 'Kuota voucher sudah habis.'];
        }
        if ($subtotal < (float)$p['min_belanja']) return ['err' => 'Minimal belanja untuk voucher ' . $p['kode'] . ' adalah ' . rp($p['min_belanja']) . '.'];
        if ($p['tipe'] === 'ongkir') {
            if ($metodeAmbil === 'delivery' && !empty($p['wilayah']) && !self::cocokWilayah($p['wilayah'], $alamatKirim)) {
                return ['err' => 'Voucher ' . $p['kode'] . ' hanya berlaku untuk wilayah: ' . $p['wilayah'] . '.'];
            }
            $maks = (float)$p['maks_diskon'] > 0 ? (float)$p['maks_diskon'] : (float)$p['nilai'];
            $dOng = ($metodeAmbil === 'delivery') ? min($ongkir, $maks) : 0.0;
            return ['promo' => $p, 'diskon' => 0.0, 'diskon_ongkir' => $dOng];
        }
        $diskon = $p['tipe'] === 'persen' ? round($subtotal * ((float)$p['nilai'] / 100)) : (float)$p['nilai'];
        if ((float)$p['maks_diskon'] > 0) $diskon = min($diskon, (float)$p['maks_diskon']);
        $diskon = min($diskon, $subtotal);
        return ['promo' => $p, 'diskon' => $diskon, 'diskon_ongkir' => 0.0];
    }
    public static function simpan(int $id, array $d): ?string {
        $kode = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($d['kode'] ?? '')));
        $judul = trim($d['judul'] ?? '');
        $rawTipe = $d['tipe'] ?? 'persen';
        $tipe = in_array($rawTipe, ['persen', 'nominal', 'ongkir'], true) ? $rawTipe : 'persen';
        $mode = ($d['mode'] ?? 'kuota') === 'klaim' ? 'klaim' : 'kuota';
        $wilayah = trim($d['wilayah'] ?? '') ?: null;
        $nilai = (float)($d['nilai'] ?? 0);
        if (strlen($kode) < 3 || $judul === '' || $nilai <= 0) return 'Kode (min 3 karakter), judul, dan nilai diskon (> 0) wajib diisi.';
        if ($tipe === 'persen' && $nilai > 100) return 'Diskon persen maksimal 100%.';
        $ada = fetch_one('SELECT id_promo FROM promo WHERE UPPER(kode)=? AND id_promo<>?', [$kode, $id]);
        if ($ada) return "Kode promo $kode sudah digunakan.";
        $args = [$kode, $judul, trim($d['deskripsi'] ?? ''), $tipe, $mode, $nilai, max(0, (float)($d['min_belanja'] ?? 0)), max(0, (float)($d['maks_diskon'] ?? 0)), max(0, (int)($d['kuota'] ?? 0)), trim($d['berlaku_sampai'] ?? '') ?: null, $wilayah, isset($d['aktif']) ? 1 : 0];
        if ($id) { $args[] = $id; run('UPDATE promo SET kode=?,judul=?,deskripsi=?,tipe=?,mode=?,nilai=?,min_belanja=?,maks_diskon=?,kuota=?,berlaku_sampai=?,wilayah=?,aktif=? WHERE id_promo=?', $args); }
        else run('INSERT INTO promo(kode,judul,deskripsi,tipe,mode,nilai,min_belanja,maks_diskon,kuota,berlaku_sampai,wilayah,aktif) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', $args);
        log_aktivitas('Simpan Promo', "Menyimpan campaign promo $kode ($judul, tipe: $tipe, sistem: $mode" . ($wilayah ? ", wilayah: $wilayah" : '') . ").");
        return null;
    }
    public static function hapus(int $id): void {
        $pr = self::cari($id);
        run('DELETE FROM promo WHERE id_promo=?', [$id]);
        log_aktivitas('Hapus Promo', "Menghapus campaign promo #$id (" . ($pr['kode'] ?? '-') . ").");
    }
}
