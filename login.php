<?php 
require_once 'config.php'; 
 
// Bila tabel users belum diisi, jalankan insert admin manual melalui MySQL. 
 
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
        $error = 'Token CSRF tidak valid.';
    } else {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $conn = db_connect();
    $stmt = $conn->prepare('SELECT id, password, fullname, role FROM users WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    if($row = $res->fetch_assoc()){
        // password stored as password_hash
        if(password_verify($password, $row['password'])){
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['fullname'] = $row['fullname'];
            $_SESSION['role'] = $row['role'];
            // one-time welcome flash shown on homepage
            $_SESSION['flash_welcome'] = 'Selamat datang kembali, ' . htmlspecialchars($row['fullname']) . '!';
            header('Location: index.php');
            exit;
        } else {
            $error = 'Username atau password salah.';
        }
    } else {
        $error = 'Username atau password salah.';
    }
    $stmt->close();
    $conn->close();
    }
}
?> 
<!doctype html> 
<html> 
<head> 
<meta charset="utf-8"> 
<title>Login - Pantai Istambul</title> 
<link rel="stylesheet" href="styles.css"> 
<script src="scripts.js" defer></script>
</head> 
<body class="login-page"> 
<div class="site-wrapper">
    <div class="container"> 
    <?php include __DIR__ . '/header.php'; ?>

    <h2>Anda Harus Login</h2>
    <?php if(!empty($error)){ echo '<p class="error">'.$error.'</p>'; } ?>
    <form method="post" action="">
        <?php echo csrf_field(); ?>
        <label>Username</label>
        <input type="text" name="username" required>
                <label>Password</label>
                <div class="pw-wrap">
                    <input type="password" name="password" required class="pw-input">
                    <button type="button" class="pw-toggle" aria-label="Tampilkan password" title="Tampilkan/Sembunyikan password">👁️</button>
                </div>
        <button type="submit">Masuk</button>
    </form>
    <p class="helper">Belum punya akun? <a href="register.php" class="cta">Daftar di sini</a> untuk membuat akun baru.</p>
    </div>
</div>
</body> 
</html>