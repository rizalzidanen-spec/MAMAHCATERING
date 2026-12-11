<?php
session_start();
if (!isset($_SESSION['admin_login']) || $_SESSION['admin_login'] !== true) {
    header("Location: login_admin.php");
    exit;
}
include 'koneksi.php';
require_once __DIR__ . '/inventaris_helper.php';

pastikan_tabel_mutasi_inventaris($koneksi);

// 1. Tambah bahan baru
if (isset($_POST['tambah'])) {
    $nama = mysqli_real_escape_string($koneksi, $_POST['nama_bahan']);
    $stok = (float) $_POST['stok'];
    $satuan = mysqli_real_escape_string($koneksi, $_POST['satuan']);
    $harga = (float) $_POST['harga_perkiraan'];
    mysqli_query($koneksi, "INSERT INTO bahan_baku (nama_bahan, stok, satuan, harga_satuan) VALUES ('$nama', $stok, '$satuan', $harga)");
    $id_baru = (int) mysqli_insert_id($koneksi);
    if ($id_baru > 0 && $stok > 0) {
        $stmt_m = @mysqli_prepare(
            $koneksi,
            "INSERT IGNORE INTO mutasi_inventaris (id_bahan, id_referensi, sumber, tipe, jumlah, keterangan, tanggal_mutasi)
             VALUES (?, ?, 'master_bahan', 'masuk', ?, 'Stok awal bahan baru', NOW())"
        );
        if ($stmt_m) {
            mysqli_stmt_bind_param($stmt_m, 'iid', $id_baru, $id_baru, $stok);
            @mysqli_stmt_execute($stmt_m);
            mysqli_stmt_close($stmt_m);
        }
    }
    header("Location: bahan_baku.php");
    exit;
}

// 2. Update stok cepat
if (isset($_POST['update_stok'])) {
    $id = (int) $_POST['id_bahan'];
    $stok_baru = (float) $_POST['stok_baru'];
    $q_lama = @mysqli_query($koneksi, "SELECT stok FROM bahan_baku WHERE id_bahan = $id LIMIT 1");
    $stok_lama = 0.0;
    if ($q_lama && $r_lama = mysqli_fetch_assoc($q_lama)) {
        $stok_lama = (float) ($r_lama['stok'] ?? 0);
        mysqli_free_result($q_lama);
    }
    mysqli_query($koneksi, "UPDATE bahan_baku SET stok = $stok_baru WHERE id_bahan = $id");
    $selisih = $stok_baru - $stok_lama;
    if ($id > 0 && abs($selisih) > 0.0001) {
        $tipe_m = ($selisih > 0) ? 'masuk' : 'keluar';
        $jml_m = abs($selisih);
        $ref_m = time();
        $ket_m = 'Update stok manual (' . $stok_lama . ' -> ' . $stok_baru . ')';
        $stmt_u = @mysqli_prepare(
            $koneksi,
            "INSERT IGNORE INTO mutasi_inventaris (id_bahan, id_referensi, sumber, tipe, jumlah, keterangan, tanggal_mutasi)
             VALUES (?, ?, 'update_manual', ?, ?, ?, NOW())"
        );
        if ($stmt_u) {
            mysqli_stmt_bind_param($stmt_u, 'iisds', $id, $ref_m, $tipe_m, $jml_m, $ket_m);
            @mysqli_stmt_execute($stmt_u);
            mysqli_stmt_close($stmt_u);
        }
    }
    header("Location: bahan_baku.php");
    exit;
}

// 3. Catat pengeluaran belanja harian + sinkron stok bahan yang cocok
if (isset($_POST['catat_belanja'])) {
    $tgl = date('Y-m-d');
    $keperluan_input = trim((string) ($_POST['keperluan'] ?? ''));
    $keperluan = "Belanja Pasar: " . mysqli_real_escape_string($koneksi, $keperluan_input);
    $biaya = (float) $_POST['total_biaya'];
    mysqli_begin_transaction($koneksi);
    $ok_belanja = (bool) mysqli_query($koneksi, "INSERT INTO catat_belanja (tanggal, keperluan, total_biaya) VALUES ('$tgl', '$keperluan', $biaya)");
    $id_belanja_baru = (int) mysqli_insert_id($koneksi);
    if ($ok_belanja && $id_belanja_baru > 0) {
        sinkronkan_stok_belanja($koneksi, $id_belanja_baru, $keperluan_input);
        mysqli_commit($koneksi);
    } else {
        mysqli_rollback($koneksi);
    }
    header("Location: bahan_baku.php");
    exit;
}

// 4. Reset Semua Stok Jadi 0
if (isset($_POST['kosongkan_stok'])) {
    mysqli_query($koneksi, "UPDATE bahan_baku SET stok = 0");
    header("Location: bahan_baku.php");
    exit;
}

// Hapus bahan
if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];
    mysqli_query($koneksi, "DELETE FROM bahan_baku WHERE id_bahan = $id");
    header("Location: bahan_baku.php");
    exit;
}

$bahan = mysqli_query($koneksi, "SELECT * FROM bahan_baku ORDER BY nama_bahan ASC");

// Ambil riwayat belanja pasar manual (tidak mengandung kata 'Modal Otomatis')
$riwayat_belanja = mysqli_query($koneksi, "SELECT * FROM catat_belanja WHERE keperluan NOT LIKE '%Modal Otomatis%' ORDER BY id_belanja DESC LIMIT 10");

// Ambil riwayat pemotongan bahan dari pesanan (mengandung kata 'Modal Otomatis')
$riwayat_pemakaian = mysqli_query($koneksi, "SELECT * FROM catat_belanja WHERE keperluan LIKE '%Modal Otomatis%' ORDER BY id_belanja DESC LIMIT 10");

// Ambil riwayat mutasi inventaris otomatis
$riwayat_mutasi = @mysqli_query(
    $koneksi,
    "SELECT m.*, b.nama_bahan, b.satuan
     FROM mutasi_inventaris m
     LEFT JOIN bahan_baku b ON b.id_bahan = m.id_bahan
     ORDER BY m.id_mutasi DESC LIMIT 15"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kelola Stok & Belanja - Mamah Catering</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; font-family: sans-serif; margin: 0; padding: 0; }
        body { background: #f8fafc; color: #1e293b; padding: 25px 30px; }
        
        /* Lebar container diperlebar jadi 1400px agar sejajar dengan dashboard */
        .box { max-width: 1400px; margin: 0 auto; background: #fff; padding: 32px; border-radius: 16px; border: 1px solid #cbd5e1; box-shadow: 0 4px 25px -4px rgba(0,0,0,0.05); }
        
        h2 { margin-bottom: 24px; color: #0f172a; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 16px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 30px; }
        .card { background: #f8fafc; padding: 20px; border-radius: 12px; border: 1px solid #e2e8f0; }
        .card h3 { margin-bottom: 12px; font-size: 15px; color: #334155; }
        input, select { width: 100%; padding: 10px 14px; margin-bottom: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; }
        button { padding: 10px 16px; background: #3b82f6; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; }
        button:hover { background: #2563eb; }
        
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
        th, td { padding: 12px 16px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f1f5f9; color: #475569; font-weight: 700; }
        .btn-kembali { background: #64748b; color: #fff; text-decoration: none; padding: 8px 14px; font-size: 13px; border-radius: 8px; font-weight: 600; }
        
        .section-title { margin-top: 35px; margin-bottom: 10px; font-size: 18px; color: #0f172a; display: flex; align-items: center; gap: 8px; }
        .badge-stok { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; }
        .stok-aman { background: #dcfce7; color: #15803d; }
        .stok-menipis { background: #fee2e2; color: #b91c1c; }
    </style>
</head>
<body>

<div class="box">
    <h2>
        <span><i class="fa-solid fa-boxes-stacked"></i> Kelola Stok & Riwayat Belanja Bahan Baku</span>
        <a href="admin.php" class="btn-kembali"><i class="fa-solid fa-arrow-left"></i> Kembali ke Dashboard</a>
    </h2>

    <div class="grid">
        <!-- Form Tambah Master Bahan -->
        <div class="card">
            <h3><i class="fa-solid fa-plus"></i> Tambah Master Bahan Baru</h3>
            <form method="POST">
                <input type="text" name="nama_bahan" placeholder="Nama Bahan (Contoh: Ayam, Beras)" required>
                <div style="display:flex; gap:8px;">
                    <input type="number" step="0.01" name="stok" value="0" placeholder="Stok Awal" required style="flex:2;">
                    <input type="text" name="satuan" placeholder="Satuan (kg/pcs/liter)" required style="flex:1;">
                </div>
                <input type="number" step="100" name="harga_perkiraan" placeholder="Harga Satuan (Rp)" required>
                <button type="submit" name="tambah">Simpan Master Bahan</button>
            </form>
        </div>

        <!-- Form Catat Belanja -->
        <div class="card">
            <h3><i class="fa-solid fa-cart-shopping"></i> Catat Pengeluaran Belanja Pasar</h3>
            <form method="POST">
                <input type="text" name="keperluan" placeholder="Keterangan (Contoh: Beli Ayam & Beras di Pasar Pagi)" required>
                <input type="number" step="100" name="total_biaya" placeholder="Total Uang Keluar (Rp)" required>
                <button type="submit" name="catat_belanja" style="background: #10b981;">Catat Pengeluaran Belanja</button>
            </form>
        </div>
    </div>

    <!-- Tabel Daftar Stok -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px;">
        <h3 class="section-title" style="margin-top:0;"><i class="fa-solid fa-warehouse"></i> Stok Bahan Baku di Gudang</h3>
        <form method="POST" onsubmit="return confirm('Reset semua sisa stok menjadi 0?')">
            <button type="submit" name="kosongkan_stok" style="background: #ef4444; padding: 6px 12px; font-size: 12px;">
                <i class="fa-solid fa-rotate-left"></i> Reset Semua Stok ke 0
            </button>
        </form>
    </div>

    <table>
        <tr>
            <th>Nama Bahan</th>
            <th>Sisa Stok Gudang</th>
            <th>Status Stok</th>
            <th>Harga Satuan</th>
            <th>Aksi</th>
        </tr>
        <?php while($b = mysqli_fetch_assoc($bahan)): ?>
        <?php $sisa_stok = (float) ($b['stok'] ?? 0); $menipis = ($sisa_stok <= 5); ?>
        <tr>
            <td><b><?= htmlspecialchars($b['nama_bahan']); ?></b></td>
            <td>
                <form method="POST" style="display:flex; gap:8px; align-items:center; margin:0;">
                    <input type="hidden" name="id_bahan" value="<?= $b['id_bahan']; ?>">
                    <input type="number" step="0.01" name="stok_baru" value="<?= $b['stok']; ?>" style="width:100px; margin-bottom:0;">
                    <span><?= htmlspecialchars($b['satuan']); ?></span>
                    <button type="submit" name="update_stok" style="padding:6px 12px; font-size:12px; background:#10b981;">Update</button>
                </form>
            </td>
            <td>
                <span class="badge-stok <?= $menipis ? 'stok-menipis' : 'stok-aman'; ?>">
                    <?= $menipis ? 'Stok Menipis' : 'Aman'; ?>
                </span>
            </td>
            <td>Rp <?= number_format($b['harga_satuan'], 0, ',', '.'); ?></td>
            <td>
                <a href="bahan_baku.php?hapus=<?= $b['id_bahan']; ?>" onclick="return confirm('Hapus bahan ini?')" style="color:#ef4444; font-weight:600;"><i class="fa-solid fa-trash"></i> Hapus</a>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>

    <!-- Tabel 1: Riwayat Belanja Pasar Manual -->
    <h3 class="section-title"><i class="fa-solid fa-receipt"></i> Riwayat Belanja Pasar (Manual)</h3>
    <table>
        <tr>
            <th>Tanggal</th>
            <th>Keterangan Belanja</th>
            <th>Total Biaya Keluar</th>
        </tr>
        <?php if(mysqli_num_rows($riwayat_belanja) > 0): ?>
            <?php while($r1 = mysqli_fetch_assoc($riwayat_belanja)): ?>
            <tr>
                <td><?= date('d M Y', strtotime($r1['tanggal'])); ?></td>
                <td><?= htmlspecialchars($r1['keperluan']); ?></td>
                <td style="color:#ef4444; font-weight:bold;">Rp <?= number_format($r1['total_biaya'], 0, ',', '.'); ?></td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="3" style="text-align:center; color:#94a3b8; padding:20px;">Belum ada catatan belanja pasar.</td></tr>
        <?php endif; ?>
    </table>

    <!-- Tabel 2: Riwayat Pemakaian Bahan dari Pesanan (Otomatis) -->
    <h3 class="section-title"><i class="fa-solid fa-clipboard-list"></i> Riwayat Pemotongan Bahan dari Pesanan (Otomatis)</h3>
    <table>
        <tr>
            <th>Tanggal Diproses</th>
            <th>Keterangan Pesanan Masuk</th>
            <th>Estimasi Nilai Bahan Terpakai</th>
        </tr>
        <?php if(mysqli_num_rows($riwayat_pemakaian) > 0): ?>
            <?php while($r2 = mysqli_fetch_assoc($riwayat_pemakaian)): ?>
            <tr>
                <td><?= date('d M Y', strtotime($r2['tanggal'])); ?></td>
                <td><?= htmlspecialchars($r2['keperluan']); ?></td>
                <td style="color:#2563eb; font-weight:bold;">Rp <?= number_format($r2['total_biaya'], 0, ',', '.'); ?></td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="3" style="text-align:center; color:#94a3b8; padding:20px;">Belum ada riwayat pemotongan pesanan otomatis.</td></tr>
        <?php endif; ?>
    </table>

    <!-- Tabel 3: Riwayat Mutasi Inventaris Otomatis -->
    <h3 class="section-title"><i class="fa-solid fa-arrow-right-arrow-left"></i> Riwayat Mutasi Inventaris Otomatis</h3>
    <table>
        <tr>
            <th>Waktu</th>
            <th>Bahan</th>
            <th>Tipe</th>
            <th>Jumlah</th>
            <th>Keterangan</th>
        </tr>
        <?php if($riwayat_mutasi && mysqli_num_rows($riwayat_mutasi) > 0): ?>
            <?php while($rm = mysqli_fetch_assoc($riwayat_mutasi)): ?>
            <?php $is_masuk = (($rm['tipe'] ?? '') === 'masuk'); ?>
            <tr>
                <td><?= date('d M Y H:i', strtotime($rm['tanggal_mutasi'])); ?></td>
                <td><b><?= htmlspecialchars($rm['nama_bahan'] ?? ('Bahan #' . ($rm['id_bahan'] ?? 0))); ?></b></td>
                <td>
                    <span class="badge-stok <?= $is_masuk ? 'stok-aman' : 'stok-menipis'; ?>">
                        <?= $is_masuk ? 'Masuk' : 'Keluar'; ?>
                    </span>
                </td>
                <td><?= htmlspecialchars((string) ($rm['jumlah'] ?? 0)) . ' ' . htmlspecialchars((string) ($rm['satuan'] ?? '')); ?></td>
                <td><?= htmlspecialchars($rm['keterangan'] ?? ''); ?></td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="5" style="text-align:center; color:#94a3b8; padding:20px;">Belum ada catatan mutasi inventaris.</td></tr>
        <?php endif; ?>
    </table>
</div>

</body>
</html>