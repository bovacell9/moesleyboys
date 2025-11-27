<?php 
require_once 'config.php';
// destinations page is public; show additional controls if user is logged in
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'user';
$conn = db_connect();

// support simple search for users on this page
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$result_count = 0;
if($q !== ''){
  // case-insensitive search: use LOWER on columns and lowercased parameter
  $like = '%' . mb_strtolower($q, 'UTF-8') . '%';
  $stmt = $conn->prepare('SELECT * FROM places WHERE LOWER(name) LIKE ? OR LOWER(category) LIKE ? OR LOWER(location) LIKE ? OR LOWER(description) LIKE ? ORDER BY id ASC');
  $stmt->bind_param('ssss', $like, $like, $like, $like);
  $stmt->execute();
  $res = $stmt->get_result();
  $result_count = $res ? $res->num_rows : 0;
} else {
  $res = $conn->query('SELECT * FROM places ORDER BY id ASC');
  $result_count = $res ? $res->num_rows : 0;
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Destinasi - Pantai Istambul</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="site-wrapper">
  <div class="container">
  <?php include __DIR__ . '/header.php'; ?>
  <?php if($role === 'admin'): ?>
    <?php
      // ensure admin view shows same columns as add_place.php
      $hasSatuan = false;
      $colCheck = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
      if($colCheck && $colCheck->num_rows > 0) { $hasSatuan = true; }
      $selectCols = 'p.id, p.name, p.category, p.location, p.price, p.capacity, p.description, p.created_at' . ($hasSatuan ? ', p.satuan' : '');
      $selectCols .= ', (SELECT COUNT(*) FROM place_images pi WHERE pi.place_id = p.id) AS img_count';
      $selectCols .= ', (SELECT pi.filename FROM place_images pi WHERE pi.place_id = p.id ORDER BY pi.id ASC LIMIT 1) AS first_image';
      $list = $conn->query("SELECT $selectCols FROM places p ORDER BY p.id ASC");
    ?>
    <div class="page-header">
      <h2>Daftar Destinasi Wisata - Pantai Istambul</h2>
    </div>
    <!-- Tombol 'Kembali' dihapus dari daftar admin -->
    <?php if($list && $list->num_rows>0): ?>
    <table class="places-table">
      <thead>
        <tr>
          <th class="no">No.</th>
          <th>Nama</th>
          <th>Kategori</th>
          <th>Lokasi</th>
          <th class="price">Harga</th>
          <th class="satuan">Satuan</th>
          <th class="capacity">Kapasitas</th>
          <th>Deskripsi</th>
          <th>Foto</th>
        </tr>
      </thead>
      <tbody>
      <?php $no = 1; while($r = $list->fetch_assoc()): ?>
        <tr>
          <td class="no" data-label="No."><?php echo $no++; ?></td>
          <td data-label="Nama"><?php echo htmlspecialchars($r['name']); ?></td>
          <td data-label="Kategori"><?php echo htmlspecialchars($r['category']); ?></td>
          <td data-label="Lokasi"><?php echo htmlspecialchars($r['location']); ?></td>
          <td class="price" data-label="Harga">Rp <?php echo number_format($r['price'],0,',','.'); ?></td>
          <td class="satuan" data-label="Satuan"><?php echo ($hasSatuan && isset($r['satuan']) && $r['satuan']!=='') ? htmlspecialchars($r['satuan']) : '-'; ?></td>
          <td class="capacity" data-label="Kapasitas"><?php echo intval($r['capacity']); ?></td>
          <td data-label="Deskripsi"><?php
            $desc = isset($r['description']) ? trim($r['description']) : '';
            if($desc === ''){ echo '-'; } else {
              $short = mb_strlen($desc) > 120 ? mb_substr($desc, 0, 117) . '...' : $desc;
              echo htmlspecialchars($short);
            }
          ?></td>
          <td data-label="Foto">
            <?php if(isset($r['img_count']) && intval($r['img_count']) > 0): ?>
              <button type="button" class="btn" data-place-id="<?php echo $r['id']; ?>" onclick="openPhotoViewer(this)">Lihat foto (<?php echo intval($r['img_count']); ?>)</button>
            <?php else: ?>
              <span class="muted">-</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
    <?php else: ?>
      <p class="muted">Belum ada obyek.</p>
    <?php endif; ?>
  <?php else: ?>
    <?php if($q !== ''): ?>
      <p class="search-count">Menampilkan <?php echo intval($result_count); ?> hasil untuk "<?php echo htmlspecialchars($q); ?>"</p>
    <?php else: ?>
      <p class="search-count">Menampilkan semua destinasi (<?php echo intval($result_count); ?>)</p>
    <?php endif; ?>
    <div class="page-header">
      <h2>Pemesanan</h2>
    </div>
    <!-- Tombol 'Kembali' dihapus dari tampilan user -->
    <?php if($res && $res->num_rows > 0): ?>
      <form method="post" action="checkout.php">
        <div class="card-grid">
        <?php while($p = $res->fetch_assoc()): ?>
          <div class="card">
            <?php
              $imgRes = $conn->query('SELECT filename FROM place_images WHERE place_id = '.intval($p['id']).' ORDER BY id ASC LIMIT 1');
              $img = ($imgRes && $imgRes->num_rows>0) ? $imgRes->fetch_assoc()['filename'] : null;
            ?>
            <?php if($img): ?>
              <img src="serve_image.php?file=<?php echo urlencode($img); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" class="place-thumb">
            <?php endif; ?>
            <label style="display:block"><input type="checkbox" name="place_ids[]" value="<?php echo $p['id']; ?>"> <strong><?php echo htmlspecialchars($p['name']); ?></strong></label>
            <p><?php echo nl2br(htmlspecialchars($p['description'])); ?></p>
            <div class="meta">Harga : Rp <?php echo number_format($p['price'],0,',','.'); ?><?php echo (isset($p['satuan']) && $p['satuan']!=='') ? ' / ' . htmlspecialchars($p['satuan']) : ''; ?></div>
            <div class="meta location">Lokasi : <?php echo htmlspecialchars($p['location']); ?></div>
            <div style="margin-top:8px">Jumlah : <input type="number" name="qty[<?php echo $p['id']; ?>]" value="1" min="1" style="width:80px;padding:6px;border-radius:6px;border:1px solid #e6e9ef"></div>
          </div>
        <?php endwhile; ?>
        </div>
        <div style="margin-top:16px">
          <button type="submit">Lanjut ke Pembayaran</button>
        </div>
      </form>
    <?php else: ?>
      <p class="muted">Belum ada destinasi yang dipublikasikan.</p>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</div>
</body>
</html>
<?php $conn->close(); ?>