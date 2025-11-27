<?php 
require_once 'config.php'; 
require_login(); 
// only admin
if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){
	header('Location: index.php'); exit;
}
$conn = db_connect(); 
$upload_errors = [];
// detect if DB has satuan column so we can persist it safely
$hasSatuan = false;
$colCheck_init = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
if($colCheck_init && $colCheck_init->num_rows > 0) { $hasSatuan = true; }
// detect if places table has a 'created_by' column so we can track who added each place
$hasCreatedBy = false;
$colCheck_cb = $conn->query("SHOW COLUMNS FROM places LIKE 'created_by'");
if($colCheck_cb && $colCheck_cb->num_rows > 0) { $hasCreatedBy = true; }
if(!$hasCreatedBy){
	@mysqli_query($conn, "ALTER TABLE places ADD COLUMN created_by INT DEFAULT NULL");
	$colCheck_cb = $conn->query("SHOW COLUMNS FROM places LIKE 'created_by'");
	if($colCheck_cb && $colCheck_cb->num_rows > 0) { $hasCreatedBy = true; }
	// backfill existing rows to primary admin if possible
	if($hasCreatedBy){
		$rpri = $conn->query("SELECT id FROM users WHERE role='admin' AND is_primary=1 LIMIT 1");
		$primary_admin_id = 0;
		if($rpri && $rpri->num_rows){ $primary_admin_id = intval($rpri->fetch_assoc()['id']); }
		if($primary_admin_id){ @mysqli_query($conn, "UPDATE places SET created_by = " . intval($primary_admin_id) . " WHERE created_by IS NULL OR created_by = 0"); }
	}
}
// handle delete action (store deleted data in session and move images to trash for possible undo)
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])){
	if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
		$error = 'Token CSRF tidak valid.';
	} else {
		$delId = intval($_POST['delete_id']);
		// fetch place row
		$pq = $conn->prepare('SELECT * FROM places WHERE id = ? LIMIT 1');
		$pq->bind_param('i', $delId); $pq->execute(); $pr = $pq->get_result()->fetch_assoc(); $pq->close();
				if(!$pr){
			$error = 'Data tidak ditemukan.';
		} else {
					// permission: only primary admin or the user who created this place may delete
					$curId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;
					$tmpR = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
					$curIsPrimary = ($tmpR && $tmpR->num_rows) ? intval($tmpR->fetch_assoc()['is_primary']) : 0;
					$placeCreator = isset($pr['created_by']) ? intval($pr['created_by']) : 0;
					if(!$curIsPrimary && $placeCreator !== $curId){
						$error = 'Anda tidak punya izin untuk menghapus obyek yang dibuat admin lain.';
					} else {
			// fetch images
			$iq = $conn->prepare('SELECT filename FROM place_images WHERE place_id = ? ORDER BY id ASC');
			$iq->bind_param('i', $delId); $iq->execute(); $ires = $iq->get_result();
			$filenames = [];
			while($ir = $ires->fetch_assoc()) $filenames[] = $ir['filename'];
			$iq->close();

			// store deleted data in session for undo (ensure session started via config.php)
			$_SESSION['last_deleted_place'] = [
				'deleted_at' => time(),
				'place' => $pr,
				'images' => $filenames,
			];

			// move image files to trash folder instead of deleting permanently
			$storageDir = 'C:/xampp/uploads/foto obyek';
			$trashDir = $storageDir . DIRECTORY_SEPARATOR . 'trash';
			if(!is_dir($trashDir)) @mkdir($trashDir, 0755, true);
			foreach($filenames as $fn){
				$src = $storageDir . DIRECTORY_SEPARATOR . $fn;
				$dst = $trashDir . DIRECTORY_SEPARATOR . $fn;
				if(is_file($src)) {@rename($src, $dst);} // ignore failures
			}

						// delete images rows
						$dq = $conn->prepare('DELETE FROM place_images WHERE place_id = ?');
			$dq->bind_param('i', $delId); $dq->execute(); $dq->close();
			// delete place
			$dq2 = $conn->prepare('DELETE FROM places WHERE id = ?');
			$dq2->bind_param('i', $delId);
			if($dq2->execute()){
				$success = 'Data berhasil dihapus. <a href="undo_delete.php" class="btn">Undo</a>';
			} else {
				$error = 'Gagal menghapus: '.$dq2->error;
			}
			$dq2->close();
					}
				}
	}
}
if($_SERVER['REQUEST_METHOD'] === 'POST'){
	if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
		$error = 'Token CSRF tidak valid.';
	} else {
		$name = $_POST['name'];
		$category = $_POST['category'];
		$description = $_POST['description'];
		$location = $_POST['location'];
		$price = floatval($_POST['price']);
		$capacity = intval($_POST['capacity']);
		$satuan = isset($_POST['satuan']) ? trim($_POST['satuan']) : null;
				// If DB doesn't have satuan column yet, attempt to add it (safe for admin)
				if(!$hasSatuan){
					@mysqli_query($conn, "ALTER TABLE places ADD COLUMN satuan VARCHAR(64) DEFAULT NULL");
					$colCheck_init = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
					if($colCheck_init && $colCheck_init->num_rows > 0) { $hasSatuan = true; }
				}
				// include created_by if column present
				$created_by = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
				if($hasSatuan){
						if($hasCreatedBy){
							$stmt = $conn->prepare('INSERT INTO places (name, category, description, location, price, capacity, satuan, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
							$stmt->bind_param('ssssdisi', $name, $category, $description, $location, $price, $capacity, $satuan, $created_by);
						} else {
							$stmt = $conn->prepare('INSERT INTO places (name, category, description, location, price, capacity, satuan) VALUES (?, ?, ?, ?, ?, ?, ?)');
							$stmt->bind_param('ssssdis', $name, $category, $description, $location, $price, $capacity, $satuan);
						}
				} else {
						if($hasCreatedBy){
							$stmt = $conn->prepare('INSERT INTO places (name, category, description, location, price, capacity, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
							$stmt->bind_param('ssssdii', $name, $category, $description, $location, $price, $capacity, $created_by);
						} else {
							$stmt = $conn->prepare('INSERT INTO places (name, category, description, location, price, capacity) VALUES (?, ?, ?, ?, ?, ?)');
							$stmt->bind_param('ssssdi', $name, $category, $description, $location, $price, $capacity);
						}
				}
		if($stmt->execute()){
			$place_id = $stmt->insert_id;
			$success = 'Data obyek wisata berhasil disimpan.';
			// warn if user provided satuan but column is missing (ALTER may have failed)
			if((!$hasSatuan) && (!empty($satuan))){
				$error = 'Kolom "satuan" tidak tersedia di database; nilai "satuan" tidak tersimpan. Silakan jalankan SQL: ALTER TABLE places ADD COLUMN satuan VARCHAR(64) DEFAULT NULL;';
				@file_put_contents(__DIR__ . '/migration_debug.log', date('c') . " - add_place: failed to persist 'satuan' (column missing, ALTER may have failed). posted_satuan=" . json_encode($satuan) . "\n", FILE_APPEND);
			}
			// handle optional multiple image uploads
			if(isset($_FILES['images']) && !empty($_FILES['images']['name'][0])){
				$upload_errors = [];
				$files = $_FILES['images'];
				// prepare base filename from place name
				$baseName = preg_replace('/[^a-z0-9]+/i', '_', $name);
				$storageDir = 'C:/xampp/uploads/foto obyek';
				if(!is_dir($storageDir)) mkdir($storageDir, 0755, true);
				$counter = 1;
				for($i=0;$i<count($files['name']);$i++){
					if($files['error'][$i] !== UPLOAD_ERR_OK){
						$upload_errors[] = "Upload error for file {$files['name'][$i]}: code {$files['error'][$i]}";
						continue;
					}
					$origName = $files['name'][$i];
					$tmp = $files['tmp_name'][$i];
					$size = $files['size'][$i];
					$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
					$allowed = ['jpg','jpeg','png','webp'];
					if(!in_array($ext, $allowed)){
						$upload_errors[] = "Rejected extension for {$origName}: {$ext}";
						continue;
					}
					// mime check
					$finfo = finfo_open(FILEINFO_MIME_TYPE);
					$mime = finfo_file($finfo, $tmp);
					finfo_close($finfo);
					$allowed_mimes = ['image/jpeg','image/png','image/webp'];
					if(!in_array($mime, $allowed_mimes)){
						$upload_errors[] = "Rejected mime type for {$origName}: $mime";
						continue;
					}
					// limit size 5MB
					if($size > 5 * 1024 * 1024){
						$upload_errors[] = "File too large: {$origName} ({$size} bytes)";
						continue;
					}
					// construct filename based on place name and counter
					$idx = str_pad($counter, 2, '0', STR_PAD_LEFT);
					// if GD available we'll convert to JPG, otherwise keep original extension
					$use_gd = extension_loaded('gd');
					$finalExt = $use_gd ? 'jpg' : $ext;
					$safe = $baseName . '_' . $idx . '.' . $finalExt;
					$target = $storageDir . DIRECTORY_SEPARATOR . $safe;
					if($use_gd){
						// convert to JPG using GD to ensure JPG format
						$data = file_get_contents($tmp);
						$img = @imagecreatefromstring($data);
						if($img !== false){
							// attempt to write JPEG
							if(@imagejpeg($img, $target, 85)){
								imagedestroy($img);
								$insImg = $conn->prepare('INSERT INTO place_images (place_id, filename) VALUES (?, ?)');
								$insImg->bind_param('is', $place_id, $safe);
								$insImg->execute();
								$insImg->close();
								$counter++;
							} else {
								$upload_errors[] = "Failed to write JPG for {$origName} to {$target}.";
								imagedestroy($img);
							}
						} else {
							$upload_errors[] = "Failed to create image resource from {$origName}.";
						}
					} else {
						// fallback: move original uploaded file as-is
						if(@move_uploaded_file($tmp, $target)){
							$insImg = $conn->prepare('INSERT INTO place_images (place_id, filename) VALUES (?, ?)');
							$insImg->bind_param('is', $place_id, $safe);
							$insImg->execute();
							$insImg->close();
							$counter++;
						} else {
							$upload_errors[] = "Failed to move uploaded file for {$origName} to {$target}.";
						}
					}
					// log attempt
					@file_put_contents(__DIR__ . '/upload_debug.log', date('c') . " - add_place: processed {$origName}, target={$target}, errors=" . json_encode(end($upload_errors) ?: []) . "\n", FILE_APPEND);
				}
			}
		} else {
			$error = 'Gagal menyimpan data: ' . $stmt->error;
		}
		$stmt->close();
	}
}
?> 
<!doctype html> 
<html> 
<head> 
<meta charset="utf-8"> 
<title>Input Obyek Wisata - Pantai Istambul</title> 
<link rel="stylesheet" href="styles.css"> 
</head> 
<style>
/* Thumbnail scroller for listing */
.photo-scroller{display:flex;align-items:center;gap:8px}
.thumb-list{display:flex;gap:6px;overflow:hidden;width:160px}
.thumb-list img{width:56px;height:42px;object-fit:cover;border-radius:6px;flex:0 0 auto}
.thumb-btn{background:#fff;border:1px solid #e6e9ef;padding:4px 6px;border-radius:6px;cursor:pointer}
.thumb-count{font-size:0.85em;color:#334155;margin-left:6px}
</style>
</head> 
<body> 
	<div class="site-wrapper">
	<div class="container">
		<?php include __DIR__ . '/header.php'; ?>
		<div class="page-header">
			<h2>Input Obyek Wisata</h2>
		</div>
		<!-- Tombol 'Kembali' dihapus sesuai permintaan -->
<?php if(!empty($success)) echo '<p class="success">'.$success.'</p>'; ?> 
<?php if(!empty($error)) echo '<p class="error">'.$error.'</p>'; ?> 
<?php if(!empty($_SESSION['flash_error'])){ echo '<p class="error">'.htmlspecialchars($_SESSION['flash_error']).'</p>'; unset($_SESSION['flash_error']); } ?>
<?php if(!empty($_SESSION['flash_success'])){ echo '<p class="success">'.htmlspecialchars($_SESSION['flash_success']).'</p>'; unset($_SESSION['flash_success']); } ?>
<?php if(!empty($upload_errors) && is_array($upload_errors)): ?>
	<div class="error">
		<strong>Upload errors:</strong>
		<ul>
		<?php foreach($upload_errors as $ue): ?>
			<li><?php echo htmlspecialchars($ue); ?></li>
		<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>
<form method="post" action="" enctype="multipart/form-data"> 
	<?php echo csrf_field(); ?>
<label>Nama Obyek</label> 
<input type="text" name="name" required placeholder="Contoh : Banana Boat"> 
<label>Kategori</label> 
<input type="text" name="category" placeholder="Contoh : Wahana air"> 
<label>Lokasi</label> 
<input type="text" name="location" placeholder="Contoh : Area sebelah utara pintu masuk"> 
<label>Harga Tiket</label> 
<input type="number" name="price" step="0.01" placeholder="Contoh : 100000"> 
<label>Satuan (opsional)</label>
<input type="text" name="satuan" placeholder="Contoh : orang / paket" value="<?php echo isset($_POST['satuan']) ? htmlspecialchars($_POST['satuan']) : ''; ?>">
<?php if(!$hasSatuan): ?>
	<p class="muted">Kolom <code>satuan</code> belum tersedia di database. <a href="migrate_add_satuan_web.php">Klik untuk menambahkan kolom (admin)</a>.</p>
<?php endif; ?>
<label>Kapasitas (opsional)</label> 
<input type="number" name="capacity" placeholder="Contoh : 7"> 
<label>Deskripsi</label> 
<textarea name="description" placeholder="Contoh : Aktivitas mengendarai sepeda motor air di area yang sudah ditentukan, cocok bagi yang suka kecepatan."></textarea> 
	<label>Foto (opsional, bisa pilih lebih dari satu)</label>
	<input id="imagesInput" type="file" name="images[]" accept="image/*" multiple>
	<div id="imagePreviews" data-add-mode="sliding" data-add-max="5" style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap">
		<div class="previews-list" style="display:flex;gap:8px;flex-wrap:wrap"></div>
		<div class="add-buttons" style="display:flex;gap:8px;align-items:flex-start"></div>
	</div>
<button type="submit">Simpan</button> 
</form>

<hr style="margin:24px 0;border:none;border-top:1px solid #e6e9ef;">
<h3>Daftar Obyek Wisata</h3>
<?php
// detect if places table has a 'satuan' column so we can display it safely
$hasSatuan = false;
$colCheck = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
if($colCheck && $colCheck->num_rows > 0) { $hasSatuan = true; }
$selectCols = 'p.id, p.name, p.category, p.location, p.price, p.capacity, p.description, p.created_at' . ($hasSatuan ? ', p.satuan' : '');
$selectCols .= ($hasCreatedBy ? ', p.created_by' : '');
$selectCols .= ', (SELECT COUNT(*) FROM place_images pi WHERE pi.place_id = p.id) AS img_count';
$selectCols .= ', (SELECT pi.filename FROM place_images pi WHERE pi.place_id = p.id ORDER BY pi.id ASC LIMIT 1) AS first_image';
$list = $conn->query("SELECT $selectCols FROM places p ORDER BY p.id ASC");
if($list && $list->num_rows>0): ?>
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
				<th>Dibuat</th>
				<th class="actions">Aksi</th>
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
					<?php
					if(isset($r['img_count']) && intval($r['img_count']) > 0){
						$imgs = [];
						$iq = $conn->prepare('SELECT filename FROM place_images WHERE place_id = ? ORDER BY id ASC');
						$iq->bind_param('i', $r['id']);
						$iq->execute();
						$ires = $iq->get_result();
						while($irw = $ires->fetch_assoc()) $imgs[] = $irw['filename'];
						$iq->close();
						?>
						<button type="button" class="btn" data-place-id="<?php echo $r['id']; ?>" onclick="openPhotoViewer(this)">Lihat foto (<?php echo intval($r['img_count']); ?>)</button>
						<?php
					} else {
						echo '<span class="muted">-</span>';
					}
					?>
				</td>
				<td data-label="Dibuat"><?php echo $r['created_at']; ?></td>
				<td class="actions" data-label="Aksi">
					<?php
						$curId = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;
						$canOperatePlace = false;
						$tmpR = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
						$curIsPrimary = ($tmpR && $tmpR->num_rows) ? intval($tmpR->fetch_assoc()['is_primary']) : 0;
						$placeCreator = isset($r['created_by']) ? intval($r['created_by']) : 0;
						if($curIsPrimary) $canOperatePlace = true;
						else if($hasCreatedBy && $placeCreator === $curId) $canOperatePlace = true;
						if($canOperatePlace){
					?>
					<button type="button" class="btn-edit" data-id="<?php echo $r['id']; ?>" title="Edit" aria-label="Edit">✎</button>
					<form method="post" style="display:inline" data-name="<?php echo htmlspecialchars($r['name'], ENT_QUOTES); ?>" onsubmit="return confirmDelete(this);">
						<?php echo csrf_field(); ?>
						<input type="hidden" name="delete_id" value="<?php echo $r['id']; ?>">
						<button type="submit" title="Hapus" aria-label="Hapus" style="background:#a80000;color:#fff;border-radius:6px;padding:6px 8px;border:none;">🗑</button>
					</form>
					<?php } else { echo '<span class="muted">—</span>'; } ?>
				</td>
			</tr>
		<?php endwhile; ?>
		</tbody>
	</table>
<?php else: ?>
	<p class="muted">Belum ada obyek.</p>
<?php endif; ?>
</div>
</div>
</body>
</html>
<?php $conn->close(); ?>

<!-- Modal for inline edit -->
<div id="editModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999">
	<div style="width:90%;max-width:900px;background:#fff;border-radius:8px;padding:12px;position:relative;">
		<button id="closeModal" style="position:absolute;right:8px;top:8px;padding:6px 8px">Tutup</button>
		<iframe id="editFrame" src="" style="width:100%;height:640px;border:none;border-radius:6px"></iframe>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
		var modal = document.getElementById('editModal');
		var frame = document.getElementById('editFrame');
		// Try to attach directly to existing .btn-edit elements
		document.querySelectorAll('.btn-edit').forEach(function(b){
			b.addEventListener('click', function(){
				var id = this.getAttribute('data-id');
				frame.src = 'edit_place.php?id=' + encodeURIComponent(id);
				modal.style.display = 'flex';
			});
		});
		// Fallback: event delegation in case buttons are added dynamically or earlier attachment failed
		document.addEventListener('click', function(ev){
			var btn = ev.target.closest ? ev.target.closest('.btn-edit') : null;
			if(!btn) return;
			ev.preventDefault();
			var id = btn.getAttribute('data-id');
			if(!id) return;
			frame.src = 'edit_place.php?id=' + encodeURIComponent(id);
			if(modal) modal.style.display = 'flex';
		});
	document.getElementById('closeModal').addEventListener('click', function(){ modal.style.display='none'; frame.src=''; });
	// attach scroller controls
	document.querySelectorAll('.photo-scroller').forEach(function(sc){
		var prev = sc.querySelector('.thumb-prev');
		var next = sc.querySelector('.thumb-next');
		var list = sc.querySelector('.thumb-list');
		if(!list) return;
		prev && prev.addEventListener('click', function(){ list.scrollBy({left:-120,behavior:'smooth'}); });
		next && next.addEventListener('click', function(){ list.scrollBy({left:120,behavior:'smooth'}); });
		// allow dragging / swiping
		var isDown = false, startX, scrollLeft;
		list.addEventListener('pointerdown', function(e){ isDown=true; list.setPointerCapture(e.pointerId); startX = e.clientX; scrollLeft = list.scrollLeft; });
		list.addEventListener('pointermove', function(e){ if(!isDown) return; var x = e.clientX; var walk = (startX - x); list.scrollLeft = scrollLeft + walk; });
		list.addEventListener('pointerup', function(e){ isDown=false; try{ list.releasePointerCapture(e.pointerId); }catch(e){} });
		list.addEventListener('pointerleave', function(){ isDown=false; });
	});
});
// confirmation dialog for deleting a place (shows place name)
// Custom modal confirmation (replaces native confirm)
var _deleteFormPending = null;
function confirmDelete(form){
	_deleteFormPending = form;
	var name = form.getAttribute('data-name') || 'data ini';
	var modal = document.getElementById('deleteConfirmModal');
	if(!modal) return confirm('Apakah Anda benar ingin menghapus data ini "' + name + '" ?');
	modal.querySelector('.modal-title').textContent = 'Hapus Obyek: ' + name;
	modal.querySelector('.modal-body').textContent = 'Apakah Anda benar ingin menghapus data ini "' + name + '"? Tindakan ini akan memindahkan file gambar ke folder sementara dan dapat dipulihkan dengan Undo.';
	modal.style.display = 'flex';
	return false; // prevent form submit until user confirms in modal
}

function deleteConfirmCancel(){
	_deleteFormPending = null;
	var modal = document.getElementById('deleteConfirmModal'); if(modal) modal.style.display = 'none';
}

function deleteConfirmOk(){
	if(!_deleteFormPending) return deleteConfirmCancel();
	// submit the form
	_deleteFormPending.submit();
}
</script>
<!-- Delete confirmation modal -->
	// Placeholder for additional JS code
<!-- Placeholder for additional JS code -->
<div id="deleteConfirmModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:10002">
	<div style="width:92%;max-width:520px;background:#fff;border-radius:10px;padding:18px;box-shadow:0 12px 40px rgba(2,6,23,0.16)">
		<h3 class="modal-title" style="margin-top:0;margin-bottom:8px">Hapus Obyek</h3>
		<p class="modal-body" style="color:#334155;margin-bottom:16px">Konfirmasi penghapusan.</p>
		<div style="display:flex;gap:8px;justify-content:flex-end">
			<button onclick="deleteConfirmCancel()" style="padding:8px 12px;border-radius:8px;border:1px solid #e6e9ef;background:#fff">Batal</button>
			<button onclick="deleteConfirmOk()" style="padding:8px 12px;border-radius:8px;background:#a80000;color:#fff">OK, Hapus</button>
		</div>
	</div>
</div>
<script src="image_crop.js"></script>

<!-- Photo viewer modal -->
<div id="photoViewerModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.7);align-items:center;justify-content:center;z-index:2147483648">
	<div style="width:92%;max-width:900px;background:#fff;border-radius:8px;padding:12px;position:relative;display:flex;flex-direction:column;align-items:center;gap:8px">
		<div style="width:100%;display:flex;justify-content:flex-end"><button id="pvClose" style="padding:6px 10px;border-radius:8px">Kembali</button></div>
		<div style="width:100%;display:flex;align-items:center;gap:12px;justify-content:center">
			<button id="pvPrev" style="padding:8px 12px;border-radius:8px">&lt;</button>
			<div style="width:100%;max-width:760px;display:flex;align-items:center;justify-content:center">
				<img id="pvImage" src="" alt="" style="max-width:100%;max-height:70vh;object-fit:contain;border-radius:6px;display:block !important">
			</div>
			<button id="pvNext" style="padding:8px 12px;border-radius:8px">&gt;</button>
		</div>
		<div style="width:100%;display:flex;justify-content:center"><div id="pvCounter" style="color:#334155"></div></div>
	</div>
</div>

<script>
// Photo viewer logic for 'Lihat foto' buttons
var _pvImages = [];
var _pvIndex = 0;
function openPhotoViewer(btn){
	var placeId = btn.getAttribute('data-place-id');
	if(!placeId) return alert('ID objek tidak tersedia.');
	// fetch current images for this place to ensure we show latest after edits
	fetch('get_place_images.php?place_id=' + encodeURIComponent(placeId)).then(function(res){
		return res.json();
	}).then(function(arr){
		_pvImages = Array.isArray(arr) ? arr : [];
		if(!_pvImages || !_pvImages.length) return alert('Tidak ada foto.');
		_pvIndex = 0;
		var modal = document.getElementById('photoViewerModal');
		var imgEl = document.getElementById('pvImage');
		var counter = document.getElementById('pvCounter');
		imgEl.src = 'serve_image.php?file=' + encodeURIComponent(_pvImages[_pvIndex]);
		counter.textContent = (_pvIndex+1) + ' / ' + _pvImages.length;
		modal.style.display = 'flex';
	}).catch(function(err){
		console.error('fetch images failed', err);
		alert('Gagal mengambil daftar foto.');
	});
}
function pvShow(){
	var imgEl = document.getElementById('pvImage');
	var counter = document.getElementById('pvCounter');
	imgEl.src = 'serve_image.php?file=' + encodeURIComponent(_pvImages[_pvIndex]);
	counter.textContent = (_pvIndex+1) + ' / ' + _pvImages.length;
}
document.addEventListener('DOMContentLoaded', function(){
	var prev = document.getElementById('pvPrev');
	var next = document.getElementById('pvNext');
	var closeBtn = document.getElementById('pvClose');
	prev && prev.addEventListener('click', function(){ if(_pvImages.length===0) return; _pvIndex = (_pvIndex - 1 + _pvImages.length) % _pvImages.length; pvShow(); });
	next && next.addEventListener('click', function(){ if(_pvImages.length===0) return; _pvIndex = (_pvIndex + 1) % _pvImages.length; pvShow(); });
	closeBtn && closeBtn.addEventListener('click', function(){ document.getElementById('photoViewerModal').style.display = 'none'; document.getElementById('pvImage').src = ''; });
	// keyboard support
	document.addEventListener('keydown', function(e){ if(document.getElementById('photoViewerModal').style.display !== 'flex') return; if(e.key === 'ArrowLeft'){ prev && prev.click(); } else if(e.key === 'ArrowRight'){ next && next.click(); } else if(e.key === 'Escape'){ closeBtn && closeBtn.click(); } });
});
</script>
<script>
// Listen for cross-tab updates so 'Lihat foto' reflects recent edits
try{
	var bc = new BroadcastChannel('pi-updates');
	bc.addEventListener('message', function(ev){
		try{
			var data = ev.data || {};
			if(data && data.type === 'images-updated' && data.place_id){
				// refresh the button label (count) for the place
				var btn = document.querySelector('button.btn[data-place-id="' + data.place_id + '"]');
				if(btn){
					// fetch latest images and update button text
					fetch('get_place_images.php?place_id=' + encodeURIComponent(data.place_id)).then(function(res){ return res.json(); }).then(function(arr){
						var n = Array.isArray(arr) ? arr.length : 0;
						btn.textContent = 'Lihat foto (' + n + ')';
					}).catch(function(){ /* ignore */ });
				}
			}
		}catch(e){ }
	});
}catch(e){ /* ignore */ }
</script>