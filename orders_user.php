<?php
require_once 'config.php';
require_login();
$user_id = $_SESSION['user_id'];
$conn = db_connect();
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

$stmt = $conn->prepare('SELECT id, items, total, payment_method, proof_filename, status, created_at FROM orders WHERE user_id = ? ORDER BY id ASC');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$res = $stmt->get_result();
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Pesanan Saya - Pantai Istambul</title>
  <link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="site-wrapper"><div class="container">
  <div class="site-header"><div class="brand"><div class="logo">PI</div><div class="title">Pesanan Saya</div></div><nav><a href="index.php">Beranda</a></nav></div>
  <h2>Daftar Pesanan Saya</h2>
  <table>
    <thead><tr><th>No</th><th>Items</th><th>Total</th><th>Status</th><th>Tanggal</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php $no=1; while($r = $res->fetch_assoc()): ?>
      <tr>
        <td><?php echo $no++; ?></td>
        <td><?php $its = json_decode($r['items'], true); foreach($its as $it) echo htmlspecialchars($it['name']) . ' x' . intval($it['qty']) . '<br>'; ?></td>
        <td>Rp <?php echo number_format($r['total'],0,',','.'); ?></td>
        <td><?php echo htmlspecialchars($r['status']); ?></td>
        <td><?php echo $r['created_at']; ?></td>
        <td>
          <?php if($r['status'] === 'verified'): ?>
            <a href="receipt.php?id=<?php echo $r['id']; ?>">Cetak</a>
          <?php elseif($r['status'] === 'waiting_verification' && !empty($r['proof_filename'])): ?>
            <a href="download_proof.php?id=<?php echo $r['id']; ?>">Lihat Bukti</a> (Menunggu verifikasi)
          <?php else: ?>
            <a href="upload_proof.php?order=<?php echo $r['id']; ?>">Unggah Bukti</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endwhile; ?>
    </tbody>
  </table>
</div></div>
</body>
</html>