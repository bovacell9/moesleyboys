<?php
require_once 'config.php';
header('Content-Type: application/json');
$id = isset($_GET['place_id']) ? intval($_GET['place_id']) : 0;
if($id <= 0){ echo json_encode(['error'=>'invalid_id']); exit; }
$conn = db_connect();
$stmt = $conn->prepare('SELECT id, name, price, satuan FROM places WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
if($row = $res->fetch_assoc()){
    echo json_encode(['id'=>intval($row['id']),'name'=>$row['name'],'price'=>floatval($row['price']),'satuan'=>$row['satuan']]);
} else {
    echo json_encode(['error'=>'not_found']);
}
$stmt->close();
$conn->close();
exit;
?>