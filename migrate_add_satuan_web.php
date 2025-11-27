<?php
// migrate_add_satuan_web.php
// Web-accessible migration: Adds `satuan` column to `places` if missing.
// WARNING: Remove this file after running in production.
require_once __DIR__ . '/config.php';
$conn = db_connect();

// basic auth to prevent accidental exposure (optional):
$secret = '';
if(!empty($secret)){
    $h = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
    if(!$h){ header('WWW-Authenticate: Basic realm="Migration"'); header('HTTP/1.0 401 Unauthorized'); echo 'Authentication required.'; exit; }
}

$res = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
if($res && $res->num_rows > 0){
    echo "Column 'satuan' already exists in table 'places'.\n";
    $conn->close();
    exit;
}

$sql = "ALTER TABLE places ADD COLUMN satuan VARCHAR(64) DEFAULT NULL";
if($conn->query($sql) === TRUE){
    echo "Migration successful: 'satuan' column added to 'places'.\n";
} else {
    echo "Migration failed: " . htmlspecialchars($conn->error) . "\n";
}
$conn->close();

echo "<p>Remove this file after running to avoid exposing migrations.</p>";
