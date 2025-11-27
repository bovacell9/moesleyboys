<?php 
require_once 'config.php'; 
require_login(); 
$conn = db_connect(); 
 
// Ambil daftar tempat 
$places_res = $conn->query('SELECT id, name, price FROM places ORDER BY name'); 
 
if($_SERVER['REQUEST_METHOD'] === 'POST'){
  if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
    $error = 'Token CSRF tidak valid.';
  } else {
  $place_id = intval($_POST['place_id']);
  $visitor_name = trim($_POST['visitor_name']);
  $visitor_phone = trim($_POST['visitor_phone']);
  $qty = intval($_POST['qty']);
 
    // ambil harga 
    $stmtp = $conn->prepare('SELECT price FROM places WHERE id = ?'); 
    $stmtp->bind_param('i', $place_id); 
    $stmtp->execute(); 
    $rp = $stmtp->get_result()->fetch_assoc(); 
    $price = $rp ? floatval($rp['price']) : 0; 
    $stmtp->close(); 
 
    $total = $price * max(1, $qty); 
    $entered_by = $_SESSION['user_id']; 
 
    $stmt = $conn->prepare('INSERT INTO transactions (place_id, visitor_name, visitor_phone, qty, total_price, 
entered_by) VALUES (?, ?, ?, ?, ?, ?)'); 
    $stmt->bind_param('issidi', $place_id, $visitor_name, $visitor_phone, $qty, $total, $entered_by); 
    if($stmt->execute()){ 
        $success = 'Transaksi berhasil dicatat. Total: Rp ' . number_format($total,2,',','.'); 
    } else { 
        $error = 'Gagal mencatat transaksi: ' . $stmt->error; 
    } 
    $stmt->close();
    }
  }
?> 
<!doctype html> 
<html> 
<head> 
<meta charset="utf-8"> 
<title>Transaksi Masuk - Pantai Istambul</title> 
<link rel="stylesheet" href="styles.css"> 
</head> 
<body> 
<div class="site-wrapper">
  <div class="container"> 
  <?php include __DIR__ . '/header.php'; ?>
  <div class="page-header">
    <h2>Transaksi Masuk Obyek Wisata</h2>
  </div>
  <!-- Tombol 'Kembali' dihapus sesuai permintaan admin -->
  <?php if(!empty($success)) echo '<p class="success">'.$success.'</p>'; ?> 
  <?php if(!empty($error)) echo '<p class="error">'.$error.'</p>'; ?> 
  <form method="post" action=""> 
    <?php echo csrf_field(); ?>
    <label>Pilih Obyek</label> 
    <select name="place_id" required> 
      <?php while($p = $places_res->fetch_assoc()): ?> 
        <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']) . ' - Rp ' . 
number_format($p['price'],2,',','.'); ?></option>
 <?php endwhile; ?> 
    </select> 
    <label>Nama Pengunjung</label> 
    <input type="text" name="visitor_name" required> 
    <label>Telepon (opsional)</label> 
    <input type="text" name="visitor_phone"> 
    <label>Jumlah (qty)</label> 
    <input type="number" name="qty" value="1" min="1"> 
    <button type="submit">Catat Transaksi</button> 
  </form> 
 
  <div class="report-section">
    <h3>Transaksi Terakhir</h3>
    <section class="user-section">
      <table>
        <thead>
          <tr><th>No.</th><th>Obyek</th><th>Pengunjung</th><th>Qty</th><th>Total (Rp)</th><th>Tgl</th><th>Petugas</th></tr>
        </thead>
        <tbody>
        <?php
        $q = $conn->query('SELECT t.id, p.name AS place, t.visitor_name, t.qty, t.total_price, t.entry_date, u.fullname FROM transactions t LEFT JOIN places p ON t.place_id = p.id LEFT JOIN users u ON t.entered_by = u.id ORDER BY t.entry_date DESC LIMIT 10');
        $txIndex = 0;
        while($r = $q->fetch_assoc()): $txIndex++;
        ?>
          <tr>
            <td><?php echo $txIndex; ?></td>
            <td><?php echo htmlspecialchars($r['place']); ?></td>
            <td><?php echo htmlspecialchars($r['visitor_name']); ?></td>
            <td><?php echo $r['qty']; ?></td>
            <td><?php echo number_format($r['total_price'],2,',','.'); ?></td>
            <td><?php echo $r['entry_date']; ?></td>
            <td><?php echo htmlspecialchars($r['fullname']); ?></td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </section>
  </div>
</div>
</div>
</body>
</html> 
<?php $conn->close(); ?>