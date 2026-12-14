<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('405 - Metode tidak diizinkan.');
}

// Catatan: verify_csrf_token() belum diaktifkan selama public/login.php belum menyertakan csrf_token.

// Batasi percobaan login gagal per sesi (maks 5 kali dalam 10 menit)
$now = time();
$windowSeconds = 600;
$maxAttempts = 5;
$attempts = array_values(array_filter(
    is_array($_SESSION['login_attempts'] ?? null) ? $_SESSION['login_attempts'] : [],
    static fn($ts): bool => is_int($ts) && ($now - $ts) < $windowSeconds
));
$_SESSION['login_attempts'] = $attempts;

if (count($attempts) >= $maxAttempts) {
    header('Location: ../../public/login.php?error=rate_limited');
    exit;
}

$username = trim((string) ($_POST['username'] ?? ''));
$password = (string) ($_POST['password'] ?? '');

if ($username === '' || $password === '') {
    header('Location: ../../public/login.php?error=1');
    exit;
}

try {
    $stmt = $koneksi->prepare(
        'SELECT id_pengguna, nama_lengkap, username, password_hash, peran, status_aktif
         FROM pengguna
         WHERE username = ? OR email = ?
         LIMIT 1'
    );
    $stmt->bind_param('ss', $username, $username);
    $stmt->execute();
    $stmt->bind_result($idPengguna, $namaLengkap, $namaPengguna, $passwordHash, $peran, $statusAktif);
    $found = $stmt->fetch();
    $stmt->close();
} catch (mysqli_sql_exception $exception) {
    error_log('Gagal memeriksa kredensial login: ' . $exception->getMessage());
    header('Location: ../../public/login.php?error=server');
    exit;
}

if (!$found || (int) $statusAktif !== 1 || !password_verify($password, (string) $passwordHash)) {
    $_SESSION['login_attempts'][] = $now;
    header('Location: ../../public/login.php?error=1');
    exit;
}

unset($_SESSION['login_attempts'], $_SESSION['csrf_token']);
session_regenerate_id(true);
$_SESSION['user'] = [
    'id_pengguna' => (int) $idPengguna,
    'nama_lengkap' => $namaLengkap,
    'username' => $namaPengguna,
    'peran' => $peran,
];

try {
    catat_log($koneksi, (int) $idPengguna, 'login', 'pengguna', (int) $idPengguna, 'Login berhasil');
} catch (Throwable $exception) {
    error_log('Gagal mencatat log login: ' . $exception->getMessage());
}

$destinations = [
    'admin'   => '../../public/admin/dashboard.php',
    'sales'   => '../../public/sales/registrasi.php',
    'teknisi' => '../../public/teknisi/tugas.php',
];
header('Location: ' . ($destinations[$peran] ?? '../../public/login.php'));
exit;
