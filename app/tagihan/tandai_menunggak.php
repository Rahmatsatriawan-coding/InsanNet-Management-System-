<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 - Script ini hanya dapat dijalankan melalui PHP CLI.');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';

$statusBaru    = 'terlambat';
$statusAwal    = 'belum_bayar';
$tanggalAcuan  = date('Y-m-d');

$stmt = $koneksi->prepare(
    'UPDATE tagihan
     SET status_tagihan = ?
     WHERE status_tagihan = ? AND jatuh_tempo < ?'
);
if (!$stmt) {
    fwrite(STDERR, "Error: Gagal menyiapkan query penandaan tagihan terlambat.\n");
    exit(1);
}

$stmt->bind_param('sss', $statusBaru, $statusAwal, $tanggalAcuan);
if (!$stmt->execute()) {
    $stmt->close();
    fwrite(STDERR, "Error: Gagal memperbarui status tagihan terlambat.\n");
    exit(1);
}

$jumlahDiperbarui = (int) $stmt->affected_rows;
$stmt->close();

// Ambil identitas admin aktif dari tabel pengguna untuk pencatatan log CLI
$stmtAdmin = $koneksi->prepare(
    'SELECT id_pengguna FROM pengguna WHERE peran = ? AND status_aktif = 1 ORDER BY id_pengguna ASC LIMIT 1'
);
if ($stmtAdmin) {
    $peranAdmin = 'admin';
    $stmtAdmin->bind_param('s', $peranAdmin);
    $stmtAdmin->execute();
    $rowAdmin = $stmtAdmin->get_result()->fetch_assoc();
    $stmtAdmin->close();

    if ($rowAdmin) {
        $detailLog = sprintf(
            'Penandaan tagihan jatuh tempo (< %s) menjadi terlambat | Diperbarui: %d',
            $tanggalAcuan,
            $jumlahDiperbarui
        );
        try {
            catat_log(
                $koneksi,
                (int) $rowAdmin['id_pengguna'],
                'tandai_tagihan_terlambat',
                'tagihan',
                null,
                $detailLog
            );
        } catch (Throwable $exception) {
            fwrite(STDERR, "Peringatan: Gagal mencatat log aktivitas.\n");
        }
    }
}

echo "Tanggal acuan: {$tanggalAcuan}\n";
echo "Tagihan diperbarui menjadi terlambat: {$jumlahDiperbarui}\n";
exit(0);
