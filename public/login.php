<?php
require_once __DIR__ . '/../app/includes/auth.php';

// Sudah login: langsung ke dashboard sesuai peran
if (sudah_login()) {
    $tujuan = [
        'admin'   => 'admin/dashboard.php',
        'sales'   => 'sales/dashboard.php',
        'teknisi' => file_exists(__DIR__ . '/teknisi/dashboard.php')
            ? 'teknisi/dashboard.php'
            : 'teknisi/tugas.php',
    ];
    $peran = $_SESSION['user']['peran'] ?? '';
    header('Location: ' . ($tujuan[$peran] ?? 'login.php'));
    exit;
}
$pesan     = '';
$tipePesan = 'info';

if (isset($_GET['error'])) {
    $pesan     = 'Nama pengguna atau kata sandi salah, atau akun sedang tidak aktif.';
    $tipePesan = 'danger';
} elseif (isset($_GET['logout'])) {
    $pesan     = 'Anda sudah keluar dari sesi.';
    $tipePesan = 'success';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk — InsanNet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --insan-navy: #1b2559;
      --insan-indigo: #2d3a8c;
      --insan-accent: #3b82f6;
      --insan-bg: #eef2f7;
    }

    body {
      min-height: 100vh;
      margin: 0;
      background:
        radial-gradient(circle at 12% 18%, rgba(59, 130, 246, 0.14), transparent 42%),
        radial-gradient(circle at 88% 82%, rgba(45, 58, 140, 0.14), transparent 45%),
        var(--insan-bg);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    .login-shell {
      width: 100%;
      max-width: 920px;
      background: #ffffff;
      border-radius: 20px;
      overflow: hidden;
      box-shadow: 0 22px 50px rgba(27, 37, 89, 0.12);
      border: 1px solid rgba(27, 37, 89, 0.06);
    }

    .brand-panel {
      background: linear-gradient(155deg, var(--insan-navy) 0%, var(--insan-indigo) 62%, #1e40af 100%);
      color: #ffffff;
      padding: 40px 36px;
      position: relative;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }

    .brand-panel::after {
      content: "";
      position: absolute;
      width: 240px;
      height: 240px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.06);
      right: -70px;
      bottom: -70px;
      pointer-events: none;
    }

    .brand-badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.2);
      border-radius: 999px;
      padding: 6px 14px;
      font-size: 0.8rem;
      font-weight: 500;
      width: fit-content;
    }

    .brand-title {
      font-size: 1.9rem;
      font-weight: 700;
      letter-spacing: -0.02em;
      margin-top: 20px;
      margin-bottom: 10px;
    }

    .brand-desc {
      color: rgba(255, 255, 255, 0.82);
      font-size: 0.95rem;
      line-height: 1.6;
      margin-bottom: 24px;
    }

    .role-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(255, 255, 255, 0.1);
      border-radius: 10px;
      padding: 8px 12px;
      font-size: 0.82rem;
      color: #f1f5f9;
    }

    .form-panel {
      padding: 40px 36px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .form-control {
      padding: 11px 14px;
      border-radius: 10px;
      border-color: #cbd5e1;
      font-size: 0.95rem;
    }

    .form-control:focus {
      border-color: var(--insan-indigo);
      box-shadow: 0 0 0 0.2rem rgba(45, 58, 140, 0.15);
    }

    .input-group-text {
      background: #f8fafc;
      border-color: #cbd5e1;
      border-radius: 10px;
      color: #475569;
    }

    .btn-login {
      background: var(--insan-indigo);
      border: none;
      border-radius: 10px;
      padding: 12px 16px;
      font-weight: 600;
      font-size: 0.96rem;
      transition: transform 0.15s ease, background-color 0.2s ease, box-shadow 0.2s ease;
    }

    .btn-login:hover,
    .btn-login:focus {
      background: var(--insan-navy);
      box-shadow: 0 10px 20px rgba(27, 37, 89, 0.22);
    }

    .btn-login:active {
      transform: scale(0.99);
    }

    .toggle-pw {
      border-radius: 0 10px 10px 0 !important;
      border-color: #cbd5e1;
      color: #475569;
    }

    .input-group .form-control.has-toggle {
      border-radius: 0 !important;
    }

    .input-group .input-group-text.no-right {
      border-radius: 10px 0 0 10px !important;
    }

    @media (max-width: 767.98px) {
      .brand-panel,
      .form-panel {
        padding: 28px 22px;
      }

      .brand-title {
        font-size: 1.55rem;
        margin-top: 14px;
      }
    }
  </style>
</head>
<body>
  <div class="login-shell row g-0">
    <!-- Panel Informasi Brand -->
    <div class="col-12 col-md-5 brand-panel">
      <div>
        <div class="brand-badge">
          <i class="bi bi-router-fill"></i>
          <span>Portal Operasional ISP</span>
        </div>
        <h1 class="brand-title">InsanNet</h1>
        <p class="brand-desc">
          Kelola registrasi pelanggan, penjadwalan teknisi, tagihan bulanan, dan laporan layanan jaringan dalam satu pintu.
        </p>

        <div class="d-flex flex-wrap gap-2">
          <span class="role-pill"><i class="bi bi-shield-check"></i> Admin</span>
          <span class="role-pill"><i class="bi bi-person-badge"></i> Sales</span>
          <span class="role-pill"><i class="bi bi-tools"></i> Teknisi</span>
        </div>
      </div>

      <div class="small text-white-50 mt-4 pt-3 border-top border-white border-opacity-10">
        Gunakan akun resmi yang terdaftar pada sistem.
      </div>
    </div>

    <!-- Panel Form Masuk -->
    <div class="col-12 col-md-7 form-panel">
      <div class="mb-4">
        <span class="text-uppercase fw-semibold small" style="color: var(--insan-indigo); letter-spacing: 0.06em;">
          Autentikasi Akun
        </span>
        <h2 class="h4 fw-bold text-dark mt-1 mb-1">Masuk ke Akun Anda</h2>
        <p class="text-muted small mb-0">Masukkan nama pengguna dan kata sandi untuk melanjutkan.</p>
      </div>

      <?php if ($pesan !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($tipePesan, ENT_QUOTES, 'UTF-8') ?> d-flex align-items-center gap-2 py-2 px-3 small rounded-3" role="alert">
          <i class="bi <?= $tipePesan === 'danger' ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill' ?>"></i>
          <span><?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="../app/auth/proses_login.php" id="formLogin" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

        <div class="mb-3">
          <label class="form-label fw-medium small text-secondary" for="username">Nama pengguna</label>
          <div class="input-group">
            <span class="input-group-text no-right"><i class="bi bi-person"></i></span>
            <input
              class="form-control"
              style="border-radius: 0 10px 10px 0;"
              id="username"
              name="username"
              type="text"
              placeholder="Contoh: admin_insannet"
              autocomplete="username"
              required
              autofocus
            >
          </div>
        </div>

        <div class="mb-4">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label fw-medium small text-secondary mb-0" for="password">Kata sandi</label>
            <a href="lupa-sandi.php" class="small text-decoration-none" style="color: var(--insan-indigo);">
              Lupa sandi?
            </a>
          </div>
          <div class="input-group">
            <span class="input-group-text no-right"><i class="bi bi-lock"></i></span>
            <input
              class="form-control has-toggle"
              id="password"
              name="password"
              type="password"
              placeholder="Masukkan kata sandi"
              autocomplete="current-password"
              required
            >
            <button
              class="btn btn-outline-secondary toggle-pw"
              type="button"
              id="togglePassword"
              aria-label="Tampilkan atau sembunyikan kata sandi"
            >
              <i class="bi bi-eye" id="iconPassword"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-login w-100" id="btnSubmit">
          <span id="btnText"><i class="bi bi-box-arrow-in-right me-1"></i> Masuk</span>
        </button>
      </form>
    </div>
  </div>

  <script>
    (function () {
      const toggleBtn = document.getElementById('togglePassword');
      const pwInput = document.getElementById('password');
      const iconPw = document.getElementById('iconPassword');
      const formLogin = document.getElementById('formLogin');
      const btnSubmit = document.getElementById('btnSubmit');
      const btnText = document.getElementById('btnText');

      if (toggleBtn && pwInput && iconPw) {
        toggleBtn.addEventListener('click', function () {
          const tersembunyi = pwInput.type === 'password';
          pwInput.type = tersembunyi ? 'text' : 'password';
          iconPw.className = tersembunyi ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
      }

      if (formLogin && btnSubmit && btnText) {
        formLogin.addEventListener('submit', function (e) {
          if (!formLogin.checkValidity()) {
            e.preventDefault();
            formLogin.classList.add('was-validated');
            return;
          }
          btnSubmit.disabled = true;
          btnText.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Memproses...';
        });
      }
    })();
  </script>
</body>
</html>