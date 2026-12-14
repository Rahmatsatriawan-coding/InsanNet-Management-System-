<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/config/database.php';

$namaUser    = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$idPenjadwal = (int) ($_SESSION['user']['id_pengguna'] ?? 0);
$statusParam = strtolower(trim((string) ($_GET['status'] ?? '')));

$pesanStatus = [
    'success' => ['type' => 'success', 'text' => 'Tiket pekerjaan berhasil dibuat dan dijadwalkan.'],
    'invalid' => ['type' => 'danger',  'text' => 'Data tiket tidak valid. Pastikan jenis tiket, pelanggan, teknisi, dan jadwal terisi.'],
    'error'   => ['type' => 'danger',  'text' => 'Terjadi kesalahan saat menyimpan tiket pekerjaan.'],
];

function get_table_cols(mysqli $koneksi, string $table): array
{
    $cols = [];
    $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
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

function pick_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $k = strtolower($cand);
        if (isset($cols[$k])) {
            return $cols[$k];
        }
    }
    return null;
}

function redirect_penjadwalan(string $code): never
{
    $target = 'penjadwalan.php';
    if ($code !== '') {
        $target .= '?status=' . rawurlencode($code);
    }
    header('Location: ' . $target);
    exit;
}

$pCols  = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'pelanggan') : [];
$pgCols = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'pengguna') : [];
$uCols  = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'users') : [];
$tCols  = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'tiket') : [];

$tekTable = !empty($pgCols) ? 'pengguna' : (!empty($uCols) ? 'users' : '');
$tekCols  = $tekTable === 'pengguna' ? $pgCols : ($tekTable === 'users' ? $uCols : []);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('csrf_token')) {
        $postedToken = (string) ($_POST['csrf_token'] ?? '');
        $validToken  = (string) csrf_token();
        if ($postedToken === '' || !hash_equals($validToken, $postedToken)) {
            redirect_penjadwalan('invalid');
        }
    }

    $jenisTiket = strtolower(trim((string) ($_POST['jenis_tiket'] ?? 'instalasi')));
    $idPel      = (int) ($_POST['id_pelanggan'] ?? 0);
    $idTeknisi  = (int) ($_POST['id_teknisi'] ?? 0);
    $jadwalRaw  = trim((string) ($_POST['jadwal'] ?? ''));
    $keluhan    = trim((string) ($_POST['keluhan'] ?? ''));
    $catatan    = trim((string) ($_POST['catatan_admin'] ?? ''));

    if (!in_array($jenisTiket, ['survei', 'instalasi', 'perbaikan', 'gangguan'], true) || $idPel <= 0 || $idTeknisi <= 0 || $jadwalRaw === '') {
        redirect_penjadwalan('invalid');
    }

    $jadwalDb = str_replace('T', ' ', $jadwalRaw);
    if (strlen($jadwalDb) === 16) {
        $jadwalDb .= ':00';
    }

    if (isset($koneksi) && $koneksi instanceof mysqli && !empty($tCols)) {
        $tPlg       = pick_col($tCols, ['id_pelanggan', 'pelanggan_id']);
        $tTek       = pick_col($tCols, ['id_petugas', 'id_teknisi', 'teknisi_id']);
        $tPenjadwal = pick_col($tCols, ['id_penjadwal', 'id_admin', 'dibuat_oleh']);
        $tJenis     = pick_col($tCols, ['jenis_tiket', 'jenis', 'kategori']);
        $tJadwal    = pick_col($tCols, ['jadwal', 'tanggal_jadwal', 'tgl_jadwal']);
        $tKeluhan   = pick_col($tCols, ['keluhan', 'deskripsi', 'keterangan']);
        $tCatatan   = pick_col($tCols, ['catatan_admin', 'catatan']);
        $tStatus    = pick_col($tCols, ['status_tiket', 'status']);

        $fields = [];
        $types  = '';
        $vals   = [];

        if ($tPlg) {
            $fields[] = "`{$tPlg}`";
            $types   .= 'i';
            $vals[]   = $idPel;
        }
        if ($tTek) {
            $fields[] = "`{$tTek}`";
            $types   .= 'i';
            $vals[]   = $idTeknisi;
        }
        if ($tPenjadwal && $idPenjadwal > 0) {
            $fields[] = "`{$tPenjadwal}`";
            $types   .= 'i';
            $vals[]   = $idPenjadwal;
        }
        if ($tJenis) {
            $fields[] = "`{$tJenis}`";
            $types   .= 's';
            $vals[]   = $jenisTiket;
        }
        if ($tJadwal) {
            $fields[] = "`{$tJadwal}`";
            $types   .= 's';
            $vals[]   = $jadwalDb;
        }
        if ($tKeluhan) {
            $fields[] = "`{$tKeluhan}`";
            $types   .= 's';
            $vals[]   = $keluhan;
        }
        if ($tCatatan) {
            $fields[] = "`{$tCatatan}`";
            $types   .= 's';
            $vals[]   = $catatan;
        }
        if ($tStatus) {
            $fields[] = "`{$tStatus}`";
            $types   .= 's';
            $vals[]   = 'terjadwal';
        }

        if (!empty($fields)) {
            try {
                $placeholders = implode(', ', array_fill(0, count($fields), '?'));
                $stmt = $koneksi->prepare("INSERT INTO `tiket` (" . implode(', ', $fields) . ") VALUES ({$placeholders})");
                if ($stmt) {
                    $stmt->bind_param($types, ...$vals);
                    $stmt->execute();
                    $stmt->close();
                    redirect_penjadwalan('success');
                }
            } catch (Throwable $e) {
                error_log('Gagal simpan tiket: ' . $e->getMessage());
                redirect_penjadwalan('error');
            }
        }
    }
    redirect_penjadwalan('error');
}

$pelangganList = [];
$teknisiList   = [];
$tiketTerbaru  = [];

if (isset($koneksi) && $koneksi instanceof mysqli) {
    if (!empty($pCols)) {
        $pId   = pick_col($pCols, ['id_pelanggan', 'id']) ?? 'id_pelanggan';
        $pNama = pick_col($pCols, ['nama_lengkap', 'nama_pelanggan', 'nama']) ?? $pId;
        try {
            $res = $koneksi->query("SELECT `{$pId}` AS id_val, `{$pNama}` AS nama_val FROM `pelanggan` ORDER BY `{$pNama}` ASC");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $pelangganList[] = $r;
                }
            }
        } catch (Throwable $e) {
        }
    }

    if ($tekTable !== '' && !empty($tekCols)) {
        $tekId    = pick_col($tekCols, ['id_pengguna', 'id_user', 'id']) ?? 'id_pengguna';
        $tekNama  = pick_col($tekCols, ['nama_lengkap', 'nama', 'username']) ?? $tekId;
        $tekRole  = pick_col($tekCols, ['peran', 'role', 'level']);
        $tekAktif = pick_col($tekCols, ['status_aktif', 'aktif', 'is_active']);

        try {
            $sqlTek   = "SELECT `{$tekId}` AS id_val, `{$tekNama}` AS nama_val FROM `{$tekTable}`";
            $whereTek = [];
            if ($tekRole) {
                $whereTek[] = "LOWER(TRIM(`{$tekRole}`)) = 'teknisi'";
            }
            if ($tekAktif) {
                $whereTek[] = "`{$tekAktif}` = 1";
            }
            if (!empty($whereTek)) {
                $sqlTek .= " WHERE " . implode(' AND ', $whereTek);
            }
            $sqlTek .= " ORDER BY `{$tekNama}` ASC";

            $res = $koneksi->query($sqlTek);
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $teknisiList[] = $r;
                }
            }
        } catch (Throwable $e) {
        }
    }

    if (!empty($tCols)) {
        $tId     = pick_col($tCols, ['id_tiket', 'id']) ?? 'id_tiket';
        $tPlg    = pick_col($tCols, ['id_pelanggan', 'pelanggan_id']);
        $tTek    = pick_col($tCols, ['id_petugas', 'id_teknisi', 'teknisi_id']);
        $tJenis  = pick_col($tCols, ['jenis_tiket', 'jenis', 'kategori']);
        $tJadwal = pick_col($tCols, ['jadwal', 'tanggal_jadwal', 'tgl_jadwal', 'created_at']);
        $tStatus = pick_col($tCols, ['status_tiket', 'status']);

        $pId     = pick_col($pCols, ['id_pelanggan', 'id']);
        $pNama   = pick_col($pCols, ['nama_lengkap', 'nama_pelanggan', 'nama']);
        $tekId   = !empty($tekCols) ? pick_col($tekCols, ['id_pengguna', 'id_user', 'id']) : null;
        $tekNama = !empty($tekCols) ? pick_col($tekCols, ['nama_lengkap', 'nama', 'username']) : null;

        $sel = [
            "t.`{$tId}` AS id_tiket",
            $tJenis  ? "t.`{$tJenis}` AS jenis_tiket"   : "'instalasi' AS jenis_tiket",
            $tJadwal ? "t.`{$tJadwal}` AS jadwal"        : "'-' AS jadwal",
            $tStatus ? "t.`{$tStatus}` AS status_tiket" : "'terjadwal' AS status_tiket",
            ($tPlg && $pId && $pNama) ? "p.`{$pNama}` AS nama_pelanggan" : "'-' AS nama_pelanggan",
            ($tTek && $tekTable !== '' && $tekId && $tekNama) ? "u.`{$tekNama}` AS nama_teknisi" : "'-' AS nama_teknisi",
        ];

        $joinSql = "";
        if ($tPlg && $pId) {
            $joinSql .= " LEFT JOIN `pelanggan` p ON p.`{$pId}` = t.`{$tPlg}`";
        }
        if ($tTek && $tekTable !== '' && $tekId) {
            $joinSql .= " LEFT JOIN `{$tekTable}` u ON u.`{$tekId}` = t.`{$tTek}`";
        }

        try {
            $res = $koneksi->query("SELECT " . implode(', ', $sel) . " FROM `tiket` t {$joinSql} ORDER BY t.`{$tId}` DESC LIMIT 10");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $tiketTerbaru[] = $r;
                }
            }
        } catch (Throwable $e) {
        }
    }
}

$filePenggunaAda = file_exists(__DIR__ . '/pengguna.php');
$fileTargetAda   = file_exists(__DIR__ . '/target.php');
$csrfVal         = function_exists('csrf_token') ? (string) csrf_token() : '';
$defaultJadwal   = date('Y-m-d\TH:i');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penjadwalan Pekerjaan - InsanNet</title>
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

    .panel-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 22px 24px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
    }

    .panel-title {
      font-size: 1.05rem;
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
      font-size: 0.84rem;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }

    .form-control, .form-select {
      border-color: #cbd5e1;
      border-radius: 10px;
      padding: 9px 12px;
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
      padding: 11px 12px;
      white-space: nowrap;
    }

    .table tbody td {
      padding: 12px;
      border-color: #eef2f6;
      vertical-align: middle;
      font-size: 0.88rem;
    }

    .table tbody tr:hover {
      background: #f8fafc;
    }

    .empty-state {
      padding: 36px 14px !important;
      color: var(--text-sub);
      font-size: 0.9rem;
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
    <a href="penjadwalan.php" class="active"><i class="bi bi-calendar-check-fill"></i><span>Penjadwalan</span></a>
    <a href="tagihan.php"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>
    <a href="laporan.php"><i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span></a>
    <?php if ($fileTargetAda): ?>
      <a href="target.php"><i class="bi bi-bullseye"></i><span>Target Sales</span></a>
    <?php endif; ?>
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
        <h1>Penjadwalan Pekerjaan</h1>
        <p class="subtitle">Buat tiket instalasi atau perbaikan jaringan dan pantau antrean jadwal teknisi.</p>
      </div>
    </div>

    <?php if ($statusParam !== ''): ?>
      <?php $infoAlert = $pesanStatus[$statusParam] ?? ['type' => 'danger', 'text' => 'Proses gagal: ' . $statusParam]; ?>
      <div class="alert alert-<?= htmlspecialchars($infoAlert['type'], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show rounded-3 mb-4" role="alert">
        <?= htmlspecialchars($infoAlert['text'], ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <div class="row g-4 align-items-start">
      <div class="col-12 col-lg-5">
        <div class="panel-card">
          <h2 class="panel-title"><i class="bi bi-ticket-detailed-fill text-primary"></i> Buat Tiket</h2>

          <form method="POST" action="penjadwalan.php">
            <?php if (function_exists('csrf_token')): ?>
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>

            <div class="mb-3">
              <label for="jenis_tiket" class="form-label">Jenis tiket</label>
              <select id="jenis_tiket" name="jenis_tiket" class="form-select" required>
                <option value="instalasi" selected>Instalasi</option>
                <option value="perbaikan">Perbaikan</option>
                <option value="survei">Survei</option>
              </select>
            </div>

            <div class="mb-3">
              <label for="id_pelanggan" class="form-label">Pelanggan</label>
              <select id="id_pelanggan" name="id_pelanggan" class="form-select" required>
                <option value="">Pilih pelanggan</option>
                <?php foreach ($pelangganList as $plg): ?>
                  <option value="<?= (int) ($plg['id_val'] ?? 0) ?>">
                    <?= htmlspecialchars((string) ($plg['nama_val'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="mb-3">
              <label for="id_teknisi" class="form-label">Teknisi</label>
              <select id="id_teknisi" name="id_teknisi" class="form-select" required>
                <option value="">Pilih teknisi</option>
                <?php foreach ($teknisiList as $tek): ?>
                  <option value="<?= (int) ($tek['id_val'] ?? 0) ?>">
                    <?= htmlspecialchars((string) ($tek['nama_val'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="mb-3">
              <label for="jadwal" class="form-label">Tanggal &amp; jam</label>
              <input type="datetime-local" id="jadwal" name="jadwal" class="form-control" value="<?= htmlspecialchars($defaultJadwal, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>

            <div class="mb-3">
              <label for="keluhan" class="form-label">Keluhan (opsional)</label>
              <textarea id="keluhan" name="keluhan" rows="3" class="form-control" placeholder="Tuliskan detail pemasangan atau keluhan pelanggan..."></textarea>
            </div>

            <div class="mb-4">
              <label for="catatan_admin" class="form-label">Catatan admin</label>
              <textarea id="catatan_admin" name="catatan_admin" rows="2" class="form-control" placeholder="Catatan internal untuk teknisi (opsional)..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 fw-semibold">
              <i class="bi bi-calendar-plus me-1"></i> Simpan Jadwal Tiket
            </button>
          </form>
        </div>
      </div>

      <div class="col-12 col-lg-7">
        <div class="panel-card">
          <h2 class="panel-title"><i class="bi bi-list-check text-primary"></i> Tiket Terbaru</h2>

          <div class="table-responsive">
            <table class="table align-middle">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Pelanggan &amp; jenis</th>
                  <th>Teknisi</th>
                  <th>Jadwal</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($tiketTerbaru)): ?>
                  <tr>
                    <td colspan="5" class="text-center empty-state">Belum ada tiket.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($tiketTerbaru as $idx => $tk): ?>
                    <?php
                      $plgNama = htmlspecialchars((string) ($tk['nama_pelanggan'] ?? '-'), ENT_QUOTES, 'UTF-8');
                      $jns     = htmlspecialchars(ucfirst((string) ($tk['jenis_tiket'] ?? 'instalasi')), ENT_QUOTES, 'UTF-8');
                      $tekNama = htmlspecialchars((string) ($tk['nama_teknisi'] ?? '-'), ENT_QUOTES, 'UTF-8');
                      $jdw     = htmlspecialchars((string) ($tk['jadwal'] ?? '-'), ENT_QUOTES, 'UTF-8');
                      $stRaw   = strtolower(trim((string) ($tk['status_tiket'] ?? 'terjadwal')));
                      $stBadge = match ($stRaw) {
                          'completed', 'selesai', 'done' => 'success',
                          'process', 'proses', 'progress' => 'info',
                          'pending', 'batal', 'dibatalkan' => 'danger',
                          default => 'warning',
                      };
                    ?>
                    <tr>
                      <td><?= $idx + 1 ?></td>
                      <td>
                        <div class="fw-semibold"><?= $plgNama ?></div>
                        <span class="badge text-bg-light border text-dark"><?= $jns ?></span>
                      </td>
                      <td><?= $tekNama ?></td>
                      <td class="small text-secondary"><?= $jdw ?></td>
                      <td>
                        <span class="badge text-bg-<?= $stBadge ?>"><?= htmlspecialchars(ucfirst($stRaw), ENT_QUOTES, 'UTF-8') ?></span>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </main>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
```[cite: 4, 6]

Simpan langsung ke `public/admin/penjadwalan.php`, lalu uji kembali pembuatan tiket instalasi dan cek apakah tiket masuk ke tabel **Tiket Terbaru** maupun tabel `tiket` di database[cite: 3, 6].