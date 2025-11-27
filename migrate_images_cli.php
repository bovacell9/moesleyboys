<?php
// migrate_images_cli.php - CLI-safe migration of legacy images to C:/xampp/uploads/foto obyek
// Usage: php migrate_images_cli.php [--yes]
require_once __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
$conn = db_connect();
$projectDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'places';
$targetDir = 'C:/xampp/uploads/foto obyek';
if(!is_dir($projectDir)){
    echo "No project uploads to migrate (directory not found: $projectDir)\n";
    exit(0);
}
if(!is_dir($targetDir)) mkdir($targetDir, 0755, true);
$confirm = in_array('--yes', $argv);
if(!$confirm){
    echo "This will convert and move images from:\n  $projectDir\ninto:\n  $targetDir\n";
    echo "Make sure you have backups. Type 'yes' to continue: ";
    $handle = fopen('php://stdin','r');
    $line = trim(fgets($handle)); fclose($handle);
    if(strtolower($line) !== 'yes'){
        echo "Aborted by user.\n"; exit(1);
    }
}
$moved = 0;
$files = glob($projectDir . DIRECTORY_SEPARATOR . '*');
foreach($files as $f){
    if(!is_file($f)) continue;
    $base = basename($f);
    // find DB row referencing this file (either stored as uploads/places/<name> or just the base name)
    $rel = 'uploads/places/' . $base;
    $q = $conn->prepare('SELECT id, place_id FROM place_images WHERE filename = ? OR filename = ? LIMIT 1');
    $q->bind_param('ss', $rel, $base);
    $q->execute(); $res = $q->get_result();
    if($row = $res->fetch_assoc()){
        $place_id = intval($row['place_id']);
        // get place name
        $pq = $conn->prepare('SELECT name FROM places WHERE id = ? LIMIT 1');
        $pq->bind_param('i', $place_id); $pq->execute(); $pr = $pq->get_result()->fetch_assoc(); $pq->close();
        $placeName = $pr ? $pr['name'] : 'place_'.$place_id;
        $baseName = preg_replace('/[^a-z0-9]+/i', '_', $placeName);
        // determine next index
        $cntQ = $conn->prepare('SELECT COUNT(*) AS cnt FROM place_images WHERE place_id = ?');
        $cntQ->bind_param('i', $place_id); $cntQ->execute(); $cntR = $cntQ->get_result()->fetch_assoc(); $cntQ->close();
        $counter = intval($cntR['cnt']) + 1;
        // ensure unique filename
        do{
            $idx = str_pad($counter, 2, '0', STR_PAD_LEFT);
            $safe = $baseName . '_' . $idx . '.jpg';
            $dest = $targetDir . DIRECTORY_SEPARATOR . $safe;
            $counter++;
        } while(file_exists($dest));
        // convert to jpg using GD
        $data = file_get_contents($f);
        $img = @imagecreatefromstring($data);
        if($img !== false){
            if(imagejpeg($img, $dest, 85)){
                imagedestroy($img);
                @unlink($f);
                $upd = $conn->prepare('UPDATE place_images SET filename = ? WHERE id = ?');
                $upd->bind_param('si', $safe, $row['id']); $upd->execute(); $upd->close();
                $moved++;
                echo "Migrated: $base -> $safe\n";
            } else {
                imagedestroy($img);
                echo "Failed to write JPEG for $base\n";
            }
        } else {
            echo "Skipping (not an image or unreadable): $base\n";
        }
    }
    $q->close();
}
echo "Done. Total migrated: $moved files.\n";
exit(0);
