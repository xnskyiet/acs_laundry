<?php
// employee/stok.php
session_start();

// 1. Koneksi Database
$db_path = '../assets/config/database.php';
if (file_exists($db_path)) {
    require_once $db_path;
} elseif (file_exists('assets/config/database.php')) {
    require_once 'assets/config/database.php';
}

// 2. Cek Sesi Karyawan
if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    // header("Location: ../login.php");
    // exit();
}

$message = '';
$message_type = '';

// 3. PROSES: Input Pemakaian Stok (Pengurangan) oleh Karyawan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pakai_stok'])) {
    $id_bahan = intval($_POST['id_bahan'] ?? 0);
    $jumlah_pakai = floatval($_POST['jumlah_pakai'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? 'Pemakaian Operasional Laundry');

    if ($id_bahan > 0 && $jumlah_pakai > 0) {
        if (isset($pdo) && ($pdo instanceof PDO)) {
            try {
                $stmt_check = $pdo->prepare("SELECT jumlah, nama_bahan, satuan FROM stok_bahan_baku WHERE id = ?");
                $stmt_check->execute([$id_bahan]);
                $bahan = $stmt_check->fetch();

                if ($bahan) {
                    if ($bahan['jumlah'] >= $jumlah_pakai) {
                        // Kurangi Stok Utama
                        $stmt_update = $pdo->prepare("UPDATE stok_bahan_baku SET jumlah = jumlah - ? WHERE id = ?");
                        $stmt_update->execute([$jumlah_pakai, $id_bahan]);

                        $message = "Berhasil mencatat pemakaian " . htmlspecialchars($bahan['nama_bahan']) . " sebanyak " . $jumlah_pakai . " " . htmlspecialchars($bahan['satuan']);
                        $message_type = "success";
                    } else {
                        $message = "Gagal! Jumlah pemakaian melebihi sisa stok yang ada (" . $bahan['jumlah'] . " " . htmlspecialchars($bahan['satuan']) . ").";
                        $message_type = "danger";
                    }
                }
            } catch (PDOException $e) {
                $message = "Error Database: " . $e->getMessage();
                $message_type = "danger";
            }
        } else {
            $message = "Koneksi database PDO belum tersedia.";
            $message_type = "danger";
        }
    } else {
        $message = "Mohon isi jumlah pemakaian dengan benar.";
        $message_type = "warning";
    }
}

// 4. Fetch Data Stok Terbaru
$stok_list = [];
if (isset($pdo) && ($pdo instanceof PDO)) {
    try {
        $stmt = $pdo->query("SELECT * FROM stok_bahan_baku ORDER BY id DESC");
        $stok_list = $stmt->fetchAll();
    } catch (PDOException $e) {
        $stok_list = [];
    }
}

// Referensi stok awal agar konsisten dengan tampilan admin
$referensi_stok_awal = [
    'Tag Label Anti Air'        => 100,
    'Plastik Packing 35x50'     => 100,
    'Softener Soft & Fresh'     => 10,
    'Pelicin pakaian'           => 10,
    'Parfum pakaian'            => 10,
    'Deterjen Liquid Lavender'  => 20,
];

// Menentukan halaman aktif
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Bahan Baku - ACS Laundry Karyawan</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body { 
            background-color: #f4f6f9; 
            min-height: 100vh; 
            margin: 0; 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        .app-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        /* --- SIDEBAR NAVY/SLATE SAMA PERSIS GAMBAR --- */
        .desktop-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            z-index: 1020;
        }
        .sidebar-container {
            width: 260px;
            min-width: 260px;
            height: 100%;
            min-height: 100vh;
            background-color: #1a2536;
            color: #ffffff;
            padding: 25px 15px;
            display: flex;
            flex-direction: column;
        }
        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.25rem;
            font-weight: 700;
            color: #ffffff;
            margin-bottom: 35px;
            padding-left: 10px;
        }
        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 8px;
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .nav-item-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 18px;
            color: #94a3b8;
            text-decoration: none;
            font-size: 0.95rem;
            font-weight: 500;
            border-radius: 8px;
            transition: all 0.2s ease;
        }
        .nav-item-link:hover {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.05);
        }
        .nav-item-link.active {
            color: #ffffff;
            background-color: #27364b;
            font-weight: 600;
            border-left: 4px solid #0088ff;
            border-top-left-radius: 2px;
            border-bottom-left-radius: 2px;
        }
        .nav-item-link i {
            font-size: 1.1rem;
            width: 20px;
            text-align: center;
        }
        .nav-item-link.text-danger-custom {
            color: #f87171;
            margin-top: 25px;
        }
        .nav-item-link.text-danger-custom:hover {
            color: #ef4444;
            background-color: rgba(239, 68, 68, 0.1);
        }

        /* --- STYLING UTAMA --- */
        .main-wrapper {
            flex: 1;
            min-width: 0;
            margin-left: 260px;
            display: flex;
            flex-direction: column;
        }
        .main-content { 
            padding: 25px; 
            flex: 1;
            width: 100%;
            max-width: 100%;
            overflow-x: hidden;
        }
        .card-custom { 
            background: #ffffff; 
            border-radius: 12px; 
            border: none; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.04); 
        }
        .mobile-navbar {
            display: none;
            background-color: #1a2536;
            color: #ffffff;
            padding: 12px 20px;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content { padding: 15px; }
        }
    </style>
</head>
<body>

    <!-- NAVBAR MOBILE / TABLET -->
    <div class="mobile-navbar">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-light btn-sm px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <span class="fw-bold fs-6 mb-0">ACS Laundry Karyawan</span>
        </div>
        <span class="badge bg-success">Staf</span>
    </div>

    <!-- DRAWER SIDEBAR MOBILE -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <div class="sidebar-container w-100">
                <div class="sidebar-brand">
                    <span>Portal Karyawan</span>
                </div>
                <ul class="sidebar-nav">
                    <li>
                        <a href="index.php" class="nav-item-link <?= ($current_page == 'index.php') ? 'active' : '' ?>">
                            <i class="fas fa-home"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="absensi.php" class="nav-item-link <?= ($current_page == 'absensi.php') ? 'active' : '' ?>">
                            <i class="fas fa-camera"></i>
                            <span>Absensi & Shift</span>
                        </a>
                    </li>
                    <li>
                        <a href="pesanan.php" class="nav-item-link <?= ($current_page == 'pesanan.php') ? 'active' : '' ?>">
                            <i class="fas fa-tshirt"></i>
                            <span>Progress Pesanan</span>
                        </a>
                    </li>
                    <li>
                        <a href="pelanggan.php" class="nav-item-link <?= ($current_page == 'pelanggan.php') ? 'active' : '' ?>">
                            <i class="fas fa-users"></i>
                            <span>Manajemen Pelanggan</span>
                        </a>
                    </li>
                    <li>
                        <a href="stok.php" class="nav-item-link <?= ($current_page == 'stok.php') ? 'active' : '' ?>">
                            <i class="fas fa-boxes-stacked"></i>
                            <span>Stok Bahan Baku</span>
                        </a>
                    </li>
                    <li>
                        <a href="../logout.php" class="nav-item-link text-danger-custom">
                            <i class="fas fa-right-from-bracket"></i>
                            <span>Keluar</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <!-- MAIN APP CONTAINER -->
    <div class="app-container">
        <!-- SIDEBAR DESKTOP -->
        <div class="desktop-sidebar">
            <div class="sidebar-container">
                <div class="sidebar-brand">
                    <span>Portal Karyawan</span>
                </div>
                <ul class="sidebar-nav">
                    <li>
                        <a href="index.php" class="nav-item-link <?= ($current_page == 'index.php') ? 'active' : '' ?>">
                            <i class="fas fa-home"></i>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="absensi.php" class="nav-item-link <?= ($current_page == 'absensi.php') ? 'active' : '' ?>">
                            <i class="fas fa-camera"></i>
                            <span>Absensi & Shift</span>
                        </a>
                    </li>
                    <li>
                        <a href="pesanan.php" class="nav-item-link <?= ($current_page == 'pesanan.php') ? 'active' : '' ?>">
                            <i class="fas fa-tshirt"></i>
                            <span>Progress Pesanan</span>
                        </a>
                    </li>
                    <li>
                        <a href="pelanggan.php" class="nav-item-link <?= ($current_page == 'pelanggan.php') ? 'active' : '' ?>">
                            <i class="fas fa-users"></i>
                            <span>Manajemen Pelanggan</span>
                        </a>
                    </li>
                    <li>
                        <a href="stok.php" class="nav-item-link <?= ($current_page == 'stok.php') ? 'active' : '' ?>">
                            <i class="fas fa-boxes-stacked"></i>
                            <span>Stok Bahan Baku</span>
                        </a>
                    </li>
                    <li>
                        <a href="../logout.php" class="nav-item-link text-danger-custom">
                            <i class="fas fa-right-from-bracket"></i>
                            <span>Keluar</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <!-- KONTEN UTAMA -->
        <div class="main-wrapper">
            <div class="main-content">
                
                <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                    <div>
                        <h3 class="fw-bold text-dark mb-1">Informasi & Pemakaian Stok Bahan</h3>
                        <p class="text-muted small mb-0">Pantau sisa persediaan & catat pemakaian bahan harian laundry</p>
                    </div>
                    <!-- Tombol Catat Pemakaian -->
                    <button class="btn btn-primary fw-semibold btn-sm px-3 text-nowrap" data-bs-toggle="modal" data-bs-target="#modalPakaiStok">
                        <i class="fas fa-minus-circle me-1"></i> Catat Pemakaian
                    </button>
                </div>

                <!-- Alert Notifikasi -->
                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                        <i class="fas fa-info-circle me-1"></i> <?= $message ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <!-- Info Box Karyawan -->
                <div class="alert alert-info border-0 shadow-sm mb-4 py-3" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-circle-info fs-5"></i>
                        <small class="mb-0">Karyawan dapat mencatat <strong>pemakaian bahan harian</strong>. Penambahan stok baru (restock) hanya dilakukan oleh Admin.</small>
                    </div>
                </div>

                <!-- Tabel Stok Responsif -->
                <div class="card card-custom p-3 p-md-4">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Bahan</th>
                                    <th>Kategori</th>
                                    <th>Stok Awal</th>
                                    <th>Stok Akhir</th>
                                    <th>Satuan</th>
                                    <th>Status</th>
                                    <th class="text-center">Aksi Cepat</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stok_list)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-4">Belum ada data stok bahan baku.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($stok_list as $index => $row): ?>
                                    <?php
                                        $row_id     = $row['id'];
                                        $nama_item  = $row['nama_bahan'] ?? '';
                                        $stok_akhir = $row['jumlah'] ?? 0;

                                        if (isset($row['stok_awal']) && $row['stok_awal'] !== null && $row['stok_awal'] !== '') {
                                            $stok_awal = $row['stok_awal'];
                                        } elseif (isset($_SESSION['stok_awal_custom'][$row_id])) {
                                            $stok_awal = $_SESSION['stok_awal_custom'][$row_id];
                                        } elseif (isset($referensi_stok_awal[$nama_item])) {
                                            $stok_awal = max($referensi_stok_awal[$nama_item], (float)$stok_akhir);
                                        } else {
                                            $stok_awal = $stok_akhir;
                                        }
                                    ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td><strong><?= htmlspecialchars($nama_item) ?></strong></td>
                                        <td><span class="badge bg-secondary"><?= htmlspecialchars($row['kategori'] ?? '-') ?></span></td>
                                        <td><?= $stok_awal ?></td>
                                        <td class="fw-bold fs-6 text-primary"><?= $stok_akhir ?></td>
                                        <td><?= htmlspecialchars($row['satuan'] ?? '') ?></td>
                                        <td>
                                            <?php 
                                                $jumlah_stok = $stok_akhir;
                                                if ($jumlah_stok <= 0): 
                                            ?>
                                                <span class="badge bg-danger">Habis</span>
                                            <?php elseif ($jumlah_stok < 5): ?>
                                                <span class="badge bg-warning text-dark">Hampir Habis</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Aman</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <button class="btn btn-sm btn-outline-primary py-1 px-2 text-nowrap" 
                                                    onclick="selectBahanForPakai(<?= $row['id'] ?>)" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#modalPakaiStok">
                                                <i class="fas fa-hand-holding-droplet me-1"></i> Pakai
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- MODAL POPUP: CATAT PEMAKAIAN STOK -->
    <div class="modal fade" id="modalPakaiStok" tabindex="-1" aria-labelledby="modalPakaiStokLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="" method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold text-dark" id="modalPakaiStokLabel">🧴 Catat Pemakaian Bahan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih Bahan Baku</label>
                            <select name="id_bahan" id="select_id_bahan" class="form-select" required>
                                <option value="">-- Pilih Bahan --</option>
                                <?php foreach ($stok_list as $stok): ?>
                                    <option value="<?= $stok['id'] ?>">
                                        <?= htmlspecialchars($stok['nama_bahan']) ?> (Sisa: <?= $stok['jumlah'] ?> <?= htmlspecialchars($stok['satuan']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Jumlah Digunakan</label>
                            <input type="number" step="0.01" name="jumlah_pakai" class="form-control" placeholder="Contoh: 2" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Keterangan / Keperluan (Opsional)</label>
                            <input type="text" name="keterangan" class="form-control" placeholder="Misal: Mencuci 25 kg Pakaian">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="pakai_stok" class="btn btn-primary px-4">Simpan Pemakaian</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- JavaScript Autofill Modal -->
    <script>
        function selectBahanForPakai(idBahan) {
            document.getElementById('select_id_bahan').value = idBahan;
        }
    </script>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>