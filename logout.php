<?php
require_once 'config.php';

// Clear session data
$_SESSION = array();

// If session cookie is used, remove it
if (ini_get('session.use_cookies')) {
	$params = session_get_cookie_params();
	setcookie(session_name(), '', time() - 42000,
		$params['path'], $params['domain'], $params['secure'], $params['httponly']
	);
}

// Destroy the session
session_destroy();
// Determine safe redirect: prefer HTTP_REFERER when it's same host, otherwise fallback to homepage.
$redirect = 'index.php?logged_out=1';
if(!empty($_SERVER['HTTP_REFERER'])){
	$ref = $_SERVER['HTTP_REFERER'];
	$parts = parse_url($ref);
	$refHost = isset($parts['host']) ? $parts['host'] : '';
	$serverHost = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
	// only allow redirect back to same host to avoid open-redirect
	if($refHost && $serverHost && strcasecmp($refHost, $serverHost) === 0){
		$path = isset($parts['path']) ? $parts['path'] : '/';
		$query = [];
		if(isset($parts['query'])) parse_str($parts['query'], $query);
		$query['logged_out'] = '1';
		$newQ = http_build_query($query);
		$redirect = $path . ($newQ ? ('?' . $newQ) : '');
	}
}

header('Location: ' . $redirect);
exit;
?>