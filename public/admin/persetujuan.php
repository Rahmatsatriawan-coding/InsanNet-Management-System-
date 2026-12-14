<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/config/database.php';

$namaUser    = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$statusParam = strtolower(trim((string) ($_GET['status'] ?? '')));

$pesanStatus = [
    'success'           => ['type' => 'success', 'text' => 'Status pengajuan pelanggan berhasil diperbarui.'],
    'sukses'            => ['type' => 'success', 'text' => 'Status pengajuan pelanggan berhasil diperbarui.'],
    'invalid'           => ['type' => 'danger',  'text' => 'Data atau aksi persetujuan tidak valid.'],
    'not_found'         => ['type' => 'danger',  'text' => 'Data pelanggan tidak ditemukan.'],
    'already_processed' => ['type' => 'warning', 'text' => 'Pengajuan pelanggan ini sudah diproses sebelumnya.'],
    'invalid_odp'       => ['type' => 'danger',  'text' => 'ODP pelanggan tidak valid atau tidak aktif.'],
    'odp_full'          => ['type' => 'warning', 'text' => 'Kapasitas port ODP sudah penuh.'],
    'error'             => ['type' => 'danger',  'text' => 'Terjadi kesalahan saat memproses persetujuan.'],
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

function redirect_persetujuan(string $statusCode): never
{
    $target = 'persetujuan.php';
    if ($statusCode !== '') {
        $target .= '?status=' . rawurlencode($statusCode);
    }
    header('Location: ' . $target);
    exit;
}

function resolve_foto_url(string $fotoRaw): string
{
    $foto = trim($fotoRaw);
    if ($foto === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $foto)) {
        return $foto;
    }
    $cleanRel = ltrim(str_replace(['\\', '/'], '/', $foto), '/');
    $cleanRel = preg_replace('#^(?:\.\./)+#', '', $cleanRel);
    $cleanRel = preg_replace('#^public/#i', '', $cleanRel);

    $candidates = [];
    if (str_starts_with(strtolower($cleanRel), 'uploads/')) {
        $candidates[] = ['fs' => __DIR__ . '/../' . $cleanRel, 'web' => '../' . $cleanRel];
        $candidates[] = ['fs' => __DIR__ . '/../../' . $cleanRel, 'web' => '../../' . $cleanRel];
    } else {
        $base = basename($cleanRel);
        $candidates[] = ['fs' => __DIR__ . '/../uploads/' . $base, 'web' => '../uploads/' . rawurlencode($base)];
        $candidates[] = ['fs' => __DIR__ . '/../../uploads/' . $base, 'web' => '../../uploads/' . rawurlencode($base)];
    }

    foreach ($candidates as $cand) {
        if (is_file($cand['fs'])) {
            return $cand['web'];
        }
    }

    return !empty($candidates) ? $candidates[0]['web'] : '';
}

$pCols  = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'pelanggan') : [];
$pkCols = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'paket') : [];
$oCols  = (isset($koneksi) && $koneksi instanceof mysqli) ? get_table_cols($koneksi, 'odp') : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    if (function_exists('csrf_token')) {
        $postedToken = (string) ($_POST['csrf_token'] ?? '');
        $validToken  = (string) csrf_token();
        if ($postedToken === '' || !hash_equals($validToken, $postedToken)) {
            redirect_persetujuan('invalid');
        }
    }

    $idPelanggan = (int) ($_POST['id_pelanggan'] ?? 0);
    $aksi        = strtolower(trim((string) ($_POST['aksi'] ?? '')));
    $catatan     = trim((string) ($_POST['catatan'] ?? ''));
    if (mb_strlen($catatan) > 500) {
        $catatan = mb_substr($catatan, 0, 500);
    }

    if ($idPelanggan <= 0 || !in_array($aksi, ['setujui', 'tolak'], true) || !($koneksi instanceof mysqli) || empty($pCols)) {
        redirect_persetujuan('invalid');
    }

    $colId      = pick_col($pCols, ['id_pelanggan', 'id']);
    $colStatus  = pick_col($pCols, ['status_pelanggan', 'status', 'status_pengajuan']);
    $colFkOdp   = pick_col($pCols, ['id_odp', 'odp_id']);
    $colCatatan = pick_col($pCols, ['catatan_admin', 'catatan_persetujuan', 'catatan', 'keterangan']);

    if ($colId === null || $colStatus === null) {
        redirect_persetujuan('error');
    }

    try {
        $koneksi->begin_transaction();

        $selectFields = ["`{$colId}`", "`{$colStatus}`"];
        if ($colFkOdp !== null) {
            $selectFields[] = "`{$colFkOdp}`";
        }

        $stmt = $koneksi->prepare("SELECT " . implode(', ', $selectFields) . " FROM `pelanggan` WHERE `{$colId}` = ? FOR UPDATE");
        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan query pelanggan.');
        }
        $stmt->bind_param('i', $idPelanggan);
        $stmt->execute();
        $resPlg = $stmt->get_result();
        $plgRow = $resPlg ? $resPlg->fetch_assoc() : null;
        $stmt->close();

        if (!$plgRow) {
            $koneksi->rollback();
            redirect_persetujuan('not_found');
        }

        $statusSekarang = strtolower(trim((string) ($plgRow[$colStatus] ?? '')));
        if ($statusSekarang !== 'pengajuan') {
            $koneksi->rollback();
            redirect_persetujuan('already_processed');
        }

        $statusBaru = ($aksi === 'setujui') ? 'aktif' : 'ditolak';

        if ($aksi === 'setujui' && $colFkOdp !== null && !empty($oCols)) {
            $idOdp = (int) ($plgRow[$colFkOdp] ?? 0);
            $oId   = pick_col($oCols, ['id_odp', 'id']);
            $oCap  = pick_col($oCols, ['kapasitas', 'total_port', 'max_port', 'jumlah_port']);
            $oUsed = pick_col($oCols, ['terpakai', 'port_terpakai', 'used_port']);
            $oStat = pick_col($oCols, ['status_odp', 'status']);

            if ($idOdp > 0 && $oId !== null) {
                $oSelect = ["`{$oId}`"];
                if ($oCap !== null)  { $oSelect[] = "`{$oCap}`"; }
                if ($oUsed !== null) { $oSelect[] = "`{$oUsed}`"; }
                if ($oStat !== null) { $oSelect[] = "`{$oStat}`"; }

                $stmtOdp = $koneksi->prepare("SELECT " . implode(', ', $oSelect) . " FROM `odp` WHERE `{$oId}` = ? FOR UPDATE");
                if (!$stmtOdp) {
                    throw new RuntimeException('Gagal menyiapkan query ODP.');
                }
                $stmtOdp->bind_param('i', $idOdp);
                $stmtOdp->execute();
                $resOdp = $stmtOdp->get_result();
                $odpRow = $resOdp ? $resOdp->fetch_assoc() : null;
                $stmtOdp->close();

                if (!$odpRow) {
                    $koneksi->rollback();
                    redirect_persetujuan('invalid_odp');
                }

                if ($oStat !== null) {
                    $stOdp = strtolower(trim((string) ($odpRow[$oStat] ?? 'aktif')));
                    if (in_array($stOdp, ['nonaktif', 'inactive', 'penuh', 'full', 'rusak'], true)) {
                        $koneksi->rollback();
                        redirect_persetujuan('invalid_odp');
                    }
                }

                if ($oCap !== null && $oUsed !== null) {
                    $kapasitas = (int) ($odpRow[$oCap] ?? 0);
                    $terpakai  = (int) ($odpRow[$oUsed] ?? 0);
                    if ($kapasitas > 0 && $terpakai >= $kapasitas) {
                        $koneksi->rollback();
                        redirect_persetujuan('odp_full');
                    }
                    $newUsed = $terpakai + 1;
                    $stmtUpdOdp = $koneksi->prepare("UPDATE `odp` SET `{$oUsed}` = ? WHERE `{$oId}` = ?");
                    if (!$stmtUpdOdp) {
                        throw new RuntimeException('Gagal memperbarui port ODP.');
                    }
                    $stmtUpdOdp->bind_param('ii', $newUsed, $idOdp);
                    $stmtUpdOdp->execute();
                    $stmtUpdOdp->close();
                }
            }
        }

        $setClauses = ["`{$colStatus}` = ?"];
        $types      = 's';
        $params     = [$statusBaru];

        if ($colCatatan !== null) {
            $setClauses[] = "`{$colCatatan}` = ?";
            $types .= 's';
            $params[] = $catatan;
        }

        $types .= 'i';
        $params[] = $idPelanggan;

        $sqlUpd = "UPDATE `pelanggan` SET " . implode(', ', $setClauses) . " WHERE `{$colId}` = ?";
        $stmtUpd = $koneksi->prepare($sqlUpd);
        if (!$stmtUpd) {
            throw new RuntimeException('Gagal menyiapkan update pelanggan.');
        }
        $stmtUpd->bind_param($types, ...$params);
        $stmtUpd->execute();
        $stmtUpd->close();

        $koneksi->commit();
        redirect_persetujuan('success');
    } catch (Throwable $e) {
        try {
            $koneksi->rollback();
        } catch (Throwable $ignore) {
        }
        redirect_persetujuan('error');
    }
}

$daftarPengajuan = [];
$queryError = false;

if (isset($koneksi) && $koneksi instanceof mysqli) {
    if (!empty($pCols)) {
        $colId      = pick_col($pCols, ['id_pelanggan', 'id']) ?? 'id_pelanggan';
        $colNama    = pick_col($pCols, ['nama_lengkap', 'nama_pelanggan', 'nama']);
        $colHp      = pick_col($pCols, ['no_hp_wa', 'no_hp', 'telepon', 'no_wa']);
        $colAlamat  = pick_col($pCols, ['alamat', 'sharelock', 'lokasi']);
        $colFoto    = pick_col($pCols, ['foto_rumah', 'foto', 'gambar_rumah']);
        $colStatus  = pick_col($pCols, ['status_pelanggan', 'status', 'status_pengajuan']);
        $colTgl     = pick_col($pCols, ['tanggal_daftar', 'created_at', 'tgl_daftar']);
        $colFkPaket = pick_col($pCols, ['id_paket', 'paket_id']);
        $colFkOdp   = pick_col($pCols, ['id_odp', 'odp_id']);

        $selects = [
            "p.`{$colId}` AS `id_pelanggan`",
            $colNama   ? "p.`{$colNama}` AS `nama_lengkap`"      : "'-' AS `nama_lengkap`",
            $colHp     ? "p.`{$colHp}` AS `no_hp_wa`"            : "'-' AS `no_hp_wa`",
            $colAlamat ? "p.`{$colAlamat}` AS `alamat`"           : "'-' AS `alamat`",
            $colFoto   ? "p.`{$colFoto}` AS `foto_rumah`"         : "'' AS `foto_rumah`",
            $colStatus ? "p.`{$colStatus}` AS `status_pelanggan`" : "'pengajuan' AS `status_pelanggan`",
            $colTgl    ? "p.`{$colTgl}` AS `tanggal_daftar`"     : "'-' AS `tanggal_daftar`",
        ];

        $joins = [];

        $pkPaketId   = pick_col($pkCols, ['id_paket', 'id']);
        $pkPaketNama = pick_col($pkCols, ['nama_paket', 'nama']);
        if ($colFkPaket && $pkPaketId) {
            $selects[] = $pkPaketNama ? "pk.`{$pkPaketNama}` AS `nama_paket`" : "'-' AS `nama_paket`";
            $joins[]   = "LEFT JOIN `paket` pk ON pk.`{$pkPaketId}` = p.`{$colFkPaket}`";
        } else {
            $selects[] = "'-' AS `nama_paket`";
        }

        $oId   = pick_col($oCols, ['id_odp', 'id']);
        $oKode = pick_col($oCols, ['kode_odp', 'nama_odp', 'kode', 'nama']);
        if ($colFkOdp && $oId) {
            $selects[] = $oKode ? "o.`{$oKode}` AS `kode_odp`" : "'-' AS `kode_odp`";
            $joins[]   = "LEFT JOIN `odp` o ON o.`{$oId}` = p.`{$colFkOdp}`";
        } else {
            $selects[] = "'-' AS `kode_odp`";
        }

        $whereSql = $colStatus ? "WHERE LOWER(TRIM(p.`{$colStatus}`)) = 'pengajuan'" : "";

        $sql = "SELECT
                    " . implode(",
                    ", $selects) . "
                FROM `pelanggan` p
                " . (!empty($joins) ? implode("
                ", $joins) . "
                " : "") .
                ($whereSql !== '' ? $whereSql . "
                " : "") .
                "ORDER BY p.`{$colId}` DESC";

        try {
            $res = $koneksi->query($sql);
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $daftarPengajuan[] = $row;
                }
            } else {
                $queryError = true;
            }
        } catch (Throwable $e) {
            $queryError = true;
        }
    } else {
        $queryError = true;
    }
}

$filePenggunaAda = file_exists(__DIR__ . '/pengguna.php');
$fileTargetAda   = file_exists(__DIR__ . '/target.php');
$csrfVal         = function_exists('csrf_token') ? (string) csrf_token() : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Persetujuan Pengajuan - InsanNet</title>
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

    .count-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: #ffffff;
      border: 1px solid var(--border-soft);
      color: #1e293b;
      padding: 8px 14px;
      border-radius: 999px;
      font-size: 0.84rem;
      font-weight: 600;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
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
      font-size: 0.76rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #475569;
      background: #f8fafc;
      border-top: 1px solid var(--border-soft);
      border-bottom: 1px solid var(--border-soft);
      padding: 13px 14px;
      white-space: nowrap;
    }

    .table tbody td {
      padding: 15px 14px;
      border-color: #eef2f6;
      vertical-align: middle;
    }

    .table tbody tr:hover {
      background: #f8fafc;
    }

    .foto-thumb {
      width: 84px;
      height: 60px;
      object-fit: cover;
      border-radius: 9px;
      border: 1px solid var(--border-soft);
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
    }

    .empty-state {
      padding: 40px 16px !important;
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
    <a href="persetujuan.php" class="active"><i class="bi bi-person-check-fill"></i><span>Persetujuan</span></a>
    <a href="penjadwalan.php"><i class="bi bi-calendar-check-fill"></i><span>Penjadwalan</span></a>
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
        <h1>Persetujuan Pengajuan</h1>
        <p class="subtitle">Kelola verifikasi pendaftaran calon pelanggan, titik ODP, dan keputusan persetujuan.</p>
      </div>
      <div class="count-pill">
        <i class="bi bi-hourglass-split text-primary"></i>
        <span><?= count($daftarPengajuan) ?> Pengajuan Menunggu</span>
      </div>
    </div>

    <?php if ($statusParam !== ''): ?>
      <?php $infoAlert = $pesanStatus[$statusParam] ?? ['type' => 'danger', 'text' => 'Proses gagal: ' . $statusParam]; ?>
      <div class="alert alert-<?= htmlspecialchars($infoAlert['type'], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show rounded-3 mb-4" role="alert">
        <?= htmlspecialchars($infoAlert['text'], ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <div class="panel-card">
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Nama</th>
              <th>No HP</th>
              <th>Alamat</th>
              <th>Paket</th>
              <th>Foto &amp; ODP</th>
              <th style="min-width:240px;">Keputusan</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarPengajuan)): ?>
              <tr>
                <td colspan="6" class="text-center empty-state">
                  <?= $queryError
                    ? 'Terjadi kendala saat memuat data pengajuan. Periksa struktur tabel di database.'
                    : 'Tidak ada pengajuan.' ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($daftarPengajuan as $item): ?>
                <?php
                  $idPel   = (int) ($item['id_pelanggan'] ?? 0);
                  $namaPel = htmlspecialchars((string) ($item['nama_lengkap'] ?? '-'), ENT_QUOTES, 'UTF-8');
                  $noHpPel = htmlspecialchars((string) ($item['no_hp_wa'] ?? '-'), ENT_QUOTES, 'UTF-8');
                  $alamat  = (string) ($item['alamat'] ?? '-');
                  $paket   = htmlspecialchars((string) ($item['nama_paket'] ?? '-'), ENT_QUOTES, 'UTF-8');
                  $odp     = htmlspecialchars((string) ($item['kode_odp'] ?? '-'), ENT_QUOTES, 'UTF-8');
                  $tgl     = htmlspecialchars((string) ($item['tanggal_daftar'] ?? '-'), ENT_QUOTES, 'UTF-8');
                  $fotoUrl = resolve_foto_url((string) ($item['foto_rumah'] ?? ''));
                ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= $namaPel ?></div>
                    <div class="small text-muted">Daftar: <?= $tgl ?></div>
                  </td>
                  <td class="fw-medium"><?= $noHpPel ?></td>
                  <td class="small text-secondary"><?= nl2br(htmlspecialchars($alamat, ENT_QUOTES, 'UTF-8')) ?></td>
                  <td>
                    <span class="badge text-bg-light border text-dark fw-semibold"><?= $paket ?></span>
                  </td>
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <?php if ($fotoUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($fotoUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                          <img src="<?= htmlspecialchars($fotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Foto rumah <?= $namaPel ?>" class="foto-thumb">
                        </a>
                      <?php endif; ?>
                      <div class="small text-muted">ODP: <strong><?= $odp ?></strong></div>
                    </div>
                  </td>
                  <td>
                    <form method="POST" action="persetujuan.php">
                      <?php if (function_exists('csrf_token')): ?>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">
                      <?php endif; ?>
                      <input type="hidden" name="id_pelanggan" value="<?= $idPel ?>">
                      <input type="text" name="catatan" maxlength="500" class="form-control form-control-sm mb-2" placeholder="Catatan / alasan (opsional)">
                      <div class="d-flex gap-2">
                        <button type="submit" name="aksi" value="setujui" class="btn btn-success btn-sm rounded-2">
                          <i class="bi bi-check-lg"></i> Setujui
                        </button>
                        <button type="submit" name="aksi" value="tolak" class="btn btn-danger btn-sm rounded-2">
                          <i class="bi bi-x-lg"></i> Tolak
                        </button>
                      </div>
                    </form>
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