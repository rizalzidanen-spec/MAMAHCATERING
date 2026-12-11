<?php

function pastikan_tabel_jurnal($koneksi) {
    if (!$koneksi) {
        return false;
    }

    $sql = "CREATE TABLE IF NOT EXISTS jurnal_keuangan (
        id_jurnal INT AUTO_INCREMENT PRIMARY KEY,
        id_pesanan INT NULL,
        jenis ENUM('pemasukan', 'pengeluaran') NOT NULL,
        sumber VARCHAR(50) NOT NULL DEFAULT 'pesanan',
        keterangan VARCHAR(255) NOT NULL,
        nominal DECIMAL(12,2) NOT NULL DEFAULT 0,
        tanggal_transaksi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pesanan_jenis_sumber (id_pesanan, jenis, sumber)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    return (bool) @mysqli_query($koneksi, $sql);
}

function catat_jurnal_pesanan($koneksi, $id_pesanan, $nominal, $keterangan = '') {
    $id_pesanan = (int) $id_pesanan;
    $nominal = (float) $nominal;
    $keterangan = (string) $keterangan;

    if (!$koneksi || $id_pesanan <= 0 || $nominal <= 0) {
        return false;
    }
    if (!pastikan_tabel_jurnal($koneksi)) {
        return false;
    }

    $ket = $keterangan !== '' ? $keterangan : ('Pemasukan Pesanan MC-' . sprintf('%03d', $id_pesanan));
    $sumber = 'bukti_bayar';

    $stmt = @mysqli_prepare(
        $koneksi,
        "INSERT IGNORE INTO jurnal_keuangan (id_pesanan, jenis, sumber, keterangan, nominal, tanggal_transaksi)
         VALUES (?, 'pemasukan', ?, ?, ?, NOW())"
    );
    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'issd', $id_pesanan, $sumber, $ket, $nominal);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return (bool) $ok;
}