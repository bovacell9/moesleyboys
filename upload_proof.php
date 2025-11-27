<?php
require_once 'config.php';
require_login();

$user_id = $_SESSION['user_id'];
$conn = db_connect();

// ensure orders table exists (same DDL as checkout)
$conn->query("CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    items TEXT NOT NULL,
    total DECIMAL(12,2) NOT NULL,
    payment_method VARCHAR(50),
    proof_filename VARCHAR(255),
    status ENUM('pending','waiting_verification','verified') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;");

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
        $error = 'Token CSRF tidak valid.';
    } else {
        $items_json = $_POST['items_json'] ?? '';
        $total = floatval($_POST['total'] ?? 0);
        // support override from checkout (when transfer selected we send method_override)
        $method = !empty($_POST['method_override']) ? $_POST['method_override'] : ($_POST['method'] ?? '');

        if(empty($items_json) || $total <= 0 || empty($method)){
            $error = 'Data pesanan tidak lengkap.';
        } else {
            // insert order with status pending
            $stmt = $conn->prepare('INSERT INTO orders (user_id, items, total, payment_method, status) VALUES (?, ?, ?, ?, "pending")');
            $stmt->bind_param('isds', $user_id, $items_json, $total, $method);
            if(!$stmt->execute()){
                $error = 'Gagal menyimpan pesanan: ' . $stmt->error;
            } else {
                $order_id = $stmt->insert_id;
                $stmt->close();

                // handle file upload (transfer)
                if(isset($_FILES['proof']) && $_FILES['proof']['error'] === UPLOAD_ERR_OK){
                    $up = $_FILES['proof'];
                    // validate file size (max 5MB)
                    $maxSize = 5 * 1024 * 1024;
                    if($up['size'] > $maxSize){
                        $error = 'File terlalu besar. Maksimal 5MB.';
                    } else {
                        // validate extension and mime
                        $ext = strtolower(pathinfo($up['name'], PATHINFO_EXTENSION));
                        $allowed = ['jpg','jpeg','png','pdf'];
                        if(!in_array($ext, $allowed)){
                            $error = 'Tipe file tidak didukung. Gunakan jpg, png, atau pdf.';
                        } else {
                            $finfo = finfo_open(FILEINFO_MIME_TYPE);
                            $mime = finfo_file($finfo, $up['tmp_name']);
                            finfo_close($finfo);
                            $allowed_mimes = ['image/jpeg','image/png','application/pdf'];
                            if(!in_array($mime, $allowed_mimes)){
                                $error = 'Tipe file tidak valid.';
                            } else {
                                $safeExt = preg_replace('/[^a-z0-9]/','', $ext);
                                // store outside webroot
                                $storageDir = 'C:/xampp/uploads';
                                if(!is_dir($storageDir)) mkdir($storageDir, 0755, true);
                                $target = $storageDir . DIRECTORY_SEPARATOR . 'order_'. $order_id . '_' . time() . '.' . $safeExt;
                                if(move_uploaded_file($up['tmp_name'], $target)){
                                    chmod($target, 0644);
                                    $u = $conn->prepare('UPDATE orders SET proof_filename = ?, status = "waiting_verification" WHERE id = ?');
                                    $u->bind_param('si', $target, $order_id);
                                    $u->execute();
                                    $u->close();
                                    header('Location: receipt.php?id=' . $order_id);
                                    exit;
                                } else {
                                    $error = 'Gagal menyimpan file bukti pembayaran.';
                                }
                            }
                        }
                    }
                } else {
                    // no file uploaded
                    // if method is COD (bayar di tempat) we finalize the order without proof
                    $m = strtoupper(trim($method));
                    if($m === 'COD' || $m === 'BAYAR_DI_TEMPAT'){
                        // status already 'pending' — redirect to receipt
                        header('Location: receipt.php?id=' . $order_id);
                        exit;
                    }
                    // else treat as transfer: ask user to upload proof
                    header('Location: upload_proof.php?order=' . $order_id);
                    exit;
                }
            }
        }
    }
}

// If ?order= present, show upload form for that order
$order = null;
if(isset($_GET['order'])){
    $oid = intval($_GET['order']);
    $q = $conn->prepare('SELECT id, items, total, payment_method, status FROM orders WHERE id = ? AND user_id = ? LIMIT 1');
    $q->bind_param('ii', $oid, $user_id);
    $q->execute();
    $res = $q->get_result();
    $order = $res->fetch_assoc();
    $q->close();
}

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Unggah Bukti Pembayaran - Pantai Istambul</title>
  <link rel="stylesheet" href="styles.css">
  <script src="scripts.js" defer></script>
</head>
<body>
<div class="site-wrapper"><div class="container">
  <div class="site-header"><div class="brand"><div class="logo">PI</div><div class="title">Unggah Bukti</div></div><nav><a href="index.php">Beranda</a></nav></div>

  <?php if(!empty($error)) echo '<p class="error">'.$error.'</p>'; ?>

  <?php if($order):
      $items = json_decode($order['items'], true);
  ?>
    <h2>Order #<?php echo $order['id']; ?></h2>
    <p class="muted">Total: Rp <?php echo number_format($order['total'],0,',','.'); ?> — Metode: <?php echo htmlspecialchars($order['payment_method']); ?></p>
    <form method="post" enctype="multipart/form-data" action="upload_proof.php?order=<?php echo $order['id']; ?>">
      <label>Unggah Bukti Pembayaran (foto/scan)</label>
            <input class="proof-input" type="file" name="proof" accept="image/*,application/pdf" required>
            <div class="proof-preview-wrap">
                <img class="proof-preview" alt="Preview bukti pembayaran" style="display:none">
                <div class="proof-preview-msg muted" style="display:none">Preview tidak tersedia untuk file non-gambar.</div>
            </div>
            <input type="hidden" name="items_json" value="<?php echo htmlspecialchars($order['items'], ENT_QUOTES); ?>">
            <input type="hidden" name="total" value="<?php echo $order['total']; ?>">
            <input type="hidden" name="method" value="<?php echo htmlspecialchars($order['payment_method']); ?>">
            <button type="submit">Unggah dan Kirim</button>
            <div style="margin-top:2cm">
                <button type="button" class="btn secondary" onclick="try{history.back();}catch(e){}; setTimeout(function(){ location.href='checkout.php'; },150);">Kembali</button>
            </div>
    </form>
  <?php else: ?>
    <h2>Unggah Bukti Pembayaran</h2>
    <p class="muted">Jika sudah memilih metode di halaman checkout, unggah bukti pembayaran di sini.</p>
    <form method="post" enctype="multipart/form-data">
      <label>Items JSON (hidden saat datang dari checkout)</label>
      <textarea name="items_json" style="display:none;"></textarea>
      <label>Metode</label>
      <select name="method">
        <option>BRI</option>
        <option>BCA</option>
        <option>BNI</option>
        <option>BSI</option>
        <option>DANA</option>
        <option>SHPAY</option>
      </select>
      <label>Jumlah (total)</label>
      <input type="text" name="total">
      <label>Unggah Bukti</label>
            <input class="proof-input" type="file" name="proof" accept="image/*,application/pdf" required>
            <div class="proof-preview-wrap">
                <img class="proof-preview" alt="Preview bukti pembayaran" style="display:none">
                <div class="proof-preview-msg muted" style="display:none">Preview tidak tersedia untuk file non-gambar.</div>
            </div>
            <button type="submit">Kirim Bukti</button>
            <div style="margin-top:2cm">
                <button type="button" class="btn secondary" onclick="try{history.back();}catch(e){}; setTimeout(function(){ location.href='checkout.php'; },150);">Kembali</button>
            </div>
    </form>
  <?php endif; ?>

</div></div>
</div></div>
<script>
// Image preview for upload_proof forms — shows client-side preview (6cm x 8cm)
(function(){
    function handleInputChange(input){
        var wrap = input.closest('.proof-preview-wrap');
        if(!wrap) return;
        var preview = wrap.querySelector('.proof-preview');
        var msg = wrap.querySelector('.proof-preview-msg');
        input.addEventListener('change', function(){
            var f = this.files && this.files[0];
            if(!f){ if(preview) preview.style.display='none'; if(msg) msg.style.display='none'; return; }
            if(f.type && f.type.indexOf('image/') === 0){
                var reader = new FileReader();
                reader.onload = function(e){
                    if(preview){ preview.src = e.target.result; preview.style.display = 'block'; }
                    if(msg) msg.style.display = 'none';
                };
                reader.readAsDataURL(f);
            } else {
                if(preview) { preview.style.display='none'; preview.src=''; }
                if(msg) { msg.style.display='block'; msg.textContent = 'Preview tidak tersedia untuk file non-gambar.'; }
            }
        });
    }

    // Attach to all file inputs named proof
    var inputs = document.querySelectorAll('input.proof-input[type=file][name="proof"]');
    for(var i=0;i<inputs.length;i++) handleInputChange(inputs[i]);
})();
</script>
</body>
</html>
