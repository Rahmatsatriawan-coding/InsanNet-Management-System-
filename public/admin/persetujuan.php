<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');

$namaUser = htmlspecialchars($_SESSION['user']['nama_lengkap'], ENT_QUOTES, 'UTF-8');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

// DATA CONTOH: ganti dengan variabel dari BE (pelanggan berstatus 'pengajuan')
$daftarPengajuan = [
  ['id_pelanggan' => 1, 'nama_lengkap' => 'Nama pelanggan', 'no_hp_wa' => '08xxxxxxxxxx',
   'alamat' => 'Alamat pelanggan', 'nama_paket' => 'Basic 10 Mbps', 'nama_odp' => 'ODP-KDR-001'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Persetujuan Pengajuan - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/teknisi.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales wrap-lebar">
    <div class="head">Admin: Persetujuan Pengajuan</div>
    <div class="body">

      <nav class="menu-sales">
        <a href="dashboard.php">Dashboard</a>
        <a href="persetujuan.php" class="active">Persetujuan</a>
        <a href="penjadwalan.php">Penjadwalan</a>
      </nav>

      <div id="pesan-sukses" class="alert alert-success d-none">Pengajuan berhasil diproses.</div>
      <div id="pesan-gagal" class="alert alert-danger d-none">Gagal memproses pengajuan. Coba lagi.</div>

      <div class="tabel-box">
        <table class="tabel-pelanggan">
          <thead>
            <tr><th>Nama</th><th>No HP</th><th>Alamat</th><th>Paket</th><th>ODP</th><th>Aksi</th></tr>
          </thead>
          <tbody>
            <?php if (empty($daftarPengajuan)): ?>
              <tr><td colspan="6" class="text-center text-muted">Tidak ada pengajuan.</td></tr>
            <?php else: foreach ($daftarPengajuan as $p): ?>
              <tr>
                <td><?= $e($p['nama_lengkap']) ?></td>
                <td><?= $e($p['no_hp_wa']) ?></td>
                <td><?= $e($p['alamat']) ?></td>
                <td><?= $e($p['nama_paket']) ?></td>
                <td><?= $e($p['nama_odp']) ?></td>
                <td>
                  <div class="tugas-aksi">
                    <form method="POST" action="../../app/admin/persetujuan_proses.php">
                      <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                      <input type="hidden" name="id_pelanggan" value="<?= (int)$p['id_pelanggan'] ?>">
                      <input type="hidden" name="aksi" value="setujui">
                      <button type="submit" class="btn-mini btn-mini-hijau">Setujui</button>
                    </form>
                    <form method="POST" action="../../app/admin/persetujuan_proses.php"
                          onsubmit="return confirm('Yakin menolak pengajuan ini?')">
                      <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                      <input type="hidden" name="id_pelanggan" value="<?= (int)$p['id_pelanggan'] ?>">
                      <input type="hidden" name="aksi" value="tolak">
                      <button type="submit" class="btn-mini">Tolak</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

    </div>
  </div>

  <script>
    const status = new URLSearchParams(location.search).get('status');
    const pesan = {
      invalid: 'Data tidak valid.',
      not_found: 'Pelanggan tidak ditemukan.',
      error: 'Terjadi kesalahan. Coba lagi.'
    };
    if (status === 'success') {
      document.getElementById('pesan-sukses').classList.remove('d-none');
    } else if (status) {
      const el = document.getElementById('pesan-gagal');
      el.textContent = pesan[status] || 'Gagal memproses pengajuan. Coba lagi.';
      el.classList.remove('d-none');
    }
  </script>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>