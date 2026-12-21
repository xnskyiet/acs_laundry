<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'customer') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$pesan_riwayat = '';

// Fitur Delete riwayat transaksi milik customer yang login
if (isset($_GET['hapus'])) {
    $id_hapus = intval($_GET['hapus']);
    if ($id_hapus > 0) {
        try {
            $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
            $col_pk = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';
            $col_usr = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';

            $stmtDel = $pdo->prepare("DELETE FROM transaksi WHERE `{$col_pk}` = :id AND `{$col_usr}` = :user");
            $stmtDel->execute(['id' => $id_hapus, 'user' => $user_id]);

            if ($stmtDel->rowCount() > 0) {
                $pesan_riwayat = "<div class='alert alert-warning alert-dismissible fade show border-0 shadow-sm rounded-3' role='alert'>
                                    <i class='fas fa-trash-alt me-1'></i> Riwayat pesanan <strong>#TRX-{$id_hapus}</strong> berhasil dihapus.
                                    <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                                  </div>";
            }
        } catch (PDOException $e) {
            $pesan_riwayat = "<div class='alert alert-danger border-0 shadow-sm rounded-3' role='alert'>
                                <i class='fas fa-exclamation-circle me-1'></i> Gagal menghapus riwayat: " . htmlspecialchars($e->getMessage()) . "
                              </div>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Cucian Saya - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: radial-gradient(circle at top left, #e0f2fe 0%, #f5f3ff 45%, #ecfdf5 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #0f172a;
        }
        .navbar-custom {
            background: linear-gradient(90deg, #0f172a 0%, #1d4ed8 60%, #0d9488 100%);
        }
        .hero-riwayat {
            background: linear-gradient(135deg, #2563eb 0%, #7c3aed 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 24px 28px;
            box-shadow: 0 16px 32px -12px rgba(37, 99, 235, 0.45);
            position: relative;
            overflow: hidden;
        }
        .hero-riwayat::after {
            content: "";
            position: absolute;
            right: -35px;
            top: -35px;
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.14);
            pointer-events: none;
        }
        .card-riwayat {
            border-radius: 20px;
            border: 1px solid #dbeafe;
            box-shadow: 0 14px 30px -10px rgba(30, 41, 59, 0.12);
            background: #ffffff;
        }
        .table-riwayat thead th {
            background: linear-gradient(180deg, #dbeafe 0%, #c7d2fe 100%);
            color: #1e3a8a;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 2px solid #818cf8;
            white-space: nowrap;
            padding: 13px 14px;
        }
        .table-riwayat tbody tr {
            transition: background-color 0.18s ease;
        }
        .table-riwayat tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .table-riwayat tbody tr:hover {
            background-color: #eef2ff;
        }
        .badge-no {
            background: linear-gradient(135deg, #2563eb 0%, #6366f1 100%);
            color: #ffffff;
            font-weight: 700;
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
        }
        .badge-trx {
            background-color: #ede9fe;
            color: #5b21b6;
            border: 1px solid #ddd6fe;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .badge-tgl {
            background-color: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .badge-biaya {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
            font-weight: 700;
            padding: 5px 11px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .bg-ungu-status {
            background-color: #7c3aed !important;
        }
        .bg-teal-status {
            background-color: #0d9488 !important;
        }
        @media (max-width: 576px) {
            .hero-riwayat {
                padding: 20px;
                border-radius: 16px;
            }
            .card-riwayat .card-body {
                padding: 16px;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">🏢 ACS Laundry</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navRiwayat">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navRiwayat">
                <div class="navbar-nav ms-auto">
                    <a class="nav-link" href="index.php">Beranda</a>
                    <a class="nav-link" href="produk.php">Layanan</a>
                    <a class="nav-link" href="keranjang.php">Keranjang</a>
                    <a class="nav-link active fw-semibold" href="riwayat.php">Lacak Status Cucian</a>
                    <a class="nav-link text-warning fw-semibold" href="../logout.php">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <div class="hero-riwayat mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                    <i class="fas fa-radar me-1"></i> Pelacakan Pesanan
                </span>
                <h2 class="fw-bold mb-1">📦 Status & Riwayat Cucian Saya</h2>
                <p class="mb-0 text-white-50">Pantau perkembangan cucian, total biaya, serta status pengerjaan secara langsung.</p>
            </div>
            <a href="produk.php" class="btn btn-light text-primary fw-bold px-3 py-2 rounded-3 shadow-sm">
                <i class="fas fa-plus-circle me-1"></i> Pesan Layanan Baru
            </a>
        </div>

        <?= $pesan_riwayat; ?>

        <?php if (isset($_GET['status']) && $_GET['status'] == 'bayar_sukses'): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3" role="alert">
                <i class="fas fa-check-circle me-1"></i> Pembayaran Anda berhasil dikonfirmasi! Tim ACS Laundry akan segera memproses cucian Anda.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card card-riwayat shadow-sm border-0">
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle table-riwayat mb-0">
                        <thead>
                            <tr>
                                <th style="width: 60px;">No</th>
                                <th>ID Pesanan</th>
                                <th>Tanggal Pesan</th>
                                <th>Total Biaya</th>
                                <th>Status Pengerjaan Cucian</th>
                                <th>Aksi / Refund</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $stmt = $pdo->prepare("SELECT * FROM transaksi WHERE id_user = :user ORDER BY id_transaksi DESC");
                                $stmt->execute(['user' => $user_id]);
                                $transaksi = $stmt->fetchAll();

                                if (count($transaksi) > 0) {
                                    $no = 1;
                                    foreach ($transaksi as $trx) {
                                        $status = $trx['status_cucian'] ?? $trx['status'] ?? 'Menunggu Pembayaran';
                                        $status_low = strtolower($status);

                                        // Indikator Warna & Ikon Badge Status Cucian
                                        $badge_color = 'warning text-dark';
                                        $badge_icon = 'fa-hourglass-half';

                                        if (strpos($status_low, 'selesai') !== false || strpos($status_low, 'lunas') !== false) {
                                            $badge_color = 'success text-white';
                                            $badge_icon = 'fa-check-circle';
                                        } elseif (strpos($status_low, 'kering') !== false) {
                                            $badge_color = 'info text-dark';
                                            $badge_icon = 'fa-wind';
                                        } elseif (strpos($status_low, 'setrika') !== false) {
                                            $badge_color = 'ungu-status text-white';
                                            $badge_icon = 'fa-shirt';
                                        } elseif (strpos($status_low, 'packing') !== false || strpos($status_low, 'siap') !== false) {
                                            $badge_color = 'teal-status text-white';
                                            $badge_icon = 'fa-box-open';
                                        } elseif (strpos($status_low, 'verifikasi') !== false) {
                                            $badge_color = 'info text-dark';
                                            $badge_icon = 'fa-magnifying-glass-dollar';
                                        } elseif (strpos($status_low, 'cuci') !== false || strpos($status_low, 'proses') !== false || strpos($status_low, 'cod') !== false) {
                                            $badge_color = 'primary text-white';
                                            $badge_icon = 'fa-soap';
                                        }

                                        $id_trx = $trx['id_transaksi'] ?? $trx['id'] ?? $no;

                                        echo "<tr>
                                                <td><span class='badge-no'>" . $no++ . "</span></td>
                                                <td><span class='badge-trx'><i class='fas fa-receipt me-1'></i>#TRX-" . $id_trx . "</span></td>
                                                <td><span class='badge-tgl'><i class='far fa-calendar-alt me-1'></i>" . ($trx['tanggal'] ?? date('Y-m-d')) . "</span></td>
                                                <td><span class='badge-biaya'>Rp " . number_format($trx['total_harga'] ?? $trx['total'] ?? 0, 0, ',', '.') . "</span></td>
                                                <td><span class='badge bg-$badge_color px-3 py-2 rounded-pill shadow-sm d-inline-flex align-items-center gap-1'><i class='fas $badge_icon'></i>" . htmlspecialchars($status) . "</span></td>
                                                <td>
                                                    <div class='d-flex align-items-center gap-1 flex-wrap'>";
                                                
                                        if (strpos(strtolower($status), 'selesai') !== false || strpos(strtolower($status), 'siap') !== false) {
                                            echo "<a href='refund.php?id=$id_trx' class='btn btn-sm btn-warning text-dark fw-bold shadow-sm'>
                                                    <i class='fas fa-undo-alt me-1'></i> Ajukan Refund
                                                  </a>";
                                        }

                                        echo "<a href='riwayat.php?hapus=" . urlencode((string)$id_trx) . "' class='btn btn-sm btn-danger fw-bold shadow-sm' onclick=\"return confirm('Hapus riwayat pesanan #TRX-{$id_trx}?');\">
                                                <i class='fas fa-trash'></i> Delete
                                              </a>";

                                        echo "      </div>
                                                  </td>
                                              </tr>";
                                    }
                                } else {
                                    echo '<tr><td colspan="6" class="text-center text-muted py-5"><i class="fas fa-box-open fa-2x mb-2 d-block text-primary opacity-75"></i>Belum ada riwayat pesanan atau cucian aktif.</td></tr>';
                                }
                            } catch (PDOException $e) {
                                echo '<tr><td colspan="6" class="text-center text-danger">Gagal memuat riwayat status cucian.</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>