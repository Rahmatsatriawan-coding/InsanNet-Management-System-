<?php

date_default_timezone_set('Asia/Jakarta');

if (session_status() !== PHP_SESSION_ACTIVE) {
    $httpsEnabled = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $httpsEnabled,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function clear_auth_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        $sameSite = (string) ($cookie['samesite'] ?? '');
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $cookie['path'] ?? '/',
            'domain' => $cookie['domain'] ?? '',
            'secure' => (bool) ($cookie['secure'] ?? false),
            'httponly' => (bool) ($cookie['httponly'] ?? true),
            'samesite' => $sameSite !== '' ? $sameSite : 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function sync_authenticated_user(): void
{
    static $syncedUserId = null;

    $userId = (int) ($_SESSION['user']['id_pengguna'] ?? 0);
    if ($userId < 1) {
        header('Location: ' . public_base_path() . '/login.php');
        exit;
    }

    if ($syncedUserId === $userId) {
        return;
    }

    global $koneksi;
    if (!($koneksi instanceof mysqli)) {
        require_once dirname(__DIR__) . '/config/database.php';
    }

    try {
        $stmt = $koneksi->prepare(
            'SELECT id_pengguna, nama_lengkap, username, peran, status_aktif
             FROM pengguna
             WHERE id_pengguna = ?
             LIMIT 1'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Gagal memverifikasi sesi pengguna: ' . $exception->getMessage());
        http_response_code(500);
        exit('500 - Gagal memverifikasi sesi pengguna.');
    }

    if (!$user || (int) $user['status_aktif'] !== 1) {
        clear_auth_session();
        header('Location: ' . public_base_path() . '/login.php?error=1');
        exit;
    }

    $_SESSION['user'] = [
        'id_pengguna' => (int) $user['id_pengguna'],
        'nama_lengkap' => $user['nama_lengkap'],
        'username' => $user['username'],
        'peran' => $user['peran'],
    ];
    $syncedUserId = $userId;
}

function require_login(): void
{
    if (empty($_SESSION['user']['id_pengguna'])) {
        header('Location: ' . public_base_path() . '/login.php');
        exit;
    }

    sync_authenticated_user();
}

function project_base_path(): string
{
    $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('~^(.*?)/(?:public|app)(?:/|$)~', $scriptPath, $matches)) {
        return $matches[1];
    }

    return '';
}

function public_base_path(): string
{
    return project_base_path() . '/public';
}

function require_role(string ...$allowedRoles): void
{
    require_login();

    $role = $_SESSION['user']['peran'] ?? '';
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        exit('403 - Anda tidak memiliki hak akses untuk halaman ini.');
    }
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
    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !is_string($sessionToken)
        || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
        http_response_code(403);
        exit('403 - Token formulir tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function escape_html(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
