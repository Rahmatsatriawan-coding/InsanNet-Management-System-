<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 - Script ini hanya dapat dijalankan melalui PHP CLI.');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';

$periode = trim((string) ($argv[1] ?? ''));
if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periode, $matches)
    || !checkdate((int) $matches[2], 1, (int) $matches[1])) {
    fwrite(STDERR, "Penggunaan: php app/tagihan/buat_bulanan.php YYYY-MM\n");
    fwrite(STDERR, "Error: Parameter periode tidak valid. Gunakan format YYYY-MM (contoh: 2026-12).\n");
    exit(1);
}

$jatuhTempo     = $periode . '-10';
$kodePeriode    = str_replace('-', '', $periode);
$statusAktif    = 'aktif';
$statusTagihan  = 'belum_bayar';

$stmtPelanggan = $koneksi->prepare(
    'SELECT p.id_pelanggan, pk.harga_bulanan
     FROM pelanggan p
     JOIN paket pk ON pk.id_paket = p.id_paket
     WHERE p.status_pelanggan = ?
     ORDER BY p.id_pelanggan ASC'
);
if (!$stmtPelanggan) {
    fwrite(STDERR, "Error: Gagal menyiapkan query pelanggan aktif.\n");
    exit(1);
}

$stmtPelanggan->bind_param('s', $statusAktif);
$stmtPelanggan->execute();
$daftarPelanggan = $stmtPelanggan->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtPelanggan->close();

$jumlahAktif    = count($daftarPelanggan);
$jumlahBaru     = 0;
$jumlahDilewati = 0;
$jumlahGagal    = 0;

$stmtCek = $koneksi->prepare(
    'SELECT id_tagihan FROM tagihan WHERE id_pelanggan = ? AND periode = ? LIMIT 1'
);
$stmtInsert = $koneksi->prepare(
    'INSERT INTO tagihan (id_pelanggan, no_invoice, periode, jumlah_tagihan, jatuh_tempo, status_tagihan)
     VALUES (?, ?, ?, ?, ?, ?)'
);

if (!$stmtCek || !$stmtInsert) {
    fwrite(STDERR, "Error: Gagal menyiapkan statement pembuatan tagihan.\n");
    exit(1);
}

foreach ($daftarPelanggan as $pelanggan) {
    $idPelanggan = (int) $pelanggan['id_pelanggan'];
    $nominal     = number_format((float) $pelanggan['harga_bulanan'], 2, '.', '');
    $noInvoice   = sprintf('INV-%s-%05d', $kodePeriode, $idPelanggan);

    try {
        $stmtCek->bind_param('is', $idPelanggan, $periode);
        $stmtCek->execute();
        $sudahAda = $stmtCek->get_result()->fetch_assoc();

        if ($sudahAda) {
            $jumlahDilewati++;
            continue;
        }

        $stmtInsert->bind_param(
            'isssss',
            $idPelanggan,
            $noInvoice,
            $periode,
            $nominal,
            $jatuhTempo,
            $statusTagihan
        );
        $stmtInsert->execute();

        if ($stmtInsert->affected_rows === 1) {
            $jumlahBaru++;
        } else {
            $jumlahDilewati++;
        }
    } catch (mysqli_sql_exception $exception) {
        if ((int) $exception->getCode() === 1062) {
            $jumlahDilewati++;
        } else {
            $jumlahGagal++;
        }
    }
}

$stmtCek->close();
$stmtInsert->close();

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
            'Pembuatan tagihan periode %s | Pelanggan aktif: %d | Baru: %d | Dilewati: %d | Gagal: %d',
            $periode,
            $jumlahAktif,
            $jumlahBaru,
            $jumlahDilewati,
            $jumlahGagal
        );
        try {
            catat_log(
                $koneksi,
                (int) $rowAdmin['id_pengguna'],
                'buat_tagihan_bulanan',
                'tagihan',
                null,
                $detailLog
            );
        } catch (Throwable $exception) {
            fwrite(STDERR, "Peringatan: Gagal mencatat log aktivitas.\n");
        }
    }
}

echo "Periode: {$periode}\n";
echo "Pelanggan aktif: {$jumlahAktif}\n";
echo "Tagihan baru: {$jumlahBaru}\n";
echo "Tagihan dilewati: {$jumlahDilewati}\n";
echo "Gagal: {$jumlahGagal}\n";

exit($jumlahGagal > 0 ? 1 : 0);
