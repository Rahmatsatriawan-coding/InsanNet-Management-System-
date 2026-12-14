<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('admin');
require_form_post();
verify_csrf_token();

$adminId      = (int) ($_SESSION['user']['id_pengguna'] ?? 0);
$periodeRaw   = trim((string) ($_POST['periode'] ?? date('Y-m')));
$jatuhTempoRaw = trim((string) ($_POST['jatuh_tempo'] ?? ''));

$fallback = public_base_path() . '/admin/tagihan.php?periode=' . rawurlencode($periodeRaw);

if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periodeRaw, $m) || !checkdate((int) $m[2], 1, (int) $m[1])) {
    redirect_form_result('invalid', $fallback);
}

$periode = $periodeRaw;
$fallback = public_base_path() . '/admin/tagihan.php?periode=' . rawurlencode($periode);

if ($jatuhTempoRaw === '') {
    $jatuhTempo = $periode . '-20';
} else {
    $dtTempo = DateTime::createFromFormat('!Y-m-d', $jatuhTempoRaw);
    if (!$dtTempo || $dtTempo->format('Y-m-d') !== $jatuhTempoRaw) {
        redirect_form_result('invalid', $fallback);
    }
    $jatuhTempo = $jatuhTempoRaw;
}

function kolom_tagihan_tersedia(mysqli $koneksi): array
{
    $cols = [];
    $res = $koneksi->query('SHOW COLUMNS FROM `tagihan`');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[strtolower((string) $row['Field'])] = (string) $row['Field'];
            }
        }
    }
    return $cols;
}

function kolom_pelanggan_tersedia(mysqli $koneksi): array
{
    $cols = [];
    $res = $koneksi->query('SHOW COLUMNS FROM `pelanggan`');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[strtolower((string) $row['Field'])] = (string) $row['Field'];
            }
        }
    }
    return $cols;
}

try {
    $colsTagihan   = kolom_tagihan_tersedia($koneksi);
    $colsPelanggan = kolom_pelanggan_tersedia($koneksi);

    if (empty($colsTagihan) || !isset($colsTagihan['id_pelanggan']) || !isset($colsTagihan['periode'])) {
        throw new RuntimeException('Struktur tabel tagihan tidak lengkap.');
    }

    $whereAktif = '1=1';
    if (isset($colsPelanggan['status_pelanggan'])) {
        $whereAktif = "LOWER(COALESCE(p.`{$colsPelanggan['status_pelanggan']}`, '')) IN ('aktif', 'active')";
    } elseif (isset($colsPelanggan['status'])) {
        $whereAktif = "LOWER(COALESCE(p.`{$colsPelanggan['status']}`, '')) IN ('aktif', 'active')";
    }

    $jumlahDibuat = 0;

    form_transaction($koneksi, function () use (
        $koneksi,
        $adminId,
        $periode,
        $jatuhTempo,
        $colsTagihan,
        $whereAktif,
        &$jumlahDibuat
    ): void {
        $sqlCalon = "
            SELECT p.id_pelanggan, pk.harga_bulanan
            FROM `pelanggan` p
            JOIN `paket` pk ON pk.id_paket = p.id_paket
            WHERE {$whereAktif}
              AND NOT EXISTS (
                  SELECT 1
                  FROM `tagihan` t2
                  WHERE t2.`id_pelanggan` = p.id_pelanggan
                    AND t2.`periode` = ?
              )
            ORDER BY p.id_pelanggan ASC
        ";
        $stmtCalon = $koneksi->prepare($sqlCalon);
        if (!$stmtCalon) {
            throw new RuntimeException('Gagal menyiapkan query calon tagihan: ' . $koneksi->error);
        }
        $stmtCalon->bind_param('s', $periode);
        $stmtCalon->execute();
        $calonRows = $stmtCalon->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtCalon->close();

        if (empty($calonRows)) {
            return;
        }

        $insertCols   = [];
        $placeholders = [];
        $types        = '';

        $addCol = static function (string $key, string $bindType) use (&$colsTagihan, &$insertCols, &$placeholders, &$types): void {
            if (isset($colsTagihan[$key])) {
                $insertCols[]   = '`' . $colsTagihan[$key] . '`';
                $placeholders[] = '?';
                $types         .= $bindType;
            }
        };

        $addCol('id_pelanggan', 'i');
        $addCol('no_invoice', 's');
        $addCol('periode', 's');
        $addCol('jumlah_tagihan', 's');
        $addCol('jatuh_tempo', 's');
        $addCol('status_tagihan', 's');

        if (isset($colsTagihan['created_at'])) {
            $insertCols[]   = '`' . $colsTagihan['created_at'] . '`';
            $placeholders[] = 'NOW()';
        }

        $sqlIns = 'INSERT INTO `tagihan` (' . implode(', ', $insertCols) . ') VALUES (' . implode(', ', $placeholders) . ')';
        $stmtIns = $koneksi->prepare($sqlIns);
        if (!$stmtIns) {
            throw new RuntimeException('Gagal menyiapkan INSERT tagihan: ' . $koneksi->error);
        }

        $periodeCompact = str_replace('-', '', $periode);
        $statusAwal     = 'belum_bayar';

        foreach ($calonRows as $row) {
            $idPelanggan = (int) $row['id_pelanggan'];
            $nominalDb   = number_format((float) ($row['harga_bulanan'] ?? 0), 2, '.', '');
            $noInvoice   = 'INV-' . $periodeCompact . '-' . str_pad((string) $idPelanggan, 4, '0', STR_PAD_LEFT);

            $bindVals = [];
            if (isset($colsTagihan['id_pelanggan'])) {
                $bindVals[] = $idPelanggan;
            }
            if (isset($colsTagihan['no_invoice'])) {
                $bindVals[] = $noInvoice;
            }
            if (isset($colsTagihan['periode'])) {
                $bindVals[] = $periode;
            }
            if (isset($colsTagihan['jumlah_tagihan'])) {
                $bindVals[] = $nominalDb;
            }
            if (isset($colsTagihan['jatuh_tempo'])) {
                $bindVals[] = $jatuhTempo;
            }
            if (isset($colsTagihan['status_tagihan'])) {
                $bindVals[] = $statusAwal;
            }

            $stmtIns->bind_param($types, ...$bindVals);
            if (!$stmtIns->execute()) {
                $err = $stmtIns->error;
                $stmtIns->close();
                throw new RuntimeException('Gagal menyimpan tagihan: ' . $err);
            }
            $jumlahDibuat++;
        }
        $stmtIns->close();

        if ($jumlahDibuat > 0) {
            catat_log(
                $koneksi,
                $adminId,
                'buat_tagihan_bulanan',
                'tagihan',
                null,
                "Membuat {$jumlahDibuat} tagihan periode {$periode} (jatuh tempo {$jatuhTempo})"
            );
        }
    });

    redirect_form_result($jumlahDibuat > 0 ? 'success' : 'empty', $fallback);
} catch (Throwable $exception) {
    error_log('buat_bulanan error: ' . $exception->getMessage());
    redirect_form_result('error', $fallback);
}