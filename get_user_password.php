<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');
// debug log helper
function gp_log($msg){
  try{ file_put_contents(__DIR__ . '/password_debug.log', '['.date('Y-m-d H:i:s').'] '.$msg.PHP_EOL, FILE_APPEND | LOCK_EX); }catch(Exception $e){}
}
if($_SERVER['REQUEST_METHOD'] !== 'POST'){
  echo json_encode(['ok' => false, 'error' => 'Invalid method']); exit;
}
// gather inputs
$token = $_POST['_csrf'] ?? '';
$postedId = $_POST['id'] ?? '';
$postedRole = $_POST['role'] ?? '';
gp_log('request id='.json_encode($postedId).' role='.json_encode($postedRole).' session_user='.(isset($_SESSION['user_id'])?$_SESSION['user_id']:'(none)'));
if(!verify_csrf($token)){
  gp_log('csrf fail');
  echo json_encode(['ok' => false, 'error' => 'Token CSRF tidak valid']); exit;
}
if(!isset($_SESSION['user_id'])){
  echo json_encode(['ok' => false, 'error' => 'Tidak terautentikasi']); exit;
}
$curId = intval($_SESSION['user_id']);
$curRole = isset($_SESSION['role']) ? $_SESSION['role'] : 'user';
$targetId = intval($_POST['id'] ?? 0);
$targetRole = trim($_POST['role'] ?? '');
if($targetId <= 0 || ($targetRole !== 'admin' && $targetRole !== 'user')){
  gp_log('invalid params targetId='.$targetId.' targetRole='.$targetRole);
  echo json_encode(['ok' => false, 'error' => 'Parameter tidak valid']); exit;
}
$conn = db_connect();
// fetch target row
$st = $conn->prepare('SELECT id, role, IFNULL(password_enc,"") AS password_enc FROM users WHERE id = ? LIMIT 1');
$st->bind_param('i', $targetId); $st->execute(); $res = $st->get_result(); $st->close();
$gp = false;
if(!$res || $res->num_rows === 0){ gp_log('not found id='.$targetId); echo json_encode(['ok' => false, 'error' => 'Pengguna tidak ditemukan']); exit; }
$row = $res->fetch_assoc();
// permissions
$allow = false;
if($curRole === 'admin'){
  // check if current admin is primary
  $tmp = $conn->query('SELECT IFNULL(is_primary,0) AS is_primary FROM users WHERE id = '.intval($curId).' LIMIT 1');
  $curIsPrimary = ($tmp && $tmp->num_rows) ? intval($tmp->fetch_assoc()['is_primary']) : 0;
  if($targetRole === 'admin'){
    if($curIsPrimary) $allow = true;
    elseif($curId === $targetId) $allow = true; // non-primary may view own admin password
    else $allow = false;
  } else {
    // target is regular user: any admin may view
    $allow = true;
  }
}
$gp = true;
if(!$allow){ gp_log('permission denied cur='.$curId.' target='.$targetId); echo json_encode(['ok' => false, 'error' => 'Anda tidak memiliki izin untuk melihat password ini']); exit; }
$enc = $row['password_enc'] ?? '';
if(empty($enc)){
  gp_log('no password_enc for id='.$targetId);
  echo json_encode(['ok' => false, 'error' => 'Tidak ada password tersimpan untuk tampilan']); exit;
}
$plain = null;
if(function_exists('decrypt_for_display')){
  $plain = decrypt_for_display($enc);
}
if($plain === null){ gp_log('decrypt failed for id='.$targetId); echo json_encode(['ok' => false, 'error' => 'Gagal mendekripsi password']); exit; }
gp_log('success id='.$targetId.' disclosed_by='.$curId);
echo json_encode(['ok' => true, 'password' => $plain]);
exit;
