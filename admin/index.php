<?php
session_start();
require_once '../assets/config/database.php';

// Pastikan hanya admin yang bisa mengakses
if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

// Hitung Total Pelanggan Terdaftar
try {
    $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $col_role = in_array('role', $cols) ? 'role' : (in_array('level', $cols) ? 'level' : '');

    if (!empty($col_role)) {
        $stmt_cust = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER({$col_role}) = 'customer' OR LOWER({$col_role}) NOT IN ('admin', 'administrator', 'karyawan')");
        $stmt_cust->execute();
        $total_pelanggan = $stmt_cust->fetchColumn();
    } else {
        $total_pelanggan = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    }
} catch (PDOException $e) {
    $total_pelanggan = 0;
}

// Hitung Total Pesanan Masuk
try {
    $total_pesanan = $pdo->query("SELECT COUNT(*) FROM transaksi")->fetchColumn();
} catch (PDOException $e) {
    $total_pesanan = 0;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - ACS Laundry</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { 
            box-sizing: border-box; 
        }
        body { 
            background: linear-gradient(135deg, #eef6ff 0%, #f4f8fb 48%, #e8f7f5 100%);
            min-height: 100vh; 
            margin: 0; 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
            color: #1e293b;
        }

        /* Container Pembungkus Layar Desktop */
        .app-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        /* Area Konten Utama */
        .main-wrapper {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }

        .main-content { 
            padding: 25px; 
            flex: 1;
        }

        /* Header Banner Berwarna */
        .dashboard-banner {
            background: linear-gradient(120deg, #0284c7 0%, #0ea5e9 55%, #06b6d4 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 25px rgba(2, 132, 199, 0.22);
            position: relative;
            overflow: hidden;
        }
        .dashboard-banner::after {
            content: "\f5b3";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            right: -15px;
            bottom: -22px;
            font-size: 6.5rem;
            color: rgba(255, 255, 255, 0.12);
            pointer-events: none;
        }
        .badge-soft-light {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 6px 12px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.78rem;
        }

        /* Card Custom Styling */
        .card-custom { 
            background: #ffffff; 
            border-radius: 16px; 
            border: 1px solid rgba(226, 232, 240, 0.85); 
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05); 
            transition: transform 0.25s ease, box-shadow 0.25s ease;
            position: relative;
            overflow: hidden;
        }
        .card-custom:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.09);
        }

        /* Aksen Garis Atas & Gradient Ikon Kartu Statistik */
        .stat-card-pelanggan {
            border-top: 4px solid #2563eb;
            background: linear-gradient(180deg, #f8fbff 0%, #ffffff 42%);
        }
        .stat-card-pesanan {
            border-top: 4px solid #0d9488;
            background: linear-gradient(180deg, #f5fdfc 0%, #ffffff 42%);
        }
        .icon-box-blue {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 16px rgba(37, 99, 235, 0.28);
            flex-shrink: 0;
        }
        .icon-box-teal {
            width: 60px;
            height: 60px;
            border-radius: 16px;
            background: linear-gradient(135deg, #14b8a6 0%, #0f766e 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 16px rgba(13, 148, 136, 0.28);
            flex-shrink: 0;
        }
        .text-gradient-blue {
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .text-gradient-teal {
            background: linear-gradient(135deg, #0f766e 0%, #059669 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* Kartu Ucapan Selamat Datang */
        .welcome-card {
            background: linear-gradient(135deg, #fffbeb 0%, #ffffff 55%, #eff6ff 100%);
            border-left: 5px solid #f59e0b;
        }
        .icon-box-amber {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            background: linear-gradient(135deg, #fbbf24 0%, #ea580c 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 16px rgba(245, 158, 11, 0.28);
            flex-shrink: 0;
        }

        /* Header Navbar Mobile & Tablet */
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

        /* Penyesuaian Responsif Layar Kecil (Mobile & Tablet <= 991px) */
        @media (max-width: 991.98px) {
            .mobile-navbar {
                display: flex; /* Tampilkan Header Mobile */
            }
            .desktop-sidebar {
                display: none !important; /* Sembunyikan sidebar statis agar tidak menutupi layar */
            }
            .main-content {
                padding: 15px;
            }
            .dashboard-banner {
                padding: 16px 18px;
            }
        }

        /* Override CSS khusus untuk Sidebar ketika berada di dalam Offcanvas (Mobile Drawer) */
        .offcanvas .sidebar-container {
            width: 100% !important;
            min-width: 100% !important;
            max-width: 100% !important;
            min-height: 100% !important;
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

    <!-- OFFCANVAS SIDEBAR (Drawer Menu yang muncul saat diklik di HP/Tablet) -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" aria-labelledby="sidebarOffcanvasLabel" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <?php include 'sidebar.php'; ?>
        </div>
    </div>

    <!-- MAIN APP CONTAINER -->
    <div class="app-container">
        <!-- SIDEBAR PERMANEN UNTUK DESKTOP (Layar > 991px) -->
        <div class="desktop-sidebar">
            <?php include 'sidebar.php'; ?>
        </div>

        <!-- AREA KONTEN UTAMA -->
        <div class="main-wrapper">
            <div class="main-content">
                
                <!-- TITLE DASHBOARD -->
                <div class="dashboard-banner d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                    <div>
                        <h3 class="fw-bold mb-1">📊 Dashboard Admin</h3>
                        <p class="mb-0 small text-white-50">Ringkasan statistik dan aktivitas sistem ACS Laundry</p>
                    </div>
                    <span class="badge-soft-light">
                        <i class="fas fa-sparkles me-1"></i> ACS Laundry Panel
                    </span>
                </div>

                <!-- KARTU STATISTIK RESPONSIF -->
                <div class="row g-3 mb-4">
                    <!-- Kartu Total Pelanggan -->
                    <div class="col-12 col-sm-6">
                        <div class="card card-custom stat-card-pelanggan p-3 p-md-4 h-100">
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <div>
                                    <span class="text-primary fw-bold small text-uppercase">Total Pelanggan Terdaftar</span>
                                    <h2 class="fw-bold text-gradient-blue mt-2 mb-0"><?= number_format($total_pelanggan, 0, ',', '.'); ?> <span class="fs-6 fw-semibold text-secondary">Orang</span></h2>
                                </div>
                                <div class="icon-box-blue">
                                    <i class="fas fa-users fs-4"></i>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kartu Total Pesanan -->
                    <div class="col-12 col-sm-6">
                        <div class="card card-custom stat-card-pesanan p-3 p-md-4 h-100">
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <div>
                                    <span class="fw-bold small text-uppercase" style="color: #0d9488;">Total Pesanan Masuk</span>
                                    <h2 class="fw-bold text-gradient-teal mt-2 mb-0"><?= number_format($total_pesanan, 0, ',', '.'); ?> <span class="fs-6 fw-semibold text-secondary">Pesanan</span></h2>
                                </div>
                                <div class="icon-box-teal">
                                    <i class="fas fa-shopping-cart fs-4"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- KARTU UCAPAN SELAMAT DATANG -->
                <div class="card card-custom welcome-card p-3 p-md-4">
                    <div class="d-flex align-items-center gap-3">
                        <div class="icon-box-amber d-none d-sm-flex">
                            <i class="fas fa-chart-line fs-4"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold text-dark mb-1">Selamat Datang Kembali, Admin!</h5>
                            <p class="text-muted mb-0 small">Gunakan menu navigasi untuk mengelola data pelanggan, pesanan, layanan, dan laporan keuangan secara terstruktur.</p>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>