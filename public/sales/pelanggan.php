<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('sales');
require_once __DIR__ . '/../../app/pelanggan/query.php';

$namaUser = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Sales'), ENT_QUOTES, 'UTF-8');
$csrfVal  = function_exists('csrf_token') ? (string) csrf_token() : '';

function pick_row_val(array $row, array $keys, string $default = ''): string
{
    foreach ($keys as $k) {
        if (array_key_exists($k, $row) && $row[$k] !== null && (string) $row[$k] !== '') {
            return (string) $row[$k];
        }
    }
    return $default;
}

$rows = (isset($daftarPelanggan) && is_array($daftarPelanggan)) ? $daftarPelanggan : [];
$totalPelanggan = count($rows);
$totalAktif     = 0;
$totalPengajuan = 0;

foreach ($rows as $r) {
    $st = strtolower(trim(pick_row_val($r, ['status', 'status_pelanggan', 'status_pengajuan'], '')));
    if ($st === 'aktif') {
        $totalAktif++;
    } elseif ($st === 'pengajuan') {
        $totalPengajuan++;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pelanggan Saya - InsanNet</title>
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

    .summary-strip {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 18px;
    }

    .summary-pill {
      background: #ffffff;
      border: 1px solid var(--border-soft);
      border-radius: 12px;
      padding: 8px 14px;
      font-size: 0.84rem;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
    }

    .summary-pill span {
      color: var(--text-sub);
      margin-right: 4px;
    }

    .panel-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 20px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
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
      font-size: 0.89rem;
    }

    .table tbody tr:hover {
      background: #f8fafc;
    }

    .st-badge {
      display: inline-flex;
      align-items: center;
      padding: 5px 10px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 700;
    }

    .st-aktif     { background: #dcfce7; color: #15803d; }
    .st-pengajuan { background: #fef3c7; color: #b45309; }
    .st-ditolak   { background: #fee2e2; color: #b91c1c; }
    .st-default   { background: #f1f5f9; color: #475569; }

    .empty-state {
      padding: 38px 16px !important;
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
      <span class="role-label">Sales</span>
      <span class="role-name"><?= $namaUser ?></span>
    </div>

    <div class="nav-group-label">Menu Sales</div>
    <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="registrasi.php"><i class="bi bi-person-plus-fill"></i><span>Registrasi</span></a>
    <a href="pelanggan.php" class="active"><i class="bi bi-people-fill"></i><span>Pelanggan Saya</span></a>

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
        <h1>Pelanggan Saya</h1>
        <p class="subtitle">Daftar calon pelanggan dan pelanggan aktif yang telah Anda daftarkan.</p>
      </div>
      <a href="registrasi.php" class="btn btn-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
        <i class="bi bi-person-plus me-1"></i> Registrasi Baru
      </a>
    </div>

    <div class="summary-strip">
      <div class="summary-pill">
        <span>Total Terdaftar:</span>
        <strong><?= $totalPelanggan ?></strong>
      </div>
      <div class="summary-pill">
        <span>Menunggu Persetujuan:</span>
        <strong class="text-warning"><?= $totalPengajuan ?></strong>
      </div>
      <div class="summary-pill">
        <span>Aktif:</span>
        <strong class="text-success"><?= $totalAktif ?></strong>
      </div>
    </div>

    <div class="panel-card">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Nama</th>
              <th>No HP</th>
              <th>Paket</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($rows)): ?>
              <tr>
                <td colspan="4" class="text-center empty-state">Belum ada pelanggan.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($rows as $row): ?>
                <?php
                  $namaPel  = pick_row_val($row, ['nama', 'nama_lengkap', 'nama_pelanggan'], '-');
                  $hpPel    = pick_row_val($row, ['no_hp', 'no_hp_wa', 'telepon'], '-');
                  $paketPel = pick_row_val($row, ['nama_paket', 'paket'], '-');
                  $stRaw    = strtolower(trim(pick_row_val($row, ['status', 'status_pelanggan', 'status_pengajuan'], 'pengajuan')));
                  $stClass  = match ($stRaw) {
                      'aktif'     => 'st-aktif',
                      'pengajuan' => 'st-pengajuan',
                      'ditolak'   => 'st-ditolak',
                      default     => 'st-default',
                  };
                  $stLabel = $stRaw !== '' ? ucfirst($stRaw) : '-';
                ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars($namaPel, ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-secondary fw-medium"><?= htmlspecialchars($hpPel, ENT_QUOTES, 'UTF-8') ?></td>
                  <td><span class="badge text-bg-light border text-dark"><?= htmlspecialchars($paketPel, ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td><span class="st-badge <?= htmlspecialchars($stClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($stLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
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