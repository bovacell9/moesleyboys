<?php
// serve_image.php - securely serve place images stored outside webroot
require_once 'config.php';
// Expect ?file=<filename>
if(!isset($_GET['file']) || empty($_GET['file'])){ http_response_code(404); exit; }
$filename = basename($_GET['file']); // prevent directory traversal
// support new folder and legacy folder
$storageDirs = [
    'C:/xampp/uploads/foto obyek',
    'C:/xampp/uploads/places'
];
$path = null;
foreach($storageDirs as $d){
    $p = $d . DIRECTORY_SEPARATOR . $filename;
    if(file_exists($p) && is_file($p)) { $path = $p; break; }
}
if(!$path){ http_response_code(404); exit; }
// Optional: could implement access control here (public images allowed)
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = finfo_file($finfo, $path);
finfo_close($finfo);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
readfile($path);
exit;
?>