<?php
require __DIR__ . '/../inc/layout.php';
$me = require_role('admin', 'developer');
$isDevAkun = ($me['role'] === 'developer');

const ROLE_META = [
    'customer'  => ['customer', 'id_pengguna', 'Pelanggan', 'orange'],
    'admin'     => ['admin', 'id_admin', 'Admin', 'blue'],
    'pemilik'   => ['pemilik', 'id_pemilik', 'Pemilik', 'green'],
    'developer' => ['developer', 'id_dev', 'Developer', 'gray'],
];
$visibleRoles = $isDevAkun ? ROLE_META : ['customer' => ROLE_META['customer']];

$edit = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a    = $_POST['aksi'] ?? '';
    $role = $_POST['role'] ?? 'customer';
    $id   = (int)($_POST['id'] ?? 0);

    if (!isset($visibleRoles[$role])) {
        flash('Anda tidak memiliki izin untuk mengelola akun dengan peran tersebut.', 'err');
        ms_redirect('admin/akun.php');
    }
    [$tbl, $pk, $rLbl] = ROLE_META[$role];

    if ($a === 'hapus') {
        if ($role === $me['role'] && $id === (int)$me['id']) {
            flash("Anda tidak dapat menghapus akun {$rLbl} yang sedang digunakan.", 'err');
        } elseif ($role === 'admin' && (int)fetch_one('SELECT COUNT(*) n FROM admin')['n'] <= 1) {
            flash('Minimal harus tersisa satu akun Admin di sistem.', 'err');
        } elseif ($role === 'developer' && (int)fetch_one('SELECT COUNT(*) n FROM developer')['n'] <= 1) {
            flash('Minimal harus tersisa satu akun Developer di sistem.', 'err');
        } elseif ($role === 'customer' && fetch_one('SELECT 1 FROM pesanan WHERE id_pengguna=?', [$id])) {
            flash('Akun pelanggan tidak dapat dihapus karena sudah memiliki riwayat pesanan.', 'err');
        } else {
            $old = fetch_one("SELECT username FROM $tbl WHERE $pk=?", [$id]);
            if ($role === 'admin') run('UPDATE pesanan SET id_admin=NULL WHERE id_admin=?', [$id]);
            if ($role === 'admin') run('UPDATE laporan SET id_admin=NULL WHERE id_admin=?', [$id]);
            run("DELETE FROM $tbl WHERE $pk=?", [$id]);
            log_aktivitas('Hapus Akun', "Menghapus akun $rLbl #$id (@" . ($old['username'] ?? '-') . ').');
            flash("Akun $rLbl berhasil dihapus.");
        }
        ms_redirect('admin/akun.php');
    }

    if ($a === 'simpan') {
        $nama   = trim($_POST['nama'] ?? '');
        $us     = trim($_POST['username'] ?? '');
        $hp     = trim($_POST['no_hp'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $pw     = $_POST['password'] ?? '';
        $err    = [];

        if ($nama === '') $err[] = 'Nama lengkap wajib diisi.';
        if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $us)) $err[] = 'Username 4–30 karakter (huruf, angka, _ atau .).';
        elseif (Auth::usernameExists($us, $id ? $role : null, $id)) $err[] = 'Username sudah digunakan akun lain.';
        if ($hp !== '' && !preg_match('/^[0-9+\s-]{9,18}$/', $hp)) $err[] = 'Nomor HP tidak valid.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'Format email tidak valid.';
        if (!$id && strlen($pw) < 6) $err[] = 'Password wajib diisi minimal 6 karakter untuk akun baru.';
        if ($id && $pw !== '' && strlen($pw) < 6) $err[] = 'Password baru minimal 6 karakter.';

        if ($err) {
            flash(implode(' ', $err), 'err');
            $edit = ['id' => $id, 'role' => $role, 'nama' => $nama, 'username' => $us, 'no_hp' => $hp, 'email' => $email, 'alamat' => $alamat];
        } else {
            if ($id) {
                if ($role === 'customer') {
                    run("UPDATE $tbl SET nama=?, username=?, no_hp=?, email=?, alamat=? WHERE $pk=?", [$nama, $us, $hp, $email, $alamat, $id]);
                } else {
                    run("UPDATE $tbl SET nama=?, username=?, no_hp=?, email=? WHERE $pk=?", [$nama, $us, $hp, $email, $id]);
                }
                if ($pw !== '') {
                    run("UPDATE $tbl SET password=? WHERE $pk=?", [hash_password($pw), $id]);
                }
                if ($role === $me['role'] && $id === (int)$me['id']) {
                    $_SESSION['user']['nama'] = $nama;
                    $_SESSION['user']['username'] = $us;
                }
                log_aktivitas('Ubah Akun', "Memperbarui akun $rLbl #$id ($nama, @$us)" . ($pw !== '' ? ' termasuk password.' : '.'));
                flash("Akun $rLbl berhasil diperbarui.");
            } else {
                $hash = hash_password($pw);
                if ($role === 'customer') {
                    run("INSERT INTO $tbl(username,password,nama,no_hp,email,alamat) VALUES(?,?,?,?,?,?)", [$us, $hash, $nama, $hp, $email, $alamat]);
                } else {
                    run("INSERT INTO $tbl(username,password,nama,no_hp,email) VALUES(?,?,?,?,?)", [$us, $hash, $nama, $hp, $email]);
                }
                $nid = (int)db()->lastInsertId();
                log_aktivitas('Tambah Akun', "Menambah akun $rLbl baru #$nid ($nama, @$us).");
                flash("Akun $rLbl baru ($nama) berhasil ditambahkan.");
            }
            ms_redirect('admin/akun.php');
        }
    }
}

if (!$edit && isset($_GET['edit'], $_GET['role']) && isset($visibleRoles[$_GET['role']])) {
    $er = $_GET['role']; $eid = (int)$_GET['edit'];
    $row = Auth::profil($er, $eid);
    if ($row) $edit = ['role' => $er] + $row;
}

// Kumpulkan akun sesuai batas otorisasi peran
$semuaAkun = [];
foreach ($visibleRoles as $rk => [$tbl, $pk, $rLbl, $rCls]) {
    $cols = $rk === 'customer' ? "$pk id, username, nama, no_hp, email, alamat" : "$pk id, username, nama, no_hp, email, '' alamat";
    foreach (fetch_all("SELECT $cols FROM $tbl ORDER BY $pk DESC") as $row) {
        $semuaAkun[] = $row + ['role' => $rk, 'role_lbl' => $rLbl, 'role_cls' => $rCls];
    }
}

$cntRole = ['customer' => 0, 'admin' => 0, 'pemilik' => 0, 'developer' => 0];
foreach ($semuaAkun as $ak) $cntRole[$ak['role']]++;

$fRole = $_GET['role'] ?? '';
if (isset($_GET['edit'])) $fRole = '';
$qF = trim($_GET['q'] ?? '');

$daftar = array_filter($semuaAkun, function ($ak) use ($fRole, $qF) {
    if ($fRole !== '' && $ak['role'] !== $fRole) return false;
    if ($qF !== '' && stripos(($ak['nama'] ?? '') . ' ' . $ak['username'] . ' ' . ($ak['no_hp'] ?? '') . ' ' . ($ak['email'] ?? ''), $qF) === false) return false;
    return true;
});

header_html('Kelola Akun'); ?>
<div class="page-head">
  <div><h1><?= $isDevAkun ? 'Kelola akun pengguna.' : 'Kelola akun pelanggan.' ?></h1><p><?= $isDevAkun ? 'Mode Developer: tambah, perbarui, reset password, atau hapus akun seluruh peran.' : 'Kelola data akun pelanggan. Pembuatan dan pengelolaan akun Admin, Pemilik, serta Developer khusus oleh Tim Developer.' ?></p></div>
  <a class="btn small sec" href="<?= url('admin/log.php') ?>">Lihat Log Aktivitas</a>
</div>

<div class="stats">
  <div class="stat"><span>Total Akun</span><b><?= count($semuaAkun) ?></b></div>
  <div class="stat"><span>Pelanggan</span><b><?= $cntRole['customer'] ?></b></div>
  <?php if ($isDevAkun): ?>
  <div class="stat"><span>Admin</span><b><?= $cntRole['admin'] ?></b></div>
  <div class="stat"><span>Pemilik / Dev</span><b><?= $cntRole['pemilik'] ?> / <?= $cntRole['developer'] ?></b></div>
  <?php endif; ?>
</div>

<div class="adm-prod-layout">
  <aside class="card adm-prod-form">
    <div class="sec-head" style="margin-bottom:8px">
      <h2 style="margin:0"><?= $edit ? 'Ubah Akun #' . (int)$edit['id'] : 'Tambah Akun Baru' ?></h2>
      <?php if ($edit): ?><a class="btn small sec" href="<?= url('admin/akun.php') ?>">Batal</a><?php endif; ?>
    </div>
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">

      <label>Peran Akun</label>
      <?php if ($edit): ?>
        <input type="hidden" name="role" value="<?= e($edit['role']) ?>">
        <input value="<?= e(ROLE_META[$edit['role']][2]) ?>" disabled style="background:#f5efe8">
      <?php else: ?>
        <select name="role" id="ak-role" onchange="toggleAlamatAkun()">
          <option value="customer">Pelanggan</option>
          <?php if ($isDevAkun): ?>
          <option value="admin">Admin</option>
          <option value="pemilik">Pemilik</option>
          <option value="developer">Tim Developer</option>
          <?php endif; ?>
        </select>
      <?php endif; ?>

      <label>Nama Lengkap</label>
      <input name="nama" value="<?= e($edit['nama'] ?? '') ?>" placeholder="Nama lengkap pengguna" required>

      <div class="row">
        <div><label>Username</label><input name="username" value="<?= e($edit['username'] ?? '') ?>" placeholder="4–30 karakter" required></div>
        <div><label>No. HP / WA</label><input name="no_hp" value="<?= e($edit['no_hp'] ?? '') ?>" placeholder="081234567890"></div>
      </div>

      <label>Email</label>
      <input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>" placeholder="nama@email.com">

      <label for="ak-pw">Password <?= $edit ? '<span class="muted" style="font-weight:500">(kosongkan jika tidak diubah)</span>' : '' ?></label>
      <div class="pw-wrap">
        <input id="ak-pw" type="password" name="password" placeholder="<?= $edit ? 'Opsional' : 'Minimal 6 karakter' ?>" <?= $edit ? '' : 'required minlength="6"' ?>>
        <button type="button" class="pw-eye" onclick="togglePw('ak-pw',this)" aria-label="Lihat password"><span class="ico-show"><?= icon('eye', 18) ?></span><span class="ico-hide"><?= icon('eye-off', 18) ?></span></button>
      </div>

      <div id="ak-alamat-wrap" style="display:<?= (!$edit || $edit['role'] === 'customer') ? 'block' : 'none' ?>">
        <label>Alamat (Pelanggan)</label>
        <textarea name="alamat" rows="2" maxlength="300" placeholder="Alamat pengiriman default..."><?= e($edit['alamat'] ?? '') ?></textarea>
      </div>

      <p style="margin:14px 0 0"><button class="btn fire block" type="submit"><?= $edit ? 'Simpan Perubahan' : 'Tambah Akun' ?></button></p>
    </form>
  </aside>

  <section class="card adm-prod-list">
    <div class="adm-toolbar">
      <form method="get" class="adm-search-form">
        <?php if ($fRole !== ''): ?><input type="hidden" name="role" value="<?= e($fRole) ?>"><?php endif; ?>
        <input name="q" value="<?= e($qF) ?>" placeholder="Cari nama, username, atau no. HP...">
        <button class="btn small" type="submit">Cari</button>
      </form>
      <span class="muted" style="font-size:.82rem;white-space:nowrap"><b><?= count($daftar) ?></b> akun</span>
    </div>

    <div class="notif-tabs" style="margin-bottom:14px">
      <a href="<?= url('admin/akun.php') ?>" class="<?= $fRole === '' ? 'on' : '' ?>">Semua <span><?= count($semuaAkun) ?></span></a>
      <a href="<?= url('admin/akun.php?role=customer') ?>" class="<?= $fRole === 'customer' ? 'on' : '' ?>">Pelanggan <span><?= $cntRole['customer'] ?></span></a>
      <?php if ($isDevAkun): ?>
      <a href="<?= url('admin/akun.php?role=admin') ?>" class="<?= $fRole === 'admin' ? 'on' : '' ?>">Admin <span><?= $cntRole['admin'] ?></span></a>
      <a href="<?= url('admin/akun.php?role=pemilik') ?>" class="<?= $fRole === 'pemilik' ? 'on' : '' ?>">Pemilik <span><?= $cntRole['pemilik'] ?></span></a>
      <a href="<?= url('admin/akun.php?role=developer') ?>" class="<?= $fRole === 'developer' ? 'on' : '' ?>">Developer <span><?= $cntRole['developer'] ?></span></a>
      <?php endif; ?>
    </div>

    <?php if ($daftar): ?>
    <div class="tw" style="box-shadow:none">
      <table>
        <tr><th>Pengguna</th><th>Peran</th><th>Kontak</th><th class="r">Aksi</th></tr>
        <?php foreach ($daftar as $ak):
          $isSelf = ($ak['role'] === $me['role'] && (int)$ak['id'] === (int)$me['id']);
        ?>
        <tr>
          <td>
            <b style="font-family:var(--hf);color:var(--ink)"><?= e($ak['nama'] ?: $ak['username']) ?></b><?= $isSelf ? ' <span class="tag gray">Anda</span>' : '' ?>
            <div class="muted" style="font-size:.78rem">@<?= e($ak['username']) ?> · #<?= (int)$ak['id'] ?></div>
          </td>
          <td><span class="tag <?= $ak['role_cls'] ?>"><?= e($ak['role_lbl']) ?></span></td>
          <td style="font-size:.84rem">
            <?= e($ak['no_hp'] ?: '-') ?>
            <?php if (!empty($ak['email'])): ?><div class="muted" style="font-size:.76rem"><?= e($ak['email']) ?></div><?php endif; ?>
            <?php if ($ak['role'] === 'customer' && !empty($ak['alamat'])): ?><div class="prod-cell-desc"><?= e($ak['alamat']) ?></div><?php endif; ?>
          </td>
          <td class="r">
            <div class="tbl-acts">
              <a class="btn small sec" href="?role=<?= urlencode($ak['role']) ?>&amp;edit=<?= (int)$ak['id'] ?>">Ubah</a>
              <?php if (!$isSelf): ?>
              <form method="post" style="margin:0" onsubmit="return confirm('Hapus akun @<?= e(addslashes($ak['username'])) ?>?')"><?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="role" value="<?= e($ak['role']) ?>"><input type="hidden" name="id" value="<?= (int)$ak['id'] ?>"><button class="btn small danger">Hapus</button></form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php else: ?>
    <div class="empty-state" style="padding:36px 16px">
      <h3>Akun tidak ditemukan</h3>
      <p class="muted">Coba ubah filter atau tambahkan akun baru di panel kiri.</p>
      <a class="btn small sec" href="<?= url('admin/akun.php') ?>">Reset Filter</a>
    </div>
    <?php endif; ?>
  </section>
</div>

<script>
function toggleAlamatAkun(){
  var r=document.getElementById('ak-role'), w=document.getElementById('ak-alamat-wrap');
  if(r && w) w.style.display = r.value==='customer' ? 'block' : 'none';
}
</script>
<?php footer_html();
