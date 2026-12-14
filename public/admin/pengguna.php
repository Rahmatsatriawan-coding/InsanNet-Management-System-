<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/config/database.php';

$namaUser    = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$statusParam = strtolower(trim((string) ($_GET['status'] ?? $_GET['error'] ?? '')));
$okParam     = trim((string) ($_GET['ok'] ?? ''));

$pesanStatus = [
    'success'   => ['type' => 'success', 'text' => 'Data akun pengguna berhasil diperbarui.'],
    '1'         => ['type' => 'success', 'text' => 'Data akun pengguna berhasil diperbarui.'],
    'invalid'   => ['type' => 'danger',  'text' => 'Input data pengguna tidak valid. Periksa kembali isian form.'],
    'not_found' => ['type' => 'warning', 'text' => 'Data pengguna tidak ditemukan.'],
    'error'     => ['type' => 'danger',  'text' => 'Terjadi kesalahan saat menyimpan data pengguna.'],
];

function get_pengguna_cols(mysqli $koneksi): array
{
    $cols = [];
    try {
        $res = $koneksi->query('SHOW COLUMNS FROM `pengguna`');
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

function pick_pg_col(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $k = strtolower($cand);
        if (isset($cols[$k])) {
            return $cols[$k];
        }
    }
    return null;
}

function redirect_pengguna(string $code): never
{
    $target = 'pengguna.php';
    if ($code !== '') {
        $target .= '?status=' . rawurlencode($code);
    }
    header('Location: ' . $target);
    exit;
}

$pCols         = (isset($koneksi) && $koneksi instanceof mysqli) ? get_pengguna_cols($koneksi) : [];
$currentUserId = (int) ($_SESSION['user']['id_pengguna'] ?? $_SESSION['user']['id'] ?? 0);

$colId       = pick_pg_col($pCols, ['id_pengguna', 'id']);
$colNama     = pick_pg_col($pCols, ['nama_lengkap', 'nama']);
$colUsername = pick_pg_col($pCols, ['username']);
$colPass     = pick_pg_col($pCols, ['password_hash', 'password']);
$colEmail    = pick_pg_col($pCols, ['email']);
$colHp       = pick_pg_col($pCols, ['no_hp', 'no_hp_wa', 'telepon']);
$colPeran    = pick_pg_col($pCols, ['peran', 'role']);
$colAktif    = pick_pg_col($pCols, ['status_aktif', 'aktif']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (function_exists('csrf_token')) {
        $postedToken = (string) ($_POST['csrf_token'] ?? '');
        $validToken  = (string) csrf_token();
        if ($postedToken === '' || !hash_equals($validToken, $postedToken)) {
            redirect_pengguna('invalid');
        }
    }

    if (!($koneksi instanceof mysqli) || $colId === null || $colNama === null || $colUsername === null || $colPeran === null) {
        redirect_pengguna('error');
    }

    $action = strtolower(trim((string) ($_POST['action'] ?? '')));

    if ($action === 'deactivate') {
        $targetId = (int) ($_POST['id_pengguna'] ?? $_POST['id'] ?? 0);
        if ($targetId <= 0 || ($currentUserId > 0 && $targetId === $currentUserId) || $colAktif === null) {
            redirect_pengguna('invalid');
        }
        try {
            $stmt = $koneksi->prepare("UPDATE `pengguna` SET `{$colAktif}` = 0 WHERE `{$colId}` = ?");
            if (!$stmt) {
                redirect_pengguna('error');
            }
            $stmt->bind_param('i', $targetId);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();
            if ($changed <= 0) {
                redirect_pengguna('not_found');
            }
            redirect_pengguna('success');
        } catch (Throwable $e) {
            redirect_pengguna('error');
        }
    }

    if (!in_array($action, ['create', 'update'], true)) {
        redirect_pengguna('invalid');
    }

    $nama        = trim((string) ($_POST['nama_lengkap'] ?? ''));
    $username    = trim((string) ($_POST['username'] ?? ''));
    $password    = (string) ($_POST['password'] ?? '');
    $email       = trim((string) ($_POST['email'] ?? ''));
    $noHp        = trim((string) ($_POST['no_hp'] ?? ''));
    $peran       = strtolower(trim((string) ($_POST['peran'] ?? '')));
    $statusAktif = (int) ($_POST['status_aktif'] ?? 1);
    $editId      = (int) ($_POST['id_pengguna'] ?? $_POST['id'] ?? 0);

    $valid = ($nama !== '' && mb_strlen($nama) <= 100)
        && ($username !== '' && mb_strlen($username) <= 50)
        && in_array($peran, ['admin', 'sales', 'teknisi'], true)
        && ($email === '' || (mb_strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false))
        && (mb_strlen($noHp) <= 20)
        && in_array($statusAktif, [0, 1], true);

    if ($action === 'create') {
        $valid = $valid && ($colPass !== null) && (strlen($password) >= 8);
    } else {
        $valid = $valid && ($editId > 0);
        $valid = $valid && ($password === '' || strlen($password) >= 8);
        $valid = $valid && !($currentUserId > 0 && $editId === $currentUserId && $statusAktif === 0);
    }

    if (!$valid) {
        redirect_pengguna('invalid');
    }

    try {
        if ($action === 'create') {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $fields = ["`{$colNama}`", "`{$colUsername}`", "`{$colPass}`", "`{$colPeran}`"];
            $types  = 'ssss';
            $params = [$nama, $username, $passwordHash, $peran];

            if ($colEmail !== null) { $fields[] = "`{$colEmail}`"; $types .= 's'; $params[] = $email; }
            if ($colHp !== null)    { $fields[] = "`{$colHp}`";    $types .= 's'; $params[] = $noHp; }
            if ($colAktif !== null) { $fields[] = "`{$colAktif}`"; $types .= 'i'; $params[] = $statusAktif; }

            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            $stmt = $koneksi->prepare("INSERT INTO `pengguna` (" . implode(', ', $fields) . ") VALUES ({$placeholders})");
            if (!$stmt) {
                redirect_pengguna('error');
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
            redirect_pengguna('success');
        } else {
            $sets   = ["`{$colNama}` = ?", "`{$colUsername}` = ?", "`{$colPeran}` = ?"];
            $types  = 'sss';
            $params = [$nama, $username, $peran];

            if ($password !== '' && $colPass !== null) {
                $sets[]   = "`{$colPass}` = ?";
                $types   .= 's';
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }
            if ($colEmail !== null) { $sets[] = "`{$colEmail}` = ?"; $types .= 's'; $params[] = $email; }
            if ($colHp !== null)    { $sets[] = "`{$colHp}` = ?";    $types .= 's'; $params[] = $noHp; }
            if ($colAktif !== null) { $sets[] = "`{$colAktif}` = ?"; $types .= 'i'; $params[] = $statusAktif; }

            $types   .= 'i';
            $params[] = $editId;

            $stmt = $koneksi->prepare("UPDATE `pengguna` SET " . implode(', ', $sets) . " WHERE `{$colId}` = ?");
            if (!$stmt) {
                redirect_pengguna('error');
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
            redirect_pengguna('success');
        }
    } catch (Throwable $e) {
        redirect_pengguna('error');
    }
}

$daftarPengguna = [];
if (isset($koneksi) && $koneksi instanceof mysqli && $colId !== null && $colNama !== null && $colUsername !== null) {
    $sel = [
        "`{$colId}` AS id_pengguna",
        "`{$colNama}` AS nama_lengkap",
        "`{$colUsername}` AS username",
        $colEmail ? "`{$colEmail}` AS email" : "'' AS email",
        $colHp    ? "`{$colHp}` AS no_hp"    : "'' AS no_hp",
        $colPeran ? "`{$colPeran}` AS peran" : "'sales' AS peran",
        $colAktif ? "`{$colAktif}` AS status_aktif" : "1 AS status_aktif",
    ];
    try {
        $res = $koneksi->query("SELECT " . implode(', ', $sel) . " FROM `pengguna` ORDER BY `{$colId}` DESC");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $daftarPengguna[] = $r;
            }
        }
    } catch (Throwable $e) {
    }
}

$activeAlertKey = $okParam === '1' ? '1' : $statusParam;
$fileTargetAda  = file_exists(__DIR__ . '/target.php');
$csrfVal        = function_exists('csrf_token') ? (string) csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Akun Pengguna - InsanNet</title>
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
      font-size: 0.89rem;
    }

    .table tbody tr:hover {
      background: #f8fafc;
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
    <a href="tagihan.php"><i class="bi bi-receipt-cutoff"></i><span>Tagihan</span></a>
    <a href="laporan.php"><i class="bi bi-file-earmark-bar-graph-fill"></i><span>Laporan</span></a>
    <?php if ($fileTargetAda): ?>
      <a href="target.php"><i class="bi bi-bullseye"></i><span>Target Sales</span></a>
    <?php endif; ?>
    <a href="pengguna.php" class="active"><i class="bi bi-people-fill"></i><span>Akun Pengguna</span></a>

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
        <h1>Akun Pengguna</h1>
        <p class="subtitle">Kelola akun administrator, sales, dan teknisi serta status keaktifan sistem.</p>
      </div>
    </div>

    <?php if ($activeAlertKey !== ''): ?>
      <?php $al = $pesanStatus[$activeAlertKey] ?? ['type' => 'danger', 'text' => 'Proses gagal: ' . $activeAlertKey]; ?>
      <div class="alert alert-<?= htmlspecialchars($al['type'], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show rounded-3 mb-4" role="alert">
        <?= htmlspecialchars($al['text'], ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <div class="panel-card">
      <h2 class="panel-title"><i class="bi bi-person-plus-fill text-primary"></i> Tambah / Edit Akun Pengguna</h2>
      <form method="POST" action="pengguna.php" class="row g-3" id="formPengguna">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" id="pgAction" value="create">
        <input type="hidden" name="id_pengguna" id="pgId" value="">

        <div class="col-12 col-md-4">
          <label for="pgNama" class="form-label">Nama Lengkap</label>
          <input type="text" id="pgNama" name="nama_lengkap" maxlength="100" class="form-control" required>
        </div>

        <div class="col-12 col-md-4">
          <label for="pgUsername" class="form-label">Username</label>
          <input type="text" id="pgUsername" name="username" maxlength="50" class="form-control" required>
        </div>

        <div class="col-12 col-md-4">
          <label for="pgPassword" class="form-label">Password <span id="pgPassHint" class="text-muted fw-normal">(min. 8 karakter)</span></label>
          <input type="password" id="pgPassword" name="password" minlength="8" class="form-control" required>
        </div>

        <div class="col-12 col-md-4">
          <label for="pgEmail" class="form-label">Email (opsional)</label>
          <input type="email" id="pgEmail" name="email" maxlength="100" class="form-control">
        </div>

        <div class="col-12 col-md-3">
          <label for="pgHp" class="form-label">No. HP</label>
          <input type="text" id="pgHp" name="no_hp" maxlength="20" class="form-control">
        </div>

        <div class="col-12 col-md-3">
          <label for="pgPeran" class="form-label">Peran</label>
          <select id="pgPeran" name="peran" class="form-select" required>
            <option value="sales">Sales</option>
            <option value="teknisi">Teknisi</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div class="col-12 col-md-2">
          <label for="pgStatus" class="form-label">Status</label>
          <select id="pgStatus" name="status_aktif" class="form-select" required>
            <option value="1">Aktif</option>
            <option value="0">Nonaktif</option>
          </select>
        </div>

        <div class="col-12 d-flex gap-2 justify-content-end pt-2">
          <button type="button" id="btnResetEdit" class="btn btn-outline-secondary rounded-3 d-none">Batal Edit</button>
          <button type="submit" id="btnSubmitPg" class="btn btn-primary px-4 rounded-3 fw-semibold">
            <i class="bi bi-check2-circle me-1"></i> Simpan Pengguna
          </button>
        </div>
      </form>
    </div>

    <div class="panel-card">
      <h2 class="panel-title"><i class="bi bi-people-fill text-primary"></i> Daftar Akun Pengguna</h2>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Nama</th>
              <th>Username</th>
              <th>Peran</th>
              <th>Kontak</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarPengguna)): ?>
              <tr>
                <td colspan="6" class="text-center text-muted py-4">Belum ada data pengguna.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($daftarPengguna as $pg): ?>
                <?php
                  $idPg   = (int) ($pg['id_pengguna'] ?? 0);
                  $nmPg   = (string) ($pg['nama_lengkap'] ?? '-');
                  $unPg   = (string) ($pg['username'] ?? '-');
                  $emPg   = (string) ($pg['email'] ?? '');
                  $hpPg   = (string) ($pg['no_hp'] ?? '');
                  $prPg   = strtolower((string) ($pg['peran'] ?? 'sales'));
                  $stPg   = (int) ($pg['status_aktif'] ?? 1);
                  $isSelf = ($currentUserId > 0 && $idPg === $currentUserId);
                ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars($nmPg, ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-secondary"><?= htmlspecialchars($unPg, ENT_QUOTES, 'UTF-8') ?></td>
                  <td><span class="badge text-bg-light border text-dark text-uppercase"><?= htmlspecialchars($prPg, ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td class="small text-secondary">
                    <?php if ($hpPg !== ''): ?><div><?= htmlspecialchars($hpPg, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                    <?php if ($emPg !== ''): ?><div><?= htmlspecialchars($emPg, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                    <?php if ($hpPg === '' && $emPg === ''): ?>-<?php endif; ?>
                  </td>
                  <td>
                    <?php if ($stPg === 1): ?>
                      <span class="badge text-bg-success">Aktif</span>
                    <?php else: ?>
                      <span class="badge text-bg-secondary">Nonaktif</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <div class="d-flex gap-2 flex-wrap">
                      <button type="button"
                              class="btn btn-outline-primary btn-sm rounded-2 btn-edit-pg"
                              data-id="<?= $idPg ?>"
                              data-nama="<?= htmlspecialchars($nmPg, ENT_QUOTES, 'UTF-8') ?>"
                              data-username="<?= htmlspecialchars($unPg, ENT_QUOTES, 'UTF-8') ?>"
                              data-email="<?= htmlspecialchars($emPg, ENT_QUOTES, 'UTF-8') ?>"
                              data-hp="<?= htmlspecialchars($hpPg, ENT_QUOTES, 'UTF-8') ?>"
                              data-peran="<?= htmlspecialchars($prPg, ENT_QUOTES, 'UTF-8') ?>"
                              data-status="<?= $stPg ?>">
                        <i class="bi bi-pencil"></i> Edit
                      </button>

                      <?php if ($stPg === 1 && !$isSelf): ?>
                        <form method="POST" action="pengguna.php" class="m-0" onsubmit="return confirm('Nonaktifkan akun pengguna ini?')">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="action" value="deactivate">
                          <input type="hidden" name="id_pengguna" value="<?= $idPg ?>">
                          <button type="submit" class="btn btn-outline-danger btn-sm rounded-2">
                            <i class="bi bi-person-x"></i> Nonaktifkan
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
<script>
(function() {
  const actionEl = document.getElementById('pgAction');
  const idEl = document.getElementById('pgId');
  const namaEl = document.getElementById('pgNama');
  const userEl = document.getElementById('pgUsername');
  const passEl = document.getElementById('pgPassword');
  const hintEl = document.getElementById('pgPassHint');
  const emailEl = document.getElementById('pgEmail');
  const hpEl = document.getElementById('pgHp');
  const peranEl = document.getElementById('pgPeran');
  const statusEl = document.getElementById('pgStatus');
  const btnReset = document.getElementById('btnResetEdit');
  const btnSubmit = document.getElementById('btnSubmitPg');

  function setCreateMode() {
    actionEl.value = 'create';
    idEl.value = '';
    namaEl.value = '';
    userEl.value = '';
    passEl.value = '';
    passEl.required = true;
    hintEl.textContent = '(min. 8 karakter)';
    emailEl.value = '';
    hpEl.value = '';
    peranEl.value = 'sales';
    statusEl.value = '1';
    btnReset.classList.add('d-none');
    btnSubmit.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Simpan Pengguna';
  }

  document.querySelectorAll('.btn-edit-pg').forEach(function(btn) {
    btn.addEventListener('click', function() {
      actionEl.value = 'update';
      idEl.value = btn.getAttribute('data-id') || '';
      namaEl.value = btn.getAttribute('data-nama') || '';
      userEl.value = btn.getAttribute('data-username') || '';
      passEl.value = '';
      passEl.required = false;
      hintEl.textContent = '(kosongkan jika tidak diubah)';
      emailEl.value = btn.getAttribute('data-email') || '';
      hpEl.value = btn.getAttribute('data-hp') || '';
      peranEl.value = btn.getAttribute('data-peran') || 'sales';
      statusEl.value = btn.getAttribute('data-status') || '1';
      btnReset.classList.remove('d-none');
      btnSubmit.innerHTML = '<i class="bi bi-save me-1"></i> Perbarui Pengguna';
      namaEl.focus();
    });
  });

  btnReset.addEventListener('click', setCreateMode);
})();
</script>
</body>
</html>