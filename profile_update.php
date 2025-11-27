<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD'] !== 'POST'){
  echo json_encode(['success' => false, 'message' => 'Metode tidak diperbolehkan.']);
  exit;
}
if(!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])){
  echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid.']);
  exit;
}
if(!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])){
  echo json_encode(['success' => false, 'message' => 'Anda harus login.']);
  exit;
}
$uid = intval($_SESSION['user_id']);
$username = trim($_POST['username'] ?? '');
$fullname = trim($_POST['fullname'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';
if(mb_strlen($username) < 3){ echo json_encode(['success'=>false,'message'=>'Username minimal 3 karakter.']); exit; }
if(mb_strlen($fullname) < 2){ echo json_encode(['success'=>false,'message'=>'Nama minimal 2 karakter.']); exit; }
$conn = db_connect();
// check username uniqueness (exclude current user)
$st = $conn->prepare('SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1');
$st->bind_param('si', $username, $uid); $st->execute(); $res = $st->get_result();
if($res && $res->num_rows>0){ $st->close(); $conn->close(); echo json_encode(['success'=>false,'message'=>'Username sudah dipakai oleh akun lain.']); exit; }
$st->close();
try{
  if($password !== ''){
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $enc = null; if(function_exists('encrypt_for_display')){ try{ $enc = encrypt_for_display($password); }catch(Exception $e){ $enc = null; } }
    $up = $conn->prepare('UPDATE users SET username = ?, fullname = ?, phone = ?, password = ?, password_enc = ? WHERE id = ?');
    $up->bind_param('sssssi', $username, $fullname, $phone, $hash, $enc, $uid);
  } else {
    $up = $conn->prepare('UPDATE users SET username = ?, fullname = ?, phone = ? WHERE id = ?');
    $up->bind_param('sssi', $username, $fullname, $phone, $uid);
  }
  if($up->execute()){
    // update session fullname
    $_SESSION['fullname'] = $fullname;
    $up->close();
    $conn->close();
    echo json_encode(['success'=>true,'message'=>'Profil berhasil diperbarui.','username'=>$username,'fullname'=>$fullname,'phone'=>$phone]);
    exit;
  } else {
    $err = $up->error;
    $up->close(); $conn->close();
    echo json_encode(['success'=>false,'message'=>'Gagal menyimpan perubahan: '. $err]);
    exit;
  }
}catch(Exception $e){ $conn->close(); echo json_encode(['success'=>false,'message'=>'Terjadi kesalahan server.']); exit; }
