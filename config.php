<?php 
// config.php - koneksi database 
session_start(); 
 
define('DB_HOST','127.0.0.1'); 
define('DB_USER','root'); 
define('DB_PASS',''); 
define('DB_NAME','pantai_istambul'); 
define('UPLOADS_IMAGE_DIR', 'C:/xampp/uploads/foto obyek');

// Application secret for reversible encryption (used only to store encrypted copy
// of user passwords for administrative display). IMPORTANT: replace this with a
// strong secret in production and keep it out of source control.
if(!defined('APP_SECRET')){
    define('APP_SECRET', 'change_this_to_a_secure_random_value');
}

// Simple reversible encryption helpers using AES-256-CBC. These are used ONLY
// to store an encrypted copy of the password for administrative display. Do
// NOT use this for authentication — the application still uses password_hash
// and password_verify. Keep APP_SECRET secret and rotate if it is compromised.
function encrypt_for_display($plaintext){
    if($plaintext === null || $plaintext === '') return null;
    $method = 'AES-256-CBC';
    $key = hash('sha256', APP_SECRET, true);
    $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($method));
    $ct = openssl_encrypt($plaintext, $method, $key, OPENSSL_RAW_DATA, $iv);
    if($ct === false) return null;
    return base64_encode($iv . $ct);
}

function decrypt_for_display($b64){
    if($b64 === null || $b64 === '') return null;
    $raw = base64_decode($b64);
    if($raw === false) return null;
    $method = 'AES-256-CBC';
    $ivlen = openssl_cipher_iv_length($method);
    if(strlen($raw) <= $ivlen) return null;
    $iv = substr($raw, 0, $ivlen);
    $ct = substr($raw, $ivlen);
    $key = hash('sha256', APP_SECRET, true);
    $pt = openssl_decrypt($ct, $method, $key, OPENSSL_RAW_DATA, $iv);
    return $pt === false ? null : $pt;
}

function db_connect(){ 
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME); 
    if($conn->connect_error){ 
        die('Database connection failed: ' . $conn->connect_error); 
    } 
    $conn->set_charset('utf8mb4'); 
    return $conn; 
} 
 
function is_logged_in(){ 
    return isset($_SESSION['user_id']); 
} 
 
function require_login(){ 
    // Allow admin to preview pages as user by adding ?as_user=1 to URL
    if(isset($_GET['as_user']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin'){
        return;
    }
    if(!is_logged_in()){ 
        header('Location: login.php'); 
        exit; 
    } 
} 

// CSRF helpers
function csrf_token(){
    if(empty($_SESSION['csrf_token'])){
        if(function_exists('random_bytes')){
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } else {
            $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
        }
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(){
    $t = csrf_token();
    return '<input type="hidden" name="_csrf" value="'.htmlspecialchars($t).'">';
}

function verify_csrf($token){
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}
?>
