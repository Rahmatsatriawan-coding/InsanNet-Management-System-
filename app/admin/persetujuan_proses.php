<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('admin');
require_form_post();
verify_csrf_token();

$fallback    = public_base_path() . '/admin/dashboard.php';
$adminId     = (int) $_SESSION['user']['id_pengguna'];
$idPelanggan = filter_var($_POST['id_pelanggan'] ?? ($_POST['id'] ?? null), FILTER_VALIDATE_INT);
$aksi        = strtolower(trim((string) ($_POST['aksi'] ?? ($_POST['action'] ?? ''))));
$catatan     = trim((string) ($_POST['catatan'] ?? ''));

if ($idPelanggan === false || $idPelanggan === null || $idPelanggan < 1
    || !in_array($aksi, ['setujui', 'tolak'], true)
    || !form_text_length_valid($catatan, 500)) {
    redirect_form_result('invalid', $fallback);
}

try {
    form_transaction($koneksi, function () use ($koneksi, $adminId, $idPelanggan, $aksi, $catatan): void {
        // Kunci baris pelanggan agar tidak diproses ganda secara bersamaan
        $stmtPelanggan = $koneksi->prepare(
            'SELECT id_pelanggan, id_odp, nama_lengkap, status_pelanggan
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

        // Pastikan hanya pelanggan berstatus pengajuan yang dapat diproses
        if ($pelanggan['status_pelanggan'] !== 'pengajuan') {
            throw new DomainException('already_processed');
        }

        if ($aksi === 'setujui') {
            $idOdp = $pelanggan['id_odp'] !== null ? (int) $pelanggan['id_odp'] : 0;
            if ($idOdp < 1) {
                throw new DomainException('invalid_odp');
            }

            $stmtOdp = $koneksi->prepare(
                'SELECT id_odp, kapasitas_port, jumlah_tarikan, status_aktif
                 FROM odp
                 WHERE id_odp = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            if (!$stmtOdp) {
                throw new RuntimeException('Gagal menyiapkan query ODP.');
            }
            $stmtOdp->bind_param('i', $idOdp);
            $stmtOdp->execute();
            $odp = $stmtOdp->get_result()->fetch_assoc();
            $stmtOdp->close();

            if (!$odp || (int) $odp['status_aktif'] !== 1) {
                throw new DomainException('invalid_odp');
            }

            if ($odp['kapasitas_port'] !== null && (int) $odp['kapasitas_port'] > 0) {
                $jumlahTarikan = (int) ($odp['jumlah_tarikan'] ?? 0);
                if ($jumlahTarikan >= (int) $odp['kapasitas_port']) {
                    throw new DomainException('odp_full');
                }
            }

            $stmtUpdatePelanggan = $koneksi->prepare(
                'UPDATE pelanggan
                 SET status_pelanggan = ?
                 WHERE id_pelanggan = ? AND status_pelanggan = ?'
            );
            if (!$stmtUpdatePelanggan) {
                throw new RuntimeException('Gagal menyiapkan update status pelanggan.');
            }
            $statusBaru = 'disetujui';
            $statusSyarat = 'pengajuan';
            $stmtUpdatePelanggan->bind_param('sis', $statusBaru, $idPelanggan, $statusSyarat);
            $stmtUpdatePelanggan->execute();
            $updatedPelanggan = $stmtUpdatePelanggan->affected_rows;
            $stmtUpdatePelanggan->close();

            if ($updatedPelanggan !== 1) {
                throw new DomainException('already_processed');
            }

            $stmtUpdateOdp = $koneksi->prepare(
                'UPDATE odp
                 SET jumlah_tarikan = COALESCE(jumlah_tarikan, 0) + 1
                 WHERE id_odp = ?'
            );
            if (!$stmtUpdateOdp) {
                throw new RuntimeException('Gagal menyiapkan update jumlah tarikan ODP.');
            }
            $stmtUpdateOdp->bind_param('i', $idOdp);
            $stmtUpdateOdp->execute();
            $stmtUpdateOdp->close();

            $detail = 'Menyetujui pelanggan: ' . $pelanggan['nama_lengkap'];
            if ($catatan !== '') {
                $detail .= ' | Catatan: ' . $catatan;
            }
            catat_log($koneksi, $adminId, 'setujui_pelanggan', 'pelanggan', $idPelanggan, $detail);
            return;
        }

        $stmtTolak = $koneksi->prepare(
            'UPDATE pelanggan
             SET status_pelanggan = ?
             WHERE id_pelanggan = ? AND status_pelanggan = ?'
        );
        if (!$stmtTolak) {
            throw new RuntimeException('Gagal menyiapkan update penolakan pelanggan.');
        }
        $statusTolak = 'nonaktif';
        $statusSyarat = 'pengajuan';
        $stmtTolak->bind_param('sis', $statusTolak, $idPelanggan, $statusSyarat);
        $stmtTolak->execute();
        $updatedTolak = $stmtTolak->affected_rows;
        $stmtTolak->close();

        if ($updatedTolak !== 1) {
            throw new DomainException('already_processed');
        }

        $detail = 'Menolak pengajuan pelanggan: ' . $pelanggan['nama_lengkap'];
        if ($catatan !== '') {
            $detail .= ' | Alasan: ' . $catatan;
        }
        catat_log($koneksi, $adminId, 'tolak_pelanggan', 'pelanggan', $idPelanggan, $detail);
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    redirect_form_result('error', $fallback);
}
