<?php

function catat_log(
    mysqli $koneksi,
    ?int $idPengguna,
    string $aksi,
    string $entitas,
    ?int $idEntitas,
    string $keterangan = ''
): void {
    try {
        $idValid = null;
        if ($idPengguna !== null && $idPengguna > 0) {
            $cek = $koneksi->prepare('SELECT id_pengguna FROM pengguna WHERE id_pengguna = ? LIMIT 1');
            if ($cek) {
                $cek->bind_param('i', $idPengguna);
                $cek->execute();
                $cek->store_result();
                if ($cek->num_rows > 0) {
                    $idValid = $idPengguna;
                }
                $cek->close();
            }
        }

        $stmt = $koneksi->prepare(
            'INSERT INTO log_aktivitas (id_pengguna, aksi, entitas, id_entitas, keterangan)
             VALUES (?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('issis', $idValid, $aksi, $entitas, $idEntitas, $keterangan);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('Gagal mencatat log_aktivitas: ' . $e->getMessage());
    }
}