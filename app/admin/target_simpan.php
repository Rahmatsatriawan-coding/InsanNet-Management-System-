<?php
// Admin mengatur target pendaftaran sales per periode (tabel target_sales).
// Memerlukan unique key (id_sales, periode) agar ON DUPLICATE KEY UPDATE berfungsi.
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../config/database.php';

const HALAMAN_TARGET = '../../public/admin/target.php';

function kembali_target(string $pesan = 'ok'): void
{
    header('Location: ' . HALAMAN_TARGET . '?' . $pesan);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kembali_target('error=metode');
}

verify_csrf_token();

$idSales   = filter_input(INPUT_POST, 'id_sales', FILTER_VALIDATE_INT);
$periode   = trim((string) ($_POST['periode'] ?? ''));
$targetRaw = trim((string) ($_POST['target'] ?? ''));

if ($idSales === false || $idSales === null || $idSales <= 0) {
    kembali_target('error=sales');
}
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
    kembali_target('error=periode');
}
if (!ctype_digit($targetRaw)) {
    kembali_target('error=target');
}
$targetPendaftaran = (int) $targetRaw;

// Pastikan yang dipilih memang sales yang aktif
$cek = $koneksi->prepare(
    "SELECT id_pengguna FROM pengguna
     WHERE id_pengguna = ? AND peran = 'sales' AND status_aktif = 1
     LIMIT 1"
);
$cek->bind_param('i', $idSales);
$cek->execute();
$adaSales = $cek->get_result()->fetch_assoc();
$cek->close();

if (!$adaSales) {
    kembali_target('error=sales');
}

$koneksi->begin_transaction();
try {
    $stmt = $koneksi->prepare(
        'INSERT INTO target_sales (id_sales, periode, target_pendaftaran)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE target_pendaftaran = VALUES(target_pendaftaran)'
    );
    $stmt->bind_param('isi', $idSales, $periode, $targetPendaftaran);
    $stmt->execute();
    $stmt->close();

    // Catat ke log_aktivitas sesuai kolom schema.sql
    $aksi    = 'atur_target_sales';
    $tabel   = 'target_sales';
    $detail  = 'Target ' . $targetPendaftaran . ' untuk periode ' . $periode;
    $ip      = $_SERVER['REMOTE_ADDR'] ?? null;
    $idAdmin = (int) $_SESSION['user']['id_pengguna'];

    $log = $koneksi->prepare(
        'INSERT INTO log_aktivitas (id_pengguna, aksi, tabel_terkait, id_data, detail, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $log->bind_param('ississ', $idAdmin, $aksi, $tabel, $idSales, $detail, $ip);
    $log->execute();
    $log->close();

    $koneksi->commit();
    kembali_target('ok=1');
} catch (Throwable $e) {
    $koneksi->rollback();
    kembali_target('error=simpan');
}