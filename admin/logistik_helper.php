<?php

function pastikan_tabel_logistik($koneksi) {
    if (!$koneksi) {
        return false;
    }

    $sql = "CREATE TABLE IF NOT EXISTS logistik_pengiriman (
        id_logistik INT AUTO_INCREMENT PRIMARY KEY,
        id_pesanan INT NOT NULL,
        status_pengiriman VARCHAR(50) NOT NULL,
        catatan_logistik VARCHAR(255) NOT NULL DEFAULT '',
        waktu_update DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_pesanan_status_logistik (id_pesanan, status_pengiriman)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    return (bool) @mysqli_query($koneksi, $sql);
}

function deskripsi_tahap_logistik($status_baru) {
    $status = trim((string) $status_baru);
    switch ($status) {
        case 'Diproses':
        case 'Proses':
        case 'Sedang Dibuat':
            return 'Pesanan mulai disiapkan di dapur/produksi.';
        case 'Siap Dikirim':
            return 'Pesanan sudah dikemas dan siap dikirim.';
        case 'Dalam Perjalanan':
            return 'Kurir/pengiriman sedang mengantar pesanan ke tujuan.';
        case 'Selesai':
            return 'Pesanan telah diterima/selesai.';
        case 'Dibatalkan':
            return 'Pengiriman/pesanan dibatalkan.';
        case 'Menunggu':
        case 'Pending':
        default:
            return 'Menunggu konfirmasi/jadwal pengiriman.';
    }
}

function catat_logistik_pesanan($koneksi, $id_pesanan, $status_baru, $catatan = '') {
    $id_pesanan = (int) $id_pesanan;
    $status_baru = trim((string) $status_baru);
    $catatan = trim((string) $catatan);

    if (!$koneksi || $id_pesanan <= 0 || $status_baru === '') {
        return false;
    }
    if (!pastikan_tabel_logistik($koneksi)) {
        return false;
    }

    $ket = ($catatan !== '') ? $catatan : deskripsi_tahap_logistik($status_baru);

    $stmt = @mysqli_prepare(
        $koneksi,
        "INSERT IGNORE INTO logistik_pengiriman (id_pesanan, status_pengiriman, catatan_logistik, waktu_update)
         VALUES (?, ?, ?, NOW())"
    );
    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, 'iss', $id_pesanan, $status_baru, $ket);
    $ok = (bool) @mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $ok;
}

function ambil_riwayat_logistik_terbaru($koneksi, $limit = 15) {
    $limit = (int) $limit;
    if ($limit <= 0) {
        $limit = 15;
    }
    if (!$koneksi || !pastikan_tabel_logistik($koneksi)) {
        return false;
    }

    $sql = "SELECT l.*, p.nama_pemesan, p.detail_pesanan
            FROM logistik_pengiriman l
            LEFT JOIN pesanan p ON p.id_pesanan = l.id_pesanan
            ORDER BY l.id_logistik DESC
            LIMIT {$limit}";

    return @mysqli_query($koneksi, $sql);
}