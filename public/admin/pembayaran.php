<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/includes/form_response.php';
require_once __DIR__ . '/../../app/includes/catat_log.php';
require_once __DIR__ . '/../../app/config/database.php';

require_role('admin');

$e         = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$namaUser  = (string) ($_SESSION['user']['nama_lengkap'] ?? 'Admin');
$adminId   = (int) ($_SESSION['user']['id_pengguna'] ?? 0);
$csrfVal   = function_exists('csrf_token') ? (string) csrf_token() : '';
$fallback  = 'pembayaran.php';

$periodeAktif = trim((string) ($_GET['periode'] ?? date('Y-m')));
if (preg_match('/^\d{4}-\d{2}$/', $periodeAktif) !== 1) {
    $periodeAktif = date('Y-m');
}

function kolom_tabel(mysqli $koneksi, string $namaTabel): array
{
    $cols = [];
    if (preg_match('/^[a-zA-Z0-9_]+$/', $namaTabel) !== 1) {
        return $cols;
    }
    $res = $koneksi->query("SHOW COLUMNS FROM `{$namaTabel}`");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[strtolower((string) $row['Field'])] = (string) $row['Field'];
            }
        }
    }
    return $cols;
}

function simpan_bukti_bayar(string $fieldName, string $targetDir): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }
    $errCode = (int) ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        throw new DomainException('upload_too_large');
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        throw new DomainException('upload_error');
    }

    $size = (int) ($_FILES[$fieldName]['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        throw new DomainException('upload_too_large');
    }

    $tmpName = (string) ($_FILES[$fieldName]['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new DomainException('upload_error');
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $tmpName);
            finfo_close($finfo);
            if (is_string($detected)) {
                $mime = strtolower($detected);
            }
        }
    }
    if ($mime === '' && function_exists('exif_imagetype')) {
        $imgType = @exif_imagetype($tmpName);
        if ($imgType === IMAGETYPE_JPEG) {
            $mime = 'image/jpeg';
        } elseif ($imgType === IMAGETYPE_PNG) {
            $mime = 'image/png';
        }
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/jpg'  => 'jpg',
        'image/png'  => 'png',
    ];
    if (!isset($allowedMime[$mime])) {
        throw new DomainException('upload_invalid_type');
    }

    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true)) {
        throw new RuntimeException('Gagal membuat folder upload bukti bayar.');
    }

    $ext      = $allowedMime[$mime];
    $fileName = 'bukti_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $destPath = rtrim($targetDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;

    if (!@move_uploaded_file($tmpName, $destPath)) {
        throw new RuntimeException('Gagal menyimpan file bukti bayar.');
    }

    return 'uploads/bukti_bayar/' . $fileName;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_form_post();
    verify_csrf_token();

    $idTagihan  = filter_var($_POST['id_tagihan'] ?? null, FILTER_VALIDATE_INT);
    $metodeRaw  = strtolower(trim((string) ($_POST['metode'] ?? 'manual')));
    $jumlahRaw  = trim((string) ($_POST['jumlah_bayar'] ?? ''));
    $tanggalRaw = trim((string) ($_POST['tanggal_bayar'] ?? ''));
    $refGateway = trim((string) ($_POST['referensi_gateway'] ?? ''));
    $catatan    = trim((string) ($_POST['catatan'] ?? ''));

    $metodeValid = in_array($metodeRaw, ['manual', 'transfer', 'tunai', 'qris', 'gateway'], true)
        ? $metodeRaw
        : 'manual';

    $jumlahFloat = $jumlahRaw === '' ? false : filter_var($jumlahRaw, FILTER_VALIDATE_FLOAT);
    $validJumlah = $jumlahFloat !== false
        && is_finite($jumlahFloat)
        && $jumlahFloat > 0
        && preg_match('/^\d+(?:\.\d{1,2})?$/', $jumlahRaw) === 1;

    $tanggalBayarDb = date('Y-m-d H:i:s');
    if ($tanggalRaw !== '') {
        $tanggalValid = false;
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d'] as $fmt) {
            $dt = DateTime::createFromFormat('!' . $fmt, $tanggalRaw);
            if ($dt && $dt->format($fmt) === $tanggalRaw) {
                $tanggalBayarDb = $fmt === 'Y-m-d' ? $dt->format('Y-m-d 00:00:00') : $dt->format('Y-m-d H:i:s');
                $tanggalValid = true;
                break;
            }
        }
        if (!$tanggalValid) {
            redirect_form_result('invalid', $fallback);
        }
    }

    if ($idTagihan === false || $idTagihan === null || $idTagihan < 1
        || !$validJumlah
        || !form_text_length_valid($refGateway, 100)
        || !form_text_length_valid($catatan, 500)) {
        redirect_form_result('invalid', $fallback);
    }

    $publicDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
    $uploadDir = $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'bukti_bayar';
    $buktiPath = null;

    try {
        $buktiPath      = simpan_bukti_bayar('bukti_bayar', $uploadDir);
        $jumlahBayarDb  = number_format((float) $jumlahFloat, 2, '.', '');
        $jumlahBayarSen = (int) round((float) $jumlahFloat * 100);
        $colsBayar      = kolom_tabel($koneksi, 'pembayaran');

        form_transaction($koneksi, function () use (
            $koneksi,
            $adminId,
            $idTagihan,
            $metodeValid,
            $jumlahBayarDb,
            $jumlahBayarSen,
            $tanggalBayarDb,
            $refGateway,
            $buktiPath,
            $catatan,
            $colsBayar
        ): void {
            $stmtTag = $koneksi->prepare(
                'SELECT id_tagihan, no_invoice, periode, jumlah_tagihan, status_tagihan
                 FROM tagihan
                 WHERE id_tagihan = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            if (!$stmtTag) {
                throw new RuntimeException('Gagal mengunci baris tagihan.');
            }
            $stmtTag->bind_param('i', $idTagihan);
            $stmtTag->execute();
            $tagihan = $stmtTag->get_result()->fetch_assoc();
            $stmtTag->close();

            if (!$tagihan) {
                throw new DomainException('not_found');
            }
            if ((string) $tagihan['status_tagihan'] === 'lunas') {
                throw new DomainException('already_paid');
            }

            $nominalTagihanSen = (int) round((float) $tagihan['jumlah_tagihan'] * 100);
            if ($jumlahBayarSen < $nominalTagihanSen) {
                throw new DomainException('insufficient_amount');
            }

            $statusKonfirmasi = 'terkonfirmasi';
            $insertCols       = ['`id_tagihan`', '`metode`', '`jumlah_bayar`', '`tanggal_bayar`', '`status_konfirmasi`'];
            $placeholders     = ['?', '?', '?', '?', '?'];
            $types            = 'issss';
            $params           = [$idTagihan, $metodeValid, $jumlahBayarDb, $tanggalBayarDb, $statusKonfirmasi];

            if (isset($colsBayar['referensi_gateway'])) {
                $insertCols[]   = '`' . $colsBayar['referensi_gateway'] . '`';
                $placeholders[] = '?';
                $types         .= 's';
                $params[]       = $refGateway !== '' ? $refGateway : null;
            }
            if (isset($colsBayar['bukti_bayar'])) {
                $insertCols[]   = '`' . $colsBayar['bukti_bayar'] . '`';
                $placeholders[] = '?';
                $types         .= 's';
                $params[]       = $buktiPath;
            }

            $sqlBayar = 'INSERT INTO `pembayaran` (' . implode(', ', $insertCols) . ') VALUES (' . implode(', ', $placeholders) . ')';
            $stmtBayar = $koneksi->prepare($sqlBayar);
            if (!$stmtBayar) {
                throw new RuntimeException('Gagal menyiapkan INSERT pembayaran.');
            }
            $stmtBayar->bind_param($types, ...$params);
            if (!$stmtBayar->execute()) {
                $stmtBayar->close();
                throw new RuntimeException('Gagal menyimpan pembayaran.');
            }
            $stmtBayar->close();

            $statusLunas = 'lunas';
            $stmtUpd = $koneksi->prepare(
                'UPDATE `tagihan`
                 SET `status_tagihan` = ?
                 WHERE `id_tagihan` = ? AND `status_tagihan` <> ?'
            );
            if (!$stmtUpd) {
                throw new RuntimeException('Gagal menyiapkan UPDATE tagihan.');
            }
            $stmtUpd->bind_param('sis', $statusLunas, $idTagihan, $statusLunas);
            $stmtUpd->execute();
            $updated = $stmtUpd->affected_rows;
            $stmtUpd->close();

            if ($updated !== 1) {
                throw new DomainException('already_paid');
            }

            $ketLog = sprintf(
                'Input & konfirmasi pembayaran (%s) invoice %s sebesar Rp%s',
                $metodeValid,
                (string) $tagihan['no_invoice'],
                number_format((float) $jumlahBayarDb, 0, ',', '.')
            );
            if ($catatan !== '') {
                $ketLog .= ' | Catatan: ' . $catatan;
            }
            catat_log($koneksi, $adminId, 'input_pembayaran', 'tagihan', $idTagihan, $ketLog);
        });

        redirect_form_result('success', $fallback);
    } catch (DomainException $exception) {
        if ($buktiPath && is_file($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $buktiPath))) {
            @unlink($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $buktiPath));
        }
        redirect_form_result($exception->getMessage(), $fallback);
    } catch (Throwable $exception) {
        if ($buktiPath && is_file($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $buktiPath))) {
            @unlink($publicDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $buktiPath));
        }
        error_log('pembayaran.php error: ' . $exception->getMessage());
        redirect_form_result('error', $fallback);
    }
}

$tagihanBelumLunas = [];
$resTag = $koneksi->query(
    "SELECT t.id_tagihan, t.no_invoice, t.periode, t.jumlah_tagihan, t.status_tagihan, p.nama_lengkap
     FROM tagihan t
     JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
     WHERE t.status_tagihan <> 'lunas'
     ORDER BY t.id_tagihan DESC"
);
if ($resTag) {
    $tagihanBelumLunas = $resTag->fetch_all(MYSQLI_ASSOC);
}

$daftarPembayaran = [];
$totalMasuk       = 0.0;
$resBayar = $koneksi->query(
    'SELECT pb.id_pembayaran, pb.id_tagihan, pb.metode, pb.jumlah_bayar, pb.tanggal_bayar,
            pb.referensi_gateway, pb.bukti_bayar, pb.status_konfirmasi,
            t.no_invoice, t.periode, p.nama_lengkap
     FROM pembayaran pb
     JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
     JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
     ORDER BY pb.tanggal_bayar DESC, pb.id_pembayaran DESC'
);
if ($resBayar) {
    $daftarPembayaran = $resBayar->fetch_all(MYSQLI_ASSOC);
    foreach ($daftarPembayaran as $b) {
        if (strtolower((string) ($b['status_konfirmasi'] ?? '')) === 'terkonfirmasi') {
            $totalMasuk += (float) ($b['jumlah_bayar'] ?? 0);
        }
    }
}

$statusParam = strtolower(trim((string) ($_GET['status'] ?? '')));
$alertInfo   = match ($statusParam) {
    'success'             => ['type' => 'success', 'msg' => 'Pembayaran berhasil disimpan ke tabel pembayaran dan tagihan ditandai lunas.'],
    'already_paid'        => ['type' => 'warning', 'msg' => 'Tagihan ini sudah lunas.'],
    'insufficient_amount' => ['type' => 'danger', 'msg' => 'Jumlah bayar kurang dari nominal tagihan.'],
    'not_found'           => ['type' => 'danger', 'msg' => 'Data tagihan tidak ditemukan.'],
    'invalid'             => ['type' => 'danger', 'msg' => 'Input pembayaran tidak valid.'],
    'upload_too_large'    => ['type' => 'danger', 'msg' => 'Ukuran file bukti bayar melebihi 2 MB.'],
    'upload_invalid_type' => ['type' => 'danger', 'msg' => 'Format bukti bayar harus JPG atau PNG.'],
    'upload_error'        => ['type' => 'danger', 'msg' => 'Gagal mengunggah file bukti bayar.'],
    'error'               => ['type' => 'danger', 'msg' => 'Terjadi kesalahan saat menyimpan pembayaran ke database.'],
    default               => null,
};

$filePenggunaAda = file_exists(__DIR__ . '/pengguna.php');
$fileTargetAda   = file_exists(__DIR__ . '/target.php');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pembayaran - InsanNet</title>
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

    .stat-row {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 16px;
      margin-bottom: 22px;
    }

    .stat-card {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 16px;
      padding: 16px 20px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
    }

    .stat-label {
      font-size: 0.76rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: var(--text-sub);
      margin-bottom: 4px;
    }

    .stat-value {
      font-size: 1.25rem;
      font-weight: 800;
      color: var(--text-main);
    }

    .stat-icon {
      width: 42px;
      height: 42px;
      border-radius: 12px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.15rem;
      flex-shrink: 0;
    }

    .card-box {
      background: var(--card-bg);
      border: 1px solid var(--border-soft);
      border-radius: 18px;
      padding: 22px 24px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
    }

    .section-title {
      font-size: 0.96rem;
      font-weight: 800;
      color: var(--text-main);
      margin-bottom: 16px;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .form-label {
      font-size: 0.8rem;
      font-weight: 700;
      color: #334155;
      margin-bottom: 6px;
    }

    .form-control,
    .form-select {
      border-color: #cbd5e1;
      border-radius: 10px;
      font-size: 0.88rem;
      padding: 9px 12px;
    }

    .form-control:focus,
    .form-select:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .table {
      margin-bottom: 0;
      --bs-table-bg: transparent;
    }

    .table thead th {
      font-size: 0.73rem;
      font-weight: 800;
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

    .table tbody tr:hover {
      background: #f8fafc;
    }

    .badge-metode {
      display: inline-block;
      padding: 4px 10px;
      border-radius: 8px;
      background: #f1f5f9;
      color: #1e293b;
      font-size: 0.76rem;
      font-weight: 700;
      text-transform: capitalize;
    }

    .badge-ok {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 4px 10px;
      border-radius: 999px;
      background: #dcfce7;
      color: #15803d;
      font-size: 0.76rem;
      font-weight: 700;
    }

    @media (max-width: 1024px) {
      .stat-row {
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
    <a href="pembayaran.php?periode=<?= $e($periodeAktif) ?>" class="active"><i class="bi bi-wallet2"></i><span>Pembayaran</span></a>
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
        <h1>Data Pembayaran</h1>
        <p class="subtitle">Catat pembayaran masuk, unggah bukti transfer, dan pantau status konfirmasi tagihan.</p>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <a href="tagihan.php?periode=<?= $e($periodeAktif) ?>" class="btn btn-outline-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
          <i class="bi bi-receipt me-1"></i> Kelola Tagihan
        </a>
        <a href="laporan.php?periode=<?= $e($periodeAktif) ?>" class="btn btn-outline-secondary btn-sm px-3 py-2 rounded-3 fw-semibold">
          <i class="bi bi-file-earmark-bar-graph me-1"></i> Laporan
        </a>
      </div>
    </div>

    <?php if ($alertInfo !== null): ?>
      <div class="alert alert-<?= $e($alertInfo['type']) ?> rounded-3 small fw-semibold mb-4" role="alert">
        <?= $e($alertInfo['msg']) ?>
      </div>
    <?php endif; ?>

    <div class="stat-row">
      <div class="stat-card">
        <div>
          <div class="stat-label">Total Terkonfirmasi</div>
          <div class="stat-value text-success">Rp<?= number_format($totalMasuk, 0, ',', '.') ?></div>
        </div>
        <span class="stat-icon bg-success-subtle text-success">
          <i class="bi bi-cash-stack"></i>
        </span>
      </div>

      <div class="stat-card">
        <div>
          <div class="stat-label">Transaksi Tercatat</div>
          <div class="stat-value"><?= count($daftarPembayaran) ?></div>
        </div>
        <span class="stat-icon bg-primary-subtle text-primary">
          <i class="bi bi-journal-check"></i>
        </span>
      </div>

      <div class="stat-card">
        <div>
          <div class="stat-label">Tagihan Belum Lunas</div>
          <div class="stat-value text-warning-emphasis"><?= count($tagihanBelumLunas) ?></div>
        </div>
        <span class="stat-icon bg-warning-subtle text-warning-emphasis">
          <i class="bi bi-hourglass-split"></i>
        </span>
      </div>
    </div>

    <div class="row g-4 align-items-start">
      <div class="col-xl-4 col-lg-5">
        <div class="card-box">
          <div class="section-title">
            <i class="bi bi-wallet2 text-primary"></i>
            <span>Input Pembayaran Baru</span>
          </div>

          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfVal) ?>">

            <div class="mb-3">
              <label for="id_tagihan" class="form-label">Tagihan Belum Lunas</label>
              <select id="id_tagihan" name="id_tagihan" class="form-select" required onchange="isiNominalOtomatis(this)">
                <option value="">-- Pilih Tagihan --</option>
                <?php foreach ($tagihanBelumLunas as $tg): ?>
                  <option value="<?= (int) $tg['id_tagihan'] ?>"
                          data-nominal="<?= $e(number_format((float) $tg['jumlah_tagihan'], 2, '.', '')) ?>">
                    <?= $e($tg['no_invoice']) ?> &middot; <?= $e($tg['nama_lengkap']) ?> (<?= $e($tg['periode']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-sm-6">
                <label for="metode" class="form-label">Metode</label>
                <select id="metode" name="metode" class="form-select">
                  <option value="manual">Manual</option>
                  <option value="transfer">Transfer</option>
                  <option value="tunai">Tunai</option>
                  <option value="qris">QRIS</option>
                  <option value="gateway">Gateway</option>
                </select>
              </div>
              <div class="col-sm-6">
                <label for="jumlah_bayar" class="form-label">Jumlah Bayar (Rp)</label>
                <input type="number" step="0.01" min="1" id="jumlah_bayar" name="jumlah_bayar" class="form-control" required>
              </div>
            </div>

            <div class="mb-3">
              <label for="tanggal_bayar" class="form-label">Tanggal Pembayaran</label>
              <input type="datetime-local" id="tanggal_bayar" name="tanggal_bayar" class="form-control"
                     value="<?= $e(date('Y-m-d\TH:i')) ?>">
            </div>

            <div class="mb-3">
              <label for="referensi_gateway" class="form-label">Referensi / No. Transaksi</label>
              <input type="text" id="referensi_gateway" name="referensi_gateway" class="form-control"
                     maxlength="100" placeholder="Opsional">
            </div>

            <div class="mb-3">
              <label for="bukti_bayar" class="form-label">Bukti Bayar (JPG/PNG, maks 2 MB)</label>
              <input type="file" id="bukti_bayar" name="bukti_bayar" class="form-control"
                     accept=".jpg,.jpeg,.png,image/jpeg,image/png">
            </div>

            <div class="mb-4">
              <label for="catatan" class="form-label">Catatan Admin</label>
              <textarea id="catatan" name="catatan" rows="2" class="form-control"
                        maxlength="500" placeholder="Catatan tambahan (opsional)"></textarea>
            </div>

            <button type="submit" class="btn btn-success w-100 fw-bold rounded-3 py-2">
              <i class="bi bi-check2-circle me-1"></i> Simpan &amp; Konfirmasi Lunas
            </button>
          </form>
        </div>
      </div>

      <div class="col-xl-8 col-lg-7">
        <div class="card-box">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="section-title mb-0">
              <i class="bi bi-clock-history text-primary"></i>
              <span>Riwayat Pembayaran</span>
            </div>
            <span class="badge text-bg-light border text-secondary px-3 py-2 rounded-3 fw-semibold">
              <?= count($daftarPembayaran) ?> data
            </span>
          </div>

          <div class="table-responsive">
            <table class="table align-middle">
              <thead>
                <tr>
                  <th>Invoice</th>
                  <th>Pelanggan</th>
                  <th>Metode</th>
                  <th>Jumlah</th>
                  <th>Tanggal</th>
                  <th>Bukti</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($daftarPembayaran)): ?>
                  <tr>
                    <td colspan="7" class="text-center text-secondary py-5">Belum ada data pembayaran yang tercatat.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($daftarPembayaran as $pb): ?>
                    <tr>
                      <td>
                        <a href="invoice.php?id_tagihan=<?= (int) ($pb['id_tagihan'] ?? 0) ?>"
                           class="fw-bold text-decoration-none text-primary">
                          <?= $e($pb['no_invoice'] ?? ('#' . ($pb['id_tagihan'] ?? ''))) ?>
                        </a>
                      </td>
                      <td class="fw-semibold"><?= $e($pb['nama_lengkap'] ?? '-') ?></td>
                      <td><span class="badge-metode"><?= $e($pb['metode'] ?? '-') ?></span></td>
                      <td class="fw-bold">Rp<?= number_format((float) ($pb['jumlah_bayar'] ?? 0), 0, ',', '.') ?></td>
                      <td class="text-secondary small"><?= $e($pb['tanggal_bayar'] ?? '-') ?></td>
                      <td>
                        <?php if (!empty($pb['bukti_bayar'])): ?>
                          <a href="../../public/<?= $e(ltrim((string) $pb['bukti_bayar'], '/')) ?>"
                             target="_blank" rel="noopener noreferrer"
                             class="btn btn-outline-secondary btn-sm py-1 px-2 rounded-2">
                            <i class="bi bi-image"></i> Lihat
                          </a>
                        <?php else: ?>
                          <span class="text-secondary small">-</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="badge-ok">
                          <i class="bi bi-check-circle-fill"></i>
                          <span><?= $e($pb['status_konfirmasi'] ?? 'terkonfirmasi') ?></span>
                        </span>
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

<script>
function isiNominalOtomatis(selectEl) {
  const opt = selectEl.options[selectEl.selectedIndex];
  const nominal = opt ? opt.getAttribute('data-nominal') : '';
  const inputJumlah = document.getElementById('jumlah_bayar');
  if (nominal && inputJumlah) {
    inputJumlah.value = nominal;
  }
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>