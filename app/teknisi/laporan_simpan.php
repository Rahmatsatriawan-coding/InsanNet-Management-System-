<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('teknisi');
require_form_post();
verify_csrf_token();

$idTeknisi = (int) (
    $_SESSION['user']['id_pengguna']
    ?? $_SESSION['user']['id_user']
    ?? $_SESSION['user']['id']
    ?? 0
);

$idTiketRaw = $_POST['id_tiket'] ?? null;
$idTiket    = filter_var($idTiketRaw, FILTER_VALIDATE_INT);
$fallbackId = ($idTiket !== false && $idTiket !== null && $idTiket > 0) ? (int) $idTiket : 1;
$fallback   = public_base_path() . '/teknisi/data_teknis.php?id_tiket=' . $fallbackId;

if ($idTeknisi < 1) {
    http_response_code(403);
    exit('403 - Sesi teknisi tidak valid.');
}

if ($idTiket === false || $idTiket === null || $idTiket < 1) {
    redirect_form_result('invalid', $fallback);
}

$redamanRaw = trim((string) ($_POST['redaman_dbm'] ?? ''));
$redaman    = filter_var($redamanRaw, FILTER_VALIDATE_FLOAT);
$portOdp    = trim((string) ($_POST['port_odp'] ?? ''));
$snOnu      = trim((string) ($_POST['sn_onu'] ?? ''));
$catatan    = trim((string) ($_POST['catatan'] ?? ''));

if (
    $redaman === false
    || is_nan($redaman)
    || is_infinite($redaman)
    || $redaman < -40.0
    || $redaman > 0.0
    || $portOdp === ''
    || !form_text_length_valid($portOdp, 10)
    || $snOnu === ''
    || !form_text_length_valid($snOnu, 50)
) {
    redirect_form_result('invalid', $fallback);
}

$stmtTiket = $koneksi->prepare(
    'SELECT id_tiket, id_petugas
     FROM tiket
     WHERE id_tiket = ?
     LIMIT 1'
);
if (!$stmtTiket) {
    error_log('laporan_simpan prepare tiket gagal: ' . $koneksi->error);
    redirect_form_result('error', $fallback);
}
$stmtTiket->bind_param('i', $idTiket);
$stmtTiket->execute();
$tiketRow = $stmtTiket->get_result()->fetch_assoc();
$stmtTiket->close();

if (!$tiketRow) {
    redirect_form_result('not_found', $fallback);
}

$idPetugasTiket = (int) ($tiketRow['id_petugas'] ?? 0);
if ($idPetugasTiket > 0 && $idPetugasTiket !== $idTeknisi) {
    http_response_code(403);
    exit('403 - Anda tidak memiliki akses ke tiket ini.');
}

$stmtCekLap = $koneksi->prepare(
    'SELECT id_laporan
     FROM laporan_teknis
     WHERE id_tiket = ?
     LIMIT 1'
);
if ($stmtCekLap) {
    $stmtCekLap->bind_param('i', $idTiket);
    $stmtCekLap->execute();
    $adaLap = $stmtCekLap->get_result()->fetch_assoc();
    $stmtCekLap->close();
    if ($adaLap) {
        redirect_form_result('duplicate_report', $fallback);
    }
}

function simpan_foto_teknis(string $fieldName, string $prefix, string $targetDir): string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        throw new DomainException('invalid');
    }

    $file    = $_FILES[$fieldName];
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        throw new DomainException('upload_too_large');
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        throw new DomainException('upload_error');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        throw new DomainException('upload_error');
    }
    if ($size > 2 * 1024 * 1024) {
        throw new DomainException('upload_too_large');
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new DomainException('upload_error');
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $tmpName);
            finfo_close($finfo);
            if (is_string($detected)) {
                $mime = strtolower($detected);
            }
        }
    }
    if ($mime === '' && function_exists('exif_imagetype')) {
        $imgType = @exif_imagetype($tmpName);
        if ($imgType === IMAGETYPE_JPEG) {
            $mime = 'image/jpeg';
        } elseif ($imgType === IMAGETYPE_PNG) {
            $mime = 'image/png';
        }
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/jpg'  => 'jpg',
        'image/png'  => 'png',
    ];
    if (!isset($allowedMime[$mime])) {
        throw new DomainException('upload_invalid_type');
    }

    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true)) {
        throw new RuntimeException('Gagal membuat direktori upload: ' . $targetDir);
    }

    $ext      = $allowedMime[$mime];
    $randHex  = bin2hex(random_bytes(6));
    $fileName = $prefix . '_' . time() . '_' . $randHex . '.' . $ext;
    $destPath = rtrim($targetDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;

    if (!@move_uploaded_file($tmpName, $destPath)) {
        throw new RuntimeException('Gagal memindahkan berkas upload ke: ' . $destPath);
    }

    return 'uploads/' . $fileName;
}

function kolom_laporan_teknis(mysqli $koneksi): array
{
    $cols = [];
    $res = $koneksi->query('SHOW COLUMNS FROM `laporan_teknis`');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[strtolower((string) $row['Field'])] = (string) $row['Field'];
            }
        }
    }
    return $cols;
}

function status_tiket_selesai_valid(mysqli $koneksi): ?string
{
    $res = $koneksi->query("SHOW COLUMNS FROM `tiket` LIKE 'status_tiket'");
    if (!$res || $res->num_rows === 0) {
        return null;
    }
    $col = $res->fetch_assoc();
    $typeStr = (string) ($col['Type'] ?? '');

    if (stripos($typeStr, 'enum(') === 0) {
        preg_match_all("/'((?:\\\\'|[^'])*)'/", $typeStr, $matches);
        $allowed = array_map(
            static fn(string $v): string => strtolower(stripslashes($v)),
            $matches[1] ?? []
        );
        if (empty($allowed)) {
            return null;
        }
        foreach (['selesai', 'completed', 'done'] as $cand) {
            if (in_array($cand, $allowed, true)) {
                return $cand;
            }
        }
        return null;
    }

    return 'selesai';
}

$publicDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
$uploadDir = $publicDir . DIRECTORY_SEPARATOR . 'uploads';
$pathModem = null;
$pathSpeed = null;

try {
    $pathModem = simpan_foto_teknis('foto_modem', 'modem_tkt' . $idTiket, $uploadDir);
    $pathSpeed = simpan_foto_teknis('foto_speedtest', 'speed_tkt' . $idTiket, $uploadDir);

    $cols = kolom_laporan_teknis($koneksi);
    if (empty($cols)) {
        throw new RuntimeException('Tabel laporan_teknis tidak ditemukan atau tidak memiliki kolom.');
    }

    $redamanNum = (float) $redaman;
    $statusNext = status_tiket_selesai_valid($koneksi);

    form_transaction($koneksi, function () use (
        $koneksi,
        $cols,
        $idTeknisi,
        $idTiket,
        $redamanNum,
        $portOdp,
        $snOnu,
        $pathModem,
        $pathSpeed,
        $catatan,
        $statusNext
    ): void {
        $insertCols   = [];
        $placeholders = [];
        $types        = '';
        $params       = [];

        $addCol = static function (string $colKey, string $type, $val) use (&$cols, &$insertCols, &$placeholders, &$types, &$params): void {
            if (isset($cols[$colKey])) {
                $insertCols[]   = '`' . $cols[$colKey] . '`';
                $placeholders[] = '?';
                $types         .= $type;
                $params[]       = $val;
            }
        };

        $addCol('id_tiket', 'i', $idTiket);
        $addCol('id_petugas', 'i', $idTeknisi);
        $addCol('redaman_dbm', 'd', $redamanNum);
        $addCol('port_odp', 's', $portOdp);
        $addCol('sn_onu', 's', $snOnu);
        $addCol('foto_modem', 's', $pathModem);
        $addCol('foto_speedtest', 's', $pathSpeed);
        $addCol('catatan', 's', $catatan);

        if (isset($cols['created_at'])) {
            $insertCols[]   = '`' . $cols['created_at'] . '`';
            $placeholders[] = 'NOW()';
        }

        if (empty($insertCols)) {
            throw new RuntimeException('Tidak ada kolom yang cocok untuk INSERT laporan_teknis.');
        }

        $sqlIns = 'INSERT INTO `laporan_teknis` (' . implode(', ', $insertCols) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $stmtIns = $koneksi->prepare($sqlIns);
        if (!$stmtIns) {
            throw new RuntimeException('Prepare INSERT laporan_teknis gagal: ' . $koneksi->error);
        }

        if ($types !== '') {
            $stmtIns->bind_param($types, ...$params);
        }

        if (!$stmtIns->execute()) {
            $errMsg = $stmtIns->error;
            $stmtIns->close();
            throw new RuntimeException('Execute INSERT laporan_teknis gagal: ' . $errMsg);
        }
        $stmtIns->close();

        if ($statusNext !== null) {
            $stmtUpd = $koneksi->prepare(
                'UPDATE `tiket`
                 SET `status_tiket` = ?
                 WHERE `id_tiket` = ?
                 LIMIT 1'
            );
            if ($stmtUpd) {
                $stmtUpd->bind_param('si', $statusNext, $idTiket);
                if (!$stmtUpd->execute()) {
                    $errUpd = $stmtUpd->error;
                    $stmtUpd->close();
                    throw new RuntimeException('Execute UPDATE tiket gagal: ' . $errUpd);
                }
                $stmtUpd->close();
            }
        }

        catat_log(
            $koneksi,
            $idTeknisi,
            'simpan_laporan_teknis',
            'tiket',
            $idTiket,
            'Menyimpan data teknis tiket #' . $idTiket . ' (ODP: ' . $portOdp . ', ONU: ' . $snOnu . ')'
        );
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    if ($pathModem && is_file($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathModem))) {
        @unlink($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathModem));
    }
    if ($pathSpeed && is_file($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathSpeed))) {
        @unlink($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathSpeed));
    }
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    error_log('laporan_simpan error: ' . $exception->getMessage());
    if ($pathModem && is_file($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathModem))) {
        @unlink($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathModem));
    }
    if ($pathSpeed && is_file($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathSpeed))) {
        @unlink($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pathSpeed));
    }
    redirect_form_result('error', $fallback);
}