<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

// Tangkap filter harian / bulanan dari GET
$filter_jenis = $_GET['filter_jenis'] ?? 'semua';
$tanggal_filter = $_GET['tanggal'] ?? date('Y-m-d');
$bulan_filter = $_GET['bulan'] ?? date('Y-m');
$export_excel = (isset($_GET['export']) && $_GET['export'] === 'excel');

// Deteksi struktur kolom database secara aman
try {
    $cols_u = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $col_u_id = in_array('id', $cols_u) ? 'id' : 'id_user';

    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
    $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';
    $col_t_date = in_array('tanggal', $cols_t) ? 'tanggal' : 'created_at';
    $col_t_total = in_array('total_harga', $cols_t) ? 'total_harga' : 'total';

    // Query Ringkasan berdasarkan filter
    if ($filter_jenis == 'harian') {
        $sql_sum = "SELECT SUM({$col_t_total}) FROM transaksi WHERE DATE({$col_t_date}) = " . $pdo->quote($tanggal_filter);
        $sql_count = "SELECT COUNT(*) FROM transaksi WHERE DATE({$col_t_date}) = " . $pdo->quote($tanggal_filter);
    } elseif ($filter_jenis == 'bulanan') {
        $sql_sum = "SELECT SUM({$col_t_total}) FROM transaksi WHERE DATE_FORMAT({$col_t_date}, '%Y-%m') = " . $pdo->quote($bulan_filter);
        $sql_count = "SELECT COUNT(*) FROM transaksi WHERE DATE_FORMAT({$col_t_date}, '%Y-%m') = " . $pdo->quote($bulan_filter);
    } else {
        $sql_sum = "SELECT SUM({$col_t_total}) FROM transaksi";
        $sql_count = "SELECT COUNT(*) FROM transaksi";
    }

    $total_pendapatan = $pdo->query($sql_sum)->fetchColumn() ?: 0;
    $total_transaksi  = $pdo->query($sql_count)->fetchColumn() ?: 0;

} catch (PDOException $e) {
    $total_pendapatan = 0;
    $total_transaksi  = 0;
}

// Helper resolusi nama pelanggan (termasuk pelanggan walk-in tanpa akun users)
function resolveNamaPelangganKeuangan(array $row, array $rowsPelanggan, int $walkInCounter): string {
    $namaLangsung = trim((string)($row['nama_pelanggan'] ?? $row['nama'] ?? ''));
    if ($namaLangsung !== '' && $namaLangsung !== '-') {
        return $namaLangsung;
    }

    $emailLangsung = trim((string)($row['email'] ?? ''));
    if ($emailLangsung !== '' && $emailLangsung !== '-') {
        return $emailLangsung;
    }

    if (!empty($rowsPelanggan)) {
        $jenisTrx = trim((string)($row['jenis_pesanan'] ?? $row['jenis_layanan'] ?? $row['layanan'] ?? ''));
        $beratTrx = isset($row['berat']) && $row['berat'] !== '' ? (float)$row['berat'] : null;

        if ($jenisTrx !== '') {
            foreach ($rowsPelanggan as $rp) {
                if (strcasecmp(trim((string)($rp['jenis_pesanan'] ?? $rp['layanan'] ?? '')), $jenisTrx) === 0) {
                    $nm = trim((string)($rp['nama_pelanggan'] ?? $rp['nama'] ?? ''));
                    if ($nm !== '') return $nm;
                }
            }
        }

        if ($beratTrx !== null && $beratTrx > 0) {
            foreach ($rowsPelanggan as $rp) {
                if (isset($rp['berat']) && $rp['berat'] !== '' && (float)$rp['berat'] === $beratTrx) {
                    $nm = trim((string)($rp['nama_pelanggan'] ?? $rp['nama'] ?? ''));
                    if ($nm !== '') return $nm;
                }
            }
        }

        if (isset($rowsPelanggan[$walkInCounter])) {
            $nm = trim((string)($rowsPelanggan[$walkInCounter]['nama_pelanggan'] ?? $rowsPelanggan[$walkInCounter]['nama'] ?? ''));
            if ($nm !== '') return $nm;
        }

        $nmPertama = trim((string)($rowsPelanggan[0]['nama_pelanggan'] ?? $rowsPelanggan[0]['nama'] ?? ''));
        if ($nmPertama !== '') {
            return $nmPertama;
        }
    }

    $uid = $row['id_user'] ?? $row['user_id'] ?? '0';
    return ((string)$uid === '0' || $uid === '') ? 'Pelanggan Walk-In' : ('Pelanggan #' . $uid);
}

$rowsPelangganKeuangan = [];
try {
    $colsPelK = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($colsPelK)) {
        $ordPelK = in_array('id_pelanggan', $colsPelK) ? " ORDER BY id_pelanggan DESC" : (in_array('id', $colsPelK) ? " ORDER BY id DESC" : "");
        $rowsPelangganKeuangan = $pdo->query("SELECT * FROM pelanggan{$ordPelK}")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $ePelK) {
    $rowsPelangganKeuangan = [];
}

// Export langsung ke file Excel (.xls) sesuai filter yang dipilih
if ($export_excel) {
    $rowsExcel = [];
    try {
        if ($filter_jenis == 'harian') {
            $stmtEx = $pdo->prepare("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} WHERE DATE(t.{$col_t_date}) = ? ORDER BY t.{$col_t_id} DESC");
            $stmtEx->execute([$tanggal_filter]);
            $labelPeriode = "Harian_" . $tanggal_filter;
            $teksPeriode = "Periode Harian: " . date('d-m-Y', strtotime($tanggal_filter));
        } elseif ($filter_jenis == 'bulanan') {
            $stmtEx = $pdo->prepare("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} WHERE DATE_FORMAT(t.{$col_t_date}, '%Y-%m') = ? ORDER BY t.{$col_t_id} DESC");
            $stmtEx->execute([$bulan_filter]);
            $labelPeriode = "Bulanan_" . $bulan_filter;
            $teksPeriode = "Periode Bulanan: " . $bulan_filter;
        } else {
            $stmtEx = $pdo->query("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} ORDER BY t.{$col_t_id} DESC");
            $labelPeriode = "Semua_Waktu";
            $teksPeriode = "Periode: Semua Waktu";
        }
        $rowsExcel = $stmtEx->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $eEx) {
        $rowsExcel = [];
        $labelPeriode = "Laporan";
        $teksPeriode = "Periode: Semua Waktu";
    }

    $namaFile = "Laporan_Keuangan_ACS_Laundry_" . $labelPeriode . "_" . date('Ymd_His') . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$namaFile\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "\xEF\xBB\xBF";
    echo "<table border='1'>";
    echo "<tr><th colspan='5' style='background-color:#1e3a8a;color:#ffffff;font-size:14pt;height:30px;'>ACS LAUNDRY - LAPORAN KEUANGAN TRANSAKSI</th></tr>";
    echo "<tr><th colspan='5' style='background-color:#e0f2fe;color:#0f172a;'>" . htmlspecialchars($teksPeriode) . " | Dicetak: " . date('d-m-Y H:i:s') . "</th></tr>";
    echo "<tr><th colspan='3' style='background-color:#ecfdf5;text-align:left;'>Total Pendapatan</th><th colspan='2' style='background-color:#ecfdf5;text-align:right;'>Rp " . number_format((float)$total_pendapatan, 0, ',', '.') . "</th></tr>";
    echo "<tr><th colspan='3' style='background-color:#eff6ff;text-align:left;'>Jumlah Transaksi</th><th colspan='2' style='background-color:#eff6ff;text-align:right;'>" . number_format((int)$total_transaksi, 0, ',', '.') . " Transaksi</th></tr>";
    echo "<tr><td colspan='5'></td></tr>";
    echo "<tr style='background-color:#0f172a;color:#ffffff;font-weight:bold;'>
            <th>No</th>
            <th>ID Transaksi</th>
            <th>Tanggal</th>
            <th>Pelanggan</th>
            <th>Jumlah Nominal (Rp)</th>
          </tr>";

    if (count($rowsExcel) > 0) {
        $noEx = 1;
        $walkInIdxEx = 0;
        foreach ($rowsExcel as $rEx) {
            $idTrxEx = $rEx[$col_t_id] ?? $rEx['id_transaksi'] ?? $rEx['id'] ?? '';
            $namaEx = resolveNamaPelangganKeuangan($rEx, $rowsPelangganKeuangan, $walkInIdxEx);
            if (empty($rEx['nama']) && empty($rEx['email']) && empty($rEx['nama_pelanggan'])) {
                $walkInIdxEx++;
            }
            $nomEx = (float)($rEx[$col_t_total] ?? $rEx['total_harga'] ?? $rEx['total'] ?? 0);
            $tglEx = $rEx[$col_t_date] ?? $rEx['tanggal'] ?? $rEx['created_at'] ?? '';
            echo "<tr>
                    <td align='center'>" . $noEx++ . "</td>
                    <td>#TRX-" . htmlspecialchars((string)$idTrxEx) . "</td>
                    <td>" . htmlspecialchars((string)$tglEx) . "</td>
                    <td>" . htmlspecialchars((string)$namaEx) . "</td>
                    <td align='right'>" . $nomEx . "</td>
                  </tr>";
        }
    } else {
        echo "<tr><td colspan='5' align='center'>Belum ada rincian transaksi masuk untuk periode ini.</td></tr>";
    }
    echo "</table>";
    exit();
}

$excelQueryParams = [
    'filter_jenis' => $filter_jenis,
    'tanggal'      => $tanggal_filter,
    'bulan'        => $bulan_filter,
    'export'       => 'excel',
];
$excelUrl = '?' . http_build_query($excelQueryParams);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuangan - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background: linear-gradient(135deg, #ecfdf5 0%, #f1f5f9 55%, #e0f2fe 100%);
            min-height: 100vh;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .desktop-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            z-index: 1020;
        }
        .main-wrapper { flex: 1; min-width: 0; margin-left: 260px; display: flex; flex-direction: column; }
        .main-content { flex: 1; min-width: 0; padding: 25px; overflow-x: auto; width: 100%; }

        .mobile-navbar {
            display: none;
            background: linear-gradient(90deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff;
            padding: 12px 20px;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.25);
        }
        .offcanvas .sidebar-container {
            width: 100% !important;
            min-width: 100% !important;
            max-width: 100% !important;
            height: 100% !important;
            min-height: 100% !important;
        }

        .page-banner {
            background: linear-gradient(135deg, #047857 0%, #0d9488 55%, #0284c7 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 24px -8px rgba(4, 120, 87, 0.35);
        }
        .stat-card {
            border: none;
            border-radius: 14px;
            color: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            transition: transform 0.2s ease;
        }
        .stat-card:hover { transform: translateY(-2px); }
        .stat-green { background: linear-gradient(135deg, #059669, #10b981); }
        .stat-blue { background: linear-gradient(135deg, #1d4ed8, #3b82f6); }
        .card-custom {
            background: white;
            border-radius: 14px;
            border: 1px solid #d1fae5;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
        }
        .table thead th {
            background: linear-gradient(135deg, #0f172a 0%, #065f46 100%);
            color: #ffffff;
            border: none;
            padding: 13px 14px;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            white-space: nowrap;
        }
        .table tbody tr:nth-child(even) { background-color: #f0fdf4; }
        .table tbody tr:hover { background-color: #ecfdf5; }
        .trx-code-pill {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }
        .nominal-pill {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }

        /* Kop surat khusus cetak (hidden di layar normal) */
        .print-header { display: none; }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content { padding: 16px; }
        }

        /* Pengaturan khusus saat halaman dicetak / simpan PDF */
        @media print {
            @page {
                size: A4;
                margin: 1.5cm;
            }
            body { 
                background: white !important; 
                background-color: white !important; 
                display: block !important; 
                font-size: 12pt;
                color: #212529 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .mobile-navbar, .offcanvas, .desktop-sidebar, .sidebar, button, .btn, .no-print, form, .page-banner { 
                display: none !important; 
            }
            .app-container, .main-wrapper, .main-content {
                display: block !important;
                padding: 0 !important; 
                margin: 0 !important;
                width: 100% !important;
            }
            .stat-card {
                color: #111827 !important;
                background: #f8fafc !important;
                border: 1px solid #cbd5e1 !important;
                box-shadow: none !important;
            }
            .card-custom { 
                box-shadow: none !important; 
                border: 1px solid #dee2e6 !important; 
                padding: 20px !important;
                margin-bottom: 15px !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            /* Tampilkan kop saat cetak */
            .print-header { 
                display: block !important; 
                text-align: center; 
                margin-bottom: 25px;
                border-bottom: 2px solid #333;
                padding-bottom: 15px;
            }
            /* Rapikan tabel saat cetak */
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            th, td {
                border: 1px solid #dee2e6 !important;
                padding: 10px !important;
            }
            thead.table-dark th {
                background: #212529 !important;
                background-color: #212529 !important;
                color: white !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>

    <!-- TOP NAVBAR UNTUK MOBILE & TABLET -->
    <div class="mobile-navbar no-print">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-light btn-sm px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-controls="sidebarOffcanvas">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <span class="fw-bold fs-6 mb-0">Portal Admin</span>
        </div>
        <span class="badge bg-info text-dark fw-semibold">Portal Admin</span>
    </div>

    <!-- OFFCANVAS SIDEBAR -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white no-print" tabindex="-1" id="sidebarOffcanvas" aria-labelledby="sidebarOffcanvasLabel" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <?php include 'sidebar.php'; ?>
        </div>
    </div>

    <div class="app-container">
        <div class="desktop-sidebar no-print">
            <?php include 'sidebar.php'; ?>
        </div>

        <div class="main-wrapper">
            <div class="main-content">
                <!-- Kop Laporan Khusus Cetak / PDF -->
                <div class="print-header">
                    <h2>ACS LAUNDRY</h2>
                    <p class="mb-1"><strong>LAPORAN KEUANGAN TRANSAKSI</strong></p>
                    <?php if ($filter_jenis == 'harian'): ?>
                        <p class="mb-1 text-muted">Periode Harian: <?= date('d-m-Y', strtotime($tanggal_filter)); ?></p>
                    <?php elseif ($filter_jenis == 'bulanan'): ?>
                        <p class="mb-1 text-muted">Periode Bulanan: <?= $bulan_filter; ?></p>
                    <?php else: ?>
                        <p class="mb-1 text-muted">Periode: Semua Waktu</p>
                    <?php endif; ?>
                    <p class="text-muted mb-0" style="font-size: 10pt;">Dicetak pada: <?= date('d-m-Y H:i:s'); ?></p>
                </div>

                <div class="page-banner d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 no-print">
                    <div>
                        <h3 class="fw-bold mb-1"><i class="fas fa-chart-line me-2"></i>Laporan Keuangan</h3>
                        <p class="mb-0 small opacity-90">Rekapitulasi pemasukan harian, bulanan, cetak PDF, dan ekspor Excel</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= htmlspecialchars($excelUrl); ?>" class="btn btn-warning text-dark fw-bold shadow-sm">
                            <i class="fas fa-file-excel me-2 text-success"></i>Export Excel
                        </a>
                        <button onclick="window.print()" class="btn btn-light text-primary fw-bold shadow-sm">
                            <i class="fas fa-file-pdf me-2 text-danger"></i>Cetak / Simpan PDF
                        </button>
                    </div>
                </div>

                <!-- Form Filter Harian & Bulanan (No-Print) -->
                <div class="card card-custom p-3 mb-4 border no-print">
                    <form method="GET" action="" class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold text-muted small">Jenis Laporan</label>
                            <select name="filter_jenis" id="filter_jenis" class="form-select" onchange="toggleFilterInputs()">
                                <option value="semua" <?= $filter_jenis == 'semua' ? 'selected' : ''; ?>>Semua Data</option>
                                <option value="harian" <?= $filter_jenis == 'harian' ? 'selected' : ''; ?>>Laporan Harian</option>
                                <option value="bulanan" <?= $filter_jenis == 'bulanan' ? 'selected' : ''; ?>>Laporan Bulanan</option>
                            </select>
                        </div>
                        <div class="col-md-3" id="input-harian" style="display: <?= $filter_jenis == 'harian' ? 'block' : 'none'; ?>;">
                            <label class="form-label fw-semibold text-muted small">Pilih Tanggal</label>
                            <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($tanggal_filter); ?>">
                        </div>
                        <div class="col-md-3" id="input-bulanan" style="display: <?= $filter_jenis == 'bulanan' ? 'block' : 'none'; ?>;">
                            <label class="form-label fw-semibold text-muted small">Pilih Bulan & Tahun</label>
                            <input type="month" name="bulan" class="form-control" value="<?= htmlspecialchars($bulan_filter); ?>">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-success fw-semibold w-100 shadow-sm"><i class="fas fa-filter me-2"></i>Tampilkan</button>
                        </div>
                    </form>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="card stat-card stat-green p-4">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="opacity-90 fw-semibold">Total Pendapatan</span>
                                    <h2 class="fw-bold mt-2 mb-0">Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?></h2>
                                </div>
                                <i class="fas fa-money-bill-wave fa-3x opacity-75 no-print"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card stat-card stat-blue p-4">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="opacity-90 fw-semibold">Jumlah Transaksi Masuk</span>
                                    <h2 class="fw-bold mt-2 mb-0"><?= number_format($total_transaksi, 0, ',', '.'); ?> Transaksi</h2>
                                </div>
                                <i class="fas fa-receipt fa-3x opacity-75 no-print"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-custom p-4 border">
                    <h5 class="fw-bold text-dark mb-3"><i class="fas fa-list-alt text-success me-2 no-print"></i>Rincian Pemasukan Transaksi</h5>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>ID Transaksi</th>
                                    <th>Tanggal</th>
                                    <th>Pelanggan</th>
                                    <th>Jumlah Nominal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                try {
                                    if ($filter_jenis == 'harian') {
                                        $stmt = $pdo->prepare("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} WHERE DATE(t.{$col_t_date}) = ? ORDER BY t.{$col_t_id} DESC");
                                        $stmt->execute([$tanggal_filter]);
                                    } elseif ($filter_jenis == 'bulanan') {
                                        $stmt = $pdo->prepare("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} WHERE DATE_FORMAT(t.{$col_t_date}, '%Y-%m') = ? ORDER BY t.{$col_t_id} DESC");
                                        $stmt->execute([$bulan_filter]);
                                    } else {
                                        $stmt = $pdo->query("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} ORDER BY t.{$col_t_id} DESC");
                                    }
                                    
                                    $rows = $stmt->fetchAll();

                                    if (count($rows) > 0) {
                                        $no = 1;
                                        $walkInIdx = 0;
                                        foreach ($rows as $r) {
                                            $id_trx = $r[$col_t_id] ?? $r['id_transaksi'] ?? $r['id'];
                                            $nama_pemesan = resolveNamaPelangganKeuangan($r, $rowsPelangganKeuangan, $walkInIdx);
                                            if (empty($r['nama']) && empty($r['email']) && empty($r['nama_pelanggan'])) {
                                                $walkInIdx++;
                                            }
                                            $total = $r[$col_t_total] ?? $r['total_harga'] ?? $r['total'] ?? 0;
                                            $tanggal = $r[$col_t_date] ?? $r['tanggal'] ?? $r['created_at'] ?? date('Y-m-d');

                                            echo "<tr>
                                                    <td><span class='badge rounded-pill bg-success-subtle text-success border border-success-subtle'>" . $no++ . "</span></td>
                                                    <td><span class='trx-code-pill'>#TRX-" . $id_trx . "</span></td>
                                                    <td><span class='badge bg-light text-secondary border'><i class='far fa-calendar-alt me-1 no-print'></i>" . $tanggal . "</span></td>
                                                    <td class='fw-semibold text-dark'>" . htmlspecialchars($nama_pemesan) . "</td>
                                                    <td><span class='nominal-pill'>Rp " . number_format($total, 0, ',', '.') . "</span></td>
                                                 </tr>";
                                        }
                                    } else {
                                        echo '<tr><td colspan="5" class="text-center text-muted py-4">Belum ada rincian transaksi masuk untuk periode ini.</td></tr>';
                                    }
                                } catch (PDOException $e) {
                                    echo '<tr><td colspan="5" class="text-center text-danger">Gagal memuat keuangan.</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleFilterInputs() {
            const jenis = document.getElementById('filter_jenis').value;
            const inputHarian = document.getElementById('input-harian');
            const inputBulanan = document.getElementById('input-bulanan');

            if (jenis === 'harian') {
                inputHarian.style.display = 'block';
                inputBulanan.style.display = 'none';
            } else if (jenis === 'bulanan') {
                inputHarian.style.display = 'none';
                inputBulanan.style.display = 'block';
            } else {
                inputHarian.style.display = 'none';
                inputBulanan.style.display = 'none';
            }
        }
    </script>
</body>
</html>