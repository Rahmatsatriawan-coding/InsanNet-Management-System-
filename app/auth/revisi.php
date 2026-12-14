<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

if (file_exists(__DIR__ . '/../includes/catat_log.php')) {
    require_once __DIR__ . '/../includes/catat_log.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../public/login.php');
    exit;
}

// Validasi CSRF token bawaan auth.php
verify_csrf_token();

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '' || $password === '') {
    header('Location: ../../public/login.php?error=1');
    exit;
}

try {
    $sql = "SELECT id_pengguna, nama_lengkap, username, password_hash, peran, status_aktif
            FROM pengguna
            WHERE username = ?
            LIMIT 1";
    $stmt = $koneksi->prepare($sql);

    if (!$stmt) {
        throw new Exception('Gagal menyiapkan query: ' . $koneksi->error);
    }

    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$user) {
        header('Location: ../../public/login.php?error=1');
        exit;
    }

    $isAktif = (int) ($user['status_aktif'] ?? 0) === 1;
    $storedPassword = (string) ($user['password_hash'] ?? '');

    // Mendukung password yang sudah di-hash maupun plain text di seed
    $info = password_get_info($storedPassword);
    $passwordValid = !empty($info['algo'])
        ? password_verify($password, $storedPassword)
        : hash_equals($storedPassword, $password);

    if (!$isAktif || !$passwordValid) {
        header('Location: ../../public/login.php?error=1');
        exit;
    }

    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id_pengguna'  => (int) $user['id_pengguna'],
        'nama_lengkap' => $user['nama_lengkap'] ?: $user['username'],
        'nama'         => $user['nama_lengkap'] ?: $user['username'],
        'username'     => $user['username'],
        'peran'        => strtolower(trim($user['peran'] ?? '')),
    ];

    if (function_exists('catat_log')) {
        try {
            // Sesuaikan argumen jika catat_log() Anda menerima parameter berbeda
            catat_log(
                $koneksi,
                $_SESSION['user']['id_pengguna'],
                'login',
                'pengguna',
                $_SESSION['user']['id_pengguna'],
                'Pengguna berhasil masuk ke sistem'
            );
        } catch (Throwable $logError) {
            error_log('Gagal mencatat log login: ' . $logError->getMessage());
        }
    }

    $tujuan = [
        'admin'   => '../../public/admin/dashboard.php',
        'sales'   => '../../public/sales/dashboard.php',
        'teknisi' => file_exists(__DIR__ . '/../../public/teknisi/dashboard.php')
            ? '../../public/teknisi/dashboard.php'
            : '../../public/teknisi/tugas.php',
    ];

    $peran = $_SESSION['user']['peran'];
    if (!isset($tujuan[$peran])) {
        $_SESSION = [];
        session_destroy();
        header('Location: ../../public/login.php?error=1');
        exit;
    }

    header('Location: ' . $tujuan[$peran]);
    exit;
} catch (Throwable $e) {
    error_log('Error proses_login.php: ' . $e->getMessage());
    header('Location: ../../public/login.php?error=1');
    exit;
}