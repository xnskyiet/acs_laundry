<?php
// admin/sidebar.php
$current_page = basename($_SERVER['PHP_SELF']);
?>
<style>
    .sidebar-container {
        width: 260px !important;
        min-width: 260px !important;
        max-width: 260px !important;
        flex-shrink: 0 !important;
        background: linear-gradient(180deg, #1e2b37 0%, #2b3d4f 50%, #3a5068 100%);
        height: 100vh;
        min-height: 100vh;
        overflow-y: auto;
        color: #e0e6ed;
        display: flex;
        flex-direction: column;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    .sidebar-header {
        padding: 25px 20px 15px 20px;
    }
    .sidebar-header h4 {
        margin: 0;
        font-weight: 700;
        color: #ffffff;
        font-size: 1.25rem;
    }
    .sidebar-menu {
        list-style: none;
        padding: 10px 0;
        margin: 0;
        flex: 1;
    }
    .menu-group-label {
        padding: 12px 20px 5px 20px;
        font-size: 0.85rem;
        font-weight: 700;
        color: #ffffff;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .sidebar-item a {
        display: flex;
        align-items: center;
        padding: 9px 20px 9px 38px;
        color: #b0c4de;
        text-decoration: none;
        font-size: 0.9rem;
        font-weight: 500;
        transition: all 0.2s ease;
    }
    .sidebar-item-main a {
        padding-left: 20px !important;
        color: #ffffff !important;
        font-weight: 600;
    }
    .sidebar-item a:hover, .sidebar-item a.active {
        color: #ffffff !important;
        background-color: rgba(255, 255, 255, 0.1);
    }
    .sidebar-item a.active {
        border-left: 4px solid #3498db;
    }
    .sidebar-icon {
        width: 22px;
        font-size: 0.92rem;
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        flex-shrink: 0;
        color: inherit;
    }
    .sidebar-footer {
        padding: 15px 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.08);
        font-size: 0.85rem;
        color: #b0c4de;
    }
</style>

<aside class="sidebar-container">
    <div class="sidebar-header">
        <h4>Portal Admin</h4>
    </div>

    <ul class="sidebar-menu">
        <li class="sidebar-item sidebar-item-main">
            <a href="index.php" class="<?= ($current_page == 'index.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-home"></i></span> Dashboard
            </a>
        </li>
        <li class="sidebar-item sidebar-item-main">
            <a href="produk.php" class="<?= ($current_page == 'produk.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-tshirt"></i></span> Produk & Layanan
            </a>
        </li>
        <li class="sidebar-item sidebar-item-main">
            <a href="stok.php" class="<?= ($current_page == 'stok.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-boxes"></i></span> Stok Bahan Baku
            </a>
        </li>

        <!-- Kelola Manajemen -->
        <div class="menu-group-label">
            <span class="sidebar-icon"><i class="fas fa-folder-open"></i></span> Kelola Manajemen
        </div>
        <li class="sidebar-item">
            <a href="pelanggan.php" class="<?= ($current_page == 'pelanggan.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-users"></i></span> Manajemen Pelanggan
            </a>
        </li>
        <li class="sidebar-item">
            <a href="karyawan.php" class="<?= ($current_page == 'karyawan.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-user-tie"></i></span> Manajemen Karyawan
            </a>
        </li>
        <li class="sidebar-item">
            <a href="admin_mgmt.php" class="<?= ($current_page == 'admin_mgmt.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-user-shield"></i></span> Manajemen Hak Akses
            </a>
        </li>
        <li class="sidebar-item">
            <a href="pesanan.php" class="<?= ($current_page == 'pesanan.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-shopping-cart"></i></span> Manajemen Pesanan
            </a>
        </li>
        <li class="sidebar-item">
            <a href="absensi.php" class="<?= ($current_page == 'absensi.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-clipboard-check"></i></span> Manajemen Rekap Absensi
            </a>
        </li>
        <li class="sidebar-item">
            <a href="pembayaran.php" class="<?= ($current_page == 'pembayaran.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-credit-card"></i></span> Manajemen Pembayaran
            </a>
        </li>
        <li class="sidebar-item">
            <a href="refund.php" class="<?= ($current_page == 'refund.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-undo"></i></span> Return & Refund
            </a>
        </li>

        <li class="sidebar-item sidebar-item-main mt-2">
            <a href="laporan_transaksi.php" class="<?= ($current_page == 'laporan_transaksi.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-file-alt"></i></span> Data Transaksi
            </a>
        </li>
        <li class="sidebar-item sidebar-item-main">
            <a href="laporan_keuangan.php" class="<?= ($current_page == 'laporan_keuangan.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-chart-line"></i></span> Laporan Keuangan
            </a>
        </li>
        <li class="sidebar-item sidebar-item-main">
            <a href="analitik.php" class="<?= ($current_page == 'analitik.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-chart-bar"></i></span> Analitik Statistik
            </a>
        </li>
        <li class="sidebar-item sidebar-item-main">
            <a href="crm.php" class="<?= ($current_page == 'crm.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-star"></i></span> CRM Pelanggan
            </a>
        </li>
        <li class="sidebar-item sidebar-item-main">
            <a href="pesan_masuk.php" class="<?= ($current_page == 'pesan_masuk.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-envelope-open-text"></i></span> Pesan Masuk
            </a>
        </li>

        <!-- Pengaturan Sistem -->
        <div class="menu-group-label mt-2">
            <span class="sidebar-icon"><i class="fas fa-cog"></i></span> Pengaturan Sistem
        </div>
        <li class="sidebar-item">
            <a href="pengaturan.php" class="<?= ($current_page == 'pengaturan.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon"><i class="fas fa-globe"></i></span> Profil Web (General)
            </a>
        </li>
        <li class="sidebar-item">
            <a href="../logout.php" style="color: #e74c3c !important;">
                <span class="sidebar-icon"><i class="fas fa-sign-out-alt"></i></span> Keluar / Logout
            </a>
        </li>
    </ul>

    <div class="sidebar-footer">
    </div>
</aside>