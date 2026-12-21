<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Portal Pengujian System ACS Laundry</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f4f6f9; padding: 2rem; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 2rem; border-radius: 10px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        h1 { color: #007bff; text-align: center; margin-bottom: 0.5rem; }
        p { text-align: center; color: #666; margin-bottom: 2rem; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem; }
        .card { border: 1px solid #e0e0e0; border-radius: 8px; padding: 1.5rem; background: #fafafa; }
        .card h3 { color: #2c3e50; margin-bottom: 1rem; border-bottom: 2px solid #007bff; padding-bottom: 0.5rem; }
        .card a { display: block; background: #007bff; color: white; text-decoration: none; padding: 0.6rem 1rem; border-radius: 5px; margin-bottom: 0.5rem; font-size: 0.9rem; font-weight: 500; text-align: center; transition: 0.2s; }
        .card a:hover { background: #0056b3; }
        .card a.admin { background: #2c3e50; }
        .card a.admin:hover { background: #1a252f; }
        .card a.employee { background: #27ae60; }
        .card a.employee:hover { background: #1e8449; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧺 Portal Pengujian ACS Laundry</h1>
        <p>Klik tombol mana saja di bawah ini untuk menguji setiap halaman aplikasi secara langsung.</p>
        
        <div class="grid">
            <div class="card">
                <h3>🌐 Area Publik</h3>
                <a href="index.php" target="_blank">Beranda Utama</a>
                <a href="kontak.php" target="_blank">Halaman Kontak</a>
                <a href="register.php" target="_blank">Form Register</a>
                <a href="login.php" target="_blank">Form Login</a>
            </div>

            <div class="card">
                <h3>🛍️ Area Pelanggan</h3>
                <a href="customer/index.php" target="_blank">Dashboard Customer</a>
                <a href="customer/produk.php" target="_blank">Katalog Layanan</a>
                <a href="customer/keranjang.php" target="_blank">Keranjang Belanja</a>
                <a href="customer/riwayat.php" target="_blank">Riwayat Pesanan</a>
            </div>

            <div class="card">
                <h3>👔 ERP Karyawan</h3>
                <a href="employee/index.php" class="employee" target="_blank">Dashboard Karyawan</a>
                <a href="employee/pesanan.php" class="employee" target="_blank">Proses Cucian</a>
            </div>

            <div class="card">
                <h3>👑 ERP Owner/Admin</h3>
                <a href="admin/index.php" class="admin" target="_blank">Dashboard Owner</a>
                <a href="admin/pesanan.php" class="admin" target="_blank">Kelola Pesanan</a>
                <a href="admin/produk.php" class="admin" target="_blank">Kelola Produk</a>
                <a href="admin/stok.php" class="admin" target="_blank">Kelola Stok</a>
                <a href="admin/pembayaran.php" class="admin" target="_blank">Verifikasi Bayar</a>
            </div>
        </div>
    </div>
</body>
</html>