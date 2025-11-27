<?php
require_once __DIR__ . '/config.php';
require_login();
if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){
  header('Location: index.php'); exit;
}
if(empty($_SESSION['last_deleted_admin']) || !isset($_SESSION['last_deleted_admin']['admin'])){
  $_SESSION['flash_error'] = 'Tidak ada admin yang bisa di-undo.';
  header('Location: reports.php'); exit;
}
$data = $_SESSION['last_deleted_admin']['admin'];
$conn = db_connect();
// ensure username still not taken
$st = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
$st->bind_param('s', $data['username']); $st->execute(); $res = $st->get_result(); $st->close();
if($res && $res->num_rows>0){
  $_SESSION['flash_error'] = 'Tidak dapat mengembalikan admin karena username sudah ada.';
  unset($_SESSION['last_deleted_admin']);
  header('Location: reports.php'); exit;
}
// restore a random temporary password (admin should reset if needed)
$pw = bin2hex(random_bytes(6));
$hash = password_hash($pw, PASSWORD_DEFAULT);
// restore admin_index and is_primary if present
$admin_index = isset($data['admin_index']) && intval($data['admin_index'])>0 ? intval($data['admin_index']) : null;
$is_primary = isset($data['is_primary']) ? intval($data['is_primary']) : 0;
$created = $data['created_at'] ?? date('Y-m-d H:i:s');
// restore phone if present
$phone = isset($data['phone']) ? $data['phone'] : '';
if($admin_index !== null){
  $ins = $conn->prepare('INSERT INTO users (username, password, fullname, phone, role, created_at, admin_index, is_primary) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
  $role = 'admin';
  $ins->bind_param('ssssssii', $data['username'], $hash, $data['fullname'], $phone, $role, $created, $admin_index, $is_primary);
} else {
  $ins = $conn->prepare('INSERT INTO users (username, password, fullname, phone, role, created_at, is_primary) VALUES (?, ?, ?, ?, ?, ?, ?)');
  $role = 'admin';
  $ins->bind_param('sssssii', $data['username'], $hash, $data['fullname'], $phone, $role, $created, $is_primary);
}
if($ins->execute()){
  $_SESSION['flash_success'] = 'Admin dikembalikan; gunakan fitur reset password untuk memperbarui password (temp).';
  unset($_SESSION['last_deleted_admin']);
} else {
  $_SESSION['flash_error'] = 'Gagal mengembalikan admin: ' . $ins->error;
}
$ins->close();
$conn->close();
header('Location: reports.php'); exit;

?>
