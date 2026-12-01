<?php
require dirname(__DIR__) . '/config/bootstrap.php';
web_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
if (!csrf_valid()) {
    http_response_code(403);
    exit('Sesi formulir kedaluwarsa.');
}
if (!empty($_SESSION['user_id'])) {
    try {
        audit($_SESSION['user_id'], 'LOGOUT', (string) $_SESSION['user_id']);
    } catch (Exception $error) {
        error_log('SIAK-KOP: audit logout gagal.');
    }
}
$_SESSION = array();
$cookie = session_get_cookie_params();
setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
session_destroy();
header('Location: login.php', true, 303);
