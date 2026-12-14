<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/tagihan/query.php';

$e        = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$namaUser = (string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin');
$csrfVal  = function_exists('csrf_token') ? (string) csrf_token() : '';

$periodeAktif = trim((string) ($_GET['periode'] ?? date('Y-m')));
if (!validasi_periode_tagihan($periodeAktif)) {
    $periodeAktif = date('Y-m');
}

$rekap         = laporan_bulanan($koneksi, $periodeAktif);
$tagihanPeriode = tagihan_periode($koneksi, $periodeAktif);

$totalTagihan = (float) ($rekap['total_nominal_tagihan'] ?? 0);
$sudahDibayar = (float) ($rekap['total_pembayaran'] ?? 0);
$belumLunas   = max(0.0, $totalTagihan - $sudahDibayar);

$jmlTotal     = (int) ($rekap['total_tagihan'] ?? count($tagihanPeriode));
$jmlLunas     = (int) ($rekap['jumlah_lunas'] ?? 0);
$jmlBelumBayar = (int) ($rekap['jumlah_belum_bayar'] ?? 0);
$jmlMenunggak = (int) ($rekap['jumlah_menunggak'] ?? 0);

$daftarTunggakan = array_values(array_filter(
    $tagihanPeriode,
    static fn(array $row): bool => in_array(
        strtolower(trim((string) ($row['status_tagihan'] ?? ''))),
        ['belum_bayar', 'terlambat'],
        true
    )
));

$filePembayaranAda = file_exists(__DIR__ . '/pembayaran.php');
$filePenggunaAda   = file_exists(__DIR__ . '/pengguna.php');
$fileTargetAda     = file_exists(__DIR__ . '/target.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Laporan Keuangan - InsanNet</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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
      font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      -webkit-font-smoothing: antialiased;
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

    .panel-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 20px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      margin-bottom: 20px;
    }

    .kpi-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 16px;
      margin-bottom: 20px;
    }

    .kpi-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 20px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
    }

    .kpi-label {
      font-size: 0.82rem;
      font-weight: 600;
      color: var(--text-sub);
      margin-bottom: 6px;
    }

    .kpi-val {
      font-size: 1.55rem;
      font-weight: 800;
      letter-spacing: -0.02em;
    }

    .kpi-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.2rem;
      flex-shrink: 0;
    }

    .status-strip {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 14px;
      padding: 14px 18px;
      margin-bottom: 20px;
      font-size: 0.88rem;
      color: #334155;
      display: flex;
      align-items: center;
      gap: 10px;
      box-shadow: 0 6px 18px rgba(15, 23, 42, 0.03);
    }

    .form-control {
      border-color: #cbd5e1;
      border-radius: 10px;
      font-size: 0.9rem;
    }

    .table {
      margin-bottom: 0;
      --bs-table-bg: transparent;
    }

    .table thead th {
      font-size: 0.74rem;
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
      padding: 13px 14px;
      border-color: #eef2f6;
      vertical-align: middle;
      font-size: 0.88rem;
    }

    @media (max-width: 1024px) {
      .kpi-grid {
        grid-template-columns: 1fr;
      }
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
      <span class="role-name"><?= $e($namaUser) ?></span>
    </div>

    <div class="nav-group-label">Menu Utama</div>
    <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="persetujuan.php"><i class="bi bi-person-check-fill"></i><span>Persetujuan</span></a>
    <a href="penjadwalan.php"><i class="bi bi-calendar-check-fill"></i><span>Penjadwalan</span></a>
    <a href="tagihan.php?periode=<?= $e($periodeAktif) ?>"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>
    <?php if ($filePembayaranAda): ?>
      <a href="pembayaran.php?periode=<?= $e($periodeAktif) ?>"><i class="bi bi-wallet2"></i><span>Pembayaran</span></a>
    <?php endif; ?>
    <a href="laporan.php?periode=<?= $e($periodeAktif) ?>" class="active"><i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span></a>
    <?php if ($fileTargetAda): ?>
      <a href="target.php"><i class="bi bi-bullseye"></i><span>Target Sales</span></a>
    <?php endif; ?>
    <?php if ($filePenggunaAda): ?>
      <a href="pengguna.php"><i class="bi bi-people-fill"></i><span>Akun Pengguna</span></a>
    <?php endif; ?>

    <div class="logout-box">
      <form method="POST" action="../../app/auth/proses_logout.php">
        <input type="hidden" name="csrf_token" value="<?= $e($csrfVal) ?>">
        <button type="submit" class="btn btn-outline-light btn-sm w-100 py-2 rounded-3">
          <i class="bi bi-box-arrow-right me-1"></i> Keluar
        </button>
      </form>
    </div>
  </nav>

  <main class="content">
    <div class="topbar">
      <div>
        <h1>Laporan Keuangan</h1>
        <p class="subtitle">Ringkasan total tagihan, pembayaran masuk, dan rekap tunggakan per periode.</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <a href="tagihan.php?periode=<?= $e($periodeAktif) ?>" class="btn btn-outline-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
          <i class="bi bi-receipt me-1"></i> Kelola Tagihan
        </a>
        <?php if ($filePembayaranAda): ?>
          <a href="pembayaran.php?periode=<?= $e($periodeAktif) ?>" class="btn btn-outline-success btn-sm px-3 py-2 rounded-3 fw-semibold">
            <i class="bi bi-wallet2 me-1"></i> Data Pembayaran
          </a>
        <?php endif; ?>
      </div>
    </div>

    <div class="panel-card">
      <form method="GET" class="d-flex gap-2 align-items-end flex-wrap m-0">
        <div>
          <label for="periode" class="form-label small fw-bold text-secondary mb-1">Periode Laporan</label>
          <input type="month" id="periode" name="periode" class="form-control" style="height:42px;min-width:200px;"
                 value="<?= $e($periodeAktif) ?>" required>
        </div>
        <button type="submit" class="btn btn-primary px-3 rounded-3 fw-semibold" style="height:42px;">
          <i class="bi bi-search me-1"></i> Tampilkan
        </button>
      </form>
    </div>

    <div class="kpi-grid">
      <div class="kpi-card">
        <div>
          <div class="kpi-label">Total tagihan</div>
          <div class="kpi-val text-primary">Rp<?= number_format($totalTagihan, 0, ',', '.') ?></div>
        </div>
        <span class="kpi-icon bg-primary-subtle text-primary"><i class="bi bi-receipt"></i></span>
      </div>

      <div class="kpi-card">
        <div>
          <div class="kpi-label">Sudah dibayar</div>
          <div class="kpi-val text-success">Rp<?= number_format($sudahDibayar, 0, ',', '.') ?></div>
        </div>
        <span class="kpi-icon bg-success-subtle text-success"><i class="bi bi-check2"></i></span>
      </div>

      <div class="kpi-card">
        <div>
          <div class="kpi-label">Belum lunas</div>
          <div class="kpi-val text-danger">Rp<?= number_format($belumLunas, 0, ',', '.') ?></div>
        </div>
        <span class="kpi-icon bg-danger-subtle text-danger"><i class="bi bi-exclamation"></i></span>
      </div>
    </div>

    <div class="status-strip">
      <i class="bi bi-info-circle-fill text-primary"></i>
      <span>
        <strong><?= $jmlLunas ?></strong> lunas,
        <strong><?= $jmlBelumBayar ?></strong> belum bayar,
        <strong><?= $jmlMenunggak ?></strong> menunggak dari
        <strong><?= $jmlTotal ?></strong> tagihan.
      </span>
    </div>

    <div class="panel-card">
      <div class="fw-bold mb-3">
        <i class="bi bi-exclamation-triangle-fill text-danger me-1"></i> Rekap tunggakan
      </div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Pelanggan</th>
              <th>Invoice</th>
              <th>Jatuh tempo</th>
              <th>Jumlah</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarTunggakan)): ?>
              <tr>
                <td colspan="5" class="text-center text-secondary py-4">Tidak ada tunggakan pada periode ini.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($daftarTunggakan as $tg): ?>
                <tr>
                  <td class="fw-semibold"><?= $e($tg['nama_pelanggan'] ?? '-') ?></td>
                  <td class="text-secondary fw-medium"><?= $e($tg['no_invoice'] ?? '-') ?></td>
                  <td class="text-secondary"><?= $e(format_tanggal_tagihan_id((string) ($tg['jatuh_tempo'] ?? ''))) ?></td>
                  <td class="fw-bold">Rp<?= number_format((float) ($tg['jumlah_tagihan'] ?? 0), 0, ',', '.') ?></td>
                  <td>
                    <a href="invoice.php?id_tagihan=<?= (int) ($tg['id_tagihan'] ?? 0) ?>"
                       class="btn btn-outline-secondary btn-sm rounded-2">
                      <i class="bi bi-receipt me-1"></i> Invoice
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </main>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>