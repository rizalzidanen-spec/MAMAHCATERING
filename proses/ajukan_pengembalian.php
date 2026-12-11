<?php
ob_start();
ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

function send_return_json($payload) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload);
    exit;
}

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    send_return_json([
        'status' => 'error',
        'message' => "PHP Error: {$message} ({$file}:{$line})"
    ]);
});

set_exception_handler(function ($ex) {
    send_return_json([
        'status' => 'error',
        'message' => 'Exception: ' . $ex->getMessage()
    ]);
});

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        send_return_json([
            'status' => 'error',
            'message' => "Fatal Error: {$err['message']} ({$err['file']}:{$err['line']})"
        ]);
    }
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_return_json([
        'status' => 'error',
        'message' => 'Metode request tidak valid.'
    ]);
}

if (!is_file(__DIR__ . '/koneksi.php')) {
    send_return_json([
        'status' => 'error',
        'message' => 'File koneksi.php tidak ditemukan.'
    ]);
}

include __DIR__ . '/koneksi.php';

if (!isset($koneksi) || !$koneksi) {
    send_return_json([
        'status' => 'error',
        'message' => 'Koneksi database gagal.'
    ]);
}

mysqli_set_charset($koneksi, 'utf8mb4');

$order_id_raw = trim($_POST['order_id'] ?? '');
$clean_id     = preg_replace('/[^0-9]/', '', $order_id_raw);
$id_pesanan   = ($clean_id !== '') ? (int) $clean_id : 0;

$jenis_raw       = trim($_POST['jenis_pengajuan'] ?? 'Penukaran Menu');
$allowed_jenis   = ['Pengembalian Dana', 'Penukaran Menu', 'Penyesuaian Porsi'];
$jenis_pengajuan = in_array($jenis_raw, $allowed_jenis, true) ? $jenis_raw : 'Penukaran Menu';

$alasan        = trim($_POST['alasan'] ?? '');
$nominal_clean = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal_penyesuaian'] ?? '0'));
$nominal       = ($nominal_clean !== '') ? (int) $nominal_clean : 0;

if ($id_pesanan <= 0) {
    send_return_json([
        'status' => 'error',
        'message' => 'ID Pesanan tidak valid.'
    ]);
}

if ($alasan === '') {
    send_return_json([
        'status' => 'error',
        'message' => 'Silakan tuliskan alasan pengembalian atau penukaran.'
    ]);
}

// Cek apakah pesanan ada di tabel pesanan
$stmt_cek = mysqli_prepare($koneksi, "SELECT id_pesanan FROM pesanan WHERE id_pesanan = ? LIMIT 1");
if (!$stmt_cek) {
    send_return_json([
        'status' => 'error',
        'message' => 'Gagal menyiapkan query cek pesanan: ' . mysqli_error($koneksi)
    ]);
}

mysqli_stmt_bind_param($stmt_cek, 'i', $id_pesanan);
mysqli_stmt_execute($stmt_cek);
mysqli_stmt_store_result($stmt_cek);
$ada_pesanan = (mysqli_stmt_num_rows($stmt_cek) > 0);
mysqli_stmt_close($stmt_cek);

if (!$ada_pesanan) {
    send_return_json([
        'status' => 'error',
        'message' => 'Pesanan tidak ditemukan di database.'
    ]);
}

// Coba buat tabel jika belum ada (tanpa membatalkan proses jika hosting memblokir DDL)
@mysqli_query(
    $koneksi,
    "CREATE TABLE IF NOT EXISTS pengembalian_pesanan (
        id_pengembalian INT AUTO_INCREMENT PRIMARY KEY,
        id_pesanan INT NOT NULL,
        jenis_pengajuan VARCHAR(50) NOT NULL,
        alasan TEXT NOT NULL,
        nominal_penyesuaian INT NOT NULL DEFAULT 0,
        status_pengajuan VARCHAR(40) NOT NULL DEFAULT 'Menunggu Review',
        catatan_admin TEXT NULL,
        tanggal_pengajuan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_id_pesanan (id_pesanan)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Cek apakah tabel pengembalian_pesanan ada
$cek_tbl = @mysqli_query($koneksi, "SHOW TABLES LIKE 'pengembalian_pesanan'");
$ada_tbl = ($cek_tbl && mysqli_num_rows($cek_tbl) > 0);
if ($cek_tbl) {
    mysqli_free_result($cek_tbl);
}

if ($ada_tbl) {
    $stmt_ins = mysqli_prepare(
        $koneksi,
        "INSERT INTO pengembalian_pesanan (id_pesanan, jenis_pengajuan, alasan, nominal_penyesuaian, status_pengajuan)
         VALUES (?, ?, ?, ?, 'Menunggu Review')"
    );
    if (!$stmt_ins) {
        send_return_json([
            'status' => 'error',
            'message' => 'Gagal menyiapkan insert pengembalian_pesanan: ' . mysqli_error($koneksi)
        ]);
    }
    mysqli_stmt_bind_param($stmt_ins, 'issi', $id_pesanan, $jenis_pengajuan, $alasan, $nominal);
    $berhasil = mysqli_stmt_execute($stmt_ins);
    $err_ins  = mysqli_stmt_error($stmt_ins);
    mysqli_stmt_close($stmt_ins);

    if (!$berhasil) {
        send_return_json([
            'status' => 'error',
            'message' => 'Gagal menyimpan ke pengembalian_pesanan: ' . $err_ins
        ]);
    }
} else {
    // Fallback simpan catatan pengembalian ke kolom catatan di tabel pesanan jika tabel belum ada
    $ringkasan = "\n[PENGAJUAN {$jenis_pengajuan} | Rp " . number_format($nominal, 0, ',', '.') . "]: {$alasan}";
    $stmt_upd = mysqli_prepare(
        $koneksi,
        "UPDATE pesanan SET catatan = CONCAT(COALESCE(catatan, ''), ?) WHERE id_pesanan = ?"
    );
    if (!$stmt_upd) {
        send_return_json([
            'status' => 'error',
            'message' => 'Tabel pengembalian_pesanan belum ada dan gagal update catatan: ' . mysqli_error($koneksi)
        ]);
    }
    mysqli_stmt_bind_param($stmt_upd, 'si', $ringkasan, $id_pesanan);
    $berhasil = mysqli_stmt_execute($stmt_upd);
    $err_upd  = mysqli_stmt_error($stmt_upd);
    mysqli_stmt_close($stmt_upd);

    if (!$berhasil) {
        send_return_json([
            'status' => 'error',
            'message' => 'Gagal menyimpan catatan pengembalian: ' . $err_upd
        ]);
    }
}

send_return_json([
    'status' => 'success',
    'message' => 'Pengajuan untuk MC-' . sprintf('%03d', $id_pesanan) . ' berhasil dikirim!'
]);