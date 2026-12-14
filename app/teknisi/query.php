<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('teknisi');

// ID teknisi selalu dari session, tidak dari parameter URL
$idTeknisi = (int) (
    $_SESSION['user']['id_pengguna']
    ?? $_SESSION['user']['id_user']
    ?? $_SESSION['user']['id']
    ?? 0
);

function daftar_tugas_teknisi(mysqli $koneksi, int $idTeknisi): array
{
    if ($idTeknisi < 1) {
        return [];
    }

    $stmt = $koneksi->prepare(
        'SELECT
             t.id_tiket,
             t.id_pelanggan,
             t.id_petugas,
             t.jenis_tiket,
             t.keluhan,
             t.jadwal,
             t.catatan_admin,
             t.status_tiket,
             t.created_at,
             p.nama_lengkap AS nama_pelanggan,
             p.no_hp_wa,
             p.alamat,
             p.latitude,
             p.longitude,
             p.foto_rumah,
             p.status_pelanggan,
             pk.nama_paket,
             pk.kecepatan_mbps,
             o.nama_odp,
             o.wilayah AS wilayah_odp,
             lt.id_laporan,
             lt.redaman_dbm,
             lt.port_odp,
             lt.sn_onu,
             lt.catatan AS catatan_laporan
         FROM tiket t
         JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         JOIN paket pk ON pk.id_paket = p.id_paket
         LEFT JOIN odp o ON o.id_odp = p.id_odp
         LEFT JOIN laporan_teknis lt ON lt.id_tiket = t.id_tiket
         WHERE (t.id_petugas = ? OR t.id_petugas IS NULL OR t.id_petugas = 0)
         ORDER BY t.jadwal ASC, t.id_tiket DESC'
    );

    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('i', $idTeknisi);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function detail_tiket_teknisi(mysqli $koneksi, int $idTiket, int $idTeknisi): array
{
    if ($idTiket < 1 || $idTeknisi < 1) {
        return ['status' => 400, 'data' => null];
    }

    $stmt = $koneksi->prepare(
        'SELECT
             t.id_tiket,
             t.id_pelanggan,
             t.id_petugas,
             t.id_penjadwal,
             t.jenis_tiket,
             t.keluhan,
             t.jadwal,
             t.catatan_admin,
             t.status_tiket,
             t.created_at,
             t.updated_at,
             p.nama_lengkap AS nama_pelanggan,
             p.no_hp_wa,
             p.alamat,
             p.latitude,
             p.longitude,
             p.foto_rumah,
             p.status_pelanggan,
             pk.nama_paket,
             pk.kecepatan_mbps,
             o.nama_odp,
             o.wilayah AS wilayah_odp,
             o.alamat AS alamat_odp,
             lt.id_laporan,
             lt.redaman_dbm,
             lt.port_odp,
             lt.sn_onu,
             lt.foto_modem,
             lt.foto_speedtest,
             lt.catatan AS catatan_laporan,
             lt.created_at AS tanggal_laporan
         FROM tiket t
         JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         JOIN paket pk ON pk.id_paket = p.id_paket
         LEFT JOIN odp o ON o.id_odp = p.id_odp
         LEFT JOIN laporan_teknis lt ON lt.id_tiket = t.id_tiket
         WHERE t.id_tiket = ?
         LIMIT 1'
    );

    if (!$stmt) {
        return ['status' => 404, 'data' => null];
    }

    $stmt->bind_param('i', $idTiket);
    if (!$stmt->execute()) {
        $stmt->close();
        return ['status' => 404, 'data' => null];
    }

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['status' => 404, 'data' => null];
    }

    $petugasTiket = (int) ($row['id_petugas'] ?? 0);
    if ($petugasTiket > 0 && $petugasTiket !== $idTeknisi) {
        return ['status' => 403, 'data' => null];
    }

    return ['status' => 200, 'data' => $row];
}

$daftarTugas = daftar_tugas_teknisi($koneksi, $idTeknisi);
$detailTiket = null;

if (isset($_GET['id_tiket']) && $_GET['id_tiket'] !== '') {
    $idTiketDiminta = filter_var($_GET['id_tiket'], FILTER_VALIDATE_INT);
    if ($idTiketDiminta === false || $idTiketDiminta === null || $idTiketDiminta < 1) {
        http_response_code(400);
        exit('400 - ID tiket tidak valid.');
    }

    $hasilDetail = detail_tiket_teknisi($koneksi, $idTiketDiminta, $idTeknisi);
    if ($hasilDetail['status'] === 404) {
        http_response_code(404);
        exit('404 - Tiket #' . $idTiketDiminta . ' tidak ditemukan.');
    }
    if ($hasilDetail['status'] === 403 || $hasilDetail['data'] === null) {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses ke tiket ini.');
    }

    $detailTiket = $hasilDetail['data'];
}