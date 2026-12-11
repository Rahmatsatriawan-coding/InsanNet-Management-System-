<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/tagihan/query.php';

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$periodeAktif = $_GET['periode'] ?? date('Y-m');
$label = ['lunas' => 'Lunas', 'belum_bayar' => 'Belum dibayar', 'terlambat' => 'Menunggak'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tagihan - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/teknisi.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales wrap-lebar">
    <div class="head">Admin: Tagihan</div>
    <div class="body">

      <nav class="menu-sales">
        <a href="dashboard.php">Dashboard</a>
        <a href="tagihan.php" class="active">Tagihan</a>
        <a href="laporan.php?periode=<?= $e($periodeAktif) ?>">Laporan</a>
      </nav>

      <form method="GET" class="d-flex gap-2 align-items-end mb-3 flex-wrap">
        <div>
          <label for="periode" class="lbl">Periode</label>
          <input type="month" id="periode" name="periode" class="form-control" style="height:44px"
                 value="<?= $e($periodeAktif) ?>" required>
        </div>
        <button type="submit" class="btn-mini btn-mini-biru" style="height:44px">Tampilkan</button>
      </form>

      <div class="tabel-box">
        <table class="tabel-pelanggan">
          <thead>
            <tr><th>Nama</th><th>Invoice</th><th>Jumlah</th><th>Jatuh tempo</th><th>Status</th><th>Aksi</th></tr>
          </thead>
          <tbody>
            <?php if (empty($daftarTagihanPeriode)): ?>
              <tr><td colspan="6" class="text-center text-muted">Belum ada tagihan pada periode ini.</td></tr>
            <?php else: foreach ($daftarTagihanPeriode as $t): ?>
              <tr>
                <td><?= $e($t['nama_pelanggan']) ?></td>
                <td><?= $e($t['no_invoice']) ?></td>
                <td>Rp<?= number_format((float)$t['jumlah_tagihan'], 0, ',', '.') ?></td>
                <td><?= $e(format_tanggal_tagihan_id((string)$t['jatuh_tempo'])) ?></td>
                <td><span class="badge-s s-<?= $e($t['status_tagihan']) ?>"><?= $e($label[$t['status_tagihan']] ?? $t['status_tagihan']) ?></span></td>
                <td>
                  <div class="tugas-aksi">
                    <a class="btn-mini" href="invoice.php?id_tagihan=<?= (int)$t['id_tagihan'] ?>">Invoice</a>
                    <?php if ($t['status_tagihan'] !== 'lunas'): ?>
                      <form method="POST" action="../../app/tagihan/konfirmasi_bayar.php"
                            onsubmit="return confirm('Tandai tagihan ini sebagai lunas?')">
                        <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                        <input type="hidden" name="id_tagihan" value="<?= (int)$t['id_tagihan'] ?>">
                        <input type="hidden" name="jumlah_bayar" value="<?= $e(number_format((float)$t['jumlah_tagihan'], 2, '.', '')) ?>">
                        <button type="submit" class="btn-mini btn-mini-hijau">Tandai lunas</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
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