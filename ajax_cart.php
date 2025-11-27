<?php
require_once 'config.php';
header('Content-Type: application/json');
if($_SERVER['REQUEST_METHOD'] !== 'POST'){
    echo json_encode(['success'=>false,'message'=>'Invalid method']); exit;
}
$action = isset($_POST['action']) ? $_POST['action'] : 'add';
$csrf = isset($_POST['_csrf']) ? $_POST['_csrf'] : '';
if(!verify_csrf($csrf)){
    echo json_encode(['success'=>false,'message'=>'Invalid CSRF']); exit;
}
// require login to keep cart on session
if(!is_logged_in()){
    echo json_encode(['success'=>false,'message'=>'Login required']); exit;
}
$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$name = isset($_POST['name']) ? trim($_POST['name']) : '';
$price = isset($_POST['price']) ? floatval($_POST['price']) : 0;
$qty = isset($_POST['qty']) ? max(1,intval($_POST['qty'])) : 1;
$image = isset($_POST['image']) ? trim($_POST['image']) : '';
$satuan = isset($_POST['satuan']) ? trim($_POST['satuan']) : '';
if(!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) $_SESSION['cart'] = [];
$resp = ['success'=>false];
if($action === 'add'){
    if($id <= 0){ echo json_encode(['success'=>false,'message'=>'Invalid id']); exit; }
    if(isset($_SESSION['cart'][$id])){
        $_SESSION['cart'][$id]['qty'] = intval($_SESSION['cart'][$id]['qty']) + $qty;
    } else {
        $_SESSION['cart'][$id] = ['id'=>$id,'name'=>$name,'price'=>$price,'qty'=>$qty,'image'=>$image,'satuan'=>$satuan];
    }
    $resp['success'] = true;
    $resp['message'] = 'Ditambahkan ke keranjang';
}
elseif($action === 'update'){
    if($id <= 0){ echo json_encode(['success'=>false,'message'=>'Invalid id']); exit; }
    if(isset($_SESSION['cart'][$id])){
        $_SESSION['cart'][$id]['qty'] = $qty;
        $resp['success'] = true; $resp['message'] = 'Diupdate';
    } else { $resp['message']='Item tidak ditemukan'; }
}
elseif($action === 'remove'){
    if($id <= 0){ echo json_encode(['success'=>false,'message'=>'Invalid id']); exit; }
    if(isset($_SESSION['cart'][$id])){ unset($_SESSION['cart'][$id]); $resp['success']=true; $resp['message']='Dihapus'; } else { $resp['message']='Item tidak ditemukan'; }
}
$totalQty = 0; $totalPrice = 0.0;
foreach($_SESSION['cart'] as $ci){ $totalQty += intval($ci['qty']); $totalPrice += floatval($ci['price']) * intval($ci['qty']); }
// distinct item count (number of unique place ids / names)
$distinctCount = count($_SESSION['cart']);
$resp['cart_count'] = $distinctCount; // number of distinct items (used for header badge)
$resp['cart_qty'] = $totalQty; // total quantity across items
$resp['cart_total'] = $totalPrice;
$resp['cart'] = $_SESSION['cart'];
echo json_encode($resp);
exit;
?>