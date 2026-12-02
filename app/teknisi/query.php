<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('teknisi');

// ID teknisi selalu dari session, tidak dari parameter URL
$idTeknisi = (int) $_SESSION['user']['id_pengguna'];

function daftar_tugas_teknisi(mysqli $koneksi, int $idTeknisi): array
{
    $stmt = $koneksi->prepare(
        'SELECT
             t.id_tiket,
             t.id_pelanggan,
             t.jenis_tiket,
             t.keluhan,
             t.jadwal,
             t.catatan_admin,
             t.status_tiket,
             t.created_at,
             p.nama_lengkap AS nama_pelanggan,
             p.no_hp_wa,
             p.alamat,
             p.status_pelanggan,
             pk.nama_paket,
             pk.kecepatan_mbps,
             o.nama_odp,
             o.wilayah AS wilayah_odp,
             lt.id_laporan
         FROM tiket t
         JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         JOIN paket pk ON pk.id_paket = p.id_paket
         LEFT JOIN odp o ON o.id_odp = p.id_odp
         LEFT JOIN laporan_teknis lt ON lt.id_tiket = t.id_tiket
         WHERE t.id_petugas = ?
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

function detail_tiket_teknisi(mysqli $koneksi, int $idTiket, int $idTeknisi): ?array
{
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
         WHERE t.id_tiket = ? AND t.id_petugas = ?
         LIMIT 1'
    );

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('ii', $idTiket, $idTeknisi);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

$daftarTugas = daftar_tugas_teknisi($koneksi, $idTeknisi);
$detailTiket = null;

if (isset($_GET['id_tiket']) && $_GET['id_tiket'] !== '') {
    $idTiketDiminta = filter_var($_GET['id_tiket'], FILTER_VALIDATE_INT);
    if ($idTiketDiminta === false || $idTiketDiminta === null || $idTiketDiminta < 1) {
        http_response_code(400);
        exit('400 - ID tiket tidak valid.');
    }

    $detailTiket = detail_tiket_teknisi($koneksi, $idTiketDiminta, $idTeknisi);
    if ($detailTiket === null) {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses ke tiket ini.');
    }
}
