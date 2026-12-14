<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/tagihan/query.php';

$namaUser     = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$e            = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$periodeAktif = (string) ($_GET['periode'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $periodeAktif)) {
    $periodeAktif = date('Y-m');
}

$statusParam = strtolower(trim((string) ($_GET['status'] ?? $_GET['notif'] ?? '')));
$alertInfo   = match ($statusParam) {
    'success'             => ['type' => 'success', 'msg' => 'Proses tagihan berhasil disimpan ke database.'],
    'empty'               => ['type' => 'info', 'msg' => 'Tidak ada tagihan baru yang perlu dibuat untuk periode ini (sudah ada atau pelanggan belum aktif).'],
    'already_paid'        => ['type' => 'warning', 'msg' => 'Tagihan ini sudah lunas atau sudah memiliki pembayaran terkonfirmasi.'],
    'insufficient_amount' => ['type' => 'danger', 'msg' => 'Nominal pembayaran kurang dari jumlah tagihan.'],
    'not_found'           => ['type' => 'danger', 'msg' => 'Data tagihan tidak ditemukan.'],
    'invalid'             => ['type' => 'danger', 'msg' => 'Data input tidak valid. Periksa kembali periode, tanggal, atau nominal.'],
    'error'               => ['type' => 'danger', 'msg' => 'Terjadi kesalahan saat memproses data tagihan ke database.'],
    default               => null,
};

$label = [
    'lunas'       => 'Lunas',
    'belum_bayar' => 'Belum dibayar',
    'terlambat'   => 'Menunggak',
];

$totalTagihanPeriode = 0.0;
$totalLunasPeriode   = 0.0;
if (!empty($daftarTagihanPeriode) && is_array($daftarTagihanPeriode)) {
    foreach ($daftarTagihanPeriode as $rowTag) {
        $nom = (float) ($rowTag['jumlah_tagihan'] ?? 0);
        $totalTagihanPeriode += $nom;
        if (strtolower((string) ($rowTag['status_tagihan'] ?? '')) === 'lunas') {
            $totalLunasPeriode += $nom;
        }
    }
}

$filePembayaranAda = file_exists(__DIR__ . '/pembayaran.php');
$filePenggunaAda   = file_exists(__DIR__ . '/pengguna.php');
$fileTargetAda     = file_exists(__DIR__ . '/target.php');
$csrfVal           = function_exists('csrf_token') ? (string) csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tagihan - InsanNet</title>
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

    .filter-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 18px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      margin-bottom: 20px;
    }

    .summary-strip {
      display: flex;
      align-items: center;
      gap: 14px;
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
      padding: 20px 22px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
    }

    .form-label {
      font-size: 0.82rem;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }

    .form-control {
      border-color: #cbd5e1;
      border-radius: 10px;
      font-size: 0.9rem;
    }

    .form-control:focus {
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
      font-size: 0.89rem;
    }

    .table tbody tr:hover {
      background: #f8fafc;
    }

    .status-badge {
      display: inline-flex;
      align-items: center;
      padding: 5px 10px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 700;
    }

    .st-lunas {
      background: #dcfce7;
      color: #15803d;
    }

    .st-belum_bayar {
      background: #fef3c7;
      color: #b45309;
    }

    .st-terlambat {
      background: #fee2e2;
      color: #b91c1c;
    }

    .st-default {
      background: #f1f5f9;
      color: #475569;
    }

    .aksi-wrap {
      display: flex;
      align-items: center;
      gap: 8px;
      flex-wrap: wrap;
    }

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
      <span class="role-label">Administrator</span>
      <span class="role-name"><?= $namaUser ?></span>
    </div>

    <div class="nav-group-label">Menu Utama</div>
    <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="persetujuan.php"><i class="bi bi-person-check-fill"></i><span>Persetujuan</span></a>
    <a href="penjadwalan.php"><i class="bi bi-calendar-check-fill"></i><span>Penjadwalan</span></a>
    <a href="tagihan.php?periode=<?= $e($periodeAktif) ?>" class="active"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>
    <?php if ($filePembayaranAda): ?>
      <a href="pembayaran.php?periode=<?= $e($periodeAktif) ?>"><i class="bi bi-wallet2"></i><span>Pembayaran</span></a>
    <?php endif; ?>
    <a href="laporan.php?periode=<?= $e($periodeAktif) ?>"><i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span></a>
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
        <h1>Tagihan Pelanggan</h1>
        <p class="subtitle">Kelola tagihan bulanan, cetak invoice, dan konfirmasi pelunasan per periode.</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <form method="POST" action="../../app/tagihan/tandai_menunggak.php"
              onsubmit="return confirm('Tandai tagihan jatuh tempo yang lewat sebagai menunggak?')" class="m-0">
          <input type="hidden" name="csrf_token" value="<?= $e($csrfVal) ?>">
          <input type="hidden" name="periode" value="<?= $e($periodeAktif) ?>">
          <button type="submit" class="btn btn-outline-warning btn-sm px-3 py-2 rounded-3 fw-semibold text-dark">
            <i class="bi bi-exclamation-triangle me-1"></i> Tandai Menunggak
          </button>
        </form>
        <a href="laporan.php?periode=<?= $e($periodeAktif) ?>" class="btn btn-outline-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
          <i class="bi bi-file-earmark-bar-graph me-1"></i> Lihat Laporan Periode
        </a>
      </div>
    </div>

    <?php if ($alertInfo !== null): ?>
      <div class="alert alert-<?= $e($alertInfo['type']) ?> rounded-3 mb-3 small fw-semibold" role="alert">
        <?= $e($alertInfo['msg']) ?>
      </div>
    <?php endif; ?>

    <div class="filter-card">
      <div class="d-flex justify-content-between align-items-end gap-3 flex-wrap">
        <div class="d-flex gap-3 align-items-end flex-wrap">
          <form method="GET" class="d-flex gap-2 align-items-end flex-wrap m-0">
            <div>
              <label for="periode" class="form-label">Periode Tagihan</label>
              <input type="month" id="periode" name="periode" class="form-control" style="height:42px;min-width:190px;"
                     value="<?= $e($periodeAktif) ?>" required>
            </div>
            <button type="submit" class="btn btn-primary px-3 rounded-3 fw-semibold" style="height:42px;">
              <i class="bi bi-search me-1"></i> Tampilkan
            </button>
          </form>

          <form method="POST" action="../../app/tagihan/buat_bulanan.php" class="d-flex gap-2 align-items-end flex-wrap m-0"
                onsubmit="return confirm('Buat tagihan bulanan untuk periode <?= $e($periodeAktif) ?>?')">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfVal) ?>">
            <input type="hidden" name="periode" value="<?= $e($periodeAktif) ?>">
            <div>
              <label for="jatuh_tempo" class="form-label">Jatuh Tempo</label>
              <input type="date" id="jatuh_tempo" name="jatuh_tempo" class="form-control" style="height:42px;"
                     value="<?= $e($periodeAktif . '-20') ?>">
            </div>
            <button type="submit" class="btn btn-dark px-3 rounded-3 fw-semibold" style="height:42px;">
              <i class="bi bi-plus-circle me-1"></i> Buat Tagihan
            </button>
          </form>
        </div>

        <div class="summary-strip">
          <div class="summary-pill">
            <span>Total Tagihan:</span>
            <strong>Rp<?= number_format($totalTagihanPeriode, 0, ',', '.') ?></strong>
          </div>
          <div class="summary-pill">
            <span>Terkonfirmasi Lunas:</span>
            <strong class="text-success">Rp<?= number_format($totalLunasPeriode, 0, ',', '.') ?></strong>
          </div>
        </div>
      </div>
    </div>

    <div class="panel-card">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Nama</th>
              <th>Invoice</th>
              <th>Jumlah</th>
              <th>Jatuh tempo</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarTagihanPeriode)): ?>
              <tr>
                <td colspan="6" class="text-center empty-state">Belum ada tagihan pada periode ini.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($daftarTagihanPeriode as $t): ?>
                <?php
                  $stKey   = strtolower(trim((string) ($t['status_tagihan'] ?? '')));
                  $stClass = match ($stKey) {
                      'lunas'       => 'st-lunas',
                      'belum_bayar' => 'st-belum_bayar',
                      'terlambat'   => 'st-terlambat',
                      default       => 'st-default',
                  };
                  $stText = $label[$stKey] ?? ($t['status_tagihan'] ?? '-');
                ?>
                <tr>
                  <td class="fw-semibold"><?= $e($t['nama_pelanggan'] ?? '-') ?></td>
                  <td class="text-secondary fw-medium"><?= $e($t['no_invoice'] ?? '-') ?></td>
                  <td class="fw-bold">Rp<?= number_format((float) ($t['jumlah_tagihan'] ?? 0), 0, ',', '.') ?></td>
                  <td class="text-secondary"><?= $e(format_tanggal_tagihan_id((string) ($t['jatuh_tempo'] ?? ''))) ?></td>
                  <td><span class="status-badge <?= $e($stClass) ?>"><?= $e($stText) ?></span></td>
                  <td>
                    <div class="aksi-wrap">
                      <a class="btn btn-outline-secondary btn-sm rounded-2" href="invoice.php?id_tagihan=<?= (int) ($t['id_tagihan'] ?? 0) ?>">
                        <i class="bi bi-receipt me-1"></i> Invoice
                      </a>
                      <?php if ($stKey !== 'lunas'): ?>
                        <form method="POST" action="../../app/tagihan/konfirmasi_bayar.php"
                              onsubmit="return confirm('Tandai tagihan ini sebagai lunas?')" class="m-0">
                          <input type="hidden" name="csrf_token" value="<?= $e($csrfVal) ?>">
                          <input type="hidden" name="id_tagihan" value="<?= (int) ($t['id_tagihan'] ?? 0) ?>">
                          <input type="hidden" name="jumlah_bayar" value="<?= $e(number_format((float) ($t['jumlah_tagihan'] ?? 0), 2, '.', '')) ?>">
                          <button type="submit" class="btn btn-success btn-sm rounded-2">
                            <i class="bi bi-check2-circle me-1"></i> Tandai lunas
                          </button>
                        </form>
                      <?php endif; ?>
                    </div>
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