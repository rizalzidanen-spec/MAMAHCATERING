<?php
ob_start();
ini_set('display_errors', '0');

include 'koneksi.php';
require_once __DIR__ . '/pembukuan_helper.php';

header('Content-Type: application/json; charset=utf-8');

function send_upload_json($payload) {
    if (ob_get_length() !== false) {
        ob_clean();
    }
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_upload_json([
        'status' => 'error',
        'message' => 'Metode request salah.'
    ]);
}

if (!isset($koneksi) || !$koneksi) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Koneksi database tidak tersedia.'
    ]);
}

$order_id_str = trim($_POST['order_id'] ?? '');
$clean_id     = preg_replace('/[^0-9]/', '', $order_id_str);
$id_pesanan   = ($clean_id !== '') ? (int) $clean_id : 0;

if ($id_pesanan <= 0) {
    send_upload_json([
        'status' => 'error',
        'message' => 'ID Pesanan tidak valid.'
    ]);
}

if (!isset($_FILES['buktiBayar']) || !is_array($_FILES['buktiBayar']) || ($_FILES['buktiBayar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Silakan pilih file bukti pembayaran terlebih dahulu.'
    ]);
}

$max_size = 5 * 1024 * 1024; // 5 MB
$file_size = (int) ($_FILES['buktiBayar']['size'] ?? 0);
if ($file_size <= 0 || $file_size > $max_size) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Ukuran file bukti pembayaran maksimal 5 MB.'
    ]);
}

$tmp_name = $_FILES['buktiBayar']['tmp_name'] ?? '';
$orig_name = $_FILES['buktiBayar']['name'] ?? '';
$ekstensi_diizinkan = ['jpg', 'jpeg', 'png', 'webp'];
$ekstensi_file = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
$info_gambar = ($tmp_name !== '' && is_uploaded_file($tmp_name)) ? @getimagesize($tmp_name) : false;

if (!in_array($ekstensi_file, $ekstensi_diizinkan, true) || $info_gambar === false) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Format file harus berupa gambar JPG, JPEG, PNG, atau WEBP.'
    ]);
}

$cek_stmt = mysqli_prepare($koneksi, "SELECT bukti_pembayaran, total_harga FROM pesanan WHERE id_pesanan = ? LIMIT 1");
if (!$cek_stmt) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Gagal menyiapkan query cek pesanan: ' . mysqli_error($koneksi)
    ]);
}

mysqli_stmt_bind_param($cek_stmt, 'i', $id_pesanan);
mysqli_stmt_execute($cek_stmt);
mysqli_stmt_store_result($cek_stmt);

if (mysqli_stmt_num_rows($cek_stmt) === 0) {
    mysqli_stmt_close($cek_stmt);
    send_upload_json([
        'status' => 'error',
        'message' => 'Data pesanan tidak ditemukan.'
    ]);
}

$bukti_lama_db = null;
$total_harga_db = 0;
mysqli_stmt_bind_result($cek_stmt, $bukti_lama_db, $total_harga_db);
mysqli_stmt_fetch($cek_stmt);
mysqli_stmt_close($cek_stmt);

$direktori_tujuan = __DIR__ . '/uploads/bukti_transfer/';
if (!is_dir($direktori_tujuan)) {
    @mkdir($direktori_tujuan, 0777, true);
}

if (!is_dir($direktori_tujuan) || !is_writable($direktori_tujuan)) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Folder uploads/bukti_transfer belum ada atau tidak bisa ditulis (permission).'
    ]);
}

$nama_file_baru = 'bukti_' . date('YmdHis') . '_' . str_replace('.', '', uniqid('', true)) . '.' . $ekstensi_file;
$path_tujuan = $direktori_tujuan . $nama_file_baru;

if (!@move_uploaded_file($tmp_name, $path_tujuan)) {
    send_upload_json([
        'status' => 'error',
        'message' => 'Gagal memindahkan file bukti ke folder uploads/bukti_transfer.'
    ]);
}

mysqli_begin_transaction($koneksi);

$upd_stmt = mysqli_prepare($koneksi, "UPDATE pesanan SET bukti_pembayaran = ? WHERE id_pesanan = ?");
if (!$upd_stmt) {
    mysqli_rollback($koneksi);
    @unlink($path_tujuan);
    send_upload_json([
        'status' => 'error',
        'message' => 'Gagal menyiapkan update bukti pembayaran: ' . mysqli_error($koneksi)
    ]);
}

mysqli_stmt_bind_param($upd_stmt, 'si', $nama_file_baru, $id_pesanan);
$berhasil = mysqli_stmt_execute($upd_stmt);
$db_err = mysqli_stmt_error($upd_stmt);
mysqli_stmt_close($upd_stmt);

$jurnal_ok = false;
if ($berhasil) {
    $jurnal_ok = catat_pembukuan_pesanan(
        $koneksi,
        $id_pesanan,
        (float) $total_harga_db,
        'Bukti Bayar Pesanan MC-' . sprintf('%03d', $id_pesanan)
    );
}

if ($berhasil && $jurnal_ok) {
    mysqli_commit($koneksi);

    $bukti_lama = !empty($bukti_lama_db) ? basename((string) $bukti_lama_db) : '';
    if ($bukti_lama !== '' && $bukti_lama !== $nama_file_baru) {
        $path_lama = $direktori_tujuan . $bukti_lama;
        if (is_file($path_lama)) {
            @unlink($path_lama);
        }
    }

    send_upload_json([
        'status' => 'success',
        'message' => 'Bukti berhasil diupload dan tercatat di pembukuan & jurnal keuangan!'
    ]);
} else {
    mysqli_rollback($koneksi);
    @unlink($path_tujuan);
    send_upload_json([
        'status' => 'error',
        'message' => 'Gagal menyimpan bukti atau mencatat pembukuan: ' . ($db_err ?: mysqli_error($koneksi))
    ]);
}