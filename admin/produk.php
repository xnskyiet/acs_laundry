<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$pesan_sukses = "";
$pesan_error = "";

// Auto-Fix Database: Pastikan kolom foto ada di tabel produk
try {
    $cols_produk = $pdo->query("SHOW COLUMNS FROM produk")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('foto', $cols_produk)) {
        $pdo->exec("ALTER TABLE produk ADD COLUMN foto VARCHAR(255) NULL");
    }
} catch (\PDOException $e) {
    // Abaikan jika tabel belum siap
}

// Tambah Produk
if (isset($_POST['tambah_produk'])) {
    $nama_produk = trim($_POST['nama_produk']);
    $kategori = trim($_POST['kategori']);
    $harga = trim($_POST['harga']);
    $deskripsi = trim($_POST['deskripsi']);
    $foto_nama = '';

    // Proses Upload Foto
    if (isset($_FILES['foto_produk']) && $_FILES['foto_produk']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['foto_produk']['tmp_name'];
        $ext = strtolower(pathinfo($_FILES['foto_produk']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $foto_nama = 'produk_' . time() . '_' . rand(100, 999) . '.' . $ext;
            if (!is_dir('../uploads/')) {
                mkdir('../uploads/', 0777, true);
            }
            move_uploaded_file($file_tmp, '../uploads/' . $foto_nama);
        }
    }

    if (!empty($nama_produk) && !empty($harga)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO produk (nama_produk, kategori, harga, deskripsi, foto) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$nama_produk, $kategori, $harga, $deskripsi, $foto_nama]);
            $pesan_sukses = "Produk/Layanan berhasil ditambahkan!";
        } catch (\PDOException $e) {
            $pesan_error = "Gagal menambah produk: " . $e->getMessage();
        }
    } else {
        $pesan_error = "Nama produk dan harga wajib diisi!";
    }
}

// Update Produk
if (isset($_POST['update_produk'])) {
    $id = $_POST['id'];
    $nama_produk = trim($_POST['nama_produk']);
    $kategori = trim($_POST['kategori']);
    $harga = trim($_POST['harga']);
    $deskripsi = trim($_POST['deskripsi']);

    if (!empty($nama_produk) && !empty($harga)) {
        try {
            // Ambil foto lama
            $stmt_old = $pdo->prepare("SELECT foto FROM produk WHERE id = ?");
            $stmt_old->execute([$id]);
            $old_data = $stmt_old->fetch();
            $foto_nama = $old_data['foto'] ?? '';

            // Cek apakah ada upload foto baru
            if (isset($_FILES['foto_produk']) && $_FILES['foto_produk']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['foto_produk']['tmp_name'];
                $ext = strtolower(pathinfo($_FILES['foto_produk']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                    $foto_baru = 'produk_' . time() . '_' . rand(100, 999) . '.' . $ext;
                    if (!is_dir('../uploads/')) {
                        mkdir('../uploads/', 0777, true);
                    }
                    if (move_uploaded_file($file_tmp, '../uploads/' . $foto_baru)) {
                        // Hapus foto lama jika ada
                        if (!empty($old_data['foto']) && file_exists('../uploads/' . $old_data['foto'])) {
                            unlink('../uploads/' . $old_data['foto']);
                        }
                        $foto_nama = $foto_baru;
                    }
                }
            }

            $stmt = $pdo->prepare("UPDATE produk SET nama_produk = ?, kategori = ?, harga = ?, deskripsi = ?, foto = ? WHERE id = ?");
            $stmt->execute([$nama_produk, $kategori, $harga, $deskripsi, $foto_nama, $id]);
            $pesan_sukses = "Produk/Layanan berhasil diperbarui!";
        } catch (\PDOException $e) {
            $pesan_error = "Gagal memperbarui produk: " . $e->getMessage();
        }
    } else {
        $pesan_error = "Nama produk dan harga wajib diisi!";
    }
}

// Hapus Produk
if (isset($_GET['hapus'])) {
    $id_hapus = $_GET['hapus'];
    try {
        $stmt_foto = $pdo->prepare("SELECT foto FROM produk WHERE id = ?");
        $stmt_foto->execute([$id_hapus]);
        $prod = $stmt_foto->fetch();
        if ($prod && !empty($prod['foto']) && file_exists('../uploads/' . $prod['foto'])) {
            unlink('../uploads/' . $prod['foto']);
        }

        $stmt = $pdo->prepare("DELETE FROM produk WHERE id = ?");
        $stmt->execute([$id_hapus]);
        header("Location: produk.php");
        exit();
    } catch (\PDOException $e) {
        $pesan_error = "Gagal menghapus produk: " . $e->getMessage();
    }
}

// Ambil data untuk mode Edit jika parameter ?edit=ID ada
$edit_data = null;
if (isset($_GET['edit'])) {
    $id_edit = $_GET['edit'];
    $stmt_edit = $pdo->prepare("SELECT * FROM produk WHERE id = ?");
    $stmt_edit->execute([$id_edit]);
    $edit_data = $stmt_edit->fetch();
}

$list_produk = $pdo->query("SELECT * FROM produk ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk & Layanan - ACS Laundry</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-body: #f1f5f9;
            --bg-card: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --border-color: #cbd5e1;
            --primary: #0ea5e9;
            --table-head-bg: #e0f2fe;
            --table-head-text: #0369a1;
            --table-stripe: #f8fafc;
            --table-hover: #f0f9ff;
            --success: #10b981;
            --success-dark: #059669;
            --warning: #f59e0b;
            --warning-dark: #d97706;
            --danger: #ef4444;
            --shadow-sm: 0 1px 3px rgba(15, 23, 42, 0.06);
            --shadow-md: 0 10px 25px -5px rgba(15, 23, 42, 0.06), 0 4px 10px -6px rgba(15, 23, 42, 0.04);
            --radius: 12px;
        }

        * {
            box-sizing: border-box;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        html {
            min-height: 100%;
            overflow-x: clip;
            overflow-y: auto;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-main);
            min-height: 100vh;
            margin: 0;
            overflow-x: clip;
            overflow-y: auto;
        }

        /* Layout Desktop & Mobile seperti index.php */
        .app-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        .desktop-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            z-index: 1020;
        }

        .main-wrapper {
            flex: 1;
            min-width: 0;
            margin-left: 260px;
            display: flex;
            flex-direction: column;
        }

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 32px;
            min-height: 100vh;
            overflow: visible;
            max-width: 1440px;
            width: 100%;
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

        .page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 24px;
        }

        .page-title h1 {
            font-size: clamp(1.35rem, 2.2vw, 1.7rem);
            font-weight: 700;
            color: var(--text-main);
            letter-spacing: -0.02em;
            margin: 0;
        }

        .page-title p {
            color: var(--text-muted);
            font-size: 0.9rem;
            margin: 4px 0 0;
        }

        .badge-count {
            background: #e0f2fe;
            color: #0369a1;
            font-weight: 600;
            font-size: 0.85rem;
            padding: 8px 14px;
            border-radius: 999px;
            border: 1px solid #bae6fd;
            white-space: nowrap;
        }

        .card {
            background: var(--bg-card);
            border-radius: var(--radius);
            padding: 24px 28px;
            box-shadow: var(--shadow-md);
            border: 1px solid #e2e8f0;
            margin-bottom: 28px;
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 16px;
            margin-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
            background: transparent;
        }

        .card-header h3 {
            font-size: 1.08rem;
            font-weight: 700;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 8px;
            margin: 0;
            word-break: break-word;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
        }

        .form-group.span-3 {
            grid-column: span 3;
        }

        .form-group label {
            font-size: 0.83rem;
            font-weight: 600;
            color: #334155;
            margin: 0;
        }

        .form-group label span.hint {
            font-weight: 400;
            color: var(--text-muted);
            font-size: 0.78rem;
        }

        .form-control {
            width: 100%;
            min-width: 0;
            padding: 11px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.92rem;
            color: var(--text-main);
            background-color: #f8fafc;
            transition: all 0.2s ease;
        }

        .form-control:focus {
            outline: none;
            background-color: #ffffff;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.15);
        }

        input[type="file"].form-control {
            padding: 8px 10px;
            font-size: 0.84rem;
            cursor: pointer;
        }

        .form-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            padding-top: 4px;
        }

        .btn {
            padding: 8px 14px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.85rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.18s ease;
            box-shadow: var(--shadow-sm);
            white-space: nowrap;
        }

        .btn:hover {
            transform: translateY(-1px);
            filter: brightness(0.97);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--success), var(--success-dark));
            color: #ffffff;
            padding: 11px 22px;
            font-size: 0.92rem;
        }

        .btn-update {
            background: linear-gradient(135deg, var(--warning), var(--warning-dark));
            color: #ffffff;
            padding: 11px 22px;
            font-size: 0.92rem;
        }

        .btn-warning {
            background: #fef3c7;
            color: #b45309;
            border: 1px solid #fde68a;
            box-shadow: none;
        }

        .btn-warning:hover {
            background: var(--warning);
            color: #ffffff;
            border-color: var(--warning);
        }

        .btn-danger {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            box-shadow: none;
        }

        .btn-danger:hover {
            background: var(--danger);
            color: #ffffff;
            border-color: var(--danger);
        }

        .btn-secondary {
            background: #e2e8f0;
            color: #334155;
            padding: 11px 20px;
            font-size: 0.92rem;
            box-shadow: none;
        }

        .btn-secondary:hover {
            background: #cbd5e1;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            overflow-y: visible;
            border-radius: 10px;
            border: 1px solid #bae6fd;
            -webkit-overflow-scrolling: touch;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            margin: 0;
        }

        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.9rem;
            vertical-align: middle;
        }

        th {
            background: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 100%);
            color: var(--table-head-text);
            font-weight: 700;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            white-space: nowrap;
            border-bottom: 2px solid #7dd3fc;
        }

        tbody tr {
            background-color: #ffffff;
            transition: background-color 0.16s ease, box-shadow 0.16s ease;
        }

        tbody tr:nth-child(even) {
            background-color: var(--table-stripe);
        }

        tbody tr:hover {
            background-color: var(--table-hover);
            box-shadow: inset 3px 0 0 var(--primary);
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .thumb-img {
            width: 52px;
            height: 52px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #e0f2fe;
            box-shadow: var(--shadow-sm);
            transition: transform 0.2s ease;
        }

        .thumb-img:hover {
            transform: scale(1.08);
        }

        .no-thumb {
            width: 52px;
            height: 52px;
            border-radius: 8px;
            background: #f1f5f9;
            border: 1px dashed #cbd5e1;
            color: #94a3b8;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .product-name {
            font-weight: 700;
            color: var(--text-main);
            font-size: 0.94rem;
        }

        .category-badge {
            display: inline-block;
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .price-tag {
            font-weight: 700;
            color: #047857;
            background: #d1fae5;
            border: 1px solid #6ee7b7;
            padding: 5px 11px;
            border-radius: 6px;
            display: inline-block;
            font-size: 0.86rem;
            white-space: nowrap;
        }

        .desc-text {
            color: var(--text-muted);
            font-size: 0.86rem;
            max-width: 280px;
            line-height: 1.45;
            word-break: break-word;
        }

        .action-btns {
            display: flex;
            gap: 8px;
            justify-content: center;
            align-items: center;
        }

        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 22px;
            font-size: 0.92rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid transparent;
        }

        .alert-success {
            background: #ecfdf5;
            color: #065f46;
            border-color: #a7f3d0;
        }

        .alert-error {
            background: #fef2f2;
            color: #991b1b;
            border-color: #fecaca;
        }

        .empty-state {
            text-align: center;
            color: var(--text-muted);
            padding: 36px 20px !important;
            font-size: 0.94rem;
        }

        /* Tablet */
        @media (max-width: 1100px) {
            .main-content {
                padding: 24px 20px;
            }
            .form-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .form-group.span-3 {
                grid-column: span 2;
            }
        }

        /* Mobile & Tablet <= 991.98px (sama seperti index.php) */
        @media (max-width: 991.98px) {
            .mobile-navbar {
                display: flex;
            }
            .desktop-sidebar {
                display: none !important;
            }
            .main-wrapper {
                margin-left: 0;
            }
            .main-content {
                width: 100%;
                min-height: auto;
                padding: 18px 14px 48px;
            }
        }

        /* HP / Mobile <= 768px: Ubah baris tabel menjadi kartu berwarna rapi */
        @media (max-width: 768px) {
            .main-content {
                padding: 16px 14px 48px;
            }
            .card {
                padding: 16px;
                border-radius: 10px;
                margin-bottom: 18px;
            }
            .page-header {
                align-items: flex-start;
                margin-bottom: 18px;
            }
            .form-grid {
                grid-template-columns: 1fr;
                gap: 14px;
            }
            .form-group.span-3 {
                grid-column: span 1;
            }
            .form-actions .btn {
                flex: 1;
            }
            .table-responsive {
                border: none;
                overflow-x: visible;
                border-radius: 0;
            }
            table, thead, tbody, th, td, tr {
                display: block;
                width: 100%;
            }
            thead {
                display: none;
            }
            tbody tr {
                background: #ffffff;
                border: 1px solid #bae6fd;
                border-left: 4px solid var(--primary);
                border-radius: 10px;
                padding: 14px;
                margin-bottom: 14px;
                box-shadow: var(--shadow-sm);
            }
            tbody tr:nth-child(even) {
                background: #f0f9ff;
            }
            tbody tr:last-child {
                margin-bottom: 0;
            }
            tbody tr:hover {
                background: #e0f2fe;
                box-shadow: var(--shadow-sm);
            }
            td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 12px;
                padding: 9px 0;
                border-bottom: 1px dashed #cbd5e1;
                text-align: right !important;
            }
            td:last-child {
                border-bottom: none;
                padding-top: 12px;
                padding-bottom: 2px;
            }
            td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.78rem;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #0369a1;
                text-align: left;
                flex-shrink: 0;
            }
            td.empty-state {
                display: block;
                text-align: center !important;
                border: 1px solid #bae6fd;
                border-radius: 10px;
                background: #f0f9ff;
            }
            td.empty-state::before {
                display: none;
            }
            .desc-text {
                max-width: 100%;
                text-align: right;
            }
            .action-btns {
                width: 100%;
                justify-content: flex-end;
            }
            .action-btns .btn {
                flex: 1;
            }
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
                <div class="page-header">
                    <div class="page-title">
                        <h1>Manajemen Produk & Layanan</h1>
                        <p>Kelola katalog cuci, setrika, paket layanan, dan harga ACS Laundry</p>
                    </div>
                    <span class="badge-count">Total: <?= count($list_produk); ?> Layanan</span>
                </div>

                <?php if (!empty($pesan_sukses)): ?>
                    <div class="alert alert-success">✅ <?= $pesan_sukses; ?></div>
                <?php endif; ?>

                <?php if (!empty($pesan_error)): ?>
                    <div class="alert alert-error">⚠️ <?= $pesan_error; ?></div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header">
                        <h3>
                            <?= $edit_data ? 'Edit Layanan: ' . htmlspecialchars($edit_data['nama_produk']) : 'Input Layanan'; ?>
                        </h3>
                    </div>
                    <form method="POST" enctype="multipart/form-data">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id" value="<?= $edit_data['id']; ?>">
                        <?php endif; ?>
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nama Produk / Layanan</label>
                                <input type="text" name="nama_produk" class="form-control" placeholder="Contoh: Cuci Komplit Kiloan" value="<?= $edit_data ? htmlspecialchars($edit_data['nama_produk']) : ''; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Kategori</label>
                                <input type="text" name="kategori" class="form-control" placeholder="Contoh: Reguler / Express" value="<?= $edit_data ? htmlspecialchars($edit_data['kategori']) : 'Reguler'; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Harga (Rp)</label>
                                <input type="number" name="harga" class="form-control" placeholder="Contoh: 7000" value="<?= $edit_data ? htmlspecialchars($edit_data['harga']) : ''; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>
                                    Foto Produk / Layanan
                                    <?php if ($edit_data && !empty($edit_data['foto'])): ?>
                                        <span class="hint">(Kosongkan jika tidak diubah)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="file" name="foto_produk" class="form-control" accept="image/*">
                            </div>
                            <div class="form-group span-3">
                                <label>Deskripsi</label>
                                <input type="text" name="deskripsi" class="form-control" placeholder="Tuliskan detail estimasi waktu atau keunggulan layanan..." value="<?= $edit_data ? htmlspecialchars($edit_data['deskripsi']) : ''; ?>">
                            </div>
                        </div>
                        <div class="form-actions">
                            <?php if ($edit_data): ?>
                                <button type="submit" name="update_produk" class="btn btn-update">💾 Simpan Perubahan</button>
                                <a href="produk.php" class="btn btn-secondary">Batal</a>
                            <?php else: ?>
                                <button type="submit" name="tambah_produk" class="btn btn-primary">+ Simpan Produk</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3>Daftar Produk & Layanan</h3>
                    </div>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width: 56px; text-align: center;">No</th>
                                    <th style="width: 82px;">Foto</th>
                                    <th>Nama Layanan</th>
                                    <th>Kategori</th>
                                    <th>Harga</th>
                                    <th>Deskripsi</th>
                                    <th style="width: 155px; text-align: center;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($list_produk)): ?>
                                    <tr><td colspan="7" class="empty-state">Belum ada produk atau layanan yang ditambahkan.</td></tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($list_produk as $p): ?>
                                        <tr>
                                            <td data-label="No" style="text-align: center; color: #0369a1; font-weight: 700;"><?= $no++; ?></td>
                                            <td data-label="Foto">
                                                <?php if (!empty($p['foto'])): ?>
                                                    <a href="../uploads/<?= htmlspecialchars($p['foto']); ?>" target="_blank" title="Lihat ukuran penuh">
                                                        <img src="../uploads/<?= htmlspecialchars($p['foto']); ?>" class="thumb-img" alt="<?= htmlspecialchars($p['nama_produk']); ?>">
                                                    </a>
                                                <?php else: ?>
                                                    <span class="no-thumb">N/A</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Nama Layanan"><span class="product-name"><?= htmlspecialchars($p['nama_produk']); ?></span></td>
                                            <td data-label="Kategori"><span class="category-badge"><?= htmlspecialchars($p['kategori']); ?></span></td>
                                            <td data-label="Harga"><span class="price-tag">Rp <?= number_format($p['harga'], 0, ',', '.'); ?></span></td>
                                            <td data-label="Deskripsi"><div class="desc-text"><?= htmlspecialchars($p['deskripsi'] ?? '-'); ?></div></td>
                                            <td data-label="Aksi" style="text-align: center;">
                                                <div class="action-btns">
                                                    <a href="produk.php?edit=<?= $p['id']; ?>" class="btn btn-warning">Edit</a>
                                                    <a href="produk.php?hapus=<?= $p['id']; ?>" class="btn btn-danger" onclick="return confirm('Hapus produk ini?');">Hapus</a>
                                                </div>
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

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>