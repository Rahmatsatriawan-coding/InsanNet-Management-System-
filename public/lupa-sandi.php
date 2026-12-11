<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Lupa Kata Sandi - InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="assets/css/auth.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrap">
  <aside class="auth-side">
    <div class="brand">InsanNet</div>
    <div>
      <h1>Sistem informasi pelanggan dan layanan internet</h1>
      <p>Kelola pelanggan, jadwal pekerjaan, dan tagihan dalam satu tempat.</p>
      <span class="chip">Admin</span>
      <span class="chip">Sales</span>
      <span class="chip">Teknisi</span>
    </div>
    <small>&copy; InsanNet</small>
  </aside>

  <main class="auth-main">
    <div class="auth-box">
      <a href="login.php">&larr; Kembali ke halaman masuk</a>
      <h2 class="mt-4">Lupa kata sandi?</h2>
      <p class="sub">Masukkan username atau email akunmu. Kami akan mengirim tautan untuk mengatur ulang kata sandi.</p>

      <form method="POST" action="#">
        <label for="identitas" class="form-label">Username atau email</label>
        <input type="text" id="identitas" name="identitas" class="form-control mb-3" required>
        <button type="submit" class="btn btn-primary w-100">Kirim tautan atur ulang</button>
      </form>

      <div id="pesan-sukses" class="alert alert-success mt-3 d-none">
        Jika akun ditemukan, tautan atur ulang telah dikirim.<br>
        Periksa kotak masuk dan folder spam.
      </div>

      <p class="note">Tidak menerima tautan? Hubungi admin InsanNet.</p>
    </div>
  </main>
</div>

<script>
  if (new URLSearchParams(location.search).has('sent')) {
    document.getElementById('pesan-sukses').classList.remove('d-none');
  }
</script>
  <script src="assets/js/app.js" defer></script>
</body>
</html>