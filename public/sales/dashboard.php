<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('sales');
require_once __DIR__ . '/../../app/sales/ringkasan_sales.php';

$namaUser   = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Sales'), ENT_QUOTES, 'UTF-8');
$targetVal  = (int) ($targetBulanIni ?? 0);
$capaianVal = (int) ($capaianBulanIni ?? 0);
$persenRaw  = (int) ($persentaseCapaian ?? ($targetVal > 0 ? round(($capaianVal / $targetVal) * 100) : 0));
$persenBar  = max(0, min(100, $persenRaw));
$sisaTarget = max(0, $targetVal - $capaianVal);
$csrfVal    = function_exists('csrf_token') ? (string) csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard Sales - InsanNet</title>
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

    .sidebar .side-link {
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

    .sidebar .side-link i {
      font-size: 1rem;
      opacity: 0.88;
      flex-shrink: 0;
    }

    .sidebar .side-link:hover {
      background: rgba(255, 255, 255, 0.08);
      color: #ffffff;
      transform: translateX(2px);
    }

    .sidebar .side-link.active {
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

    .stat-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 20px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      height: 100%;
    }

    .stat-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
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

    .icon-slate { background: #e2e8f0; color: #1e293b; }
    .icon-green { background: #dcfce7; color: #15803d; }
    .icon-blue  { background: #dbeafe; color: #1d4ed8; }

    .stat-value {
      font-size: 1.85rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      line-height: 1.2;
    }

    .v-slate { color: #0f172a; }
    .v-green { color: #15803d; }
    .v-blue  { color: #1d4ed8; }

    .panel-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 22px 24px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      margin-top: 22px;
    }

    .panel-title {
      font-size: 1.04rem;
      font-weight: 700;
      color: var(--text-main);
      margin: 0 0 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      flex-wrap: wrap;
    }

    .progress {
      height: 11px;
      border-radius: 999px;
      background: #e2e8f0;
      overflow: hidden;
    }

    .progress-bar {
      background: linear-gradient(90deg, #2563eb 0%, #16a34a 100%);
      border-radius: 999px;
      transition: width 0.3s ease;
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

  <nav class="sidebar" aria-label="Navigasi Sales">
    <div class="brand">
      <span class="brand-icon"><i class="bi bi-hdd-network-fill"></i></span>
      <span>InsanNet</span>
    </div>

    <div class="user-pill">
      <span class="role-label">Sales</span>
      <span class="role-name"><?= $namaUser ?></span>
    </div>

    <div class="nav-group-label">Menu Sales</div>
    <a href="dashboard.php" class="side-link active"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="registrasi.php" class="side-link"><i class="bi bi-person-plus-fill"></i><span>Registrasi</span></a>
    <a href="pelanggan.php" class="side-link"><i class="bi bi-people-fill"></i><span>Pelanggan Saya</span></a>
    <a href="tagihan.php" class="side-link"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>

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
        <h1>Dashboard Sales</h1>
        <p class="subtitle">Pantau target pendaftaran bulan ini, capaian pelanggan, dan progres performa Anda.</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <a href="tagihan.php" class="btn btn-outline-secondary btn-sm px-3 py-2 rounded-3 fw-semibold">
          <i class="bi bi-receipt me-1"></i> Tagihan
        </a>
        <a href="registrasi.php" class="btn btn-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
          <i class="bi bi-person-plus me-1"></i> Registrasi Pelanggan
        </a>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-12 col-md-4">
        <div class="stat-card">
          <div class="stat-top">
            <span class="stat-label">Target bulan ini</span>
            <span class="stat-icon icon-slate"><i class="bi bi-bullseye"></i></span>
          </div>
          <div class="stat-value v-slate"><?= $targetVal ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="stat-card">
          <div class="stat-top">
            <span class="stat-label">Capaian bulan ini</span>
            <span class="stat-icon icon-green"><i class="bi bi-person-check-fill"></i></span>
          </div>
          <div class="stat-value v-green"><?= $capaianVal ?></div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="stat-card">
          <div class="stat-top">
            <span class="stat-label">Persentase</span>
            <span class="stat-icon icon-blue"><i class="bi bi-graph-up-arrow"></i></span>
          </div>
          <div class="stat-value v-blue"><?= $persenRaw ?>%</div>
        </div>
      </div>
    </div>

    <div class="panel-card">
      <div class="panel-title">
        <span><i class="bi bi-speedometer2 text-primary me-1"></i> Capaian terhadap target bulan ini</span>
        <span class="badge text-bg-light border text-dark">
          <?= $targetVal > 0 ? ($sisaTarget > 0 ? "Kurang {$sisaTarget} pelanggan" : "Target tercapai") : "Target belum diatur" ?>
        </span>
      </div>
      <div class="progress">
        <div class="progress-bar" role="progressbar" style="width: <?= $persenBar ?>%"
             aria-valuenow="<?= $persenBar ?>" aria-valuemin="0" aria-valuemax="100"></div>
      </div>
      <div class="d-flex justify-content-between small text-muted mt-2">
        <span>Tercapai: <strong><?= $capaianVal ?></strong> pelanggan</span>
        <span>Target: <strong><?= $targetVal ?></strong> pelanggan</span>
      </div>
    </div>
  </main>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>