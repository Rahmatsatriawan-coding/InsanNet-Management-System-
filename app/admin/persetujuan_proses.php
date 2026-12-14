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
    $target = 'persetujuan_proses.php';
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
    $cleanRel = ltrim(str_replace(['\\', '\\'], '/', $foto), '/');
    $cleanRel = preg_replace('#^(?:\.\./)+#', '', $cleanRel);
    $cleanRel = preg_replace('#^public/#i', '', $cleanRel);

    $candidates = [];
    if (str_starts_with(strtolower($cleanRel), 'uploads/')) {
        $candidates[] = ['fs' => __DIR__ . '/../../public/' . $cleanRel, 'web' => '../../public/' . $cleanRel];
        $candidates[] = ['fs' => __DIR__ . '/../' . $cleanRel, 'web' => '../' . $cleanRel];
    } else {
        $base = basename($cleanRel);
        $candidates[] = ['fs' => __DIR__ . '/../../public/uploads/' . $base, 'web' => '../../public/uploads/' . rawurlencode($base)];
        $candidates[] = ['fs' => __DIR__ . '/../uploads/' . $base, 'web' => '../uploads/' . rawurlencode($base)];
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Persetujuan Pelanggan - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --insan-navy: #16213e;
      --insan-navy-2: #1f2f56;
      --insan-bg: #f1f5f9;
      --insan-card: #ffffff;
      --insan-border: #e2e8f0;
      --insan-text: #0f172a;
      --insan-muted: #64748b;
      --sidebar-w: 240px;
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      background: var(--insan-bg);
      color: var(--insan-text);
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    .app {
      display: flex;
      min-height: 100vh;
    }

    .sidebar {
      width: var(--sidebar-w);
      flex-shrink: 0;
      background: linear-gradient(180deg, var(--insan-navy) 0%, var(--insan-navy-2) 100%);
      color: #ffffff;
      padding: 20px 12px;
      position: sticky;
      top: 0;
      height: 100vh;
      overflow-y: auto;
    }

    .brand {
      font-size: 1.3rem;
      font-weight: 800;
      letter-spacing: 0.4px;
      padding: 4px 14px 2px;
      color: #ffffff;
    }

    .sidebar-sub {
      font-size: 0.82rem;
      color: rgba(255, 255, 255, 0.72);
      padding: 0 14px 16px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.12);
      margin-bottom: 12px;
    }

    .sidebar a {
      display: flex;
      align-items: center;
      gap: 10px;
      color: rgba(255, 255, 255, 0.82);
      text-decoration: none;
      padding: 10px 14px;
      border-radius: 10px;
      font-size: 0.92rem;
      font-weight: 500;
      margin-bottom: 4px;
      transition: background 0.15s ease, color 0.15s ease;
    }

    .sidebar a:hover {
      background: rgba(255, 255, 255, 0.1);
      color: #ffffff;
    }

    .sidebar a.active {
      background: rgba(255, 255, 255, 0.18);
      color: #ffffff;
      font-weight: 700;
    }

    .content {
      flex: 1;
      min-width: 0;
      padding: 26px 28px 40px;
    }

    .page-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 18px;
    }

    .page-head h1 {
      font-size: 1.55rem;
      font-weight: 700;
      margin: 0;
      color: var(--insan-text);
    }

    .card-box {
      background: var(--insan-card);
      border: 1px solid var(--insan-border);
      border-radius: 14px;
      padding: 18px;
      box-shadow: 0 6px 20px rgba(15, 23, 42, 0.04);
    }

    .table thead th {
      font-size: 0.8rem;
      text-transform: uppercase;
      letter-spacing: 0.03em;
      color: #475569;
      white-space: nowrap;
    }

    .foto-thumb {
      width: 84px;
      height: 64px;
      object-fit: cover;
      border-radius: 8px;
      border: 1px solid var(--insan-border);
    }

    @media (max-width: 860px) {
      .app {
        flex-direction: column;
      }

      .sidebar {
        position: static;
        width: 100%;
        height: auto;
      }

      .content {
        padding: 18px 14px 32px;
      }
    }
  </style>
</head>
<body>
<div class="app">

  <!-- SIDEBAR -->
  <nav class="sidebar d-flex flex-column">
    <div class="brand"><i class="bi bi-router-fill me-1"></i> InsanNet</div>
    <div class="sidebar-sub"><?= $namaUser ?></div>

    <a href="../../public/admin/dashboard.php"><i class="bi bi-speedometer2"></i><span>Dashboard</span></a>
    <a href="persetujuan_proses.php" class="active"><i class="bi bi-person-check"></i><span>Pelanggan</span></a>
    <a href="../../public/admin/penjadwalan.php"><i class="bi bi-calendar2-check"></i><span>Jadwal Pekerjaan</span></a>
    <a href="../../public/admin/tagihan.php"><i class="bi bi-receipt"></i><span>Tagihan</span></a>
    <a href="../../public/admin/laporan.php"><i class="bi bi-bar-chart-line"></i><span>Laporan</span></a>
    <a href="<?= $filePenggunaAda ? 'pengguna.php' : 'dashboard.php?menu=pengguna' ?>"><i class="bi bi-people"></i><span>Akun Pengguna</span></a>

    <form method="POST" action="../../app/auth/proses_logout.php" class="mt-auto pt-3">
      <?php if (function_exists('csrf_token')): ?>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <?php endif; ?>
      <button type="submit" class="btn btn-outline-light btn-sm w-100">
        <i class="bi bi-box-arrow-right me-1"></i> Keluar
      </button>
    </form>
  </nav>

  <!-- KONTEN -->
  <main class="content">
    <div class="page-head">
      <div>
        <h1>Persetujuan Pelanggan</h1>
        <div class="text-muted small">Verifikasi pengajuan pemasangan baru, titik ODP, dan foto rumah pelanggan.</div>
      </div>
      <a href="../../public/admin/dashboard.php" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
      </a>
    </div>

    <?php if ($statusParam !== ''): ?>
      <?php $infoAlert = $pesanStatus[$statusParam] ?? ['type' => 'danger', 'text' => 'Proses gagal: ' . $statusParam]; ?>
      <div class="alert alert-<?= htmlspecialchars($infoAlert['type'], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($infoAlert['text'], ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <div class="card-box">
      <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#</th>
              <th>Pelanggan</th>
              <th>Kontak &amp; Alamat</th>
              <th>Paket &amp; ODP</th>
              <th>Foto Rumah</th>
              <th style="min-width:230px;">Catatan &amp; Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarPengajuan)): ?>
              <tr>
                <td colspan="6" class="text-center text-muted py-4">
                  <?= $queryError
                    ? 'Terjadi kendala saat memuat data pengajuan pelanggan. Periksa struktur tabel di database.'
                    : 'Belum ada pengajuan pelanggan berstatus <code>pengajuan</code>.' ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($daftarPengajuan as $i => $item): ?>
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
                  <td><?= $i + 1 ?></td>
                  <td>
                    <strong><?= $namaPel ?></strong><br>
                    <small class="text-muted">Daftar: <?= $tgl ?></small>
                  </td>
                  <td>
                    <div class="fw-semibold"><?= $noHpPel ?></div>
                    <div class="small text-muted"><?= nl2br(htmlspecialchars($alamat, ENT_QUOTES, 'UTF-8')) ?></div>
                  </td>
                  <td>
                    <div><strong><?= $paket ?></strong></div>
                    <div class="small text-muted">ODP: <?= $odp ?></div>
                  </td>
                  <td class="text-center">
                    <?php if ($fotoUrl !== ''): ?>
                      <a href="<?= htmlspecialchars($fotoUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                        <img src="<?= htmlspecialchars($fotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="Foto rumah <?= $namaPel ?>" class="foto-thumb">
                      </a>
                    <?php else: ?>
                      <span class="text-muted small">Tidak ada foto</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <form method="POST" action="persetujuan_proses.php">
                      <?php if (function_exists('csrf_token')): ?>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                      <?php endif; ?>
                      <input type="hidden" name="id_pelanggan" value="<?= $idPel ?>">

                      <input type="text" name="catatan" maxlength="500" class="form-control form-control-sm mb-2" placeholder="Catatan / alasan (opsional)">

                      <div class="d-flex gap-2">
                        <button type="submit" name="aksi" value="setujui" class="btn btn-success btn-sm">
                          <i class="bi bi-check-lg"></i> Setujui
                        </button>
                        <button type="submit" name="aksi" value="tolak" class="btn btn-danger btn-sm">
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
</html