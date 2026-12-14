<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('admin');
require_form_post();
verify_csrf_token();

$adminId    = (int) ($_SESSION['user']['id_pengguna'] ?? 0);
$periodeRaw = trim((string) ($_POST['periode'] ?? ''));
$fallback   = public_base_path() . '/admin/tagihan.php'
    . (preg_match('/^\d{4}-\d{2}$/', $periodeRaw) ? '?periode=' . rawurlencode($periodeRaw) : '');

try {
    $jumlahDiubah = 0;

    form_transaction($koneksi, function () use ($koneksi, $adminId, $periodeRaw, &$jumlahDiubah): void {
        $statusAwal    = 'belum_bayar';
        $statusTarget  = 'terlambat';
        $hariIni       = date('Y-m-d');

        if (preg_match('/^\d{4}-\d{2}$/', $periodeRaw) === 1) {
            $stmt = $koneksi->prepare(
                'UPDATE `tagihan`
                 SET `status_tagihan` = ?
                 WHERE `periode` = ?
                   AND `status_tagihan` = ?
                   AND `jatuh_tempo` < ?'
            );
            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan UPDATE menunggak per periode: ' . $koneksi->error);
            }
            $stmt->bind_param('ssss', $statusTarget, $periodeRaw, $statusAwal, $hariIni);
        } else {
            $stmt = $koneksi->prepare(
                'UPDATE `tagihan`
                 SET `status_tagihan` = ?
                 WHERE `status_tagihan` = ?
                   AND `jatuh_tempo` < ?'
            );
            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan UPDATE menunggak: ' . $koneksi->error);
            }
            $stmt->bind_param('sss', $statusTarget, $statusAwal, $hariIni);
        }

        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Gagal menandai tagihan menunggak: ' . $err);
        }

        $jumlahDiubah = (int) $stmt->affected_rows;
        $stmt->close();

        if ($jumlahDiubah > 0) {
            $ket = $periodeRaw !== ''
                ? "Menandai {$jumlahDiubah} tagihan menunggak pada periode {$periodeRaw}"
                : "Menandai {$jumlahDiubah} tagihan menunggak";
            catat_log($koneksi, $adminId, 'tandai_tagihan_menunggak', 'tagihan', null, $ket);
        }
    });

    redirect_form_result('success', $fallback);
} catch (Throwable $exception) {
    error_log('tandai_menunggak error: ' . $exception->getMessage());
    redirect_form_result('error', $fallback);
}