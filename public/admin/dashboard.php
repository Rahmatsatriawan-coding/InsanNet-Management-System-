<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/config/database.php';


$namaUser = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$tahunIni = date('Y');
$bulanIni = date('Y-m');

$pelangganAktif    = 0;
$pelangganIsolir   = 0;
$pelangganNonaktif = 0;
$pendapatanBulan   = 0.0;
$totalTunggakan    = 0.0;

$bulanAngka     = ['01','02','03','04','05','06','07','08','09','10','11','12'];
$bulanLabel     = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Ags','Sep','Okt','Nov','Des'];
$pasangPerBulan = array_fill(0, 12, 0);
$gangguanBulan  = array_fill(0, 12, 0);

function has_table(mysqli $koneksi, string $tableName): bool
{
    $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $tableName);
    if ($safe === '') {
        return false;
    }
    try {
        $stmt = $koneksi->prepare(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('s', $safe);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    } catch (Throwable $e) {
        return false;
    }
}

function get_cols(mysqli $koneksi, string $tableName): array
{
    $cols = [];
    $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $tableName);
    if ($safe === '') {
        return $cols;
    }
    try {
        $res = $koneksi->query("SHOW COLUMNS FROM `{$safe}`");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                if (!empty($r['Field'])) {
                    $cols[strtolower((string) $r['Field'])] = (string) $r['Field'];
                }
            }
        }
    } catch (Throwable $e) {
        return [];
    }
    return $cols;
}

function pick_column(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

if (isset($koneksi) && $koneksi instanceof mysqli) {

    // 1. Jumlah pelanggan per status
    if (has_table($koneksi, 'pelanggan')) {
        $pCols = get_cols($koneksi, 'pelanggan');
        $colStatusPel = pick_column($pCols, ['status_pelanggan', 'status', 'status_instalasi']);
        if ($colStatusPel !== null) {
            try {
                $resPel = $koneksi->query(
                    "SELECT LOWER(TRIM(`{$colStatusPel}`)) AS st, COUNT(*) AS jml
                     FROM `pelanggan`
                     GROUP BY LOWER(TRIM(`{$colStatusPel}`))"
                );
                if ($resPel) {
                    while ($row = $resPel->fetch_assoc()) {
                        $jml = (int) ($row['jml'] ?? 0);
                        $st  = (string) ($row['st'] ?? '');
                        if (in_array($st, ['aktif', 'selesai'], true)) {
                            $pelangganAktif += $jml;
                        } elseif (in_array($st, ['isolir', 'terisolir'], true)) {
                            $pelangganIsolir += $jml;
                        } elseif (in_array($st, ['nonaktif', 'non_aktif', 'berhenti', 'ditolak'], true)) {
                            $pelangganNonaktif += $jml;
                        }
                    }
                }
            } catch (Throwable $e) {
                // Abaikan jika gagal baca status pelanggan
            }
        }

        // 4. Pemasangan baru per bulan (pelanggan terdaftar tahun ini)
        $colTglDaftar = pick_column($pCols, ['tanggal_daftar', 'created_at', 'tgl_daftar']);
        if ($colTglDaftar !== null) {
            try {
                $stmt = $koneksi->prepare(
                    "SELECT DATE_FORMAT(`{$colTglDaftar}`, '%m') AS bln, COUNT(*) AS jml
                     FROM `pelanggan`
                     WHERE `{$colTglDaftar}` IS NOT NULL AND YEAR(`{$colTglDaftar}`) = ?
                     GROUP BY DATE_FORMAT(`{$colTglDaftar}`, '%m')"
                );
                if ($stmt) {
                    $stmt->bind_param('s', $tahunIni);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $idx = array_search((string) ($row['bln'] ?? ''), $bulanAngka, true);
                        if ($idx !== false) {
                            $pasangPerBulan[$idx] = (int) ($row['jml'] ?? 0);
                        }
                    }
                    $stmt->close();
                }
            } catch (Throwable $e) {
                // Abaikan jika format kolom tanggal berbeda
            }
        }
    }

    // 2. Pendapatan bulan berjalan: pembayaran yang sudah terkonfirmasi
    if (has_table($koneksi, 'pembayaran')) {
        $payCols = get_cols($koneksi, 'pembayaran');
        $colJumlahBayar = pick_column($payCols, ['jumlah_bayar', 'nominal', 'total_bayar', 'jumlah']);
        $colTglBayar    = pick_column($payCols, ['tanggal_bayar', 'tgl_bayar', 'created_at']);
        $colStatusBayar = pick_column($payCols, ['status_konfirmasi', 'status_pembayaran', 'status']);

        if ($colJumlahBayar !== null && $colTglBayar !== null) {
            try {
                $sqlPay = "SELECT COALESCE(SUM(`{$colJumlahBayar}`), 0) AS total
                           FROM `pembayaran`
                           WHERE DATE_FORMAT(`{$colTglBayar}`, '%Y-%m') = ?";
                if ($colStatusBayar !== null) {
                    $sqlPay .= " AND LOWER(TRIM(`{$colStatusBayar}`)) IN ('terkonfirmasi', 'lunas', 'berhasil', 'valid', 'approved')";
                }
                $stmt = $koneksi->prepare($sqlPay);
                if ($stmt) {
                    $stmt->bind_param('s', $bulanIni);
                    $stmt->execute();
                    $rowPay = $stmt->get_result()->fetch_assoc();
                    $pendapatanBulan = (float) ($rowPay['total'] ?? 0);
                    $stmt->close();
                }
            } catch (Throwable $e) {
                // Abaikan jika gagal hitung pendapatan
            }
        }
    }

    // 3. Total tunggakan: tagihan belum dibayar atau terlambat
    if (has_table($koneksi, 'tagihan')) {
        $tagCols = get_cols($koneksi, 'tagihan');
        $colJumlahTag = pick_column($tagCols, ['jumlah_tagihan', 'total_tagihan', 'nominal', 'jumlah']);
        $colStatusTag = pick_column($tagCols, ['status_tagihan', 'status']);

        if ($colJumlahTag !== null) {
            try {
                $sqlTung = "SELECT COALESCE(SUM(`{$colJumlahTag}`), 0) AS total FROM `tagihan`";
                if ($colStatusTag !== null) {
                    $sqlTung .= " WHERE LOWER(TRIM(`{$colStatusTag}`)) IN ('belum_bayar', 'belum lunas', 'terlambat', 'jatuh_tempo', 'unpaid')";
                }
                $resTung = $koneksi->query($sqlTung);
                if ($resTung) {
                    $rowTung = $resTung->fetch_assoc();
                    $totalTunggakan = (float) ($rowTung['total'] ?? 0);
                }
            } catch (Throwable $e) {
                // Abaikan jika gagal hitung tunggakan
            }
        }
    }

    // 5. Gangguan per bulan: tiket jenis perbaikan tahun ini
    if (has_table($koneksi, 'tiket')) {
        $tikCols = get_cols($koneksi, 'tiket');
        $colTglTiket   = pick_column($tikCols, ['created_at', 'tanggal_lapor', 'tgl_tiket', 'tanggal']);
        $colJenisTiket = pick_column($tikCols, ['jenis_tiket', 'kategori', 'jenis']);

        if ($colTglTiket !== null) {
            try {
                $sqlTik = "SELECT DATE_FORMAT(`{$colTglTiket}`, '%m') AS bln, COUNT(*) AS jml
                           FROM `tiket`
                           WHERE `{$colTglTiket}` IS NOT NULL AND YEAR(`{$colTglTiket}`) = ?";
                if ($colJenisTiket !== null) {
                    $sqlTik .= " AND LOWER(TRIM(`{$colJenisTiket}`)) IN ('perbaikan', 'gangguan', 'tiket_gangguan')";
                }
                $sqlTik .= " GROUP BY DATE_FORMAT(`{$colTglTiket}`, '%m')";

                $stmt = $koneksi->prepare($sqlTik);
                if ($stmt) {
                    $stmt->bind_param('s', $tahunIni);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $idx = array_search((string) ($row['bln'] ?? ''), $bulanAngka, true);
                        if ($idx !== false) {
                            $gangguanBulan[$idx] = (int) ($row['jml'] ?? 0);
                        }
                    }
                    $stmt->close();
                }
            } catch (Throwable $e) {
                // Abaikan jika gagal hitung tiket gangguan
            }
        }
    }
}

$totalPasangTahun    = array_sum($pasangPerBulan);
$totalGangguanTahun = array_sum($gangguanBulan);
$maksNilai          = max(1, max($pasangPerBulan), max($gangguanBulan));
$tinggiMaksPx       = 176;
$filePenggunaAda    = file_exists(__DIR__ . '/pengguna.php');
$csrfVal            = function_exists('csrf_token') ? (string) csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard Admin - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --navy-dark: #0f172a;
      --navy-mid: #1e293b;
      --surface-bg: #f4f7fb;
      --card-bg: #ffffff;
      --border-soft: #e2e8f0;
      --text-main: #0f172a;
      --text-sub: #64748b;
      --accent-blue: #2563eb;
      --accent-indigo: #1e3a8a;
      --accent-amber: #f59e0b;
      --sidebar-w: 248px;
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      background: var(--surface-bg);
      color: var(--text-main);
      font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    .app {
      display: flex;
      min-height: 100vh;
    }

    /* Sidebar */
    .sidebar {
      width: var(--sidebar-w);
      flex-shrink: 0;
      background: linear-gradient(180deg, var(--navy-dark) 0%, var(--navy-mid) 100%);
      color: #ffffff;
      padding: 22px 14px;
      position: sticky;
      top: 0;
      height: 100vh;
      display: flex;
      flex-direction: column;
      box-shadow: 4px 0 24px rgba(15, 23, 42, 0.08);
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 1.28rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      padding: 4px 12px;
      color: #ffffff;
    }

    .brand-icon {
      width: 34px;
      height: 34px;
      border-radius: 10px;
      background: rgba(59, 130, 246, 0.22);
      border: 1px solid rgba(147, 197, 253, 0.35);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #93c5fd;
      font-size: 1.05rem;
    }

    .user-pill {
      margin: 14px 8px 18px;
      padding: 10px 12px;
      border-radius: 12px;
      background: rgba(255, 255, 255, 0.06);
      border: 1px solid rgba(255, 255, 255, 0.08);
    }

    .user-pill .role-label {
      font-size: 0.72rem;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #94a3b8;
      display: block;
    }

    .user-pill .role-name {
      font-size: 0.9rem;
      font-weight: 600;
      color: #f8fafc;
    }

    .nav-group-label {
      font-size: 0.72rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.07em;
      color: #64748b;
      padding: 0 14px 8px;
    }

    .sidebar a {
      display: flex;
      align-items: center;
      gap: 11px;
      color: #cbd5e1;
      text-decoration: none;
      padding: 10px 14px;
      border-radius: 10px;
      font-size: 0.92rem;
      font-weight: 500;
      margin-bottom: 4px;
      transition: all 0.16s ease;
    }

    .sidebar a i {
      font-size: 1rem;
      opacity: 0.88;
    }

    .sidebar a:hover {
      background: rgba(255, 255, 255, 0.08);
      color: #ffffff;
      transform: translateX(2px);
    }

    .sidebar a.active {
      background: linear-gradient(90deg, rgba(37, 99, 235, 0.34) 0%, rgba(37, 99, 235, 0.14) 100%);
      color: #ffffff;
      font-weight: 600;
      border-left: 3px solid #60a5fa;
      padding-left: 11px;
    }

    .logout-box {
      margin-top: auto;
      padding-top: 16px;
      border-top: 1px solid rgba(255, 255, 255, 0.09);
    }

    /* Main Content */
    .content {
      flex: 1;
      min-width: 0;
      padding: 28px 32px 44px;
    }

    .topbar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
      margin-bottom: 24px;
    }

    .topbar h1 {
      font-size: 1.65rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      margin: 0 0 4px;
      color: var(--text-main);
    }

    .topbar .subtitle {
      font-size: 0.88rem;
      color: var(--text-sub);
      margin: 0;
    }

    .period-badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: #ffffff;
      border: 1px solid var(--border-soft);
      color: #334155;
      padding: 8px 14px;
      border-radius: 999px;
      font-size: 0.84rem;
      font-weight: 600;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }

    /* Stat Cards */
    .stat-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 20px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      transition: transform 0.18s ease, box-shadow 0.18s ease;
      height: 100%;
    }

    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
    }

    .stat-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 12px;
    }

    .stat-label {
      font-size: 0.86rem;
      font-weight: 600;
      color: var(--text-sub);
    }

    .stat-icon {
      width: 38px;
      height: 38px;
      border-radius: 11px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.05rem;
    }

    .icon-green  { background: #dcfce7; color: #15803d; }
    .icon-yellow { background: #fef3c7; color: #b45309; }
    .icon-gray   { background: #f1f5f9; color: #475569; }
    .icon-blue   { background: #dbeafe; color: #1d4ed8; }
    .icon-red    { background: #fee2e2; color: #b91c1c; }

    .stat-value {
      font-size: 1.9rem;
      font-weight: 800;
      letter-spacing: -0.03em;
      line-height: 1.15;
    }

    .stat-value.money {
      font-size: 1.65rem;
    }

    .v-green  { color: #15803d; }
    .v-yellow { color: #b45309; }
    .v-gray   { color: #334155; }
    .v-blue   { color: #0f172a; }
    .v-red    { color: #b91c1c; }

    .stat-meta {
      margin-top: 8px;
      font-size: 0.78rem;
      color: #94a3b8;
    }

    /* Chart Panel */
    .panel-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 22px 24px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      height: 100%;
    }

    .panel-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 14px;
    }

    .panel-title {
      font-size: 1.02rem;
      font-weight: 700;
      color: var(--text-main);
      margin: 0 0 2px;
    }

    .panel-sub {
      font-size: 0.82rem;
      color: var(--text-sub);
      margin: 0;
    }

    .legend-row {
      display: flex;
      align-items: center;
      gap: 16px;
      font-size: 0.82rem;
      font-weight: 600;
      color: #475569;
    }

    .legend-item {
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }

    .legend-dot {
      width: 11px;
      height: 11px;
      border-radius: 3px;
      display: inline-block;
    }

    .chart-wrap {
      margin-top: 12px;
      padding: 18px 10px 6px;
      border-radius: 12px;
      background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
      border: 1px solid #edf2f7;
    }

    .chart {
      display: grid;
      grid-template-columns: repeat(12, minmax(0, 1fr));
      gap: 8px;
      align-items: end;
      height: 204px;
      padding-bottom: 8px;
      border-bottom: 1px solid var(--border-soft);
    }

    .col-month {
      display: flex;
      flex-direction: column;
      align-items: center;
      height: 100%;
      justify-content: flex-end;
    }

    .grp {
      display: flex;
      align-items: flex-end;
      justify-content: center;
      gap: 4px;
      height: 176px;
      width: 100%;
    }

    .bar {
      width: 11px;
      border-radius: 5px 5px 1px 1px;
      min-height: 3px;
      transition: opacity 0.15s ease, transform 0.15s ease;
    }

    .bar:hover {
      opacity: 0.85;
      transform: scaleY(1.02);
    }

    .bar.pasang {
      background: linear-gradient(180deg, #2563eb 0%, #1e3a8a 100%);
    }

    .bar.gangguan {
      background: linear-gradient(180deg, #fbbf24 0%, #d97706 100%);
    }

    .bln {
      text-align: center;
      font-size: 0.76rem;
      font-weight: 600;
      color: var(--text-sub);
      margin-top: 8px;
    }

    .finance-stack {
      display: flex;
      flex-direction: column;
      gap: 16px;
      height: 100%;
    }

    @media (max-width: 900px) {
      .app {
        flex-direction: column;
      }

      .sidebar {
        position: static;
        width: 100%;
        height: auto;
      }

      .content {
        padding: 20px 16px 36px;
      }

      .bar {
        width: 8px;
      }
    }
  </style>
</head>
<body>
<div class="app">

  <nav class="sidebar">
    <div class="brand">
      <span class="brand-icon"><i class="bi bi-hdd-network-fill"></i></span>
      <span>InsanNet</span>
    </div>

    <div class="user-pill">
      <span class="role-label">Administrator</span>
      <span class="role-name"><?= $namaUser ?></span>
    </div>

    <div class="nav-group-label">Menu Utama</div>
    <a href="dashboard.php" class="active"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="persetujuan.php"><i class="bi bi-person-check-fill"></i><span>Persetujuan</span></a>
    <a href="penjadwalan.php"><i class="bi bi-calendar-check-fill"></i><span>Penjadwalan</span></a>
    <a href="tagihan.php"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>
    <a href="laporan.php"><i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span></a>
    <?php if ($filePenggunaAda): ?>
      <a href="pengguna.php"><i class="bi bi-people-fill"></i><span>Akun Pengguna</span></a>
    <?php endif; ?>

    <div class="logout-box">
      <form method="POST" action="../../app/auth/proses_logout.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-outline-light btn-sm w-100 py-2 rounded-3">
          <i class="bi bi-box-arrow-right me-1"></i> Keluar
        </button>
      </form>
    </div>
  </nav>

  <main class="content">
    <div class="topbar">
      <div>
        <h1>Dashboard Admin</h1>
        <p class="subtitle">Ringkasan status pelanggan, aktivitas jaringan, dan keuangan layanan.</p>
      </div>
      <div class="period-badge">
        <i class="bi bi-calendar3 text-primary"></i>
        <span>Periode <?= htmlspecialchars(date('M Y'), ENT_QUOTES, 'UTF-8') ?></span>
      </div>
    </div>

    <!-- Baris 1: Status Pelanggan -->
    <div class="row g-4 mb-4">
      <div class="col-12 col-md-4">
        <div class="stat-card">
          <div class="stat-top">
            <span class="stat-label">Pelanggan aktif</span>
            <span class="stat-icon icon-green"><i class="bi bi-check-circle-fill"></i></span>
          </div>
          <div class="stat-value v-green"><?= str_pad((string) $pelangganAktif, 3, '0', STR_PAD_LEFT) ?></div>
          <div class="stat-meta">Layanan berjalan normal</div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="stat-card">
          <div class="stat-top">
            <span class="stat-label">Pelanggan isolir</span>
            <span class="stat-icon icon-yellow"><i class="bi bi-exclamation-triangle-fill"></i></span>
          </div>
          <div class="stat-value v-yellow"><?= str_pad((string) $pelangganIsolir, 3, '0', STR_PAD_LEFT) ?></div>
          <div class="stat-meta">Pembatasan sementara layanan</div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="stat-card">
          <div class="stat-top">
            <span class="stat-label">Pelanggan nonaktif</span>
            <span class="stat-icon icon-gray"><i class="bi bi-slash-circle-fill"></i></span>
          </div>
          <div class="stat-value v-gray"><?= str_pad((string) $pelangganNonaktif, 3, '0', STR_PAD_LEFT) ?></div>
          <div class="stat-meta">Tidak aktif / dihentikan</div>
        </div>
      </div>
    </div>

    <!-- Baris 2: Grafik Bulanan & Ringkasan Keuangan -->
    <div class="row g-4 align-items-stretch">
      <div class="col-12 col-lg-8">
        <div class="panel-card">
          <div class="panel-header">
            <div>
              <h2 class="panel-title">Pemasangan dan gangguan per bulan (<?= $tahunIni ?>)</h2>
              <p class="panel-sub">Total <?= (int) $totalPasangTahun ?> pemasangan baru dan <?= (int) $totalGangguanTahun ?> tiket gangguan tahun ini.</p>
            </div>
            <div class="legend-row">
              <span class="legend-item"><span class="legend-dot" style="background:#2563eb"></span>Pemasangan baru</span>
              <span class="legend-item"><span class="legend-dot" style="background:#f59e0b"></span>Gangguan</span>
            </div>
          </div>

          <div class="chart-wrap">
            <div class="chart">
              <?php for ($i = 0; $i < 12; $i++): ?>
                <?php
                  $pxPasang   = $pasangPerBulan[$i] > 0 ? max(6, (int) round(($pasangPerBulan[$i] / $maksNilai) * $tinggiMaksPx)) : 2;
                  $pxGangguan = $gangguanBulan[$i] > 0 ? max(6, (int) round(($gangguanBulan[$i] / $maksNilai) * $tinggiMaksPx)) : 2;
                ?>
                <div class="col-month">
                  <div class="grp">
                    <div class="bar pasang" style="height:<?= $pxPasang ?>px" title="<?= $bulanLabel[$i] ?> - Pemasangan: <?= $pasangPerBulan[$i] ?>"></div>
                    <div class="bar gangguan" style="height:<?= $pxGangguan ?>px" title="<?= $bulanLabel[$i] ?> - Gangguan: <?= $gangguanBulan[$i] ?>"></div>
                  </div>
                  <div class="bln"><?= $bulanLabel[$i] ?></div>
                </div>
              <?php endfor; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-lg-4">
        <div class="finance-stack">
          <div class="stat-card">
            <div class="stat-top">
              <span class="stat-label">Pendapatan bulan berjalan</span>
              <span class="stat-icon icon-blue"><i class="bi bi-wallet2"></i></span>
            </div>
            <div class="stat-value money v-blue">Rp <?= number_format($pendapatanBulan, 0, ',', '.') ?></div>
            <div class="stat-meta">Pembayaran terkonfirmasi bulan ini</div>
          </div>

          <div class="stat-card">
            <div class="stat-top">
              <span class="stat-label">Total tunggakan</span>
              <span class="stat-icon icon-red"><i class="bi bi-cash-stack"></i></span>
            </div>
            <div class="stat-value money v-red">Rp <?= number_format($totalTunggakan, 0, ',', '.') ?></div>
            <div class="stat-meta">Tagihan belum bayar / terlambat</div>
          </div>
        </div>
      </div>
    </div>
  </main>

</div>
</body>
</html>