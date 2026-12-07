<?php

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/config/database.php';

require_role('admin', 'sales');

function validasi_periode_tagihan(string $periode): bool
{
    if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periode, $matches) !== 1) {
        return false;
    }

    return checkdate((int) $matches[2], 1, (int) $matches[1]);
}

function tagihan_periode(mysqli $koneksi, string $periode): array
{
    if (!validasi_periode_tagihan($periode)) {
        return [];
    }

    $stmt = $koneksi->prepare(
        'SELECT
             t.id_tagihan,
             t.no_invoice,
             t.periode,
             t.jumlah_tagihan,
             t.jatuh_tempo,
             t.status_tagihan,
             t.tgl_kirim_invoice,
             t.created_at,
             p.id_pelanggan,
             p.nama_lengkap AS nama_pelanggan,
             p.no_hp_wa,
             p.alamat,
             pk.id_paket,
             pk.nama_paket,
             pk.kecepatan_mbps,
             pk.harga_bulanan
         FROM tagihan t
         JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         JOIN paket pk ON pk.id_paket = p.id_paket
         WHERE t.periode = ?
         ORDER BY t.jatuh_tempo ASC, t.id_tagihan ASC'
    );
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('s', $periode);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function tagihan_detail(mysqli $koneksi, int $idTagihan): ?array
{
    if ($idTagihan < 1) {
        return null;
    }

    $stmt = $koneksi->prepare(
        'SELECT
             t.id_tagihan,
             t.no_invoice,
             t.periode,
             t.jumlah_tagihan,
             t.jatuh_tempo,
             t.status_tagihan,
             t.tgl_kirim_invoice,
             t.created_at,
             p.id_pelanggan,
             p.id_sales,
             p.nama_lengkap AS nama_pelanggan,
             p.no_hp_wa,
             p.email,
             p.alamat,
             pk.id_paket,
             pk.nama_paket,
             pk.kecepatan_mbps,
             pk.harga_bulanan
         FROM tagihan t
         JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         JOIN paket pk ON pk.id_paket = p.id_paket
         WHERE t.id_tagihan = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $idTagihan);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }

    $detail = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$detail) {
        return null;
    }

    $stmtBayar = $koneksi->prepare(
        'SELECT
             id_pembayaran,
             id_tagihan,
             metode,
             jumlah_bayar,
             tanggal_bayar,
             referensi_gateway,
             bukti_bayar,
             status_konfirmasi
         FROM pembayaran
         WHERE id_tagihan = ?
         ORDER BY tanggal_bayar DESC, id_pembayaran DESC'
    );
    if ($stmtBayar) {
        $stmtBayar->bind_param('i', $idTagihan);
        $stmtBayar->execute();
        $detail['riwayat_pembayaran'] = $stmtBayar->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtBayar->close();
    } else {
        $detail['riwayat_pembayaran'] = [];
    }

    return $detail;
}

function laporan_bulanan(mysqli $koneksi, string $periode): array
{
    $hasil = [
        'periode'               => $periode,
        'total_tagihan'         => 0,
        'jumlah_lunas'          => 0,
        'jumlah_belum_bayar'    => 0,
        'jumlah_menunggak'      => 0,
        'total_nominal_tagihan' => 0.0,
        'total_pembayaran'      => 0.0,
    ];

    if (!validasi_periode_tagihan($periode)) {
        return $hasil;
    }

    // Agregasi tagihan dan pembayaran dipisah agar tidak terjadi duplikasi nominal akibat JOIN
    $stmtTagihan = $koneksi->prepare(
        "SELECT
             COUNT(*) AS total_tagihan,
             COALESCE(SUM(CASE WHEN status_tagihan = 'lunas' THEN 1 ELSE 0 END), 0) AS jumlah_lunas,
             COALESCE(SUM(CASE WHEN status_tagihan = 'belum_bayar' THEN 1 ELSE 0 END), 0) AS jumlah_belum_bayar,
             COALESCE(SUM(CASE WHEN status_tagihan = 'terlambat' THEN 1 ELSE 0 END), 0) AS jumlah_menunggak,
             COALESCE(SUM(jumlah_tagihan), 0) AS total_nominal_tagihan
         FROM tagihan
         WHERE periode = ?"
    );
    if ($stmtTagihan) {
        $stmtTagihan->bind_param('s', $periode);
        if ($stmtTagihan->execute()) {
            $row = $stmtTagihan->get_result()->fetch_assoc();
            if ($row) {
                $hasil['total_tagihan']         = (int) $row['total_tagihan'];
                $hasil['jumlah_lunas']          = (int) $row['jumlah_lunas'];
                $hasil['jumlah_belum_bayar']    = (int) $row['jumlah_belum_bayar'];
                $hasil['jumlah_menunggak']      = (int) $row['jumlah_menunggak'];
                $hasil['total_nominal_tagihan'] = (float) $row['total_nominal_tagihan'];
            }
        }
        $stmtTagihan->close();
    }

    $stmtBayar = $koneksi->prepare(
        'SELECT COALESCE(SUM(pb.jumlah_bayar), 0) AS total_pembayaran
         FROM pembayaran pb
         JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
         WHERE t.periode = ? AND pb.status_konfirmasi = ?'
    );
    if ($stmtBayar) {
        $statusKonfirmasi = 'terkonfirmasi';
        $stmtBayar->bind_param('ss', $periode, $statusKonfirmasi);
        if ($stmtBayar->execute()) {
            $rowBayar = $stmtBayar->get_result()->fetch_assoc();
            if ($rowBayar) {
                $hasil['total_pembayaran'] = (float) $rowBayar['total_pembayaran'];
            }
        }
        $stmtBayar->close();
    }

    return $hasil;
}

function tagihan_sales(mysqli $koneksi, int $idSales): array
{
    if ($idSales < 1) {
        return [];
    }

    $stmt = $koneksi->prepare(
        'SELECT
             t.id_tagihan,
             t.no_invoice,
             t.periode,
             t.jumlah_tagihan,
             t.jatuh_tempo,
             t.status_tagihan,
             p.id_pelanggan,
             p.nama_lengkap AS nama_pelanggan,
             p.no_hp_wa,
             pk.nama_paket,
             pk.kecepatan_mbps
         FROM tagihan t
         JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         JOIN paket pk ON pk.id_paket = p.id_paket
         WHERE p.id_sales = ?
         ORDER BY t.periode DESC, t.jatuh_tempo ASC, t.id_tagihan DESC'
    );
    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('i', $idSales);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $rows;
}

function normalisasi_no_wa(?string $nomor): ?string
{
    $bersih = preg_replace('/[\s\-\.\(\)]+/', '', trim((string) $nomor));
    if (!is_string($bersih) || $bersih === '') {
        return null;
    }

    if (str_starts_with($bersih, '+')) {
        $bersih = substr($bersih, 1);
    }

    if (str_starts_with($bersih, '0')) {
        $bersih = '62' . substr($bersih, 1);
    }

    if (preg_match('/^[1-9]\d{8,14}$/', $bersih) !== 1) {
        return null;
    }

    return $bersih;
}

function format_periode_tagihan_id(string $periode): string
{
    $bulanNama = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periode, $matches) !== 1) {
        return $periode;
    }

    return $bulanNama[(int) $matches[2]] . ' ' . $matches[1];
}

function format_tanggal_tagihan_id(string $tanggal): string
{
    $bulanNama = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    $dt = DateTime::createFromFormat('!Y-m-d', $tanggal);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
        return $tanggal;
    }

    return $dt->format('j') . ' ' . $bulanNama[(int) $dt->format('n')] . ' ' . $dt->format('Y');
}

function link_wa(array $tagihan): ?string
{
    $nomorWa = normalisasi_no_wa($tagihan['no_hp_wa'] ?? null);
    if ($nomorWa === null) {
        return null;
    }

    $nama        = trim((string) ($tagihan['nama_pelanggan'] ?? ($tagihan['nama_lengkap'] ?? '')));
    $sapaan      = $nama !== '' ? "Halo, {$nama}." : 'Halo, pelanggan InsanNet.';
    $periodeText = format_periode_tagihan_id((string) ($tagihan['periode'] ?? ''));
    $nominalText = 'Rp' . number_format((float) ($tagihan['jumlah_tagihan'] ?? 0), 0, ',', '.');
    $jatuhTempo  = format_tanggal_tagihan_id((string) ($tagihan['jatuh_tempo'] ?? ''));

    $labelStatus = match ((string) ($tagihan['status_tagihan'] ?? '')) {
        'lunas'       => 'Lunas',
        'terlambat'   => 'Terlambat',
        'belum_bayar' => 'Belum Dibayar',
        default       => 'Belum Dibayar',
    };

    $pesan = $sapaan . "\n\n"
        . "Berikut informasi tagihan internet Anda:\n\n"
        . "Periode: {$periodeText}\n"
        . "Nominal: {$nominalText}\n"
        . "Jatuh Tempo: {$jatuhTempo}\n"
        . "Status: {$labelStatus}\n\n"
        . 'Terima kasih.';

    return 'https://wa.me/' . $nomorWa . '?text=' . urlencode($pesan);
}

$roleAktif   = (string) ($_SESSION['user']['peran'] ?? '');
$idUserAktif = (int) ($_SESSION['user']['id_pengguna'] ?? 0);

$daftarTagihanPeriode = [];
$detailTagihan        = null;
$laporanBulanan       = [];
$daftarTagihanSales   = [];
$linkWa               = null;

if ($roleAktif === 'sales') {
    $aksiDiminta = (string) ($_GET['aksi'] ?? '');
    if (($aksiDiminta !== '' && $aksiDiminta !== 'tagihan_sales')
        || (isset($_GET['id_tagihan']) && $_GET['id_tagihan'] !== '')) {
        http_response_code(403);
        exit('403 - Anda tidak memiliki hak akses untuk data ini.');
    }

    // Identitas sales selalu dari session, tidak dari GET/POST
    $daftarTagihanSales = tagihan_sales($koneksi, $idUserAktif);
} elseif ($roleAktif === 'admin') {
    $aksiDiminta = (string) ($_GET['aksi'] ?? '');
    $aksiValid   = ['', 'tagihan_periode', 'tagihan_detail', 'laporan_bulanan', 'link_wa'];
    if (!in_array($aksiDiminta, $aksiValid, true)) {
        http_response_code(400);
        exit('400 - Parameter aksi tidak valid.');
    }

    $periodeDiminta = trim((string) ($_GET['periode'] ?? date('Y-m')));
    if (!validasi_periode_tagihan($periodeDiminta)) {
        http_response_code(400);
        exit('400 - Format periode tidak valid (gunakan YYYY-MM).');
    }

    $daftarTagihanPeriode = tagihan_periode($koneksi, $periodeDiminta);
    $laporanBulanan       = laporan_bulanan($koneksi, $periodeDiminta);

    if (isset($_GET['id_tagihan']) && $_GET['id_tagihan'] !== '') {
        $idTagihanDiminta = filter_var($_GET['id_tagihan'], FILTER_VALIDATE_INT);
        if ($idTagihanDiminta === false || $idTagihanDiminta === null || $idTagihanDiminta < 1) {
            http_response_code(400);
            exit('400 - ID tagihan tidak valid.');
        }

        $detailTagihan = tagihan_detail($koneksi, $idTagihanDiminta);
        if ($detailTagihan !== null) {
            $linkWa = link_wa($detailTagihan);
        }
    }
}
