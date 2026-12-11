<?php

require_once __DIR__ . '/jurnal_helper.php';

function catat_pembukuan_pesanan($koneksi, $id_pesanan, $nominal, $keterangan = '') {
    $id_pesanan = (int) $id_pesanan;
    $nominal = (float) $nominal;
    $keterangan = (string) $keterangan;

    if ($id_pesanan <= 0 || $nominal <= 0) {
        return false;
    }

    $ket = $keterangan !== '' ? $keterangan : ('Pembukuan Pesanan MC-' . sprintf('%03d', $id_pesanan));

    return catat_jurnal_pesanan($koneksi, $id_pesanan, $nominal, $ket);
}

function ringkasan_pembukuan($koneksi) {
    pastikan_tabel_jurnal($koneksi);

    $total_pemasukan = 0.0;
    $total_pengeluaran = 0.0;

    $q_masuk = @mysqli_query($koneksi, "SELECT COALESCE(SUM(nominal), 0) AS total FROM jurnal_keuangan WHERE jenis = 'pemasukan'");
    if ($q_masuk) {
        $row_masuk = mysqli_fetch_assoc($q_masuk);
        $total_pemasukan = isset($row_masuk['total']) ? (float) $row_masuk['total'] : 0.0;
        mysqli_free_result($q_masuk);
    }

    $q_keluar = @mysqli_query($koneksi, "SELECT COALESCE(SUM(nominal), 0) AS total FROM jurnal_keuangan WHERE jenis = 'pengeluaran'");
    if ($q_keluar) {
        $row_keluar = mysqli_fetch_assoc($q_keluar);
        $total_pengeluaran = isset($row_keluar['total']) ? (float) $row_keluar['total'] : 0.0;
        mysqli_free_result($q_keluar);
    }

    return array(
        'pemasukan'   => $total_pemasukan,
        'pengeluaran' => $total_pengeluaran,
        'laba_bersih' => $total_pemasukan - $total_pengeluaran,
    );
}