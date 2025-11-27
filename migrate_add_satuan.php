<?php
// migrate_add_satuan.php
// Adds `satuan` column to `places` table if it does not exist.
require_once __DIR__ . '/config.php';
$conn = db_connect();

// check
$res = $conn->query("SHOW COLUMNS FROM places LIKE 'satuan'");
if($res && $res->num_rows > 0){
    echo "Column 'satuan' already exists in table 'places'.\n";
    $conn->close();
    exit(0);
}

$sql = "ALTER TABLE places ADD COLUMN satuan VARCHAR(64) DEFAULT NULL";
if($conn->query($sql) === TRUE){
    echo "Migration successful: 'satuan' column added to 'places'.\n";
    $conn->close();
    exit(0);
} else {
    echo "Migration failed: " . $conn->error . "\n";
    $conn->close();
    exit(1);
}
