<?php

function normalisasi_wa_daftar(?string $nomor): ?string
{
    $bersih = preg_replace('/[\s\-\.\(\)]+/', '', trim((string) $nomor));
    if (!is_string($bersih) || $bersih === '') {
        return null;
    }

    if (str_starts_with($bersih, '+')) {
        $bersih = substr($bersih, 1);
    }

    if (str_starts_with($bersih, '0')) {
        $bersih = '62' . substr($bersih, 1);
    }

    return preg_match('/^[1-9]\d{8,14}$/', $bersih) === 1 ? $bersih : null;
}

function buat_link_wa_pendaftaran(array $data): ?string
{
    $nomorWa = normalisasi_wa_daftar($data['no_hp_wa'] ?? null);
    if ($nomorWa === null) {
        return null;
    }

    $nama  = trim((string) ($data['nama_lengkap'] ?? 'Pelanggan'));
    $paket = trim((string) ($data['nama_paket'] ?? '-'));
    $pesan = "Halo, {$nama}.\n\n"
        . "Pendaftaran layanan internet InsanNet Anda telah kami terima.\n"
        . "Paket: {$paket}\n\n"
        . "Tim kami akan segera memproses verifikasi dan penjadwalan pemasangan. Terima kasih.";

    return 'https://wa.me/' . $nomorWa . '?text=' . urlencode($pesan);
}