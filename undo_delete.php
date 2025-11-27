<?php
require_once 'config.php';
require_login();
// only admin
if(!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin'){
    header('Location: index.php'); exit;
}

if(empty($_SESSION['last_deleted_place'])){
    $_SESSION['flash_error'] = 'Tidak ada item yang bisa di-undo.';
    header('Location: add_place.php'); exit;
}

$data = $_SESSION['last_deleted_place'];
$place = isset($data['place']) ? $data['place'] : null;
$images = isset($data['images']) ? $data['images'] : [];

if(!$place){
    $_SESSION['flash_error'] = 'Data yang dihapus tidak valid.';
    unset($_SESSION['last_deleted_place']);
    header('Location: add_place.php'); exit;
}

$conn = db_connect();
// re-insert place (note: will get a new id)
$stmt = $conn->prepare('INSERT INTO places (name, category, description, location, price, capacity, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stmt->bind_param('ssssdis', $place['name'], $place['category'], $place['description'], $place['location'], $place['price'], $place['capacity'], $place['created_at']);
if(!$stmt->execute()){
    $_SESSION['flash_error'] = 'Gagal meng-undo: ' . $stmt->error;
    $stmt->close(); unset($_SESSION['last_deleted_place']); header('Location: add_place.php'); exit;
}
$new_id = $stmt->insert_id; $stmt->close();

// move image files back from trash and insert records
$storageDir = 'C:/xampp/uploads/foto obyek';
$trashDir = $storageDir . DIRECTORY_SEPARATOR . 'trash';
foreach($images as $fn){
    $src = $trashDir . DIRECTORY_SEPARATOR . $fn;
    $dst = $storageDir . DIRECTORY_SEPARATOR . $fn;
    if(is_file($src)) {@rename($src, $dst);} // ignore failures
    $ins = $conn->prepare('INSERT INTO place_images (place_id, filename) VALUES (?, ?)');
    $ins->bind_param('is', $new_id, $fn); $ins->execute(); $ins->close();
}

unset($_SESSION['last_deleted_place']);
$_SESSION['flash_success'] = 'Data berhasil dipulihkan.';
header('Location: add_place.php'); exit;

?>
