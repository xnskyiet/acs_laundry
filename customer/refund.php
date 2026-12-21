<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$db_koneksi = null;
if (isset($conn) && $conn instanceof mysqli) {
    $db_koneksi = $conn;
} elseif (isset($koneksi) && $koneksi instanceof mysqli) {
    $db_koneksi = $koneksi;
} elseif (isset($pdo) && $pdo instanceof PDO && isset($host, $user, $pass, $db)) {
    $tmp_conn = @new mysqli($host, $user, $pass, $db);
    if (!$tmp_conn->connect_error) {
        $tmp_conn->set_charset($charset ?? 'utf8mb4');
        $db_koneksi = $tmp_conn;
    }
}

$pesan = "";

// FITUR DELETE (Hapus Data Refund)
if (isset($_GET['hapus'])) {
    $id_hapus = intval($_GET['hapus']);
    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $stmt = $pdo->prepare("DELETE FROM pengembalian WHERE id = ?");
            $stmt->execute([$id_hapus]);
        } elseif ($db_koneksi instanceof mysqli) {
            mysqli_query($db_koneksi, "DELETE FROM pengembalian WHERE id = '$id_hapus'");
        }
        $pesan = "Data pengajuan refund berhasil dihapus!";
    } catch (\Throwable $e) {
        $pesan = "Gagal menghapus data: " . $e->getMessage();
    }
}

// FITUR UPDATE / EDIT (Simpan Perubahan Alasan, Status, dan Catatan Admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_refund'])) {
    $id_edit = intval($_POST['id_refund']);
    $alasan_raw = (string)($_POST['alasan'] ?? '');
    $status_raw = (string)($_POST['status'] ?? 'Pending');
    $catatan_raw = (string)($_POST['catatan_admin'] ?? '');

    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $stmt = $pdo->prepare("UPDATE pengembalian SET alasan = ?, status = ?, catatan_admin = ? WHERE id = ?");
            $stmt->execute([$alasan_raw, $status_raw, $catatan_raw, $id_edit]);
        } elseif ($db_koneksi instanceof mysqli) {
            $alasan_baru = mysqli_real_escape_string($db_koneksi, $alasan_raw);
            $status_baru = mysqli_real_escape_string($db_koneksi, $status_raw);
            $catatan_admin = mysqli_real_escape_string($db_koneksi, $catatan_raw);
            mysqli_query($db_koneksi, "UPDATE pengembalian SET alasan = '$alasan_baru', status = '$status_baru', catatan_admin = '$catatan_admin' WHERE id = '$id_edit'");
        }
        $pesan = "Data refund beserta catatan berhasil diperbarui!";
    } catch (\Throwable $e) {
        $pesan = "Gagal memperbarui data: " . $e->getMessage();
    }
}

// Proses aksi cepat tombol Setujui / Tolak
if (isset($_GET['aksi']) && isset($_GET['id'])) {
    $id_refund = intval($_GET['id']);
    $aksi = $_GET['aksi'];
    $status_baru = ($aksi == 'setujui') ? 'Disetujui' : 'Ditolak';

    try {
        if (isset($pdo) && $pdo instanceof PDO) {
            $stmt = $pdo->prepare("UPDATE pengembalian SET status = ? WHERE id = ?");
            $stmt->execute([$status_baru, $id_refund]);
        } elseif ($db_koneksi instanceof mysqli) {
            $status_esc = mysqli_real_escape_string($db_koneksi, $status_baru);
            mysqli_query($db_koneksi, "UPDATE pengembalian SET status = '$status_esc' WHERE id = '$id_refund'");
        }
        $pesan = "Status pengajuan refund berhasil diperbarui menjadi " . $status_baru . "!";
    } catch (\Throwable $e) {
        $pesan = "Gagal memperbarui status: " . $e->getMessage();
    }
}

// Ambil data pengembalian dari database
$list_refund_admin = [];
try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmt = $pdo->query("SELECT * FROM pengembalian ORDER BY id DESC");
        $list_refund_admin = $stmt->fetchAll();
    } elseif ($db_koneksi instanceof mysqli) {
        $res = mysqli_query($db_koneksi, "SELECT * FROM pengembalian ORDER BY id DESC");
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $list_refund_admin[] = $row;
            }
        }
    }
} catch (\Throwable $e) {
    $list_refund_admin = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Return & Refund - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-body: #f1f5f9;
            --bg-card: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --primary: #0284c7;
            --accent: #0ea5e9;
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
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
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

        /* Container Pembungkus Layar Desktop (Selaras dengan index.php) */
        .app-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        .main-wrapper {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 28px;
            overflow-y: auto;
            max-width: 1480px;
            width: 100%;
            margin: 0 auto;
        }

        /* Header Navbar Mobile & Tablet (Selaras dengan index.php) */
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

        .refund-banner {
            background: linear-gradient(135deg, #0369a1 0%, #0284c7 55%, #0ea5e9 100%);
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

        .refund-banner h1 {
            margin: 0;
            font-size: clamp(1.3rem, 2.1vw, 1.7rem);
            font-weight: 700;
            letter-spacing: -0.02em;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .refund-banner p {
            margin: 5px 0 0;
            font-size: 0.88rem;
            color: rgba(255, 255, 255, 0.9);
        }

        .count-pill {
            background: rgba(255, 255, 255, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.35);
            color: #ffffff;
            padding: 8px 16px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.86rem;
            white-space: nowrap;
        }

        .card-custom {
            background: var(--bg-card);
            border-radius: var(--radius);
            border: 1px solid #e2e8f0;
            box-shadow: var(--shadow-md);
            padding: 24px 26px;
        }

        .toolbar-row {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            padding-bottom: 16px;
            margin-bottom: 16px;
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
            border-color: var(--accent);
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

        table.refund-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
            background: #ffffff;
        }

        table.refund-table th,
        table.refund-table td {
            padding: 13px 15px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.9rem;
            vertical-align: middle;
        }

        table.refund-table thead th {
            background: var(--table-head-bg);
            color: var(--table-head-text);
            font-weight: 700;
            font-size: 0.77rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            white-space: nowrap;
            border-bottom: 2px solid #7dd3fc;
        }

        table.refund-table tbody tr {
            background: #ffffff;
            transition: background-color 0.15s ease, box-shadow 0.15s ease;
        }

        table.refund-table tbody tr:nth-child(even) {
            background: var(--table-stripe);
        }

        table.refund-table tbody tr:hover {
            background: var(--table-hover);
            box-shadow: inset 3px 0 0 var(--accent);
        }

        .bukti-thumb {
            width: 56px;
            height: 56px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #bae6fd;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
            transition: transform 0.2s ease;
        }

        .bukti-thumb:hover {
            transform: scale(1.08);
        }

        .bukti-empty {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 9px;
            border-radius: 7px;
            background: #f1f5f9;
            color: #94a3b8;
            font-size: 0.76rem;
            font-weight: 600;
            border: 1px dashed #cbd5e1;
        }

        .order-pill {
            display: inline-block;
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.82rem;
            white-space: nowrap;
        }

        /* Tablet & Layar Menengah */
        @media (max-width: 1199.98px) {
            .main-content {
                padding: 22px 20px;
            }
            .card-custom {
                padding: 20px;
            }
        }

        /* Mobile & Tablet Offcanvas (<= 991.98px, selaras dengan index.php) */
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-content {
                padding: 16px 14px;
            }
            .refund-banner {
                padding: 18px 20px;
                border-radius: 12px;
            }
        }

        /* HP (<= 768px) */
        @media (max-width: 768px) {
            .main-content {
                padding: 14px 12px;
            }
            .refund-banner {
                padding: 16px;
                border-radius: 12px;
            }
            .count-pill {
                width: 100%;
                text-align: center;
            }
            .card-custom {
                padding: 16px 14px;
                border-radius: 12px;
            }
            .search-box {
                max-width: 100%;
                width: 100%;
            }
            .table-responsive {
                border: none;
                overflow-x: visible;
            }
            table.refund-table,
            table.refund-table thead,
            table.refund-table tbody,
            table.refund-table th,
            table.refund-table td,
            table.refund-table tr {
                display: block;
                width: 100%;
            }
            table.refund-table thead {
                display: none;
            }
            table.refund-table tbody tr.refund-row {
                background: #ffffff;
                border: 1px solid #bae6fd;
                border-left: 4px solid var(--accent);
                border-radius: 12px;
                padding: 12px 14px;
                margin-bottom: 14px;
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
            }
            table.refund-table tbody tr.refund-row:nth-child(even) {
                background: #f0f9ff;
            }
            table.refund-table tbody tr.refund-row td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed #cbd5e1;
                text-align: right;
            }
            table.refund-table tbody tr.refund-row td:last-child {
                border-bottom: none;
            }
            table.refund-table tbody tr.refund-row td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.75rem;
                text-transform: uppercase;
                color: #0369a1;
                text-align: left;
                flex-shrink: 0;
            }
            table.refund-table tbody tr.empty-row td::before,
            table.refund-table tbody tr.no-match-row td::before {
                display: none;
            }
        }

        /* HP Sangat Kecil (<= 420px) */
        @media (max-width: 420px) {
            .mobile-navbar { padding: 10px 14px; }
            table.refund-table tbody tr.refund-row td {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }
        }
    </style>
</head>
<body>

    <!-- TOP NAVBAR UNTUK MOBILE & TABLET -->
    <div class="mobile-navbar">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-light btn-sm px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-controls="sidebarOffcanvas" aria-label="Buka Menu Navigasi">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <span class="fw-bold fs-6 mb-0">Portal Admin</span>
        </div>
        <span class="badge bg-info text-dark fw-semibold">Portal Admin</span>
    </div>

    <!-- OFFCANVAS SIDEBAR -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" aria-labelledby="sidebarOffcanvasLabel" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <?php if (file_exists(__DIR__ . '/sidebar.php')) { include __DIR__ . '/sidebar.php'; } ?>
        </div>
    </div>

    <div class="app-container">
        <div class="desktop-sidebar">
            <?php if (file_exists(__DIR__ . '/sidebar.php')) { include __DIR__ . '/sidebar.php'; } ?>
        </div>

        <div class="main-wrapper">
            <div class="main-content">
                <div class="refund-banner">
                    <div>
                        <h1><i class="fas fa-undo-alt"></i> Manajemen Return & Refund</h1>
                    </div>
                    <span class="count-pill"><i class="fas fa-receipt me-1"></i> Total: <?= count($list_refund_admin); ?> Pengajuan</span>
                </div>

                <?php if (!empty($pesan)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars((string)$pesan); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="card card-custom">
                    <div class="toolbar-row">
                        <div>
                            <h5 class="fw-bold text-dark m-0"><i class="fas fa-list-alt text-primary me-2"></i>Daftar Pengajuan Komplain & Refund Pelanggan</h5>
                            <small id="refundSearchInfo" class="text-muted">Memuat data pengajuan...</small>
                        </div>
                        <div class="search-box">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" id="cariRefund" class="search-input" placeholder="Cari pemohon, ID pesanan, alasan, status..." autocomplete="off">
                            <button type="button" id="resetCariRefund" class="clear-search-btn" title="Hapus pencarian">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle refund-table" id="tabelRefund">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Pemohon</th>
                                    <th>ID Pesanan</th>
                                    <th>Bukti Foto</th>
                                    <th>Alasan Komplain</th>
                                    <th>Status & Catatan Admin</th>
                                    <th>Aksi CRUD</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($list_refund_admin)): ?>
                                    <tr class="empty-row"><td colspan="7" class="text-center text-muted py-4">Belum ada data pengajuan refund dari pelanggan.</td></tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($list_refund_admin as $r): ?>
                                        <?php
                                            $bukti_raw = '';
                                            foreach (['bukti_foto', 'foto_bukti', 'foto', 'gambar', 'bukti'] as $fcol) {
                                                if (!empty($r[$fcol])) {
                                                    $bukti_raw = trim((string)$r[$fcol]);
                                                    break;
                                                }
                                            }

                                            $bukti_url = '';
                                            if ($bukti_raw !== '') {
                                                if (preg_match('#^https?://#i', $bukti_raw) || strpos($bukti_raw, '../') === 0 || strpos($bukti_raw, '/') === 0) {
                                                    $bukti_url = $bukti_raw;
                                                } elseif (strpos($bukti_raw, 'uploads/') === 0) {
                                                    $bukti_url = '../' . $bukti_raw;
                                                } else {
                                                    $bukti_url = '../uploads/' . $bukti_raw;
                                                }
                                            }

                                            $bukti_html = $bukti_url !== ''
                                                ? "<a href='" . htmlspecialchars($bukti_url) . "' target='_blank' title='Lihat Bukti Foto Ukuran Penuh'><img src='" . htmlspecialchars($bukti_url) . "' class='bukti-thumb' alt='Bukti Refund #" . htmlspecialchars((string)($r['pesanan_id'] ?? $r['id'] ?? '')) . "'></a>"
                                                : "<span class='bukti-empty'><i class='far fa-image'></i> Tidak ada</span>";
                                        ?>
                                        <tr class="refund-row">
                                            <td data-label="No" class="fw-semibold text-secondary"><?= $no++; ?></td>
                                            <td data-label="Nama Pemohon"><b><?= htmlspecialchars((string)($r['nama'] ?? 'Pelanggan')); ?></b></td>
                                            <td data-label="ID Pesanan"><span class="order-pill">#<?= htmlspecialchars((string)($r['pesanan_id'] ?? '-')); ?></span></td>
                                            <td data-label="Bukti Foto"><?= $bukti_html; ?></td>
                                            <td data-label="Alasan Komplain"><?= htmlspecialchars((string)($r['alasan'] ?? '-')); ?></td>
                                            <td data-label="Status & Catatan">
                                                <?php 
                                                $st = (string)($r['status'] ?? 'Pending');
                                                if ($st === 'Disetujui') {
                                                    echo '<span class="badge bg-success mb-1">Disetujui</span>';
                                                } elseif ($st === 'Ditolak') {
                                                    echo '<span class="badge bg-danger mb-1">Ditolak</span>';
                                                } else {
                                                    echo '<span class="badge bg-warning text-dark mb-1">Pending</span>';
                                                }
                                                if (!empty($r['catatan_admin'])) {
                                                    echo '<div class="small text-muted fst-italic">Catatan: ' . htmlspecialchars((string)$r['catatan_admin']) . '</div>';
                                                }
                                                ?>
                                            </td>
                                            <td data-label="Aksi CRUD">
                                                <a href="refund.php?aksi=setujui&id=<?= intval($r['id'] ?? 0); ?>" class="btn btn-sm btn-success fw-bold mb-1" title="Setujui">
                                                    <i class="fas fa-check"></i>
                                                </a>
                                                <a href="refund.php?aksi=tolak&id=<?= intval($r['id'] ?? 0); ?>" class="btn btn-sm btn-danger fw-bold mb-1" title="Tolak">
                                                    <i class="fas fa-times"></i>
                                                </a>
                                                <button type="button" class="btn btn-sm btn-warning fw-bold mb-1 text-dark" data-bs-toggle="modal" data-bs-target="#editModal<?= intval($r['id'] ?? 0); ?>" title="Edit / Beri Catatan">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <a href="refund.php?hapus=<?= intval($r['id'] ?? 0); ?>" class="btn btn-sm btn-secondary fw-bold mb-1" onclick="return confirm('Yakin ingin menghapus data refund ini?');" title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>

                                        <!-- Modal Edit / Beri Alasan Penolakan -->
                                        <div class="modal fade" id="editModal<?= intval($r['id'] ?? 0); ?>" tabindex="-1">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content">
                                                    <form action="refund.php" method="POST">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title fw-bold">Kelola Pengajuan Refund #<?= intval($r['id'] ?? 0); ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <input type="hidden" name="id_refund" value="<?= intval($r['id'] ?? 0); ?>">
                                                            <?php if ($bukti_url !== ''): ?>
                                                                <div class="mb-3 text-center">
                                                                    <label class="form-label fw-bold small d-block text-start">Bukti Foto Komplain</label>
                                                                    <a href="<?= htmlspecialchars($bukti_url); ?>" target="_blank">
                                                                        <img src="<?= htmlspecialchars($bukti_url); ?>" alt="Bukti Foto" class="img-thumbnail" style="max-height: 180px; object-fit: cover;">
                                                                    </a>
                                                                </div>
                                                            <?php endif; ?>
                                                            <div class="mb-3">
                                                                <label class="form-label fw-bold small">Alasan Komplain Customer</label>
                                                                <textarea name="alasan" class="form-control" rows="2" required><?= htmlspecialchars((string)($r['alasan'] ?? '')); ?></textarea>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label fw-bold small">Status Refund</label>
                                                                <select name="status" class="form-select">
                                                                    <option value="Pending" <?= ($st == 'Pending') ? 'selected' : ''; ?>>Pending</option>
                                                                    <option value="Disetujui" <?= ($st == 'Disetujui') ? 'selected' : ''; ?>>Disetujui</option>
                                                                    <option value="Ditolak" <?= ($st == 'Ditolak') ? 'selected' : ''; ?>>Ditolak</option>
                                                                </select>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label fw-bold small">Catatan / Alasan dari Admin (Opsional jika ditolak)</label>
                                                                <textarea name="catatan_admin" class="form-control" rows="2" placeholder="Tuliskan alasan jika ditolak atau catatan tambahan..."><?= htmlspecialchars((string)($r['catatan_admin'] ?? '')); ?></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                                                            <button type="submit" name="update_refund" class="btn btn-primary btn-sm fw-bold">Simpan Perubahan</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    <tr id="noMatchRefund" class="no-match-row" style="display: none;">
                                        <td colspan="7" class="text-center text-muted py-4">Tidak ada pengajuan refund yang cocok dengan pencarian.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function() {
            const inputCari = document.getElementById('cariRefund');
            const btnReset = document.getElementById('resetCariRefund');
            const rows = document.querySelectorAll('#tabelRefund tbody tr.refund-row');
            const noMatch = document.getElementById('noMatchRefund');
            const infoText = document.getElementById('refundSearchInfo');
            const totalRows = rows.length;

            function filterRefund() {
                const q = inputCari ? inputCari.value.toLowerCase().trim() : '';
                if (btnReset) btnReset.style.display = q.length > 0 ? 'inline-flex' : 'none';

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
                        ? `Total ${totalRows} pengajuan refund`
                        : `Menampilkan ${cocok} dari ${totalRows} pengajuan untuk "${inputCari.value}"`;
                }
            }

            if (inputCari) inputCari.addEventListener('input', filterRefund);
            if (btnReset) {
                btnReset.addEventListener('click', function() {
                    inputCari.value = '';
                    filterRefund();
                    inputCari.focus();
                });
            }
            filterRefund();
        })();
    </script>
</body>
</html>