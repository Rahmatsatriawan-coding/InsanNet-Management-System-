<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('teknisi');
require_form_post();
verify_csrf_token();

$fallback   = public_base_path() . '/teknisi/tugas.php';
$idTeknisi  = (int) $_SESSION['user']['id_pengguna'];
$idTiket    = filter_var($_POST['id_tiket'] ?? ($_POST['id'] ?? null), FILTER_VALIDATE_INT);
$statusBaru = strtolower(trim((string) ($_POST['status_tiket'] ?? ($_POST['status'] ?? ''))));
$catatan    = trim((string) ($_POST['catatan'] ?? ''));

if ($idTiket === false || $idTiket === null || $idTiket < 1
    || !in_array($statusBaru, ['process', 'pending', 'completed'], true)
    || !form_text_length_valid($catatan, 1000)) {
    redirect_form_result('invalid', $fallback);
}

try {
    form_transaction($koneksi, function () use ($koneksi, $idTeknisi, $idTiket, $statusBaru, $catatan): void {
        $stmtTiket = $koneksi->prepare(
            'SELECT id_tiket, id_pelanggan, id_petugas, jenis_tiket, status_tiket
             FROM tiket
             WHERE id_tiket = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$stmtTiket) {
            throw new RuntimeException('Gagal menyiapkan query tiket.');
        }
        $stmtTiket->bind_param('i', $idTiket);
        $stmtTiket->execute();
        $tiket = $stmtTiket->get_result()->fetch_assoc();
        $stmtTiket->close();

        if (!$tiket) {
            throw new DomainException('not_found');
        }

        // Pastikan tiket milik teknisi yang sedang login
        if ((int) ($tiket['id_petugas'] ?? 0) !== $idTeknisi) {
            throw new DomainException('forbidden');
        }

        if ($tiket['status_tiket'] === 'completed') {
            throw new DomainException('already_completed');
        }

        $transisiDiizinkan = [
            'terjadwal' => ['process'],
            'process'   => ['pending', 'completed'],
            'pending'   => ['process'],
        ];
        if (!in_array($statusBaru, $transisiDiizinkan[$tiket['status_tiket']] ?? [], true)) {
            throw new DomainException('invalid_status');
        }

        // Tiket instalasi dan perbaikan wajib memiliki laporan teknis sebelum completed
        if ($statusBaru === 'completed'
            && in_array($tiket['jenis_tiket'], ['instalasi', 'perbaikan'], true)) {
            $stmtLaporan = $koneksi->prepare(
                'SELECT id_laporan FROM laporan_teknis WHERE id_tiket = ? LIMIT 1'
            );
            if (!$stmtLaporan) {
                throw new RuntimeException('Gagal memeriksa laporan teknis.');
            }
            $stmtLaporan->bind_param('i', $idTiket);
            $stmtLaporan->execute();
            $laporan = $stmtLaporan->get_result()->fetch_assoc();
            $stmtLaporan->close();

            if (!$laporan) {
                throw new DomainException('report_required');
            }
        }

        $stmtUpdateTiket = $koneksi->prepare(
            'UPDATE tiket
             SET status_tiket = ?
             WHERE id_tiket = ? AND id_petugas = ?'
        );
        if (!$stmtUpdateTiket) {
            throw new RuntimeException('Gagal menyiapkan update status tiket.');
        }
        $stmtUpdateTiket->bind_param('sii', $statusBaru, $idTiket, $idTeknisi);
        $stmtUpdateTiket->execute();
        $stmtUpdateTiket->close();

        if ($statusBaru === 'completed' && $tiket['jenis_tiket'] === 'instalasi') {
            $stmtUpdatePelanggan = $koneksi->prepare(
                'UPDATE pelanggan
                 SET status_pelanggan = ?,
                     tanggal_aktif = COALESCE(tanggal_aktif, CURDATE())
                 WHERE id_pelanggan = ?'
            );
            if (!$stmtUpdatePelanggan) {
                throw new RuntimeException('Gagal menyiapkan aktivasi pelanggan.');
            }
            $statusAktif = 'aktif';
            $idPelanggan = (int) $tiket['id_pelanggan'];
            $stmtUpdatePelanggan->bind_param('si', $statusAktif, $idPelanggan);
            $stmtUpdatePelanggan->execute();
            $stmtUpdatePelanggan->close();
        }

        $detail = 'Status tiket #' . $idTiket . ' (' . $tiket['jenis_tiket'] . ') diubah menjadi ' . $statusBaru;
        if ($catatan !== '') {
            $detail .= ' | Catatan: ' . $catatan;
        }
        catat_log($koneksi, $idTeknisi, 'ubah_status_tiket', 'tiket', $idTiket, $detail);
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    if ($exception->getMessage() === 'forbidden') {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses untuk mengubah tiket ini.');
    }
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    redirect_form_result('error', $fallback);
}
