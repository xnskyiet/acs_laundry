<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

$search = trim($_GET['search'] ?? '');
$transaksi = [];
$total_transaksi = 0;
$total_omzet = 0;
$menunggu_verifikasi = 0;
$db_error = '';

try {
    $cols_u = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $col_u_id = in_array('id', $cols_u) ? 'id' : 'id_user';

    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
    $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

    $rowsPelangganTrx = [];
    try {
        $colsPelT = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($colsPelT)) {
            $ordPelT = in_array('id_pelanggan', $colsPelT) ? " ORDER BY id_pelanggan DESC" : (in_array('id', $colsPelT) ? " ORDER BY id DESC" : "");
            $rowsPelangganTrx = $pdo->query("SELECT * FROM pelanggan{$ordPelT}")->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $ePelT) {
        $rowsPelangganTrx = [];
    }

    $stmt = $pdo->query("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} ORDER BY t.{$col_t_id} DESC");
    $semua_transaksi = $stmt->fetchAll();

    $walkInCounter = 0;
    foreach ($semua_transaksi as &$row_item) {
        $namaLangsung = trim((string)($row_item['nama_pelanggan'] ?? $row_item['nama'] ?? ''));
        $emailLangsung = trim((string)($row_item['email'] ?? ''));

        if ($namaLangsung !== '' && $namaLangsung !== '-') {
            $row_item['nama_tampil'] = $namaLangsung;
        } elseif ($emailLangsung !== '' && $emailLangsung !== '-') {
            $row_item['nama_tampil'] = $emailLangsung;
        } else {
            $namaWalkIn = '';
            $jenisTrx = trim((string)($row_item['jenis_pesanan'] ?? $row_item['jenis_layanan'] ?? $row_item['layanan'] ?? ''));
            $beratTrx = isset($row_item['berat']) && $row_item['berat'] !== '' ? (float)$row_item['berat'] : null;

            if (!empty($rowsPelangganTrx)) {
                if ($jenisTrx !== '') {
                    foreach ($rowsPelangganTrx as $rp) {
                        if (strcasecmp(trim((string)($rp['jenis_pesanan'] ?? $rp['layanan'] ?? '')), $jenisTrx) === 0) {
                            $namaWalkIn = trim((string)($rp['nama_pelanggan'] ?? $rp['nama'] ?? ''));
                            if ($namaWalkIn !== '') break;
                        }
                    }
                }
                if ($namaWalkIn === '' && $beratTrx !== null && $beratTrx > 0) {
                    foreach ($rowsPelangganTrx as $rp) {
                        if (isset($rp['berat']) && $rp['berat'] !== '' && (float)$rp['berat'] === $beratTrx) {
                            $namaWalkIn = trim((string)($rp['nama_pelanggan'] ?? $rp['nama'] ?? ''));
                            if ($namaWalkIn !== '') break;
                        }
                    }
                }
                if ($namaWalkIn === '' && isset($rowsPelangganTrx[$walkInCounter])) {
                    $namaWalkIn = trim((string)($rowsPelangganTrx[$walkInCounter]['nama_pelanggan'] ?? $rowsPelangganTrx[$walkInCounter]['nama'] ?? ''));
                }
                if ($namaWalkIn === '') {
                    $namaWalkIn = trim((string)($rowsPelangganTrx[0]['nama_pelanggan'] ?? $rowsPelangganTrx[0]['nama'] ?? ''));
                }
            }

            $uidVal = $row_item[$col_t_user] ?? $row_item['id_user'] ?? $row_item['user_id'] ?? '0';
            $row_item['nama_tampil'] = $namaWalkIn !== ''
                ? $namaWalkIn
                : (((string)$uidVal === '0' || $uidVal === '') ? 'Pelanggan Walk-In' : ('Pelanggan #' . $uidVal));
            $walkInCounter++;
        }
    }
    unset($row_item);

    // Hitung ringkasan keseluruhan data transaksi
    $total_transaksi = count($semua_transaksi);
    foreach ($semua_transaksi as $row_trx) {
        $nominal = (float) ($row_trx['total_harga'] ?? $row_trx['total'] ?? 0);
        $status_cek = strtolower($row_trx['status_cucian'] ?? $row_trx['status'] ?? '');
        $total_omzet += $nominal;
        if (strpos($status_cek, 'menunggu') !== false) {
            $menunggu_verifikasi++;
        }
    }

    // Filter hasil pencarian jika ada kata kunci
    if ($search !== '') {
        $keyword = strtolower(ltrim($search, '#'));
        $keyword_id = preg_replace('/^trx[-_\s]*/i', '', $keyword);

        foreach ($semua_transaksi as $row_trx) {
            $id_val = strtolower((string) ($row_trx['id_transaksi'] ?? $row_trx['id'] ?? ''));
            $kode_trx = 'trx-' . $id_val;
            $nama_val = strtolower((string) ($row_trx['nama_tampil'] ?? $row_trx['nama'] ?? ''));
            $email_val = strtolower((string) ($row_trx['email'] ?? ''));
            $status_val = strtolower((string) ($row_trx['status_cucian'] ?? $row_trx['status'] ?? ''));

            $cocok_id = ($keyword_id !== '' && (strpos($id_val, $keyword_id) !== false || strpos($kode_trx, $keyword) !== false));
            $cocok_nama = (strpos($nama_val, $keyword) !== false || strpos($email_val, $keyword) !== false);
            $cocok_status = (strpos($status_val, $keyword) !== false);

            if ($cocok_id || $cocok_nama || $cocok_status) {
                $transaksi[] = $row_trx;
            }
        }
    } else {
        $transaksi = $semua_transaksi;
    }
} catch (PDOException $e) {
    $db_error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Transaksi - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background: linear-gradient(135deg, #eef2ff 0%, #f1f5f9 55%, #fefce8 100%);
            min-height: 100vh;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .main-wrapper { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .main-content { flex: 1; min-width: 0; padding: 25px; overflow-x: auto; width: 100%; }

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

        .page-banner {
            background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 55%, #0891b2 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 24px -8px rgba(30, 58, 138, 0.35);
        }
        .stat-card {
            border: none;
            border-radius: 14px;
            color: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            transition: transform 0.2s ease;
        }
        .stat-card:hover { transform: translateY(-2px); }
        .stat-blue { background: linear-gradient(135deg, #2563eb, #3b82f6); }
        .stat-emerald { background: linear-gradient(135deg, #059669, #10b981); }
        .stat-amber { background: linear-gradient(135deg, #d97706, #f59e0b); }
        .card-custom {
            background: white;
            border-radius: 14px;
            border: 1px solid #dbeafe;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
        }
        .table thead th {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff;
            border: none;
            padding: 13px 14px;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            white-space: nowrap;
        }
        .table tbody tr:nth-child(even) { background-color: #f8faff; }
        .table tbody tr:hover { background-color: #eff6ff; }
        .trx-code-pill {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }
        .customer-pill {
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            padding: 4px 11px;
            border-radius: 999px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }
        .nominal-pill {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 4px 11px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-content { padding: 16px; }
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
                <div class="page-banner d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h3 class="fw-bold mb-1"><i class="fas fa-exchange-alt me-2"></i>Data Transaksi Pelanggan</h3>
                        <p class="mb-0 small opacity-90">Riwayat lengkap seluruh transaksi masuk, nominal pembayaran, dan statusnya</p>
                    </div>
                    <span class="badge bg-white text-primary px-3 py-2 rounded-pill shadow-sm fs-6">
                        <i class="fas fa-database me-1"></i> <?= $total_transaksi; ?> Total Data
                    </span>
                </div>

                <!-- Ringkasan Singkat Transaksi -->
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card stat-card stat-blue p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Total Transaksi</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $total_transaksi ?> <span class="fs-6 fw-normal opacity-90">Transaksi</span></div>
                                </div>
                                <i class="fas fa-receipt fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card stat-card stat-emerald p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Total Nominal Transaksi</div>
                                    <div class="fs-4 fw-bold mt-1">Rp <?= number_format($total_omzet, 0, ',', '.') ?></div>
                                </div>
                                <i class="fas fa-wallet fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card stat-card stat-amber p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Menunggu Verifikasi</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $menunggu_verifikasi ?> <span class="fs-6 fw-normal opacity-90">Transaksi</span></div>
                                </div>
                                <i class="fas fa-hourglass-half fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-custom p-4">
                    <!-- Form Pencarian Transaksi -->
                    <form method="GET" class="row g-2 mb-4">
                        <div class="col-md-6 col-lg-5">
                            <div class="input-group">
                                <span class="input-group-text bg-primary-subtle text-primary border-primary-subtle"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control border-primary-subtle" placeholder="Cari ID transaksi, pelanggan, status..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary fw-semibold shadow-sm"><i class="fas fa-search me-1"></i>Cari</button>
                        </div>
                        <?php if ($search !== ''): ?>
                        <div class="col-auto">
                            <a href="laporan_transaksi.php" class="btn btn-outline-secondary">Reset</a>
                        </div>
                        <?php endif; ?>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>ID Transaksi</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Tanggal Masuk</th>
                                    <th>Total Pembayaran</th>
                                    <th>Status Transaksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if (!empty($db_error)) {
                                    echo '<tr><td colspan="6" class="text-center text-danger">Gagal memuat transaksi: ' . htmlspecialchars($db_error) . '</td></tr>';
                                } elseif (count($transaksi) > 0) {
                                    $no = 1;
                                    foreach ($transaksi as $trx) {
                                        $id_trx = $trx['id_transaksi'] ?? $trx['id'];
                                        $status = $trx['status_cucian'] ?? $trx['status'] ?? 'Menunggu Pembayaran';
                                        $nama_pemesan = $trx['nama_tampil'] ?? $trx['nama'] ?? $trx['email'] ?? 'Pelanggan #' . ($trx['id_user'] ?? $trx['user_id']);
                                        $total = $trx['total_harga'] ?? $trx['total'] ?? 0;
                                        $tanggal = $trx['tanggal'] ?? $trx['created_at'] ?? date('Y-m-d');

                                        $status_lower = strtolower($status);
                                        if (strpos($status_lower, 'selesai') !== false || strpos($status_lower, 'lunas') !== false) {
                                            $badge_class = 'bg-success';
                                        } elseif (strpos($status_lower, 'menunggu') !== false) {
                                            $badge_class = 'bg-warning text-dark';
                                        } else {
                                            $badge_class = 'bg-primary';
                                        }

                                        echo "<tr>
                                                <td><span class='badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle'>" . $no++ . "</span></td>
                                                <td><span class='trx-code-pill'>#TRX-" . $id_trx . "</span></td>
                                                <td><span class='customer-pill'><i class='fas fa-user-circle'></i>" . htmlspecialchars($nama_pemesan) . "</span></td>
                                                <td><span class='badge bg-light text-secondary border'><i class='far fa-calendar-alt me-1'></i>" . $tanggal . "</span></td>
                                                <td><span class='nominal-pill'>Rp " . number_format($total, 0, ',', '.') . "</span></td>
                                                <td><span class='badge {$badge_class} px-3 py-2 rounded-pill shadow-sm'>" . htmlspecialchars($status) . "</span></td>
                                              </tr>";
                                    }
                                } else {
                                    $pesan_kosong = ($search !== '')
                                        ? 'Tidak ada transaksi yang cocok dengan pencarian "' . htmlspecialchars($search) . '".'
                                        : 'Belum ada riwayat transaksi.';
                                    echo '<tr><td colspan="6" class="text-center text-muted py-4">' . $pesan_kosong . '</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>