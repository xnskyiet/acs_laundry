<?php
session_start();
require_once '../assets/config/database.php';

// Validasi akses khusus customer
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'customer') {
    // Jika belum login sebagai customer, arahkan ke halaman login utama
    header("Location: ../login.php");
    exit();
}

$nama_customer = $_SESSION['user']['nama'] ?? 'Pelanggan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Customer - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: radial-gradient(circle at top left, #e0f2fe 0%, #f5f3ff 45%, #ecfdf5 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #0f172a;
        }
        .navbar-custom {
            background: linear-gradient(90deg, #0f172a 0%, #1d4ed8 60%, #0d9488 100%);
        }
        .hero-section {
            background: linear-gradient(135deg, #2563eb 0%, #7c3aed 55%, #0d9488 100%);
            color: #ffffff;
            padding: 36px 28px;
            border-radius: 20px;
            margin-bottom: 28px;
            box-shadow: 0 16px 32px -12px rgba(37, 99, 235, 0.45);
            position: relative;
            overflow: hidden;
        }
        .hero-section::after {
            content: "";
            position: absolute;
            right: -40px;
            top: -40px;
            width: 170px;
            height: 170px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.14);
            pointer-events: none;
        }
        .feature-card {
            border-radius: 20px;
            border: 1px solid #dbeafe;
            box-shadow: 0 14px 30px -10px rgba(30, 41, 59, 0.12);
            background: #ffffff;
            height: 100%;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .feature-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 34px -10px rgba(37, 99, 235, 0.2);
        }
        .icon-badge-1 {
            width: 68px;
            height: 68px;
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #dbeafe 0%, #ede9fe 100%);
            color: #2563eb;
            margin-bottom: 16px;
        }
        .icon-badge-2 {
            width: 68px;
            height: 68px;
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #dcfce7 0%, #ccfbf1 100%);
            color: #0d9488;
            margin-bottom: 16px;
        }
        .icon-badge-3 {
            width: 68px;
            height: 68px;
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #fef3c7 0%, #ffedd5 100%);
            color: #d97706;
            margin-bottom: 16px;
        }
        @media (max-width: 576px) {
            .hero-section {
                padding: 24px 20px;
                border-radius: 16px;
            }
            .feature-card {
                border-radius: 16px;
            }
        }
    </style>
</head>
<body>

    <!-- Navbar Customer -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">🏢 ACS Laundry</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link active fw-semibold" href="index.php">Beranda</a></li>
                    <li class="nav-item"><a class="nav-link" href="produk.php">Layanan</a></li>
                    <li class="nav-item"><a class="nav-link" href="keranjang.php">Keranjang</a></li>
                    <li class="nav-item"><a class="nav-link" href="riwayat.php">Riwayat Pesanan</a></li>
                    <li class="nav-item"><a class="nav-link text-warning fw-semibold" href="../logout.php">Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Konten Utama Customer -->
    <div class="container my-4">
        <div class="hero-section shadow-sm">
            <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                <i class="fas fa-sparkles me-1"></i> Portal Pelanggan
            </span>
            <h2 class="fw-bold">Selamat Datang, <?= htmlspecialchars($nama_customer); ?>! 👋</h2>
            <p class="lead text-white-50">Nikmati kemudahan layanan cuci pakaian kilat dan bersih langsung dari rumah Anda.</p>
            <a href="produk.php" class="btn btn-light fw-bold text-primary px-4 py-2 mt-2 rounded-3 shadow-sm">
                <i class="fas fa-tshirt me-1"></i> Pesan Layanan Sekarang
            </a>
        </div>

        <div class="row text-center g-3">
            <div class="col-12 col-md-4 mb-2">
                <div class="card feature-card border-0 p-3">
                    <div class="card-body">
                        <div class="icon-badge-1">
                            <i class="fas fa-tshirt fa-2x"></i>
                        </div>
                        <h5 class="fw-bold text-primary">Layanan Lengkap</h5>
                        <p class="text-muted small mb-0">Cuci satuan, kiloan, setrika, hingga dry cleaning berkualitas.</p>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4 mb-2">
                <div class="card feature-card border-0 p-3">
                    <div class="card-body">
                        <div class="icon-badge-2">
                            <i class="fas fa-history fa-2x"></i>
                        </div>
                        <h5 class="fw-bold" style="color: #0f766e;">Riwayat Pemesanan</h5>
                        <p class="text-muted small mb-0">Pantau status cucian Anda secara real-time kapan saja.</p>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4 mb-2">
                <div class="card feature-card border-0 p-3">
                    <div class="card-body">
                        <div class="icon-badge-3">
                            <i class="fas fa-headset fa-2x"></i>
                        </div>
                        <h5 class="fw-bold text-warning">Bantuan & Refund</h5>
                        <p class="text-muted small mb-0">Layanan pengembalian atau komplain yang mudah dan cepat.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>