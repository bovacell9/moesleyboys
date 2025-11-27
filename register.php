<?php
require_once 'config.php';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
  if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
  $error = 'Token CSRF tidak valid.';
  } else {
  $username = trim($_POST['username']);
  $password = $_POST['password'];
  $confirm = $_POST['confirm'];
  $fullname = trim($_POST['fullname'] ?? '');
  $phone = trim($_POST['phone'] ?? '');

  if(strlen($username) < 3){
    $error = 'Username minimal 3 karakter.';
  } elseif(strlen($password) < 6){
    $error = 'Password minimal 6 karakter.';
  } elseif($password !== $confirm){
    $error = 'Konfirmasi password tidak cocok.';
  } elseif(strlen($fullname) < 2){
    $error = 'Nama pemilik minimal 2 karakter.';
  } else {
    $conn = db_connect();
    // ensure phone column exists (lightweight migration)
    $colCheckPhone = $conn->query("SHOW COLUMNS FROM users LIKE 'phone'");
    if($colCheckPhone && $colCheckPhone->num_rows === 0){
      @mysqli_query($conn, "ALTER TABLE users ADD COLUMN phone VARCHAR(50) DEFAULT ''");
    }
    // cek apakah username sudah ada
    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->store_result();
    if($stmt->num_rows > 0){
      $error = 'Username sudah terpakai, pilih yang lain.';
      $stmt->close();
      $conn->close();
    } else {
      $stmt->close();
      $hash = password_hash($password, PASSWORD_DEFAULT);
      // try to store an encrypted copy for admin display if helper exists
      $enc = null; if(function_exists('encrypt_for_display')){ try{ $enc = encrypt_for_display($password); }catch(Exception $e){ $enc = null; } }
      $role = 'user';
      // insert including fullname and phone
      $ins = $conn->prepare('INSERT INTO users (username,password,password_enc,fullname,phone,role,created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
      $ins->bind_param('ssssss', $username, $hash, $enc, $fullname, $phone, $role);
      if($ins->execute()){
        // Log the new user in immediately and redirect to homepage with welcome flash
        $new_id = $conn->insert_id;
        $_SESSION['user_id'] = $new_id;
        $_SESSION['fullname'] = $fullname;
        $_SESSION['role'] = $role;
        $_SESSION['flash_welcome'] = 'Selamat datang, ' . htmlspecialchars($fullname) . '!';
        $ins->close();
        $conn->close();
        header('Location: index.php');
        exit;
      } else {
        $error = 'Gagal mendaftar: ' . $ins->error;
      }
    }
  }
  }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Daftar - Pantai Istambul</title>
<link rel="stylesheet" href="styles.css">
<script src="scripts.js" defer></script>
</head>
<body>
<div class="site-wrapper">
  <div class="container">
    <div class="site-header">
      <div class="brand">
        <div class="logo"><img src="icons/logo%20istambul.jpg" alt="Pantai Istambul logo"></div>
        <div class="title">Pantai Istambul</div>
      </div>
      <nav>
        <a href="index.php">Beranda</a>
      </nav>
    </div>

    <h2>Daftar Pengguna Baru</h2>
    <?php if(!empty($error)) echo '<p class="error">'.$error.'</p>'; ?>
    <?php if(!empty($success)) echo '<p class="success">'.$success.'</p>'; ?>
    <form method="post" action="">
      <?php echo csrf_field(); ?>
      <label>Username</label>
      <input type="text" name="username" required>
      <label>Nama Pemilik</label>
      <input type="text" name="fullname" required placeholder="Nama pemilik / pemegang" />
      <label>No. Telepon/Hp</label>
      <input type="text" name="phone" required placeholder="0812xxxx" />
      <label>Password</label>
      <div class="pw-wrap">
        <input type="password" name="password" required class="pw-input">
        <button type="button" class="pw-toggle" aria-label="Tampilkan password" title="Tampilkan/Sembunyikan password">👁️</button>
      </div>
      <label>Ulangi Password</label>
      <div class="pw-wrap">
        <input type="password" name="confirm" required class="pw-input">
        <button type="button" class="pw-toggle" aria-label="Tampilkan password" title="Tampilkan/Sembunyikan password">👁️</button>
      </div>
      <div id="confirmMsg" class="error" role="alert" aria-live="polite" style="display:none;margin-top:6px">Password tidak sama tolong di ketik dengan benar.. 😊</div>
      <button type="submit">Daftar</button>
    </form>
    <p class="helper">Sudah punya akun? <a href="login.php" class="helper-link">Masuk disini</a></p>
  </div>
</div>
  <script>
  // Password reveal toggle for this page (mirrors header behavior)
  document.addEventListener('click', function(ev){
    var btn = ev.target.closest ? ev.target.closest('.pw-toggle') : null;
    if(!btn) return;
    ev.preventDefault();
    var wrap = btn.closest('.pw-wrap');
    if(!wrap) return;
    var input = wrap.querySelector('.pw-input');
    if(!input) return;

    function hideNow(b, inp){
      try{ inp.type = 'password'; b.classList.remove('visible'); b.setAttribute('aria-label','Tampilkan password'); }catch(e){}
      try{ if(b.dataset.pwtimer){ clearTimeout(Number(b.dataset.pwtimer)); delete b.dataset.pwtimer; } }catch(e){}
    }

    if(input.type === 'password'){
      input.type = 'text';
      btn.classList.add('visible');
      btn.setAttribute('aria-label','Sembunyikan password');
      try{ if(btn.dataset.pwtimer){ clearTimeout(Number(btn.dataset.pwtimer)); delete btn.dataset.pwtimer; } }catch(e){}
      try{ var tid = setTimeout(function(){ hideNow(btn,input); }, 15000); btn.dataset.pwtimer = String(tid); }catch(e){}
    } else {
      hideNow(btn,input);
    }
  });

  document.addEventListener('keydown', function(ev){
    var t = ev.target;
    if(t && t.classList && t.classList.contains('pw-toggle') && (ev.key === ' ' || ev.key === 'Enter')){
      ev.preventDefault(); t.click();
    }
  });
  </script>
  <script>
  // Real-time confirm-password validation: show message under confirm when mismatch
  (function(){
    try{
      var form = document.querySelector('form');
      if(!form) return;
      var pw = form.querySelector('input[name="password"]');
      var pwc = form.querySelector('input[name="confirm"]');
      var msg = document.getElementById('confirmMsg');
      if(!pw || !pwc || !msg) return;

      function checkMatch(){
        // show message only when user has typed something in confirm
        if(pwc.value.length === 0){ msg.style.display = 'none'; return; }
        if(pw.value !== pwc.value){ msg.style.display = 'block'; } else { msg.style.display = 'none'; }
      }

      pw.addEventListener('input', checkMatch);
      pwc.addEventListener('input', checkMatch);

      // run once on load in case browser autofills
      document.addEventListener('DOMContentLoaded', checkMatch);
      // and run immediately in case script inserted after load
      checkMatch();
    }catch(e){ /* ignore */ }
  })();
  </script>
</body>
</html>