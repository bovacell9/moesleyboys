<?php
// test_upload_cli.php
// Simulate admin adding a place and uploading a generated test image (CLI only)
// Usage: php test_upload_cli.php
require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
$conn = db_connect();

// create a sample place
$name = 'Test Place ' . time();
$category = 'Test';
$description = 'Auto-generated test place';
$location = 'Test Location';
$price = 0.00;
$capacity = 10;

$stmt = $conn->prepare('INSERT INTO places (name, category, description, location, price, capacity) VALUES (?, ?, ?, ?, ?, ?)');
$stmt->bind_param('ssssdi', $name, $category, $description, $location, $price, $capacity);
if(!$stmt->execute()){
    echo "Failed to create place: " . $stmt->error . PHP_EOL; exit(1);
}
$place_id = $stmt->insert_id;
$stmt->close();
echo "Created place id={$place_id}\n";

// prepare target dir
$storageDir = 'C:/xampp/uploads/foto obyek';
if(!is_dir($storageDir)) mkdir($storageDir, 0755, true);

// generate a small test image using GD if available, otherwise create a binary file
$use_gd = extension_loaded('gd');
$baseName = preg_replace('/[^a-z0-9]+/i', '_', $name);
$idx = str_pad(1, 2, '0', STR_PAD_LEFT);
$safe = $baseName . '_' . $idx . ($use_gd ? '.jpg' : '.bin');
$target = $storageDir . DIRECTORY_SEPARATOR . $safe;

if($use_gd){
    $im = imagecreatetruecolor(400,200);
    $bg = imagecolorallocate($im, 60,160,200);
    $txtc = imagecolorallocate($im, 255,255,255);
    imagefilledrectangle($im,0,0,400,200,$bg);
    imagestring($im, 5, 10, 10, "Test Image for place {$place_id}", $txtc);
    if(imagejpeg($im, $target, 85)){
        imagedestroy($im);
        echo "Wrote test JPG to: {$target}\n";
    } else {
        imagedestroy($im);
        echo "Failed to write test JPG to: {$target}\n"; exit(1);
    }
} else {
    file_put_contents($target, random_bytes(1024));
    echo "GD not available — wrote raw file to: {$target}\n";
}

// insert into DB
$ins = $conn->prepare('INSERT INTO place_images (place_id, filename) VALUES (?, ?)');
$ins->bind_param('is', $place_id, $safe);
if($ins->execute()){
    echo "Inserted place_images record: {$safe}\n";
} else {
    echo "Failed to insert place_images: " . $ins->error . PHP_EOL;
}
$ins->close();

// final check
if(is_file($target)){
    echo "Verification: file exists and size=" . filesize($target) . " bytes\n";
} else {
    echo "Verification failed: file not found at {$target}\n";
}

$conn->close();
exit(0);
