<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

$pesan = '';

// Proses Tambah Transaksi (CRUD)
if (isset($_POST['simpan_transaksi'])) {
    $id_user = intval($_POST['id_user']);
    $total_harga = floatval($_POST['total_harga']);
    $status_pembayaran = $_POST['status_pembayaran'];
    
    if ($status_pembayaran == 'Lunas') {
        $status_cucian = 'Sedang Dicuci / Diproses (Lunas)';
    } elseif ($status_pembayaran == 'DP') {
        $status_cucian = 'Sedang Dicuci / Diproses (DP)';
    } else {
        $status_cucian = 'Menunggu Pembayaran';
    }

    try {
        $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
        $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
        
        $stmt = $pdo->prepare("INSERT INTO transaksi ({$col_t_user}, total_harga, status_cucian) VALUES (:user, :total, :status)");
        $stmt->execute([
            'user' => $id_user,
            'total' => $total_harga,
            'status' => $status_cucian
        ]);
        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2'><small><i class='fas fa-check-circle me-1'></i> Transaksi baru berhasil ditambahkan!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal tambah: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// Proses Hapus Transaksi (CRUD)
if (isset($_POST['hapus_transaksi'])) {
    $id_transaksi = intval($_POST['id_transaksi']);
    try {
        $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
        $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';
        
        $stmt = $pdo->prepare("DELETE FROM transaksi WHERE {$col_t_id} = :id");
        $stmt->execute(['id' => $id_transaksi]);
        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2'><small><i class='fas fa-check-circle me-1'></i> Transaksi #TRX-$id_transaksi berhasil dihapus!</small><button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button></div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal hapus: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// Verifikasi / Update Status Pembayaran oleh Admin
if (isset($_POST['update_status'])) {
    $id_transaksi = intval($_POST['id_transaksi']);
    $status_pembayaran = $_POST['status_pembayaran']; 
    
    if ($status_pembayaran == 'Lunas') {
        $status_cucian = 'Sedang Dicuci / Diproses (Lunas)';
    } elseif ($status_pembayaran == 'DP') {
        $status_cucian = 'Sedang Dicuci / Diproses (DP)';
    } else {
        $status_cucian = 'Menunggu Pembayaran';
    }

    try {
        $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
        $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';
        
        $stmt = $pdo->prepare("UPDATE transaksi SET status_cucian = :status_cucian WHERE {$col_t_id} = :id");
        $stmt->execute([
            'status_cucian' => $status_cucian,
            'id' => $id_transaksi
        ]);
        
        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2'>
                    <small><i class='fas fa-check-circle me-1'></i> Pembayaran #TRX-$id_transaksi berhasil diubah menjadi <strong>$status_pembayaran</strong>!</small>
                    <button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button>
                  </div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal verifikasi: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pembayaran - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background: linear-gradient(135deg, #eef2ff 0%, #f1f5f9 50%, #e0f2fe 100%);
            min-height: 100vh;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .main-wrapper { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        .main-content { flex: 1; min-width: 0; padding: 25px; overflow-x: hidden; width: 100%; }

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
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 24px -8px rgba(29, 78, 216, 0.35);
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
        .stat-teal { background: linear-gradient(135deg, #0d9488, #14b8a6); }
        .stat-amber { background: linear-gradient(135deg, #d97706, #f59e0b); }
        .card-custom {
            background: white;
            border-radius: 14px;
            border: 1px solid #dbeafe;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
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
        .trx-code-badge {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            padding: 5px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }
        .customer-pill {
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            padding: 5px 11px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.86rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .nominal-pill {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 5px 11px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }

        /* Responsif Layar Menengah & Tablet */
        @media (max-width: 1199.98px) {
            .main-content { padding: 20px; }
        }

        /* Responsif Mobile & Tablet (<= 991.98px) */
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-content { padding: 16px 14px; }
            .page-banner { padding: 18px; border-radius: 12px; }
        }

        /* Responsif HP (<= 768px) - Tabel menjadi kartu berlabel */
        @media (max-width: 768px) {
            .main-content { padding: 14px 12px; }
            .page-banner { padding: 16px; }
            .page-banner h3 { font-size: 1.25rem; }
            .page-banner .btn { width: 100%; justify-content: center; }
            .stat-card h4 { font-size: 1.15rem; }
            .card-custom.p-4 { padding: 14px !important; border-radius: 12px; }

            .table-responsive { overflow-x: visible; }
            .table,
            .table thead,
            .table tbody,
            .table th,
            .table td,
            .table tr {
                display: block;
                width: 100%;
            }
            .table thead { display: none; }
            .table tbody tr {
                background: #ffffff;
                border: 1px solid #bfdbfe;
                border-left: 4px solid #0284c7;
                border-radius: 12px;
                padding: 10px 14px;
                margin-bottom: 12px;
                box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            }
            .table tbody tr:nth-child(even) { background-color: #f8faff; }
            .table tbody tr:hover { background-color: #eff6ff; }
            .table tbody td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed #cbd5e1;
                text-align: right;
            }
            .table tbody td:last-child { border-bottom: none; }
            .table tbody td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.74rem;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #1e3a8a;
                text-align: left;
                flex-shrink: 0;
            }
            .customer-pill {
                justify-content: flex-end;
                white-space: normal;
                word-break: break-word;
            }
        }

        /* Responsif HP Sangat Kecil (<= 420px) */
        @media (max-width: 420px) {
            .mobile-navbar { padding: 10px 14px; }
            .table tbody td {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }
            .customer-pill { justify-content: flex-start; }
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
                        <h3 class="fw-bold m-0"><i class="fas fa-wallet me-2"></i>Manajemen Pembayaran</h3>
                        <p class="mb-0 small opacity-90 mt-1">Pantau, verifikasi, dan kelola pembayaran pelanggan online maupun walk-in</p>
                    </div>
                    <button type='button' class='btn btn-light text-primary btn-sm fw-bold px-3 py-2 shadow-sm d-inline-flex align-items-center' data-bs-toggle='modal' data-bs-target='#modalTambahTransaksi'>
                        <i class='fas fa-plus-circle me-1'></i> Tambah Transaksi
                    </button>
                </div>
                
                <?= $pesan; ?>

                <!-- Modal Tambah Transaksi -->
                <div class='modal fade' id='modalTambahTransaksi' tabindex='-1' aria-hidden='true'>
                    <div class='modal-dialog modal-dialog-centered'>
                        <form method='POST' class='w-100'>
                            <div class='modal-content'>
                                <div class='modal-header'>
                                    <h5 class='modal-title'>Tambah Data Transaksi Baru</h5>
                                    <button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='Close'></button>
                                </div>
                                <div class='modal-body text-start'>
                                    <div class='mb-3'>
                                        <label class='form-label fw-bold'>ID Pelanggan (User ID):</label>
                                        <input type='number' name='id_user' class='form-control' placeholder='Contoh: 1' required>
                                    </div>
                                    <div class='mb-3'>
                                        <label class='form-label fw-bold'>Total Tagihan (Rp):</label>
                                        <input type='number' name='total_harga' class='form-control' placeholder='Contoh: 50000' required>
                                    </div>
                                    <div class='mb-3'>
                                        <label class='form-label fw-bold'>Status Pembayaran Awal:</label>
                                        <select name='status_pembayaran' class='form-select' required>
                                            <option value='Belum Lunas'>Belum Lunas / Menunggu</option>
                                            <option value='DP'>DP (Down Payment)</option>
                                            <option value='Lunas'>Lunas</option>
                                        </select>
                                    </div>
                                </div>
                                <div class='modal-footer'>
                                    <button type='button' class='btn btn-secondary btn-sm' data-bs-dismiss='modal'>Batal</button>
                                    <button type='submit' name='simpan_transaksi' class='btn btn-success btn-sm'>Simpan Transaksi</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <?php
                $transaksi = [];
                $total_nominal_all = 0;
                $total_lunas_all = 0;
                try {
                    $cols_u = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
                    $col_u_id = in_array('id', $cols_u) ? 'id' : 'id_user';

                    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
                    $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
                    $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

                    $rowsPelanggan = [];
                    try {
                        $rowsPelanggan = $pdo->query("SELECT * FROM pelanggan ORDER BY id_pelanggan DESC")->fetchAll(PDO::FETCH_ASSOC);
                    } catch (PDOException $ePel) {
                        $rowsPelanggan = [];
                    }

                    $stmt = $pdo->query("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} ORDER BY t.{$col_t_id} DESC");
                    $transaksi = $stmt->fetchAll();

                    foreach ($transaksi as $tRow) {
                        $nomRow = (float)($tRow['total_harga'] ?? $tRow['total'] ?? 0);
                        $stRow = (string)($tRow['status_cucian'] ?? $tRow['status'] ?? '');
                        $total_nominal_all += $nomRow;
                        if (stripos($stRow, 'lunas') !== false) {
                            $total_lunas_all += $nomRow;
                        }
                    }
                } catch (PDOException $ePre) {
                    $transaksi = [];
                }
                ?>

                <div class="row g-3 mb-4">
                    <div class="col-12 col-sm-6 col-md-4">
                        <div class="card stat-card stat-blue p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Total Transaksi</div>
                                    <h4 class="fw-bold mb-0 mt-1"><?= count($transaksi); ?> Pesanan</h4>
                                </div>
                                <i class="fas fa-receipt fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-md-4">
                        <div class="card stat-card stat-teal p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Nominal Lunas</div>
                                    <h4 class="fw-bold mb-0 mt-1">Rp <?= number_format($total_lunas_all, 0, ',', '.'); ?></h4>
                                </div>
                                <i class="fas fa-check-circle fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="card stat-card stat-amber p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Akumulasi Tagihan</div>
                                    <h4 class="fw-bold mb-0 mt-1">Rp <?= number_format($total_nominal_all, 0, ',', '.'); ?></h4>
                                </div>
                                <i class="fas fa-coins fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-custom p-4">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>ID Pesanan</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Total Tagihan</th>
                                    <th>Bukti Pembayaran</th>
                                    <th>Status Pembayaran</th>
                                    <th>Aksi Verifikasi Admin</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                try {
                                    if (count($transaksi) > 0) {
                                        $no = 1;
                                        foreach ($transaksi as $trx) {
                                            $id_trx = $trx['id_transaksi'] ?? $trx['id'];
                                            $status = $trx['status_cucian'] ?? $trx['status'] ?? 'Menunggu Pembayaran';
                                            $nama_pemesan = $trx['nama'] ?? $trx['email'] ?? '';

                                            if (trim((string)$nama_pemesan) === '' && !empty($rowsPelanggan)) {
                                                $jenisTrx = trim((string)($trx['jenis_pesanan'] ?? ''));
                                                $beratTrx = isset($trx['berat']) ? (float)$trx['berat'] : null;

                                                if ($jenisTrx !== '') {
                                                    foreach ($rowsPelanggan as $rp) {
                                                        if (trim((string)($rp['jenis_pesanan'] ?? '')) === $jenisTrx) {
                                                            $nama_pemesan = $rp['nama_pelanggan'] ?? $rp['email'] ?? '';
                                                            break;
                                                        }
                                                    }
                                                }
                                                if (trim((string)$nama_pemesan) === '' && $beratTrx !== null && $beratTrx > 0) {
                                                    foreach ($rowsPelanggan as $rp) {
                                                        if (isset($rp['berat']) && (float)$rp['berat'] === $beratTrx) {
                                                            $nama_pemesan = $rp['nama_pelanggan'] ?? $rp['email'] ?? '';
                                                            break;
                                                        }
                                                    }
                                                }
                                                if (trim((string)$nama_pemesan) === '') {
                                                    $nama_pemesan = $rowsPelanggan[0]['nama_pelanggan'] ?? ('Pelanggan #' . ($trx['id_user'] ?? $trx['user_id']));
                                                }
                                            } elseif (trim((string)$nama_pemesan) === '') {
                                                $nama_pemesan = 'Pelanggan #' . ($trx['id_user'] ?? $trx['user_id']);
                                            }

                                            $total = $trx['total_harga'] ?? $trx['total'] ?? 0;

                                            $bukti = $trx['bukti_pembayaran'] ?? '';

                                            $badge_color = 'warning';
                                            if (stripos($status, 'lunas') !== false) $badge_color = 'success';
                                            elseif (stripos($status, 'dp') !== false) $badge_color = 'info';
                                            elseif (stripos($status, 'dicuci') !== false || stripos($status, 'proses') !== false) $badge_color = 'primary';
                                            elseif (stripos($status, 'selesai') !== false) $badge_color = 'success';

                                            echo "<tr>
                                                    <td data-label='No'><span class='badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-2 py-1'>" . $no++ . "</span></td>
                                                    <td data-label='ID Pesanan'><span class='trx-code-badge'>#TRX-" . $id_trx . "</span></td>
                                                    <td data-label='Nama Pelanggan'><span class='customer-pill'><i class='fas fa-user-circle'></i>" . htmlspecialchars($nama_pemesan) . "</span></td>
                                                    <td data-label='Total Tagihan'><span class='nominal-pill'>Rp " . number_format($total, 0, ',', '.') . "</span></td>
                                                    <td data-label='Bukti Pembayaran'>";

                                            if (!empty($bukti)) {
                                                // Pengecekan multi-lokasi otomatis agar file pasti ketemu di folder manapun
                                                if (file_exists('../assets/bukti/' . $bukti)) {
                                                    $path_bukti = '../assets/bukti/' . $bukti;
                                                } elseif (file_exists('../assets/img/bukti/' . $bukti)) {
                                                    $path_bukti = '../assets/img/bukti/' . $bukti;
                                                } elseif (file_exists('../assets/img/' . $bukti)) {
                                                    $path_bukti = '../assets/img/' . $bukti;
                                                } elseif (file_exists('../uploads/' . $bukti)) {
                                                    $path_bukti = '../uploads/' . $bukti;
                                                } else {
                                                    // Pilihan default jika tidak ditemukan di direktori lokal
                                                    $path_bukti = '../assets/bukti/' . $bukti;
                                                }

                                                echo "<button type='button' class='btn btn-sm btn-info text-white fw-bold shadow-sm' data-bs-toggle='modal' data-bs-target='#modalBukti" . $id_trx . "'>
                                                        <i class='fas fa-image me-1'></i> Lihat Bukti
                                                      </button>

                                                      <!-- Modal Lihat Bukti -->
                                                      <div class='modal fade' id='modalBukti" . $id_trx . "' tabindex='-1' aria-hidden='true'>
                                                          <div class='modal-dialog modal-dialog-centered'>
                                                              <div class='modal-content'>
                                                                  <div class='modal-header'>
                                                                      <h5 class='modal-title'>Bukti Pembayaran #TRX-" . $id_trx . "</h5>
                                                                      <button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='Close'></button>
                                                                  </div>
                                                                  <div class='modal-body text-center'>
                                                                      <img src='" . htmlspecialchars($path_bukti) . "' alt='Bukti Pembayaran' class='img-fluid rounded border' style='max-height: 450px;'>
                                                                  </div>
                                                                  <div class='modal-footer'>
                                                                      <a href='" . htmlspecialchars($path_bukti) . "' target='_blank' class='btn btn-sm btn-secondary'><i class='fas fa-external-link-alt me-1'></i> Buka di Tab Baru</a>
                                                                      <button type='button' class='btn btn-sm btn-dark' data-bs-dismiss='modal'>Tutup</button>
                                                                  </div>
                                                              </div>
                                                          </div>
                                                      </div>";
                                            } else {
                                                echo "<span class='badge bg-secondary-subtle text-secondary border px-2 py-1'><i class='fas fa-clock me-1'></i>Belum Upload</span>";
                                            }

                                            echo "</td>
                                                    <td data-label='Status Pembayaran'><span class='badge bg-$badge_color px-3 py-2 rounded-pill shadow-sm'>" . htmlspecialchars($status) . "</span></td>
                                                    <td data-label='Aksi Verifikasi Admin'>
                                                        <div class='d-inline-flex flex-wrap gap-1 justify-content-end'>
                                                            <button type='button' class='btn btn-primary btn-sm fw-bold shadow-sm' data-bs-toggle='modal' data-bs-target='#modalVerifikasi" . $id_trx . "'>
                                                                <i class='fas fa-edit me-1'></i> Verifikasi
                                                            </button>
                                                            <button type='button' class='btn btn-danger btn-sm fw-bold shadow-sm' data-bs-toggle='modal' data-bs-target='#modalHapus" . $id_trx . "'>
                                                                <i class='fas fa-trash'></i>
                                                            </button>
                                                        </div>

                                                        <!-- Modal Verifikasi -->
                                                        <div class='modal fade' id='modalVerifikasi" . $id_trx . "' tabindex='-1' aria-hidden='true'>
                                                            <div class='modal-dialog modal-dialog-centered'>
                                                                <form method='POST' class='w-100'>
                                                                    <div class='modal-content'>
                                                                        <div class='modal-header'>
                                                                            <h5 class='modal-title'>Ubah Status Pembayaran #TRX-" . $id_trx . "</h5>
                                                                            <button type='button' class='btn-close' data-bs-dismiss='modal' aria-label='Close'></button>
                                                                        </div>
                                                                        <div class='modal-body text-start'>
                                                                            <input type='hidden' name='id_transaksi' value='" . $id_trx . "'>
                                                                            <div class='mb-3'>
                                                                                <label class='form-label fw-bold'>Pilih Status Pembayaran:</label>
                                                                                <select name='status_pembayaran' class='form-select' required>
                                                                                    <option value='Lunas'>Lunas</option>
                                                                                    <option value='DP'>DP (Down Payment)</option>
                                                                                    <option value='Belum Lunas'>Belum Lunas / Menunggu</option>
                                                                                </select>
                                                                            </div>
                                                                        </div>
                                                                        <div class='modal-footer'>
                                                                            <button type='button' class='btn btn-secondary btn-sm' data-bs-dismiss='modal'>Batal</button>
                                                                            <button type='submit' name='update_status' class='btn btn-success btn-sm'>Simpan Perubahan</button>
                                                                        </div>
                                                                    </div>
                                                                </form>
                                                            </div>
                                                        </div>

                                                        <!-- Modal Hapus -->
                                                        <div class='modal fade' id='modalHapus" . $id_trx . "' tabindex='-1' aria-hidden='true'>
                                                            <div class='modal-dialog modal-dialog-centered'>
                                                                <form method='POST' class='w-100'>
                                                                    <div class='modal-content'>
                                                                        <div class='modal-header bg-danger text-white'>
                                                                            <h5 class='modal-title'>Konfirmasi Hapus Transaksi #TRX-" . $id_trx . "</h5>
                                                                            <button type='button' class='btn-close btn-close-white' data-bs-dismiss='modal' aria-label='Close'></button>
                                                                        </div>
                                                                        <div class='modal-body text-start'>
                                                                            <input type='hidden' name='id_transaksi' value='" . $id_trx . "'>
                                                                            <p class='mb-0'>Apakah Anda yakin ingin menghapus data transaksi ini secara permanen?</p>
                                                                        </div>
                                                                        <div class='modal-footer'>
                                                                            <button type='button' class='btn btn-secondary btn-sm' data-bs-dismiss='modal'>Batal</button>
                                                                            <button type='submit' name='hapus_transaksi' class='btn btn-danger btn-sm'>Ya, Hapus</button>
                                                                        </div>
                                                                    </div>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </td>
                                                  </tr>";
                                        }
                                    } else {
                                        echo '<tr><td colspan="7" class="text-center text-muted py-4">Belum ada pesanan / transaksi pembayaran masuk.</td></tr>';
                                    }
                                } catch (PDOException $e) {
                                    echo '<tr><td colspan="7" class="text-center text-danger">Gagal membaca pembayaran: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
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