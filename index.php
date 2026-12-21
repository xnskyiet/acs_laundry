<?php
session_start();
require_once 'assets/config/database.php';

$pesan_status = '';

// Proses Kirim Pesan Kontak dari Halaman Utama
if (isset($_POST['kirim_pesan_home'])) {
    $nama = trim($_POST['nama']);
    $email = trim($_POST['email']);
    $pesan = trim($_POST['pesan']);

    if (!empty($nama) && !empty($email) && !empty($pesan)) {
        try {
            // Auto-Fix Database: Pastikan tabel pesan_kontak ada
            $pdo->exec("CREATE TABLE IF NOT EXISTS pesan_kontak (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama VARCHAR(100) NOT NULL,
                email VARCHAR(100) NOT NULL,
                pesan TEXT NOT NULL,
                status ENUM('belum_dibaca', 'sudah_dibaca') DEFAULT 'belum_dibaca',
                tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )");

            $stmt = $pdo->prepare("INSERT INTO pesan_kontak (nama, email, pesan) VALUES (?, ?, ?)");
            $stmt->execute([$nama, $email, $pesan]);
            $pesan_status = "<div style='background: #d4edda; color: #155724; padding: 12px; border-radius: 6px; margin-bottom: 20px; text-align: center;'>Terima kasih! Pesan Anda berhasil dikirimkan kepada tim ACS Laundry.</div>";
        } catch (\PDOException $e) {
            $pesan_status = "<div style='background: #f8d7da; color: #721c24; padding: 12px; border-radius: 6px; margin-bottom: 20px; text-align: center;'>Gagal mengirim pesan.</div>";
        }
    } else {
        $pesan_status = "<div style='background: #fff3cd; color: #856404; padding: 12px; border-radius: 6px; margin-bottom: 20px; text-align: center;'>Semua kolom wajib diisi!</div>";
    }
}

// Ambil daftar layanan produk dari database
try {
    $stmt = $pdo->query("SELECT * FROM produk ORDER BY id DESC");
    $list_produk = $stmt->fetchAll();
} catch (\PDOException $e) {
    $list_produk = [];
}

// Fungsi pembantu untuk mengambil URL foto layanan yang sesuai
function getFotoLayanan($nama, $foto_db = null) {
    // 1. Cek jika ada foto yang diunggah di folder uploads
    if (!empty($foto_db) && file_exists('uploads/' . $foto_db)) {
        return 'uploads/' . $foto_db;
    }
    
    // 2. Foto Asli berdasarkan Jenis Layanan
    $nama_lower = strtolower($nama);
    
    if (strpos($nama_lower, 'sepatu') !== false || strpos($nama_lower, 'sneakers') !== false) {
        return 'https://images.unsplash.com/photo-1595950653106-6c9ebd614d3a?q=80&w=600&auto=format&fit=crop';
    } elseif (strpos($nama_lower, 'karpet') !== false || strpos($nama_lower, 'selimut') !== false || strpos($nama_lower, 'bed') !== false) {
        return 'https://images.unsplash.com/photo-1584100936595-c0654b55a2e2?q=80&w=600&auto=format&fit=crop';
    } elseif (strpos($nama_lower, 'jas') !== false || strpos($nama_lower, 'gaun') !== false || strpos($nama_lower, 'blazer') !== false) {
        return 'https://images.unsplash.com/photo-1594938298603-c8148c4dae35?q=80&w=600&auto=format&fit=crop';
    } elseif (strpos($nama_lower, 'tas') !== false || strpos($nama_lower, 'ransel') !== false) {
        return 'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?q=80&w=600&auto=format&fit=crop';
    } elseif (strpos($nama_lower, 'setrika') !== false || strpos($nama_lower, 'express') !== false) {
        return 'https://images.unsplash.com/photo-1517677208171-0bc6725a3e60?q=80&w=600&auto=format&fit=crop';
    } else {
        return 'https://images.unsplash.com/photo-1545173168-9f1947eebb7f?q=80&w=600&auto=format&fit=crop';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>ACS Laundry - Layanan Cuci Profesional & Kilat</title>
    <style>
        * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; padding: 0; scroll-behavior: smooth; }
        body { background-color: #f8fafc; color: #1e293b; overflow-x: hidden; }
        
        /* Navbar Responsive */
        nav { 
            background: #ffffff; 
            padding: 1rem 5%; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06); 
            position: sticky; 
            top: 0; 
            z-index: 1000; 
        }
        .logo { font-size: 1.5rem; font-weight: 800; color: #0f172a; text-decoration: none; display: flex; align-items: center; gap: 8px; letter-spacing: -0.02em; }
        .logo span.accent-dot { color: #f59e0b; }
        .nav-links { display: flex; align-items: center; gap: 1.6rem; }
        .nav-links a { text-decoration: none; color: #334155; font-weight: 600; font-size: 0.94rem; transition: 0.2s; }
        .nav-links a:hover { color: #0284c7; }
        .btn-login { background: #f59e0b; color: #0f172a !important; padding: 0.55rem 1.3rem; border-radius: 999px; font-weight: 700; text-align: center; box-shadow: 0 6px 16px rgba(245, 158, 11, 0.28); transition: 0.2s; }
        .btn-login:hover { background: #d97706; color: #ffffff !important; transform: translateY(-1px); }

        /* Menu Toggle untuk Mobile */
        .menu-toggle { display: none; flex-direction: column; cursor: pointer; gap: 5px; padding: 5px; }
        .menu-toggle span { width: 25px; height: 3px; background-color: #0284c7; border-radius: 3px; transition: 0.3s; }

        /* Hero Banner Biru ala Referensi */
        .hero {
            background: linear-gradient(120deg, #0284c7 0%, #0ea5e9 55%, #0369a1 100%);
            color: white;
            padding: 4rem 5% 5.2rem 5%;
            position: relative;
            overflow: hidden;
        }
        .hero::before {
            content: "";
            position: absolute;
            width: 340px;
            height: 340px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
            right: 8%;
            top: -90px;
            pointer-events: none;
        }
        .hero-inner {
            max-width: 1100px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1.2fr 0.8fr;
            gap: 2.2rem;
            align-items: center;
            position: relative;
            z-index: 1;
        }
        .hero-tag {
            display: inline-block;
            background: #f59e0b;
            color: #0f172a;
            font-size: 0.75rem;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 1rem;
        }
        .hero h1 { font-size: 2.5rem; font-weight: 800; margin-bottom: 0.9rem; line-height: 1.15; letter-spacing: -0.02em; }
        .hero p { font-size: 1.02rem; max-width: 620px; margin-bottom: 1.7rem; opacity: 0.95; line-height: 1.6; }
        .hero-actions { display: flex; flex-wrap: wrap; gap: 0.85rem; align-items: center; }
        .hero-btn { background: #0f172a; color: #ffffff; padding: 0.78rem 1.75rem; border-radius: 999px; font-weight: 700; text-decoration: none; box-shadow: 0 8px 20px rgba(15, 23, 42, 0.25); display: inline-block; transition: 0.2s; font-size: 0.94rem; }
        .hero-btn:hover { background: #1e293b; transform: translateY(-2px); }
        .hero-btn-amber { background: #f59e0b; color: #0f172a; padding: 0.78rem 1.75rem; border-radius: 999px; font-weight: 700; text-decoration: none; box-shadow: 0 8px 20px rgba(245, 158, 11, 0.35); display: inline-block; transition: 0.2s; font-size: 0.94rem; }
        .hero-btn-amber:hover { background: #d97706; color: #ffffff; transform: translateY(-2px); }

        .hero-visual {
            position: relative;
            background: rgba(255, 255, 255, 0.14);
            border: 2px solid rgba(255, 255, 255, 0.35);
            border-radius: 22px;
            padding: 10px;
            box-shadow: 0 20px 36px rgba(15, 23, 42, 0.24);
        }
        .hero-visual img {
            width: 100%;
            height: 270px;
            object-fit: cover;
            border-radius: 16px;
            display: block;
        }
        .hero-spark {
            position: absolute;
            top: -12px;
            right: -10px;
            background: #f59e0b;
            color: #0f172a;
            font-weight: 800;
            font-size: 0.78rem;
            padding: 6px 12px;
            border-radius: 999px;
            box-shadow: 0 6px 14px rgba(15, 23, 42, 0.2);
        }

        /* 3 Kartu Keunggulan Melayang ala Referensi */
        .highlights-wrap {
            max-width: 1100px;
            margin: -2.4rem auto 2.5rem auto;
            padding: 0 20px;
            position: relative;
            z-index: 5;
        }
        .highlights-grid {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 14px 32px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            overflow: hidden;
        }
        .highlight-box {
            padding: 1.5rem 1.6rem;
            border-right: 1px solid #e2e8f0;
        }
        .highlight-box:last-child { border-right: none; }
        .highlight-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #fef3c7;
            color: #d97706;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 1.1rem;
            margin-bottom: 0.7rem;
        }
        .highlight-box h3 { font-size: 1rem; font-weight: 700; color: #0f172a; margin-bottom: 0.35rem; }
        .highlight-box p { font-size: 0.85rem; color: #64748b; line-height: 1.45; }

        /* Container Umum */
        .container { max-width: 1100px; margin: 3rem auto; padding: 0 20px; }
        .section-kicker {
            display: inline-block;
            background: #fef3c7;
            color: #b45309;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.07em;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 6px;
            margin-bottom: 0.55rem;
        }
        .section-title { text-align: center; margin-bottom: 2.3rem; }
        .section-title h2 { font-size: 2rem; color: #0f172a; margin-bottom: 0.45rem; font-weight: 800; letter-spacing: -0.02em; }
        .section-title p { color: #64748b; font-size: 0.95rem; max-width: 640px; margin: 0 auto; }

        /* Tentang Kami (2 Kolom ala Referensi) */
        .about-section { background: white; padding: 2.6rem; border-radius: 18px; border: 1px solid #e2e8f0; box-shadow: 0 10px 26px rgba(15, 23, 42, 0.05); display: grid; grid-template-columns: 0.95fr 1.05fr; gap: 2.4rem; align-items: center; margin-bottom: 3rem; }
        .about-img { background: #e0f2fe; border-radius: 16px; height: 290px; overflow: hidden; display: flex; align-items: center; justify-content: center; border: 3px solid #f59e0b; }
        .about-img img { width: 100%; height: 100%; object-fit: cover; }
        .about-text h2 { color: #0f172a; margin-bottom: 0.85rem; font-size: 1.85rem; font-weight: 800; line-height: 1.2; letter-spacing: -0.02em; }
        .about-text p { color: #475569; line-height: 1.65; margin-bottom: 1rem; font-size: 0.95rem; }
        .about-pillars { display: flex; flex-direction: column; gap: 0.65rem; margin-top: 0.5rem; }
        .about-pillar-item {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #0284c7;
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 0.88rem;
            font-weight: 600;
            color: #1e293b;
        }
        .about-pillar-item span { color: #f59e0b; font-weight: 800; }

        /* Grid Produk Card */
        .grid-produk { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem; }
        .card-produk { background: white; border-radius: 14px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05); display: flex; flex-direction: column; transition: 0.25s; }
        .card-produk:hover { transform: translateY(-4px); box-shadow: 0 14px 28px rgba(2, 132, 199, 0.14); border-color: #7dd3fc; }
        .card-img { background: #e0f2fe; height: 185px; overflow: hidden; display: flex; align-items: center; justify-content: center; }
        .card-img img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s ease; }
        .card-produk:hover .card-img img { transform: scale(1.05); }
        .card-body { padding: 1.25rem; display: flex; flex-direction: column; flex: 1; }
        .badge { background: #fef3c7; color: #b45309; padding: 3px 10px; border-radius: 20px; font-size: 0.74rem; font-weight: 700; width: fit-content; margin-bottom: 0.6rem; }
        .card-body h3 { font-size: 1.1rem; color: #0f172a; margin-bottom: 0.4rem; font-weight: 700; }
        .card-body p { color: #64748b; font-size: 0.85rem; flex: 1; margin-bottom: 0.85rem; line-height: 1.45; }
        .price { font-size: 1.18rem; font-weight: 800; color: #0284c7; margin-bottom: 0.85rem; }
        .btn-pesan { background: #0284c7; color: white; text-align: center; padding: 0.65rem; border-radius: 8px; text-decoration: none; font-weight: 600; display: block; transition: 0.2s; font-size: 0.9rem; }
        .btn-pesan:hover { background: #0369a1; }

        /* Bagian Kontak & Lokasi (Banner Biru + Kartu Form ala Referensi) */
        .contact-section {
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            padding: 2.6rem;
            border-radius: 18px;
            box-shadow: 0 14px 30px rgba(2, 132, 199, 0.22);
            margin-bottom: 3rem;
            color: #ffffff;
        }
        .contact-section .section-kicker { background: #f59e0b; color: #0f172a; }
        .contact-section .section-title h2 { color: #ffffff; }
        .contact-section .section-title p { color: rgba(255, 255, 255, 0.88); }
        .contact-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; align-items: start; }
        .contact-info-box {
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 14px;
            padding: 1.5rem;
        }
        .contact-form-box {
            background: #ffffff;
            color: #1e293b;
            border-radius: 14px;
            padding: 1.6rem;
            border-top: 5px solid #f59e0b;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.16);
        }
        .form-group { margin-bottom: 1rem; text-align: left; }
        .form-group label { display: block; font-size: 0.85rem; font-weight: 700; color: #334155; margin-bottom: 0.4rem; }
        .form-control { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.94rem; transition: 0.2s; }
        .form-control:focus { outline: none; border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); }
        .btn-submit { background: #f59e0b; color: #0f172a; padding: 11px 18px; border: none; border-radius: 8px; font-weight: 700; cursor: pointer; transition: 0.2s; width: 100%; font-size: 0.94rem; }
        .btn-submit:hover { background: #d97706; color: #ffffff; }

        /* FAQ & Footer */
        .faq-container { background: white; padding: 2.5rem; border-radius: 18px; border: 1px solid #e2e8f0; box-shadow: 0 10px 26px rgba(15, 23, 42, 0.05); margin-bottom: 3rem; }
        .faq-item { margin-bottom: 1.4rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 1rem; }
        .faq-item:last-child { margin-bottom: 0; border-bottom: none; padding-bottom: 0; }
        .faq-item h4 { color: #0f172a; margin-bottom: 0.4rem; font-size: 1.03rem; font-weight: 700; }
        .faq-item p { color: #64748b; font-size: 0.9rem; line-height: 1.55; }
        footer { background: #0f172a; color: #e2e8f0; text-align: center; padding: 1.5rem 1rem; font-size: 0.85rem; border-top: 4px solid #f59e0b; }

        /* --- PENYESUAIAN KHUSUS TABLET --- */
        @media(max-width: 992px) {
            .container { padding: 0 15px; margin: 2rem auto; }
            .hero-inner { grid-template-columns: 1fr; text-align: center; }
            .hero p { margin-left: auto; margin-right: auto; }
            .hero-actions { justify-content: center; }
            .highlights-grid { grid-template-columns: 1fr; }
            .highlight-box { border-right: none; border-bottom: 1px solid #e2e8f0; }
            .highlight-box:last-child { border-bottom: none; }
            .about-section, .contact-section, .faq-container { padding: 2rem; }
        }

        /* --- PENYESUAIAN KHUSUS HP / MOBILE (MAX 768px) --- */
        @media(max-width: 768px) {
            .menu-toggle { display: flex; }
            .nav-links { 
                display: none; 
                flex-direction: column; 
                width: 100%; 
                position: absolute; 
                top: 100%; 
                left: 0; 
                background: white; 
                padding: 1rem 5%; 
                box-shadow: 0 5px 10px rgba(0,0,0,0.1); 
                gap: 1rem; 
                align-items: stretch;
            }
            .nav-links.active { display: flex; }
            .nav-links a { padding: 8px 0; border-bottom: 1px solid #f0f0f0; }
            .btn-login { width: 100%; margin-top: 5px; }

            .hero { padding: 2.5rem 15px 3.2rem 15px; }
            .hero h1 { font-size: 1.65rem; }
            .hero p { font-size: 0.9rem; margin-bottom: 1.2rem; }
            .hero-actions { flex-direction: column; }
            .hero-btn, .hero-btn-amber { width: 100%; text-align: center; padding: 0.8rem; }
            .hero-visual img { height: 200px; }

            .highlights-wrap { margin-top: -1.5rem; padding: 0 15px; }
            .highlight-box { padding: 1.15rem 1.25rem; }

            .section-title { margin-bottom: 1.5rem; }
            .section-title h2 { font-size: 1.4rem; }
            .section-title p { font-size: 0.85rem; }

            .grid-produk { grid-template-columns: 1fr; gap: 1rem; }
            .card-img { height: 200px; }

            .about-section { grid-template-columns: 1fr; padding: 1.2rem; gap: 1.2rem; margin-bottom: 2rem; }
            .about-text h2 { font-size: 1.35rem; }
            .about-text p { font-size: 0.88rem; }
            .about-img { height: 190px; }

            .contact-section { padding: 1.2rem; margin-bottom: 2rem; }
            .contact-grid { grid-template-columns: 1fr; gap: 1.5rem; }
            .contact-info-box, .contact-form-box { padding: 1.15rem; }

            .faq-container { padding: 1.2rem; margin-bottom: 2rem; }
            .faq-item h4 { font-size: 0.95rem; }
            .faq-item p { font-size: 0.85rem; }
        }
    </style>
</head>
<body>

    <!-- Navbar -->
    <nav>
        <a href="index.php" class="logo">ACS Laundry<span class="accent-dot">.</span></a>
        <div class="menu-toggle" onclick="document.querySelector('.nav-links').classList.toggle('active')">
            <span></span>
            <span></span>
            <span></span>
        </div>
        <div class="nav-links">
            <a href="index.php">Beranda</a>
            <a href="#katalog">Katalog</a>
            <a href="#tentang">Tentang Kami</a>
            <a href="#kontak">Kontak</a>
            <a href="#faq">FAQ</a>
            <?php if(isset($_SESSION['user_id']) || isset($_SESSION['user_logged']) || isset($_SESSION['karyawan_logged']) || isset($_SESSION['admin_logged'])): ?>
                <a href="customer/index.php" class="btn-login" style="background: #28a745; color: #ffffff !important;">Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="btn-login">Login / Masuk</a>
            <?php endif; ?>
        </div>
    </nav>

    <!-- Hero Banner -->
    <div class="hero">
        <div class="hero-inner">
            <div>
                <span class="hero-tag">Selamat Datang di ACS Laundry</span>
                <h1>Solusi Cerdas Kebersihan Pakaian Anda</h1>
                <p>Perawatan Lengkap untuk Semua Jenis Barang. Melayani pencucian pakaian, sepatu, tas, hingga perlengkapan rumah. Dibersihkan dengan metode khusus sesuai bahan agar tetap awet, bersih, dan higienis.</p>
                <div class="hero-actions">
                    <a href="#katalog" class="hero-btn-amber">Pesan Layanan Sekarang</a>
                    <a href="#tentang" class="hero-btn">Tentang Kami</a>
                </div>
            </div>
            <div class="hero-visual">
                <span class="hero-spark">Bersih &amp; Higienis</span>
                <img src="https://images.unsplash.com/photo-1545173168-9f1947eebb7f?q=80&w=800&auto=format&fit=crop" alt="ACS Laundry Profesional" onerror="this.src='https://images.unsplash.com/photo-1517677208171-0bc6725a3e60?q=80&w=800&auto=format&fit=crop';">
            </div>
        </div>
    </div>

    <!-- 3 Kartu Keunggulan ala Referensi -->
    <div class="highlights-wrap">
        <div class="highlights-grid">
            <div class="highlight-box">
                <div class="highlight-icon">✦</div>
                <h3>Metode Khusus Sesuai Bahan</h3>
                <p>Dibersihkan secara teliti sesuai jenis kain agar pakaian, sepatu, tas, dan perlengkapan rumah tetap awet.</p>
            </div>
            <div class="highlight-box">
                <div class="highlight-icon">⚡</div>
                <h3>Reguler &amp; Express / Kilat</h3>
                <p>Tersedia layanan reguler 3–4 hari maupun layanan express/kilat selesai dalam 1 hari (24 jam).</p>
            </div>
            <div class="highlight-box">
                <div class="highlight-icon">🧼</div>
                <h3>1 Mesin Khusus 1 Pelanggan</h3>
                <p>Dicuci terpisah tanpa dicampur dengan pakaian pelanggan lain demi menjaga higienitas dan mencegah tertukar.</p>
            </div>
        </div>
    </div>

    <!-- Katalog Layanan -->
    <div class="container" id="katalog">
        <div class="section-title">
            <span class="section-kicker">Layanan Kami</span>
            <h2>Katalog Layanan Kami</h2>
            <p>Pilih berbagai kebutuhan cuci pakaian, karpet, hingga sepatu kesayangan Anda.</p>
        </div>

        <?php if (empty($list_produk)): ?>
            <div style="text-align: center; padding: 2rem; background: white; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
                <p style="color: #64748b; font-size: 0.9rem;">Belum ada layanan yang tersedia saat ini. Silakan tambahkan melalui Panel Admin.</p>
            </div>
        <?php else: ?>
            <div class="grid-produk">
                <?php foreach($list_produk as $p): ?>
                    <?php 
                        $foto_url = getFotoLayanan($p['nama_produk'], $p['foto'] ?? ($p['gambar'] ?? null));
                    ?>
                    <div class="card-produk">
                        <div class="card-img">
                            <img src="<?= $foto_url; ?>" alt="<?= htmlspecialchars($p['nama_produk']); ?>" onerror="this.src='https://images.unsplash.com/photo-1545173168-9f1947eebb7f?q=80&w=600&auto=format&fit=crop';">
                        </div>
                        <div class="card-body">
                            <span class="badge"><?= htmlspecialchars($p['kategori'] ?? 'Reguler'); ?></span>
                            <h3><?= htmlspecialchars($p['nama_produk']); ?></h3>
                            <p><?= htmlspecialchars($p['deskripsi'] ?? 'Layanan cuci bersih dan higienis.'); ?></p>
                            <div class="price">Rp <?= number_format($p['harga'], 0, ',', '.'); ?></div>
                            <a href="login.php" class="btn-pesan">Pesan Layanan</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tentang Kami Section -->
    <div class="container" id="tentang">
        <div class="about-section">
            <div class="about-img">
                <img src="https://images.unsplash.com/photo-1517677208171-0bc6725a3e60?q=80&w=800&auto=format&fit=crop" alt="Tentang ACS Laundry" onerror="this.src='https://images.unsplash.com/photo-1545173168-9f1947eebb7f?q=80&w=800&auto=format&fit=crop';">
            </div>
            <div class="about-text">
                <span class="section-kicker">Tentang Kami</span>
                <h2>Tentang ACS Laundry</h2>
                <p>Berdiri dengan komitmen pelayanan terbaik, <b>ACS Laundry</b> memberikan kemudahan dalam merawat pakaian kesayangan Anda. Mulai dari pakaian sehari-hari, jas formal, gaun, sepatu, hingga karpet, semua kami tangani secara teliti dan profesional.</p>
                <p>Kami memadukan formula pembersih ramah lingkungan, teknik spotting noda membandel, serta proses pengeringan higienis agar pakaian Anda selalu tampak baru, harum, dan nyaman dikenakan setiap hari.</p>
                <div class="about-pillars">
                    <div class="about-pillar-item"><span>✓</span> Formula pembersih ramah lingkungan &amp; aman bagi serat kain</div>
                    <div class="about-pillar-item"><span>✓</span> Penanganan noda membandel (spotting) sebelum pencucian utama</div>
                    <div class="about-pillar-item"><span>✓</span> Proses pengeringan higienis, rapi, dan harum tahan lama</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bagian Kontak & Kunjungi Kami -->
    <div class="container" id="kontak">
        <div class="contact-section">
            <?= $pesan_status; ?>
            <div class="section-title" style="margin-bottom: 1.8rem;">
                <span class="section-kicker">Kontak &amp; Lokasi</span>
                <h2>Hubungi &amp; Kunjungi Kami</h2>
                <p>Silakan kunjungi lokasi kami atau kirimkan pesan jika ada pertanyaan.</p>
            </div>
            <div class="contact-grid">
                <div class="contact-info-box">
                    <h3 style="color: #ffffff; margin-bottom: 1rem; font-size: 1.15rem;">📍 Informasi Lokasi</h3>
                    <div style="margin-bottom: 1rem;">
                        <strong style="color: #fde68a; font-size: 0.9rem;">Alamat Outlet:</strong>
                        <p style="color: rgba(255,255,255,0.92); margin-top: 0.25rem; line-height: 1.5; font-size: 0.88rem;">Jl. Raya Tengah No.14, RT.14/RW.3, Kp. Tengah, Kec. Kramat Jati, Kota Jakarta Timur, DKI Jakarta</p>
                    </div>
                    <div style="margin-bottom: 1rem;">
                        <strong style="color: #fde68a; font-size: 0.9rem;">Telepon / WhatsApp:</strong>
                        <p style="color: rgba(255,255,255,0.92); margin-top: 0.25rem; font-size: 0.88rem;">+62 81317007181 </p>
                    </div>
                    <div>
                        <strong style="color: #fde68a; font-size: 0.9rem;">Jam Operasional:</strong>
                        <p style="color: rgba(255,255,255,0.92); margin-top: 0.25rem; font-size: 0.88rem;">Senin - Minggu: 08.00 - 19.00 WIB</p>
                    </div>
                </div>
                <div class="contact-form-box">
                    <h3 style="color: #0f172a; margin-bottom: 0.9rem; font-size: 1.15rem;">Kirim Pesan</h3>
                    <form action="#kontak" method="POST">
                        <div class="form-group">
                            <label>Nama Lengkap</label>
                            <input type="text" name="nama" class="form-control" required placeholder="Masukkan nama Anda">
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control" required placeholder="nama@email.com">
                        </div>
                        <div class="form-group">
                            <label>Pesan / Pertanyaan</label>
                            <textarea name="pesan" class="form-control" rows="3" required placeholder="Tuliskan pesan Anda..."></textarea>
                        </div>
                        <button type="submit" name="kirim_pesan_home" class="btn-submit">Kirim Pesan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- FAQ Section -->
    <div class="container" id="faq">
        <div class="faq-container">
            <div class="section-title" style="margin-bottom: 1.5rem;">
                <span class="section-kicker">Pusat Bantuan</span>
                <h2>Pertanyaan yang Sering Diajukan (FAQ)</h2>
                <p>Temukan jawaban lengkap seputar prosedur, layanan, dan ketentuan pencucian kami.</p>
            </div>
            <div class="faq-item">
                <h4>1. Bagaimana cara memesan layanan di ACS Laundry?</h4>
                <p>Anda cukup melakukan Login/Masuk ke akun Anda melalui web, pilih jenis layanan atau produk yang diinginkan pada katalog, lalu ikuti langkah-langkah pemesanan hingga selesai.</p>
            </div>
            <div class="faq-item">
                <h4>2. Berapa lama estimasi waktu pengerjaan cucian?</h4>
                <p>Untuk layanan Reguler umumnya memakan waktu 3 sampai 4 hari. Sedangkan untuk layanan Express/Kilat, pakaian Anda dapat selesai dalam waktu 1 hari (24 jam) saja.</p>
            </div>
            <div class="faq-item">
                <h4>3. Apakah pakaian saya dicampur dengan pakaian pelanggan lain?</h4>
                <p>Tidak sama sekali. Kami menerapkan prosedur operasional yang ketat dengan mencuci setiap pakaian pelanggan secara terpisah (1 mesin khusus untuk 1 pelanggan) demi menjaga higienitas dan mencegah pakaian tertukar.</p>
            </div>
            <div class="faq-item">
                <h4>4. Jenis bahan pakaian apa saja yang dapat dicuci di ACS Laundry?</h4>
                <p>Kami melayani hampir semua jenis bahan, mulai dari pakaian sehari-hari katun, jeans, wol, pakaian pesta atau gaun mewah, jas formal, hingga perlengkapan rumah tangga seperti selimut, bedcover, gorden, dan karpet.</p>
            </div>
            <div class="faq-item">
                <h4>5. Bagaimana jika ada noda membandel pada pakaian saya?</h4>
                <p>Tim kami akan melakukan pengecekan awal (*sorting*) dan penanganan noda khusus (*spotting*) menggunakan cairan pembersih noda yang aman bagi serat kain sebelum proses pencucian utama dimulai.</p>
            </div>
            <div class="faq-item">
                <h4>6. Apakah tersedia layanan antar-jemput pakaian?</h4>
                <p>Kami belum menyediakan layanan antar jemput.</p>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <p>&copy; 2026 ACS Laundry Copyright.</p>
    </footer>

</body>
</html>