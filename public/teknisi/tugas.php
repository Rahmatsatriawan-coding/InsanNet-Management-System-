<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/config/database.php';
require_role('teknisi');

function e_tugas($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$namaUser     = e_tugas($_SESSION['user']['nama_lengkap'] ?? $_SESSION['user']['username'] ?? 'Teknisi');
$usernameUser = e_tugas($_SESSION['user']['username'] ?? 'teknisi');
$idTeknisi    = (int) (
    $_SESSION['user']['id_pengguna']
    ?? $_SESSION['user']['id_user']
    ?? $_SESSION['user']['id']
    ?? 0
);
$csrfVal      = function_exists('csrf_token') ? (string) csrf_token() : '';

$filterStatus   = strtolower(trim((string) ($_GET['status'] ?? 'semua')));
$allowedFilters = ['semua', 'menunggu', 'diproses', 'selesai', 'kendala'];
if (!in_array($filterStatus, $allowedFilters, true)) {
    $filterStatus = 'semua';
}

$notif      = strtolower(trim((string) ($_GET['notif'] ?? $_GET['status_form'] ?? '')));
$pesanNotif = '';
$tipeNotif  = 'success';

if (in_array($notif, ['updated', 'success'], true)) {
    $pesanNotif = 'Data tugas / laporan teknis berhasil disimpan dan diperbarui.';
    $tipeNotif  = 'success';
} elseif ($notif === 'duplicate_report') {
    $pesanNotif = 'Laporan teknis untuk tiket ini sudah pernah dikirim.';
    $tipeNotif  = 'info';
} elseif ($notif === 'not_found') {
    $pesanNotif = 'Data tiket/tugas tidak ditemukan.';
    $tipeNotif  = 'warning';
} elseif ($notif === 'upload_too_large') {
    $pesanNotif = 'Ukuran berkas foto melebihi batas maksimal 2 MB.';
    $tipeNotif  = 'danger';
} elseif ($notif === 'upload_invalid_type') {
    $pesanNotif = 'Format berkas foto tidak valid. Gunakan JPG atau PNG.';
    $tipeNotif  = 'danger';
} elseif ($notif === 'upload_error') {
    $pesanNotif = 'Gagal mengunggah berkas foto. Periksa berkas dan coba lagi.';
    $tipeNotif  = 'danger';
} elseif ($notif === 'invalid') {
    $pesanNotif = 'Data pembaruan tugas tidak valid. Periksa kembali isian atau pilihan Anda.';
    $tipeNotif  = 'danger';
} elseif ($notif === 'error') {
    $pesanNotif = 'Terjadi kesalahan saat menyimpan data tugas.';
    $tipeNotif  = 'danger';
}

function get_table_columns(mysqli $koneksi, string $tableName): array
{
    $cols = [];
    $tableSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $tableName);
    if ($tableSafe === '') {
        return $cols;
    }
    try {
        $res = $koneksi->query("SHOW COLUMNS FROM `{$tableSafe}`");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                if (!empty($r['Field'])) {
                    $cols[strtolower((string) $r['Field'])] = (string) $r['Field'];
                }
            }
        }
    } catch (Throwable $err) {
        return [];
    }
    return $cols;
}

function find_first_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

$pelangganCols = get_table_columns($koneksi, 'pelanggan');
$paketCols     = get_table_columns($koneksi, 'paket');
$odpCols       = get_table_columns($koneksi, 'odp');
$tiketCols     = get_table_columns($koneksi, 'tiket');

$daftarTugas = [];
$queryError  = false;

if (!empty($pelangganCols)) {
    $pkPelanggan = find_first_col($pelangganCols, ['id_pelanggan', 'id']) ?? 'id_pelanggan';
    $colNama     = find_first_col($pelangganCols, ['nama_pelanggan', 'nama', 'nama_lengkap']);
    $colHp       = find_first_col($pelangganCols, ['no_hp', 'no_hp_wa', 'telepon', 'no_wa', 'hp']);
    $colAlamat   = find_first_col($pelangganCols, ['alamat', 'sharelock', 'lokasi']);
    $colFoto     = find_first_col($pelangganCols, ['foto_rumah', 'foto', 'gambar_rumah', 'path_foto']);
    $colCatatan  = find_first_col($pelangganCols, ['catatan_teknisi', 'catatan', 'keterangan_teknisi']);
    $colCreated  = find_first_col($pelangganCols, ['created_at', 'tanggal_daftar', 'tgl_daftar']);
    $colStatusP  = find_first_col($pelangganCols, ['status_instalasi', 'status_pengajuan', 'status']);
    $fkPaketP    = find_first_col($pelangganCols, ['id_paket', 'paket_id']);
    $fkOdpP      = find_first_col($pelangganCols, ['id_odp', 'odp_id']);
    $fkTeknisiP  = find_first_col($pelangganCols, ['id_petugas', 'id_teknisi', 'teknisi_id']);

    $hasTiket = !empty($tiketCols);
    $pkTiket  = $hasTiket ? find_first_col($tiketCols, ['id_tiket', 'id']) : null;
    $fkPelT   = $hasTiket ? find_first_col($tiketCols, ['id_pelanggan', 'pelanggan_id']) : null;
    $fkPetT   = $hasTiket ? find_first_col($tiketCols, ['id_petugas', 'id_teknisi', 'teknisi_id']) : null;
    $colStatT = $hasTiket ? find_first_col($tiketCols, ['status_tiket', 'status']) : null;

    $selectParts = [
        "p.`{$pkPelanggan}` AS `id_pelanggan`",
        ($colNama ? "p.`{$colNama}`" : "'-'") . " AS `nama_pelanggan`",
        ($colHp ? "p.`{$colHp}`" : "'-'") . " AS `no_hp`",
        ($colAlamat ? "p.`{$colAlamat}`" : "''") . " AS `alamat`",
        ($colFoto ? "p.`{$colFoto}`" : "''") . " AS `foto_rumah`",
        ($colCatatan ? "p.`{$colCatatan}`" : "''") . " AS `catatan_teknisi`",
        ($colCreated ? "p.`{$colCreated}`" : "NULL") . " AS `created_at`",
    ];

    if ($hasTiket && $pkTiket && $fkPelT) {
        $selectParts[] = "COALESCE(t.`{$pkTiket}`, p.`{$pkPelanggan}`) AS `id_tiket`";
        $selectParts[] = "COALESCE(t.`{$pkTiket}`, p.`{$pkPelanggan}`) AS `id_tugas`";
        $selectParts[] = "t.`{$pkTiket}` AS `id_tiket_asli`";
    } else {
        $selectParts[] = "p.`{$pkPelanggan}` AS `id_tiket`";
        $selectParts[] = "p.`{$pkPelanggan}` AS `id_tugas`";
    }

    $stPieces = [];
    if ($hasTiket && $fkPelT && $colStatT) {
        $stPieces[] = "NULLIF(TRIM(t.`{$colStatT}`), '')";
    }
    if ($colStatusP) {
        $stPieces[] = "NULLIF(TRIM(p.`{$colStatusP}`), '')";
    }
    $selectParts[] = (!empty($stPieces) ? 'COALESCE(' . implode(', ', $stPieces) . ', \'menunggu\')' : "'menunggu'") . " AS `status_tugas`";

    $joins = [];
    if ($hasTiket && $pkTiket && $fkPelT) {
        $joins[] = "LEFT JOIN `tiket` t ON t.`{$fkPelT}` = p.`{$pkPelanggan}`";
    }

    $pkPaket   = !empty($paketCols) ? find_first_col($paketCols, ['id_paket', 'id']) : null;
    $colNamaPk = !empty($paketCols) ? find_first_col($paketCols, ['nama_paket', 'nama']) : null;
    $colMbpsPk = !empty($paketCols) ? find_first_col($paketCols, ['kecepatan_mbps', 'kecepatan', 'mbps']) : null;
    if ($fkPaketP && $pkPaket) {
        $selectParts[] = ($colNamaPk ? "pk.`{$colNamaPk}`" : "'Paket Internet'") . " AS `nama_paket`";
        $selectParts[] = ($colMbpsPk ? "pk.`{$colMbpsPk}`" : "NULL") . " AS `kecepatan_mbps`";
        $joins[] = "LEFT JOIN `paket` pk ON p.`{$fkPaketP}` = pk.`{$pkPaket}`";
    } else {
        $selectParts[] = "'Paket Internet' AS `nama_paket`";
        $selectParts[] = "NULL AS `kecepatan_mbps`";
    }

    $pkOdp      = !empty($odpCols) ? find_first_col($odpCols, ['id_odp', 'id']) : null;
    $colNamaOdp = !empty($odpCols) ? find_first_col($odpCols, ['nama_odp', 'kode_odp', 'nama']) : null;
    $colWilOdp  = !empty($odpCols) ? find_first_col($odpCols, ['wilayah', 'lokasi', 'area']) : null;
    if ($fkOdpP && $pkOdp) {
        $selectParts[] = ($colNamaOdp ? "o.`{$colNamaOdp}`" : "'Belum ditentukan'") . " AS `nama_odp`";
        $selectParts[] = ($colWilOdp ? "o.`{$colWilOdp}`" : "''") . " AS `wilayah_odp`";
        $joins[] = "LEFT JOIN `odp` o ON p.`{$fkOdpP}` = o.`{$pkOdp}`";
    } else {
        $selectParts[] = "'Belum ditentukan' AS `nama_odp`";
        $selectParts[] = "'' AS `wilayah_odp`";
    }

    $whereParts = [];
    $bindTypes  = '';
    $bindParams = [];
    if ($idTeknisi > 0) {
        $petConds = [];
        if ($fkTeknisiP) {
            $petConds[] = "p.`{$fkTeknisiP}` = ?";
            $bindTypes .= 'i';
            $bindParams[] = $idTeknisi;
        }
        if ($hasTiket && $fkPelT && $fkPetT) {
            $petConds[] = "t.`{$fkPetT}` = ?";
            $bindTypes .= 'i';
            $bindParams[] = $idTeknisi;
        }
        if (!empty($petConds)) {
            $whereParts[] = '(' . implode(' OR ', $petConds) . ')';
        }
    }

    $sql = "SELECT " . implode(", ", $selectParts) . " FROM `pelanggan` p";
    if (!empty($joins)) {
        $sql .= " " . implode(" ", $joins);
    }
    if (!empty($whereParts)) {
        $sql .= " WHERE " . implode(" AND ", $whereParts);
    }
    $sql .= " ORDER BY p.`{$pkPelanggan}` DESC";

    try {
        if ($bindTypes !== '') {
            $stmt = $koneksi->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($bindTypes, ...$bindParams);
                if ($stmt->execute()) {
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $daftarTugas[] = $row;
                    }
                } else {
                    $queryError = true;
                }
                $stmt->close();
            } else {
                $queryError = true;
            }
        } else {
            $res = $koneksi->query($sql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $daftarTugas[] = $row;
                }
            } else {
                $queryError = true;
            }
        }
    } catch (Throwable $err) {
        $queryError = true;
    }
} else {
    $queryError = true;
}

function normalisasi_status_tugas(string $raw): string
{
    $s = strtolower(trim($raw));
    if (in_array($s, ['selesai', 'aktif', 'done', 'completed'], true)) {
        return 'selesai';
    }
    if (in_array($s, ['diproses', 'proses', 'pasang', 'menuju_lokasi', 'on_progress', 'in_progress'], true)) {
        return 'diproses';
    }
    if (in_array($s, ['kendala', 'gagal', 'pending_odp', 'blocked'], true)) {
        return 'kendala';
    }
    return 'menunggu';
}

$counts = [
    'semua'    => count($daftarTugas),
    'menunggu' => 0,
    'diproses' => 0,
    'selesai'  => 0,
    'kendala'  => 0,
];

foreach ($daftarTugas as &$item) {
    $st = normalisasi_status_tugas((string) ($item['status_tugas'] ?? 'menunggu'));
    $item['status_norm'] = $st;
    $counts[$st]++;
}
unset($item);

$tugasTampil = array_values(array_filter($daftarTugas, static function (array $row) use ($filterStatus): bool {
    if ($filterStatus === 'semua') {
        return true;
    }
    return ($row['status_norm'] ?? 'menunggu') === $filterStatus;
}));

function badge_status_html(string $st): string
{
    return match ($st) {
        'selesai'  => '<span class="st-badge st-selesai"><i class="bi bi-check-circle-fill"></i> Selesai</span>',
        'diproses' => '<span class="st-badge st-diproses"><i class="bi bi-tools"></i> Dipasang</span>',
        'kendala'  => '<span class="st-badge st-kendala"><i class="bi bi-exclamation-octagon-fill"></i> Kendala</span>',
        default    => '<span class="st-badge st-menunggu"><i class="bi bi-clock-history"></i> Menunggu</span>',
    };
}

function ekstrak_maps_url(string $alamat): ?string
{
    if (preg_match('/https?:\/\/\S+/i', $alamat, $m)) {
        return $m[0];
    }
    if (preg_match('/(-?\d+\.\d+)\s*,\s*(-?\d+\.\d+)/', $alamat, $coord)) {
        return 'https://www.google.com/maps?q=' . $coord[1] . ',' . $coord[2];
    }
    return null;
}

function format_wa_url(string $noHp): ?string
{
    $digits = preg_replace('/\D+/', '', $noHp);
    if ($digits === '') {
        return null;
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    return 'https://wa.me/' . $digits;
}

function resolve_foto_url(string $fotoPath): string
{
    $clean = trim(str_replace('\\', '/', $fotoPath));
    if ($clean === '') {
        return '';
    }
    if (preg_match('#^(https?://|data:image/)#i', $clean)) {
        return $clean;
    }

    if (preg_match('#/public/(.+)$#i', $clean, $m)) {
        $clean = 'public/' . ltrim($m[1], '/');
    }

    $rel = preg_replace('#^(\./|\.\./|/)+#', '', $clean);
    if (str_starts_with($rel, 'public/')) {
        $rel = substr($rel, strlen('public/'));
    }

    $publicRoot = realpath(__DIR__ . '/..');
    if ($publicRoot !== false) {
        $candidates = [
            $rel,
            'uploads/' . basename($rel),
            'uploads/rumah/' . basename($rel),
            'uploads/pelanggan/' . basename($rel),
        ];
        foreach ($candidates as $cand) {
            $candClean = ltrim(str_replace('\\', '/', $cand), '/');
            $diskPath = $publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candClean);
            if (is_file($diskPath)) {
                return '../' . $candClean;
            }
        }
    }

    if (str_starts_with($rel, 'uploads/')) {
        return '../' . $rel;
    }
    return '../../' . ltrim($rel, '/');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tugas Hari Ini - Teknisi InsanNet</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --bg-canvas: #eef2f8;
      --bg-surface: #ffffff;
      --bg-subtle: #f8fafc;
      --ink-primary: #0f172a;
      --ink-secondary: #475569;
      --ink-muted: #64748b;
      --line-soft: #e2e8f0;
      --line-strong: #cbd5e1;
      --brand-navy: #0f172a;
      --brand-slate: #1e293b;
      --brand-blue: #2563eb;
      --brand-blue-soft: #eff6ff;
      --sidebar-width: 252px;
      --radius-xl: 20px;
      --radius-lg: 16px;
      --radius-md: 12px;
      --shadow-card: 0 10px 30px -12px rgba(15, 23, 42, 0.08);
      --shadow-subtle: 0 2px 8px rgba(15, 23, 42, 0.04);
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      background:
        radial-gradient(circle at 0% 0%, rgba(37, 99, 235, 0.06), transparent 36%),
        radial-gradient(circle at 100% 10%, rgba(15, 23, 42, 0.05), transparent 32%),
        var(--bg-canvas);
      color: var(--ink-primary);
      font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      -webkit-font-smoothing: antialiased;
    }

    .app-shell {
      display: flex;
      min-height: 100vh;
    }

    .sidebar {
      width: var(--sidebar-width);
      flex-shrink: 0;
      background: linear-gradient(180deg, var(--brand-navy) 0%, var(--brand-slate) 100%);
      color: #ffffff;
      padding: 22px 14px;
      position: sticky;
      top: 0;
      height: 100vh;
      display: flex;
      flex-direction: column;
      border-right: 1px solid rgba(255, 255, 255, 0.06);
      z-index: 30;
      transition: transform 0.22s ease;
    }

    .brand-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 2px 10px;
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 1.25rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      color: #ffffff;
      text-decoration: none;
    }

    .brand-icon {
      width: 36px;
      height: 36px;
      border-radius: 11px;
      background: linear-gradient(135deg, rgba(59, 130, 246, 0.32), rgba(37, 99, 235, 0.16));
      border: 1px solid rgba(147, 197, 253, 0.35);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #93c5fd;
      font-size: 1.05rem;
    }

    .user-card {
      margin: 16px 6px 20px;
      padding: 12px 14px;
      border-radius: var(--radius-md);
      background: rgba(255, 255, 255, 0.06);
      border: 1px solid rgba(255, 255, 255, 0.09);
    }

    .user-role {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #93c5fd;
      display: block;
      margin-bottom: 2px;
    }

    .user-name {
      font-size: 0.92rem;
      font-weight: 700;
      color: #f8fafc;
      line-height: 1.3;
      display: block;
    }

    .user-handle {
      font-size: 0.78rem;
      color: #94a3b8;
    }

    .nav-label {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #64748b;
      padding: 0 12px 8px;
    }

    .side-link {
      display: flex;
      align-items: center;
      gap: 11px;
      color: #cbd5e1;
      text-decoration: none;
      padding: 10px 14px;
      border-radius: 11px;
      font-size: 0.9rem;
      font-weight: 600;
      margin-bottom: 4px;
      transition: all 0.16s ease;
    }

    .side-link i {
      font-size: 1rem;
      color: #94a3b8;
      transition: color 0.16s ease;
    }

    .side-link:hover {
      background: rgba(255, 255, 255, 0.07);
      color: #ffffff;
    }

    .side-link:hover i {
      color: #ffffff;
    }

    .side-link.active {
      background: linear-gradient(90deg, rgba(37, 99, 235, 0.36) 0%, rgba(37, 99, 235, 0.14) 100%);
      color: #ffffff;
      box-shadow: inset 3px 0 0 #60a5fa;
    }

    .side-link.active i {
      color: #93c5fd;
    }

    .sidebar-footer {
      margin-top: auto;
      padding-top: 16px;
      border-top: 1px solid rgba(255, 255, 255, 0.1);
    }

    .main-area {
      flex: 1;
      min-width: 0;
      padding: 28px 34px 48px;
    }

    .page-head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 16px;
      flex-wrap: wrap;
      margin-bottom: 24px;
    }

    .page-title {
      font-size: 1.65rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      margin: 0 0 4px;
      color: var(--ink-primary);
    }

    .page-desc {
      margin: 0;
      font-size: 0.9rem;
      color: var(--ink-muted);
    }

    .head-actions {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .btn-refresh {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 8px 15px;
      border-radius: 11px;
      background: var(--bg-surface);
      border: 1px solid var(--line-strong);
      color: var(--ink-primary);
      font-size: 0.85rem;
      font-weight: 700;
      text-decoration: none;
      box-shadow: var(--shadow-subtle);
      transition: all 0.16s ease;
    }

    .btn-refresh:hover {
      border-color: var(--brand-blue);
      color: var(--brand-blue);
      background: var(--brand-blue-soft);
    }

    .stat-box {
      background: var(--bg-surface);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-lg);
      padding: 18px 20px;
      box-shadow: var(--shadow-card);
      height: 100%;
      transition: transform 0.16s ease, border-color 0.16s ease;
    }

    .stat-box:hover {
      transform: translateY(-2px);
      border-color: var(--line-strong);
    }

    .stat-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 10px;
    }

    .stat-caption {
      font-size: 0.74rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--ink-muted);
    }

    .stat-badge-icon {
      width: 36px;
      height: 36px;
      border-radius: 10px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1rem;
    }

    .stat-num {
      font-size: 1.8rem;
      font-weight: 800;
      letter-spacing: -0.03em;
      line-height: 1.1;
      color: var(--ink-primary);
    }

    .workspace-card {
      background: var(--bg-surface);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-xl);
      padding: 24px;
      box-shadow: var(--shadow-card);
    }

    .filter-strip {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
      padding-bottom: 18px;
      margin-bottom: 22px;
      border-bottom: 1px solid var(--line-soft);
    }

    .filter-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 7px 14px;
      border-radius: 999px;
      font-size: 0.84rem;
      font-weight: 700;
      text-decoration: none;
      color: var(--ink-secondary);
      background: var(--bg-subtle);
      border: 1px solid var(--line-soft);
      transition: all 0.15s ease;
    }

    .filter-pill:hover {
      background: #f1f5f9;
      border-color: var(--line-strong);
      color: var(--ink-primary);
    }

    .filter-pill.active {
      background: var(--brand-navy);
      border-color: var(--brand-navy);
      color: #ffffff;
    }

    .filter-pill .count-tag {
      font-size: 0.75rem;
      font-weight: 800;
      padding: 2px 7px;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.08);
      color: inherit;
    }

    .filter-pill.active .count-tag {
      background: rgba(255, 255, 255, 0.18);
      color: #ffffff;
    }

    .task-item {
      background: var(--bg-subtle);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-lg);
      padding: 22px;
      margin-bottom: 18px;
      transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .task-item:last-child {
      margin-bottom: 0;
    }

    .task-item:hover {
      border-color: var(--line-strong);
      box-shadow: 0 8px 24px -12px rgba(15, 23, 42, 0.1);
    }

    .task-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 14px;
      flex-wrap: wrap;
      padding-bottom: 16px;
      margin-bottom: 16px;
      border-bottom: 1px dashed var(--line-strong);
    }

    .customer-name {
      font-size: 1.12rem;
      font-weight: 800;
      letter-spacing: -0.015em;
      color: var(--ink-primary);
      margin: 0;
    }

    .task-code {
      font-size: 0.78rem;
      font-weight: 700;
      color: var(--brand-blue);
      background: var(--brand-blue-soft);
      padding: 2px 8px;
      border-radius: 6px;
      margin-left: 6px;
      vertical-align: middle;
    }

    .customer-contact {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
      margin-top: 6px;
      font-size: 0.85rem;
      color: var(--ink-secondary);
    }

    .wa-link {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 3px 10px;
      border-radius: 999px;
      background: #ecfdf5;
      color: #047857;
      border: 1px solid #a7f3d0;
      font-size: 0.78rem;
      font-weight: 700;
      text-decoration: none;
      transition: background 0.15s ease;
    }

    .wa-link:hover {
      background: #d1fae5;
      color: #065f46;
    }

    .st-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 13px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 800;
      letter-spacing: 0.01em;
    }

    .st-menunggu { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
    .st-diproses { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
    .st-selesai  { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
    .st-kendala  { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }

    .detail-box {
      background: var(--bg-surface);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-md);
      padding: 14px 16px;
      height: 100%;
    }

    .detail-label {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 0.72rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--ink-muted);
      margin-bottom: 8px;
    }

    .detail-main {
      font-size: 0.94rem;
      font-weight: 700;
      color: var(--ink-primary);
      line-height: 1.35;
    }

    .detail-sub {
      font-size: 0.83rem;
      color: var(--ink-secondary);
      margin-top: 6px;
      line-height: 1.45;
    }

    .address-text {
      font-size: 0.85rem;
      color: var(--ink-secondary);
      line-height: 1.5;
      word-break: break-word;
    }

    .btn-map {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      margin-top: 10px;
      padding: 6px 12px;
      border-radius: 9px;
      font-size: 0.8rem;
      font-weight: 700;
      color: var(--brand-blue);
      background: var(--brand-blue-soft);
      border: 1px solid #bfdbfe;
      text-decoration: none;
      transition: all 0.15s ease;
    }

    .btn-map:hover {
      background: var(--brand-blue);
      border-color: var(--brand-blue);
      color: #ffffff;
    }

    .house-photo {
      width: 100%;
      height: 148px;
      object-fit: cover;
      border-radius: 10px;
      border: 1px solid var(--line-soft);
      display: block;
    }

    .house-empty {
      height: 148px;
      background: var(--bg-subtle);
      border: 1px dashed var(--line-strong);
      border-radius: 10px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding: 12px;
      color: var(--ink-muted);
      font-size: 0.8rem;
    }

    .form-update {
      margin-top: 16px;
      padding: 16px;
      background: var(--bg-surface);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-md);
    }

    .form-label-clean {
      font-size: 0.78rem;
      font-weight: 700;
      color: var(--ink-secondary);
      margin-bottom: 5px;
      display: block;
    }

    .form-select,
    .form-control {
      border-color: var(--line-strong);
      border-radius: 10px;
      font-size: 0.86rem;
      padding: 8px 11px;
    }

    .form-select:focus,
    .form-control:focus {
      border-color: var(--brand-blue);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .btn-save-task {
      background: var(--brand-navy);
      border: 1px solid var(--brand-navy);
      color: #ffffff;
      border-radius: 10px;
      padding: 8px 14px;
      font-size: 0.85rem;
      font-weight: 700;
      height: 36.5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      transition: all 0.16s ease;
    }

    .btn-save-task:hover {
      background: var(--brand-blue);
      border-color: var(--brand-blue);
      color: #ffffff;
    }

    .btn-data-teknis {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 6px 12px;
      border-radius: 9px;
      font-size: 0.8rem;
      font-weight: 700;
      color: var(--ink-primary);
      background: var(--bg-surface);
      border: 1px solid var(--line-strong);
      text-decoration: none;
      transition: all 0.15s ease;
    }

    .btn-data-teknis:hover {
      border-color: var(--brand-blue);
      color: var(--brand-blue);
      background: var(--brand-blue-soft);
    }

    .empty-panel {
      text-align: center;
      padding: 52px 24px;
      background: var(--bg-subtle);
      border: 1px dashed var(--line-strong);
      border-radius: var(--radius-lg);
    }

    .mobile-topbar {
      display: none;
    }

    .sidebar-backdrop {
      display: none;
    }

    @media (max-width: 960px) {
      .app-shell {
        display: block;
      }

      .mobile-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px 16px;
        background: var(--brand-navy);
        color: #ffffff;
        position: sticky;
        top: 0;
        z-index: 25;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.12);
      }

      .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        height: 100vh;
        transform: translateX(-100%);
      }

      .sidebar.open {
        transform: translateX(0);
      }

      .sidebar-backdrop.show {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.48);
        z-index: 20;
      }

      .main-area {
        padding: 20px 16px 40px;
      }

      .page-title {
        font-size: 1.4rem;
      }
    }
  </style>
</head>
<body>

<div class="mobile-topbar">
  <span class="brand" style="font-size:1.1rem;">
    <span class="brand-icon" style="width:30px;height:30px;font-size:0.95rem;"><i class="bi bi-hdd-network-fill"></i></span>
    <span>InsanNet</span>
  </span>
  <button type="button" class="btn btn-outline-light btn-sm rounded-3 px-2 py-1" id="btnToggleSidebar" aria-label="Buka menu">
    <i class="bi bi-list fs-5"></i>
  </button>
</div>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="app-shell">

  <aside class="sidebar" id="teknisiSidebar" aria-label="Navigasi Teknisi">
    <div class="brand-row">
      <a href="tugas.php" class="brand">
        <span class="brand-icon"><i class="bi bi-hdd-network-fill"></i></span>
        <span>InsanNet</span>
      </a>
    </div>

    <div class="user-card">
      <span class="user-role">Panel Teknisi</span>
      <span class="user-name"><?= $namaUser ?></span>
      <span class="user-handle">@<?= $usernameUser ?></span>
    </div>

    <?php
      $idTiketPertama = 0;
      if (!empty($daftarTugas) && is_array($daftarTugas)) {
          $firstRow = $daftarTugas[0];
          $idTiketPertama = (int) ($firstRow['id_tiket'] ?? $firstRow['id_tugas'] ?? 0);
      }
      $linkDataTeknis = $idTiketPertama > 0
          ? 'data_teknis.php?id_tiket=' . $idTiketPertama
          : 'data_teknis.php';
    ?>
    <div class="nav-label">Menu Utama</div>
    <a href="tugas.php" class="side-link active">
      <i class="bi bi-wrench-adjustable-circle-fill"></i>
      <span>Tugas Hari Ini</span>
    </a>
    <?php if ($idTiketPertama > 0): ?>
    <a href="<?= e_tugas($linkDataTeknis) ?>" class="side-link">
      <i class="bi bi-hdd-rack-fill"></i>
      <span>Data Teknis</span>
    </a>
    <?php else: ?>
    <span class="side-link opacity-50" style="cursor:not-allowed;" title="Belum ada tiket tugas">
      <i class="bi bi-hdd-rack-fill"></i>
      <span>Data Teknis</span>
    </span>
    <?php endif; ?>

    <div class="sidebar-footer">
      <form method="POST" action="../../app/auth/proses_logout.php" class="m-0">
        <input type="hidden" name="csrf_token" value="<?= e_tugas($csrfVal) ?>">
        <button type="submit" class="btn btn-outline-light btn-sm w-100 py-2 rounded-3 fw-semibold">
          <i class="bi bi-box-arrow-right me-1"></i> Keluar
        </button>
      </form>
    </div>
  </aside>

  <main class="main-area">
    <header class="page-head">
      <div>
        <h1 class="page-title">Tugas Hari Ini</h1>
        <p class="page-desc">Pantau titik ODP, rute sharelock pelanggan, dokumentasi foto rumah, dan perbarui status pemasangan.</p>
      </div>
      <div class="head-actions">
        <a href="tugas.php?status=<?= urlencode($filterStatus) ?>" class="btn-refresh">
          <i class="bi bi-arrow-clockwise"></i>
          <span>Muat Ulang</span>
        </a>
      </div>
    </header>

    <?php if ($pesanNotif !== ''): ?>
      <div class="alert alert-<?= e_tugas($tipeNotif) ?> d-flex align-items-center gap-2 rounded-3 mb-4 shadow-sm" role="alert">
        <i class="bi <?= $tipeNotif === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> fs-5"></i>
        <div class="fw-semibold small"><?= e_tugas($pesanNotif) ?></div>
      </div>
    <?php endif; ?>

    <section class="row g-3 mb-4" aria-label="Ringkasan Status Tugas">
      <div class="col-6 col-xl-3">
        <div class="stat-box">
          <div class="stat-top">
            <span class="stat-caption">Total Tugas</span>
            <span class="stat-badge-icon bg-primary-subtle text-primary"><i class="bi bi-list-task"></i></span>
          </div>
          <div class="stat-num"><?= (int) $counts['semua'] ?></div>
        </div>
      </div>

      <div class="col-6 col-xl-3">
        <div class="stat-box">
          <div class="stat-top">
            <span class="stat-caption">Menunggu</span>
            <span class="stat-badge-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-clock-history"></i></span>
          </div>
          <div class="stat-num text-warning-emphasis"><?= (int) $counts['menunggu'] ?></div>
        </div>
      </div>

      <div class="col-6 col-xl-3">
        <div class="stat-box">
          <div class="stat-top">
            <span class="stat-caption">Dipasang</span>
            <span class="stat-badge-icon bg-info-subtle text-info-emphasis"><i class="bi bi-tools"></i></span>
          </div>
          <div class="stat-num text-info-emphasis"><?= (int) $counts['diproses'] ?></div>
        </div>
      </div>

      <div class="col-6 col-xl-3">
        <div class="stat-box">
          <div class="stat-top">
            <span class="stat-caption">Selesai</span>
            <span class="stat-badge-icon bg-success-subtle text-success"><i class="bi bi-check2-circle"></i></span>
          </div>
          <div class="stat-num text-success"><?= (int) $counts['selesai'] ?></div>
        </div>
      </div>
    </section>

    <section class="workspace-card" aria-label="Daftar Tugas Teknisi">
      <div class="filter-strip">
        <?php
          $tabs = [
              'semua'    => 'Semua Tugas',
              'menunggu' => 'Menunggu',
              'diproses' => 'Dipasang',
              'selesai'  => 'Selesai',
              'kendala'  => 'Kendala',
          ];
        ?>
        <?php foreach ($tabs as $key => $label): ?>
          <a href="tugas.php?status=<?= urlencode($key) ?>" class="filter-pill <?= $filterStatus === $key ? 'active' : '' ?>">
            <span><?= e_tugas($label) ?></span>
            <span class="count-tag"><?= (int) ($counts[$key] ?? 0) ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <?php if ($queryError): ?>
        <div class="alert alert-warning d-flex align-items-center gap-2 rounded-3 mb-0" role="alert">
          <i class="bi bi-exclamation-triangle-fill fs-5"></i>
          <div class="small fw-semibold">Sebagian data tugas tidak dapat dimuat karena struktur tabel belum lengkap.</div>
        </div>
      <?php elseif (empty($tugasTampil)): ?>
        <div class="empty-panel">
          <i class="bi bi-inbox fs-1 text-secondary d-block mb-2"></i>
          <div class="fw-bold text-dark mb-1">Tidak ada tugas pada filter ini</div>
          <div class="small text-muted">Coba pilih tab status lain atau klik tombol Muat Ulang.</div>
        </div>
      <?php else: ?>
        <?php foreach ($tugasTampil as $tugas): ?>
          <?php
            $idTiketRow   = (int) ($tugas['id_tiket'] ?? $tugas['id_tugas'] ?? 0);
            $namaPel      = (string) ($tugas['nama_pelanggan'] ?? '-');
            $noHpRow      = (string) ($tugas['no_hp'] ?? '-');
            $alamatRow    = (string) ($tugas['alamat'] ?? '');
            $namaPaket    = (string) ($tugas['nama_paket'] ?? 'Paket Internet');
            $kecepatanRow = $tugas['kecepatan_mbps'] ?? null;
            $namaOdp      = (string) ($tugas['nama_odp'] ?? 'Belum ditentukan');
            $wilayahOdp   = (string) ($tugas['wilayah_odp'] ?? '');
            $catatanRow   = (string) ($tugas['catatan_teknisi'] ?? '');
            $statusNorm   = (string) ($tugas['status_norm'] ?? 'menunggu');
            $fotoUrl      = resolve_foto_url((string) ($tugas['foto_rumah'] ?? ''));
            $mapsUrl      = ekstrak_maps_url($alamatRow);
            $waUrl        = format_wa_url($noHpRow);
          ?>
          <article class="task-item">
            <div class="task-header">
              <div>
                <h2 class="customer-name">
                  <?= e_tugas($namaPel) ?>
                  <span class="task-code">#TKT-<?= $idTiketRow ?></span>
                </h2>
                <div class="customer-contact">
                  <span><i class="bi bi-telephone me-1"></i><?= e_tugas($noHpRow) ?></span>
                  <?php if ($waUrl !== null): ?>
                    <a href="<?= e_tugas($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="wa-link">
                      <i class="bi bi-whatsapp"></i> Chat WA
                    </a>
                  <?php endif; ?>
                  <?php if ($idTiketRow > 0): ?>
                    <a href="data_teknis.php?id_tiket=<?= $idTiketRow ?>" class="btn-data-teknis">
                      <i class="bi bi-hdd-rack"></i> Isi Data Teknis
                    </a>
                  <?php endif; ?>
                </div>
              </div>
              <div>
                <?= badge_status_html($statusNorm) ?>
              </div>
            </div>

            <div class="row g-3">
              <div class="col-12 col-md-4">
                <div class="detail-box">
                  <div class="detail-label"><i class="bi bi-wifi"></i> Paket &amp; Titik ODP</div>
                  <div class="detail-main">
                    <?= e_tugas($namaPaket) ?>
                    <?php if ($kecepatanRow !== null && $kecepatanRow !== ''): ?>
                      <span class="text-primary">(<?= e_tugas($kecepatanRow) ?> Mbps)</span>
                    <?php endif; ?>
                  </div>
                  <div class="detail-sub">
                    <strong>ODP:</strong> <?= e_tugas($namaOdp) ?>
                    <?php if ($wilayahOdp !== ''): ?>
                      <br><span class="text-muted">Wilayah: <?= e_tugas($wilayahOdp) ?></span>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <div class="col-12 col-md-5">
                <div class="detail-box">
                  <div class="detail-label"><i class="bi bi-geo-alt"></i> Alamat &amp; Sharelock</div>
                  <div class="address-text"><?= nl2br(e_tugas($alamatRow !== '' ? $alamatRow : '-')) ?></div>
                  <?php if ($mapsUrl !== null): ?>
                    <a href="<?= e_tugas($mapsUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn-map">
                      <i class="bi bi-map"></i> Buka Peta Lokasi
                    </a>
                  <?php endif; ?>
                </div>
              </div>

              <div class="col-12 col-md-3">
                <div class="detail-box">
                  <div class="detail-label"><i class="bi bi-house-door"></i> Foto Rumah</div>
                  <?php if ($fotoUrl !== ''): ?>
                    <a href="<?= e_tugas($fotoUrl) ?>" target="_blank" rel="noopener noreferrer">
                      <img src="<?= e_tugas($fotoUrl) ?>" alt="Foto rumah <?= e_tugas($namaPel) ?>" class="house-photo">
                    </a>
                  <?php else: ?>
                    <div class="house-empty">
                      <i class="bi bi-image fs-4 mb-1"></i>
                      <span>Belum ada foto rumah</span>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <form method="POST" action="../../app/teknisi/update_tugas.php" class="form-update">
              <input type="hidden" name="csrf_token" value="<?= e_tugas($csrfVal) ?>">
              <input type="hidden" name="id_tiket" value="<?= $idTiketRow ?>">
              <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                  <label class="form-label-clean" for="status_<?= $idTiketRow ?>">Perbarui Status Tugas</label>
                  <select id="status_<?= $idTiketRow ?>" name="status_tiket" class="form-select">
                    <option value="menunggu" <?= $statusNorm === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="diproses" <?= $statusNorm === 'diproses' ? 'selected' : '' ?>>Dipasang / Proses</option>
                    <option value="selesai" <?= $statusNorm === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                    <option value="kendala" <?= $statusNorm === 'kendala' ? 'selected' : '' ?>>Kendala</option>
                  </select>
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label-clean" for="catatan_<?= $idTiketRow ?>">Catatan Teknisi</label>
                  <input type="text" id="catatan_<?= $idTiketRow ?>" name="catatan" class="form-control"
                         value="<?= e_tugas($catatanRow) ?>" placeholder="Catatan pemasangan, ODP, atau kendala...">
                </div>
                <div class="col-12 col-md-2">
                  <button type="submit" class="btn-save-task w-100">
                    <i class="bi bi-check2"></i> Simpan
                  </button>
                </div>
              </div>
            </form>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  (function () {
    const btn = document.getElementById('btnToggleSidebar');
    const sidebar = document.getElementById('teknisiSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (btn && sidebar && backdrop) {
      function toggleDrawer(forceClose) {
        const shouldOpen = forceClose ? false : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', shouldOpen);
        backdrop.classList.toggle('show', shouldOpen);
      }
      btn.addEventListener('click', function () { toggleDrawer(false); });
      backdrop.addEventListener('click', function () { toggleDrawer(true); });
    }
  })();
</script>
</body>
</html>