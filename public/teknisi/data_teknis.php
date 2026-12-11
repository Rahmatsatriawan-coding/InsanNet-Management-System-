<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('teknisi');
require_once __DIR__ . '/../../app/teknisi/query.php';

$namaUser = htmlspecialchars($_SESSION['user']['nama_lengkap'], ENT_QUOTES, 'UTF-8');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$idTiket = filter_var($_GET['id_tiket'] ?? null, FILTER_VALIDATE_INT);
if (!$idTiket || $idTiket < 1) {
  http_response_code(400);
  exit('400 - ID tiket tidak valid.');
}

$tiket = null;
foreach ($daftarTugas as $t) {
  if ((int)$t['id_tiket'] === $idTiket) { $tiket = $t; break; }
}
if (!$tiket) {
  http_response_code(403);
  exit('403 - Anda tidak memiliki akses ke tiket ini.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data Teknis - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/teknisi.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales">
    <div class="head">Teknisi: Data Teknis</div>
    <div class="body">

      <div class="tugas-item">
        <strong><?= $e(ucfirst($tiket['jenis_tiket'])) ?></strong>
        <span class="nama"><?= $e($tiket['nama_pelanggan']) ?></span>
        <div class="tugas-info"><?= $e($tiket['alamat']) ?></div>
      </div>

      <?php if (!empty($tiket['id_laporan'])): ?>
        <div class="alert alert-info">Data teknis tiket ini sudah diisi.</div>
        <a class="btn-mini" href="tugas.php">Kembali ke tugas</a>
      <?php else: ?>
      <form method="POST" action="../../app/teknisi/laporan_simpan.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
        <input type="hidden" name="id_tiket" value="<?= (int)$tiket['id_tiket'] ?>">

        <label for="redaman" class="lbl">Redaman kabel (dBm)</label>
        <input type="number" id="redaman" name="redaman_dbm" class="form-control"
               min="-40" max="0" step="0.01" placeholder="-40 sampai 0" required>

        <label for="port" class="lbl">Nomor port ODP</label>
        <input type="text" id="port" name="port_odp" class="form-control" maxlength="10" required>

        <label for="sn" class="lbl">Serial number ONU</label>
        <input type="text" id="sn" name="sn_onu" class="form-control" maxlength="50" required>

        <label class="upload-box">
          Unggah foto modem
          <input type="file" name="foto_modem" accept="image/jpeg,image/png" required hidden>
        </label>
        <label class="upload-box">
          Unggah foto speedtest
          <input type="file" name="foto_speedtest" accept="image/jpeg,image/png" required hidden>
        </label>
        <div class="petunjuk mb-3">Format JPG atau PNG, maksimal 2 MB per foto.</div>

        <button type="submit" class="btn-kirim">Simpan data teknis</button>
      </form>
      <?php endif; ?>

    </div>
  </div>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>