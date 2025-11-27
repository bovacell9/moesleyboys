<?php
require_once 'config.php';
require_login();
// only admin
if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){
    header('Location: index.php'); exit;
}

$conn = db_connect();
// ensure orders table exists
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

// verify action
if(isset($_GET['verify'])){
    $oid = intval($_GET['verify']);
    $u = $conn->prepare('UPDATE orders SET status = "verified" WHERE id = ?');
    $u->bind_param('i',$oid);
    $u->execute();
    $u->close();
}

$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';
$page = isset($_GET['page']) ? max(1,intval($_GET['page'])) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = '';
if(in_array($statusFilter, ['pending','waiting_verification','verified'])){
  $where = "WHERE o.status = '" . $conn->real_escape_string($statusFilter) . "'";
}

$totalRes = $conn->query("SELECT COUNT(*) AS cnt FROM orders o $where");
$totalRow = $totalRes->fetch_assoc();
$totalCount = intval($totalRow['cnt']);
$totalPages = max(1, ceil($totalCount / $perPage));

$res = $conn->query("SELECT o.*, u.username, u.fullname FROM orders o LEFT JOIN users u ON o.user_id = u.id $where ORDER BY o.id ASC LIMIT $perPage OFFSET $offset");
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Admin - Laporan Pesanan</title>
  <link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="site-wrapper"><div class="container">
  <div class="site-header"><div class="brand"><div class="logo">PI</div><div class="title">Laporan Pesanan</div></div><nav><a href="index.php">Dashboard</a></nav></div>

  <h2>Daftar Pesanan</h2>
  <div style="margin-bottom:12px">
    <form method="get" action="orders_admin.php">
      <label>Status:</label>
      <select name="status" onchange="this.form.submit()">
        <option value="">Semua</option>
        <option value="pending" <?php if($statusFilter==='pending') echo 'selected'; ?>>Pending</option>
        <option value="waiting_verification" <?php if($statusFilter==='waiting_verification') echo 'selected'; ?>>Menunggu Verifikasi</option>
        <option value="verified" <?php if($statusFilter==='verified') echo 'selected'; ?>>Terverifikasi</option>
      </select>
    </form>
  </div>
  <table>
    <thead><tr><th>ID</th><th>User</th><th>Items</th><th>Total</th><th>Metode</th><th>Bukti</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php while($r = $res->fetch_assoc()): ?>
      <tr>
        <td><?php echo $r['id']; ?></td>
        <td><?php echo htmlspecialchars($r['fullname'] ?: $r['username']); ?></td>
        <td><?php $its = json_decode($r['items'], true); foreach($its as $it) echo htmlspecialchars($it['name']) . ' x' . intval($it['qty']) . '<br>'; ?></td>
        <td>Rp <?php echo number_format($r['total'],0,',','.'); ?></td>
        <td><?php echo htmlspecialchars($r['payment_method']); ?></td>
        <td><?php if(!empty($r['proof_filename']) && file_exists($r['proof_filename'])) echo '<a href="download_proof.php?id=' . $r['id'] . '">Lihat</a>'; else echo '-'; ?></td>
        <td><?php echo $r['status']; ?></td>
        <td><?php if($r['status'] !== 'verified'): ?><a href="?verify=<?php echo $r['id']; ?>">Verifikasi</a><?php else: ?>-<?php endif; ?></td>
      </tr>
    <?php endwhile; ?>
    </tbody>
  </table>
  <div style="margin-top:12px">
    <?php if($totalPages > 1): ?>
      <?php for($i=1;$i<=$totalPages;$i++): ?>
        <a href="orders_admin.php?status=<?php echo urlencode($statusFilter); ?>&page=<?php echo $i; ?>" style="margin-right:6px; <?php if($i== $page) echo 'font-weight:700;'; ?>"><?php echo $i; ?></a>
      <?php endfor; ?>
    <?php endif; ?>
  </div>

</div></div>
</body>
</html>
