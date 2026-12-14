<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('teknisi');
require_form_post();
verify_csrf_token();

$fallback   = public_base_path() . '/teknisi/tugas.php';
$idTeknisi  = (int) (
    $_SESSION['user']['id_pengguna']
    ?? $_SESSION['user']['id_user']
    ?? $_SESSION['user']['id']
    ?? 0
);
$idTiket    = filter_var($_POST['id_tiket'] ?? ($_POST['id'] ?? null), FILTER_VALIDATE_INT);
$statusBaru = strtolower(trim((string) ($_POST['status_tiket'] ?? ($_POST['status'] ?? ''))));

$statusDiizinkan = ['terjadwal', 'menuju_lokasi', 'proses', 'selesai'];

if ($idTeknisi < 1) {
    http_response_code(403);
    exit('403 - Sesi teknisi tidak valid.');
}

if ($idTiket === false || $idTiket === null || $idTiket < 1 || !in_array($statusBaru, $statusDiizinkan, true)) {
    redirect_form_result('invalid', $fallback);
}

$stmtCek = $koneksi->prepare(
    'SELECT id_tiket, id_petugas, status_tiket
     FROM tiket
     WHERE id_tiket = ?
     LIMIT 1'
);
if (!$stmtCek) {
    redirect_form_result('error', $fallback);
}
$stmtCek->bind_param('i', $idTiket);
$stmtCek->execute();
$tiket = $stmtCek->get_result()->fetch_assoc();
$stmtCek->close();

if (!$tiket) {
    redirect_form_result('not_found', $fallback);
}

if ((int) ($tiket['id_petugas'] ?? 0) !== $idTeknisi) {
    http_response_code(403);
    exit('403 - Anda tidak memiliki akses untuk mengubah status tiket ini.');
}

try {
    form_transaction($koneksi, function () use ($koneksi, $idTeknisi, $idTiket, $statusBaru): void {
        $stmtLock = $koneksi->prepare(
            'SELECT id_tiket, id_petugas, status_tiket
             FROM tiket
             WHERE id_tiket = ?
             LIMIT 1 FOR UPDATE'
        );
        if (!$stmtLock) {
            throw new RuntimeException('Gagal mengunci data tiket.');
        }
        $stmtLock->bind_param('i', $idTiket);
        $stmtLock->execute();
        $tiketLock = $stmtLock->get_result()->fetch_assoc();
        $stmtLock->close();

        if (!$tiketLock || (int) ($tiketLock['id_petugas'] ?? 0) !== $idTeknisi) {
            throw new DomainException('forbidden');
        }

        $stmtUpdate = $koneksi->prepare(
            'UPDATE tiket
             SET status_tiket = ?
             WHERE id_tiket = ?
             LIMIT 1'
        );
        if (!$stmtUpdate) {
            throw new RuntimeException('Gagal menyiapkan pembaruan status tiket.');
        }
        $stmtUpdate->bind_param('si', $statusBaru, $idTiket);
        if (!$stmtUpdate->execute()) {
            $stmtUpdate->close();
            throw new RuntimeException('Gagal memperbarui status tiket.');
        }
        $stmtUpdate->close();

        catat_log(
            $koneksi,
            $idTeknisi,
            'update_status_tiket',
            'tiket',
            $idTiket,
            'Mengubah status tiket #' . $idTiket . ' menjadi ' . $statusBaru
        );
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    if ($exception->getMessage() === 'forbidden') {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses untuk mengubah status tiket ini.');
    }
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    redirect_form_result('error', $fallback);
}