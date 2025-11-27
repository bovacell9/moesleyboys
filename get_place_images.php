<?php
require_once 'config.php';
header('Content-Type: application/json');
$id = isset($_GET['place_id']) ? intval($_GET['place_id']) : 0;
if($id <= 0){ echo json_encode([]); exit; }
$conn = db_connect();
$q = $conn->prepare('SELECT filename FROM place_images WHERE place_id = ? ORDER BY id ASC');
$q->bind_param('i', $id);
$q->execute();
$res = $q->get_result();
$imgs = [];
while($r = $res->fetch_assoc()) $imgs[] = $r['filename'];
$q->close();
$conn->close();
echo json_encode($imgs);
