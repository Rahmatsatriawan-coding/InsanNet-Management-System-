<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('admin');
require_form_post();
verify_csrf_token();

$fallback     = public_base_path() . '/admin/dashboard.php';
$adminId      = (int) $_SESSION['user']['id_pengguna'];
$idPelanggan  = filter_var($_POST['id_pelanggan'] ?? null, FILTER_VALIDATE_INT);
$idPetugas    = filter_var($_POST['id_petugas'] ?? ($_POST['id_teknisi'] ?? null), FILTER_VALIDATE_INT);
$jenisTiket   = strtolower(trim((string) ($_POST['jenis_tiket'] ?? '')));
$jadwalInput  = trim((string) ($_POST['jadwal'] ?? ''));
$keluhan      = trim((string) ($_POST['keluhan'] ?? ''));
$catatanAdmin = trim((string) ($_POST['catatan_admin'] ?? ''));

$jadwalDb = null;
foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
    $dt = DateTime::createFromFormat('!' . $format, $jadwalInput);
    if ($dt && $dt->format($format) === $jadwalInput) {
        $jadwalDb = $dt->format('Y-m-d H:i:s');
        break;
    }
}

$valid = $idPelanggan !== false && $idPelanggan !== null && $idPelanggan > 0
    && $idPetugas !== false && $idPetugas !== null && $idPetugas > 0
    && in_array($jenisTiket, ['survei', 'instalasi', 'perbaikan'], true)
    && $jadwalDb !== null
    && form_text_length_valid($keluhan, 2000)
    && form_text_length_valid($catatanAdmin, 2000)
    && ($jenisTiket !== 'perbaikan' || $keluhan !== '');

if (!$valid) {
    redirect_form_result('invalid', $fallback);
}

$keluhanDb = $keluhan === '' ? null : $keluhan;
$catatanDb = $catatanAdmin === '' ? null : $catatanAdmin;

try {
    form_transaction($koneksi, function () use (
        $koneksi,
        $adminId,
        $idPelanggan,
        $idPetugas,
        $jenisTiket,
        $jadwalDb,
        $keluhanDb,
        $catatanDb
    ): void {
        $stmtPelanggan = $koneksi->prepare(
            'SELECT id_pelanggan, nama_lengkap, status_pelanggan
             FROM pelanggan
             WHERE id_pelanggan = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$stmtPelanggan) {
            throw new RuntimeException('Gagal menyiapkan query pelanggan.');
        }
        $stmtPelanggan->bind_param('i', $idPelanggan);
        $stmtPelanggan->execute();
        $pelanggan = $stmtPelanggan->get_result()->fetch_assoc();
        $stmtPelanggan->close();

        if (!$pelanggan) {
            throw new DomainException('not_found');
        }

        $statusDiizinkan = [
            'survei'    => ['pengajuan', 'disetujui'],
            'instalasi' => ['disetujui'],
            'perbaikan' => ['aktif', 'isolir'],
        ];
        if (!in_array($pelanggan['status_pelanggan'], $statusDiizinkan[$jenisTiket], true)) {
            throw new DomainException('invalid_status');
        }

        // Teknisi harus terdaftar dengan peran teknisi dan berstatus aktif
        $stmtPetugas = $koneksi->prepare(
            'SELECT id_pengguna, nama_lengkap, peran, status_aktif
             FROM pengguna
             WHERE id_pengguna = ?
             LIMIT 1'
        );
        if (!$stmtPetugas) {
            throw new RuntimeException('Gagal menyiapkan query teknisi.');
        }
        $stmtPetugas->bind_param('i', $idPetugas);
        $stmtPetugas->execute();
        $petugas = $stmtPetugas->get_result()->fetch_assoc();
        $stmtPetugas->close();

        if (!$petugas || $petugas['peran'] !== 'teknisi' || (int) $petugas['status_aktif'] !== 1) {
            throw new DomainException('invalid_technician');
        }

        $stmtTiket = $koneksi->prepare(
            'INSERT INTO tiket
             (id_pelanggan, id_petugas, id_penjadwal, jenis_tiket, keluhan, jadwal, catatan_admin, status_tiket)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmtTiket) {
            throw new RuntimeException('Gagal menyiapkan query simpan tiket.');
        }
        $statusTiket = 'terjadwal';
        $stmtTiket->bind_param(
            'iiisssss',
            $idPelanggan,
            $idPetugas,
            $adminId,
            $jenisTiket,
            $keluhanDb,
            $jadwalDb,
            $catatanDb,
            $statusTiket
        );
        if (!$stmtTiket->execute()) {
            $stmtTiket->close();
            throw new RuntimeException('Gagal menyimpan tiket.');
        }
        $idTiketBaru = (int) $koneksi->insert_id;
        $stmtTiket->close();

        if ($jenisTiket === 'instalasi') {
            $stmtUpdatePelanggan = $koneksi->prepare(
                'UPDATE pelanggan
                 SET status_pelanggan = ?
                 WHERE id_pelanggan = ? AND status_pelanggan = ?'
            );
            if (!$stmtUpdatePelanggan) {
                throw new RuntimeException('Gagal menyiapkan update status pelanggan.');
            }
            $statusBaru = 'penjadwalan';
            $statusSyarat = 'disetujui';
            $stmtUpdatePelanggan->bind_param('sis', $statusBaru, $idPelanggan, $statusSyarat);
            $stmtUpdatePelanggan->execute();
            $updated = $stmtUpdatePelanggan->affected_rows;
            $stmtUpdatePelanggan->close();

            if ($updated !== 1) {
                throw new DomainException('invalid_status');
            }
        }

        catat_log(
            $koneksi,
            $adminId,
            'buat_tiket',
            'tiket',
            $idTiketBaru,
            'Membuat tiket ' . $jenisTiket . ' untuk pelanggan ' . $pelanggan['nama_lengkap']
            . ' (teknisi: ' . $petugas['nama_lengkap'] . ')'
        );
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    redirect_form_result('error', $fallback);
}
