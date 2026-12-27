<?php
require __DIR__ . '/inc/layout.php';
if (user()) ms_redirect('index.php');
$err = []; $step = isset($_SESSION['reg']) ? 2 : 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['aksi'] ?? '') === 'batal') { unset($_SESSION['reg']); ms_redirect('register.php'); }
    if (($_POST['aksi'] ?? '') === 'otp' && isset($_SESSION['reg'])) {
        $r = $_SESSION['reg'];
        if (time() > $r['exp']) { $err[] = 'Kode OTP kedaluwarsa. Daftar ulang.'; unset($_SESSION['reg']); $step = 1; }
        elseif (!hash_equals($r['otp'], trim($_POST['otp'] ?? ''))) { $err[] = 'Kode OTP salah.'; }
        else {
            Auth::registrasi($r['nama'], $r['hp'], $r['username'], $r['pass'], $r['alamat'] ?? '', $r['email'] ?? '');
            unset($_SESSION['reg']); flash('Registrasi berhasil. Silakan masuk dengan akun Anda.'); ms_redirect('login.php');
        }
    } else {
        $nama = trim($_POST['nama'] ?? ''); $hp = trim($_POST['hp'] ?? ''); $us = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $pw = $_POST['password'] ?? ''; $pw2 = $_POST['password2'] ?? '';
        if ($nama === '') $err[] = 'Nama lengkap wajib diisi.';
        if (!preg_match('/^[0-9+]{9,15}$/', $hp)) $err[] = 'Nomor HP tidak valid (9–15 digit).';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'Format email tidak valid.';
        if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $us)) $err[] = 'Username 4–30 karakter (huruf, angka, _ atau .).';
        elseif (Auth::usernameExists($us)) $err[] = 'Username sudah dipakai.';
        if (strlen($pw) < 6) $err[] = 'Password minimal 6 karakter.';
        if ($pw !== $pw2) $err[] = 'Konfirmasi password tidak sama.';
        if (!$err) {
            $_SESSION['reg'] = ['nama' => $nama, 'hp' => $hp, 'email' => $email, 'username' => $us, 'alamat' => $alamat, 'pass' => $pw,
                'otp' => (string)random_int(100000, 999999), 'exp' => time() + 300];
            $step = 2;
        }
    }
}
header_html('Daftar Akun'); ?>
<div class="auth-wrap">
  <div class="card auth-card">
    <div class="auth-head">
      <div class="auth-logo"><img src="<?= url(setting('logo_toko', 'assets/img/logo-melatisnack.png')) ?>" alt="<?= e(setting('nama_toko')) ?>"></div>
      <h1>Daftar akun</h1>
      <p><?= $step === 2 ? 'Verifikasi nomor HP Anda dengan kode OTP.' : 'Buat akun pelanggan untuk mulai memesan di ' . e(setting('nama_toko')) . '.' ?></p>
    </div>

    <?php foreach ($err as $x): ?><div class="alert err"><?= e($x) ?></div><?php endforeach; ?>

    <?php if ($step === 2 && isset($_SESSION['reg'])): ?>
      <p style="font-size:.9rem">Masukkan kode OTP yang dikirim ke nomor <b><?= e($_SESSION['reg']['hp']) ?></b> (berlaku 5 menit).</p>
      <div class="hint" style="margin-bottom:14px">Mode simulasi OTP: kode Anda <b><?= e($_SESSION['reg']['otp']) ?></b></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="otp">
        <label for="otp">Kode OTP (6 digit)</label>
        <input id="otp" name="otp" maxlength="6" inputmode="numeric" placeholder="000000" autofocus required>
        <p><button class="btn fire block auth-submit" type="submit">Verifikasi &amp; Buat Akun</button></p>
      </form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="batal"><button class="btn sec small block">Batal</button></form>
    <?php else: ?>
      <form method="post"><?= csrf_field() ?>
        <label>Nama Lengkap</label><input name="nama" value="<?= e($_POST['nama'] ?? '') ?>" placeholder="Nama Anda" required>
        <label>No. HP / WhatsApp</label><input name="hp" value="<?= e($_POST['hp'] ?? '') ?>" placeholder="081234567890" required>
        <label>Email (opsional)</label><input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="nama@email.com">
        <label>Alamat Pengiriman (opsional)</label><textarea name="alamat" rows="2" maxlength="300" placeholder="Nama jalan, nomor rumah, RT/RW..."><?= e($_POST['alamat'] ?? '') ?></textarea>
        <label>Username</label><input name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="4–30 karakter" required>
        <label for="pw1">Password</label>
        <div class="pw-wrap">
          <input id="pw1" type="password" name="password" minlength="6" placeholder="Minimal 6 karakter" required>
          <button type="button" class="pw-eye" onclick="togglePw('pw1',this)" aria-label="Lihat password"><span class="ico-show"><?= icon('eye', 18) ?></span><span class="ico-hide"><?= icon('eye-off', 18) ?></span></button>
        </div>
        <label for="pw2">Ulangi Password</label>
        <div class="pw-wrap">
          <input id="pw2" type="password" name="password2" minlength="6" placeholder="Ulangi password" required>
          <button type="button" class="pw-eye" onclick="togglePw('pw2',this)" aria-label="Lihat password"><span class="ico-show"><?= icon('eye', 18) ?></span><span class="ico-hide"><?= icon('eye-off', 18) ?></span></button>
        </div>
        <p><button class="btn fire block auth-submit" type="submit">Daftar &amp; Minta OTP</button></p>
      </form>
      <div class="auth-div"><span>Sudah punya akun?</span></div>
      <a class="btn sec block" href="<?= url('login.php') ?>">Masuk Sekarang</a>
    <?php endif; ?>
  </div>
</div>
<?php footer_html();
