<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Lupa Kata Sandi - InsanNet</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --navy-main: #161f63;
      --navy-dark: #0e1442;
      --pill-bg: rgba(255, 255, 255, 0.13);
      --pill-border: rgba(255, 255, 255, 0.18);
      --ink-title: #0f172a;
      --ink-body: #475569;
      --ink-muted: #64748b;
      --line-soft: #e2e8f0;
      --line-input: #cbd5e1;
      --bg-white: #ffffff;
      --bg-tint: #f8fafc;
      --ring-navy: rgba(22, 31, 99, 0.14);
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    html, body {
      margin: 0;
      padding: 0;
      min-height: 100vh;
      font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      color: var(--ink-title);
      background: var(--bg-white);
      -webkit-font-smoothing: antialiased;
    }

    .page-split {
      display: flex;
      min-height: 100vh;
      width: 100%;
    }

    .brand-col {
      width: 340px;
      flex-shrink: 0;
      background: linear-gradient(175deg, var(--navy-main) 0%, var(--navy-dark) 100%);
      color: #ffffff;
      padding: 36px 32px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .brand-head {
      display: inline-flex;
      align-items: center;
      gap: 9px;
      font-size: 1.2rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      color: #ffffff;
      text-decoration: none;
      margin-bottom: 28px;
    }

    .brand-mark {
      width: 30px;
      height: 30px;
      border-radius: 8px;
      background: var(--pill-bg);
      border: 1px solid var(--pill-border);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.9rem;
      color: #93c5fd;
    }

    .brand-title {
      font-size: 1.85rem;
      font-weight: 800;
      line-height: 1.16;
      letter-spacing: -0.025em;
      margin: 0 0 12px;
      color: #ffffff;
    }

    .brand-desc {
      font-size: 0.88rem;
      line-height: 1.55;
      color: rgba(255, 255, 255, 0.78);
      margin: 0 0 22px;
    }

    .role-row {
      display: flex;
      align-items: center;
      gap: 7px;
      flex-wrap: wrap;
    }

    .role-chip {
      font-size: 0.76rem;
      font-weight: 600;
      color: #ffffff;
      background: var(--pill-bg);
      border: 1px solid var(--pill-border);
      padding: 5px 13px;
      border-radius: 999px;
    }

    .brand-foot {
      font-size: 0.78rem;
      color: rgba(255, 255, 255, 0.65);
    }

    .form-col {
      flex: 1;
      min-width: 0;
      background: var(--bg-white);
      padding: 40px 52px;
      display: flex;
      align-items: flex-start;
      justify-content: flex-start;
    }

    .form-panel {
      width: 100%;
      max-width: 440px;
      padding-top: 8px;
    }

    .back-link {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 0.84rem;
      font-weight: 600;
      color: var(--ink-body);
      text-decoration: none;
      margin-bottom: 18px;
      transition: color 0.15s ease;
    }

    .back-link:hover {
      color: var(--navy-main);
    }

    .form-title {
      font-size: 1.75rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      color: var(--ink-title);
      margin: 0 0 6px;
    }

    .form-desc {
      font-size: 0.89rem;
      line-height: 1.52;
      color: var(--ink-muted);
      margin: 0 0 22px;
    }

    .field-label {
      display: block;
      font-size: 0.83rem;
      font-weight: 700;
      color: var(--ink-title);
      margin-bottom: 6px;
    }

    .field-wrap {
      position: relative;
      margin-bottom: 14px;
    }

    .field-icon {
      position: absolute;
      left: 13px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--ink-muted);
      font-size: 0.95rem;
      pointer-events: none;
    }

    .field-input {
      width: 100%;
      height: 44px;
      padding: 8px 13px 8px 38px;
      font-size: 0.9rem;
      color: var(--ink-title);
      background: var(--bg-white);
      border: 1px solid var(--line-input);
      border-radius: 9px;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .field-input:focus {
      outline: none;
      border-color: var(--navy-main);
      box-shadow: 0 0 0 3px var(--ring-navy);
    }

    .btn-submit {
      width: 100%;
      height: 44px;
      border: none;
      border-radius: 9px;
      background: var(--navy-main);
      color: #ffffff;
      font-size: 0.9rem;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      cursor: pointer;
      transition: background 0.15s ease, transform 0.1s ease;
    }

    .btn-submit:hover {
      background: var(--navy-dark);
    }

    .btn-submit:active {
      transform: translateY(1px);
    }

    .help-strip {
      margin-top: 14px;
      padding: 10px 12px;
      border-radius: 9px;
      background: var(--bg-tint);
      border: 1px solid var(--line-soft);
      font-size: 0.8rem;
      color: var(--ink-muted);
      text-align: center;
    }

    @media (max-width: 900px) {
      .page-split {
        flex-direction: column;
      }

      .brand-col {
        width: 100%;
        padding: 24px 20px;
        gap: 20px;
      }

      .brand-title {
        font-size: 1.55rem;
      }

      .form-col {
        padding: 28px 20px 36px;
      }

      .form-title {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
<div class="page-split">
  <aside class="brand-col">
    <div>
      <a href="login.php" class="brand-head">
        <span class="brand-mark"><i class="bi bi-shield-lock-fill"></i></span>
        <span>InsanNet</span>
      </a>
      <h1 class="brand-title">Sistem informasi pelanggan dan layanan internet</h1>
      <p class="brand-desc">Kelola pelanggan, jadwal pekerjaan, dan tagihan dalam satu tempat.</p>
      <div class="role-row">
        <span class="role-chip">Admin</span>
        <span class="role-chip">Sales</span>
        <span class="role-chip">Teknisi</span>
      </div>
    </div>
    <div class="brand-foot">&copy; InsanNet</div>
  </aside>

  <main class="form-col">
    <div class="form-panel">
      <a href="login.php" class="back-link">
        <i class="bi bi-arrow-left"></i>
        <span>Kembali ke halaman masuk</span>
      </a>

      <h2 class="form-title">Lupa kata sandi?</h2>
      <p class="form-desc">Masukkan username atau email akun Anda. Kami akan mengirimkan tautan untuk mengatur ulang kata sandi.</p>

      <form method="POST" action="../app/auth/proses_lupa_sandi.php">
        <label for="identitas" class="field-label">Username atau email</label>
        <div class="field-wrap">
          <i class="bi bi-person field-icon"></i>
          <input type="text" id="identitas" name="identitas" class="field-input"
                 placeholder="Masukkan username atau email" autocomplete="username" required>
        </div>

        <button type="submit" class="btn-submit">
          <i class="bi bi-send"></i>
          <span>Kirim tautan atur ulang</span>
        </button>
      </form>

      <div id="pesan-sukses" class="alert alert-success mt-3 mb-0 d-none rounded-3 small" role="status">
        Jika akun ditemukan, tautan atur ulang telah dikirim. Periksa kotak masuk dan folder spam.
      </div>

      <div class="help-strip">
        Tidak menerima tautan? Hubungi admin InsanNet.
      </div>
    </div>
  </main>
</div>

<script>
  if (new URLSearchParams(location.search).has('sent')) {
    document.getElementById('pesan-sukses').classList.remove('d-none');
  }
</script>
</body>
</html>