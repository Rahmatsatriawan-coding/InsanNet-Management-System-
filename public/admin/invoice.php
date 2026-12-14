<?php
require_once __DIR__ . '/../../app/includes/auth.php';
require_role('admin');

$dbPath = __DIR__ . '/../../app/config/database.php';
if (!isset($koneksi) && file_exists($dbPath)) {
    require_once $dbPath;
}
require_once __DIR__ . '/../../app/tagihan/query.php';

$e        = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$csrfVal  = function_exists('csrf_token') ? (string) csrf_token() : '';

$idTagihan = filter_var($_GET['id_tagihan'] ?? null, FILTER_VALIDATE_INT);
$detail    = ($idTagihan !== false && $idTagihan !== null && $idTagihan > 0)
    ? tagihan_detail($koneksi, (int) $idTagihan)
    : null;

$periodeRaw = is_array($detail) ? trim((string) ($detail['periode'] ?? '')) : '';
$periodeGet = trim((string) ($_GET['periode'] ?? ''));
$periodeAktif = preg_match('/^\d{4}-\d{2}$/', $periodeRaw) === 1
    ? $periodeRaw
    : (preg_match('/^\d{4}-\d{2}$/', $periodeGet) === 1 ? $periodeGet : date('Y-m'));

$linkKembali      = 'tagihan.php?periode=' . rawurlencode($periodeAktif);
$linkPembayaran   = 'pembayaran.php?periode=' . rawurlencode($periodeAktif);
$filePembayaranAda = file_exists(__DIR__ . '/pembayaran.php');

$stKey = strtolower(trim((string) ($detail['status_tagihan'] ?? 'belum_bayar')));
[$stLabel, $stBg, $stColor, $stDot] = match ($stKey) {
    'lunas'     => ['Lunas', '#dcfce7', '#15803d', '#16a34a'],
    'terlambat' => ['Menunggak', '#fee2e2', '#b91c1c', '#dc2626'],
    default     => ['Belum dibayar', '#fef3c7', '#b45309', '#d97706'],
};

$noInvoice     = (string) ($detail['no_invoice'] ?? ('INV-' . (int) ($idTagihan ?: 0)));
$namaPelanggan = (string) ($detail['nama_pelanggan'] ?? '-');
$noWa          = (string) ($detail['no_hp_wa'] ?? '-');
$alamatRaw     = trim((string) ($detail['alamat'] ?? '-'));
$isMapsUrl     = preg_match('#^https?://#i', $alamatRaw) === 1;
$namaPaket     = (string) ($detail['nama_paket'] ?? '-');
$kecepatan     = (string) ($detail['kecepatan_mbps'] ?? '');
$labelPaket    = $namaPaket . ($kecepatan !== '' ? ' (' . $kecepatan . ' Mbps)' : '');
$periodeTeks   = format_periode_tagihan_id((string) ($detail['periode'] ?? ''));
$jatuhTempoTks = format_tanggal_tagihan_id((string) ($detail['jatuh_tempo'] ?? ''));
$jumlahTagihan = (float) ($detail['jumlah_tagihan'] ?? 0);
$nominalFmt    = 'Rp' . number_format($jumlahTagihan, 0, ',', '.');

$waUrlRaw = is_array($detail) ? link_wa($detail) : null;
$waUrl    = (is_string($waUrlRaw) && preg_match('#^https://(?:wa\.me|api\.whatsapp\.com)/#i', $waUrlRaw) === 1)
    ? $waUrlRaw
    : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Invoice <?= $e($noInvoice) ?> - InsanNet</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --navy-950: #0b132b;
      --navy-900: #0f172a;
      --navy-800: #1e293b;
      --blue-600: #2563eb;
      --blue-700: #1d4ed8;
      --blue-50: #eff6ff;
      --slate-50: #f8fafc;
      --slate-100: #f1f5f9;
      --slate-200: #e2e8f0;
      --slate-500: #64748b;
      --slate-700: #334155;
      --slate-900: #0f172a;
      --green-700: #15803d;
      --green-600: #16a34a;
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      background:
        radial-gradient(circle at 12% 0%, rgba(37, 99, 235, 0.08), transparent 38%),
        radial-gradient(circle at 88% 8%, rgba(15, 23, 42, 0.06), transparent 34%),
        #eef2f8;
      color: var(--slate-900);
      font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      padding: 32px 16px 48px;
      -webkit-font-smoothing: antialiased;
    }

    .invoice-shell {
      max-width: 820px;
      margin: 0 auto;
    }

    .action-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 16px;
    }

    .action-group {
      display: flex;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
    }

    .btn-inv {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 9px 15px;
      border-radius: 11px;
      font-size: 0.86rem;
      font-weight: 700;
      text-decoration: none;
      border: 1px solid transparent;
      cursor: pointer;
      transition: all 0.16s ease;
    }

    .btn-inv-back {
      background: #ffffff;
      color: var(--slate-900);
      border-color: var(--slate-200);
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    }

    .btn-inv-back:hover {
      border-color: var(--blue-600);
      color: var(--blue-600);
      background: var(--blue-50);
    }

    .btn-inv-pay {
      background: #ffffff;
      color: var(--blue-700);
      border-color: #bfdbfe;
    }

    .btn-inv-pay:hover {
      background: var(--blue-50);
      border-color: var(--blue-600);
      color: var(--blue-700);
    }

    .btn-inv-print {
      background: var(--navy-900);
      color: #ffffff;
    }

    .btn-inv-print:hover {
      background: var(--blue-600);
      color: #ffffff;
    }

    .btn-inv-wa {
      background: var(--green-600);
      color: #ffffff;
    }

    .btn-inv-wa:hover {
      background: var(--green-700);
      color: #ffffff;
    }

    .invoice-card {
      background: #ffffff;
      border: 1px solid var(--slate-200);
      border-radius: 22px;
      overflow: hidden;
      box-shadow: 0 18px 42px -18px rgba(15, 23, 42, 0.14);
    }

    .invoice-header {
      background: linear-gradient(135deg, var(--navy-950) 0%, var(--navy-800) 100%);
      color: #ffffff;
      padding: 26px 32px;
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 20px;
      flex-wrap: wrap;
    }

    .brand-lockup {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .brand-mark {
      width: 42px;
      height: 42px;
      border-radius: 12px;
      background: rgba(59, 130, 246, 0.24);
      border: 1px solid rgba(147, 197, 253, 0.35);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #93c5fd;
      font-size: 1.2rem;
    }

    .brand-name {
      font-size: 1.25rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      line-height: 1.15;
    }

    .brand-sub {
      font-size: 0.78rem;
      color: #94a3b8;
      margin-top: 2px;
    }

    .invoice-meta-right {
      text-align: right;
    }

    .invoice-tag {
      font-size: 0.72rem;
      font-weight: 800;
      letter-spacing: 0.1em;
      text-transform: uppercase;
      color: #93c5fd;
      margin-bottom: 4px;
    }

    .invoice-number {
      font-size: 1.05rem;
      font-weight: 800;
      color: #ffffff;
      letter-spacing: 0.01em;
    }

    .status-pill {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      margin-top: 8px;
      padding: 5px 12px;
      border-radius: 999px;
      font-size: 0.78rem;
      font-weight: 700;
      background: <?= $e($stBg) ?>;
      color: <?= $e($stColor) ?>;
    }

    .status-dot {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: <?= $e($stDot) ?>;
    }

    .invoice-body {
      padding: 28px 32px 32px;
    }

    .info-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 24px;
    }

    .info-panel {
      background: var(--slate-50);
      border: 1px solid var(--slate-200);
      border-radius: 15px;
      padding: 18px 20px;
    }

    .panel-kicker {
      font-size: 0.72rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: var(--slate-500);
      margin-bottom: 12px;
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .kv-list {
      display: grid;
      gap: 10px;
    }

    .kv-item {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 14px;
      font-size: 0.88rem;
    }

    .kv-label {
      color: var(--slate-500);
      font-weight: 500;
      flex-shrink: 0;
    }

    .kv-val {
      color: var(--slate-900);
      font-weight: 700;
      text-align: right;
      word-break: break-word;
    }

    .map-link {
      color: var(--blue-600);
      text-decoration: none;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }

    .map-link:hover {
      color: var(--blue-700);
      text-decoration: underline;
    }

    .summary-table-wrap {
      border: 1px solid var(--slate-200);
      border-radius: 15px;
      overflow: hidden;
      margin-bottom: 22px;
    }

    .summary-table {
      width: 100%;
      border-collapse: collapse;
    }

    .summary-table th {
      background: var(--slate-100);
      color: var(--slate-700);
      font-size: 0.74rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      padding: 12px 18px;
      text-align: left;
      border-bottom: 1px solid var(--slate-200);
    }

    .summary-table td {
      padding: 16px 18px;
      font-size: 0.9rem;
      color: var(--slate-900);
      border-bottom: 1px solid var(--slate-200);
      vertical-align: middle;
    }

    .summary-table tr:last-child td {
      border-bottom: none;
    }

    .total-box {
      background: linear-gradient(135deg, var(--blue-50) 0%, #f8fafc 100%);
      border: 1px solid #bfdbfe;
      border-radius: 16px;
      padding: 18px 22px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      flex-wrap: wrap;
    }

    .total-caption {
      font-size: 0.78rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--slate-500);
      margin-bottom: 2px;
    }

    .total-note {
      font-size: 0.82rem;
      color: var(--slate-500);
    }

    .total-amount {
      font-size: 1.65rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      color: var(--navy-900);
    }

    .quick-actions {
      margin-top: 18px;
      display: flex;
      align-items: center;
      justify-content: flex-end;
      gap: 10px;
      flex-wrap: wrap;
    }

    .invoice-footer {
      margin-top: 20px;
      padding-top: 16px;
      border-top: 1px dashed var(--slate-200);
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
      font-size: 0.8rem;
      color: var(--slate-500);
    }

    @media (max-width: 720px) {
      .invoice-header,
      .invoice-body {
        padding: 20px;
      }

      .invoice-meta-right {
        text-align: left;
      }

      .info-grid {
        grid-template-columns: 1fr;
      }

      .kv-item {
        flex-direction: column;
        gap: 2px;
      }

      .kv-val {
        text-align: left;
      }

      .total-amount {
        font-size: 1.4rem;
      }
    }

    @media print {
      body {
        background: #ffffff;
        padding: 0;
      }

      .action-bar,
      .quick-actions {
        display: none !important;
      }

      .invoice-card {
        box-shadow: none;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
      }
    }
  </style>
</head>
<body>
  <div class="invoice-shell">
    <div class="action-bar">
      <a href="<?= $e($linkKembali) ?>" class="btn-inv btn-inv-back">
        <i class="bi bi-arrow-left"></i>
        <span>Kembali</span>
      </a>

      <div class="action-group">
        <?php if (is_array($detail) && $filePembayaranAda): ?>
          <a href="<?= $e($linkPembayaran) ?>" class="btn-inv btn-inv-pay">
            <i class="bi bi-wallet2"></i>
            <span>Data Pembayaran</span>
          </a>
        <?php endif; ?>

        <button type="button" onclick="window.print()" class="btn-inv btn-inv-print">
          <i class="bi bi-printer"></i>
          <span>Cetak</span>
        </button>

        <?php if ($waUrl !== null): ?>
          <a href="<?= $e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn-inv btn-inv-wa">
            <i class="bi bi-whatsapp"></i>
            <span>Kirim via WhatsApp</span>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!is_array($detail)): ?>
      <div class="invoice-card">
        <div class="invoice-header">
          <div class="brand-lockup">
            <span class="brand-mark"><i class="bi bi-hdd-network-fill"></i></span>
            <div>
              <div class="brand-name">InsanNet</div>
              <div class="brand-sub">Layanan Internet &amp; Jaringan</div>
            </div>
          </div>
          <div class="invoice-meta-right">
            <div class="invoice-tag">Invoice</div>
            <div class="invoice-number">Tidak Ditemukan</div>
          </div>
        </div>
        <div class="invoice-body">
          <div class="alert alert-warning mb-0 rounded-3">
            Data invoice tidak ditemukan atau ID tagihan tidak valid.
          </div>
        </div>
      </div>
    <?php else: ?>
      <div class="invoice-card">
        <div class="invoice-header">
          <div class="brand-lockup">
            <span class="brand-mark"><i class="bi bi-hdd-network-fill"></i></span>
            <div>
              <div class="brand-name">InsanNet</div>
              <div class="brand-sub">Tagihan Layanan Internet Bulanan</div>
            </div>
          </div>

          <div class="invoice-meta-right">
            <div class="invoice-tag">No. Invoice</div>
            <div class="invoice-number"><?= $e($noInvoice) ?></div>
            <div class="status-pill">
              <span class="status-dot"></span>
              <span><?= $e($stLabel) ?></span>
            </div>
          </div>
        </div>

        <div class="invoice-body">
          <div class="info-grid">
            <div class="info-panel">
              <div class="panel-kicker">
                <i class="bi bi-person-lines-fill"></i>
                <span>Informasi Pelanggan</span>
              </div>
              <div class="kv-list">
                <div class="kv-item">
                  <span class="kv-label">Pelanggan</span>
                  <span class="kv-val"><?= $e($namaPelanggan) ?></span>
                </div>
                <div class="kv-item">
                  <span class="kv-label">No. WhatsApp</span>
                  <span class="kv-val"><?= $e($noWa) ?></span>
                </div>
                <div class="kv-item">
                  <span class="kv-label">Alamat</span>
                  <span class="kv-val">
                    <?php if ($isMapsUrl): ?>
                      <a href="<?= $e($alamatRaw) ?>" target="_blank" rel="noopener noreferrer" class="map-link">
                        <i class="bi bi-geo-alt-fill"></i>
                        <span>Buka Titik Lokasi</span>
                      </a>
                    <?php else: ?>
                      <?= $e($alamatRaw) ?>
                    <?php endif; ?>
                  </span>
                </div>
              </div>
            </div>

            <div class="info-panel">
              <div class="panel-kicker">
                <i class="bi bi-receipt"></i>
                <span>Rincian Tagihan</span>
              </div>
              <div class="kv-list">
                <div class="kv-item">
                  <span class="kv-label">Periode</span>
                  <span class="kv-val"><?= $e($periodeTeks !== '' ? $periodeTeks : '-') ?></span>
                </div>
                <div class="kv-item">
                  <span class="kv-label">Jatuh tempo</span>
                  <span class="kv-val"><?= $e($jatuhTempoTks !== '' ? $jatuhTempoTks : '-') ?></span>
                </div>
                <div class="kv-item">
                  <span class="kv-label">Status</span>
                  <span class="kv-val"><?= $e($stLabel) ?></span>
                </div>
              </div>
            </div>
          </div>

          <div class="summary-table-wrap">
            <table class="summary-table">
              <thead>
                <tr>
                  <th>Layanan / Paket</th>
                  <th>Periode</th>
                  <th class="text-end">Subtotal</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td>
                    <div class="fw-bold"><?= $e($labelPaket) ?></div>
                    <div class="text-secondary small">Biaya berlangganan bulanan</div>
                  </td>
                  <td class="text-secondary fw-semibold"><?= $e($periodeTeks !== '' ? $periodeTeks : '-') ?></td>
                  <td class="text-end fw-bold"><?= $e($nominalFmt) ?></td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="total-box">
            <div>
              <div class="total-caption">Total Tagihan</div>
              <div class="total-note">Jatuh tempo: <?= $e($jatuhTempoTks !== '' ? $jatuhTempoTks : '-') ?></div>
            </div>
            <div class="total-amount"><?= $e($nominalFmt) ?></div>
          </div>

          <?php if ($stKey !== 'lunas'): ?>
            <div class="quick-actions">
              <form method="POST" action="../../app/tagihan/konfirmasi_bayar.php"
                    onsubmit="return confirm('Tandai invoice <?= $e($noInvoice) ?> sebagai lunas?')" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfVal) ?>">
                <input type="hidden" name="id_tagihan" value="<?= (int) ($detail['id_tagihan'] ?? $idTagihan) ?>">
                <input type="hidden" name="jumlah_bayar" value="<?= $e(number_format($jumlahTagihan, 2, '.', '')) ?>">
                <button type="submit" class="btn btn-success btn-sm px-3 py-2 rounded-3 fw-semibold">
                  <i class="bi bi-check2-circle me-1"></i> Tandai Lunas
                </button>
              </form>
            </div>
          <?php endif; ?>

          <div class="invoice-footer">
            <span>Dokumen resmi tagihan InsanNet</span>
            <span>Invoice: <strong><?= $e($noInvoice) ?></strong></span>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>