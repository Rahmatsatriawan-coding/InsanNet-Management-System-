<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/config/database.php';

$namaUser = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$periode  = (string) ($_GET['periode'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
    $periode = date('Y-m');
}

$daftarSales = [];
$totalTargetPeriode   = 0;
$totalCapaianPeriode = 0;

if (isset($koneksi) && $koneksi instanceof mysqli) {
    $stmt = $koneksi->prepare(
        "SELECT p.id_pengguna, p.nama_lengkap,
                COALESCE(t.target_pendaftaran, 0) AS target,
                (SELECT COUNT(*) FROM pelanggan pl
                  WHERE pl.id_sales = p.id_pengguna
                    AND DATE_FORMAT(pl.tanggal_daftar, '%Y-%m') = ?) AS capaian
         FROM pengguna p
         LEFT JOIN target_sales t ON t.id_sales = p.id_pengguna AND t.periode = ?
         WHERE p.peran = 'sales' AND p.status_aktif = 1
         ORDER BY p.nama_lengkap"
    );
    if ($stmt) {
        $stmt->bind_param('ss', $periode, $periode);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $daftarSales[] = $row;
            $totalTargetPeriode  += (int) ($row['target'] ?? 0);
            $totalCapaianPeriode += (int) ($row['capaian'] ?? 0);
        }
        $stmt->close();
    }
}

$pesan = [
    'ok=1'          => ['success', 'Target berhasil disimpan.'],
    'error=sales'   => ['danger',  'Sales tidak valid.'],
    'error=periode' => ['danger',  'Periode harus format YYYY-MM.'],
    'error=target'  => ['danger',  'Target harus angka bulat.'],
    'error=simpan'  => ['danger',  'Gagal menyimpan target.'],
    'error=metode'  => ['danger',  'Metode tidak valid.'],
];
$infoKey = null;
foreach (array_keys($pesan) as $k) {
    [$paramName, $paramVal] = explode('=', $k, 2);
    if (isset($_GET[$paramName]) && (string) $_GET[$paramName] === $paramVal) {
        $infoKey = $k;
    }
}

$filePenggunaAda = file_exists(__DIR__ . '/pengguna.php');
$csrfVal         = function_exists('csrf_token') ? (string) csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Target Sales - InsanNet</title>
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
      margin-bottom: 22px;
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

    .filter-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 18px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      margin-bottom: 22px;
    }

    .summary-strip {
      display: flex;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
    }

    .summary-pill {
      background: #f8fafc;
      border: 1px solid var(--border-soft);
      border-radius: 12px;
      padding: 8px 14px;
      font-size: 0.84rem;
    }

    .summary-pill span {
      color: var(--text-sub);
      margin-right: 4px;
    }

    .panel-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 22px 24px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      margin-bottom: 22px;
    }

    .panel-title {
      font-size: 1.04rem;
      font-weight: 700;
      color: var(--text-main);
      margin: 0 0 16px;
      padding-bottom: 12px;
      border-bottom: 1px solid #eef2f6;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .form-label {
      font-size: 0.83rem;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }

    .form-control, .form-select {
      border-color: #cbd5e1;
      border-radius: 10px;
      font-size: 0.9rem;
    }

    .form-control:focus, .form-select:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .table {
      margin-bottom: 0;
      --bs-table-bg: transparent;
    }

    .table thead th {
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #475569;
      background: #f8fafc;
      border-top: 1px solid var(--border-soft);
      border-bottom: 1px solid var(--border-soft);
      padding: 12px 14px;
      white-space: nowrap;
    }

    .table tbody td {
      padding: 14px;
      border-color: #eef2f6;
      vertical-align: middle;
      font-size: 0.9rem;
    }

    .table tbody tr:hover {
      background: #f8fafc;
    }

    .progress {
      height: 7px;
      border-radius: 999px;
      background: #e2e8f0;
      margin-top: 6px;
    }

    .empty-state {
      padding: 36px 16px !important;
      color: var(--text-sub);
      font-size: 0.92rem;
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
    <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="persetujuan.php"><i class="bi bi-person-check-fill"></i><span>Persetujuan</span></a>
    <a href="penjadwalan.php"><i class="bi bi-calendar-check-fill"></i><span>Penjadwalan</span></a>
    <a href="tagihan.php?periode=<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>
    <a href="laporan.php?periode=<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span></a>
    <a href="target.php" class="active"><i class="bi bi-bullseye"></i><span>Target Sales</span></a>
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
        <h1>Target Sales</h1>
        <p class="subtitle">Atur target pendaftaran pelanggan bulanan dan pantau capaian tim sales aktif.</p>
      </div>
    </div>

    <?php if ($infoKey): ?>
      <div class="alert alert-<?= htmlspecialchars($pesan[$infoKey][0], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show rounded-3 mb-4" role="alert">
        <?= htmlspecialchars($pesan[$infoKey][1], ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <div class="filter-card">
      <div class="d-flex justify-content-between align-items-end gap-3 flex-wrap">
        <form method="GET" class="d-flex gap-2 align-items-end flex-wrap">
          <div>
            <label for="periode_filter" class="form-label">Periode</label>
            <input type="month" id="periode_filter" name="periode" class="form-control" style="height:42px;min-width:190px;"
                   value="<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <button type="submit" class="btn btn-outline-primary px-3 rounded-3 fw-semibold" style="height:42px;">
            <i class="bi bi-search me-1"></i> Tampilkan
          </button>
        </form>

        <div class="summary-strip">
          <div class="summary-pill">
            <span>Total Target:</span>
            <strong><?= (int) $totalTargetPeriode ?></strong>
          </div>
          <div class="summary-pill">
            <span>Total Capaian:</span>
            <strong class="text-primary"><?= (int) $totalCapaianPeriode ?></strong>
          </div>
        </div>
      </div>
    </div>

    <div class="panel-card">
      <h2 class="panel-title"><i class="bi bi-bar-chart-steps text-primary"></i> Rekap Target &amp; Capaian Sales</h2>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Sales</th>
              <th class="text-end">Target</th>
              <th class="text-end">Capaian</th>
              <th style="min-width:170px;">Progress</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarSales)): ?>
              <tr>
                <td colspan="4" class="text-center empty-state">Belum ada sales aktif.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($daftarSales as $s): ?>
                <?php
                  $tgtVal = (int) ($s['target'] ?? 0);
                  $capVal = (int) ($s['capaian'] ?? 0);
                  $pct    = $tgtVal > 0 ? min(100, (int) round(($capVal / $tgtVal) * 100)) : ($capVal > 0 ? 100 : 0);
                ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars((string) ($s['nama_lengkap'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-end fw-semibold"><?= $tgtVal > 0 ? $tgtVal : '-' ?></td>
                  <td class="text-end fw-bold text-primary"><?= $capVal ?></td>
                  <td>
                    <div class="d-flex justify-content-between small text-muted">
                      <span><?= $pct ?>%</span>
                    </div>
                    <div class="progress">
                      <div class="progress-bar bg-primary" role="progressbar" style="width:<?= $pct ?>%" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="panel-card">
      <h2 class="panel-title"><i class="bi bi-sliders text-primary"></i> Atur Target</h2>
      <form method="POST" action="../../app/admin/target_simpan.php" class="row g-3 align-items-end">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">
        <div class="col-12 col-md-4">
          <label for="id_sales" class="form-label">Sales</label>
          <select id="id_sales" name="id_sales" class="form-select" required>
            <option value="">Pilih sales</option>
            <?php foreach ($daftarSales as $s): ?>
              <option value="<?= (int) ($s['id_pengguna'] ?? 0) ?>">
                <?= htmlspecialchars((string) ($s['nama_lengkap'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-3">
          <label for="periode_simpan" class="form-label">Periode</label>
          <input type="month" id="periode_simpan" name="periode" class="form-control"
                 value="<?= htmlspecialchars($periode, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <div class="col-12 col-md-3">
          <label for="target_input" class="form-label">Target Pelanggan</label>
          <input type="number" id="target_input" name="target" min="0" class="form-control"
                 placeholder="Jumlah pelanggan" required>
        </div>
        <div class="col-12 col-md-2">
          <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-semibold">
            <i class="bi bi-check2 me-1"></i> Simpan
          </button>
        </div>
      </form>
    </div>
  </main>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>