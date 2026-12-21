<?php
session_start();
require_once '../assets/config/database.php';

// Pastikan login karyawan (atau sesuaikan session login Anda)
if (!isset($_SESSION['user_logged']) && !isset($_SESSION['karyawan_logged']) && !isset($_SESSION['admin_logged'])) {
    header("Location: ../login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Karyawan - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        html, body {
            max-width: 100%;
            overflow-x: hidden;
        }
        body { background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .sidebar {
            background: linear-gradient(180deg, #1e2b37 0%, #2b3d4f 100%);
            min-height: 100vh;
            color: white;
            width: 260px;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1040;
            transition: transform 0.3s ease;
        }
        .sidebar a { color: #b0c4de; text-decoration: none; display: block; padding: 12px 20px; font-weight: 500; }
        .sidebar a:hover, .sidebar a.active { color: white; background: rgba(255,255,255,0.1); border-left: 4px solid #3498db; }
        .main-content {
            margin-left: 260px;
            padding: 30px;
            min-height: 100vh;
            width: calc(100% - 260px);
            background: linear-gradient(135deg, #eef6ff 0%, #f4f8fb 52%, #e8f8f5 100%);
            transition: margin-left 0.3s ease, width 0.3s ease, padding 0.3s ease;
        }
        .dashboard-header {
            background: linear-gradient(120deg, #0284c7 0%, #0ea5e9 55%, #14b8a6 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 24px rgba(2, 132, 199, 0.2);
            position: relative;
            overflow: hidden;
        }
        .dashboard-header::after {
            content: "\f553";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            right: -12px;
            bottom: -20px;
            font-size: 6rem;
            color: rgba(255, 255, 255, 0.12);
            pointer-events: none;
        }
        .card-custom {
            background: white;
            border-radius: 16px;
            border: 1px solid rgba(226, 232, 240, 0.9);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
            transition: transform 0.25s ease, box-shadow 0.25s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        .card-custom:hover {
            transform: translateY(-5px);
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.1);
        }
        .card-absensi {
            border-top: 4px solid #2563eb;
            background: linear-gradient(180deg, #eff6ff 0%, #ffffff 38%);
        }
        .card-pesanan {
            border-top: 4px solid #16a34a;
            background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 38%);
        }
        .card-pelanggan {
            border-top: 4px solid #0891b2;
            background: linear-gradient(180deg, #ecfeff 0%, #ffffff 38%);
        }
        .card-stok {
            border-top: 4px solid #f59e0b;
            background: linear-gradient(180deg, #fffbeb 0%, #ffffff 38%);
        }
        .icon-badge {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #ffffff;
            margin-bottom: 14px;
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.12);
        }
        .badge-blue { background: linear-gradient(135deg, #3b82f6, #1d4ed8); }
        .badge-green { background: linear-gradient(135deg, #22c55e, #15803d); }
        .badge-cyan { background: linear-gradient(135deg, #06b6d4, #0e7490); }
        .badge-amber { background: linear-gradient(135deg, #fbbf24, #d97706); }
        .card-custom .btn {
            margin-top: auto;
            border-radius: 10px;
            padding: 8px 14px;
        }

        /* Responsif Tablet & HP */
        .mobile-topbar {
            display: none;
            background: linear-gradient(90deg, #1e2b37 0%, #2b3d4f 100%);
            color: #fff;
            padding: 12px 16px;
            align-items: center;
            justify-content: flex-start;
            gap: 12px;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
        }
        .sidebar-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            z-index: 1035;
        }
        .sidebar-backdrop.show {
            display: block;
        }

        @media (max-width: 991.98px) {
            .mobile-topbar {
                display: flex;
            }
            .sidebar {
                transform: translateX(-100%);
                min-height: 100vh;
                height: 100vh;
                overflow-y: auto;
            }
            .sidebar.show {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 18px 14px;
                min-height: auto;
            }
            .dashboard-header {
                padding: 16px 18px;
                border-radius: 14px;
            }
            .dashboard-header h3 {
                font-size: 1.25rem;
            }
            .dashboard-header::after {
                font-size: 4rem;
                right: -8px;
                bottom: -12px;
            }
            .card-custom {
                padding: 18px !important;
            }
            .card-custom .btn {
                width: 100%;
                text-align: center;
            }
        }

        @media (max-width: 575.98px) {
            .main-content {
                padding: 14px 12px;
            }
            .dashboard-header h3 {
                font-size: 1.1rem;
            }
        }
    </style>
</head>
<body>

    <div class="mobile-topbar">
        <button type="button" class="btn btn-outline-light btn-sm" onclick="toggleMobileSidebar()" aria-label="Buka Menu">
            <i class="fas fa-bars"></i>
        </button>
        <span class="fw-bold"><i class="fas fa-soap me-2 text-info"></i>Portal Karyawan</span>
    </div>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleMobileSidebar()"></div>

    <div class="sidebar d-flex flex-column p-3" id="sidebarMenu">
        <div class="d-flex align-items-center justify-content-between py-2 px-2">
            <h4 class="fw-bold m-0 text-white fs-5">Portal Karyawan</h4>
            <button type="button" class="btn btn-sm btn-link text-white d-lg-none p-0" onclick="toggleMobileSidebar()" aria-label="Tutup Menu">
                <i class="fas fa-times fs-5"></i>
            </button>
        </div>
        <hr class="text-secondary my-2">
        <ul class="nav flex-column gap-1">
            <li class="nav-item"><a href="index.php" class="active rounded"><i class="fas fa-home me-2"></i> Dashboard</a></li>
            <li class="nav-item"><a href="absensi.php" class="rounded"><i class="fas fa-camera me-2"></i> Absensi & Foto Bukti</a></li>
            <li class="nav-item"><a href="pesanan.php" class="rounded"><i class="fas fa-tshirt me-2"></i> Progress Pesanan</a></li>
            <!-- Tambahan Menu Manajemen Pelanggan di Sidebar -->
            <li class="nav-item"><a href="pelanggan.php" class="rounded"><i class="fas fa-users me-2"></i> Manajemen Pelanggan</a></li>
            <!-- Tambahan Menu Stok Bahan Baku di Sidebar -->
            <li class="nav-item"><a href="stok.php" class="rounded"><i class="fas fa-boxes-stacked me-2"></i> Stok Bahan Baku</a></li>
            <li class="nav-item mt-4"><a href="../logout.php" class="text-danger rounded"><i class="fas fa-sign-out-alt me-2"></i> Keluar</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="dashboard-header mb-4">
            <h3 class="fw-bold mb-1">Selamat Datang, Staf Operasional ACS Laundry</h3>
            <p class="mb-0 small text-white-50">Kelola kehadiran, progress cucian, data pelanggan, dan stok bahan baku harian dengan mudah.</p>
        </div>
        
        <div class="row g-3 g-md-4 row-cols-1 row-cols-sm-2 row-cols-xl-4">
            <div class="col">
                <div class="card card-custom card-absensi p-4">
                    <div class="icon-badge badge-blue"><i class="fas fa-camera fs-5"></i></div>
                    <h5 class="fw-bold text-primary mb-3"><i class="fas fa-camera me-2"></i> Absensi Kehadiran</h5>
                    <p class="text-muted small">Lakukan absensi harian Anda dengan mengunggah foto bukti kehadiran atau shift kerja hari ini.</p>
                    <a href="absensi.php" class="btn btn-primary btn-sm fw-bold w-fit">Buka Menu Absensi &rarr;</a>
                </div>
            </div>
            <div class="col">
                <div class="card card-custom card-pesanan p-4">
                    <div class="icon-badge badge-green"><i class="fas fa-tasks fs-5"></i></div>
                    <h5 class="fw-bold text-success mb-3"><i class="fas fa-tasks me-2"></i> Kelola Pengerjaan</h5>
                    <p class="text-muted small">Perbarui status progress pengerjaan cucian pelanggan secara real-time dari tahapan cuci hingga setrika.</p>
                    <a href="pesanan.php" class="btn btn-success btn-sm fw-bold w-fit text-white">Buka Progress Cucian &rarr;</a>
                </div>
            </div>
            <!-- Tambahan Card Shortcut Manajemen Pelanggan di Dashboard -->
            <div class="col">
                <div class="card card-custom card-pelanggan p-4">
                    <div class="icon-badge badge-cyan"><i class="fas fa-users fs-5"></i></div>
                    <h5 class="fw-bold text-info mb-3"><i class="fas fa-users me-2"></i> Data Pelanggan</h5>
                    <p class="text-muted small">Kelola data informasi pelanggan, nomor kontak, dan riwayat pendaftaran member laundry.</p>
                    <a href="pelanggan.php" class="btn btn-info btn-sm fw-bold w-fit text-white">Buka Data Pelanggan &rarr;</a>
                </div>
            </div>
            <!-- Tambahan Card Shortcut Stok Bahan Baku di Dashboard -->
            <div class="col">
                <div class="card card-custom card-stok p-4">
                    <div class="icon-badge badge-amber"><i class="fas fa-boxes-stacked fs-5"></i></div>
                    <h5 class="fw-bold text-warning mb-3"><i class="fas fa-boxes-stacked me-2"></i> Stok & Pemakaian</h5>
                    <p class="text-muted small">Pantau sisa ketersediaan deterjen, parfum, dan catat pemakaian bahan baku operasional.</p>
                    <a href="stok.php" class="btn btn-warning btn-sm fw-bold w-fit text-dark">Buka Stok Bahan &rarr;</a>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleMobileSidebar() {
            const sidebar = document.getElementById('sidebarMenu');
            const backdrop = document.getElementById('sidebarBackdrop');
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('show');
        }
        window.addEventListener('resize', function () {
            if (window.innerWidth >= 992) {
                document.getElementById('sidebarMenu').classList.remove('show');
                document.getElementById('sidebarBackdrop').classList.remove('show');
            }
        });
    </script>
</body>
</html>