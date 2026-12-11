<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('sales');
require_once __DIR__ . '/../../app/tagihan/query.php';

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$label = ['lunas' => 'Lunas', 'belum_bayar' => 'Belum dibayar', 'terlambat' => 'Menunggak'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tagihan Pelanggan - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales wrap-lebar">
    <div class="head">Sales: Tagihan Pelanggan</div>
    <div class="body">

      <nav class="menu-sales">
        <a href="dashboard.php">Dashboard</a>
        <a href="registrasi.php">Registrasi</a>
        <a href="pelanggan.php">Pelanggan Saya</a>
        <a href="tagihan.php" class="active">Tagihan</a>
      </nav>

      <div class="tabel-box">
        <table class="tabel-pelanggan">
          <thead>
            <tr><th>Pelanggan</th><th>Periode</th><th>Paket</th><th>Jumlah</th><th>Jatuh tempo</th><th>Status</th></tr>
          </thead>
          <tbody>
            <?php if (empty($daftarTagihanSales)): ?>
              <tr><td colspan="6" class="text-center text-muted">Belum ada tagihan.</td></tr>
            <?php else: foreach ($daftarTagihanSales as $t): ?>
              <tr>
                <td><?= $e($t['nama_pelanggan']) ?></td>
                <td><?= $e(format_periode_tagihan_id((string)$t['periode'])) ?></td>
                <td><?= $e($t['nama_paket']) ?></td>
                <td>Rp<?= number_format((float)$t['jumlah_tagihan'], 0, ',', '.') ?></td>
                <td><?= $e(format_tanggal_tagihan_id((string)$t['jatuh_tempo'])) ?></td>
                <td><span class="badge-s s-<?= $e($t['status_tagihan']) ?>"><?= $e($label[$t['status_tagihan']] ?? $t['status_tagihan']) ?></span></td>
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