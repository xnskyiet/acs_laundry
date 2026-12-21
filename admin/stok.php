<?php
// admin/stok.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../assets/config/database.php';

// Cek apakah tabel stok_bahan_baku punya kolom stok_awal
$has_kolom_stok_awal = false;
try {
    $cek_col = $pdo->query("SHOW COLUMNS FROM stok_bahan_baku LIKE 'stok_awal'");
    $has_kolom_stok_awal = (bool) $cek_col->fetch();
} catch (Exception $e) {
    $has_kolom_stok_awal = false;
}

if (!isset($_SESSION['stok_awal_custom']) || !is_array($_SESSION['stok_awal_custom'])) {
    $_SESSION['stok_awal_custom'] = [];
}

// Proses Tambah Stok
if (isset($_POST['tambah_stok'])) {
    $nama_bahan = $_POST['nama_bahan'];
    $kategori   = $_POST['kategori'];
    $jumlah     = $_POST['jumlah'];
    $satuan     = $_POST['satuan'];

    if ($has_kolom_stok_awal) {
        $stmt = $pdo->prepare("INSERT INTO stok_bahan_baku (nama_bahan, kategori, stok_awal, jumlah, satuan) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$nama_bahan, $kategori, $jumlah, $jumlah, $satuan]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO stok_bahan_baku (nama_bahan, kategori, jumlah, satuan) VALUES (?, ?, ?, ?)");
        $stmt->execute([$nama_bahan, $kategori, $jumlah, $satuan]);
        $last_id = $pdo->lastInsertId();
        $_SESSION['stok_awal_custom'][$last_id] = (float) $jumlah;
    }

    header("Location: stok.php?status=success");
    exit();
}

// Proses Edit Stok
if (isset($_POST['edit_stok'])) {
    $id           = $_POST['id'];
    $nama_bahan   = $_POST['nama_bahan'];
    $kategori     = $_POST['kategori'];
    $stok_awal_in = isset($_POST['stok_awal']) && $_POST['stok_awal'] !== '' ? (float) $_POST['stok_awal'] : null;
    $jumlah_in    = (float) $_POST['jumlah'];
    $satuan       = $_POST['satuan'];

    if ($has_kolom_stok_awal) {
        $stmt = $pdo->prepare("UPDATE stok_bahan_baku SET nama_bahan = ?, kategori = ?, stok_awal = ?, jumlah = ?, satuan = ? WHERE id = ?");
        $stmt->execute([$nama_bahan, $kategori, $stok_awal_in, $jumlah_in, $satuan, $id]);
    } else {
        $stmt = $pdo->prepare("UPDATE stok_bahan_baku SET nama_bahan = ?, kategori = ?, jumlah = ?, satuan = ? WHERE id = ?");
        $stmt->execute([$nama_bahan, $kategori, $jumlah_in, $satuan, $id]);
        if ($stok_awal_in !== null) {
            $_SESSION['stok_awal_custom'][$id] = $stok_awal_in;
        }
    }

    header("Location: stok.php?status=updated");
    exit();
}

// Proses Hapus Stok
if (isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    $stmt = $pdo->prepare("DELETE FROM stok_bahan_baku WHERE id = ?");
    $stmt->execute([$id]);
    unset($_SESSION['stok_awal_custom'][$id]);
    header("Location: stok.php?status=deleted");
    exit();
}

// Fetch Data Stok
$stmt = $pdo->query("SELECT * FROM stok_bahan_baku ORDER BY id DESC");
$stok_list = $stmt->fetchAll();

// Referensi stok awal bawaan
$referensi_stok_awal = [
    'Tag Label Anti Air'        => 100,
    'Plastik Packing 35x50'     => 100,
    'Softener Soft & Fresh'     => 10,
    'Parfum pakaian'            => 10,
    'Deterjen Liquid Lavender'  => 20,
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen inventory - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background-color: #f1f5f9;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #0f172a;
        }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .main-wrapper { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .main-content { flex: 1; min-width: 0; padding: 24px; width: 100%; }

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
            min-height: 100% !important;
        }
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-content { padding: 15px; }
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
                <h2 class="mb-4">Manajemen Inventory</h2>

                <!-- Notifikasi Status -->
                <?php if (isset($_GET['status'])): ?>
                    <?php if ($_GET['status'] == 'success'): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">Data stok berhasil ditambahkan!<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
                    <?php elseif ($_GET['status'] == 'updated'): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">Data stok berhasil diperbarui!<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
                    <?php elseif ($_GET['status'] == 'deleted'): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">Data stok berhasil dihapus!<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Form Input -->
                <div class="card mb-4 shadow-sm">
                    <div class="card-header bg-primary text-white">Tambah Bahan Baku Baru</div>
                    <div class="card-body">
                        <form method="POST" class="row g-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label">Nama Bahan</label>
                                <input type="text" name="nama_bahan" class="form-control" placeholder="Contoh: Detergen Cair" required>
                            </div>
                            <div class="col-12 col-md-3">
                                <label class="form-label">Kategori</label>
                                <input type="text" name="kategori" class="form-control" placeholder="Ketik kategori bebas (cth: Kemasan / Deterjen)" required>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label">Jumlah</label>
                                <input type="number" step="0.1" name="jumlah" class="form-control" required>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label">Satuan</label>
                                <input type="text" name="satuan" class="form-control" placeholder="Liter/Kg/Pcs" required>
                            </div>
                            <div class="col-12 col-md-1 align-self-end">
                                <button type="submit" name="tambah_stok" class="btn btn-success w-100">Simpan</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Stok -->
                <div class="card shadow-sm">
                    <div class="card-body">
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
                                        <th class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($stok_list)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted">Belum ada data stok bahan baku.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($stok_list as $index => $row): ?>
                                        <?php
                                            $row_id     = $row['id'];
                                            $nama_item  = $row['nama_bahan'] ?? '';
                                            $stok_akhir = $row['jumlah'] ?? 0;

                                            if (isset($row['stok_awal'])) {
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
                                            <td><strong><?= $stok_akhir ?></strong></td>
                                            <td><?= htmlspecialchars($row['satuan'] ?? '') ?></td>
                                            <td>
                                                <?php $jml = $stok_akhir; ?>
                                                <?php if ($jml <= 0): ?>
                                                    <span class="badge bg-danger">Habis</span>
                                                <?php elseif ($jml < 5): ?>
                                                    <span class="badge bg-warning text-dark">Hampir Habis</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Aman</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= $row['id'] ?>">
                                                    Edit
                                                </button>
                                                <a href="stok.php?hapus=<?= $row['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Yakin ingin menghapus bahan ini?')">Hapus</a>
                                            </td>
                                        </tr>

                                        <!-- Modal Edit untuk setiap baris data -->
                                        <div class="modal fade" id="editModal<?= $row['id'] ?>" tabindex="-1" aria-labelledby="editModalLabel<?= $row['id'] ?>" aria-hidden="true">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <form method="POST">
                                                        <div class="modal-header bg-warning">
                                                            <h5 class="modal-title" id="editModalLabel<?= $row['id'] ?>">Edit Bahan Baku</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body text-start">
                                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                                            <div class="mb-3">
                                                                <label class="form-label">Nama Bahan</label>
                                                                <input type="text" name="nama_bahan" class="form-control" value="<?= htmlspecialchars($row['nama_bahan']) ?>" required>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Kategori</label>
                                                                <input type="text" name="kategori" class="form-control" value="<?= htmlspecialchars($row['kategori']) ?>" placeholder="Ketik kategori bebas" required>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-6 mb-3">
                                                                    <label class="form-label">Stok Awal</label>
                                                                    <input type="number" step="0.1" name="stok_awal" class="form-control" value="<?= $stok_awal ?>" required>
                                                                </div>
                                                                <div class="col-md-6 mb-3">
                                                                    <label class="form-label">Stok Akhir</label>
                                                                    <input type="number" step="0.1" name="jumlah" class="form-control" value="<?= $row['jumlah'] ?>" required>
                                                                </div>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Satuan</label>
                                                                <input type="text" name="satuan" class="form-control" value="<?= htmlspecialchars($row['satuan']) ?>" required>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" name="edit_stok" class="btn btn-primary">Simpan Perubahan</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>