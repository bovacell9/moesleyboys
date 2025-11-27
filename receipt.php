<?php
require_once 'config.php';
require_login();

$conn = db_connect();
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$stmt = $conn->prepare('SELECT o.*, u.fullname FROM orders o LEFT JOIN users u ON o.user_id = u.id WHERE o.id = ? AND o.user_id = ? LIMIT 1');
$stmt->bind_param('ii', $id, $_SESSION['user_id']);
$stmt->execute();
$res = $stmt->get_result();
$order = $res->fetch_assoc();
$stmt->close();

if(!$order){
    echo 'Order tidak ditemukan atau bukan milik Anda.'; exit;
}

$items = json_decode($order['items'], true);

// If PDF requested and Dompdf available, render PDF
if(isset($_GET['pdf']) && $_GET['pdf'] == '1'){
    if(file_exists(__DIR__ . '/vendor/autoload.php')){
        require __DIR__ . '/vendor/autoload.php';
        if(class_exists(\Dompdf\Dompdf::class)){
            $html = '';
            ob_start();
            ?>
            <div class="receipt">
              <h2>Struk Pesanan - Pantai Istambul</h2>
              <p>No Order: <strong>#<?php echo $order['id']; ?></strong></p>
              <p>Nama: <?php echo htmlspecialchars($order['fullname']); ?></p>
              <p>Tanggal: <?php echo $order['created_at']; ?></p>
              <hr>
              <table>
                <thead><tr><th>Nama</th><th>Qty</th><th>Jumlah</th></tr></thead>
                <tbody>
                <?php foreach($items as $it): ?>
                  <tr>
                    <td><?php echo htmlspecialchars($it['name']); ?></td>
                    <td><?php echo intval($it['qty']); ?></td>
                    <td>Rp <?php echo number_format($it['line'],0,',','.'); ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              <hr>
              <p>Total: <strong>Rp <?php echo number_format($order['total'],0,',','.'); ?></strong></p>
              <p class="muted">Metode Pembayaran: <?php echo htmlspecialchars($order['payment_method']); ?></p>
              <p style="margin-top:18px"><strong>Selamat menikmati, tunjukkan struk ini pada petugas di lokasi destinasi.</strong></p>
            </div>
            <?php
            $html = ob_get_clean();
            $dompdf = new \Dompdf\Dompdf();
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $pdfOutput = $dompdf->output();
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="struk_order_'.$order['id'].'.pdf"');
            echo $pdfOutput;
            exit;
        }
    }
}

?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Struk Pesanan #<?php echo $order['id']; ?></title>
  <link rel="stylesheet" href="styles.css">
  <style>
    .receipt{ background:#fff; padding:20px; border-radius:8px; max-width:720px; margin:20px auto; }
    .receipt h2{ margin-top:0 }
  </style>
</head>
<body>
<div class="site-wrapper"><div class="container">
  <div class="receipt">
    <h2>Struk Pesanan - Pantai Istambul</h2>
    <p>No Order: <strong>#<?php echo $order['id']; ?></strong></p>
    <p>Nama: <?php echo htmlspecialchars($order['fullname']); ?></p>
    <p>Tanggal: <?php echo $order['created_at']; ?></p>
    <hr>
    <table>
      <thead><tr><th>Nama</th><th>Qty</th><th>Jumlah</th></tr></thead>
      <tbody>
      <?php foreach($items as $it): ?>
        <tr>
          <td><?php echo htmlspecialchars($it['name']); ?></td>
          <td><?php echo intval($it['qty']); ?></td>
          <td>Rp <?php echo number_format($it['line'],0,',','.'); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <hr>
    <p>Total: <strong>Rp <?php echo number_format($order['total'],0,',','.'); ?></strong></p>
    <p class="muted">Metode Pembayaran: <?php echo htmlspecialchars($order['payment_method']); ?></p>
    <p style="margin-top:18px"><strong>Selamat menikmati, tunjukkan struk ini pada petugas di lokasi destinasi.</strong></p>
    <div style="margin-top:18px">
      <button onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
  </div>
</div></div>
</body>
</html>
