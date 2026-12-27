<?php
require __DIR__ . '/inc/layout.php';
if (user()) ms_redirect('index.php');

$err = [];
$step = isset($_SESSION['reset_pw']) ? 2 : 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    if ($aksi === 'batal') { unset($_SESSION['reset_pw']); ms_redirect('lupa_password.php'); }

    if ($aksi === 'minta') {
        $ident = trim($_POST['identitas'] ?? '');
        if ($ident === '') {
            $err[] = 'Masukkan username atau nomor HP yang terdaftar.';
        } else {
            $found = null;
            foreach (['customer' => ['customer', 'id_pengguna'], 'admin' => ['admin', 'id_admin'], 'pemilik' => ['pemilik', 'id_pemilik'], 'developer' => ['developer', 'id_dev']] as $role => [$tbl, $pk]) {
                $r = fetch_one("SELECT $pk id, username, nama, no_hp FROM $tbl WHERE username=? OR (no_hp<>'' AND no_hp=?)", [$ident, $ident]);
                if ($r) { $found = ['role' => $role, 'tbl' => $tbl, 'pk' => $pk] + $r; break; }
            }
            if (!$found) {
                $err[] = 'Akun dengan username atau nomor HP tersebut tidak ditemukan.';
            } else {
                $_SESSION['reset_pw'] = [
                    'role' => $found['role'],
                    'tbl'  => $found['tbl'],
                    'pk'   => $found['pk'],
                    'id'   => (int)$found['id'],
                    'username' => $found['username'],
                    'no_hp' => $found['no_hp'] ?: '-',
                    'otp'  => (string)random_int(100000, 999999),
                    'exp'  => time() + 300,
                ];
                $step = 2;
            }
        }
    } elseif ($aksi === 'reset' && isset($_SESSION['reset_pw'])) {
        $r = $_SESSION['reset_pw'];
        $otp = trim($_POST['otp'] ?? '');
        $pw1 = $_POST['pass_baru'] ?? '';
        $pw2 = $_POST['pass_ulang'] ?? '';
        if (time() > $r['exp']) { $err[] = 'Kode OTP kedaluwarsa. Silakan minta ulang.'; unset($_SESSION['reset_pw']); $step = 1; }
        elseif (!hash_equals($r['otp'], $otp)) { $err[] = 'Kode OTP tidak sesuai.'; }
        elseif (strlen($pw1) < 6) { $err[] = 'Password baru minimal 6 karakter.'; }
        elseif ($pw1 !== $pw2) { $err[] = 'Konfirmasi password baru tidak sama.'; }
        else {
            run("UPDATE {$r['tbl']} SET password=? WHERE {$r['pk']}=?", [hash_password($pw1), $r['id']]);
            log_aktivitas('Reset Password', "Mereset password akun {$r['username']} via OTP.", $r['role'], $r['id'], $r['username']);
            unset($_SESSION['reset_pw']);
            flash('Password berhasil direset. Silakan masuk dengan password baru Anda.');
            ms_redirect('login.php');
        }
    }
}
header_html('Lupa Password'); ?>
<div class="auth-wrap">
  <div class="card auth-card">
    <div class="auth-head">
      <div class="auth-logo"><img src="<?= url(setting('logo_toko', 'assets/img/logo-melatisnack.png')) ?>" alt="<?= e(setting('nama_toko')) ?>"></div>
      <h1>Reset password</h1>
      <p><?= $step === 2 ? 'Masukkan kode verifikasi dan password baru Anda.' : 'Masukkan username atau nomor HP akun untuk menerima kode OTP.' ?></p>
    </div>

    <?php foreach ($err as $x): ?><div class="alert err"><?= e($x) ?></div><?php endforeach; ?>

    <?php if ($step === 2 && isset($_SESSION['reset_pw'])): ?>
      <div class="hint" style="margin-bottom:14px">Mode simulasi OTP (akun <b><?= e($_SESSION['reset_pw']['username']) ?></b>, berlaku 5 menit): kode verifikasi Anda <b><?= e($_SESSION['reset_pw']['otp']) ?></b></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="reset">
        <label for="otp">Kode OTP (6 digit)</label>
        <input id="otp" name="otp" maxlength="6" inputmode="numeric" placeholder="000000" required autofocus>

        <label for="rpw1">Password Baru</label>
        <div class="pw-wrap">
          <input id="rpw1" type="password" name="pass_baru" minlength="6" placeholder="Minimal 6 karakter" required>
          <button type="button" class="pw-eye" onclick="togglePw('rpw1',this)" aria-label="Lihat password"><span class="ico-show"><?= icon('eye', 18) ?></span><span class="ico-hide"><?= icon('eye-off', 18) ?></span></button>
        </div>

        <label for="rpw2">Ulangi Password Baru</label>
        <div class="pw-wrap">
          <input id="rpw2" type="password" name="pass_ulang" minlength="6" placeholder="Ulangi password baru" required>
          <button type="button" class="pw-eye" onclick="togglePw('rpw2',this)" aria-label="Lihat password"><span class="ico-show"><?= icon('eye', 18) ?></span><span class="ico-hide"><?= icon('eye-off', 18) ?></span></button>
        </div>

        <p><button class="btn fire block auth-submit" type="submit">Simpan Password Baru</button></p>
      </form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="batal"><button class="btn sec small block">Batal &amp; Ulangi</button></form>
    <?php else: ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="minta">
        <label for="ident">Username atau Nomor HP</label>
        <input id="ident" name="identitas" value="<?= e($_POST['identitas'] ?? '') ?>" placeholder="mis. pelanggan atau 081234567890" required autofocus>
        <p><button class="btn fire block auth-submit" type="submit">Kirim Kode OTP</button></p>
      </form>
      <div class="auth-div"><span>Ingat password?</span></div>
      <a class="btn sec block" href="<?= url('login.php') ?>">Kembali ke Halaman Masuk</a>
    <?php endif; ?>
  </div>
</div>
<?php footer_html();
