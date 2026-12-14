<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_once __DIR__ . '/../../app/config/database.php';
require_role('sales');

$namaUser     = htmlspecialchars((string) ($_SESSION['user']['nama_lengkap'] ?? $_SESSION['user']['username'] ?? 'Sales'), ENT_QUOTES, 'UTF-8');
$usernameUser = htmlspecialchars((string) ($_SESSION['user']['username'] ?? 'sales'), ENT_QUOTES, 'UTF-8');
$csrfVal      = function_exists('csrf_token') ? (string) csrf_token() : '';

$daftarPaket = [];
if (isset($koneksi) && $koneksi instanceof mysqli) {
    try {
        $resPaket = $koneksi->query("SELECT id_paket, nama_paket, kecepatan_mbps, harga_bulanan FROM paket WHERE status_aktif = 1 ORDER BY id_paket ASC");
        if ($resPaket) {
            while ($row = $resPaket->fetch_assoc()) {
                $daftarPaket[] = $row;
            }
        }
    } catch (Throwable $e) {
    }
}

$daftarOdp = [];
if (isset($koneksi) && $koneksi instanceof mysqli) {
    try {
        $resOdp = $koneksi->query("SELECT id_odp, nama_odp, wilayah, kapasitas_port, jumlah_tarikan FROM odp ORDER BY id_odp ASC");
        if ($resOdp) {
            while ($row = $resOdp->fetch_assoc()) {
                $daftarOdp[] = $row;
            }
        }
    } catch (Throwable $e) {
    }
}

$status = (string) ($_GET['status'] ?? '');
$pesanSukses = '';
$pesanGagal = '';

if ($status === 'sukses' || $status === 'success') {
    $pesanSukses = 'Pelanggan berhasil didaftarkan dan masuk ke antrean pengajuan.';
} elseif ($status !== '') {
    $mapError = [
        'invalid'             => 'Data tidak valid atau paket/ODP tidak tersedia. Periksa kembali isian Anda.',
        'upload_error'        => 'Gagal mengunggah foto rumah. Pastikan folder uploads tersedia dan coba lagi.',
        'upload_too_large'    => 'Ukuran foto rumah melebihi batas maksimal 2 MB.',
        'upload_invalid_type' => 'Format foto rumah harus JPG atau PNG yang valid.',
        'error'               => 'Terjadi kesalahan sistem saat menyimpan data. Silakan coba lagi.',
    ];
    $pesanGagal = $mapError[$status] ?? 'Pendaftaran gagal. Periksa data lalu coba lagi.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Registrasi Pelanggan - InsanNet</title>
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
      padding: 24px 26px;
      box-shadow: 0 8px 24px rgba(15, 23, 42, 0.04);
      margin-bottom: 20px;
    }

    .section-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 14px;
      padding: 18px 20px;
      margin-bottom: 20px;
    }

    .section-title {
      font-size: 0.82rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #1d4ed8;
      margin-bottom: 14px;
      display: flex;
      align-items: center;
      gap: 7px;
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
      background-color: #ffffff;
    }

    .form-control:focus, .form-select:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .textarea-alamat {
      min-height: 96px;
    }

    .btn-sharelock {
      background: #eff6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
      border-radius: 9px;
      padding: 7px 13px;
      font-size: 0.83rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      transition: all 0.15s ease;
    }

    .btn-sharelock:hover {
      background: #dbeafe;
    }

    .upload-dropzone {
      border: 2px dashed #94a3b8;
      background: #ffffff;
      border-radius: 14px;
      padding: 22px 16px;
      text-align: center;
      cursor: pointer;
      transition: border-color 0.18s ease, background-color 0.18s ease;
      display: block;
    }

    .upload-dropzone:hover {
      border-color: #2563eb;
      background: #f8faff;
    }

    .preview-foto {
      max-height: 190px;
      border-radius: 10px;
      object-fit: cover;
    }

    .action-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      padding-top: 6px;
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

      .panel-card {
        padding: 18px 16px;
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
      <span class="role-name"><?= $namaUser ?> <small class="text-white-50 fw-normal">(@<?= $usernameUser ?>)</small></span>
    </div>

    <div class="nav-group-label">Menu Sales</div>
    <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <a href="registrasi.php" class="active"><i class="bi bi-person-plus-fill"></i><span>Registrasi</span></a>
    <a href="pelanggan.php"><i class="bi bi-people-fill"></i><span>Pelanggan Saya</span></a>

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
        <h1>Registrasi Pelanggan Baru</h1>
        <p class="subtitle">Lengkapi identitas pelanggan, titik lokasi/ODP, paket layanan, dan foto rumah.</p>
      </div>
      <a href="pelanggan.php" class="btn btn-outline-primary btn-sm px-3 py-2 rounded-3 fw-semibold">
        <i class="bi bi-people me-1"></i> Data Pelanggan
      </a>
    </div>

    <?php if ($pesanSukses !== ''): ?>
      <div id="pesan-sukses" class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 rounded-3 mb-4" role="alert">
        <i class="bi bi-check-circle-fill fs-5"></i>
        <div><?= htmlspecialchars($pesanSukses, ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <?php if ($pesanGagal !== ''): ?>
      <div id="pesan-gagal" class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 rounded-3 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div><?= htmlspecialchars($pesanGagal, ENT_QUOTES, 'UTF-8') ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
      </div>
    <?php endif; ?>

    <div class="panel-card">
      <form method="POST" action="../../app/pelanggan/simpan.php" enctype="multipart/form-data" id="formRegistrasi">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfVal, ENT_QUOTES, 'UTF-8') ?>">

        <div class="section-box">
          <div class="section-title">
            <i class="bi bi-person-lines-fill"></i>
            <span>1. Identitas &amp; Lokasi Pelanggan</span>
          </div>

          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label for="nama" class="form-label">Nama pelanggan <span class="text-danger">*</span></label>
              <input type="text" id="nama" name="nama" class="form-control" maxlength="100" placeholder="Nama lengkap sesuai KTP" required>
            </div>

            <div class="col-12 col-md-6">
              <label for="no_hp" class="form-label">Nomor HP / WhatsApp <span class="text-danger">*</span></label>
              <input type="tel" id="no_hp" name="no_hp" class="form-control" placeholder="Contoh: 081234567890" required>
            </div>

            <div class="col-12">
              <label for="alamat" class="form-label">Alamat / Sharelock <span class="text-danger">*</span></label>
              <textarea id="alamat" name="alamat" class="form-control textarea-alamat"
                placeholder="Tulis alamat lengkap, atau tempel tautan share lokasi dari Google Maps" required></textarea>
              <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
                <button type="button" id="btn-lokasi" class="btn-sharelock">
                  <i class="bi bi-geo-alt-fill"></i>
                  <span>Ambil Lokasi Saat Ini (Sharelock)</span>
                </button>
                <a id="lihat-peta" href="#" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-3 d-none">
                  <i class="bi bi-map"></i> Lihat di Google Maps
                </a>
              </div>
            </div>
          </div>
        </div>

        <div class="section-box">
          <div class="section-title">
            <i class="bi bi-diagram-3-fill"></i>
            <span>2. Pilihan Paket &amp; ODP</span>
          </div>

          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label for="id_paket" class="form-label">Paket internet <span class="text-danger">*</span></label>
              <select id="id_paket" name="id_paket" class="form-select" required>
                <option value="">Pilih paket</option>
                <?php if (!empty($daftarPaket)): ?>
                  <?php foreach ($daftarPaket as $paket): ?>
                    <?php
                      $idPkt   = (int) $paket['id_paket'];
                      $namaPkt = htmlspecialchars((string) $paket['nama_paket'], ENT_QUOTES, 'UTF-8');
                      $mbps    = (int) $paket['kecepatan_mbps'];
                      $harga   = number_format((float) $paket['harga_bulanan'], 0, ',', '.');
                    ?>
                    <option value="<?= $idPkt ?>"><?= $namaPkt ?> (<?= $mbps ?> Mbps - Rp <?= $harga ?>/bln)</option>
                  <?php endforeach; ?>
                <?php else: ?>
                  <option value="1">Basic 10 Mbps</option>
                  <option value="2">Standard 20 Mbps</option>
                  <option value="3">Premium 50 Mbps</option>
                <?php endif; ?>
              </select>
            </div>

            <div class="col-12 col-md-6">
              <label for="id_odp" class="form-label">ODP tujuan <span class="text-danger">*</span></label>
              <select id="id_odp" name="id_odp" class="form-select" required>
                <option value="">Pilih ODP</option>
                <?php if (!empty($daftarOdp)): ?>
                  <?php foreach ($daftarOdp as $odp): ?>
                    <?php
                      $idO      = (int) $odp['id_odp'];
                      $namaO    = htmlspecialchars((string) $odp['nama_odp'], ENT_QUOTES, 'UTF-8');
                      $wil      = htmlspecialchars((string) ($odp['wilayah'] ?? ''), ENT_QUOTES, 'UTF-8');
                      $kap      = $odp['kapasitas_port'] !== null ? (int) $odp['kapasitas_port'] : null;
                      $tarik    = $odp['jumlah_tarikan'] !== null ? (int) $odp['jumlah_tarikan'] : 0;
                      $infoPort = $kap !== null ? " [{$tarik}/{$kap} port]" : "";
                    ?>
                    <option value="<?= $idO ?>"><?= $namaO ?><?= $wil !== '' ? " - {$wil}" : "" ?><?= htmlspecialchars($infoPort, ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                <?php else: ?>
                  <option value="1">ODP-KDR-001</option>
                  <option value="2">ODP-KDR-002</option>
                  <option value="3">ODP-KDR-003</option>
                <?php endif; ?>
              </select>
            </div>
          </div>
        </div>

        <div class="section-box">
          <div class="section-title">
            <i class="bi bi-camera-fill"></i>
            <span>3. Dokumentasi Foto Rumah</span>
          </div>

          <label class="upload-dropzone" id="upload-box" for="foto_rumah">
            <i class="bi bi-cloud-arrow-up fs-2 text-primary d-block mb-1"></i>
            <span id="upload-teks" class="fw-semibold d-block">Klik untuk mengunggah foto depan rumah</span>
            <input type="file" id="foto_rumah" name="foto_rumah" accept="image/jpeg,image/png" hidden>
            <img id="preview-foto" src="#" alt="Preview foto depan rumah" class="preview-foto d-none mt-3 mx-auto">
            <div id="info-foto" class="small text-muted mt-2"></div>
          </label>
          <div class="form-text mt-2">Format JPG atau PNG, ukuran maksimal 2 MB.</div>
        </div>

        <div class="action-bar">
          <span class="text-muted small">Pastikan data sudah sesuai sebelum dikirim ke admin.</span>
          <button type="submit" class="btn btn-primary px-4 py-2 rounded-3 fw-semibold" id="btnSubmit">
            <i class="bi bi-send-check-fill me-1"></i> Kirim pengajuan
          </button>
        </div>
      </form>
    </div>
  </main>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  (function () {
    const alamat = document.getElementById('alamat');
    const linkPeta = document.getElementById('lihat-peta');
    const btnLokasi = document.getElementById('btn-lokasi');

    function tampilkanLink() {
      if (!alamat || !linkPeta) return;
      const m = alamat.value.match(/https?:\/\/\S+/);
      if (m) {
        linkPeta.href = m[0];
        linkPeta.classList.remove('d-none');
      } else {
        linkPeta.classList.add('d-none');
      }
    }

    if (btnLokasi && alamat) {
      btnLokasi.addEventListener('click', function () {
        if (!navigator.geolocation) {
          alert('Perangkat tidak mendukung lokasi.');
          return;
        }
        btnLokasi.disabled = true;
        navigator.geolocation.getCurrentPosition(
          function (pos) {
            btnLokasi.disabled = false;
            const url = 'https://www.google.com/maps?q=' + pos.coords.latitude + ',' + pos.coords.longitude;
            alamat.value = (alamat.value.trim() ? alamat.value.trim() + '\n' : '') + url;
            tampilkanLink();
          },
          function () {
            btnLokasi.disabled = false;
            alert('Lokasi tidak bisa diambil. Izinkan akses lokasi di browser, atau tempel tautan Google Maps manual.');
          }
        );
      });
    }

    if (alamat) {
      alamat.addEventListener('input', tampilkanLink);
      tampilkanLink();
    }

    const inputFoto = document.getElementById('foto_rumah');
    const previewFoto = document.getElementById('preview-foto');
    const infoFoto = document.getElementById('info-foto');
    const uploadTeks = document.getElementById('upload-teks');
    const maxBytes = 2 * 1024 * 1024;

    if (inputFoto) {
      inputFoto.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file) {
          if (previewFoto) {
            previewFoto.classList.add('d-none');
            previewFoto.removeAttribute('src');
          }
          if (infoFoto) infoFoto.textContent = '';
          if (uploadTeks) uploadTeks.textContent = 'Klik untuk mengunggah foto depan rumah';
          return;
        }

        const ukuranKb = (file.size / 1024).toFixed(1);
        const terlaluBesar = file.size > maxBytes;
        if (infoFoto) {
          infoFoto.textContent = file.name + ' (' + ukuranKb + ' KB)' + (terlaluBesar ? ' - melebihi 2 MB!' : '');
          infoFoto.classList.toggle('text-danger', terlaluBesar);
          infoFoto.classList.toggle('text-muted', !terlaluBesar);
        }
        if (uploadTeks) {
          uploadTeks.textContent = 'Ganti foto depan rumah';
        }

        if (previewFoto) {
          const reader = new FileReader();
          reader.onload = function (e) {
            previewFoto.src = e.target.result;
            previewFoto.classList.remove('d-none');
          };
          reader.readAsDataURL(file);
        }
      });
    }
  })();
</script>
</body>
</html>