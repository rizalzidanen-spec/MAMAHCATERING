<?php
session_start();

if (!isset($_SESSION['admin_login']) || $_SESSION['admin_login'] !== true) {
    header("Location: login_admin.php");
    exit;
}

include 'koneksi.php';

$customers = [];
$query_crm = "SELECT
                nama_pemesan,
                nomor_telepon,
                MAX(alamat) AS alamat_terakhir,
                COUNT(*) AS jumlah_pesanan,
                COALESCE(SUM(total_harga), 0) AS total_belanja,
                MAX(tanggal_pesan) AS order_terakhir,
                MAX(id_pesanan) AS id_terakhir
              FROM pesanan
              GROUP BY nomor_telepon, nama_pemesan
              ORDER BY total_belanja DESC, id_terakhir DESC";

$res_crm = mysqli_query($koneksi, $query_crm);
if ($res_crm) {
    while ($c = mysqli_fetch_assoc($res_crm)) {
        $total_belanja = (float) ($c['total_belanja'] ?? 0);
        $jumlah_order  = (int) ($c['jumlah_pesanan'] ?? 0);

        if ($total_belanja >= 5000000 || $jumlah_order >= 5) {
            $segment = 'VIP';
        } elseif ($jumlah_order >= 2) {
            $segment = 'Pelanggan Tetap';
        } else {
            $segment = 'Pelanggan Baru';
        }

        $c['segment'] = $segment;
        $customers[] = $c;
    }
}

$total_pelanggan = count($customers);
$total_vip = count(array_filter($customers, fn($x) => $x['segment'] === 'VIP'));
$total_repeat = count(array_filter($customers, fn($x) => $x['segment'] === 'Pelanggan Tetap'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM Pelanggan - Mamah Catering</title>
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
        .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 22px; }
        .stat-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; }
        .stat-card small { display: block; font-size: 12px; color: #64748b; font-weight: 600; margin-bottom: 6px; }
        .stat-card strong { font-size: 22px; color: #0f172a; }
        .search-bar { margin-bottom: 18px; }
        .search-bar input { width: 100%; max-width: 420px; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 13px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        th { background: #f1f5f9; color: #475569; font-weight: 700; padding: 12px 14px; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; color: #334155; }
        tr:hover td { background: #f8fafc; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; }
        .badge-vip { background: #fef3c7; color: #b45309; }
        .badge-tetap { background: #e0f2fe; color: #0369a1; }
        .badge-baru { background: #ecfdf5; color: #047857; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1>CRM &amp; Data Pelanggan</h1>
            <p>Riwayat transaksi, nilai belanja, dan segmentasi pelanggan Mamah Catering</p>
        </div>
        <a href="admin.php" class="btn-back"><i class="fa-solid fa-arrow-left"></i> Kembali ke Dashboard</a>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <small>Total Pelanggan Terdata</small>
            <strong><?= $total_pelanggan; ?></strong>
        </div>
        <div class="stat-card">
            <small>Pelanggan Tetap (Repeat Order)</small>
            <strong><?= $total_repeat; ?></strong>
        </div>
        <div class="stat-card">
            <small>Pelanggan VIP</small>
            <strong><?= $total_vip; ?></strong>
        </div>
    </div>

    <div class="search-bar">
        <input type="text" id="crmSearch" onkeyup="filterCrm()" placeholder="Cari nama pelanggan, nomor telepon, atau alamat...">
    </div>

    <div class="table-responsive">
        <table id="crmTable">
            <thead>
                <tr>
                    <th>Pelanggan</th>
                    <th>Alamat Terakhir</th>
                    <th>Jumlah Order</th>
                    <th>Total Belanja</th>
                    <th>Order Terakhir</th>
                    <th>Segmen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($customers) > 0): ?>
                    <?php foreach ($customers as $c): ?>
                        <?php
                            $seg = $c['segment'];
                            $badge_class = 'badge-baru';
                            if ($seg === 'VIP') $badge_class = 'badge-vip';
                            elseif ($seg === 'Pelanggan Tetap') $badge_class = 'badge-tetap';
                            $tgl_last = !empty($c['order_terakhir']) ? date('d M Y', strtotime($c['order_terakhir'])) : '-';
                        ?>
                        <tr>
                            <td>
                                <b><?= htmlspecialchars($c['nama_pemesan'] ?? '', ENT_QUOTES, 'UTF-8'); ?></b><br>
                                <small style="color:#64748b;"><?= htmlspecialchars($c['nomor_telepon'] ?? '', ENT_QUOTES, 'UTF-8'); ?></small>
                            </td>
                            <td><?= htmlspecialchars($c['alamat_terakhir'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><b><?= (int) ($c['jumlah_pesanan'] ?? 0); ?>x</b></td>
                            <td><b>Rp <?= number_format((float) ($c['total_belanja'] ?? 0), 0, ',', '.'); ?></b></td>
                            <td><?= htmlspecialchars($tgl_last, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><span class="badge <?= $badge_class; ?>"><?= htmlspecialchars($seg, ENT_QUOTES, 'UTF-8'); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; color:#94a3b8; padding:32px;">Belum ada data pelanggan dari pesanan.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function filterCrm() {
    const q = document.getElementById('crmSearch').value.toLowerCase();
    document.querySelectorAll('#crmTable tbody tr').forEach((row) => {
        row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
    });
}
</script>
</body>
</html>