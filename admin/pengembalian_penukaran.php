<?php
session_start();

if (!isset($_SESSION['admin_login']) || $_SESSION['admin_login'] !== true) {
    header("Location: login_admin.php");
    exit;
}

include 'koneksi.php';

function format_mc_id(int $id): string {
    return 'MC-' . sprintf('%03d', $id);
}

$pesan_sukses = '';
$pesan_error  = '';

// Buat tabel pengembalian_pesanan jika belum tersedia
mysqli_query(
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

// Tambah pengajuan pengembalian / penukaran baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_pengembalian'])) {
    $id_pesanan_raw = trim($_POST['id_pesanan'] ?? '');
    $clean_id       = preg_replace('/[^0-9]/', '', $id_pesanan_raw);
    $id_pesanan     = filter_var($clean_id, FILTER_VALIDATE_INT);

    $jenis_raw      = trim($_POST['jenis_pengajuan'] ?? 'Pengembalian Dana');
    $allowed_jenis  = ['Pengembalian Dana', 'Penukaran Menu', 'Penyesuaian Porsi'];
    $jenis_pengajuan = in_array($jenis_raw, $allowed_jenis, true) ? $jenis_raw : 'Pengembalian Dana';

    $alasan         = trim($_POST['alasan'] ?? '');
    $nominal_clean  = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal_penyesuaian'] ?? '0'));
    $nominal        = ($nominal_clean !== '') ? (int) $nominal_clean : 0;
    $catatan_admin  = trim($_POST['catatan_admin'] ?? '');

    if ($id_pesanan === false || $id_pesanan <= 0 || $alasan === '') {
        $pesan_error = 'ID Pesanan dan alasan pengajuan wajib diisi.';
    } else {
        $stmt_cek = mysqli_prepare($koneksi, "SELECT id_pesanan FROM pesanan WHERE id_pesanan = ? LIMIT 1");
        $ada_pesanan = false;
        if ($stmt_cek) {
            mysqli_stmt_bind_param($stmt_cek, 'i', $id_pesanan);
            mysqli_stmt_execute($stmt_cek);
            $res_cek = mysqli_stmt_get_result($stmt_cek);
            $ada_pesanan = ($res_cek && mysqli_num_rows($res_cek) > 0);
            mysqli_stmt_close($stmt_cek);
        }

        if (!$ada_pesanan) {
            $pesan_error = 'Pesanan dengan ID tersebut tidak ditemukan di database.';
        } else {
            $stmt_ins = mysqli_prepare(
                $koneksi,
                "INSERT INTO pengembalian_pesanan (id_pesanan, jenis_pengajuan, alasan, nominal_penyesuaian, status_pengajuan, catatan_admin)
                 VALUES (?, ?, ?, ?, 'Menunggu Review', ?)"
            );
            if ($stmt_ins) {
                mysqli_stmt_bind_param($stmt_ins, 'issis', $id_pesanan, $jenis_pengajuan, $alasan, $nominal, $catatan_admin);
                if (mysqli_stmt_execute($stmt_ins)) {
                    $pesan_sukses = 'Data pengembalian/penukaran untuk ' . format_mc_id($id_pesanan) . ' berhasil disimpan.';
                } else {
                    $pesan_error = 'Gagal menyimpan data pengembalian/penukaran.';
                }
                mysqli_stmt_close($stmt_ins);
            }
        }
    }
}

// Update status pengajuan pengembalian / penukaran
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status_retur'])) {
    $id_retur = filter_var($_POST['id_pengembalian'] ?? 0, FILTER_VALIDATE_INT);
    $status_raw = trim($_POST['status_pengajuan'] ?? 'Menunggu Review');
    $allowed_status = ['Menunggu Review', 'Disetujui', 'Ditolak', 'Selesai'];
    $status_baru = in_array($status_raw, $allowed_status, true) ? $status_raw : 'Menunggu Review';

    if ($id_retur !== false && $id_retur > 0) {
        $stmt_upd = mysqli_prepare(
            $koneksi,
            "UPDATE pengembalian_pesanan SET status_pengajuan = ? WHERE id_pengembalian = ?"
        );
        if ($stmt_upd) {
            mysqli_stmt_bind_param($stmt_upd, 'si', $status_baru, $id_retur);
            if (mysqli_stmt_execute($stmt_upd)) {
                $pesan_sukses = 'Status pengajuan berhasil diperbarui menjadi ' . $status_baru . '.';
            } else {
                $pesan_error = 'Gagal memperbarui status pengajuan.';
            }
            mysqli_stmt_close($stmt_upd);
        }
    }
}

// Ambil daftar pesanan untuk dropdown pilihan cepat
$daftar_pesanan = [];
$q_orders = mysqli_query($koneksi, "SELECT id_pesanan, nama_pemesan, total_harga FROM pesanan ORDER BY id_pesanan DESC LIMIT 100");
if ($q_orders) {
    while ($o = mysqli_fetch_assoc($q_orders)) {
        $daftar_pesanan[] = $o;
    }
}

// Ambil seluruh data pengembalian & penukaran
$query_retur = "SELECT r.*, p.nama_pemesan, p.nomor_telepon, p.detail_pesanan, p.total_harga
                FROM pengembalian_pesanan r
                LEFT JOIN pesanan p ON r.id_pesanan = p.id_pesanan
                ORDER BY r.id_pengembalian DESC";
$result_retur = mysqli_query($koneksi, $query_retur);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pengembalian & Penukaran - Mamah Catering</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 0; }
        body { background-color: #f8fafc; color: #1e293b; padding: 28px; }
        .container { max-width: 1300px; margin: 0 auto; background: #fff; padding: 28px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 20px -2px rgba(0,0,0,0.05); }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 22px; border-bottom: 1px solid #f1f5f9; padding-bottom: 16px; }
        .header h1 { font-size: 22px; font-weight: 800; color: #0f172a; margin-bottom: 4px; }
        .header p { font-size: 13px; color: #64748b; }
        .btn-back { background: #475569; color: #fff; padding: 10px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; }
        .btn-back:hover { background: #334155; }
        .alert { padding: 12px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 13px; font-weight: 600; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .form-panel { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px; margin-bottom: 24px; }
        .form-panel h2 { font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 14px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; }
        .form-group label { display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px; }
        .form-group input, .form-group select { width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; background: #fff; }
        .btn-submit { background: #0284c7; color: #fff; border: none; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
        .btn-submit:hover { background: #0369a1; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        th { background: #f1f5f9; color: #475569; font-weight: 700; padding: 12px 14px; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; color: #334155; }
        tr:hover td { background: #f8fafc; }
        .select-status { padding: 6px 10px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-size: 12px; font-weight: 600; cursor: pointer; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1>Manajemen Pengembalian &amp; Penukaran</h1>
            <p>Kelola pengajuan refund, penukaran menu, dan penyesuaian porsi pesanan pelanggan</p>
        </div>
        <a href="admin.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Kembali ke Dashboard</a>
    </div>

    <?php if ($pesan_sukses !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($pesan_sukses, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <?php if ($pesan_error !== ''): ?>
        <div class="alert alert-error"><?= htmlspecialchars($pesan_error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="form-panel">
        <h2><i class="fa-solid fa-rotate-left"></i> Catat Pengajuan Pengembalian / Penukaran</h2>
        <form method="POST">
            <div class="form-grid">
                <div class="form-group">
                    <label for="id_pesanan">Pesanan (ID MC-xxx) *</label>
                    <select name="id_pesanan" id="id_pesanan" required>
                        <option value="">-- Pilih Pesanan --</option>
                        <?php foreach ($daftar_pesanan as $ord): ?>
                            <?php $oid = (int) $ord['id_pesanan']; ?>
                            <option value="<?= $oid; ?>">
                                <?= htmlspecialchars(format_mc_id($oid) . ' - ' . ($ord['nama_pemesan'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="jenis_pengajuan">Jenis Pengajuan *</label>
                    <select name="jenis_pengajuan" id="jenis_pengajuan" required>
                        <option value="Pengembalian Dana">Pengembalian Dana</option>
                        <option value="Penukaran Menu">Penukaran Menu</option>
                        <option value="Penyesuaian Porsi">Penyesuaian Porsi</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="nominal_penyesuaian">Nominal Penyesuaian (Rp)</label>
                    <input type="number" name="nominal_penyesuaian" id="nominal_penyesuaian" min="0" value="0" placeholder="0">
                </div>

                <div class="form-group">
                    <label for="alasan">Alasan / Keluhan Pelanggan *</label>
                    <input type="text" name="alasan" id="alasan" required placeholder="Contoh: Salah varian menu / kurang porsi">
                </div>

                <div class="form-group">
                    <label for="catatan_admin">Catatan Tindakan Admin</label>
                    <input type="text" name="catatan_admin" id="catatan_admin" placeholder="Contoh: Dikirim ulang menu pengganti">
                </div>
            </div>

            <div style="margin-top: 14px;">
                <button type="submit" name="tambah_pengembalian" value="1" class="btn-submit">
                    <i class="fa-solid fa-plus"></i> Simpan Pengajuan
                </button>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>ID Pesanan</th>
                    <th>Pelanggan</th>
                    <th>Jenis</th>
                    <th>Alasan &amp; Catatan</th>
                    <th>Nominal</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_retur && mysqli_num_rows($result_retur) > 0): ?>
                    <?php while ($r = mysqli_fetch_assoc($result_retur)): ?>
                        <?php
                            $oid_r = (int) ($r['id_pesanan'] ?? 0);
                            $code_r = $oid_r > 0 ? format_mc_id($oid_r) : '-';
                            $st_r = $r['status_pengajuan'] ?? 'Menunggu Review';
                        ?>
                        <tr>
                            <td><b><?= htmlspecialchars($code_r, ENT_QUOTES, 'UTF-8'); ?></b></td>
                            <td>
                                <b><?= htmlspecialchars($r['nama_pemesan'] ?? 'Pelanggan', ENT_QUOTES, 'UTF-8'); ?></b><br>
                                <small style="color:#64748b;"><?= htmlspecialchars($r['nomor_telepon'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></small>
                            </td>
                            <td><span style="font-weight:700; color:#0284c7;"><?= htmlspecialchars($r['jenis_pengajuan'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td>
                                <div><?= htmlspecialchars($r['alasan'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if (!empty($r['catatan_admin'])): ?>
                                    <small style="color:#64748b;">Catatan: <?= htmlspecialchars($r['catatan_admin'], ENT_QUOTES, 'UTF-8'); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><b>Rp <?= number_format((float) ($r['nominal_penyesuaian'] ?? 0), 0, ',', '.'); ?></b></td>
                            <td>
                                <form method="POST" style="margin:0;">
                                    <input type="hidden" name="id_pengembalian" value="<?= (int) $r['id_pengembalian']; ?>">
                                    <select name="status_pengajuan" class="select-status" onchange="this.form.submit()">
                                        <?php foreach (['Menunggu Review', 'Disetujui', 'Ditolak', 'Selesai'] as $opt_st): ?>
                                            <option value="<?= $opt_st; ?>" <?= $st_r === $opt_st ? 'selected' : ''; ?>><?= $opt_st; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="hidden" name="update_status_retur" value="1">
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; color:#94a3b8; padding:32px;">Belum ada data pengembalian atau penukaran pesanan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>