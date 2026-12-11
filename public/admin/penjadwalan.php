<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');

$namaUser = htmlspecialchars($_SESSION['user']['nama_lengkap'], ENT_QUOTES, 'UTF-8');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// DATA CONTOH: ganti dengan variabel dari BE
$daftarPelanggan = [
  ['id_pelanggan' => 1, 'nama_lengkap' => 'Nama pelanggan'],
];
$daftarTeknisi = [
  ['id_pengguna' => 1, 'nama_lengkap' => 'Nama teknisi'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penjadwalan Tiket - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales">
    <div class="head">Admin: Penjadwalan Tiket</div>
    <div class="body">

      <nav class="menu-sales">
        <a href="dashboard.php">Dashboard</a>
        <a href="persetujuan.php">Persetujuan</a>
        <a href="penjadwalan.php" class="active">Penjadwalan</a>
      </nav>

      <div id="pesan-sukses" class="alert alert-success d-none">Tiket berhasil dijadwalkan.</div>
      <div id="pesan-gagal" class="alert alert-danger d-none">Gagal membuat tiket. Periksa data lalu coba lagi.</div>

      <form method="POST" action="../../app/admin/tiket_simpan.php">
        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">

        <label for="id_pelanggan" class="lbl">Pelanggan</label>
        <select id="id_pelanggan" name="id_pelanggan" class="form-select mb-3" required>
          <option value="">Pilih pelanggan</option>
          <?php foreach ($daftarPelanggan as $p): ?>
            <option value="<?= (int)$p['id_pelanggan'] ?>"><?= $e($p['nama_lengkap']) ?></option>
          <?php endforeach; ?>
        </select>

        <label for="jenis" class="lbl">Jenis tiket</label>
        <select id="jenis" name="jenis" class="form-select mb-3" required>
          <option value="">Pilih jenis</option>
          <option value="survei">Survei</option>
          <option value="instalasi">Instalasi</option>
          <option value="perbaikan">Perbaikan</option>
        </select>

        <label for="id_petugas" class="lbl">Teknisi</label>
        <select id="id_petugas" name="id_petugas" class="form-select mb-3" required>
          <option value="">Pilih teknisi</option>
          <?php foreach ($daftarTeknisi as $t): ?>
            <option value="<?= (int)$t['id_pengguna'] ?>"><?= $e($t['nama_lengkap']) ?></option>
          <?php endforeach; ?>
        </select>

        <label for="tanggal" class="lbl">Tanggal pelaksanaan</label>
        <input type="date" id="tanggal" name="tanggal_pelaksanaan" class="form-control" required>

        <label for="keluhan" class="lbl">Keluhan</label>
        <textarea id="keluhan" name="keluhan" class="form-control" style="height:100px"></textarea>

        <button type="submit" class="btn-kirim">Simpan jadwal</button>
      </form>

    </div>
  </div>

  <script>
    const status = new URLSearchParams(location.search).get('status');
    if (status === 'success') {
      document.getElementById('pesan-sukses').classList.remove('d-none');
    } else if (status) {
      document.getElementById('pesan-gagal').classList.remove('d-none');
    }
  </script>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>