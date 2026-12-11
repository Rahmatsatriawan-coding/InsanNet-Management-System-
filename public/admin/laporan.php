<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/tagihan/query.php';

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$rp = fn($v) => 'Rp' . number_format((float)$v, 0, ',', '.');
$periodeAktif = $_GET['periode'] ?? date('Y-m');

// Rekap tunggakan: tagihan berstatus terlambat pada periode ini
$tunggakan = array_values(array_filter(
  $daftarTagihanPeriode,
  fn($t) => $t['status_tagihan'] === 'terlambat'
));
$totalTunggakan = array_sum(array_map(fn($t) => (float)$t['jumlah_tagihan'], $tunggakan));
$belumLunas = $laporanBulanan['total_nominal_tagihan'] - $laporanBulanan['total_pembayaran'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Laporan Keuangan - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/teknisi.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales wrap-lebar">
    <div class="head">Admin: Laporan Keuangan</div>
    <div class="body">

      <nav class="menu-sales">
        <a href="dashboard.php">Dashboard</a>
        <a href="tagihan.php?periode=<?= $e($periodeAktif) ?>">Tagihan</a>
        <a href="laporan.php" class="active">Laporan</a>
      </nav>

      <form method="GET" class="d-flex gap-2 align-items-end mb-3 flex-wrap">
        <div>
          <label for="periode" class="lbl">Periode</label>
          <input type="month" id="periode" name="periode" class="form-control" style="height:44px"
                 value="<?= $e($periodeAktif) ?>" required>
        </div>
        <button type="submit" class="btn-mini btn-mini-biru" style="height:44px">Tampilkan</button>
      </form>

      <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
          <div class="kartu-angka">
            <div class="label">Total tagihan</div>
            <div class="nilai nilai-biru"><?= $rp($laporanBulanan['total_nominal_tagihan']) ?></div>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <div class="kartu-angka">
            <div class="label">Sudah dibayar</div>
            <div class="nilai nilai-hijau"><?= $rp($laporanBulanan['total_pembayaran']) ?></div>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <div class="kartu-angka">
            <div class="label">Belum lunas</div>
            <div class="nilai" style="color:#a12a1a"><?= $rp(max(0, $belumLunas)) ?></div>
          </div>
        </div>
      </div>

      <div class="mb-4 small text-muted">
        <?= (int)$laporanBulanan['jumlah_lunas'] ?> lunas,
        <?= (int)$laporanBulanan['jumlah_belum_bayar'] ?> belum dibayar,
        <?= (int)$laporanBulanan['jumlah_menunggak'] ?> menunggak
        dari <?= (int)$laporanBulanan['total_tagihan'] ?> tagihan.
      </div>

      <h6 class="fw-bold">Rekap tunggakan</h6>
      <div class="tabel-box">
        <table class="tabel-pelanggan">
          <thead>
            <tr><th>Pelanggan</th><th>Invoice</th><th>Jatuh tempo</th><th>Jumlah</th></tr>
          </thead>
          <tbody>
            <?php if (empty($tunggakan)): ?>
              <tr><td colspan="4" class="text-center text-muted">Tidak ada tunggakan pada periode ini.</td></tr>
            <?php else: foreach ($tunggakan as $t): ?>
              <tr>
                <td><?= $e($t['nama_pelanggan']) ?></td>
                <td><?= $e($t['no_invoice']) ?></td>
                <td><?= $e(format_tanggal_tagihan_id((string)$t['jatuh_tempo'])) ?></td>
                <td><?= $rp($t['jumlah_tagihan']) ?></td>
              </tr>
            <?php endforeach; ?>
              <tr class="fw-bold">
                <td colspan="3">Total tunggakan</td>
                <td><?= $rp($totalTunggakan) ?></td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

    </div>
  </div>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>