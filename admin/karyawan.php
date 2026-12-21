<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

$pesan = '';

// Deteksi nama kolom ID utama di tabel karyawan
try {
    $cols_k = $pdo->query("SHOW COLUMNS FROM karyawan")->fetchAll(PDO::FETCH_COLUMN);
    $col_k_id = in_array('id_karyawan', $cols_k) ? 'id_karyawan' : (in_array('id', $cols_k) ? 'id' : $cols_k[0]);
} catch (PDOException $e) {
    $col_k_id = 'id_karyawan';
}

// Auto-Fix Database: Pastikan kolom foto & data diri lengkap tersedia di tabel karyawan
try {
    $cols_k_now = $pdo->query("SHOW COLUMNS FROM karyawan")->fetchAll(PDO::FETCH_COLUMN);
    $extra_cols = [
        'foto_karyawan' => "VARCHAR(255) NULL",
        'foto_ktp'      => "VARCHAR(255) NULL",
        'no_ktp'        => "VARCHAR(30) NULL",
        'jenis_kelamin' => "VARCHAR(20) NULL",
        'tanggal_masuk' => "DATE NULL",
        'alamat'        => "TEXT NULL",
        'catatan'       => "TEXT NULL"
    ];
    foreach ($extra_cols as $col_name => $col_def) {
        if (!in_array($col_name, $cols_k_now)) {
            $pdo->exec("ALTER TABLE karyawan ADD COLUMN {$col_name} {$col_def}");
        }
    }
} catch (PDOException $e) {
    // Abaikan jika tabel belum siap
}

// Helper upload file foto karyawan / KTP
function uploadFotoKaryawan($field_name, $prefix) {
    if (isset($_FILES[$field_name]) && $_FILES[$field_name]['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES[$field_name]['tmp_name'];
        $ext = strtolower(pathinfo($_FILES[$field_name]['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $nama_file = $prefix . '_' . time() . '_' . rand(100, 999) . '.' . $ext;
            $target_dir = '../uploads/karyawan/';
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            if (move_uploaded_file($file_tmp, $target_dir . $nama_file)) {
                return $nama_file;
            }
        }
    }
    return '';
}

// 1. CREATE: Tambah Karyawan Baru
if (isset($_POST['tambah_karyawan'])) {
    $nama          = trim($_POST['nama_karyawan']);
    $posisi        = trim($_POST['posisi']);
    $shift         = trim($_POST['shift_custom']);
    $gaji          = floatval($_POST['gaji']);
    $telepon       = trim($_POST['telepon']);
    $no_ktp        = trim($_POST['no_ktp'] ?? '');
    $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
    $tanggal_masuk = !empty($_POST['tanggal_masuk']) ? trim($_POST['tanggal_masuk']) : date('Y-m-d');
    $alamat        = trim($_POST['alamat'] ?? '');
    $catatan       = trim($_POST['catatan'] ?? '');

    $foto_karyawan = uploadFotoKaryawan('foto_karyawan', 'karyawan');
    $foto_ktp      = uploadFotoKaryawan('foto_ktp', 'ktp');

    try {
        $stmt = $pdo->prepare("INSERT INTO karyawan (nama_karyawan, posisi, shift, gaji, telepon, status, foto_karyawan, foto_ktp, no_ktp, jenis_kelamin, tanggal_masuk, alamat, catatan) VALUES (:nama, :posisi, :shift, :gaji, :telepon, 'Aktif', :foto_karyawan, :foto_ktp, :no_ktp, :jenis_kelamin, :tanggal_masuk, :alamat, :catatan)");
        $stmt->execute([
            'nama'          => $nama,
            'posisi'        => $posisi,
            'shift'         => $shift,
            'gaji'          => $gaji,
            'telepon'       => $telepon,
            'foto_karyawan' => $foto_karyawan,
            'foto_ktp'      => $foto_ktp,
            'no_ktp'        => $no_ktp,
            'jenis_kelamin' => $jenis_kelamin,
            'tanggal_masuk' => $tanggal_masuk,
            'alamat'        => $alamat,
            'catatan'       => $catatan
        ]);
        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2'><small><i class='fas fa-check-circle me-1'></i> Karyawan & Jam Shift berhasil ditambahkan!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// 2. UPDATE: Edit Karyawan, Gaji & Jam Shift
if (isset($_POST['edit_karyawan'])) {
    $id_k          = intval($_POST['id_karyawan']);
    $nama          = trim($_POST['nama_karyawan']);
    $posisi        = trim($_POST['posisi']);
    $shift         = trim($_POST['shift_custom']);
    $gaji          = floatval($_POST['gaji']);
    $telepon       = trim($_POST['telepon']);
    $status        = $_POST['status'];
    $no_ktp        = trim($_POST['no_ktp'] ?? '');
    $jenis_kelamin = trim($_POST['jenis_kelamin'] ?? '');
    $tanggal_masuk = !empty($_POST['tanggal_masuk']) ? trim($_POST['tanggal_masuk']) : null;
    $alamat        = trim($_POST['alamat'] ?? '');
    $catatan       = trim($_POST['catatan'] ?? '');

    try {
        $stmt_old = $pdo->prepare("SELECT foto_karyawan, foto_ktp FROM karyawan WHERE {$col_k_id} = :id");
        $stmt_old->execute(['id' => $id_k]);
        $old_row = $stmt_old->fetch();

        $foto_karyawan = $old_row['foto_karyawan'] ?? '';
        $foto_ktp      = $old_row['foto_ktp'] ?? '';

        $upload_foto_baru = uploadFotoKaryawan('foto_karyawan', 'karyawan');
        if (!empty($upload_foto_baru)) {
            if (!empty($foto_karyawan) && file_exists('../uploads/karyawan/' . $foto_karyawan)) {
                unlink('../uploads/karyawan/' . $foto_karyawan);
            }
            $foto_karyawan = $upload_foto_baru;
        }

        $upload_ktp_baru = uploadFotoKaryawan('foto_ktp', 'ktp');
        if (!empty($upload_ktp_baru)) {
            if (!empty($foto_ktp) && file_exists('../uploads/karyawan/' . $foto_ktp)) {
                unlink('../uploads/karyawan/' . $foto_ktp);
            }
            $foto_ktp = $upload_ktp_baru;
        }

        $stmt = $pdo->prepare("UPDATE karyawan SET nama_karyawan = :nama, posisi = :posisi, shift = :shift, gaji = :gaji, telepon = :telepon, status = :status, foto_karyawan = :foto_karyawan, foto_ktp = :foto_ktp, no_ktp = :no_ktp, jenis_kelamin = :jenis_kelamin, tanggal_masuk = :tanggal_masuk, alamat = :alamat, catatan = :catatan WHERE {$col_k_id} = :id");
        $stmt->execute([
            'nama'          => $nama,
            'posisi'        => $posisi,
            'shift'         => $shift,
            'gaji'          => $gaji,
            'telepon'       => $telepon,
            'status'        => $status,
            'foto_karyawan' => $foto_karyawan,
            'foto_ktp'      => $foto_ktp,
            'no_ktp'        => $no_ktp,
            'jenis_kelamin' => $jenis_kelamin,
            'tanggal_masuk' => $tanggal_masuk,
            'alamat'        => $alamat,
            'catatan'       => $catatan,
            'id'            => $id_k
        ]);
        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2'><small><i class='fas fa-check-circle me-1'></i> Data karyawan & Jam Shift berhasil diperbarui!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal update: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// 3. DELETE: Hapus Data Karyawan (100% Bebas Error SQL)
if (isset($_POST['hapus_karyawan'])) {
    $id_k = intval($_POST['id_karyawan']);

    try {
        // Hapus file foto karyawan & KTP jika ada
        try {
            $stmt_f = $pdo->prepare("SELECT foto_karyawan, foto_ktp FROM karyawan WHERE {$col_k_id} = :id");
            $stmt_f->execute(['id' => $id_k]);
            $f_row = $stmt_f->fetch();
            if ($f_row) {
                if (!empty($f_row['foto_karyawan']) && file_exists('../uploads/karyawan/' . $f_row['foto_karyawan'])) {
                    unlink('../uploads/karyawan/' . $f_row['foto_karyawan']);
                }
                if (!empty($f_row['foto_ktp']) && file_exists('../uploads/karyawan/' . $f_row['foto_ktp'])) {
                    unlink('../uploads/karyawan/' . $f_row['foto_ktp']);
                }
            }
        } catch (PDOException $fe) {
            // Abaikan jika kolom foto belum ada
        }

        // Coba bersihkan absensi jika ada, abaikan jika struktur absensi berbeda
        try {
            $cols_a = $pdo->query("SHOW COLUMNS FROM absensi")->fetchAll(PDO::FETCH_COLUMN);
            $col_a_fk = in_array('id_karyawan', $cols_a) ? 'id_karyawan' : (in_array('karyawan_id', $cols_a) ? 'karyawan_id' : '');
            if (!empty($col_a_fk)) {
                $pdo->prepare("DELETE FROM absensi WHERE {$col_a_fk} = :id")->execute(['id' => $id_k]);
            }
        } catch (PDOException $ex) {
            // Abaikan jika tabel absensi tidak cocok/tidak ada
        }

        // Hapus Karyawan dari tabel karyawan
        $stmt = $pdo->prepare("DELETE FROM karyawan WHERE {$col_k_id} = :id");
        $stmt->execute(['id' => $id_k]);

        $pesan = "<div class='alert alert-warning alert-dismissible fade show py-2'><small><i class='fas fa-trash-alt me-1'></i> Data karyawan berhasil dihapus!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal menghapus karyawan: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Karyawan - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-body: #f1f5f9;
            --bg-card: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --primary: #0ea5e9;
            --primary-dark: #0284c7;
            --table-head-bg: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 100%);
            --table-head-text: #0369a1;
            --table-stripe: #f8fafc;
            --table-hover: #f0f9ff;
            --radius: 14px;
            --shadow-md: 0 10px 25px -5px rgba(15, 23, 42, 0.07), 0 4px 10px -6px rgba(15, 23, 42, 0.04);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        html, body {
            min-height: 100%;
            overflow-x: hidden;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-main);
            min-height: 100vh;
            overflow-x: hidden;
        }

        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .main-wrapper { flex: 1; min-width: 0; display: flex; flex-direction: column; }

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 28px;
            overflow-y: auto;
            max-width: 1480px;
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
            min-height: 100% !important;
        }

        /* Pastikan modal terbuka penuh dan bisa di-scroll normal sampai bawah */
        .modal {
            overflow-y: auto !important;
        }

        .modal-dialog {
            margin: 1.75rem auto;
        }

        .page-banner {
            background: linear-gradient(135deg, #0369a1 0%, #0284c7 50%, #0ea5e9 100%);
            color: #ffffff;
            border-radius: var(--radius);
            padding: 22px 26px;
            margin-bottom: 22px;
            box-shadow: 0 12px 24px -8px rgba(2, 132, 199, 0.35);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
        }

        .page-banner h3 {
            margin: 0;
            font-weight: 700;
            letter-spacing: -0.02em;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-banner p {
            margin: 5px 0 0;
            font-size: 0.88rem;
            color: rgba(255, 255, 255, 0.9);
        }

        .card-custom {
            background: var(--bg-card);
            border-radius: var(--radius);
            border: 1px solid #e2e8f0;
            box-shadow: var(--shadow-md);
        }

        .toolbar-row {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            margin-bottom: 18px;
            padding-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }

        .search-box {
            position: relative;
            flex: 1 1 260px;
            max-width: 360px;
        }

        .search-box .search-icon {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #0284c7;
            pointer-events: none;
        }

        .search-input {
            width: 100%;
            padding: 9px 36px 9px 38px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.88rem;
            background: #f8fafc;
            transition: all 0.2s ease;
        }

        .search-input:focus {
            outline: none;
            background: #ffffff;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.16);
        }

        .clear-search-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: #e2e8f0;
            color: #475569;
            border: none;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            font-size: 0.75rem;
            display: none;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            border-radius: 10px;
            border: 1px solid #bae6fd;
            -webkit-overflow-scrolling: touch;
        }

        table.karyawan-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            background: #ffffff;
        }

        table.karyawan-table th,
        table.karyawan-table td {
            padding: 13px 14px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.88rem;
            vertical-align: middle;
        }

        table.karyawan-table thead th {
            background: var(--table-head-bg);
            color: var(--table-head-text);
            font-weight: 700;
            font-size: 0.76rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            white-space: nowrap;
            border-bottom: 2px solid #7dd3fc;
        }

        table.karyawan-table tbody tr {
            background: #ffffff;
            transition: background-color 0.15s ease, box-shadow 0.15s ease;
        }

        table.karyawan-table tbody tr:nth-child(even) {
            background: var(--table-stripe);
        }

        table.karyawan-table tbody tr:hover {
            background: var(--table-hover);
            box-shadow: inset 3px 0 0 var(--primary);
        }

        /* Bingkai Pas Foto Portrait (3:4 & Fokus Wajah Atas) */
        .pas-foto-img {
            width: 54px;
            height: 72px;
            object-fit: cover;
            object-position: center 18%;
            border-radius: 8px;
            border: 2px solid #0284c7;
            box-shadow: 0 3px 8px rgba(2, 132, 199, 0.2);
            background: #e0f2fe;
            transition: transform 0.2s ease;
            display: inline-block;
        }

        .pas-foto-img:hover {
            transform: scale(1.06);
        }

        .pas-foto-placeholder {
            width: 54px;
            height: 72px;
            border-radius: 8px;
            background: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 100%);
            color: #0284c7;
            border: 1.5px dashed #38bdf8;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }

        .foto-ktp-thumb {
            width: 68px;
            height: 44px;
            object-fit: cover;
            border-radius: 6px;
            border: 1.5px solid #c7d2fe;
            box-shadow: 0 2px 5px rgba(15, 23, 42, 0.07);
        }

        .ktp-placeholder {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 8px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #94a3b8;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px dashed #cbd5e1;
        }

        .shift-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
            padding: 5px 10px;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .gaji-pill {
            display: inline-block;
            background: #d1fae5;
            color: #047857;
            border: 1px solid #6ee7b7;
            padding: 5px 10px;
            border-radius: 7px;
            font-weight: 700;
            font-size: 0.84rem;
            white-space: nowrap;
        }

        .info-sub {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-top: 2px;
        }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-content {
                padding: 16px 14px;
            }
            .page-banner {
                padding: 18px;
            }
            .modal-dialog {
                margin: 0.75rem;
            }
            .table-responsive {
                border: none;
                overflow-x: visible;
            }
            table.karyawan-table,
            table.karyawan-table thead,
            table.karyawan-table tbody,
            table.karyawan-table th,
            table.karyawan-table td,
            table.karyawan-table tr {
                display: block;
                width: 100%;
            }
            table.karyawan-table thead {
                display: none;
            }
            table.karyawan-table tbody tr.karyawan-row {
                background: #ffffff;
                border: 1px solid #bae6fd;
                border-left: 4px solid var(--primary);
                border-radius: 12px;
                padding: 12px 14px;
                margin-bottom: 14px;
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
            }
            table.karyawan-table tbody tr.karyawan-row:nth-child(even) {
                background: #f0f9ff;
            }
            table.karyawan-table tbody tr.karyawan-row td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed #cbd5e1;
                text-align: right;
            }
            table.karyawan-table tbody tr.karyawan-row td:last-child {
                border-bottom: none;
            }
            table.karyawan-table tbody tr.karyawan-row td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.75rem;
                text-transform: uppercase;
                color: #0369a1;
                text-align: left;
                flex-shrink: 0;
            }
            table.karyawan-table tbody tr.empty-row td::before,
            table.karyawan-table tbody tr.no-match-row td::before {
                display: none;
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
                <div class="page-banner">
                    <div>
                        <h3><i class="fas fa-id-badge"></i> Manajemen Karyawan</h3>
                        <p>Kelola data karyawan, foto, foto KTP, shift kerja, gaji & status di ACS Laundry</p>
                    </div>
                    <button class="btn btn-light text-primary fw-bold px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambah">
                        <i class="fas fa-user-plus me-1"></i> Tambah Karyawan Baru
                    </button>
                </div>

                <?= $pesan; ?>

                <div class="card card-custom p-4">
                    <div class="toolbar-row">
                        <div>
                            <h5 class="fw-bold text-dark m-0"><i class="fas fa-users-cog text-primary me-2"></i>Data Karyawan</h5>
                            <small id="karyawanSearchInfo" class="text-muted">Memuat data karyawan...</small>
                        </div>
                        <div class="search-box">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" id="cariKaryawan" class="search-input" placeholder="Cari nama, NIK/KTP, posisi, shift..." autocomplete="off">
                            <button type="button" id="resetCariKaryawan" class="clear-search-btn" title="Hapus pencarian">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 karyawan-table" id="tabelKaryawan">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Foto</th>
                                    <th>Data Karyawan</th>
                                    <th>Foto KTP</th>
                                    <th>Posisi / Jabatan</th>
                                    <th>Jam Shift Kerja</th>
                                    <th>Gaji Pokok (Rp)</th>
                                    <th>Status</th>
                                    <th style="min-width: 185px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                try {
                                    $stmt = $pdo->query("SELECT * FROM karyawan ORDER BY {$col_k_id} DESC");
                                    $karyawans = $stmt->fetchAll();

                                    if (count($karyawans) > 0) {
                                        $no = 1;
                                        foreach ($karyawans as $k) {
                                            $id_val        = $k[$col_k_id];
                                            $shift_val     = !empty($k['shift']) ? $k['shift'] : 'Shift Pagi (08:00 - 16:00)';
                                            $foto_k_val    = $k['foto_karyawan'] ?? '';
                                            $foto_ktp_val  = $k['foto_ktp'] ?? '';
                                            $no_ktp_val    = $k['no_ktp'] ?? '';
                                            $jk_val        = $k['jenis_kelamin'] ?? '';
                                            $tgl_masuk_val = $k['tanggal_masuk'] ?? '';
                                            $alamat_val    = $k['alamat'] ?? '';
                                            $catatan_val   = $k['catatan'] ?? '';

                                            $foto_html = (!empty($foto_k_val) && file_exists('../uploads/karyawan/' . $foto_k_val))
                                                ? "<a href='../uploads/karyawan/" . htmlspecialchars($foto_k_val) . "' target='_blank' title='Lihat Foto'><img src='../uploads/karyawan/" . htmlspecialchars($foto_k_val) . "' class='pas-foto-img' alt='" . htmlspecialchars($k['nama_karyawan']) . "'></a>"
                                                : "<span class='pas-foto-placeholder'><i class='fas fa-user-circle'></i></span>";

                                            $ktp_html = (!empty($foto_ktp_val) && file_exists('../uploads/karyawan/' . $foto_ktp_val))
                                                ? "<a href='../uploads/karyawan/" . htmlspecialchars($foto_ktp_val) . "' target='_blank' title='Lihat Foto KTP'><img src='../uploads/karyawan/" . htmlspecialchars($foto_ktp_val) . "' class='foto-ktp-thumb' alt='KTP " . htmlspecialchars($k['nama_karyawan']) . "'></a>"
                                                : "<span class='ktp-placeholder'><i class='far fa-id-card'></i> -</span>";

                                            $detail_tambahan = [];
                                            if (!empty($no_ktp_val)) { $detail_tambahan[] = "NIK: " . htmlspecialchars($no_ktp_val); }
                                            if (!empty($k['telepon'])) { $detail_tambahan[] = "Telp: " . htmlspecialchars($k['telepon']); }
                                            if (!empty($jk_val)) { $detail_tambahan[] = htmlspecialchars($jk_val); }
                                            if (!empty($tgl_masuk_val)) { $detail_tambahan[] = "Masuk: " . htmlspecialchars($tgl_masuk_val); }
                                            $sub_info_html = !empty($detail_tambahan) ? "<div class='info-sub'>" . implode(" • ", $detail_tambahan) . "</div>" : "";
                                            $alamat_html   = !empty($alamat_val) ? "<div class='info-sub'><i class='fas fa-map-marker-alt text-danger me-1'></i>" . htmlspecialchars($alamat_val) . "</div>" : "";
                                            $catatan_html  = !empty($catatan_val) ? "<div class='info-sub text-primary'><i class='fas fa-sticky-note me-1'></i>" . htmlspecialchars($catatan_val) . "</div>" : "";

                                            echo "<tr class='karyawan-row'>
                                                    <td data-label='No' class='fw-semibold text-secondary'>" . $no++ . "</td>
                                                    <td data-label='Foto'>" . $foto_html . "</td>
                                                    <td data-label='Data Karyawan'>
                                                        <div class='fw-bold text-dark'>" . htmlspecialchars($k['nama_karyawan']) . "</div>
                                                        {$sub_info_html}
                                                        {$alamat_html}
                                                        {$catatan_html}
                                                    </td>
                                                    <td data-label='Foto KTP'>" . $ktp_html . "</td>
                                                    <td data-label='Posisi'><span class='badge bg-light text-dark border px-2 py-2'>" . htmlspecialchars($k['posisi']) . "</span></td>
                                                    <td data-label='Jam Shift'><span class='shift-pill'><i class='far fa-clock'></i>" . htmlspecialchars($shift_val) . "</span></td>
                                                    <td data-label='Gaji Pokok'><span class='gaji-pill'>Rp " . number_format($k['gaji'] ?? 0, 0, ',', '.') . "</span></td>
                                                    <td data-label='Status'><span class='badge bg-" . ($k['status'] == 'Aktif' ? 'success' : 'secondary') . " px-3 py-2'>" . htmlspecialchars($k['status']) . "</span></td>
                                                    <td data-label='Aksi'>
                                                        <div class='d-flex gap-1 justify-content-end justify-content-md-start'>
                                                            <button class='btn btn-warning btn-sm text-white fw-semibold' data-bs-toggle='modal' data-bs-target='#modalEdit" . $id_val . "'>
                                                                <i class='fas fa-edit'></i> Edit
                                                            </button>
                                                            <button class='btn btn-danger btn-sm fw-semibold' data-bs-toggle='modal' data-bs-target='#modalHapus" . $id_val . "'>
                                                                <i class='fas fa-trash'></i> Hapus
                                                            </button>
                                                        </div>
                                                    </td>
                                                  </tr>";

                                            echo '<div class="modal fade" id="modalEdit' . $id_val . '" tabindex="-1">
                                                    <div class="modal-dialog modal-lg">
                                                        <div class="modal-content">
                                                            <form method="POST" enctype="multipart/form-data">
                                                                <input type="hidden" name="id_karyawan" value="' . $id_val . '">
                                                                <div class="modal-header bg-light">
                                                                    <h5 class="modal-title fw-bold"><i class="fas fa-user-edit text-warning me-2"></i>Edit Data Karyawan</h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <div class="modal-body text-start">
                                                                    <div class="row g-3">
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Nama Karyawan</label>
                                                                            <input type="text" name="nama_karyawan" class="form-control" value="' . htmlspecialchars($k['nama_karyawan']) . '" required>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">No. KTP / NIK</label>
                                                                            <input type="text" name="no_ktp" class="form-control" placeholder="16 digit NIK KTP" value="' . htmlspecialchars($no_ktp_val) . '">
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Posisi / Jabatan</label>
                                                                            <input type="text" name="posisi" class="form-control" value="' . htmlspecialchars($k['posisi']) . '" required>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Atur Jam / Nama Shift Kerja</label>
                                                                            <input type="text" name="shift_custom" class="form-control" value="' . htmlspecialchars($shift_val) . '" required>
                                                                        </div>
                                                                        <div class="col-md-4">
                                                                            <label class="form-label fw-semibold">Gaji Pokok (Rp)</label>
                                                                            <input type="number" name="gaji" class="form-control" value="' . ($k['gaji'] ?? 0) . '" required>
                                                                        </div>
                                                                        <div class="col-md-4">
                                                                            <label class="form-label fw-semibold">No. Telepon</label>
                                                                            <input type="text" name="telepon" class="form-control" value="' . htmlspecialchars($k['telepon'] ?? '') . '">
                                                                        </div>
                                                                        <div class="col-md-4">
                                                                            <label class="form-label fw-semibold">Jenis Kelamin</label>
                                                                            <select name="jenis_kelamin" class="form-select">
                                                                                <option value="" ' . ($jk_val == '' ? 'selected' : '') . '>-- Pilih --</option>
                                                                                <option value="Laki-laki" ' . ($jk_val == 'Laki-laki' ? 'selected' : '') . '>Laki-laki</option>
                                                                                <option value="Perempuan" ' . ($jk_val == 'Perempuan' ? 'selected' : '') . '>Perempuan</option>
                                                                            </select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Tanggal Mulai Masuk</label>
                                                                            <input type="date" name="tanggal_masuk" class="form-control" value="' . htmlspecialchars($tgl_masuk_val) . '">
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Status Karyawan</label>
                                                                            <select name="status" class="form-select">
                                                                                <option value="Aktif" ' . ($k['status'] == 'Aktif' ? 'selected' : '') . '>Aktif</option>
                                                                                <option value="Non-Aktif" ' . ($k['status'] == 'Non-Aktif' ? 'selected' : '') . '>Non-Aktif</option>
                                                                            </select>
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Foto Karyawan <small class="text-muted">(Kosongkan jika tetap)</small></label>
                                                                            <input type="file" name="foto_karyawan" class="form-control" accept="image/*">
                                                                        </div>
                                                                        <div class="col-md-6">
                                                                            <label class="form-label fw-semibold">Foto KTP <small class="text-muted">(Kosongkan jika tetap)</small></label>
                                                                            <input type="file" name="foto_ktp" class="form-control" accept="image/*">
                                                                        </div>
                                                                        <div class="col-12">
                                                                            <label class="form-label fw-semibold">Alamat Lengkap</label>
                                                                            <textarea name="alamat" class="form-control" rows="2" placeholder="Jalan, RT/RW, Kelurahan, Kecamatan, Kota">' . htmlspecialchars($alamat_val) . '</textarea>
                                                                        </div>
                                                                        <div class="col-12">
                                                                            <label class="form-label fw-semibold">Catatan / Informasi Tambahan</label>
                                                                            <input type="text" name="catatan" class="form-control" placeholder="Contoh: Kontak darurat / keahlian / catatan kontrak" value="' . htmlspecialchars($catatan_val) . '">
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                                    <button type="submit" name="edit_karyawan" class="btn btn-primary fw-bold">Simpan Perubahan</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>';

                                            echo '<div class="modal fade" id="modalHapus' . $id_val . '" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <form method="POST">
                                                                <input type="hidden" name="id_karyawan" value="' . $id_val . '">
                                                                <div class="modal-header bg-danger text-white">
                                                                    <h5 class="modal-title fw-bold"><i class="fas fa-exclamation-triangle me-2"></i>Konfirmasi Hapus</h5>
                                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <div class="modal-body text-start">
                                                                    <p class="mb-0">Apakah Anda yakin ingin menghapus data karyawan <strong>' . htmlspecialchars($k['nama_karyawan']) . '</strong>?</p>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                                    <button type="submit" name="hapus_karyawan" class="btn btn-danger fw-bold">Ya, Hapus Data</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>';
                                        }
                                    } else {
                                        echo '<tr class="empty-row"><td colspan="9" class="text-center text-muted py-4">Belum ada data karyawan.</td></tr>';
                                    }
                                } catch (PDOException $e) {
                                    echo '<tr class="empty-row"><td colspan="9" class="text-center text-danger">Gagal memuat data karyawan: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                                }
                                ?>
                                <tr id="noMatchKaryawan" class="no-match-row" style="display: none;">
                                    <td colspan="9" class="text-center text-muted py-4">Tidak ada data karyawan yang sesuai dengan pencarian.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalTambah" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-header bg-light">
                        <h5 class="modal-title fw-bold"><i class="fas fa-user-plus text-primary me-2"></i>Tambah Karyawan Baru</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-start">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Nama Lengkap</label>
                                <input type="text" name="nama_karyawan" class="form-control" placeholder="Contoh: Budi Santoso" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">No. KTP / NIK</label>
                                <input type="text" name="no_ktp" class="form-control" placeholder="16 digit NIK KTP">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Posisi / Jabatan</label>
                                <input type="text" name="posisi" class="form-control" placeholder="Contoh: Staf Operasional" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Atur Jam / Nama Shift Kerja</label>
                                <input type="text" name="shift_custom" class="form-control" placeholder="Contoh: Shift Pagi (08:00 - 16:00)" value="Shift Pagi (08:00 - 16:00)" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Gaji Pokok (Rp)</label>
                                <input type="number" name="gaji" class="form-control" placeholder="Contoh: 2500000" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">No. Telepon</label>
                                <input type="text" name="telepon" class="form-control" placeholder="08123456789">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Jenis Kelamin</label>
                                <select name="jenis_kelamin" class="form-select">
                                    <option value="">-- Pilih --</option>
                                    <option value="Laki-laki">Laki-laki</option>
                                    <option value="Perempuan">Perempuan</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Tanggal Mulai Masuk</label>
                                <input type="date" name="tanggal_masuk" class="form-control" value="<?= date('Y-m-d'); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Foto Karyawan</label>
                                <input type="file" name="foto_karyawan" class="form-control" accept="image/*">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Upload Foto KTP</label>
                                <input type="file" name="foto_ktp" class="form-control" accept="image/*">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Alamat Lengkap</label>
                                <textarea name="alamat" class="form-control" rows="2" placeholder="Jalan, RT/RW, Kelurahan, Kecamatan, Kota"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Catatan / Informasi Tambahan</label>
                                <input type="text" name="catatan" class="form-control" placeholder="Contoh: Kontak darurat / keahlian / catatan kontrak">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="tambah_karyawan" class="btn btn-primary fw-bold">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function() {
            const inputCari = document.getElementById('cariKaryawan');
            const btnReset = document.getElementById('resetCariKaryawan');
            const rows = document.querySelectorAll('#tabelKaryawan tbody tr.karyawan-row');
            const noMatch = document.getElementById('noMatchKaryawan');
            const infoText = document.getElementById('karyawanSearchInfo');
            const totalRows = rows.length;

            function filterKaryawan() {
                const q = inputCari.value.toLowerCase().trim();
                btnReset.style.display = q.length > 0 ? 'inline-flex' : 'none';

                let cocok = 0;
                rows.forEach((row) => {
                    const match = q === '' || row.innerText.toLowerCase().includes(q);
                    row.style.display = match ? '' : 'none';
                    if (match) cocok++;
                });

                if (noMatch) {
                    noMatch.style.display = (totalRows > 0 && cocok === 0) ? '' : 'none';
                }

                if (infoText) {
                    infoText.textContent = q === ''
                        ? `Total ${totalRows} karyawan terdaftar`
                        : `Menampilkan ${cocok} dari ${totalRows} karyawan untuk "${inputCari.value}"`;
                }
            }

            if (inputCari) inputCari.addEventListener('input', filterKaryawan);
            if (btnReset) {
                btnReset.addEventListener('click', function() {
                    inputCari.value = '';
                    filterKaryawan();
                    inputCari.focus();
                });
            }
            filterKaryawan();
        })();
    </script>
</body>
</html>