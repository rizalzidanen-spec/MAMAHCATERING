<?php

function pastikan_tabel_mutasi_inventaris($koneksi) {
    if (!$koneksi) {
        return false;
    }

    $sql = "CREATE TABLE IF NOT EXISTS mutasi_inventaris (
        id_mutasi INT AUTO_INCREMENT PRIMARY KEY,
        id_bahan INT NOT NULL,
        id_referensi INT NOT NULL DEFAULT 0,
        sumber VARCHAR(50) NOT NULL DEFAULT 'manual',
        tipe ENUM('masuk', 'keluar') NOT NULL,
        jumlah DECIMAL(12,2) NOT NULL DEFAULT 0,
        keterangan VARCHAR(255) NOT NULL,
        tanggal_mutasi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_mutasi_ref (id_bahan, id_referensi, sumber, tipe)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    return (bool) @mysqli_query($koneksi, $sql);
}

function catat_mutasi_dan_update_stok($koneksi, $id_bahan, $tipe, $jumlah, $id_referensi = 0, $sumber = 'manual', $keterangan = '') {
    $id_bahan = (int) $id_bahan;
    $id_referensi = (int) $id_referensi;
    $jumlah = (float) $jumlah;
    $tipe = ($tipe === 'masuk') ? 'masuk' : 'keluar';
    $sumber = trim((string) $sumber) !== '' ? trim((string) $sumber) : 'manual';
    $keterangan = trim((string) $keterangan);

    if (!$koneksi || $id_bahan <= 0 || $jumlah <= 0) {
        return false;
    }
    if (!pastikan_tabel_mutasi_inventaris($koneksi)) {
        return false;
    }

    if ($keterangan === '') {
        $keterangan = ($tipe === 'masuk') ? 'Penambahan stok bahan' : 'Pengurangan stok bahan';
    }

    $stmt_ins = @mysqli_prepare(
        $koneksi,
        "INSERT IGNORE INTO mutasi_inventaris (id_bahan, id_referensi, sumber, tipe, jumlah, keterangan, tanggal_mutasi)
         VALUES (?, ?, ?, ?, ?, ?, NOW())"
    );
    if (!$stmt_ins) {
        return false;
    }

    mysqli_stmt_bind_param($stmt_ins, 'iissds', $id_bahan, $id_referensi, $sumber, $tipe, $jumlah, $keterangan);
    $ok_ins = @mysqli_stmt_execute($stmt_ins);
    $affected = mysqli_stmt_affected_rows($stmt_ins);
    mysqli_stmt_close($stmt_ins);

    if (!$ok_ins) {
        return false;
    }

    // Jika baris mutasi sudah ada sebelumnya (duplikat), jangan update stok dua kali
    if ($affected === 0) {
        return true;
    }

    if ($tipe === 'masuk') {
        $stmt_upd = @mysqli_prepare(
            $koneksi,
            "UPDATE bahan_baku SET stok = stok + ? WHERE id_bahan = ?"
        );
        if (!$stmt_upd) {
            return false;
        }
        mysqli_stmt_bind_param($stmt_upd, 'di', $jumlah, $id_bahan);
        $ok_upd = (bool) @mysqli_stmt_execute($stmt_upd);
        mysqli_stmt_close($stmt_upd);
        return $ok_upd;
    } else {
        $stmt_upd = @mysqli_prepare(
            $koneksi,
            "UPDATE bahan_baku SET stok = GREATEST(0, stok - ?) WHERE id_bahan = ?"
        );
        if (!$stmt_upd) {
            return false;
        }
        mysqli_stmt_bind_param($stmt_upd, 'di', $jumlah, $id_bahan);
        $ok_upd = (bool) @mysqli_stmt_execute($stmt_upd);
        mysqli_stmt_close($stmt_upd);
        return $ok_upd;
    }
}

function potong_stok_pola_bahan($koneksi, $pola_like, $jumlah, $id_pesanan, $keterangan = '') {
    $jumlah = (float) $jumlah;
    $id_pesanan = (int) $id_pesanan;
    if (!$koneksi || $jumlah <= 0 || $id_pesanan <= 0 || trim((string) $pola_like) === '') {
        return false;
    }

    $stmt_find = @mysqli_prepare($koneksi, "SELECT id_bahan, nama_bahan FROM bahan_baku WHERE nama_bahan LIKE ?");
    if (!$stmt_find) {
        return false;
    }

    mysqli_stmt_bind_param($stmt_find, 's', $pola_like);
    if (!@mysqli_stmt_execute($stmt_find)) {
        mysqli_stmt_close($stmt_find);
        return false;
    }

    $res = mysqli_stmt_get_result($stmt_find);
    $semua_ok = true;

    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $id_b = (int) ($row['id_bahan'] ?? 0);
            $nama_b = (string) ($row['nama_bahan'] ?? '');
            $ket = $keterangan !== '' ? $keterangan : ('Potong stok ' . $nama_b . ' dari pesanan #' . $id_pesanan);
            if (!catat_mutasi_dan_update_stok($koneksi, $id_b, 'keluar', $jumlah, $id_pesanan, 'pesanan_diproses', $ket)) {
                $semua_ok = false;
            }
        }
        mysqli_free_result($res);
    }

    mysqli_stmt_close($stmt_find);
    return $semua_ok;
}

function sinkronkan_stok_belanja($koneksi, $id_belanja, $keperluan_raw) {
    $id_belanja = (int) $id_belanja;
    $teks_lower = strtolower(trim((string) $keperluan_raw));
    if (!$koneksi || $id_belanja <= 0 || $teks_lower === '') {
        return;
    }

    $q_bahan = @mysqli_query($koneksi, "SELECT id_bahan, nama_bahan FROM bahan_baku");
    if (!$q_bahan) {
        return;
    }

    while ($b = mysqli_fetch_assoc($q_bahan)) {
        $id_b = (int) ($b['id_bahan'] ?? 0);
        $nama_b = trim((string) ($b['nama_bahan'] ?? ''));
        if ($id_b <= 0 || $nama_b === '') {
            continue;
        }

        if (strpos($teks_lower, strtolower($nama_b)) !== false) {
            catat_mutasi_dan_update_stok(
                $koneksi,
                $id_b,
                'masuk',
                1,
                $id_belanja,
                'catat_belanja',
                'Restock dari belanja #' . $id_belanja . ' (' . $nama_b . ')'
            );
        }
    }

    mysqli_free_result($q_bahan);
}