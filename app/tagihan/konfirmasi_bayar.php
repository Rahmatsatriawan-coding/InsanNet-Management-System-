<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/form_response.php';
require_once dirname(__DIR__) . '/includes/catat_log.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('admin');
require_form_post();
verify_csrf_token();

$fallback    = public_base_path() . '/admin/tagihan.php';
$adminId     = (int) $_SESSION['user']['id_pengguna'];
$idTagihan   = filter_var($_POST['id_tagihan'] ?? ($_POST['id'] ?? null), FILTER_VALIDATE_INT);
$jumlahRaw   = trim((string) ($_POST['jumlah_bayar'] ?? ''));
$tanggalRaw  = trim((string) ($_POST['tanggal_bayar'] ?? ''));
$catatan     = trim((string) ($_POST['catatan'] ?? ''));

$jumlahFloat = $jumlahRaw === '' ? false : filter_var($jumlahRaw, FILTER_VALIDATE_FLOAT);
$validJumlah = $jumlahFloat !== false
    && is_finite($jumlahFloat)
    && $jumlahFloat > 0
    && (float) $jumlahFloat <= 9999999999.99
    && preg_match('/^\d+(?:\.\d{1,2})?$/', $jumlahRaw) === 1;

$tanggalBayarDb = date('Y-m-d H:i:s');
if ($tanggalRaw !== '') {
    $tanggalValid = false;
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d'] as $fmt) {
        $dt = DateTime::createFromFormat('!' . $fmt, $tanggalRaw);
        if ($dt && $dt->format($fmt) === $tanggalRaw) {
            $tanggalBayarDb = $fmt === 'Y-m-d' ? $dt->format('Y-m-d 00:00:00') : $dt->format('Y-m-d H:i:s');
            $tanggalValid = true;
            break;
        }
    }
    if (!$tanggalValid) {
        redirect_form_result('invalid', $fallback);
    }
}

if ($idTagihan === false || $idTagihan === null || $idTagihan < 1
    || !$validJumlah
    || !form_text_length_valid($catatan, 500)) {
    redirect_form_result('invalid', $fallback);
}

$jumlahBayarDb  = number_format((float) $jumlahFloat, 2, '.', '');
$jumlahBayarSen = (int) round((float) $jumlahFloat * 100);

try {
    form_transaction($koneksi, function () use (
        $koneksi,
        $adminId,
        $idTagihan,
        $jumlahBayarDb,
        $jumlahBayarSen,
        $tanggalBayarDb,
        $catatan
    ): void {
        // Kunci baris tagihan untuk mencegah pembayaran ganda saat request bersamaan
        $stmtTagihan = $koneksi->prepare(
            'SELECT id_tagihan, no_invoice, periode, jumlah_tagihan, status_tagihan
             FROM tagihan
             WHERE id_tagihan = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$stmtTagihan) {
            throw new RuntimeException('Gagal menyiapkan query tagihan.');
        }
        $stmtTagihan->bind_param('i', $idTagihan);
        $stmtTagihan->execute();
        $tagihan = $stmtTagihan->get_result()->fetch_assoc();
        $stmtTagihan->close();

        if (!$tagihan) {
            throw new DomainException('not_found');
        }

        if ($tagihan['status_tagihan'] === 'lunas') {
            throw new DomainException('already_paid');
        }

        $stmtCekBayar = $koneksi->prepare(
            'SELECT id_pembayaran
             FROM pembayaran
             WHERE id_tagihan = ? AND status_konfirmasi = ?
             LIMIT 1'
        );
        if (!$stmtCekBayar) {
            throw new RuntimeException('Gagal memeriksa riwayat pembayaran.');
        }
        $statusTerkonfirmasi = 'terkonfirmasi';
        $stmtCekBayar->bind_param('is', $idTagihan, $statusTerkonfirmasi);
        $stmtCekBayar->execute();
        $sudahTerkonfirmasi = $stmtCekBayar->get_result()->fetch_assoc();
        $stmtCekBayar->close();

        if ($sudahTerkonfirmasi) {
            throw new DomainException('already_paid');
        }

        $nominalTagihanSen = (int) round((float) $tagihan['jumlah_tagihan'] * 100);
        if ($jumlahBayarSen < $nominalTagihanSen) {
            throw new DomainException('insufficient_amount');
        }

        $stmtBayar = $koneksi->prepare(
            'INSERT INTO pembayaran (id_tagihan, metode, jumlah_bayar, tanggal_bayar, status_konfirmasi)
             VALUES (?, ?, ?, ?, ?)'
        );
        if (!$stmtBayar) {
            throw new RuntimeException('Gagal menyiapkan penyimpanan pembayaran.');
        }
        $metode = 'manual';
        $stmtBayar->bind_param(
            'issss',
            $idTagihan,
            $metode,
            $jumlahBayarDb,
            $tanggalBayarDb,
            $statusTerkonfirmasi
        );
        if (!$stmtBayar->execute()) {
            $stmtBayar->close();
            throw new RuntimeException('Gagal menyimpan pembayaran.');
        }
        $stmtBayar->close();

        $stmtUpdate = $koneksi->prepare(
            'UPDATE tagihan
             SET status_tagihan = ?
             WHERE id_tagihan = ? AND status_tagihan <> ?'
        );
        if (!$stmtUpdate) {
            throw new RuntimeException('Gagal menyiapkan pembaruan status tagihan.');
        }
        $statusLunas = 'lunas';
        $stmtUpdate->bind_param('sis', $statusLunas, $idTagihan, $statusLunas);
        $stmtUpdate->execute();
        $updated = $stmtUpdate->affected_rows;
        $stmtUpdate->close();

        if ($updated !== 1) {
            throw new DomainException('already_paid');
        }

        $detailLog = sprintf(
            'Konfirmasi pembayaran manual invoice %s (periode %s) sebesar Rp%s',
            $tagihan['no_invoice'],
            $tagihan['periode'],
            number_format((float) $jumlahBayarDb, 0, ',', '.')
        );
        if ($catatan !== '') {
            $detailLog .= ' | Catatan: ' . $catatan;
        }
        catat_log($koneksi, $adminId, 'konfirmasi_pembayaran', 'tagihan', $idTagihan, $detailLog);
    });

    redirect_form_result('success', $fallback);
} catch (DomainException $exception) {
    redirect_form_result($exception->getMessage(), $fallback);
} catch (Throwable $exception) {
    redirect_form_result('error', $fallback);
}
