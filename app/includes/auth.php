<?php
// Sesi, token CSRF, dan pengecekan login/peran. Di-include oleh semua halaman.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(): void
{
    $kirim  = $_POST['csrf_token'] ?? '';
    $simpan = $_SESSION['csrf_token'] ?? '';
    if (!is_string($kirim) || $simpan === '' || !hash_equals($simpan, $kirim)) {
        http_response_code(403);
        exit('403 - Token formulir tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function sudah_login(): bool
{
    return !empty($_SESSION['user']['id_pengguna']);
}

// Alamat login absolut, dihitung dari lokasi skrip (aman untuk folder mana pun).
function url_login(): string
{
    $skrip = $_SERVER['SCRIPT_NAME'] ?? '';
    $pos   = strpos($skrip, '/public/');
    $dasar = $pos !== false ? substr($skrip, 0, $pos + strlen('/public/')) : '/';
    return $dasar . 'login.php';
}

// Dipanggil di baris pertama halaman terproteksi.
// Menerima satu peran ('admin') atau daftar (['admin', 'sales']).
function require_role($roles): void
{
    if (!sudah_login()) {
        header('Location: ' . url_login());
        exit;
    }
    $roles = (array) $roles;
    if (!in_array($_SESSION['user']['peran'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('403 - Akses ditolak.');
    }
}
function public_base_path(): string
{
    $skrip = $_SERVER['SCRIPT_NAME'] ?? '';
    $pos   = strpos($skrip, '/public/');
    if ($pos !== false) {
        return substr($skrip, 0, $pos + strlen('/public'));
    }

    // Jika diakses dari dalam folder proyek (misal /InsanNet-GitHub-Review/app/...)
    $dasar = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $posApp = strpos($dasar, '/app');
    if ($posApp !== false) {
        return substr($dasar, 0, $posApp) . '/public';
    }

    return '/public';
}