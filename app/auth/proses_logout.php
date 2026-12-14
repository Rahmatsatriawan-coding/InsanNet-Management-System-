<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('405 - Metode tidak diizinkan.');
}

verify_csrf_token();

$idPengguna = (int) ($_SESSION['user']['id_pengguna'] ?? 0);
if ($idPengguna > 0 && isset($koneksi) && $koneksi instanceof mysqli) {
    catat_log($koneksi, $idPengguna, 'logout', 'pengguna', $idPengguna, 'Logout berhasil');
}

$_SESSION = [];
session_unset();

if (ini_get('session.use_cookies')) {
    $cookie = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $cookie['path'],
        $cookie['domain'],
        $cookie['secure'],
        $cookie['httponly']
    );
}

session_destroy();

header('Location: ../../public/login.php?logout=1');
exit;