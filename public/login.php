<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk - InsanNet</title>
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
      <h2>Masuk</h2>
      <p class="sub fw-semibold">Gunakan akun yang diberikan admin.</p>

      <div id="pesan-error" class="alert alert-danger d-none">
        Username atau kata sandi salah.
      </div>

      <form method="POST" action="../app/auth/proses_login.php">
        <label for="username" class="form-label">Username atau email</label>
        <input type="text" id="username" name="username" class="form-control mb-3" required>

        <label for="password" class="form-label">Kata sandi</label>
        <input type="password" id="password" name="password" class="form-control mb-3" required>

        <div class="d-flex justify-content-between mb-3">
          <label><input type="checkbox" name="remember" class="form-check-input"> Ingat saya</label>
          <a href="lupa-sandi.php">Lupa kata sandi?</a>
        </div>

        <button type="submit" class="btn btn-primary w-100">Masuk</button>
      </form>

      <p class="note">Sebelum masuk, pastikan Anda memiliki akun yang valid.</p>
    </div>
  </main>
</div>

<script>
  if (new URLSearchParams(location.search).has('error')) {
    document.getElementById('pesan-error').classList.remove('d-none');
  }
</script>
  <script src="assets/js/app.js" defer></script>
</body>
</html>