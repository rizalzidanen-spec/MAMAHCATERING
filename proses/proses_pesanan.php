<?php
ob_start();
ini_set('display_errors', '0');

include 'koneksi.php';

header('Content-Type: application/json; charset=utf-8');

function send_json_response(array $payload): void {
    if (ob_get_length() !== false) {
        ob_clean();
    }
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response([
        'status' => 'error',
        'message' => 'Metode request tidak valid.'
    ]);
}

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    send_json_response([
        'status' => 'error',
        'message' => 'Koneksi database tidak tersedia.'
    ]);
}

$nama              = trim($_POST['nama'] ?? '');
$telepon           = trim($_POST['telepon'] ?? '');
$alamat_detail     = trim($_POST['alamat'] ?? '');
$kecamatan         = trim($_POST['kecamatan'] ?? '');
$kelurahan         = trim($_POST['kelurahan'] ?? '');
$kode_pos          = trim($_POST['kode_pos'] ?? '');
$tanggal_pesan     = trim($_POST['tanggal_pesan'] ?? '');
$catatan           = trim($_POST['catatan'] ?? '');
$detail_pesanan    = trim($_POST['detail_pesanan'] ?? '');
$raw_total         = preg_replace('/[^0-9]/', '', (string) ($_POST['total_harga'] ?? '0'));
$total_harga       = ($raw_total !== '') ? filter_var($raw_total, FILTER_VALIDATE_INT) : 0;
$metode_pembayaran = trim($_POST['metode_pembayaran'] ?? 'Transfer Bank BCA');

if ($nama === '' || $telepon === '' || $alamat_detail === '' || $tanggal_pesan === '' || $detail_pesanan === '') {
    send_json_response([
        'status' => 'error',
        'message' => 'Data pemesan, tanggal pesanan, dan detail pesanan wajib diisi.'
    ]);
}

if ($kode_pos !== '' && !preg_match('/^[0-9]{5}$/', $kode_pos)) {
    send_json_response([
        'status' => 'error',
        'message' => 'Kode pos harus terdiri dari 5 angka.'
    ]);
}

$date_check = DateTime::createFromFormat('Y-m-d', $tanggal_pesan);
if (!$date_check || $date_check->format('Y-m-d') !== $tanggal_pesan) {
    send_json_response([
        'status' => 'error',
        'message' => 'Format tanggal pesanan tidak valid.'
    ]);
}

if ($total_harga === false || $total_harga < 0) {
    send_json_response([
        'status' => 'error',
        'message' => 'Total harga tidak valid.'
    ]);
}

$allowed_payments = ['Transfer Bank BCA', 'QRIS', 'DANA', 'GoPay'];
if (!in_array($metode_pembayaran, $allowed_payments, true)) {
    $metode_pembayaran = 'Transfer Bank BCA';
}

$parts_alamat = [$alamat_detail];
if ($kelurahan !== '') {
    $parts_alamat[] = 'Kel. ' . $kelurahan;
}
if ($kecamatan !== '') {
    $parts_alamat[] = 'Kec. ' . $kecamatan;
}
$alamat_lengkap = implode(', ', $parts_alamat) . ($kode_pos !== '' ? ' ' . $kode_pos : '');

if ($catatan !== '') {
    $detail_pesanan .= ' | Catatan: ' . $catatan;
}

$nama_file_baru = null;
$max_size = 5 * 1024 * 1024;

if (isset($_FILES['buktiBayar']) && $_FILES['buktiBayar']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['buktiBayar']['error'] !== UPLOAD_ERR_OK) {
        send_json_response([
            'status' => 'error',
            'message' => 'Gagal mengunggah file bukti bayar.'
        ]);
    }

    if ($_FILES['buktiBayar']['size'] <= 0 || $_FILES['buktiBayar']['size'] > $max_size) {
        send_json_response([
            'status' => 'error',
            'message' => 'Ukuran file bukti bayar maksimal 5 MB.'
        ]);
    }

    $ekstensi_diizinkan = ['jpg', 'jpeg', 'png', 'webp'];
    $ekstensi_file      = strtolower(pathinfo($_FILES['buktiBayar']['name'], PATHINFO_EXTENSION));
    $info_gambar        = @getimagesize($_FILES['buktiBayar']['tmp_name']);

    if (!in_array($ekstensi_file, $ekstensi_diizinkan, true) || $info_gambar === false) {
        send_json_response([
            'status' => 'error',
            'message' => 'File bukti bayar harus berupa gambar JPG, JPEG, PNG, atau WEBP.'
        ]);
    }

    $direktori_tujuan = 'uploads/bukti_transfer/';
    if (!is_dir($direktori_tujuan)) {
        mkdir($direktori_tujuan, 0755, true);
    }

    $nama_file_baru = 'bukti_' . bin2hex(random_bytes(8)) . '.' . $ekstensi_file;
    if (!move_uploaded_file($_FILES['buktiBayar']['tmp_name'], $direktori_tujuan . $nama_file_baru)) {
        send_json_response([
            'status' => 'error',
            'message' => 'Gagal menyimpan file bukti bayar ke server.'
        ]);
    }
}

$status_awal = 'Pending';
$stmt = mysqli_prepare(
    $koneksi,
    "INSERT INTO pesanan (nama_pemesan, nomor_telepon, alamat, detail_pesanan, total_harga, metode_pembayaran, bukti_pembayaran, status, tanggal_pesan)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

if (!$stmt) {
    send_json_response([
        'status' => 'error',
        'message' => 'Gagal menyiapkan query pesanan.'
    ]);
}

mysqli_stmt_bind_param(
    $stmt,
    'ssssissss',
    $nama,
    $telepon,
    $alamat_lengkap,
    $detail_pesanan,
    $total_harga,
    $metode_pembayaran,
    $nama_file_baru,
    $status_awal,
    $tanggal_pesan
);

if (mysqli_stmt_execute($stmt)) {
    $insert_id = mysqli_insert_id($koneksi);
    mysqli_stmt_close($stmt);
    send_json_response([
        'status' => 'success',
        'order_id' => 'MC-' . sprintf('%03d', $insert_id),
        'message' => 'Pesanan berhasil disimpan!'
    ]);
} else {
    mysqli_stmt_close($stmt);
    send_json_response([
        'status' => 'error',
        'message' => 'Gagal menyimpan pesanan.'
    ]);
}