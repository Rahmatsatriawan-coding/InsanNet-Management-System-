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
$redamanRaw = trim((string) ($_POST['redaman_dbm'] ?? ($_POST['redaman'] ?? '')));
$portOdp    = trim((string) ($_POST['port_odp'] ?? ''));
$snOnu      = trim((string) ($_POST['sn_onu'] ?? ''));
$catatan    = trim((string) ($_POST['catatan'] ?? ''));

$redaman = $redamanRaw === '' ? false : filter_var($redamanRaw, FILTER_VALIDATE_FLOAT);
$validRedaman = $redaman !== false && is_finite($redaman) && $redaman >= -40 && $redaman <= 0;

if ($idTiket === false || $idTiket === null || $idTiket < 1
    || !$validRedaman
    || !form_text_length_valid($portOdp, 10)
    || !form_text_length_valid($snOnu, 50)
    || !form_text_length_valid($catatan, 2000)) {
    redirect_form_result('invalid', $fallback);
}

$redamanDb = round((float) $redaman, 2);
$portOdpDb = $portOdp === '' ? null : $portOdp;
$snOnuDb   = $snOnu === '' ? null : $snOnu;
$catatanDb = $catatan === '' ? null : $catatan;

// Pastikan tiket ada, milik teknisi yang login, dan belum memiliki laporan
$stmtTiket = $koneksi->prepare(
    'SELECT id_tiket, id_pelanggan, id_petugas, jenis_tiket, status_tiket
     FROM tiket
     WHERE id_tiket = ?
     LIMIT 1'
);
if (!$stmtTiket) {
    redirect_form_result('error', $fallback);
}
$stmtTiket->bind_param('i', $idTiket);
$stmtTiket->execute();
$tiket = $stmtTiket->get_result()->fetch_assoc();
$stmtTiket->close();

if (!$tiket) {
    redirect_form_result('not_found', $fallback);
}

if ((int) ($tiket['id_petugas'] ?? 0) !== $idTeknisi) {
    http_response_code(403);
    exit('403 - Anda tidak memiliki akses untuk mengirim laporan tiket ini.');
}

if ($tiket['status_tiket'] === 'completed') {
    redirect_form_result('already_completed', $fallback);
}

$stmtCek = $koneksi->prepare('SELECT id_laporan FROM laporan_teknis WHERE id_tiket = ? LIMIT 1');
if (!$stmtCek) {
    redirect_form_result('error', $fallback);
}
$stmtCek->bind_param('i', $idTiket);
$stmtCek->execute();
$sudahAda = $stmtCek->get_result()->fetch_assoc();
$stmtCek->close();

if ($sudahAda) {
    redirect_form_result('duplicate_report', $fallback);
}

function proses_upload_foto_laporan(?array $file, string $uploadDir): ?string
{
    if ($file === null || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new DomainException('upload_too_large');
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new DomainException('upload_error');
    }

    $maxBytes = 2 * 1024 * 1024;
    if ((int) $file['size'] > $maxBytes) {
        throw new DomainException('upload_too_large');
    }

    $ekstensiAsli      = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $ekstensiDiizinkan = ['jpg', 'jpeg', 'png'];
    if (!in_array($ekstensiAsli, $ekstensiDiizinkan, true)) {
        throw new DomainException('upload_invalid_type');
    }

    $tmpPath = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmpPath)) {
        throw new DomainException('upload_error');
    }

    // Validasi MIME type dari isi file, bukan dari nama/header browser
    $mimeType      = mime_content_type($tmpPath);
    $mimeDiizinkan = ['image/jpeg', 'image/png'];
    if (!in_array($mimeType, $mimeDiizinkan, true)) {
        throw new DomainException('upload_invalid_type');
    }

    $pemetaanMime = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png'  => ['png'],
    ];
    if (!in_array($ekstensiAsli, $pemetaanMime[$mimeType] ?? [], true)) {
        throw new DomainException('upload_invalid_type');
    }

    if (!is_dir($uploadDir)) {
        throw new DomainException('upload_error');
    }

    // Nama file acak agar tidak bentrok dan tidak memakai nama asli pengguna
    $namaAcak   = bin2hex(random_bytes(16)) . '.' . $ekstensiAsli;
    $pathTujuan = $uploadDir . $namaAcak;

    if (!move_uploaded_file($tmpPath, $pathTujuan)) {
        throw new DomainException('upload_error');
    }

    return $namaAcak;
}

$uploadDir     = dirname(__DIR__, 2) . '/public/uploads/';
$uploadedFiles = [];
$fotoModem     = null;
$fotoSpeedtest = null;

try {
    $fotoModem = proses_upload_foto_laporan($_FILES['foto_modem'] ?? null, $uploadDir);
    if ($fotoModem !== null) {
        $uploadedFiles[] = $uploadDir . $fotoModem;
    }

    $fotoSpeedtest = proses_upload_foto_laporan($_FILES['foto_speedtest'] ?? null, $uploadDir);
    if ($fotoSpeedtest !== null) {
        $uploadedFiles[] = $uploadDir . $fotoSpeedtest;
    }

    form_transaction($koneksi, function () use (
        $koneksi,
        $idTeknisi,
        $idTiket,
        $redamanDb,
        $portOdpDb,
        $snOnuDb,
        $fotoModem,
        $fotoSpeedtest,
        $catatanDb
    ): void {
        $stmtLock = $koneksi->prepare(
            'SELECT id_tiket, id_pelanggan, id_petugas, status_tiket FROM tiket WHERE id_tiket = ? LIMIT 1 FOR UPDATE'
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

        if ($tiketLock['status_tiket'] === 'completed') {
            throw new DomainException('already_completed');
        }

        if ($portOdpDb !== null) {
            $idPelangganTiket = (int) $tiketLock['id_pelanggan'];
            $stmtPelOdp = $koneksi->prepare('SELECT id_odp FROM pelanggan WHERE id_pelanggan = ? LIMIT 1');
            $stmtPelOdp->bind_param('i', $idPelangganTiket);
            $stmtPelOdp->execute();
            $pelOdp = $stmtPelOdp->get_result()->fetch_assoc();
            $stmtPelOdp->close();

            $idOdpPelanggan = isset($pelOdp['id_odp']) ? (int) $pelOdp['id_odp'] : 0;
            if ($idOdpPelanggan > 0) {
                $stmtPort = $koneksi->prepare(
                    "SELECT lt.id_laporan
                     FROM laporan_teknis lt
                     JOIN tiket t ON t.id_tiket = lt.id_tiket
                     JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
                     WHERE p.id_odp = ?
                       AND p.id_pelanggan <> ?
                       AND p.status_pelanggan IN ('disetujui', 'penjadwalan', 'aktif', 'isolir')
                       AND UPPER(lt.port_odp) = UPPER(?)
                     LIMIT 1"
                );
                $stmtPort->bind_param('iis', $idOdpPelanggan, $idPelangganTiket, $portOdpDb);
                $stmtPort->execute();
                $portTerpakai = $stmtPort->get_result()->fetch_assoc();
                $stmtPort->close();

                if ($portTerpakai) {
                    throw new DomainException('port_in_use');
                }
            }
        }

        $stmtCekUlang = $koneksi->prepare('SELECT id_laporan FROM laporan_teknis WHERE id_tiket = ? LIMIT 1');
        if (!$stmtCekUlang) {
            throw new RuntimeException('Gagal memeriksa duplikasi laporan.');
        }
        $stmtCekUlang->bind_param('i', $idTiket);
        $stmtCekUlang->execute();
        $duplikat = $stmtCekUlang->get_result()->fetch_assoc();
        $stmtCekUlang->close();

        if ($duplikat) {
            throw new DomainException('duplicate_report');
        }

        $stmtInsert = $koneksi->prepare(
            'INSERT INTO laporan_teknis
             (id_tiket, redaman_dbm, port_odp, sn_onu, foto_modem, foto_speedtest, catatan)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmtInsert) {
            throw new RuntimeException('Gagal menyiapkan penyimpanan laporan teknis.');
        }
        $stmtInsert->bind_param(
            'idsssss',
            $idTiket,
            $redamanDb,
            $portOdpDb,
            $snOnuDb,
            $fotoModem,
            $fotoSpeedtest,
            $catatanDb
        );
        if (!$stmtInsert->execute()) {
            $stmtInsert->close();
            throw new RuntimeException('Gagal menyimpan laporan teknis.');
        }
        $idLaporanBaru = (int) $koneksi->insert_id;
        $stmtInsert->close();

        catat_log(
            $koneksi,
            $idTeknisi,
            'simpan_laporan_teknis',
            'laporan_teknis',
            $idLaporanBaru,
            'Menyimpan laporan teknis untuk tiket #' . $idTiket . ' (redaman: ' . $redamanDb . ' dBm)'
        );
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    foreach ($uploadedFiles as $path) {
        if (file_exists($path)) {
            @unlink($path);
        }
    }
    if ($exception->getMessage() === 'forbidden') {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses untuk mengirim laporan tiket ini.');
    }
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    foreach ($uploadedFiles as $path) {
        if (file_exists($path)) {
            @unlink($path);
        }
    }
    redirect_form_result('error', $fallback);
}
