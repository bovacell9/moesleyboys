<?php
require_once 'config.php';
require_login();
if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){ header('Location: index.php'); exit; }
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Preview Halaman User - Pantai Istambul</title>
<link rel="stylesheet" href="styles.css">
<style>
.preview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:12px}
.preview-card{border:1px solid #e6e9ef;border-radius:8px;padding:8px;background:#fff}
.preview-card h4{margin:4px 0 8px}
.preview-iframe{width:100%;height:520px;border:1px solid #e6e9ef;border-radius:6px}
.preview-controls{display:flex;gap:8px;align-items:center;margin-bottom:8px}
</style>
</head>
<body>
<div class="site-wrapper"><div class="container">
<?php include __DIR__ . '/header.php'; ?>
<div class="page-header"><h2>Preview Halaman Pengguna</h2></div>
<p class="muted">Hanya halaman pengguna (login &amp; beranda). Gunakan Refresh jika ingin melihat perubahan terbaru.</p>
<div style="margin-bottom:12px">
  <button type="button" onclick="reloadFrame('f_login')">Refresh Login</button>
  <button type="button" onclick="reloadFrame('f_home')">Refresh Beranda</button>
  <button type="button" onclick="openAll()">Buka Semua di Tab Baru</button>
</div>
<div class="preview-grid">
  <div class="preview-card">
    <div class="preview-controls"><h4>Halaman Login</h4><button onclick="reloadFrame('f_login')">Refresh</button><button onclick="openInNew('login.php')">Open</button></div>
    <iframe id="f_login" class="preview-iframe" src="login.php"></iframe>
  </div>
  <div class="preview-card">
    <div class="preview-controls"><h4>Halaman Beranda Pengguna</h4><button onclick="reloadFrame('f_home')">Refresh</button><button onclick="openInNew('index.php?as_user=1')">Open</button></div>
    <iframe id="f_home" class="preview-iframe" src="index.php?as_user=1"></iframe>
  </div>
</div>
</div></div>
<script>
function reloadFrame(id){
  var f = document.getElementById(id);
  if(!f) return;
  f.src = f.src.split('#')[0]; // reload
}
function refreshAll(){ ['f_index','f_dest','f_reg','f_login'].forEach(function(id){ reloadFrame(id); }); }
function openInNew(url){ window.open(url, '_blank'); }
function openAll(){ ['index.php?as_user=1','destinations.php?as_user=1','register.php?as_user=1','login.php'].forEach(function(u){ window.open(u,'_blank'); }); }
</script>
</body>
</html>
