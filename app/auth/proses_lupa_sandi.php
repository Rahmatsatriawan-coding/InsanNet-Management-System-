<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../public/lupa-sandi.php');
    exit;
}

if (function_exists('csrf_token') && isset($_POST['csrf_token'])) {
    $sessionCsrf = (string) ($_SESSION['csrf_token'] ?? '');
    $postCsrf    = (string) ($_POST['csrf_token'] ?? '');
    if ($sessionCsrf !== '' && !hash_equals($sessionCsrf, $postCsrf)) {
        header('Location: ../../public/lupa-sandi.php?sent=1');
        exit;
    }
}

$identitas = trim((string) ($_POST['identitas'] ?? ''));
if ($identitas === '') {
    header('Location: ../../public/lupa-sandi.php?sent=1');
    exit;
}

function dapatkan_pdo(): ?PDO
{
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        return $GLOBALS['pdo'];
    }
    if (function_exists('get_pdo')) {
        $conn = get_pdo();
        if ($conn instanceof PDO) {
            return $conn;
        }
    }
    if (function_exists('db')) {
        $conn = db();
        if ($conn instanceof PDO) {
            return $conn;
        }
    }
    return null;
}

function cari_pengguna_reset(?PDO $pdo, string $identitas): ?array
{
    if (!$pdo instanceof PDO) {
        return null;
    }

    $sql = 'SELECT id_pengguna, nama_lengkap, username, email, status_aktif
            FROM pengguna
            WHERE (username = :id_user OR email = :id_email)
              AND status_aktif = 1
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id_user'  => $identitas,
        ':id_email' => $identitas,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

function simpan_token_reset(?PDO $pdo, int $idPengguna, string $tokenHash, string $expiredAt): void
{
    if (!$pdo instanceof PDO) {
        return;
    }

    $sql = 'INSERT INTO reset_sandi (id_pengguna, token_hash, expired_at, created_at)
            VALUES (:id_pengguna, :token_hash, :expired_at, NOW())';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id_pengguna' => $idPengguna,
        ':token_hash'  => $tokenHash,
        ':expired_at'  => $expiredAt,
    ]);
}

function kirim_email_reset(string $tujuanEmail, string $namaUser, string $resetUrl): bool
{
    if (!filter_var($tujuanEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $subjek = 'Atur Ulang Kata Sandi - InsanNet';
    $pesan = "Halo {$namaUser},\n\n"
           . "Kami menerima permintaan untuk mengatur ulang kata sandi akun InsanNet Anda.\n"
           . "Silakan buka tautan berikut (berlaku 60 menit):\n"
           . "{$resetUrl}\n\n"
           . "Jika Anda tidak merasa meminta pengaturan ulang kata sandi, abaikan email ini.";

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: InsanNet <no-reply@insannet.local>',
        'X-Mailer: PHP/' . PHP_VERSION,
    ];

    return @mail($tujuanEmail, $subjek, $pesan, implode("\r\n", $headers));
}

function bangun_reset_url(string $plainToken): string
{
    $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host       = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseDir    = preg_replace('#/app/auth/[^/]+$#', '', $scriptName) ?: '';

    return $scheme . '://' . $host . $baseDir . '/public/reset-sandi.php?token=' . urlencode($plainToken);
}

try {
    $pdo  = dapatkan_pdo();
    $user = cari_pengguna_reset($pdo, $identitas);

    if ($user !== null && !empty($user['email'])) {
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash  = hash('sha256', $plainToken);
        $expiredAt  = date('Y-m-d H:i:s', time() + 3600);

        simpan_token_reset($pdo, (int) $user['id_pengguna'], $tokenHash, $expiredAt);

        $resetUrl = bangun_reset_url($plainToken);
        $namaUser = (string) ($user['nama_lengkap'] ?: $user['username'] ?: 'Pengguna');
        kirim_email_reset((string) $user['email'], $namaUser, $resetUrl);
    }
} catch (Throwable $e) {
    error_log('proses_lupa_sandi error: ' . $e->getMessage());
}

header('Location: ../../public/lupa-sandi.php?sent=1');
exit;