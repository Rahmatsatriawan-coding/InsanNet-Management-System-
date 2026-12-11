<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');
require_once __DIR__ . '/../../app/tagihan/query.php';

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$label = ['lunas' => 'Lunas', 'belum_bayar' => 'Belum dibayar', 'terlambat' => 'Menunggak'];

if ($detailTagihan === null) {
  http_response_code(404);
  exit('404 - Tagihan tidak ditemukan.');
}
$d = $detailTagihan;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Invoice <?= $e($d['no_invoice']) ?> - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/teknisi.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales">
    <div class="head">Invoice</div>
    <div class="body">

      <div class="aksi-invoice no-print">
        <a class="btn-mini" href="tagihan.php?periode=<?= $e($d['periode']) ?>">&larr; Kembali</a>
        <button type="button" class="btn-mini btn-mini-biru" onclick="window.print()">Cetak</button>
        <?php if ($linkWa !== null): ?>
          <a class="btn-mini btn-mini-hijau" href="<?= $e($linkWa) ?>" target="_blank" rel="noopener">Kirim via WhatsApp</a>
        <?php else: ?>
          <span class="text-muted small">Nomor WhatsApp pelanggan tidak valid.</span>
        <?php endif; ?>
      </div>

      <div class="invoice-judul">
        <strong>InsanNet</strong>
        <div>No. Invoice: <?= $e($d['no_invoice']) ?></div>
      </div>

      <table class="invoice-tabel">
        <tr><td>Pelanggan</td><td><?= $e($d['nama_pelanggan']) ?></td></tr>
        <tr><td>No. WhatsApp</td><td><?= $e($d['no_hp_wa']) ?></td></tr>
        <tr><td>Alamat</td><td><?= $e($d['alamat']) ?></td></tr>
        <tr><td>Paket</td><td><?= $e($d['nama_paket']) ?> (<?= (int)$d['kecepatan_mbps'] ?> Mbps)</td></tr>
        <tr><td>Periode</td><td><?= $e(format_periode_tagihan_id((string)$d['periode'])) ?></td></tr>
        <tr><td>Jatuh tempo</td><td><?= $e(format_tanggal_tagihan_id((string)$d['jatuh_tempo'])) ?></td></tr>
        <tr><td>Status</td><td><span class="badge-s s-<?= $e($d['status_tagihan']) ?>"><?= $e($label[$d['status_tagihan']] ?? $d['status_tagihan']) ?></span></td></tr>
        <tr class="invoice-total"><td>Total</td><td>Rp<?= number_format((float)$d['jumlah_tagihan'], 0, ',', '.') ?></td></tr>
      </table>

    </div>
  </div>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>