<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user_logged']) && !isset($_SESSION['karyawan_logged']) && !isset($_SESSION['admin_logged'])) {
    header("Location: ../login.php");
    exit();
}

$pesan = '';
$tanggal_hari_ini = date('Y-m-d');
$waktu_sekarang = date('H:i:s');

// 0. Auto-Fix Database: Tambahkan kolom yang kurang secara aman
try {
    $cols_check = $pdo->query("SHOW COLUMNS FROM absensi")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($cols_check)) {
        if (!in_array('id_karyawan', $cols_check, true)) {
            $after_col = in_array('id', $cols_check, true) ? ' AFTER id' : '';
            $pdo->exec("ALTER TABLE absensi ADD COLUMN id_karyawan INT NOT NULL DEFAULT 1{$after_col}");
        }
        if (!in_array('jam_masuk', $cols_check, true)) {
            $pdo->exec("ALTER TABLE absensi ADD COLUMN jam_masuk TIME NULL");
        }
        if (!in_array('jam_keluar', $cols_check, true)) {
            $pdo->exec("ALTER TABLE absensi ADD COLUMN jam_keluar TIME NULL");
        }
    }
} catch (PDOException $e) {
    // Abaikan jika tabel belum siap
}

// Deteksi struktur kolom secara dinamis
$col_k_id = 'id_karyawan';
$col_k_nama = 'nama_karyawan';
$col_a_id = 'id';
$col_a_fk = 'id_karyawan';
$col_a_status = '';
$col_a_tgl = 'tanggal';
$col_a_ket = '';
$has_foto = true;

try {
    $cols_k = $pdo->query("SHOW COLUMNS FROM karyawan")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($cols_k)) {
        $col_k_id = in_array('id_karyawan', $cols_k, true) ? 'id_karyawan' : (in_array('id', $cols_k, true) ? 'id' : $cols_k[0]);
        $col_k_nama = in_array('nama_karyawan', $cols_k, true) ? 'nama_karyawan' : (in_array('nama', $cols_k, true) ? 'nama' : $cols_k[0]);
    }

    $cols_a = $pdo->query("SHOW COLUMNS FROM absensi")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($cols_a)) {
        $col_a_id = in_array('id_absensi', $cols_a, true) ? 'id_absensi' : (in_array('id', $cols_a, true) ? 'id' : $cols_a[0]);
        foreach (['id_karyawan', 'karyawan_id', 'id_user', 'user_id'] as $candidate) {
            if (in_array($candidate, $cols_a, true)) {
                $col_a_fk = $candidate;
                break;
            }
        }
        $col_a_status = in_array('status_kehadiran', $cols_a, true) ? 'status_kehadiran' : (in_array('status', $cols_a, true) ? 'status' : '');
        $col_a_tgl = '';
        foreach (['tanggal', 'tgl', 'date'] as $candidate) {
            if (in_array($candidate, $cols_a, true)) {
                $col_a_tgl = $candidate;
                break;
            }
        }
        $col_a_ket = in_array('keterangan', $cols_a, true) ? 'keterangan' : (in_array('ket', $cols_a, true) ? 'ket' : '');
        $has_foto = in_array('foto', $cols_a, true);
    }
} catch (PDOException $e) {
    // Gunakan nilai default
}

function simpanFotoAbsensiEmployee(string $metode, string $imageData, string $fileKey, string $prefix): string {
    $uploadDir = '../uploads/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    if ($metode === 'kamera' && $imageData !== '') {
        $parts = explode(';', $imageData);
        if (isset($parts[1])) {
            $typeParts = explode(',', $parts[1]);
            if (isset($typeParts[1])) {
                $decoded = base64_decode($typeParts[1], true);
                if ($decoded !== false && strlen($decoded) > 0) {
                    $namaFile = $prefix . '_webcam_' . time() . '_' . rand(100, 999) . '.png';
                    if (@file_put_contents($uploadDir . $namaFile, $decoded) !== false) {
                        return $namaFile;
                    }
                }
            }
        }
    }

    if (isset($_FILES[$fileKey]) && (int)$_FILES[$fileKey]['error'] === UPLOAD_ERR_OK) {
        $tmp = (string)$_FILES[$fileKey]['tmp_name'];
        $ext = strtolower((string)pathinfo((string)$_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif'], true)) {
            $extSimpan = in_array($ext, ['heic', 'heif'], true) ? 'jpg' : $ext;
            $namaFile = $prefix . '_foto_' . time() . '_' . rand(100, 999) . '.' . $extSimpan;
            if (@move_uploaded_file($tmp, $uploadDir . $namaFile)) {
                return $namaFile;
            }
        }
    }

    if ($imageData !== '') {
        $parts = explode(';', $imageData);
        if (isset($parts[1])) {
            $typeParts = explode(',', $parts[1]);
            if (isset($typeParts[1])) {
                $decoded = base64_decode($typeParts[1], true);
                if ($decoded !== false && strlen($decoded) > 0) {
                    $namaFile = $prefix . '_webcam_' . time() . '_' . rand(100, 999) . '.png';
                    if (@file_put_contents($uploadDir . $namaFile, $decoded) !== false) {
                        return $namaFile;
                    }
                }
            }
        }
    }

    return '';
}

function resolveFotoBuktiEmployee(string $raw): string {
    $val = trim($raw);
    if ($val === '' || $val === '-' || strtolower($val) === 'null') {
        return '';
    }
    if (preg_match('#^(https?://|data:image/)#i', $val)) {
        return $val;
    }
    $bersih = ltrim(str_replace('\\', '/', $val), '/');
    while (strpos($bersih, '../') === 0) {
        $bersih = substr($bersih, 3);
    }
    $kandidat = (strpos($bersih, 'uploads/') === 0)
        ? ['../' . $bersih, '../../' . $bersih]
        : ['../uploads/' . $bersih, '../uploads/karyawan/' . $bersih];

    foreach ($kandidat as $url) {
        $real = realpath(__DIR__ . '/' . $url);
        if ($real !== false && is_file($real)) {
            return $url;
        }
    }
    return $kandidat[0];
}

// 1. PROSES ABSEN MASUK
if (isset($_POST['absen_masuk'])) {
    $id_karyawan = intval($_POST['id_karyawan'] ?? 0);
    $status_kehadiran = (string)($_POST['status_kehadiran'] ?? 'Hadir');
    $keterangan = trim((string)($_POST['keterangan'] ?? ''));
    $image_data = (string)($_POST['image_data'] ?? '');
    $metode_foto = (string)($_POST['metode_foto'] ?? 'kamera');

    $foto_nama = simpanFotoAbsensiEmployee($metode_foto, $image_data, 'foto_galeri', 'absen');

    try {
        $fields = [$col_a_fk, 'jam_masuk'];
        $values = [':id_k', ':jam_masuk'];
        $binds = ['id_k' => $id_karyawan, 'jam_masuk' => $waktu_sekarang];

        if ($col_a_tgl !== '') {
            $fields[] = $col_a_tgl;
            $values[] = ':tgl';
            $binds['tgl'] = $tanggal_hari_ini;
        }
        if ($col_a_status !== '') {
            $fields[] = $col_a_status;
            $values[] = ':status';
            $binds['status'] = $status_kehadiran;
        }
        if ($col_a_ket !== '') {
            $fields[] = $col_a_ket;
            $values[] = ':ket';
            $binds['ket'] = $keterangan;
        }
        if ($has_foto && $foto_nama !== '') {
            $fields[] = 'foto';
            $values[] = ':foto';
            $binds['foto'] = $foto_nama;
        }

        $sql = "INSERT INTO absensi (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $values) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($binds);

        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2 border-0 shadow-sm rounded-3'><small><i class='fas fa-check-circle me-1'></i> Absen Masuk berhasil dicatat pukul " . htmlspecialchars($waktu_sekarang) . "!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2 border-0 shadow-sm rounded-3'><small>Gagal absen masuk: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// 2. PROSES ABSEN KELUAR
if (isset($_POST['absen_keluar'])) {
    $id_karyawan = intval($_POST['id_karyawan'] ?? 0);
    $image_data_keluar = (string)($_POST['image_data_keluar'] ?? '');
    $metode_foto_keluar = (string)($_POST['metode_foto_keluar'] ?? 'kamera');

    $foto_keluar_nama = simpanFotoAbsensiEmployee($metode_foto_keluar, $image_data_keluar, 'foto_galeri_keluar', 'keluar');

    try {
        $where_keluar = "{$col_a_fk} = :id";
        $params_keluar = ['keluar' => $waktu_sekarang, 'id' => $id_karyawan];

        if ($col_a_tgl !== '') {
            $where_keluar .= " AND {$col_a_tgl} = :tgl";
            $params_keluar['tgl'] = $tanggal_hari_ini;
        }

        $sql_keluar = "UPDATE absensi SET jam_keluar = :keluar";
        if ($has_foto && $foto_keluar_nama !== '') {
            $sql_keluar .= ", foto = :foto_keluar";
            $params_keluar['foto_keluar'] = $foto_keluar_nama;
        }
        $sql_keluar .= " WHERE {$where_keluar}";

        $stmt = $pdo->prepare($sql_keluar);
        $stmt->execute($params_keluar);

        if ($stmt->rowCount() > 0) {
            $pesan = "<div class='alert alert-success alert-dismissible fade show py-2 border-0 shadow-sm rounded-3'><small><i class='fas fa-check-circle me-1'></i> Absen Keluar berhasil dicatat pukul " . htmlspecialchars($waktu_sekarang) . ". Selamat beristirahat!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
        } else {
            $pesan = "<div class='alert alert-warning alert-dismissible fade show py-2 border-0 shadow-sm rounded-3'><small>Tidak ditemukan data Absen Masuk atas nama karyawan ini untuk tanggal hari ini.</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
        }
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2 border-0 shadow-sm rounded-3'><small>Gagal absen keluar: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// 3. PROSES BATAL / CANCEL ABSEN
if (isset($_POST['cancel_absen'])) {
    $id_absensi = intval($_POST['id_absensi'] ?? 0);
    try {
        $stmt = $pdo->prepare("DELETE FROM absensi WHERE {$col_a_id} = :id");
        $stmt->execute(['id' => $id_absensi]);
        $pesan = "<div class='alert alert-warning alert-dismissible fade show py-2 border-0 shadow-sm rounded-3'><small><i class='fas fa-trash-alt me-1'></i> Absensi berhasil dibatalkan.</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2 border-0 shadow-sm rounded-3'><small>Gagal membatalkan absen.</small></div>";
    }
}

$karyawans = [];
try {
    $karyawans = $pdo->query("SELECT * FROM karyawan")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $karyawans = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Absensi Karyawan - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        html { font-size: 16px; min-height: 100%; overflow-x: clip; overflow-y: auto; }
        body { 
            background: linear-gradient(135deg, #eff6ff 0%, #f5f3ff 50%, #ecfdf5 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            font-size: 0.92rem; 
            margin: 0; 
            color: #0f172a;
            min-height: 100vh;
            overflow-x: clip;
            overflow-y: auto;
        }

        .sidebar { 
            background: linear-gradient(180deg, #1e2b37 0%, #2b3d4f 100%); 
            min-height: 100vh; 
            color: white; 
            width: 260px; 
            position: fixed; 
            top: 0; 
            left: 0; 
            z-index: 1040;
            transition: transform 0.3s ease, width 0.3s ease;
        }
        .sidebar a { 
            color: #b0c4de; 
            text-decoration: none; 
            display: block; 
            padding: 12px 20px; 
            font-weight: 500; 
            font-size: 0.95rem; 
        }
        .sidebar a:hover, .sidebar a.active { 
            color: white; 
            background: rgba(255,255,255,0.1); 
            border-left: 4px solid #38bdf8; 
        }

        .main-content { 
            margin-left: 260px; 
            padding: 25px 25px 60px; 
            width: calc(100% - 260px);
            min-height: 100vh;
            min-width: 0;
            overflow: visible;
            transition: margin-left 0.3s ease, width 0.3s ease, padding 0.3s ease;
        }
        .absensi-hero {
            background: linear-gradient(135deg, #2563eb 0%, #4f46e5 52%, #0d9488 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 12px 26px -10px rgba(37, 99, 235, 0.42);
            position: relative;
            overflow: hidden;
        }
        .absensi-hero::before {
            content: "";
            position: absolute;
            inset: 0;
            background: url('../assets/img/bg-laundry.jpg') center/cover no-repeat;
            opacity: 0.16;
            pointer-events: none;
        }
        .absensi-hero > * { position: relative; z-index: 1; }
        .card-custom { 
            background: white; 
            border-radius: 16px; 
            border: 1px solid #dbeafe; 
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.06); 
            position: relative;
            overflow: visible;
        }
        .card-custom::after {
            content: "";
            position: absolute;
            right: -30px;
            bottom: -30px;
            width: 220px;
            height: 220px;
            background: url('../assets/img/bg-laundry.jpg') center/cover no-repeat;
            opacity: 0.06;
            border-radius: 50%;
            pointer-events: none;
        }
        .card-custom > * { position: relative; z-index: 1; }

        .table-responsive { width: 100%; overflow-x: auto; overflow-y: visible; -webkit-overflow-scrolling: touch; }
        .table { width: 100%; min-width: 680px; font-size: 0.9rem; margin-bottom: 0; }
        .table thead th {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff;
            border: none;
            padding: 13px 10px;
            white-space: nowrap;
        }
        .table tbody tr:nth-child(even) { background-color: #f8faff; }
        .table tbody tr:hover { background-color: #eff6ff; }
        .table th, .table td { vertical-align: middle; padding: 12px 10px; white-space: nowrap; }

        .foto-bukti-thumb {
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .foto-bukti-thumb:hover {
            transform: scale(1.08);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }

        #videoElement, #videoElementKeluar { 
            width: 100%; 
            min-height: 160px;
            max-height: 190px; 
            background: #000; 
            border-radius: 8px; 
            object-fit: cover; 
            display: block;
        }
        #canvas, #canvasKeluar { display: none !important; }

        .modal .modal-dialog {
            max-height: calc(100vh - 1.5rem);
            margin: 0.75rem auto;
        }
        .modal .modal-content {
            max-height: calc(100vh - 1.5rem);
            display: flex;
            flex-direction: column;
        }
        .modal .modal-content > form {
            display: flex;
            flex-direction: column;
            max-height: 100%;
            min-height: 0;
        }
        .modal .modal-header,
        .modal .modal-footer {
            flex-shrink: 0;
        }
        .modal .modal-body {
            overflow-y: auto !important;
            -webkit-overflow-scrolling: touch;
            flex: 1 1 auto;
            min-height: 0;
            max-height: none !important;
            padding-bottom: 24px;
        }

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
                min-height: auto;
                padding: 16px 14px 56px; 
            }
            .absensi-hero {
                padding: 18px 16px;
                border-radius: 14px;
            }
            .header-title-container {
                flex-direction: column;
                align-items: flex-start !important;
                gap: 12px;
            }
            .header-buttons {
                width: 100%;
                display: flex;
                gap: 8px;
                flex-wrap: wrap;
            }
            .header-buttons .btn {
                flex: 1 1 140px;
            }
        }

        @media (max-width: 575.98px) {
            .main-content {
                padding: 14px 12px 56px;
            }
            .absensi-hero h3 {
                font-size: 1.1rem !important;
            }
            .modal .modal-dialog {
                margin: 0.5rem;
                max-height: calc(100vh - 1rem);
            }
            .modal .modal-content {
                max-height: calc(100vh - 1rem);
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
            <li class="nav-item"><a href="index.php" class="rounded"><i class="fas fa-home me-2"></i> Dashboard</a></li>
            <li class="nav-item"><a href="absensi.php" class="active rounded"><i class="fas fa-camera me-2"></i> Absensi & Shift</a></li>
            <li class="nav-item"><a href="pesanan.php" class="rounded"><i class="fas fa-tshirt me-2"></i> Progress Pesanan</a></li>
            <li class="nav-item"><a href="pelanggan.php" class="rounded"><i class="fas fa-users me-2"></i> Manajemen Pelanggan</a></li>
            <li class="nav-item"><a href="stok.php" class="rounded"><i class="fas fa-boxes me-2"></i> Stok Bahan Baku</a></li>
            <li class="nav-item mt-2"><a href="../logout.php" class="text-danger rounded"><i class="fas fa-sign-out-alt me-2"></i> Keluar</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="absensi-hero d-flex justify-content-between align-items-center mb-4 header-title-container flex-wrap gap-3">
            <div>
                <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                    <i class="fas fa-clock me-1"></i> <?= htmlspecialchars($tanggal_hari_ini); ?>
                </span>
                <h3 class="fw-bold m-0 fs-4">⏱️ Sistem Absensi Masuk & Keluar Otomatis</h3>
                <p class="mb-0 small text-white-50">Catat kehadiran staf dengan bukti foto kamera atau galeri secara real-time</p>
            </div>
            <div class="d-flex gap-2 header-buttons">
                <button type="button" class="btn btn-success btn-sm fw-semibold py-2 px-3 shadow-sm" onclick="openModalMasuk()">
                    <i class="fas fa-sign-in-alt me-1"></i> Absen Masuk
                </button>
                <button type="button" class="btn btn-danger btn-sm fw-semibold py-2 px-3 shadow-sm" onclick="openModalKeluar()">
                    <i class="fas fa-sign-out-alt me-1"></i> Absen Keluar
                </button>
            </div>
        </div>

        <?= $pesan; ?>

        <div class="card card-custom p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h5 class="fw-bold text-primary m-0 fs-6"><i class="fas fa-history me-2"></i>Seluruh Riwayat Absensi Karyawan</h5>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill">
                    <i class="fas fa-camera-retro me-1"></i> Bukti Foto & Shift
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 5%;">No</th>
                            <th style="width: 22%;">Nama Karyawan</th>
                            <th style="width: 13%;">Tanggal</th>
                            <th style="width: 12%;">Jam Masuk</th>
                            <th style="width: 12%;">Jam Keluar</th>
                            <th style="width: 12%;">Status</th>
                            <th style="width: 12%;">Foto Bukti</th>
                            <th style="width: 12%;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        try {
                            $stmtAbs = $pdo->query("SELECT * FROM absensi ORDER BY 1 DESC");
                            $list = $stmtAbs->fetchAll(PDO::FETCH_ASSOC);

                            $karyawan_map = [];
                            foreach ($karyawans as $k_row) {
                                $k_id = $k_row[$col_k_id] ?? 1;
                                $k_name = $k_row[$col_k_nama] ?? 'Staf';
                                $karyawan_map[$k_id] = $k_name;
                            }

                            if (count($list) > 0) {
                                $no = 1;
                                foreach ($list as $row) {
                                    $abs_id = $row[$col_a_id] ?? 0;
                                    $emp_id = $row[$col_a_fk] ?? 0;
                                    $nama = $karyawan_map[$emp_id] ?? 'Karyawan #' . $emp_id;

                                    $tgl = ($col_a_tgl !== '' && !empty($row[$col_a_tgl])) ? (string)$row[$col_a_tgl] : date('Y-m-d');
                                    $jam_masuk = !empty($row['jam_masuk']) ? htmlspecialchars((string)$row['jam_masuk']) : '<span class="text-muted small">-</span>';
                                    $jam_keluar = !empty($row['jam_keluar']) ? htmlspecialchars((string)$row['jam_keluar']) : '<span class="text-muted small">Belum Keluar</span>';
                                    $status = ($col_a_status !== '' && !empty($row[$col_a_status])) ? (string)$row[$col_a_status] : 'Hadir';
                                    $foto_file = isset($row['foto']) ? (string)$row['foto'] : '';
                                    $ket_row = ($col_a_ket !== '' && !empty($row[$col_a_ket])) ? (string)$row[$col_a_ket] : '';

                                    $foto_url = resolveFotoBuktiEmployee($foto_file);
                                    $info_detail = $tgl . ' • ' . $status . ($ket_row !== '' ? ' (' . $ket_row . ')' : '');
                                    $data_attr = htmlspecialchars((string)json_encode([
                                        'url' => $foto_url,
                                        'nama' => (string)$nama,
                                        'info' => $info_detail
                                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr>
                                        <td><span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle"><?= $no++; ?></span></td>
                                        <td class="fw-bold"><?= htmlspecialchars((string)$nama); ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($tgl); ?></span></td>
                                        <td><span class="badge bg-success rounded-pill px-3"><?= $jam_masuk; ?></span></td>
                                        <td><span class="badge bg-secondary rounded-pill px-3"><?= $jam_keluar; ?></span></td>
                                        <td><span class="badge bg-primary rounded-pill px-3"><?= htmlspecialchars($status); ?></span></td>
                                        <td>
                                            <?php if ($foto_url !== ''): ?>
                                                <img
                                                    src="<?= htmlspecialchars($foto_url, ENT_QUOTES, 'UTF-8'); ?>"
                                                    alt="Bukti Absen"
                                                    class="rounded border foto-bukti-thumb"
                                                    width="42"
                                                    height="42"
                                                    style="object-fit: cover;"
                                                    title="Klik untuk memperbesar foto bukti"
                                                    data-bukti="<?= $data_attr; ?>"
                                                    onclick="lihatFotoBukti(this)"
                                                    onerror="this.style.display='none'; if(this.nextElementSibling){ this.nextElementSibling.style.display='inline'; }"
                                                >
                                                <span class="text-muted" style="display:none;">-</span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="POST" onsubmit="return confirm('Batalkan absensi ini?');" style="margin:0;">
                                                <input type="hidden" name="id_absensi" value="<?= htmlspecialchars((string)$abs_id, ENT_QUOTES, 'UTF-8'); ?>">
                                                <button type="submit" name="cancel_absen" class="btn btn-outline-danger btn-sm py-1 px-2" style="font-size:0.8rem;">
                                                    <i class="fas fa-times me-1"></i> Cancel
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo '<tr><td colspan="8" class="text-center text-muted py-4">Belum ada riwayat absensi.</td></tr>';
                            }
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="8" class="text-center text-danger">Gagal memuat rekap absensi.</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Lihat Foto Bukti Absen -->
    <div class="modal fade" id="modalLihatFoto" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header bg-dark text-white">
                    <div>
                        <h5 class="modal-title fw-bold fs-6 mb-0" id="judulFotoBukti"><i class="fas fa-image me-2 text-info"></i>Bukti Foto Absensi</h5>
                        <small class="text-white-50" id="infoFotoBukti"></small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body text-center bg-light">
                    <img id="imgPreviewBukti" src="" alt="Foto Bukti Absensi" class="img-fluid rounded-3 shadow-sm border" style="max-height: 68vh; object-fit: contain;">
                </div>
                <div class="modal-footer justify-content-between">
                    <a id="linkTabBaruFoto" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-external-link-alt me-1"></i> Buka Ukuran Penuh
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Absen Masuk -->
    <div class="modal fade" id="modalMasuk" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <form method="POST" id="formAbsenMasuk" enctype="multipart/form-data">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title fw-bold fs-6"><i class="fas fa-camera me-2"></i>Absen Masuk & Bukti Foto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="stopWebcam()"></button>
                    </div>
                    <div class="modal-body text-start">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih Identitas Karyawan</label>
                            <select name="id_karyawan" class="form-select" required>
                                <?php
                                foreach ($karyawans as $k) {
                                    $id_k_val = $k[$col_k_id] ?? 1;
                                    $nama_k_val = $k[$col_k_nama] ?? 'Staf';
                                    $posisi_k_val = $k['posisi'] ?? 'Staf';
                                    echo "<option value='" . htmlspecialchars((string)$id_k_val, ENT_QUOTES, 'UTF-8') . "'>" . htmlspecialchars((string)$nama_k_val) . " (" . htmlspecialchars((string)$posisi_k_val) . ")</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih Metode Bukti Foto</label>
                            <div class="d-flex gap-3 flex-wrap">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metode_foto" id="metodeKamera" value="kamera" checked onchange="toggleMetode('kamera')">
                                    <label class="form-check-label" for="metodeKamera">Live Foto (Kamera)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metode_foto" id="metodeGaleri" value="galeri" onchange="toggleMetode('galeri')">
                                    <label class="form-check-label" for="metodeGaleri">Ambil Foto / Galeri</label>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Kontainer Live Foto (Kamera) -->
                        <div class="mb-3 text-center" id="sectionKamera">
                            <select id="pilihKameraMasuk" class="form-select form-select-sm mb-2" style="display:none;" onchange="startWebcam()"></select>
                            <video id="videoElement" autoplay playsinline muted></video>
                            <canvas id="canvas"></canvas>
                            <div id="statusKameraMasuk" class="small text-muted mt-1"></div>
                            <div id="snapshotContainer" class="mt-2" style="display:none;">
                                <img id="snapshotPreview" class="rounded border" width="100%" style="max-height: 160px; object-fit: cover;">
                            </div>
                            <input type="hidden" name="image_data" id="imageData">
                            <div class="mt-2 d-flex justify-content-center gap-2 flex-wrap">
                                <button type="button" class="btn btn-dark btn-sm" onclick="takeSnapshot()"><i class="fas fa-camera me-1"></i> Ambil Foto</button>
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="startWebcam()"><i class="fas fa-video me-1"></i> Aktifkan Live Foto</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="retakeSnapshot()"><i class="fas fa-redo me-1"></i> Ulangi</button>
                            </div>
                        </div>

                        <!-- Kontainer Galeri -->
                        <div class="mb-3" id="sectionGaleri" style="display:none;">
                            <label class="form-label fw-semibold">Ambil atau Pilih File Foto</label>
                            <input type="file" name="foto_galeri" id="inputGaleri" class="form-control" accept="image/*" capture="user" onchange="previewGaleri(event)">
                            <div class="mt-2 text-center">
                                <img id="galeriPreview" class="rounded border" width="100%" style="max-height: 160px; object-fit: cover; display:none;">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Jam Masuk</label>
                            <input type="text" class="form-control bg-light fw-bold text-success" value="<?= htmlspecialchars(date('H:i:s')); ?> (Otomatis Server)" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Status Kehadiran</label>
                            <select name="status_kehadiran" class="form-select">
                                <option value="Hadir">Hadir</option>
                                <option value="Izin">Izin</option>
                                <option value="Sakit">Sakit</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Keterangan / Catatan</label>
                            <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Masuk tepat waktu">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" onclick="stopWebcam()">Batal</button>
                        <button type="submit" name="absen_masuk" id="btnSubmitAbsen" class="btn btn-success btn-sm fw-bold">Simpan Absen Masuk</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Absen Keluar -->
    <div class="modal fade" id="modalKeluar" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <form method="POST" id="formAbsenKeluar" enctype="multipart/form-data">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title fw-bold fs-6"><i class="fas fa-sign-out-alt me-2"></i>Absen Keluar & Bukti Foto</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="stopWebcamKeluar()"></button>
                    </div>
                    <div class="modal-body text-start">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih Identitas Karyawan</label>
                            <select name="id_karyawan" class="form-select" required>
                                <?php
                                foreach ($karyawans as $k) {
                                    $id_k_val = $k[$col_k_id] ?? 1;
                                    $nama_k_val = $k[$col_k_nama] ?? 'Staf';
                                    echo "<option value='" . htmlspecialchars((string)$id_k_val, ENT_QUOTES, 'UTF-8') . "'>" . htmlspecialchars((string)$nama_k_val) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Pilih Metode Bukti Foto</label>
                            <div class="d-flex gap-3 flex-wrap">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metode_foto_keluar" id="metodeKameraKeluar" value="kamera" checked onchange="toggleMetodeKeluar('kamera')">
                                    <label class="form-check-label" for="metodeKameraKeluar">Live Foto (Kamera)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="metode_foto_keluar" id="metodeGaleriKeluar" value="galeri" onchange="toggleMetodeKeluar('galeri')">
                                    <label class="form-check-label" for="metodeGaleriKeluar">Ambil Foto / Galeri</label>
                                </div>
                            </div>
                        </div>

                        <!-- Kontainer Live Foto Keluar -->
                        <div class="mb-3 text-center" id="sectionKameraKeluar">
                            <select id="pilihKameraKeluar" class="form-select form-select-sm mb-2" style="display:none;" onchange="startWebcamKeluar()"></select>
                            <video id="videoElementKeluar" autoplay playsinline muted></video>
                            <canvas id="canvasKeluar"></canvas>
                            <div id="statusKameraKeluar" class="small text-muted mt-1"></div>
                            <div id="snapshotContainerKeluar" class="mt-2" style="display:none;">
                                <img id="snapshotPreviewKeluar" class="rounded border" width="100%" style="max-height: 160px; object-fit: cover;">
                            </div>
                            <input type="hidden" name="image_data_keluar" id="imageDataKeluar">
                            <div class="mt-2 d-flex justify-content-center gap-2 flex-wrap">
                                <button type="button" class="btn btn-dark btn-sm" onclick="takeSnapshotKeluar()"><i class="fas fa-camera me-1"></i> Ambil Foto</button>
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="startWebcamKeluar()"><i class="fas fa-video me-1"></i> Aktifkan Live Foto</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="retakeSnapshotKeluar()"><i class="fas fa-redo me-1"></i> Ulangi</button>
                            </div>
                        </div>

                        <!-- Kontainer Galeri Keluar -->
                        <div class="mb-3" id="sectionGaleriKeluar" style="display:none;">
                            <label class="form-label fw-semibold">Ambil atau Pilih File Foto</label>
                            <input type="file" name="foto_galeri_keluar" id="inputGaleriKeluar" class="form-control" accept="image/*" capture="user" onchange="previewGaleriKeluar(event)">
                            <div class="mt-2 text-center">
                                <img id="galeriPreviewKeluar" class="rounded border" width="100%" style="max-height: 160px; object-fit: cover; display:none;">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Jam Keluar (Otomatis Server)</label>
                            <input type="text" class="form-control bg-light fw-bold text-danger" value="<?= htmlspecialchars(date('H:i:s')); ?>" readonly>
                        </div>
                        <p class="text-muted small">Pastikan karyawan yang bersangkutan sudah melakukan Absen Masuk pada hari ini sebelum menekan tombol Absen Keluar.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" onclick="stopWebcamKeluar()">Batal</button>
                        <button type="submit" name="absen_keluar" id="btnSubmitKeluar" class="btn btn-danger btn-sm fw-bold">Simpan Absen Keluar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function lihatFotoBukti(el) {
            try {
                const raw = el.getAttribute('data-bukti') || '{}';
                const data = JSON.parse(raw);
                if (!data.url) return;

                document.getElementById('imgPreviewBukti').src = data.url;
                document.getElementById('judulFotoBukti').innerHTML = '<i class="fas fa-image me-2 text-info"></i>Bukti Foto - ' + (data.nama || 'Karyawan');
                document.getElementById('infoFotoBukti').textContent = data.info || '';
                document.getElementById('linkTabBaruFoto').href = data.url;

                const modalEl = document.getElementById('modalLihatFoto');
                const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
                modalInstance.show();
            } catch (e) {
                console.error('Gagal membuka preview foto:', e);
            }
        }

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

        let videoStream = null;
        let videoStreamKeluar = null;

        document.addEventListener('DOMContentLoaded', function () {
            const modalMasukEl = document.getElementById('modalMasuk');
            const modalKeluarEl = document.getElementById('modalKeluar');

            if (modalMasukEl) {
                modalMasukEl.addEventListener('shown.bs.modal', function () {
                    const isKamera = document.getElementById('metodeKamera')?.checked;
                    if (isKamera) startWebcam();
                });
                modalMasukEl.addEventListener('hidden.bs.modal', function () {
                    stopWebcam();
                });
            }

            if (modalKeluarEl) {
                modalKeluarEl.addEventListener('shown.bs.modal', function () {
                    const isKamera = document.getElementById('metodeKameraKeluar')?.checked;
                    if (isKamera) startWebcamKeluar();
                });
                modalKeluarEl.addEventListener('hidden.bs.modal', function () {
                    stopWebcamKeluar();
                });
            }
        });

        function openModalMasuk() {
            const modalEl = document.getElementById('modalMasuk');
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        function openModalKeluar() {
            const modalEl = document.getElementById('modalKeluar');
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        function setKameraStatus(elId, text, isError = false) {
            const el = document.getElementById(elId);
            if (!el) return;
            el.textContent = text;
            el.className = isError ? 'small text-danger mt-1 fw-semibold' : 'small text-muted mt-1';
        }

        function getUserMediaCompat(constraints) {
            if (navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function') {
                return navigator.mediaDevices.getUserMedia(constraints);
            }
            const legacy = navigator.getUserMedia || navigator.webkitGetUserMedia || navigator.mozGetUserMedia;
            if (typeof legacy === 'function') {
                return new Promise((resolve, reject) => legacy.call(navigator, constraints, resolve, reject));
            }
            return Promise.reject(new Error('getUserMedia tidak tersedia di konteks ini (gunakan localhost atau HTTPS).'));
        }

        async function isiDaftarKamera(selectId) {
            const sel = document.getElementById(selectId);
            if (!sel || !navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') {
                return;
            }
            try {
                const devices = await navigator.mediaDevices.enumerateDevices();
                const cams = devices.filter(d => d.kind === 'videoinput');
                if (cams.length > 1) {
                    const currentVal = sel.value;
                    sel.innerHTML = '';
                    cams.forEach((cam, idx) => {
                        const opt = document.createElement('option');
                        opt.value = cam.deviceId;
                        opt.textContent = cam.label || ('Kamera ' + (idx + 1));
                        sel.appendChild(opt);
                    });
                    if (currentVal && cams.some(c => c.deviceId === currentVal)) {
                        sel.value = currentVal;
                    }
                    sel.style.display = 'block';
                }
            } catch (e) {
                // Abaikan jika gagal membaca daftar kamera
            }
        }

        async function mintaAksesKamera(deviceId = '') {
            const attempts = [];
            if (deviceId) {
                attempts.push({ video: { deviceId: { exact: deviceId } }, audio: false });
            }
            attempts.push({ video: true, audio: false });
            attempts.push({ video: { facingMode: 'user' }, audio: false });

            let lastErr = new Error('Tidak dapat mengakses kamera.');
            for (const c of attempts) {
                try {
                    return await getUserMediaCompat(c);
                } catch (err) {
                    lastErr = err;
                }
            }
            throw lastErr;
        }

        function pasangStreamKeVideo(videoEl, stream) {
            videoEl.srcObject = stream;
            return new Promise(resolve => {
                if (videoEl.readyState >= 2) {
                    videoEl.play().catch(() => {}).finally(resolve);
                    return;
                }
                const onLoaded = () => {
                    videoEl.removeEventListener('loadedmetadata', onLoaded);
                    videoEl.play().catch(() => {}).finally(resolve);
                };
                videoEl.addEventListener('loadedmetadata', onLoaded);
                setTimeout(resolve, 1200);
            });
        }

        async function startWebcam() {
            stopWebcam();
            setKameraStatus('statusKameraMasuk', 'Membuka live foto...');
            try {
                const devId = document.getElementById('pilihKameraMasuk')?.value || '';
                const stream = await mintaAksesKamera(devId);
                videoStream = stream;
                const videoElement = document.getElementById('videoElement');
                await pasangStreamKeVideo(videoElement, stream);
                await isiDaftarKamera('pilihKameraMasuk');
                setKameraStatus('statusKameraMasuk', 'Live foto aktif. Silakan klik "Ambil Foto".');
            } catch (err) {
                console.error('Gagal membuka kamera:', err);
                const detail = (err && err.name ? err.name + ': ' : '') + (err && err.message ? err.message : 'Izin atau perangkat kamera bermasalah');
                setKameraStatus('statusKameraMasuk', 'Live foto tidak aktif (' + detail + '). Anda tetap bisa simpan absen atau pilih "Ambil Foto / Galeri".', true);
            }
        }

        function stopWebcam() {
            if (videoStream) {
                videoStream.getTracks().forEach(track => track.stop());
                videoStream = null;
            }
            const videoElement = document.getElementById('videoElement');
            if (videoElement) videoElement.srcObject = null;
        }

        function takeSnapshot() {
            const videoElement = document.getElementById('videoElement');
            const canvasElement = document.getElementById('canvas');
            const w = videoElement.videoWidth || videoElement.clientWidth || 640;
            const h = videoElement.videoHeight || videoElement.clientHeight || 480;
            if (!videoElement || !w || !h || videoElement.readyState < 2) {
                setKameraStatus('statusKameraMasuk', 'Live foto belum siap. Klik "Aktifkan Live Foto" atau pilih "Ambil Foto / Galeri".', true);
                return;
            }
            canvasElement.width = w;
            canvasElement.height = h;
            const ctx = canvasElement.getContext('2d');
            ctx.drawImage(videoElement, 0, 0, canvasElement.width, canvasElement.height);

            const dataURL = canvasElement.toDataURL('image/png');
            document.getElementById('imageData').value = dataURL;

            document.getElementById('snapshotPreview').src = dataURL;
            document.getElementById('snapshotContainer').style.display = 'block';
            setKameraStatus('statusKameraMasuk', 'Foto live berhasil diambil.');
        }

        function retakeSnapshot() {
            document.getElementById('snapshotContainer').style.display = 'none';
            document.getElementById('imageData').value = '';
            if (!videoStream) {
                startWebcam();
            }
        }

        function toggleMetode(metode) {
            if (metode === 'kamera') {
                document.getElementById('sectionKamera').style.display = 'block';
                document.getElementById('sectionGaleri').style.display = 'none';
                startWebcam();
            } else {
                document.getElementById('sectionKamera').style.display = 'none';
                document.getElementById('sectionGaleri').style.display = 'block';
                stopWebcam();
            }
        }

        function previewGaleri(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('galeriPreview');
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(file);
            }
        }

        async function startWebcamKeluar() {
            stopWebcamKeluar();
            setKameraStatus('statusKameraKeluar', 'Membuka live foto...');
            try {
                const devId = document.getElementById('pilihKameraKeluar')?.value || '';
                const stream = await mintaAksesKamera(devId);
                videoStreamKeluar = stream;
                const videoElement = document.getElementById('videoElementKeluar');
                await pasangStreamKeVideo(videoElement, stream);
                await isiDaftarKamera('pilihKameraKeluar');
                setKameraStatus('statusKameraKeluar', 'Live foto aktif. Silakan klik "Ambil Foto".');
            } catch (err) {
                console.error('Gagal membuka kamera keluar:', err);
                const detail = (err && err.name ? err.name + ': ' : '') + (err && err.message ? err.message : 'Izin atau perangkat kamera bermasalah');
                setKameraStatus('statusKameraKeluar', 'Live foto tidak aktif (' + detail + '). Anda tetap bisa simpan absen atau pilih "Ambil Foto / Galeri".', true);
            }
        }

        function stopWebcamKeluar() {
            if (videoStreamKeluar) {
                videoStreamKeluar.getTracks().forEach(track => track.stop());
                videoStreamKeluar = null;
            }
            const videoElement = document.getElementById('videoElementKeluar');
            if (videoElement) videoElement.srcObject = null;
        }

        function takeSnapshotKeluar() {
            const videoElement = document.getElementById('videoElementKeluar');
            const canvasElement = document.getElementById('canvasKeluar');
            const w = videoElement.videoWidth || videoElement.clientWidth || 640;
            const h = videoElement.videoHeight || videoElement.clientHeight || 480;
            if (!videoElement || !w || !h || videoElement.readyState < 2) {
                setKameraStatus('statusKameraKeluar', 'Live foto belum siap. Klik "Aktifkan Live Foto" atau pilih "Ambil Foto / Galeri".', true);
                return;
            }
            canvasElement.width = w;
            canvasElement.height = h;
            const ctx = canvasElement.getContext('2d');
            ctx.drawImage(videoElement, 0, 0, canvasElement.width, canvasElement.height);

            const dataURL = canvasElement.toDataURL('image/png');
            document.getElementById('imageDataKeluar').value = dataURL;

            document.getElementById('snapshotPreviewKeluar').src = dataURL;
            document.getElementById('snapshotContainerKeluar').style.display = 'block';
            setKameraStatus('statusKameraKeluar', 'Foto live berhasil diambil.');
        }

        function retakeSnapshotKeluar() {
            document.getElementById('snapshotContainerKeluar').style.display = 'none';
            document.getElementById('imageDataKeluar').value = '';
            if (!videoStreamKeluar) {
                startWebcamKeluar();
            }
        }

        function toggleMetodeKeluar(metode) {
            if (metode === 'kamera') {
                document.getElementById('sectionKameraKeluar').style.display = 'block';
                document.getElementById('sectionGaleriKeluar').style.display = 'none';
                startWebcamKeluar();
            } else {
                document.getElementById('sectionKameraKeluar').style.display = 'none';
                document.getElementById('sectionGaleriKeluar').style.display = 'block';
                stopWebcamKeluar();
            }
        }

        function previewGaleriKeluar(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('galeriPreviewKeluar');
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(file);
            }
        }
    </script>
</body>
</html>