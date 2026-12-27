<?php
require __DIR__ . '/inc/layout.php';
if (user()) ms_redirect('/');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $us = trim($_POST['username'] ?? ''); $pw = $_POST['password'] ?? '';
    if ($us === '' || $pw === '') $err = 'Username/email dan password wajib diisi.';
    elseif (!Auth::login($us, $pw)) $err = 'Username/email atau password salah.';
    else { $r = user()['role']; ms_redirect($r === 'admin' ? 'admin/index.php' : ($r === 'pemilik' ? 'owner/index.php' : ($r === 'developer' ? 'dev/index.php' : '/'))); }
}
header_html('Masuk'); ?>
<div class="auth-wrap">
  <div class="card auth-card">
    <div class="auth-head">
      <div class="auth-logo"><img src="<?= url(setting('logo_toko', 'assets/img/logo-melatisnack.png')) ?>" alt="<?= e(setting('nama_toko')) ?>"></div>
      <h1>Masuk ke akun</h1>
      <p>Silakan masukkan kredensial Anda untuk melanjutkan ke <?= e(setting('nama_toko')) ?>.</p>
    </div>

    <?php if ($err): ?><div class="alert err"><?= e($err) ?></div><?php endif; ?>

    <form method="post" id="login-form"><?= csrf_field() ?>
      <label for="us">Username atau Email</label>
      <input id="us" name="username" autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="Masukkan username atau email" autofocus required>

      <label for="pw">Password</label>
      <div class="pw-wrap">
        <input id="pw" type="password" name="password" autocomplete="current-password" placeholder="Masukkan password" required>
        <button type="button" class="pw-eye" onclick="togglePw('pw',this)" aria-label="Lihat password">
          <span class="ico-show"><?= icon('eye', 18) ?></span>
          <span class="ico-hide"><?= icon('eye-off', 18) ?></span>
        </button>
      </div>

      <div class="auth-row">
        <label class="chk"><input type="checkbox" id="remember-us"> Ingat username / email</label>
        <a href="<?= url('lupa_password.php') ?>" class="auth-link">Lupa password?</a>
      </div>

      <button class="btn fire block auth-submit" type="submit">Masuk</button>
    </form>

    <div class="auth-div"><span>Belum punya akun?</span></div>
    <a class="btn sec block" href="<?= url('register.php') ?>">Daftar Akun Pelanggan</a>
  </div>
</div>
<script>
(function(){
  var us=document.getElementById('us'), rem=document.getElementById('remember-us'), saved=localStorage.getItem('ms_last_user');
  if(saved && !us.value){ us.value=saved; rem.checked=true; }
  document.getElementById('login-form').addEventListener('submit',function(){
    if(rem.checked) localStorage.setItem('ms_last_user', us.value.trim());
    else localStorage.removeItem('ms_last_user');
  });
})();
</script>
<?php footer_html();
