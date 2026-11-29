<?php

$secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbName = getenv('DB_NAME') ?: 'db_sewa_camping';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: '';

$pdo = new PDO(
    "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

function rp($nilai)
{
    return 'Rp ' . number_format((float) $nilai, 0, ',', '.');
}

function e($nilai)
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post_string($nama)
{
    $nilai = $_POST[$nama] ?? null;

    return is_string($nilai) ? $nilai : null;
}

function wajib_login()
{
    if (empty($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
}

function wajib_admin()
{
    wajib_login();

    if (($_SESSION['user']['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Akses ditolak.');
    }
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function validasi_csrf()
{
    $tokenSesi = $_SESSION['csrf_token'] ?? null;
    $tokenForm = $_POST['csrf_token'] ?? null;

    if (!is_string($tokenSesi) || !is_string($tokenForm) || !hash_equals($tokenSesi, $tokenForm)) {
        http_response_code(403);
        exit('Token CSRF tidak valid.');
    }
}
