<?php 
require_once 'config.php'; 
require_login(); 
$conn = db_connect(); 
 
// Attempt lightweight migration: add is_primary column to users if missing
// Ensure migration columns exist: is_primary and admin_index
$colCheckPrimary = $conn->query("SHOW COLUMNS FROM users LIKE 'is_primary'");
if($colCheckPrimary && $colCheckPrimary->num_rows === 0){
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN is_primary TINYINT(1) DEFAULT 0");
}
$colCheckIndex = $conn->query("SHOW COLUMNS FROM users LIKE 'admin_index'");
if($colCheckIndex && $colCheckIndex->num_rows === 0){
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN admin_index TINYINT(3) DEFAULT NULL");
}
// add encrypted password column if missing
$colCheckEnc = $conn->query("SHOW COLUMNS FROM users LIKE 'password_enc'");
if($colCheckEnc && $colCheckEnc->num_rows === 0){
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN password_enc TEXT DEFAULT NULL");
}
// add phone column if missing
$colCheckPhone = $conn->query("SHOW COLUMNS FROM users LIKE 'phone'");
if($colCheckPhone && $colCheckPhone->num_rows === 0){
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN phone VARCHAR(50) DEFAULT ''");
}
// add created_by column to track which admin created a regular user (NULL for system/registration)
$colCheckCreatedBy = $conn->query("SHOW COLUMNS FROM users LIKE 'created_by'");
if($colCheckCreatedBy && $colCheckCreatedBy->num_rows === 0){
  @mysqli_query($conn, "ALTER TABLE users ADD COLUMN created_by INT DEFAULT NULL");
}
// set primary on the oldest admin (lowest id) if none marked
$rpri = $conn->query("SELECT id FROM users WHERE role='admin' AND is_primary=1 LIMIT 1");
if(!($rpri && $rpri->num_rows)){
  $rmin = $conn->query("SELECT MIN(id) AS minid FROM users WHERE role='admin'");
  if($rmin && $rmin->num_rows){ $minid = intval($rmin->fetch_assoc()['minid']); if($minid>0) @mysqli_query($conn, "UPDATE users SET is_primary = 1 WHERE id = " . intval($minid)); }
}

// helper: reindex admin_index sequentially (primary=1, others 2..n by created_at asc)
function reindexAdmins($conn){
  // set all admin_index NULL first
  @mysqli_query($conn, "UPDATE users SET admin_index = NULL WHERE role='admin'");
  // fetch primary admin id
  $r = $conn->query("SELECT id FROM users WHERE role='admin' AND is_primary=1 LIMIT 1");
  $idx = 1;
  if($r && $r->num_rows){ $row = $r->fetch_assoc(); $pid = intval($row['id']); @mysqli_query($conn, "UPDATE users SET admin_index = 1 WHERE id = " . $pid); }
  // now assign 2..n to other admins preserving previous admin_index ordering (gaps will be compressed)
  // order by existing admin_index when present, otherwise by created_at
  $res = $conn->query("SELECT id FROM users WHERE role='admin' AND (is_primary IS NULL OR is_primary=0) ORDER BY COALESCE(admin_index,9999) ASC, created_at ASC, id ASC");
  if($res){ while($rw = $res->fetch_assoc()){ $idx++; $aid = intval($rw['id']); @mysqli_query($conn, "UPDATE users SET admin_index = " . intval($idx) . " WHERE id = " . $aid); } }
}
// ensure admin_index populated
reindexAdmins($conn);

// determine primary admin id (first admin by id) for migration/use
$rpa = $conn->query("SELECT id FROM users WHERE role='admin' AND is_primary=1 LIMIT 1");
$primary_admin_id = ($rpa && $rpa->num_rows) ? intval($rpa->fetch_assoc()['id']) : 0;
// backfill created_by for existing regular users if NULL (assign to primary admin where possible)
if($primary_admin_id){
  @mysqli_query($conn, "UPDATE users SET created_by = " . intval($primary_admin_id) . " WHERE role!='admin' AND (created_by IS NULL OR created_by = 0)");
}

// Handle add-admin and delete-admin actions (admin-only)
if($_SERVER['REQUEST_METHOD'] === 'POST'){
  if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
    $error = 'Token CSRF tidak valid.';
  } else {
    // only allow admins to manage admins
    if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){
      $error = 'Hanya admin yang dapat melakukan aksi ini.';
    } else {
      // add new admin
      if(isset($_POST['action']) && $_POST['action'] === 'add_admin'){
        $uname = trim($_POST['username'] ?? '');
        $fullname = trim($_POST['fullname'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $pw = $_POST['password'] ?? '';
        if($uname === '' || $pw === '' || $fullname === ''){
          $error = 'Isi semua field username, nama, dan password.';
        } else {
          // limit admin count to 5
          $admCountR = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'");
          $admCount = $admCountR ? intval($admCountR->fetch_assoc()['c']) : 0;
          if($admCount >= 5){
            $error = 'Batas admin tercapai (maks 5). Hapus admin lain sebelum menambah.';
          } else {
            // ensure username unique
            $st = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $st->bind_param('s', $uname); $st->execute(); $resu = $st->get_result(); $st->close();
            if($resu && $resu->num_rows>0){
              $error = 'Username sudah dipakai.';
            } else {
              $hash = password_hash($pw, PASSWORD_DEFAULT);
              // encrypted copy for admin display
              $enc = null;
              if(function_exists('encrypt_for_display')){ try{ $enc = encrypt_for_display($pw); }catch(
                Exception $e){ $enc = null; } }
              // insert without admin_index; reindex will assign the proper sequential numbers (primary=1, others 2..n)
              $ins = $conn->prepare('INSERT INTO users (username, password, password_enc, fullname, phone, role, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
              $role = 'admin';
              // bind six strings
              $ins->bind_param('ssssss', $uname, $hash, $enc, $fullname, $phone, $role);
              if($ins->execute()){
                // after insert, ensure sequential admin_index assignment and enforce max 5
                reindexAdmins($conn);
                // recount admins to enforce max limit just in case
                $admCountR2 = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'");
                $admCount2 = $admCountR2 ? intval($admCountR2->fetch_assoc()['c']) : 0;
                if($admCount2 > 5){
                  // undo insert if it would exceed limit
                  $lastId = intval($conn->insert_id);
                  $dq = $conn->prepare('DELETE FROM users WHERE id = ?'); $dq->bind_param('i', $lastId); $dq->execute(); $dq->close();
                  $error = 'Batas admin tercapai (maks 5).';
                } else {
                  $success = 'Admin baru berhasil ditambahkan.';
                }
              } else {
                $error = 'Gagal menambah admin: ' . $ins->error;
              }
              $ins->close();
            }
          }
        }
      }

      // add new regular user (admin-only)
      if(isset($_POST['action']) && $_POST['action'] === 'add_user'){
        $uname = trim($_POST['username'] ?? '');
        $fullname = trim($_POST['fullname'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $pw = $_POST['password'] ?? '';
        if($uname === '' || $pw === '' || $fullname === ''){
          $error = 'Isi semua field username, nama, dan password untuk user.';
        } else {
          $st = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
          $st->bind_param('s', $uname); $st->execute(); $resu = $st->get_result(); $st->close();
          if($resu && $resu->num_rows>0){
            $error = 'Username sudah dipakai.';
          } else {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $enc = null; if(function_exists('encrypt_for_display')){ try{ $enc = encrypt_for_display($pw); }catch(Exception $e){ $enc = null; } }
            // store which admin created this user
            $created_by = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
            $ins = $conn->prepare('INSERT INTO users (username, password, password_enc, fullname, phone, role, created_at, created_by) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?)');
            $role = 'user';
            $ins->bind_param('ssssssi', $uname, $hash, $enc, $fullname, $phone, $role, $created_by);
            if($ins->execute()){
              $success = 'User baru berhasil ditambahkan.';
            } else { $error = 'Gagal menambah user: ' . $ins->error; }
            $ins->close();
          }
        }
      }

      // Note: removed set_password handler to enforce display-only reveal behaviour

      // edit regular user (admin-only)
      if(isset($_POST['action']) && $_POST['action'] === 'edit_user'){
        $editId = intval($_POST['edit_id'] ?? 0);
        $newUser = trim($_POST['username'] ?? '');
        $newName = trim($_POST['fullname'] ?? '');
        $newPass = $_POST['password'] ?? '';
        if($editId <= 0){ $error = 'ID user tidak valid.'; }
        else {
          // ensure target is not admin and fetch created_by
          $check = $conn->query('SELECT role, IFNULL(created_by,0) AS created_by FROM users WHERE id = '.intval($editId).' LIMIT 1');
          $rrow = ($check && $check->num_rows) ? $check->fetch_assoc() : null;
          $rrole = $rrow ? $rrow['role'] : '';
          $target_created_by = $rrow ? intval($rrow['created_by']) : 0;
          // determine current user's primary status
          $curId = intval($_SESSION['user_id']);
          $curR = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
          $curIsPrimary = ($curR && $curR->num_rows) ? intval($curR->fetch_assoc()['is_primary']) : 0;
          if($rrole === 'admin'){ $error = 'Tidak dapat mengedit akun admin di sini.'; }
          else {
            // permission: primary can edit any user; non-primary admin may edit only users they created
            if(!$curIsPrimary){
              if(!(isset($_SESSION['role']) && $_SESSION['role'] === 'admin')){ $error = 'Hanya admin yang dapat mengedit user.'; }
              else if($target_created_by !== $curId){ $error = 'Anda tidak punya izin untuk mengedit user yang dibuat admin lain.'; }
            }
            if(empty($error)){
              // ensure username uniqueness if changed
              $st2 = $conn->prepare('SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1');
              $st2->bind_param('si', $newUser, $editId); $st2->execute(); $rdup = $st2->get_result(); $st2->close();
              if($rdup && $rdup->num_rows>0){ $error = 'Username sudah dipakai oleh akun lain.'; }
              else {
                $newPhone = trim($_POST['phone'] ?? '');
                if($newPass !== ''){
                  $h = password_hash($newPass, PASSWORD_DEFAULT);
                  $enc2 = null; if(function_exists('encrypt_for_display')){ try{ $enc2 = encrypt_for_display($newPass); }catch(Exception $e){ $enc2 = null; } }
                  $up = $conn->prepare('UPDATE users SET username = ?, fullname = ?, phone = ?, password = ?, password_enc = ? WHERE id = ?');
                  $up->bind_param('sssssi', $newUser, $newName, $newPhone, $h, $enc2, $editId);
                } else {
                  $up = $conn->prepare('UPDATE users SET username = ?, fullname = ?, phone = ? WHERE id = ?');
                  $up->bind_param('sssi', $newUser, $newName, $newPhone, $editId);
                }
                if($up->execute()){ $success = 'User berhasil diperbarui.'; } else { $error = 'Gagal memperbarui user: ' . $up->error; }
                $up->close();
              }
            }
          }
        }
      }

      // delete regular user
      if(isset($_POST['delete_user_id'])){
        $delId = intval($_POST['delete_user_id']);
        // prevent deleting admins via this action
        $chk = $conn->query('SELECT role, IFNULL(created_by,0) AS created_by FROM users WHERE id = '.intval($delId).' LIMIT 1');
        $rrow = ($chk && $chk->num_rows) ? $chk->fetch_assoc() : null;
        $rrole = $rrow ? $rrow['role'] : '';
        $target_created_by = $rrow ? intval($rrow['created_by']) : 0;
        // determine current user's primary status
        $curId = intval($_SESSION['user_id']);
        $curR = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
        $curIsPrimary = ($curR && $curR->num_rows) ? intval($curR->fetch_assoc()['is_primary']) : 0;
        if($rrole === 'admin'){
          $error = 'Tidak dapat menghapus akun admin di sini.';
        } else {
          // non-primary admins may only delete users they created
          if(!$curIsPrimary){
            if(!(isset($_SESSION['role']) && $_SESSION['role'] === 'admin')){ $error = 'Hanya admin yang dapat menghapus user.'; }
            else if($target_created_by !== $curId){ $error = 'Anda tidak punya izin untuk menghapus user yang dibuat admin lain.'; }
          }
          if(empty($error)){
            $dq = $conn->prepare('DELETE FROM users WHERE id = ? AND role != "admin"');
            $dq->bind_param('i', $delId);
            if($dq->execute()){
              $success = 'User berhasil dihapus.';
            } else { $error = 'Gagal menghapus user: ' . $dq->error; }
            $dq->close();
          }
        }
      }

      // edit admin
      if(isset($_POST['action']) && $_POST['action'] === 'edit_admin'){
        $editId = intval($_POST['edit_id'] ?? 0);
        $newUser = trim($_POST['username'] ?? '');
        $newName = trim($_POST['fullname'] ?? '');
        $newPass = $_POST['password'] ?? '';
        if($editId <= 0){ $error = 'ID admin tidak valid.'; }
        else {
          // permissions: only primary can edit others; non-primary can only edit self
          $curId = intval($_SESSION['user_id']);
          // get current user is_primary
          $curR = $conn->query('SELECT is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
          $curIsPrimary = ($curR && $curR->num_rows) ? intval($curR->fetch_assoc()['is_primary']) : 0;
          if($curId !== $editId && !$curIsPrimary){ $error = 'Anda tidak punya izin untuk mengedit admin lain.'; }
          else {
            // ensure username uniqueness if changed
            $st2 = $conn->prepare('SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1');
            $st2->bind_param('si', $newUser, $editId); $st2->execute(); $rdup = $st2->get_result(); $st2->close();
            if($rdup && $rdup->num_rows>0){ $error = 'Username sudah dipakai oleh akun lain.'; }
            else {
              // update fields
                $newPhone = trim($_POST['phone'] ?? '');
                if($newPass !== ''){
                    $h = password_hash($newPass, PASSWORD_DEFAULT);
                    $enc2 = null; if(function_exists('encrypt_for_display')){ try{ $enc2 = encrypt_for_display($newPass); }catch(Exception $e){ $enc2 = null; } }
                    $up = $conn->prepare('UPDATE users SET username = ?, fullname = ?, phone = ?, password = ?, password_enc = ? WHERE id = ?');
                    $up->bind_param('sssssi', $newUser, $newName, $newPhone, $h, $enc2, $editId);
                  } else {
                    $up = $conn->prepare('UPDATE users SET username = ?, fullname = ?, phone = ? WHERE id = ?');
                    $up->bind_param('sssi', $newUser, $newName, $newPhone, $editId);
                  }
              if($up->execute()){
                $success = 'Admin berhasil diperbarui.';
              } else { $error = 'Gagal memperbarui admin: ' . $up->error; }
              $up->close();
            }
          }
        }
      }

      // delete admin (only if not the primary admin)
      if(isset($_POST['delete_admin_id'])){
        $delId = intval($_POST['delete_admin_id']);
        // find primary admin by is_primary flag
        $r = $conn->query("SELECT id FROM users WHERE role='admin' AND is_primary=1 LIMIT 1");
        $primaryId = $r && $r->num_rows ? intval($r->fetch_assoc()['id']) : 0;
        if($delId === $primaryId){
          $error = 'Admin utama tidak dapat dihapus.';
        } else {
          // fetch admin row for undo (include admin_index and is_primary)
          $sq = $conn->prepare('SELECT id, username, fullname, role, created_at, IFNULL(is_primary,0) AS is_primary, IFNULL(admin_index,0) AS admin_index, IFNULL(phone,"") AS phone FROM users WHERE id = ? LIMIT 1');
          $sq->bind_param('i', $delId); $sq->execute(); $row = $sq->get_result()->fetch_assoc(); $sq->close();
          if(!$row){
            $error = 'Admin tidak ditemukan.';
          } else {
            // store in session for undo
            $_SESSION['last_deleted_admin'] = ['deleted_at' => time(), 'admin' => $row];
            $dq = $conn->prepare('DELETE FROM users WHERE id = ? AND role = "admin"');
            $dq->bind_param('i', $delId);
              if($dq->execute()){
              // reindex remaining admins
              reindexAdmins($conn);
              $success = 'Admin berhasil dihapus.';
            } else {
              $error = 'Gagal menghapus admin: ' . $dq->error;
            }
            $dq->close();
          }
        }
      }
    }
  }
}

$users = $conn->query('SELECT id, username, fullname, role, created_at, IFNULL(is_primary,0) AS is_primary FROM users ORDER BY created_at DESC'); 
$hasSatuan = false;
$colCheck = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
if($colCheck && $colCheck->num_rows > 0) { $hasSatuan = true; }
$selectCols = 'p.id, p.name, p.category, p.location, p.price, p.capacity, p.created_at, p.description' . ($hasSatuan ? ', p.satuan' : '');
$selectCols .= ', (SELECT COUNT(*) FROM place_images pi WHERE pi.place_id = p.id) AS img_count';
$selectCols .= ', (SELECT pi.filename FROM place_images pi WHERE pi.place_id = p.id ORDER BY pi.id ASC LIMIT 1) AS first_image';
$places = $conn->query("SELECT $selectCols FROM places p ORDER BY p.id ASC"); 
$transactions = $conn->query('SELECT t.id, p.name AS place, t.visitor_name, t.visitor_phone, t.qty, t.total_price, t.entry_date, u.fullname FROM transactions t LEFT JOIN places p ON t.place_id = p.id LEFT JOIN users u ON t.entered_by = u.id ORDER BY t.entry_date DESC'); 
?> 
<!doctype html> 
<html> 
<head> 
<meta charset="utf-8">
<title>Laporan - Pantai Istambul</title> 
<link rel="stylesheet" href="styles.css"> 
</head> 
<body> 
<div class="site-wrapper">
  <div class="container"> 
  <?php include __DIR__ . '/header.php'; ?>
  <div class="report-section">
    <h3>1. Laporan Pengguna</h3>

    <?php if(!empty($success)) echo '<p class="success">'.htmlspecialchars($success).'</p>'; ?>
    <?php if(!empty($error)) echo '<p class="error">'.htmlspecialchars($error).'</p>'; ?>

    <?php
      // separate admin users and regular users
      $admins = $conn->query("SELECT id, username, fullname, created_at, IFNULL(admin_index,id) AS admin_index, IFNULL(phone,'') AS phone FROM users WHERE role='admin' ORDER BY admin_index ASC, id ASC");
      // order regular users by creation time ascending so numbering is stable 1..n
      // include created_by so we can enforce which admin created the user
      $regulars = $conn->query("SELECT id, username, fullname, created_at, IFNULL(phone,'') AS phone, IFNULL(created_by,0) AS created_by FROM users WHERE role!='admin' ORDER BY created_at ASC");
      // determine primary admin id (first admin by id)
      $primary_admin_id = 0;
      if($admins && $admins->num_rows){ $tmp = $conn->query("SELECT MIN(id) AS minid FROM users WHERE role='admin'"); if($tmp && $tmp->num_rows){ $primary_admin_id = intval($tmp->fetch_assoc()['minid']); } }
    ?>

    <section class="admin-section">
      <h4>Pengguna Admin</h4>
      <div style="margin-bottom:8px">
        <button id="showAddAdmin" type="button" class="btn">Tambahkan Admin</button>
      </div>

      <!-- Add Admin Modal -->
      <div id="addAdminModal" class="modal" aria-hidden="true" role="dialog" aria-labelledby="addAdminTitle">
        <div class="modal-content">
          <button class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
          <h4 id="addAdminTitle">Tambahkan Admin</h4>
          <form id="addAdminFormModal" method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="add_admin">
            <label>Username</label>
            <input type="text" name="username" required>
            <label>Nama Pemegang</label>
            <input type="text" name="fullname" required>
            <label>No. Telepon/Hp</label>
            <input type="text" name="phone" placeholder="0812xxxx" />
            <label>Password</label>
            <div style="display:flex;align-items:center;gap:8px;">
              <input id="adminPassword" type="password" name="password" required style="flex:1;">
              <button type="button" class="btn icon-btn toggle-pass" id="add_admin_toggle_pass" title="Tampilkan/Sembunyikan password" aria-pressed="false" aria-label="Tampilkan password">👁️</button>
            </div>
            <div class="muted" style="font-size:12px;margin-top:6px">Password minimal 8 karakter.</div>
            <div style="margin-top:8px"><button type="submit" class="btn">Tambah</button></div>
          </form>
        </div>
      </div>

        <!-- Edit Admin Modal -->
        <div id="editAdminModal" class="modal" aria-hidden="true" role="dialog" aria-labelledby="editAdminTitle">
          <div class="modal-content">
            <button class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
            <h4 id="editAdminTitle">Edit Admin</h4>
            <form id="editAdminForm" method="post">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="edit_admin">
              <input type="hidden" name="edit_id" id="edit_id">
              <label>Username</label>
              <input type="text" name="username" id="edit_username" required>
              <label>Nama Pemegang</label>
              <input type="text" name="fullname" id="edit_fullname" required>
              <label>No. Telepon/Hp</label>
              <input type="text" name="phone" id="edit_phone" placeholder="0812xxxx" />
              <label>Password (kosongkan jika tidak ingin mengubah)</label>
              <div style="display:flex;align-items:center;gap:8px;">
                <input type="password" name="password" id="edit_password" style="flex:1;">
                <button type="button" class="btn icon-btn toggle-pass" id="edit_admin_toggle_pass" title="Tampilkan/Sembunyikan password" aria-pressed="false" aria-label="Tampilkan password">👁️</button>
              </div>
              <div id="edit_pass_notice" class="muted" aria-live="polite" style="font-size:12px;margin-top:6px"></div>
              <div style="margin-top:10px"><button type="submit" class="btn">Simpan Perubahan</button></div>
            </form>
          </div>
        </div>

      <?php if($admins && $admins->num_rows>0): ?>
        <table>
          <thead><tr><th>No.</th><th>Username</th><th>Nama</th><th>No. Telepon/Hp</th><th>Password</th><th>Dibuat</th><th>Operasi</th></tr></thead>
          <tbody>
            <?php while($a = $admins->fetch_assoc()): ?>
              <tr>
                <td><?php echo intval($a['admin_index'] ?? $a['id']); ?></td>
                <td><?php echo htmlspecialchars($a['username']); ?></td>
                <td><?php echo htmlspecialchars($a['fullname']); ?></td>
                <td><?php echo htmlspecialchars($a['phone'] ?? ''); ?></td>
                <td>
                  <?php
                    $curId = intval($_SESSION['user_id']);
                    // decrypt password_enc if current user may view it
                    $canViewAdminPass = false;
                    $tmp2 = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
                    $curIsPrimary = ($tmp2 && $tmp2->num_rows) ? intval($tmp2->fetch_assoc()['is_primary']) : 0;
                    if($curIsPrimary){ $canViewAdminPass = true; }
                    if(intval($a['id']) === $curId) $canViewAdminPass = true;
                    $displayVal = '• • • • •';
                    $isShown = 0;
                    $hasEnc = 0;
                    if(!empty($a['password_enc'])){
                      $hasEnc = 1;
                      $try = decrypt_for_display($a['password_enc']);
                      if($try !== null && $canViewAdminPass){ $displayVal = $try; $isShown = 1; }
                    }
                    echo '<span class="pass-value" data-hidden="'.($isShown ? '0' : '1').'" data-has-enc="'.($hasEnc?'1':'0').'">'.htmlspecialchars($displayVal).'</span>';
                  ?>
                  <button type="button" class="reveal-pass" data-user-id="<?php echo intval($a['id']); ?>" data-role="admin" data-csrf="<?php echo htmlspecialchars(csrf_token()); ?>" title="Tampilkan/Sembunyikan password">👁️</button>
                </td>
                <td><?php echo $a['created_at']; ?></td>
                <td>
                  <?php
                    $curId = intval($_SESSION['user_id']);
                    $curIsPrimary = 0; $tmp = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1'); if($tmp && $tmp->num_rows) $curIsPrimary = intval($tmp->fetch_assoc()['is_primary']);
                  ?>
                  <?php
                    // If this row is the primary admin and current user is NOT primary,
                    // show a label and do not render operation buttons for them.
                    if(intval($a['id']) === $primary_admin_id && !$curIsPrimary){
                      echo '<span class="muted">Admin Utama</span>';
                    } else {
                      // determine current user's primary status
                      if($curIsPrimary){
                        // primary may edit anyone; but do not allow deleting the primary admin
                        ?>
                        <button type="button" class="btn" onclick="showEditAdmin(<?php echo $a['id']; ?>,'<?php echo htmlspecialchars(addslashes($a['username'])); ?>','<?php echo htmlspecialchars(addslashes($a['fullname'])); ?>','<?php echo htmlspecialchars(addslashes($a['phone'] ?? '')); ?>')">Edit</button>
                        <?php if(intval($a['id']) !== $primary_admin_id): ?>
                          <form method="post" style="display:inline" onsubmit="return confirm('Hapus admin ini?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="delete_admin_id" value="<?php echo $a['id']; ?>">
                            <button type="submit" class="btn" style="background:#a80000;color:#fff;border-radius:6px;padding:6px 8px;border:none;">Hapus</button>
                          </form>
                        <?php endif; ?>
                      <?php
                      } else {
                        // non-primary: may only edit their own account (cannot edit other admins)
                        if(intval($a['id']) === $curId){
                          ?>
                          <button type="button" class="btn" onclick="showEditAdmin(<?php echo $a['id']; ?>,'<?php echo htmlspecialchars(addslashes($a['username'])); ?>','<?php echo htmlspecialchars(addslashes($a['fullname'])); ?>','<?php echo htmlspecialchars(addslashes($a['phone'] ?? '')); ?>')">Edit</button>
                          <?php
                        } else {
                          echo '<span class="muted">—</span>';
                        }
                      }
                    }
                  ?>
                </td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="muted">Belum ada admin terdaftar.</p>
      <?php endif; ?>
    </section>

    <section class="user-section" style="margin-top:18px">
      <h4>User</h4>
      <?php
        $isAdminUser = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
      ?>
      <?php if($isAdminUser): ?>
        <div style="margin-bottom:8px"><button id="showAddUser" type="button" class="btn">Tambahkan User</button></div>
      <?php endif; ?>

      <!-- Add User Modal -->
      <div id="addUserModal" class="modal" aria-hidden="true" role="dialog" aria-labelledby="addUserTitle">
        <div class="modal-content">
          <button class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
          <h4 id="addUserTitle">Tambahkan User</h4>
          <form id="addUserFormModal" method="post" action="">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="add_user">
            <label>Username</label>
            <input type="text" name="username" required>
            <label>Nama</label>
            <input type="text" name="fullname" required>
            <label>No. Telepon/Hp</label>
            <input type="text" name="phone" placeholder="0812xxxx" />
            <label>Password</label>
            <div style="display:flex;align-items:center;gap:8px;">
              <input type="password" name="password" required style="flex:1;">
              <button type="button" class="btn icon-btn toggle-pass" id="add_user_toggle_pass" title="Tampilkan/Sembunyikan password" aria-pressed="false" aria-label="Tampilkan password">👁️</button>
            </div>
            <div class="muted" style="font-size:12px;margin-top:6px">Password minimal 6 karakter.</div>
            <div style="margin-top:8px"><button type="submit" class="btn">Tambah</button></div>
          </form>
        </div>
      </div>

      <!-- Edit User Modal -->
      <div id="editUserModal" class="modal" aria-hidden="true" role="dialog" aria-labelledby="editUserTitle">
        <div class="modal-content">
          <button class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
          <h4 id="editUserTitle">Edit User</h4>
          <form id="editUserForm" method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="edit_user">
            <input type="hidden" name="edit_id" id="edit_user_id">
            <label>Username</label>
            <input type="text" name="username" id="edit_user_username" required>
            <label>Nama</label>
            <input type="text" name="fullname" id="edit_user_fullname" required>
            <label>No. Telepon/Hp</label>
            <input type="text" name="phone" id="edit_user_phone" placeholder="0812xxxx" />
            <label>Password (kosongkan jika tidak ingin mengubah)</label>
            <div style="display:flex;align-items:center;gap:8px;">
              <input type="password" name="password" id="edit_user_password" style="flex:1;">
              <button type="button" class="btn icon-btn toggle-pass" id="edit_user_toggle_pass" title="Tampilkan/Sembunyikan password" aria-pressed="false" aria-label="Tampilkan password">👁️</button>
            </div>
            <div id="edit_user_pass_notice" class="muted" aria-live="polite" style="font-size:12px;margin-top:6px"></div>
            <div style="margin-top:10px"><button type="submit" class="btn">Simpan Perubahan</button></div>
          </form>
        </div>
      </div>

        <!-- Set Password modal removed: reveal is display-only per requirements -->

      <?php if($regulars && $regulars->num_rows>0): ?>
        <table>
          <thead><tr><th>No.</th><th>Username</th><th>Nama</th><th>No. Telepon/Hp</th><th>Password</th><th>Dibuat</th><?php if($isAdminUser) echo '<th>Operasi</th>'; ?></tr></thead>
          <tbody>
          <?php $userIndex = 0; ?>
          <?php while($u = $regulars->fetch_assoc()): $userIndex++; ?>
            <tr>
              <td><?php echo $userIndex; ?></td>
              <td><?php echo htmlspecialchars($u['username']); ?></td>
              <td><?php echo htmlspecialchars($u['fullname']); ?></td>
              <td><?php echo htmlspecialchars($u['phone'] ?? ''); ?></td>
              <td>
                <?php
                  // regular user passwords may be viewed by primary admin and by any admin (per spec non-primary may view all users)
                  $curId = intval($_SESSION['user_id']);
                  $tmp3 = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
                  $curIsPrimary = ($tmp3 && $tmp3->num_rows) ? intval($tmp3->fetch_assoc()['is_primary']) : 0;
                  $canViewUserPass = ($curIsPrimary || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'));
                  $displayVal = '• • • • •';
                  $isShown = 0;
                  $hasEnc = 0;
                  if(!empty($u['password_enc'])){
                    $hasEnc = 1;
                    $try2 = decrypt_for_display($u['password_enc']);
                    if($try2 !== null && $canViewUserPass){ $displayVal = $try2; $isShown = 1; }
                  }
                  echo '<span class="pass-value" data-hidden="'.($isShown ? '0' : '1').'" data-has-enc="'.($hasEnc?'1':'0').'">'.htmlspecialchars($displayVal).'</span>';
                ?>
                <button type="button" class="reveal-pass" data-user-id="<?php echo intval($u['id']); ?>" data-role="user" data-csrf="<?php echo htmlspecialchars(csrf_token()); ?>" title="Tampilkan/Sembunyikan password">👁️</button>
              </td>
                <td><?php echo $u['created_at']; ?></td>
              <?php if($isAdminUser): ?>
              <td>
                <?php
                  $curId = intval($_SESSION['user_id']);
                  $tmpCur = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
                  $curIsPrimary = ($tmpCur && $tmpCur->num_rows) ? intval($tmpCur->fetch_assoc()['is_primary']) : 0;
                  // allow operations if current user is primary admin OR the current admin created this user
                  $canOperateUser = false;
                  if($curIsPrimary) $canOperateUser = true;
                  else if(intval($u['created_by']) === $curId) $canOperateUser = true;

                  if($canOperateUser){
                ?>
                  <button type="button" class="btn" onclick="showEditUser(<?php echo $u['id']; ?>,'<?php echo htmlspecialchars(addslashes($u['username'])); ?>','<?php echo htmlspecialchars(addslashes($u['fullname'])); ?>','<?php echo htmlspecialchars(addslashes($u['phone'] ?? '')); ?>')">Edit</button>
                  <form method="post" style="display:inline" onsubmit="return confirm('Hapus user ini?');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="delete_user_id" value="<?php echo $u['id']; ?>">
                    <button type="submit" class="btn" style="background:#a80000;color:#fff;border-radius:6px;padding:6px 8px;border:none;">Hapus</button>
                  </form>
                <?php } else { echo '<span class="muted">—</span>'; } ?>
              </td>
              <?php endif; ?>
            </tr>
          <?php endwhile; ?>
          </tbody>
        </table>
      <?php else: ?>
        <p class="muted">Belum ada user biasa.</p>
      <?php endif; ?>
    </section>
  </div>
  
    <?php $isAdmin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin'; ?>
    <div class="report-section places-section">
    <h3>2. Laporan Obyek Wisata (Places)</h3>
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
      <?php $placeIndex = 1; ?>
      <?php while($p = $places->fetch_assoc()): ?>
        <tr>
          <td class="no" data-label="No."><?php echo $placeIndex++; ?></td>
          <td data-label="Nama"><?php echo htmlspecialchars($p['name']); ?></td>
          <td data-label="Kategori"><?php echo htmlspecialchars($p['category']); ?></td>
          <td data-label="Lokasi"><?php echo htmlspecialchars($p['location']); ?></td>
          <td class="price" data-label="Harga">Rp <?php echo number_format($p['price'],0,',','.'); ?></td>
          <td class="satuan" data-label="Satuan"><?php echo ($hasSatuan && isset($p['satuan']) && $p['satuan']!=='') ? htmlspecialchars($p['satuan']) : '-'; ?></td>
          <td class="capacity" data-label="Kapasitas"><?php echo intval($p['capacity']); ?></td>
          <td data-label="Deskripsi"><?php
            $desc = isset($p['description']) ? trim($p['description']) : '';
            // always show a 'Lihat Deskripsi' button; the modal will display full text or a placeholder
            $b64 = base64_encode($desc === '' ? 'Belum ada deskripsi.' : $desc);
            echo '<button type="button" class="btn" data-desc-b64="'.htmlspecialchars($b64, ENT_QUOTES).'" onclick="openDescModal(this)">Lihat Deskripsi</button>';
          ?></td>
          <td data-label="Foto">
            <?php if(isset($p['img_count']) && intval($p['img_count']) > 0): ?>
              <button type="button" class="btn" data-place-id="<?php echo $p['id']; ?>" onclick="openPhotoViewer(this)">Lihat foto (<?php echo intval($p['img_count']); ?>)</button>
            <?php else: ?>
              <span class="muted">-</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
  </div>
 
  <div class="report-section">
    <h3>3. Laporan Transaksi</h3>
    <section class="user-section">
      <table>
        <thead>
          <tr><th>No.</th><th>Obyek</th><th>Pengunjung</th><th>Qty</th><th>Total (Rp)</th><th>Tgl</th><th>Petugas</th></tr>
        </thead>
        <tbody>
        <?php $txIndex = 0; while($t = $transactions->fetch_assoc()): $txIndex++; ?>
          <tr>
            <td><?php echo $txIndex; ?></td>
            <td><?php echo htmlspecialchars($t['place']); ?></td>
            <td><?php echo htmlspecialchars($t['visitor_name']); ?></td>
            <td><?php echo $t['qty']; ?></td>
            <td><?php echo number_format($t['total_price'],2,',','.'); ?></td>
            <td><?php echo $t['entry_date']; ?></td>
            <td><?php echo htmlspecialchars($t['fullname']); ?></td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </section>
  </div>
</div>
</div>
    <!-- Photo viewer modal (copied from add_place.php) -->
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

    <!-- Description modal for full-place description (admin only) -->
    <div id="descModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.7);align-items:center;justify-content:center;z-index:2147483649">
      <div style="width:92%;max-width:700px;background:#fff;border-radius:8px;padding:12px;position:relative">
        <div style="display:flex;justify-content:flex-end"><button id="descClose" style="padding:6px 10px;border-radius:8px">Tutup</button></div>
        <h4 id="descTitle" style="margin:8px 0">Deskripsi</h4>
        <div id="descBody" style="color:#334155;white-space:pre-wrap;max-height:60vh;overflow:auto;padding-top:6px"></div>
      </div>
    </div>

    <script>
    function openDescModal(btn){
      var b64 = btn.getAttribute('data-desc-b64');
      if(!b64) return alert('Deskripsi tidak tersedia.');
      var text = '';
      try{
        var decoded = atob(b64);
        // decode UTF-8 bytes to string when necessary
        try{
          var bytes = new Uint8Array(decoded.split('').map(function(c){ return c.charCodeAt(0); }));
          text = (typeof TextDecoder !== 'undefined') ? new TextDecoder('utf-8').decode(bytes) : decoded;
        }catch(e){ text = decoded; }
      } catch(e){ text = b64; }
      var body = document.getElementById('descBody'); if(body) body.textContent = text;
      var modal = document.getElementById('descModal'); if(modal) modal.style.display = 'flex';
    }
    document.addEventListener('DOMContentLoaded', function(){
      var closeBtn = document.getElementById('descClose');
      closeBtn && closeBtn.addEventListener('click', function(){ var modal = document.getElementById('descModal'); if(modal) modal.style.display = 'none'; var body = document.getElementById('descBody'); if(body) body.textContent = ''; });
      document.addEventListener('keydown', function(e){ var modal = document.getElementById('descModal'); if(!modal || modal.style.display !== 'flex') return; if(e.key === 'Escape'){ closeBtn && closeBtn.click(); } });
    });
    </script>

</body> 
</html> 
<?php $conn->close(); ?>

    <!-- Add/Edit Admin modals moved to centralized scripts.css and scripts.js -->