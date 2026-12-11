<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('sales');
require_once __DIR__ . '/../../app/pelanggan/query.php';

$namaUser = htmlspecialchars($_SESSION['user']['nama_lengkap'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pelanggan Saya - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales wrap-lebar">
    <div class="head">Sales: Pelanggan Saya</div>
    <div class="body">

      <nav class="menu-sales">
        <a href="dashboard.php">Dashboard</a>
        <a href="registrasi.php">Registrasi</a>
        <a href="pelanggan.php" class="active">Pelanggan Saya</a>
      </nav>

      <div class="tabel-box">
        <table class="tabel-pelanggan">
          <thead>
            <tr>
              <th>Nama</th>
              <th>No HP</th>
              <th>Paket</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($daftarPelanggan)): ?>
              <tr><td colspan="4" class="text-center text-muted">Belum ada pelanggan.</td></tr>
            <?php else: foreach ($daftarPelanggan as $row): ?>
              <tr>
                <td><?= htmlspecialchars($row['nama'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($row['no_hp'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($row['nama_paket'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td><span class="badge-s s-<?= htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars(ucfirst($row['status']), ENT_QUOTES, 'UTF-8') ?></span></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

    </div>
  </div>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>