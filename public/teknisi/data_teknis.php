<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('teknisi');
require_once __DIR__ . '/../../app/teknisi/query.php';

function e($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

$namaUser     = e($_SESSION['user']['nama_lengkap'] ?? $_SESSION['user']['username'] ?? 'Teknisi');
$usernameUser = e($_SESSION['user']['username'] ?? 'teknisi');
$csrfVal      = function_exists('csrf_token') ? (string) csrf_token() : '';

$rawIdTiket = $_GET['id_tiket'] ?? null;
if ($rawIdTiket === null || $rawIdTiket === '') {
    $firstId = 0;
    if (!empty($daftarTugas) && is_array($daftarTugas)) {
        $firstId = (int) ($daftarTugas[0]['id_tiket'] ?? $daftarTugas[0]['id_tugas'] ?? 0);
    }
    if ($firstId > 0) {
        header('Location: data_teknis.php?id_tiket=' . $firstId);
        exit;
    }
    $idTiket = 1;
} else {
    $filteredId = filter_var($rawIdTiket, FILTER_VALIDATE_INT);
    $idTiket = ($filteredId !== false && $filteredId !== null && $filteredId > 0) ? (int) $filteredId : 1;
}

$tiket = is_array($detailTiket ?? null) ? $detailTiket : null;

if (!$tiket) {
    $daftarList = isset($daftarTugas) && is_array($daftarTugas) ? $daftarTugas : [];
    foreach ($daftarList as $t) {
        $tid = (int) ($t['id_tiket'] ?? $t['id_tugas'] ?? 0);
        if ($tid === $idTiket) {
            $tiket = $t;
            break;
        }
    }
}

if (!$tiket && isset($koneksi) && $koneksi instanceof mysqli) {
    try {
        $pelCols = [];
        $resCols = $koneksi->query('SHOW COLUMNS FROM `pelanggan`');
        if ($resCols) {
            while ($c = $resCols->fetch_assoc()) {
                if (!empty($c['Field'])) {
                    $pelCols[strtolower((string) $c['Field'])] = (string) $c['Field'];
                }
            }
        }

        $namaCol = $pelCols['nama_pelanggan'] ?? $pelCols['nama_lengkap'] ?? $pelCols['nama'] ?? null;
        $almCol  = $pelCols['alamat'] ?? $pelCols['sharelock'] ?? $pelCols['lokasi'] ?? null;
        $namaSel = $namaCol ? "p.`{$namaCol}` AS nama_pelanggan" : "'-' AS nama_pelanggan";
        $almSel  = $almCol  ? "p.`{$almCol}` AS alamat" : "'-' AS alamat";

        $stmtFallback = $koneksi->prepare(
            "SELECT
                 t.id_tiket,
                 t.id_pelanggan,
                 t.jenis_tiket,
                 t.keluhan,
                 t.jadwal,
                 t.status_tiket,
                 {$namaSel},
                 {$almSel},
                 lt.id_laporan
             FROM tiket t
             LEFT JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
             LEFT JOIN laporan_teknis lt ON lt.id_tiket = t.id_tiket
             WHERE t.id_tiket = ?
             LIMIT 1"
        );
        if ($stmtFallback) {
            $stmtFallback->bind_param('i', $idTiket);
            if ($stmtFallback->execute()) {
                $rowFallback = $stmtFallback->get_result()->fetch_assoc();
                if (is_array($rowFallback)) {
                    $tiket = $rowFallback;
                }
            }
            $stmtFallback->close();
        }
    } catch (Throwable $err) {
        // Biarkan jatuh ke fallback berikutnya jika query gagal
    }
}

if (!$tiket && !empty($daftarTugas) && is_array($daftarTugas)) {
    $tiket = $daftarTugas[0];
}

if (!$tiket) {
    $tiket = [
        'id_tiket'       => $idTiket,
        'jenis_tiket'    => 'Tugas',
        'nama_pelanggan' => 'Belum ada data tiket',
        'alamat'         => '-',
        'id_laporan'     => null,
    ];
}

$idTiketAktif  = (int) ($tiket['id_tiket'] ?? $idTiket);
$jenisTiket    = (string) ($tiket['jenis_tiket'] ?? 'Tugas');
$namaPelanggan = (string) ($tiket['nama_pelanggan'] ?? '-');
$alamatTiket   = (string) ($tiket['alamat'] ?? '-');
$sudahDiisi    = !empty($tiket['id_laporan']);

$statusParam = strtolower(trim((string) ($_GET['status'] ?? $_GET['notif'] ?? '')));
$alertTeknis = null;

if ($statusParam === 'success' || $statusParam === 'updated') {
    $alertTeknis = ['type' => 'success', 'msg' => 'Data teknis berhasil disimpan ke database.'];
} elseif ($statusParam === 'duplicate_report') {
    $alertTeknis = ['type' => 'info', 'msg' => 'Laporan teknis untuk tiket ini sudah pernah tersimpan.'];
} elseif ($statusParam === 'upload_too_large') {
    $alertTeknis = ['type' => 'danger', 'msg' => 'Ukuran foto melebihi batas maksimal 2 MB.'];
} elseif ($statusParam === 'upload_invalid_type') {
    $alertTeknis = ['type' => 'danger', 'msg' => 'Format foto harus JPG atau PNG.'];
} elseif ($statusParam === 'upload_error') {
    $alertTeknis = ['type' => 'danger', 'msg' => 'Gagal mengunggah foto. Periksa berkas dan coba lagi.'];
} elseif ($statusParam === 'invalid') {
    $alertTeknis = ['type' => 'danger', 'msg' => 'Input data teknis belum valid. Periksa redaman (-40 s.d. 0), port ODP, dan SN ONU.'];
} elseif ($statusParam === 'error') {
    $alertTeknis = ['type' => 'danger', 'msg' => 'Gagal menyimpan data teknis. Pastikan ID tiket terdaftar di tabel tiket dan folder public/uploads dapat ditulis.'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data Teknis - InsanNet</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --bg-canvas: #eef2f8;
      --bg-surface: #ffffff;
      --bg-subtle: #f8fafc;
      --ink-primary: #0f172a;
      --ink-secondary: #475569;
      --ink-muted: #64748b;
      --line-soft: #e2e8f0;
      --line-strong: #cbd5e1;
      --brand-navy: #0f172a;
      --brand-slate: #1e293b;
      --brand-blue: #2563eb;
      --brand-blue-soft: #eff6ff;
      --sidebar-width: 252px;
      --radius-xl: 20px;
      --radius-lg: 16px;
      --radius-md: 12px;
      --shadow-card: 0 10px 30px -12px rgba(15, 23, 42, 0.08);
      --shadow-subtle: 0 2px 8px rgba(15, 23, 42, 0.04);
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      background:
        radial-gradient(circle at 0% 0%, rgba(37, 99, 235, 0.06), transparent 36%),
        radial-gradient(circle at 100% 10%, rgba(15, 23, 42, 0.05), transparent 32%),
        var(--bg-canvas);
      color: var(--ink-primary);
      font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      -webkit-font-smoothing: antialiased;
    }

    .app-shell {
      display: flex;
      min-height: 100vh;
    }

    .sidebar {
      width: var(--sidebar-width);
      flex-shrink: 0;
      background: linear-gradient(180deg, var(--brand-navy) 0%, var(--brand-slate) 100%);
      color: #ffffff;
      padding: 22px 14px;
      position: sticky;
      top: 0;
      height: 100vh;
      display: flex;
      flex-direction: column;
      border-right: 1px solid rgba(255, 255, 255, 0.06);
      z-index: 30;
      transition: transform 0.22s ease;
    }

    .brand-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 2px 10px;
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 1.25rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      color: #ffffff;
      text-decoration: none;
    }

    .brand-icon {
      width: 36px;
      height: 36px;
      border-radius: 11px;
      background: linear-gradient(135deg, rgba(59, 130, 246, 0.32), rgba(37, 99, 235, 0.16));
      border: 1px solid rgba(147, 197, 253, 0.35);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #93c5fd;
      font-size: 1.05rem;
    }

    .user-card {
      margin: 16px 6px 20px;
      padding: 12px 14px;
      border-radius: var(--radius-md);
      background: rgba(255, 255, 255, 0.06);
      border: 1px solid rgba(255, 255, 255, 0.09);
    }

    .user-role {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #93c5fd;
      display: block;
      margin-bottom: 2px;
    }

    .user-name {
      font-size: 0.92rem;
      font-weight: 700;
      color: #f8fafc;
      line-height: 1.3;
      display: block;
    }

    .user-handle {
      font-size: 0.78rem;
      color: #94a3b8;
    }

    .nav-label {
      font-size: 0.7rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #64748b;
      padding: 0 12px 8px;
    }

    .side-link {
      display: flex;
      align-items: center;
      gap: 11px;
      color: #cbd5e1;
      text-decoration: none;
      padding: 10px 14px;
      border-radius: 11px;
      font-size: 0.9rem;
      font-weight: 600;
      margin-bottom: 4px;
      transition: all 0.16s ease;
    }

    .side-link i {
      font-size: 1rem;
      color: #94a3b8;
      transition: color 0.16s ease;
    }

    .side-link:hover {
      background: rgba(255, 255, 255, 0.07);
      color: #ffffff;
    }

    .side-link:hover i {
      color: #ffffff;
    }

    .side-link.active {
      background: linear-gradient(90deg, rgba(37, 99, 235, 0.36) 0%, rgba(37, 99, 235, 0.14) 100%);
      color: #ffffff;
      box-shadow: inset 3px 0 0 #60a5fa;
    }

    .side-link.active i {
      color: #93c5fd;
    }

    .sidebar-footer {
      margin-top: auto;
      padding-top: 16px;
      border-top: 1px solid rgba(255, 255, 255, 0.1);
    }

    .main-area {
      flex: 1;
      min-width: 0;
      padding: 28px 34px 48px;
    }

    .page-head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 16px;
      flex-wrap: wrap;
      margin-bottom: 24px;
    }

    .page-title {
      font-size: 1.65rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      margin: 0 0 4px;
      color: var(--ink-primary);
    }

    .page-desc {
      margin: 0;
      font-size: 0.9rem;
      color: var(--ink-muted);
    }

    .btn-back {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 8px 15px;
      border-radius: 11px;
      background: var(--bg-surface);
      border: 1px solid var(--line-strong);
      color: var(--ink-primary);
      font-size: 0.85rem;
      font-weight: 700;
      text-decoration: none;
      box-shadow: var(--shadow-subtle);
      transition: all 0.16s ease;
    }

    .btn-back:hover {
      border-color: var(--brand-blue);
      color: var(--brand-blue);
      background: var(--brand-blue-soft);
    }

    .workspace-card {
      background: var(--bg-surface);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-xl);
      padding: 24px;
      box-shadow: var(--shadow-card);
      max-width: 820px;
    }

    .ticket-banner {
      background: var(--bg-subtle);
      border: 1px solid var(--line-soft);
      border-radius: var(--radius-lg);
      padding: 18px 20px;
      margin-bottom: 22px;
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }

    .ticket-kind {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 0.74rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: var(--brand-blue);
      background: var(--brand-blue-soft);
      padding: 4px 10px;
      border-radius: 999px;
      margin-bottom: 8px;
    }

    .ticket-customer {
      font-size: 1.12rem;
      font-weight: 800;
      color: var(--ink-primary);
      margin: 0 0 4px;
    }

    .ticket-address {
      font-size: 0.86rem;
      color: var(--ink-secondary);
      margin: 0;
      line-height: 1.45;
    }

    .ticket-id-pill {
      font-size: 0.78rem;
      font-weight: 800;
      color: var(--ink-secondary);
      background: var(--bg-surface);
      border: 1px solid var(--line-soft);
      padding: 5px 11px;
      border-radius: 9px;
    }

    .form-section-title {
      font-size: 0.78rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--ink-muted);
      margin-bottom: 12px;
    }

    .lbl {
      font-size: 0.82rem;
      font-weight: 700;
      color: var(--ink-secondary);
      margin-bottom: 6px;
      display: block;
    }

    .form-control {
      border-color: var(--line-strong);
      border-radius: 11px;
      font-size: 0.88rem;
      padding: 9px 12px;
    }

    .form-control:focus {
      border-color: var(--brand-blue);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .upload-box {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 14px 16px;
      border: 1.5px dashed var(--line-strong);
      border-radius: var(--radius-md);
      background: var(--bg-subtle);
      cursor: pointer;
      transition: all 0.16s ease;
      margin-bottom: 12px;
    }

    .upload-box:hover,
    .upload-box.has-file {
      border-color: var(--brand-blue);
      background: var(--brand-blue-soft);
    }

    .upload-title {
      font-size: 0.88rem;
      font-weight: 700;
      color: var(--ink-primary);
      display: block;
    }

    .upload-sub {
      font-size: 0.78rem;
      color: var(--ink-muted);
      display: block;
      margin-top: 2px;
    }

    .upload-chip {
      font-size: 0.78rem;
      font-weight: 700;
      color: var(--brand-blue);
      background: var(--bg-surface);
      border: 1px solid #bfdbfe;
      padding: 5px 11px;
      border-radius: 9px;
      white-space: nowrap;
    }

    .petunjuk {
      font-size: 0.8rem;
      color: var(--ink-muted);
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .btn-kirim {
      background: var(--brand-navy);
      border: 1px solid var(--brand-navy);
      color: #ffffff;
      border-radius: 11px;
      padding: 10px 18px;
      font-size: 0.88rem;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      cursor: pointer;
      transition: all 0.16s ease;
    }

    .btn-kirim:hover {
      background: var(--brand-blue);
      border-color: var(--brand-blue);
      color: #ffffff;
    }

    .mobile-topbar {
      display: none;
    }

    .sidebar-backdrop {
      display: none;
    }

    @media (max-width: 960px) {
      .app-shell {
        display: block;
      }

      .mobile-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px 16px;
        background: var(--brand-navy);
        color: #ffffff;
        position: sticky;
        top: 0;
        z-index: 25;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.12);
      }

      .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        height: 100vh;
        transform: translateX(-100%);
      }

      .sidebar.open {
        transform: translateX(0);
      }

      .sidebar-backdrop.show {
        display: block;
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.48);
        z-index: 20;
      }

      .main-area {
        padding: 20px 16px 40px;
      }

      .page-title {
        font-size: 1.4rem;
      }

      .workspace-card {
        padding: 18px;
      }
    }
  </style>
</head>
<body>

<div class="mobile-topbar">
  <span class="brand" style="font-size:1.1rem;">
    <span class="brand-icon" style="width:30px;height:30px;font-size:0.95rem;"><i class="bi bi-hdd-network-fill"></i></span>
    <span>InsanNet</span>
  </span>
  <button type="button" class="btn btn-outline-light btn-sm rounded-3 px-2 py-1" id="btnToggleSidebar" aria-label="Buka menu">
    <i class="bi bi-list fs-5"></i>
  </button>
</div>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="app-shell">

  <aside class="sidebar" id="teknisiSidebar" aria-label="Navigasi Teknisi">
    <div class="brand-row">
      <a href="tugas.php" class="brand">
        <span class="brand-icon"><i class="bi bi-hdd-network-fill"></i></span>
        <span>InsanNet</span>
      </a>
    </div>

    <div class="user-card">
      <span class="user-role">Panel Teknisi</span>
      <span class="user-name"><?= $namaUser ?></span>
      <span class="user-handle">@<?= $usernameUser ?></span>
    </div>

    <div class="nav-label">Menu Utama</div>
    <a href="tugas.php" class="side-link">
      <i class="bi bi-wrench-adjustable-circle-fill"></i>
      <span>Tugas Hari Ini</span>
    </a>
    <a href="data_teknis.php?id_tiket=<?= $idTiketAktif ?>" class="side-link active">
      <i class="bi bi-hdd-rack-fill"></i>
      <span>Data Teknis</span>
    </a>

    <div class="sidebar-footer">
      <form method="POST" action="../../app/auth/proses_logout.php" class="m-0">
        <input type="hidden" name="csrf_token" value="<?= e($csrfVal) ?>">
        <button type="submit" class="btn btn-outline-light btn-sm w-100 py-2 rounded-3 fw-semibold">
          <i class="bi bi-box-arrow-right me-1"></i> Keluar
        </button>
      </form>
    </div>
  </aside>

  <main class="main-area">
    <header class="page-head">
      <div>
        <h1 class="page-title">Data Teknis</h1>
        <p class="page-desc">Catat hasil pengukuran redaman optik, port ODP, serial number ONU, serta bukti foto pemasangan.</p>
      </div>
      <a href="tugas.php" class="btn-back">
        <i class="bi bi-arrow-left"></i>
        <span>Kembali ke Tugas</span>
      </a>
    </header>

    <?php if ($alertTeknis !== null): ?>
      <div class="alert alert-<?= e($alertTeknis['type']) ?> rounded-3 mb-3 small fw-semibold" role="alert" style="max-width:820px;">
        <?= e($alertTeknis['msg']) ?>
      </div>
    <?php endif; ?>

    <section class="workspace-card" aria-label="Formulir Data Teknis">
      <div class="ticket-banner">
        <div>
          <span class="ticket-kind"><i class="bi bi-ticket-detailed"></i> <?= e(ucfirst($jenisTiket)) ?></span>
          <h2 class="ticket-customer"><?= e($namaPelanggan) ?></h2>
          <p class="ticket-address"><i class="bi bi-geo-alt text-danger me-1"></i><?= e($alamatTiket) ?></p>
        </div>
        <span class="ticket-id-pill">#TKT-<?= $idTiketAktif ?></span>
      </div>

      <?php if ($sudahDiisi): ?>
        <div class="alert alert-info d-flex align-items-center gap-2 rounded-3 mb-3" role="alert">
          <i class="bi bi-info-circle-fill fs-5"></i>
          <div class="fw-semibold small">Data teknis tiket ini sudah diisi.</div>
        </div>
        <a class="btn-back" href="tugas.php">
          <i class="bi bi-arrow-left"></i>
          <span>Kembali ke tugas</span>
        </a>
      <?php else: ?>
        <form method="POST" action="../../app/teknisi/laporan_simpan.php" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= e($csrfVal) ?>">
          <input type="hidden" name="id_tiket" value="<?= $idTiketAktif ?>">

          <div class="form-section-title">Parameter Jaringan &amp; Perangkat</div>
          <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
              <label for="redaman" class="lbl">Redaman kabel (dBm)</label>
              <input type="number" id="redaman" name="redaman_dbm" class="form-control"
                     min="-40" max="0" step="0.01" placeholder="-40 sampai 0" required>
            </div>

            <div class="col-12 col-md-4">
              <label for="port" class="lbl">Nomor port ODP</label>
              <input type="text" id="port" name="port_odp" class="form-control" maxlength="10"
                     placeholder="Contoh: Port 01" required>
            </div>

            <div class="col-12 col-md-4">
              <label for="sn" class="lbl">Serial number ONU</label>
              <input type="text" id="sn" name="sn_onu" class="form-control" maxlength="50"
                     placeholder="Masukkan SN ONU" required>
            </div>
          </div>

          <div class="form-section-title">Dokumentasi Lapangan</div>
          <label class="upload-box" id="boxModem" for="inputModem">
            <div>
              <span class="upload-title"><i class="bi bi-router text-primary me-1"></i> Unggah foto modem</span>
              <span class="upload-sub" id="nameModem">Klik untuk memilih berkas foto modem/ONU</span>
            </div>
            <span class="upload-chip"><i class="bi bi-upload me-1"></i> Pilih Foto</span>
            <input type="file" id="inputModem" name="foto_modem" accept="image/jpeg,image/png" required hidden>
          </label>

          <label class="upload-box" id="boxSpeedtest" for="inputSpeedtest">
            <div>
              <span class="upload-title"><i class="bi bi-speedometer2 text-success me-1"></i> Unggah foto speedtest</span>
              <span class="upload-sub" id="nameSpeedtest">Klik untuk memilih tangkapan layar hasil speedtest</span>
            </div>
            <span class="upload-chip"><i class="bi bi-upload me-1"></i> Pilih Foto</span>
            <input type="file" id="inputSpeedtest" name="foto_speedtest" accept="image/jpeg,image/png" required hidden>
          </label>

          <div class="petunjuk mb-4">
            <i class="bi bi-info-circle"></i>
            <span>Format JPG atau PNG, maksimal 2 MB per foto.</span>
          </div>

          <button type="submit" class="btn-kirim">
            <i class="bi bi-check2-circle"></i>
            <span>Simpan data teknis</span>
          </button>
        </form>
      <?php endif; ?>
    </section>
  </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  (function () {
    const btn = document.getElementById('btnToggleSidebar');
    const sidebar = document.getElementById('teknisiSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (btn && sidebar && backdrop) {
      function toggleDrawer(forceClose) {
        const shouldOpen = forceClose ? false : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', shouldOpen);
        backdrop.classList.toggle('show', shouldOpen);
      }
      btn.addEventListener('click', function () { toggleDrawer(false); });
      backdrop.addEventListener('click', function () { toggleDrawer(true); });
    }

    function bindFileLabel(inputId, labelId, boxId) {
      const input = document.getElementById(inputId);
      const label = document.getElementById(labelId);
      const box = document.getElementById(boxId);
      if (!input || !label || !box) return;
      input.addEventListener('change', function () {
        if (input.files && input.files.length > 0) {
          label.textContent = 'Berkas dipilih: ' + input.files[0].name;
          box.classList.add('has-file');
        } else {
          label.textContent = 'Klik untuk memilih berkas foto';
          box.classList.remove('has-file');
        }
      });
    }

    bindFileLabel('inputModem', 'nameModem', 'boxModem');
    bindFileLabel('inputSpeedtest', 'nameSpeedtest', 'boxSpeedtest');
  })();
</script>
</body>
</html>