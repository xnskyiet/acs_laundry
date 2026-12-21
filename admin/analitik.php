<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

try {
    // Ringkasan Angka Utama (termasuk pelanggan walk-in)
    $total_pelanggan_users = (int)($pdo->query("SELECT COUNT(*) FROM users WHERE LOWER(role) = 'customer' OR role IS NULL")->fetchColumn() ?: 0);
    $total_pelanggan_walkin = 0;
    $rowsPelangganAnalitik = [];
    try {
        $colsPelA = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($colsPelA)) {
            $ordPelA = in_array('id_pelanggan', $colsPelA) ? " ORDER BY id_pelanggan DESC" : (in_array('id', $colsPelA) ? " ORDER BY id DESC" : "");
            $rowsPelangganAnalitik = $pdo->query("SELECT * FROM pelanggan{$ordPelA}")->fetchAll(PDO::FETCH_ASSOC);
            $total_pelanggan_walkin = count($rowsPelangganAnalitik);
        }
    } catch (PDOException $ePelA) {
        $rowsPelangganAnalitik = [];
        $total_pelanggan_walkin = 0;
    }
    $total_pelanggan = $total_pelanggan_users + $total_pelanggan_walkin;
    $total_pesanan   = $pdo->query("SELECT COUNT(*) FROM transaksi")->fetchColumn() ?: 0;
    $total_omset     = $pdo->query("SELECT SUM(total_harga) FROM transaksi")->fetchColumn() ?: 0;

    // Data untuk Grafik Status Pesanan (Doughnut Chart)
    $stmtStatus = $pdo->query("SELECT status_cucian, COUNT(*) as jumlah FROM transaksi GROUP BY status_cucian");
    $data_status = $stmtStatus->fetchAll(PDO::FETCH_ASSOC);

    $labels_status = [];
    $counts_status = [];
    $colors_status = [];
    $belum_selesai = 0;
    $sudah_selesai = 0;

    $extra_palette = ['#6f42c1', '#0dcaf0', '#fd7e14', '#20c997'];
    $extra_idx = 0;

    foreach ($data_status as $row) {
        $label_st = $row['status_cucian'] ?? 'Menunggu';
        $jml_st   = (int)$row['jumlah'];
        $labels_status[] = $label_st;
        $counts_status[] = $jml_st;

        $st_low = strtolower($label_st);
        if (strpos($st_low, 'selesai') !== false || strpos($st_low, 'diambil') !== false || strpos($st_low, 'lunas') !== false) {
            $sudah_selesai += $jml_st;
            $colors_status[] = '#198754'; // Hijau (bg-success)
        } elseif (strpos($st_low, 'menunggu') !== false) {
            $belum_selesai += $jml_st;
            $colors_status[] = '#ffc107'; // Kuning (bg-warning)
        } else {
            $belum_selesai += $jml_st;
            if (strpos($st_low, 'cod') !== false || strpos($st_low, 'dicuci') !== false || strpos($st_low, 'proses') !== false) {
                $colors_status[] = '#0d6efd'; // Biru (bg-primary)
            } else {
                $colors_status[] = $extra_palette[$extra_idx % count($extra_palette)];
                $extra_idx++;
            }
        }
    }

    // Data untuk Grafik Tren Omset/Pendapatan per Bulan (Line Chart)
    $stmtOmset = $pdo->query("SELECT DATE_FORMAT(tanggal, '%M %Y') as bulan, SUM(total_harga) as total FROM transaksi GROUP BY DATE_FORMAT(tanggal, '%Y-%m') ORDER BY tanggal ASC LIMIT 6");
    $data_omset = $stmtOmset->fetchAll(PDO::FETCH_ASSOC);

    $labels_bulan = [];
    $values_omset = [];
    foreach ($data_omset as $row) {
        $labels_bulan[] = $row['bulan'] ?? 'Bulan Ini';
        $values_omset[] = (float)$row['total'];
    }

    // Data Pesanan Terbaru (untuk panel bawah kiri seperti Recent Orders)
    $cols_u = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $col_u_id = in_array('id', $cols_u) ? 'id' : 'id_user';

    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
    $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

    $stmtRecent = $pdo->query("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} ORDER BY t.{$col_t_id} DESC LIMIT 5");
    $recent_orders = $stmtRecent->fetchAll(PDO::FETCH_ASSOC);

    $walkInIdxRecent = 0;
    foreach ($recent_orders as &$ordItem) {
        $namaLangsung = trim((string)($ordItem['nama_pelanggan'] ?? $ordItem['nama'] ?? ''));
        $emailLangsung = trim((string)($ordItem['email'] ?? ''));

        if ($namaLangsung !== '' && $namaLangsung !== '-') {
            $ordItem['nama_tampil'] = $namaLangsung;
            $ordItem['email_tampil'] = $emailLangsung !== '' ? $emailLangsung : '-';
        } elseif ($emailLangsung !== '' && $emailLangsung !== '-') {
            $ordItem['nama_tampil'] = $emailLangsung;
            $ordItem['email_tampil'] = $emailLangsung;
        } else {
            $cocokPel = null;
            $jenisOrd = trim((string)($ordItem['jenis_pesanan'] ?? $ordItem['jenis_layanan'] ?? $ordItem['layanan'] ?? ''));
            $beratOrd = isset($ordItem['berat']) && $ordItem['berat'] !== '' ? (float)$ordItem['berat'] : null;

            if (!empty($rowsPelangganAnalitik)) {
                if ($jenisOrd !== '') {
                    foreach ($rowsPelangganAnalitik as $rp) {
                        if (strcasecmp(trim((string)($rp['jenis_pesanan'] ?? $rp['layanan'] ?? '')), $jenisOrd) === 0) {
                            $cocokPel = $rp;
                            break;
                        }
                    }
                }
                if ($cocokPel === null && $beratOrd !== null && $beratOrd > 0) {
                    foreach ($rowsPelangganAnalitik as $rp) {
                        if (isset($rp['berat']) && $rp['berat'] !== '' && (float)$rp['berat'] === $beratOrd) {
                            $cocokPel = $rp;
                            break;
                        }
                    }
                }
                if ($cocokPel === null && isset($rowsPelangganAnalitik[$walkInIdxRecent])) {
                    $cocokPel = $rowsPelangganAnalitik[$walkInIdxRecent];
                }
                if ($cocokPel === null) {
                    $cocokPel = $rowsPelangganAnalitik[0];
                }
            }

            $nmWalkIn = trim((string)($cocokPel['nama_pelanggan'] ?? $cocokPel['nama'] ?? ''));
            $emWalkIn = trim((string)($cocokPel['email'] ?? ''));
            $ordItem['nama_tampil'] = $nmWalkIn !== '' ? $nmWalkIn : 'Pelanggan Walk-In';
            $ordItem['email_tampil'] = $emWalkIn !== '' ? $emWalkIn : 'Pelanggan Walk-In';
            $walkInIdxRecent++;
        }
    }
    unset($ordItem);

    // Data Transaksi per Tanggal (YYYY-MM-DD) untuk Kalender Interaktif
    $stmtCal = $pdo->query("SELECT DATE(tanggal) as tgl, COUNT(*) as jml, COALESCE(SUM(total_harga), 0) as omset FROM transaksi GROUP BY DATE(tanggal)");
    $rows_cal = $stmtCal->fetchAll(PDO::FETCH_ASSOC);
    $transaksi_per_tanggal = [];
    foreach ($rows_cal as $rc) {
        if (!empty($rc['tgl'])) {
            $transaksi_per_tanggal[$rc['tgl']] = [
                'jumlah' => (int)$rc['jml'],
                'omset'  => (float)$rc['omset']
            ];
        }
    }

} catch (PDOException $e) {
    $total_pelanggan = 0; $total_pesanan = 0; $total_omset = 0;
    $labels_status = []; $counts_status = []; $colors_status = [];
    $labels_bulan = []; $values_omset = [];
    $belum_selesai = 0; $sudah_selesai = 0;
    $recent_orders = [];
    $transaksi_per_tanggal = [];
    $col_t_id = 'id_transaksi';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analitik & Grafik Statistik - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background: linear-gradient(135deg, #eef4ff 0%, #e6f2ff 55%, #f0f6ff 100%);
            min-height: 100vh;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
            color: #1e293b;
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
        .main-content {
            flex: 1;
            min-width: 0;
            padding: 25px;
            overflow-x: auto;
        }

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

        .card-custom {
            background: rgba(255, 255, 255, 0.96);
            border-radius: 18px;
            border: 1px solid rgba(59, 130, 246, 0.14);
            box-shadow: 0 10px 25px rgba(29, 78, 216, 0.06);
        }
        .kpi-card {
            border-radius: 16px;
            padding: 16px 18px;
            border: 1px solid rgba(255, 255, 255, 0.7);
            box-shadow: 0 8px 18px rgba(30, 64, 175, 0.06);
            height: 100%;
            transition: transform 0.2s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
        }
        .kpi-blue-deep {
            background: linear-gradient(135deg, #dbeafe 0%, #eff6ff 100%);
        }
        .kpi-blue-sky {
            background: linear-gradient(135deg, #e0f2fe 0%, #f0f9ff 100%);
        }
        .kpi-blue-indigo {
            background: linear-gradient(135deg, #e0e7ff 0%, #eef2ff 100%);
        }
        .kpi-blue-aqua {
            background: linear-gradient(135deg, #cffafe 0%, #ecfeff 100%);
        }
        .kpi-blue-royal {
            background: linear-gradient(135deg, #bfdbfe 0%, #dbeafe 100%);
        }
        .avatar-sm-blue {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #0ea5e9);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
            flex-shrink: 0;
        }

        /* Kalender Rapih 7 Kolom */
        .calendar-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 12px;
        }
        .cal-weekdays,
        .cal-days {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 4px;
            text-align: center;
        }
        .cal-weekdays {
            margin-bottom: 6px;
        }
        .cal-day-name {
            font-size: 0.72rem;
            font-weight: 700;
            color: #64748b;
            padding: 4px 0;
            text-transform: uppercase;
        }
        .cal-date {
            position: relative;
            height: 34px;
            width: 100%;
            border: none;
            background: transparent;
            border-radius: 9px;
            color: #1e293b;
            font-size: 0.82rem;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .cal-date:hover:not(:disabled) {
            background-color: #dbeafe;
            color: #1d4ed8;
        }
        .cal-date:disabled {
            cursor: default;
            pointer-events: none;
        }
        .cal-date.has-trx::after {
            content: '';
            position: absolute;
            bottom: 3px;
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background-color: #0d6efd;
        }
        .cal-date.today {
            background-color: #e0f2fe;
            color: #0369a1;
            font-weight: 700;
            outline: 1px solid #38bdf8;
        }
        .cal-date.selected {
            background: linear-gradient(135deg, #1d4ed8, #0284c7);
            color: #ffffff !important;
            font-weight: 700;
            outline: none;
            box-shadow: 0 3px 8px rgba(29, 78, 216, 0.3);
        }
        .cal-date.selected::after {
            background-color: #ffffff;
        }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content { padding: 16px; }
        }
    </style>
</head>
<body>

    <!-- TOP NAVBAR UNTUK MOBILE & TABLET -->
    <div class="mobile-navbar">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-light btn-sm px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-controls="sidebarOffcanvas">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <span class="fw-bold fs-6 mb-0">Portal Admin</span>
        </div>
        <span class="badge bg-info text-dark fw-semibold">Portal Admin</span>
    </div>

    <!-- OFFCANVAS SIDEBAR -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" aria-labelledby="sidebarOffcanvasLabel" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <?php include 'sidebar.php'; ?>
        </div>
    </div>

    <div class="app-container">
        <div class="desktop-sidebar">
            <?php include 'sidebar.php'; ?>
        </div>

        <div class="main-wrapper">
            <div class="main-content">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div>
                        <h3 class="fw-bold text-dark mb-0">📊 Analitik Statistik & Grafik Bisnis</h3>
                        <small class="text-muted">Ringkasan performa transaksi, pelanggan, dan status cucian ACS Laundry</small>
                    </div>
                    <span class="badge rounded-pill px-3 py-2 text-white" style="background: linear-gradient(90deg, #1d4ed8, #0ea5e9);">
                        <i class="fas fa-chart-pie me-1"></i> <?= number_format($total_pesanan, 0, ',', '.'); ?> Total Pesanan
                    </span>
                </div>

                <!-- Baris 1: Grafik Utama & Distribusi Status -->
                <div class="row g-3 mb-3">
                    <!-- Grafik Tren Pendapatan (Line Chart) -->
                    <div class="col-lg-8">
                        <div class="card card-custom p-4 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <h5 class="fw-bold text-dark mb-0"><i class="fas fa-chart-line me-2 text-primary"></i>Tren Omset Pendapatan</h5>
                                    <small class="text-muted">6 periode transaksi terakhir</small>
                                </div>
                                <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">Biru & Cyan</span>
                            </div>
                            <div style="position: relative; height:270px;">
                                <canvas id="omsetChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Grafik Status Pesanan (Doughnut Chart) -->
                    <div class="col-lg-4">
                        <div class="card card-custom p-4 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold text-dark mb-0"><i class="fas fa-chart-pie me-2" style="color: #0284c7;"></i>Distribusi Status Pesanan</h5>
                                <span class="badge bg-info-subtle text-info rounded-pill px-2 py-1"><?= $total_pesanan; ?></span>
                            </div>
                            <div style="position: relative; height:270px; display: flex; align-items: center; justify-content: center;">
                                <canvas id="statusChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Baris 2: Deretan Kartu Ringkasan Variasi Nuansa Biru -->
                <div class="row g-3 mb-3">
                    <div class="col-sm-6 col-xl">
                        <div class="kpi-card kpi-blue-deep">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold text-primary">Total Omset</span>
                                <span class="badge bg-white text-primary rounded-pill">+100%</span>
                            </div>
                            <div class="fs-5 fw-bold text-dark">Rp <?= number_format($total_omset, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl">
                        <div class="kpi-card kpi-blue-sky">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold" style="color: #0369a1;">Total Pesanan</span>
                                <i class="fas fa-shopping-bag" style="color: #0284c7;"></i>
                            </div>
                            <div class="fs-5 fw-bold text-dark"><?= number_format($total_pesanan, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl">
                        <div class="kpi-card kpi-blue-indigo">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold" style="color: #3730a3;">Pelanggan</span>
                                <i class="fas fa-users" style="color: #4f46e5;"></i>
                            </div>
                            <div class="fs-5 fw-bold text-dark"><?= number_format($total_pelanggan, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl">
                        <div class="kpi-card kpi-blue-aqua">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold" style="color: #0e7490;">Belum Selesai</span>
                                <i class="fas fa-hourglass-half" style="color: #06b6d4;"></i>
                            </div>
                            <div class="fs-5 fw-bold text-dark"><?= number_format($belum_selesai, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl">
                        <div class="kpi-card kpi-blue-royal">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold" style="color: #1e40af;">Sudah Selesai</span>
                                <i class="fas fa-check-circle" style="color: #1d4ed8;"></i>
                            </div>
                            <div class="fs-5 fw-bold text-dark"><?= number_format($sudah_selesai, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Baris 3: Pesanan Terbaru & Kalender Interaktif -->
                <div class="row g-3 mb-2">
                    <div class="col-lg-8">
                        <div class="card card-custom p-4 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="fw-bold text-dark mb-0"><i class="fas fa-clock-rotate-left me-2 text-primary"></i>Pesanan Terbaru</h5>
                                <a href="pesanan.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">Lihat Semua</a>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Pelanggan</th>
                                            <th>Order</th>
                                            <th>Status</th>
                                            <th>Tanggal</th>
                                            <th class="text-end">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($recent_orders)): ?>
                                            <?php foreach ($recent_orders as $ord):
                                                $oid = $ord['id_transaksi'] ?? $ord['id'] ?? '-';
                                                $onama = $ord['nama_tampil'] ?? $ord['nama'] ?? $ord['email'] ?? 'Pelanggan Walk-In';
                                                $oemail = $ord['email_tampil'] ?? $ord['email'] ?? 'Pelanggan Walk-In';
                                                $ostatus = $ord['status_cucian'] ?? $ord['status'] ?? 'Menunggu';
                                                $otgl = $ord['tanggal'] ?? $ord['created_at'] ?? date('Y-m-d');
                                                $ototal = $ord['total_harga'] ?? $ord['total'] ?? 0;
                                                $inisial = strtoupper(mb_substr(trim($onama), 0, 1, 'UTF-8') ?: 'P');

                                                $st_low = strtolower($ostatus);
                                                if (strpos($st_low, 'selesai') !== false || strpos($st_low, 'lunas') !== false) {
                                                    $st_badge = 'bg-success text-white';
                                                } elseif (strpos($st_low, 'menunggu') !== false) {
                                                    $st_badge = 'bg-warning text-dark';
                                                } else {
                                                    $st_badge = 'bg-primary text-white';
                                                }
                                            ?>
                                                <tr>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            <span class="avatar-sm-blue"><?= htmlspecialchars($inisial); ?></span>
                                                            <div>
                                                                <div class="fw-semibold small text-dark"><?= htmlspecialchars($onama); ?></div>
                                                                <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($oemail); ?></div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td><span class="fw-semibold text-primary small">#TRX-<?= htmlspecialchars((string)$oid); ?></span></td>
                                                    <td><span class="badge <?= $st_badge; ?> rounded-pill px-2 py-1" style="font-size: 0.75rem;"><?= htmlspecialchars($ostatus); ?></span></td>
                                                    <td class="small text-muted"><?= htmlspecialchars((string)$otgl); ?></td>
                                                    <td class="text-end fw-bold small text-dark">Rp <?= number_format((float)$ototal, 0, ',', '.'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted py-4 small">Belum ada data pesanan terbaru.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card card-custom p-4 h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                                    <h5 class="fw-bold text-dark mb-0"><i class="far fa-calendar-alt me-2 text-primary"></i>Kalender</h5>
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        <select id="calMonthSelect" class="form-select form-select-sm fw-semibold" style="width: auto;" aria-label="Pilih Bulan"></select>
                                        <select id="calYearSelect" class="form-select form-select-sm fw-semibold" style="width: auto;" aria-label="Pilih Tahun"></select>
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Navigasi Bulan">
                                            <button type="button" class="btn btn-outline-primary" id="prevMonthBtn" title="Bulan Sebelumnya">
                                                <i class="fas fa-chevron-left"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-primary" id="nextMonthBtn" title="Bulan Berikutnya">
                                                <i class="fas fa-chevron-right"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="calendar-box mb-3">
                                    <div class="cal-weekdays">
                                        <div class="cal-day-name">Mg</div>
                                        <div class="cal-day-name">Sn</div>
                                        <div class="cal-day-name">Sl</div>
                                        <div class="cal-day-name">Rb</div>
                                        <div class="cal-day-name">Km</div>
                                        <div class="cal-day-name">Jm</div>
                                        <div class="cal-day-name">Sb</div>
                                    </div>
                                    <div id="calDatesContainer" class="cal-days"></div>
                                </div>
                            </div>

                            <div id="selectedDateInfo" class="p-3 rounded-3 bg-primary-subtle text-primary small">
                                <div class="fw-bold mb-1"><i class="far fa-calendar-check me-1"></i> <span id="infoDateLabel">-</span></div>
                                <div id="infoDateDetail" class="text-dark">Klik tanggal untuk melihat ringkasan transaksi.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Script Chart.js & Kalender Interaktif -->
    <script>
        // Data dari PHP
        const labelsBulan = <?= json_encode($labels_bulan); ?>;
        const valuesOmset = <?= json_encode($values_omset); ?>;

        const labelsStatus = <?= json_encode($labels_status); ?>;
        const countsStatus = <?= json_encode($counts_status); ?>;
        const colorsStatus = <?= json_encode($colors_status); ?>;
        const transaksiPerTanggal = <?= json_encode($transaksi_per_tanggal); ?>;

        // 1. Line Chart: Tren Omset Pendapatan (Nuansa Biru & Cyan)
        const ctxOmset = document.getElementById('omsetChart').getContext('2d');
        const gradientBiru = ctxOmset.createLinearGradient(0, 0, 0, 270);
        gradientBiru.addColorStop(0, 'rgba(29, 78, 216, 0.25)');
        gradientBiru.addColorStop(1, 'rgba(14, 165, 233, 0.02)');

        new Chart(ctxOmset, {
            type: 'line',
            data: {
                labels: labelsBulan.length > 0 ? labelsBulan : ['Bulan Ini'],
                datasets: [{
                    label: 'Pendapatan (Rp)',
                    data: valuesOmset.length > 0 ? valuesOmset : [<?= $total_omset; ?>],
                    borderColor: '#1d4ed8',
                    backgroundColor: gradientBiru,
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointRadius: 5,
                    pointBackgroundColor: '#0284c7',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'Rp ' + value.toLocaleString('id-ID');
                            }
                        }
                    }
                }
            }
        });

        // 2. Doughnut Chart: Distribusi Status Pesanan (Mengikuti Warna Status Cucian)
        const ctxStatus = document.getElementById('statusChart').getContext('2d');
        new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: labelsStatus.length > 0 ? labelsStatus : ['Belum Ada Pesanan'],
                datasets: [{
                    data: countsStatus.length > 0 ? countsStatus : [1],
                    backgroundColor: colorsStatus.length > 0 ? colorsStatus : ['#0d6efd'],
                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });

        // 3. Kalender Interaktif (Bisa Ganti Bulan/Tahun & Klik Tanggal)
        const namaBulanList = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];

        const nowObj = new Date();
        let activeYear = nowObj.getFullYear();
        let activeMonth = nowObj.getMonth(); // 0-11
        let selectedDateStr = formatDateKey(nowObj.getFullYear(), nowObj.getMonth(), nowObj.getDate());

        const monthSelect = document.getElementById('calMonthSelect');
        const yearSelect = document.getElementById('calYearSelect');
        const datesContainer = document.getElementById('calDatesContainer');
        const infoDateLabel = document.getElementById('infoDateLabel');
        const infoDateDetail = document.getElementById('infoDateDetail');

        function formatDateKey(year, monthIndex, day) {
            const m = String(monthIndex + 1).padStart(2, '0');
            const d = String(day).padStart(2, '0');
            return `${year}-${m}-${d}`;
        }

        function initSelectors() {
            namaBulanList.forEach((namaBln, idx) => {
                const opt = document.createElement('option');
                opt.value = idx;
                opt.textContent = namaBln;
                monthSelect.appendChild(opt);
            });

            const startYear = activeYear - 5;
            const endYear = activeYear + 5;
            for (let y = startYear; y <= endYear; y++) {
                const opt = document.createElement('option');
                opt.value = y;
                opt.textContent = y;
                yearSelect.appendChild(opt);
            }
        }

        function updateSelectedInfo(dateKey) {
            const parts = dateKey.split('-');
            const y = parseInt(parts[0], 10);
            const mIdx = parseInt(parts[1], 10) - 1;
            const d = parseInt(parts[2], 10);
            infoDateLabel.textContent = `${d} ${namaBulanList[mIdx]} ${y}`;

            const info = transaksiPerTanggal[dateKey];
            if (info && info.jumlah > 0) {
                infoDateDetail.innerHTML = `<strong>${info.jumlah}</strong> pesanan &bull; Omset <strong>Rp ${Number(info.omset).toLocaleString('id-ID')}</strong>`;
            } else {
                infoDateDetail.textContent = 'Tidak ada transaksi tercatat pada tanggal ini.';
            }
        }

        function renderCalendar() {
            monthSelect.value = activeMonth;
            yearSelect.value = activeYear;

            const firstDayOfMonth = new Date(activeYear, activeMonth, 1).getDay();
            const daysInMonth = new Date(activeYear, activeMonth + 1, 0).getDate();

            const todayKey = formatDateKey(nowObj.getFullYear(), nowObj.getMonth(), nowObj.getDate());
            let html = '';

            for (let i = 0; i < firstDayOfMonth; i++) {
                html += `<button type="button" class="cal-date" disabled aria-hidden="true"></button>`;
            }

            for (let day = 1; day <= daysInMonth; day++) {
                const dateKey = formatDateKey(activeYear, activeMonth, day);
                const isToday = dateKey === todayKey ? 'today' : '';
                const isSelected = dateKey === selectedDateStr ? 'selected' : '';
                const hasTrx = transaksiPerTanggal[dateKey] ? 'has-trx' : '';

                html += `<button type="button" class="cal-date ${isToday} ${isSelected} ${hasTrx}" data-date="${dateKey}" onclick="selectCalendarDate('${dateKey}')">${day}</button>`;
            }

            datesContainer.innerHTML = html;
            updateSelectedInfo(selectedDateStr);
        }

        function selectCalendarDate(dateKey) {
            selectedDateStr = dateKey;
            renderCalendar();
        }

        document.getElementById('prevMonthBtn').addEventListener('click', function() {
            activeMonth--;
            if (activeMonth < 0) {
                activeMonth = 11;
                activeYear--;
            }
            renderCalendar();
        });

        document.getElementById('nextMonthBtn').addEventListener('click', function() {
            activeMonth++;
            if (activeMonth > 11) {
                activeMonth = 0;
                activeYear++;
            }
            renderCalendar();
        });

        monthSelect.addEventListener('change', function() {
            activeMonth = parseInt(this.value, 10);
            renderCalendar();
        });

        yearSelect.addEventListener('change', function() {
            activeYear = parseInt(this.value, 10);
            renderCalendar();
        });

        initSelectors();
        renderCalendar();
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>