<?php
require_once 'config.php';
require_login();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$conn = db_connect();
$stmt = $conn->prepare('SELECT proof_filename, user_id FROM orders WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();
$stmt->close();
if(!$row || empty($row['proof_filename']) || !file_exists($row['proof_filename'])){
    http_response_code(404); echo 'File tidak ditemukan.'; exit;
}

// allow if admin or owner
if($_SESSION['role'] !== 'admin' && $_SESSION['user_id'] != $row['user_id']){
    http_response_code(403); echo 'Akses ditolak.'; exit;
}

$file = $row['proof_filename'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $file);
finfo_close($finfo);
header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="'.basename($file).'"');
header('Content-Length: ' . filesize($file));
readfile($file);
exit;
