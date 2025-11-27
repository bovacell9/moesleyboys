<?php

require_once 'config.php';
require_login();
if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){ header('Location: index.php'); exit; }
$conn = db_connect();
$upload_errors = [];

$id = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : false;
if($id === false || $id <= 0){ echo 'ID tidak valid.'; exit; }

// input sanitization function
function sanitize($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// handle update (only when not deleting a single image)
if($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_image_id'])){
  // Temporary debug: log incoming POST and FILES for troubleshooting image upload issues
  try{ @file_put_contents(__DIR__ . '/upload_debug.log', date('c') . ' - Incoming edit POST id=' . intval($id) . ' POST=' . json_encode(array_keys($_POST)) . ' FILES_keys=' . json_encode(array_keys($_FILES)) . "\n", FILE_APPEND); }catch(Exception $e){}
  if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){ $error = 'Token CSRF tidak valid.'; }
  else {
        $name = isset($_POST['name']) ? sanitize($_POST['name']) : '';
        $category = isset($_POST['category']) ? sanitize($_POST['category']) : '';
        $description = isset($_POST['description']) ? sanitize($_POST['description']) : '';
        $location = isset($_POST['location']) ? sanitize($_POST['location']) : '';
        // be tolerant with empty fields: convert to numeric defaults like add_place.php
        $price = isset($_POST['price']) ? floatval($_POST['price']) : 0.0;
        $capacity = isset($_POST['capacity']) ? intval($_POST['capacity']) : 0;
        $satuan = isset($_POST['satuan']) ? sanitize($_POST['satuan']) : '';

        // validate inputs
        if($name === ''){
          $error = 'Nama obyek tidak boleh kosong.';
        } elseif($price < 0){
          $error = 'Harga tidak valid.';
        } elseif($capacity < 0){
          $error = 'Kapasitas tidak valid.';
        } else {
          // permission check: only primary admin or creator may edit this place
          $curId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;
          $tmpR = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
          $curIsPrimary = ($tmpR && $tmpR->num_rows) ? intval($tmpR->fetch_assoc()['is_primary']) : 0;
          $checkPlace = $conn->prepare('SELECT IFNULL(created_by,0) AS created_by FROM places WHERE id = ? LIMIT 1');
          $checkPlace->bind_param('i', $id); $checkPlace->execute(); $prow = $checkPlace->get_result()->fetch_assoc(); $checkPlace->close();
          $placeCreator = $prow ? intval($prow['created_by']) : 0;
          if(!$curIsPrimary && $placeCreator !== $curId){
            $error = 'Anda tidak punya izin untuk mengedit obyek yang dibuat admin lain.';
          } else {
          // check if 'satuan' column exists before trying to update it; if missing, attempt to add it
          $hasSatuanLocal = false;
          $colChk = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
          if(!($colChk && $colChk->num_rows > 0)){
            // attempt to add column (safe administrative action)
            @mysqli_query($conn, "ALTER TABLE places ADD COLUMN satuan VARCHAR(64) DEFAULT NULL");
            $colChk = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
          }
          if($colChk && $colChk->num_rows > 0) $hasSatuanLocal = true;
          // log posted values for debugging
          @file_put_contents(__DIR__ . '/edit_debug.log', date('c') . ' - edit POST id=' . intval($id) . ' posted_satuan=' . json_encode($satuan) . ' posted_name=' . json_encode($name) . "\n", FILE_APPEND);

          if($hasSatuanLocal){
            $u = $conn->prepare('UPDATE places SET name=?, category=?, description=?, location=?, price=?, capacity=?, satuan=? WHERE id=?');
            $u->bind_param('ssssdisi', $name, $category, $description, $location, $price, $capacity, $satuan, $id);
          } else {
            $u = $conn->prepare('UPDATE places SET name=?, category=?, description=?, location=?, price=?, capacity=? WHERE id=?');
            $u->bind_param('ssssdii', $name, $category, $description, $location, $price, $capacity, $id);
          }
          if($u->execute()){
            // If the 'satuan' column exists, ensure it's set explicitly (covers cases where prepared stmt didn't include it)
            $colChkNow = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
            if($colChkNow && $colChkNow->num_rows > 0){
              try{
                $upS = $conn->prepare('UPDATE places SET satuan=? WHERE id=?');
                if($upS){
                  $upS->bind_param('si', $satuan, $id);
                  $upS->execute();
                  if($upS->error){ @file_put_contents(__DIR__ . '/edit_debug.log', date('c') . ' - set satuan failed id=' . intval($id) . ' err=' . json_encode($upS->error) . "\n", FILE_APPEND); }
                  $upS->close();
                }
              }catch(Exception $e){ @file_put_contents(__DIR__ . '/edit_debug.log', date('c') . ' - exception setting satuan id=' . intval($id) . ' msg=' . $e->getMessage() . "\n", FILE_APPEND); }
            }
            // mark update success; we'll handle file removals/uploads first, then redirect (PRG)
            $updateSucceeded = true;
            $u->close();
          } else {
            $err = $u->error;
            $u->close();
            $error = 'Gagal update: '.$err;
            @file_put_contents(__DIR__ . '/edit_debug.log', date('c') . ' - update failed id=' . intval($id) . ' error=' . json_encode($err) . "\n", FILE_APPEND);
          }

          // warn if user entered satuan but column is missing (ALTER may have failed)
          if(!$hasSatuanLocal && !empty($satuan)){
            $_SESSION['flash_error'] = 'Kolom "satuan" tidak tersedia di database; nilai "satuan" tidak tersimpan. Jalankan: ALTER TABLE places ADD COLUMN satuan VARCHAR(64) DEFAULT NULL';
            @file_put_contents(__DIR__ . '/migration_debug.log', date('c') . " - edit_place: failed to persist 'satuan' (column missing). posted_satuan=" . json_encode($satuan) . "\n", FILE_APPEND);
          }

          // process any existing images that were marked for removal/replacement (hidden inputs named removed_existing[])
          // Detailed debug dump of POST and FILES to help diagnose missing uploads
          try{ @file_put_contents(__DIR__ . '/upload_debug.log', date('c') . ' - pre-upload dump POST=' . var_export($_POST, true) . ' FILES=' . var_export($_FILES, true) . "\n", FILE_APPEND); }catch(Exception $e){}
          if(isset($_POST['removed_existing']) && is_array($_POST['removed_existing'])){
            foreach($_POST['removed_existing'] as $remId){
              $remId = intval($remId);
              if($remId <= 0) continue;
              $qf = $conn->prepare('SELECT filename FROM place_images WHERE id = ? AND place_id = ? LIMIT 1');
              $qf->bind_param('ii', $remId, $id); $qf->execute(); $rf = $qf->get_result()->fetch_assoc(); $qf->close();
              if($rf){
                $file = UPLOADS_IMAGE_DIR . DIRECTORY_SEPARATOR . $rf['filename'];
                if(is_file($file)) {@unlink($file);} // ignore failures
                $dq = $conn->prepare('DELETE FROM place_images WHERE id = ?'); $dq->bind_param('i', $remId); $dq->execute(); $dq->close();
                @file_put_contents(__DIR__ . '/edit_debug.log', date('c') . ' - removed existing image id=' . intval($remId) . ' for place=' . intval($id) . "\n", FILE_APPEND);
              }
            }
          }

          // handle additional images: convert to JPG, name using place name + sequence
          if(isset($_FILES['images'])){
            $files = $_FILES['images'];
            $upload_errors = [];
            // prepare base filename from place name
            $baseName = preg_replace('/[^a-z0-9]+/i', '_', $name);
            $storageDir = UPLOADS_IMAGE_DIR;
            if(!is_dir($storageDir)) {
              if(!mkdir($storageDir, 0755, true)){
                $upload_errors[] = "Gagal membuat direktori penyimpanan gambar.";
              }
            }
            // get current count to continue numbering
            $cntQ = $conn->prepare('SELECT COUNT(*) AS cnt FROM place_images WHERE place_id = ?');
            $cntQ->bind_param('i', $id); $cntQ->execute(); $cntR = $cntQ->get_result()->fetch_assoc(); $cntQ->close();
            $counter = intval($cntR['cnt']) + 1;

            for($i=0; $i<count($files['name']); $i++){
              if($files['error'][$i] !== UPLOAD_ERR_OK){
                $upload_errors[] = 'Upload error for file ' . $files['name'][$i] . ': code ' . $files['error'][$i];
                continue;
              }
              $origName = $files['name'][$i];
              $tmp = $files['tmp_name'][$i];
              $size = $files['size'][$i];
              $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
              $allowed = ['jpg','jpeg','png','webp'];
              if(!in_array($ext, $allowed)){
                $upload_errors[] = 'Rejected extension for ' . $origName . ': ' . $ext;
                continue;
              }
              $finfo = finfo_open(FILEINFO_MIME_TYPE);
              $mime = finfo_file($finfo, $tmp); finfo_close($finfo);
              $allowed_mimes = ['image/jpeg','image/png','image/webp'];
              if(!in_array($mime, $allowed_mimes)){
                $upload_errors[] = 'Rejected mime type for ' . $origName . ': ' . $mime;
                continue;
              }
              if($size > 5 * 1024 * 1024){
                $upload_errors[] = 'File too large: ' . $origName . ' (' . $size . ' bytes)';
                continue;
              }
              $idx = str_pad($counter, 2, '0', STR_PAD_LEFT);
              $use_gd = extension_loaded('gd');
              $finalExt = $use_gd ? 'jpg' : $ext;
              $safe = $baseName . '_' . $idx . '.' . $finalExt;
              $target = $storageDir . DIRECTORY_SEPARATOR . $safe;
              if($use_gd){
                $data = @file_get_contents($tmp);
                if($data === false){
                  $upload_errors[] = 'Gagal membaca file upload ' . $origName;
                  continue;
                }
                $img = imagecreatefromstring($data);
                if($img !== false){
                    if(imagejpeg($img, $target, 85)){
                    imagedestroy($img);
                    $insImg = $conn->prepare('INSERT INTO place_images (place_id, filename) VALUES (?, ?)');
                    $insImg->bind_param('is', $id, $safe); $insImg->execute(); $insImg->close();
                    $counter++;
                  } else {
                    $upload_errors[] = 'Gagal menyimpan JPG untuk ' . $origName . ' ke ' . $target . '.';
                    imagedestroy($img);
                  }
                } else {
                  $upload_errors[] = 'Gagal membuat resource gambar dari ' . $origName . '.';
                }
              } else {
                if(move_uploaded_file($tmp, $target)){
                  $insImg = $conn->prepare('INSERT INTO place_images (place_id, filename) VALUES (?, ?)');
                  $insImg->bind_param('is', $id, $safe); $insImg->execute(); $insImg->close();
                  $counter++;
                } else {
                  $upload_errors[] = 'Gagal memindahkan file upload ' . $origName . ' ke ' . $target . '.';
                }
              }
              @file_put_contents(__DIR__ . '/upload_debug.log', date('c') . ' - edit_place: processed ' . basename($origName) . ', target=' . basename($target) . ', last_error=' . json_encode(end($upload_errors) ?: '') . "\n", FILE_APPEND);
            }
          }
          // After processing removals and uploads, if update succeeded earlier perform redirect (PRG)
          if(!empty($updateSucceeded)){
            $_SESSION['flash_success'] = 'Data diperbarui.';
            // include updated flag so client can broadcast update to other tabs
            header('Location: edit_place.php?id=' . urlencode($id) . '&updated=1');
            exit;
          }
        }
      }
    }

    }

      // handle per-image delete
        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_image_id'])){
          if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){ $error = 'Token CSRF tidak valid.'; }
          else {
            $imgId = filter_var($_POST['delete_image_id'], FILTER_VALIDATE_INT);
            if($imgId === false){
              $error = 'ID gambar tidak valid.';
            } else {
              $q = $conn->prepare('SELECT filename FROM place_images WHERE id = ? AND place_id = ? LIMIT 1');
              $q->bind_param('ii', $imgId, $id);
              $q->execute(); $r = $q->get_result()->fetch_assoc(); $q->close();
              if($r){
                $file = UPLOADS_IMAGE_DIR . DIRECTORY_SEPARATOR . $r['filename'];
                if(is_file($file)){
                  if(!unlink($file)){
                    $error = "Gagal menghapus file gambar.";
                  }
                }
                $dq = $conn->prepare('DELETE FROM place_images WHERE id = ?');
                $dq->bind_param('i', $imgId); $dq->execute(); $dq->close();
                if(!isset($error)){
                  $success = 'Foto berhasil dihapus.';
                }
              } else {
                $error = 'File gambar tidak ditemukan.';
              }
            }
          }
        }

// load place
$stmt = $conn->prepare('SELECT * FROM places WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $id); $stmt->execute(); $res = $stmt->get_result(); $place = $res->fetch_assoc(); $stmt->close();
if(!$place){ echo 'Data tidak ditemukan.'; exit; }

// detect satuan column for rendering guidance
$colChkRender = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
$hasSatuanRender = ($colChkRender && $colChkRender->num_rows > 0);

$imgs = [];
$ir = $conn->prepare('SELECT id, filename FROM place_images WHERE place_id = ? ORDER BY id ASC');
$ir->bind_param('i', $id); $ir->execute(); $irs = $ir->get_result(); while($row = $irs->fetch_assoc()) $imgs[] = $row; $ir->close();
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Edit Obyek - Pantai Istambul</title>
<link rel="stylesheet" href="styles.css">
</head>
<body>
<div class="site-wrapper">
  <div class="container">
  <h2>Edit Obyek #<?php echo $place['id']; ?></h2>
  <div id="uploadDebugPanel" style="background:#111;color:#fff;padding:8px;border-radius:6px;margin-bottom:12px;max-height:140px;overflow:auto;font-size:12px;display:none"></div>
  <a href="add_place.php">&lt;&lt; Kembali</a>
  <?php if(!empty($error)) echo '<p class="error">'.htmlspecialchars($error).'</p>'; ?>
  <?php if(!empty($success)) echo '<p class="success">'.htmlspecialchars($success).'</p>'; ?>
  <?php if(!empty($_SESSION['flash_error'])){ echo '<p class="error">'.htmlspecialchars($_SESSION['flash_error']).'</p>'; unset($_SESSION['flash_error']); } ?>
  <?php if(!empty($_SESSION['flash_success'])){ echo '<p class="success">'.htmlspecialchars($_SESSION['flash_success']).'</p>'; unset($_SESSION['flash_success']); } ?>
  <?php if(!empty($upload_errors) && is_array($upload_errors)): ?>
    <div class="error"><strong>Upload errors:</strong><ul>
    <?php foreach($upload_errors as $ue): ?>
      <li><?php echo htmlspecialchars($ue); ?></li>
    <?php endforeach; ?>
    </ul></div>
  <?php endif; ?>
  <form method="post" action="" enctype="multipart/form-data">
    <?php echo csrf_field(); ?>
    <label>Nama Obyek</label>
    <input type="text" name="name" value="<?php echo htmlspecialchars($place['name']); ?>" required placeholder="Contoh : Banana Boat">
    <label>Kategori</label>
    <input type="text" name="category" value="<?php echo htmlspecialchars($place['category']); ?>" placeholder="Contoh : Wahana air">
    <label>Lokasi</label>
    <input type="text" name="location" value="<?php echo htmlspecialchars($place['location']); ?>" placeholder="Contoh : Area sebelah utara pintu masuk">
    <label>Harga</label>
    <input type="number" name="price" step="0.01" value="<?php echo htmlspecialchars($place['price']); ?>" placeholder="Contoh : 100000">
    <label>Satuan (opsional)</label>
    <input type="text" name="satuan" placeholder="Contoh : orang / paket" value="<?php echo isset($place['satuan']) ? htmlspecialchars($place['satuan']) : ''; ?>">
    <?php if(!$hasSatuanRender): ?>
      <p class="muted">Kolom <code>satuan</code> belum tersedia di database. <a href="migrate_add_satuan_web.php">Klik untuk menambahkan kolom (admin)</a>.</p>
    <?php endif; ?>
    <label>Kapasitas</label>
    <input type="number" name="capacity" value="<?php echo htmlspecialchars($place['capacity']); ?>">
    <label>Deskripsi</label>
    <textarea name="description"><?php echo htmlspecialchars($place['description']); ?></textarea>
    <label>Tambahkan Foto (opsional, multiple)</label>
    <input id="editImagesInput" type="file" name="images[]" accept="image/*" multiple>
    <button type="button" id="editAddPhotoBtn" style="margin-left:8px;padding:6px 10px;border-radius:6px;">Tambah Foto</button>
    <div id="imagePreviews" data-add-mode="sliding" data-add-max="5" style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap">
      <div class="previews-list" style="display:flex;gap:8px;flex-wrap:wrap">
        <?php foreach($imgs as $im): ?>
          <div class="preview-item" data-existing="1" data-image-id="<?php echo $im['id']; ?>" data-filename="<?php echo htmlspecialchars($im['filename'], ENT_QUOTES); ?>" style="width:130px;box-sizing:border-box;position:relative">
            <img src="serve_image.php?file=<?php echo urlencode($im['filename']); ?>" style="width:100%;height:100px;object-fit:cover;border-radius:8px;display:block">
            <button type="button" class="preview-remove" title="Hapus" style="position:absolute;left:8px;top:8px;width:28px;height:28px;border-radius:50%;border:none;background:rgba(0,0,0,0.6);color:#fff;display:flex;align-items:center;justify-content:center;z-index:25">✖</button>
            <button type="button" class="preview-view" style="display:block;margin-top:8px;width:100%;padding:8px;border-radius:8px;border:none;background:#fff;cursor:pointer">View / Crop</button>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="add-buttons" style="display:flex;gap:8px;align-items:flex-start"></div>
    </div>
    <div class="removed-existing-inputs" style="display:none"></div>
    <div style="margin-top:12px">
      <button type="submit">Simpan Perubahan</button>
    </div>
  </form>

  
</div>
</div>
</body>
</html>
<?php $conn->close(); ?>
<script src="scripts.js"></script>
<script src="image_crop.js"></script>
    <script>
document.addEventListener('DOMContentLoaded', function(){
  try{
    var addBtn = document.getElementById('editAddPhotoBtn');
    var fileInput = document.getElementById('editImagesInput');
    // Ensure the image add UI is initialized for this input/container even if auto-init didn't run
    if(typeof setupImageAdds === 'function'){
      try{ setupImageAdds('input#editImagesInput[name="images[]"]', '#imagePreviews'); }catch(e){ console.warn('setupImageAdds init error', e); }
    }
    // wire visible Add Photo button to act like the generated '+' so appendPending is set
    if(addBtn && fileInput){
      addBtn.addEventListener('click', function(){
        try{
          // prefer to trigger the internal add-button created by setupImageAdds so append behavior works
          var container = document.querySelector('#imagePreviews');
          var internal = container && container.querySelector('.add-button');
          if(internal){ internal.click(); return; }
        }catch(e){/* ignore and fallback */}
        // fallback: open file picker (may replace current selection)
        fileInput.click();
      });
    }
    // keep debug panel hidden by default
    try{ var panel = document.getElementById('uploadDebugPanel'); if(panel) panel.style.display = 'none'; }catch(e){}
  }catch(e){ console.error(e); }
});
</script>
<?php if(isset($_GET['updated']) && $_GET['updated'] == '1'): ?>
<script>
// broadcast that images for this place were updated so listing/other tabs can refresh
try{
  var bc = new BroadcastChannel('pi-updates');
  bc.postMessage({ type: 'images-updated', place_id: <?php echo intval($place['id']); ?> });
  bc.close();
}catch(e){ /* BroadcastChannel not supported, ignore */ }
</script>
<?php endif; ?>