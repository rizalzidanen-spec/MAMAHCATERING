<?php
ob_start();
ini_set('display_errors', '0');

include 'koneksi.php';

header('Content-Type: application/json; charset=utf-8');

function send_status_json($payload) {
    if (ob_get_length() !== false) {
        ob_clean();
    }
    echo json_encode($payload);
    exit;
}

$keyword = trim($_GET['keyword'] ?? '');

if ($keyword === '') {
    send_status_json([
        'status' => 'error',
        'message' => 'Masukkan Nomor HP atau ID Pesanan!'
    ]);
}

if (!isset($koneksi) || !$koneksi) {
    send_status_json([
        'status' => 'error',
        'message' => 'Koneksi database tidak tersedia.'
    ]);
}

$clean_id = preg_replace('/[^0-9]/', '', $keyword);
$id_num   = ($clean_id !== '') ? (int) $clean_id : 0;
$like_kw  = '%' . $keyword . '%';

if ($id_num > 0) {
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT id_pesanan, nama_pemesan, nomor_telepon, tanggal_pesan, total_harga, status, detail_pesanan
         FROM pesanan
         WHERE id_pesanan = ? OR nomor_telepon LIKE ?
         ORDER BY id_pesanan DESC"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'is', $id_num, $like_kw);
    }
} else {
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT id_pesanan, nama_pemesan, nomor_telepon, tanggal_pesan, total_harga, status, detail_pesanan
         FROM pesanan
         WHERE nomor_telepon LIKE ?
         ORDER BY id_pesanan DESC"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $like_kw);
    }
}

if (!$stmt) {
    send_status_json([
        'status' => 'error',
        'message' => 'Gagal memproses pencarian pesanan.'
    ]);
}

mysqli_stmt_execute($stmt);
mysqli_stmt_store_result($stmt);

$id_pesanan_db = 0;
$nama_db       = '';
$telepon_db    = '';
$tanggal_db    = '';
$total_db      = 0;
$status_db     = '';
$detail_db     = '';

mysqli_stmt_bind_result(
    $stmt,
    $id_pesanan_db,
    $nama_db,
    $telepon_db,
    $tanggal_db,
    $total_db,
    $status_db,
    $detail_db
);

$orders = [];
$order_ids = [];

while (mysqli_stmt_fetch($stmt)) {
    $formatted_id = 'MC-' . sprintf('%03d', (int) $id_pesanan_db);
    $pid = (int) $id_pesanan_db;
    $order_ids[$pid] = true;

    $orders[] = [
        'id' => $formatted_id,
        'id_pesanan_num' => $pid,
        'nama' => $nama_db,
        'telepon' => $telepon_db,
        'tanggal' => $tanggal_db,
        'total' => 'Rp ' . number_format((float) $total_db, 0, ',', '.'),
        'status' => $status_db,
        'detail' => $detail_db,
        'pengembalian' => null
    ];
}
mysqli_stmt_close($stmt);

// Ambil status pengembalian/penukaran terbaru per pesanan jika tabel tersedia
if (count($order_ids) > 0) {
    $cek_tbl = @mysqli_query($koneksi, "SHOW TABLES LIKE 'pengembalian_pesanan'");
    $ada_tbl = ($cek_tbl && mysqli_num_rows($cek_tbl) > 0);
    if ($cek_tbl) {
        mysqli_free_result($cek_tbl);
    }

    if ($ada_tbl) {
        $ids_list = implode(',', array_map('intval', array_keys($order_ids)));
        $q_ret = @mysqli_query(
            $koneksi,
            "SELECT id_pesanan, jenis_pengajuan, status_pengajuan, catatan_admin, nominal_penyesuaian, tanggal_pengajuan
             FROM pengembalian_pesanan
             WHERE id_pesanan IN ({$ids_list})
             ORDER BY id_pengembalian DESC"
        );

        $latest_returns = [];
        if ($q_ret) {
            while ($r = mysqli_fetch_assoc($q_ret)) {
                $p_id = (int) $r['id_pesanan'];
                if (!isset($latest_returns[$p_id])) {
                    $latest_returns[$p_id] = [
                        'jenis' => $r['jenis_pengajuan'] ?? 'Pengembalian',
                        'status' => $r['status_pengajuan'] ?? 'Menunggu Review',
                        'catatan_admin' => $r['catatan_admin'] ?? '',
                        'nominal' => (int) ($r['nominal_penyesuaian'] ?? 0),
                        'tanggal' => $r['tanggal_pengajuan'] ?? ''
                    ];
                }
            }
            mysqli_free_result($q_ret);
        }

        foreach ($orders as &$ord) {
            $p_id = (int) $ord['id_pesanan_num'];
            if (isset($latest_returns[$p_id])) {
                $ord['pengembalian'] = $latest_returns[$p_id];
            }
        }
        unset($ord);
    }
}

if (count($orders) > 0) {
    send_status_json([
        'status' => 'success',
        'data' => $orders
    ]);
} else {
    send_status_json([
        'status' => 'not_found',
        'message' => 'Pesanan tidak ditemukan. Pastikan No. HP atau ID Pesanan sesuai.'
    ]);
}