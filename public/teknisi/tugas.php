<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('teknisi');
require_once __DIR__ . '/../../app/teknisi/query.php';

$namaUser = htmlspecialchars($_SESSION['user']['nama_lengkap'], ENT_QUOTES, 'UTF-8');
$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tugas Hari Ini - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="../assets/css/sales.css" rel="stylesheet">
  <link href="../assets/css/teknisi.css" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
  <div class="card-sales">
    <div class="head">Teknisi: Tugas Hari Ini</div>
    <div class="body">

      <div id="pesan-sukses" class="alert alert-success d-none">Status tugas berhasil diperbarui.</div>
      <div id="pesan-gagal" class="alert alert-danger d-none">Gagal memperbarui tugas. Coba lagi.</div>

      <?php if (empty($daftarTugas)): ?>
        <div class="text-center text-muted py-4">Belum ada tugas.</div>
      <?php else: foreach ($daftarTugas as $t): ?>
        <div class="tugas-item">
          <div class="tugas-atas">
            <div>
              <strong><?= $e(ucfirst($t['jenis_tiket'])) ?></strong>
              <span class="nama"><?= $e($t['nama_pelanggan']) ?></span>
            </div>
            <span class="badge-status badge-<?= $e($t['status_tiket']) ?>"><?= $e(ucfirst($t['status_tiket'])) ?></span>
          </div>

          <div class="tugas-info">
            <div><?= $e($t['alamat']) ?></div>
            <div>Jadwal: <?= $e($t['jadwal'] ?? '-') ?></div>
            <?php if (!empty($t['keluhan'])): ?>
              <div>Keluhan: <?= $e($t['keluhan']) ?></div>
            <?php endif; ?>
          </div>

          <?php if ($t['status_tiket'] !== 'completed'): ?>
            <div class="tugas-aksi">
              <?php if ($t['status_tiket'] !== 'process'): ?>
                <form method="POST" action="../../app/teknisi/status_tiket.php">
                  <input type="hidden" name="csrf_token" value="<?= $e(csrf_token()) ?>">
                  <input type="hidden" name="id_tiket" value="<?= (int)$t['id_tiket'] ?>">
                  <input type="hidden" name="status" value="process">
                  <button type="submit" class="btn-mini btn-mini-biru">Proses</button>
                </form>
              <?php endif; ?>

              <?php if ($t['status_tiket'] === 'process'): ?>
                <form method="POST" action="../../app/teknisi/status_tiket.php">
                  <input type="hidden" name="id_tiket" value="<?= (int)$t['id_tiket'] ?>">
                  <input type="hidden" name="status" value="pending">
                  <button type="submit" class="btn-mini">Tunda</button>
                </form>

                <?php if (empty($t['id_laporan'])): ?>
                  <a class="btn-mini" href="data_teknis.php?id_tiket=<?= (int)$t['id_tiket'] ?>">Isi data teknis</a>
                <?php endif; ?>

                <form method="POST" action="../../app/teknisi/status_tiket.php">
                  <input type="hidden" name="id_tiket" value="<?= (int)$t['id_tiket'] ?>">
                  <input type="hidden" name="status" value="completed">
                  <button type="submit" class="btn-mini btn-mini-hijau">Selesai</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; endif; ?>

    </div>
  </div>

  <script>
    const status = new URLSearchParams(location.search).get('status');
    const pesan = {
      report_required: 'Isi data teknis dulu sebelum menyelesaikan tugas.',
      already_completed: 'Tugas ini sudah selesai.',
      not_found: 'Tugas tidak ditemukan.',
      duplicate_report: 'Data teknis tiket ini sudah pernah diisi.',
      upload_too_large: 'Foto terlalu besar. Maksimal 2 MB.',
      upload_invalid_type: 'Format foto harus JPG atau PNG.',
      upload_error: 'Foto gagal diunggah. Coba lagi.',
      invalid: 'Data tidak valid. Periksa redaman (-40 sampai 0).'
      };
        if (status === 'success') {
        document.getElementById('pesan-sukses').classList.remove('d-none');
        } 
          else if (status) {
          const el = document.getElementById('pesan-gagal');
            el.textContent = pesan[status] || 'Gagal memperbarui tugas. Coba lagi.';
            el.classList.remove('d-none');
        }
  </script>
  <script src="../assets/js/app.js" defer></script>
</body>
</html>