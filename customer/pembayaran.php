<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'customer') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$pesan = '';

$id_transaksi = isset($_GET['id_transaksi']) ? intval($_GET['id_transaksi']) : 0;

$trx = null;
if ($id_transaksi > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM transaksi WHERE id_transaksi = :id AND id_user = :user");
        $stmt->execute(['id' => $id_transaksi, 'user' => $user_id]);
        $trx = $stmt->fetch();
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger border-0 shadow-sm rounded-3'>Kesalahan: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

if (isset($_POST['konfirmasi_bayar'])) {
    $metode = $_POST['metode_pembayaran'] ?? 'Transfer Bank';
    $status_baru = 'Menunggu Verifikasi Pembayaran';
    $nama_file = null; // Variabel untuk menampung nama file bukti

    // Logika Otomatis Pembayaran COD vs Transfer
    if (strpos(strtolower($metode), 'cod') !== false || strpos(strtolower($metode), 'tempat') !== false) {
        // Jika COD, otomatis terverifikasi dan masuk status Diproses
        $status_baru = 'Diproses (COD - Bayar Saat Terima/Ambil)';
    } else {
        // Jika Transfer, simpan bukti pembayaran jika diunggah
        if (isset($_FILES['bukti_bayar']) && $_FILES['bukti_bayar']['error'] == 0) {
            $ext = pathinfo($_FILES['bukti_bayar']['name'], PATHINFO_EXTENSION);
            $nama_file = 'bukti_' . $id_transaksi . '_' . time() . '.' . $ext;
            $target_dir = "../assets/img/bukti/";

            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            move_uploaded_file($_FILES['bukti_bayar']['tmp_name'], $target_dir . $nama_file);
        }
        $status_baru = 'Menunggu Verifikasi Pembayaran';
    }

    try {
        // PERBAIKAN: Jika ada file bukti yang diunggah, simpan juga nama filenya ke kolom bukti_pembayaran di database
        if ($nama_file) {
            $stmt_bukti = $pdo->prepare("UPDATE transaksi SET bukti_pembayaran = :bukti WHERE id_transaksi = :id");
            $stmt_bukti->execute(['bukti' => $nama_file, 'id' => $id_transaksi]);
        }

        // Update status di tabel transaksi
        $stmt = $pdo->prepare("UPDATE transaksi SET status_cucian = :status WHERE id_transaksi = :id");
        $stmt->execute(['status' => $status_baru, 'id' => $id_transaksi]);

        header("Location: riwayat.php?status=bayar_sukses");
        exit();
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger border-0 shadow-sm rounded-3'>Gagal konfirmasi: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran - ACS Laundry</title>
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
        .pay-wrapper {
            max-width: 640px;
        }
        .hero-bayar {
            background: linear-gradient(135deg, #2563eb 0%, #7c3aed 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 24px 28px;
            box-shadow: 0 16px 32px -12px rgba(37, 99, 235, 0.45);
            position: relative;
            overflow: hidden;
        }
        .hero-bayar::after {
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
        .card-pay {
            border-radius: 20px;
            border: 1px solid #dbeafe;
            box-shadow: 0 14px 30px -10px rgba(30, 41, 59, 0.12);
            background: #ffffff;
        }
        .tagihan-box {
            background: linear-gradient(120deg, #eff6ff 0%, #f5f3ff 55%, #ecfdf5 100%);
            border: 1.5px solid #bfdbfe;
            border-left: 5px solid #2563eb;
            border-radius: 16px;
            padding: 16px 18px;
        }
        .rekening-box {
            background: linear-gradient(135deg, #f0f9ff 0%, #f0fdfa 100%);
            border: 1.5px solid #7dd3fc;
            border-left: 5px solid #0ea5e9;
            border-radius: 16px;
            padding: 16px 18px;
            color: #0f172a;
        }
        .rekening-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            background: #ffffff;
            border: 1px solid #e0f2fe;
            border-radius: 12px;
            padding: 10px 14px;
            margin-top: 10px;
        }
        .upload-box {
            background: #f8fafc;
            border: 1.5px dashed #93c5fd;
            border-radius: 14px;
            padding: 14px 16px;
        }
        .btn-bayar-glow {
            background: linear-gradient(135deg, #16a34a 0%, #0d9488 100%);
            border: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .btn-bayar-glow:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px -6px rgba(13, 148, 136, 0.55) !important;
        }
        @media (max-width: 576px) {
            .hero-bayar {
                padding: 20px;
                border-radius: 16px;
            }
            .card-pay {
                padding: 18px !important;
                border-radius: 16px;
            }
            .tagihan-box h3 {
                font-size: 1.45rem;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">🏢 ACS Laundry</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navBayar">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navBayar">
                <div class="navbar-nav ms-auto">
                    <a class="nav-link" href="index.php">Beranda</a>
                    <a class="nav-link" href="produk.php">Layanan</a>
                    <a class="nav-link" href="keranjang.php">Keranjang</a>
                    <a class="nav-link" href="riwayat.php">Lacak Status Cucian</a>
                    <a class="nav-link text-warning fw-semibold" href="../logout.php">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container pay-wrapper my-4">
        <div class="hero-bayar mb-4 text-center">
            <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                <i class="fas fa-shield-alt me-1"></i> Penyelesaian Transaksi
            </span>
            <h2 class="fw-bold mb-1">💳 Konfirmasi Pembayaran</h2>
            <p class="mb-0 text-white-50 small">Pilih metode pembayaran dan unggah bukti jika transfer.</p>
        </div>
        
        <?= $pesan; ?>

        <?php if ($trx): ?>
            <div class="card card-pay shadow-sm p-4">
                <div class="tagihan-box mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <span class="badge bg-primary-subtle text-primary fw-bold mb-1">ID Pesanan</span>
                        <h5 class="fw-bold mb-0 text-dark">#TRX-<?= $trx['id_transaksi']; ?></h5>
                    </div>
                    <div class="text-sm-end">
                        <span class="text-muted small d-block">Total yang Harus Dibayar:</span>
                        <h3 class="text-success fw-bold mb-0">Rp <?= number_format($trx['total_harga'], 0, ',', '.'); ?></h3>
                    </div>
                </div>

                <div class="rekening-box mb-4">
                    <div class="fw-bold text-primary small">
                        <i class="fas fa-university me-1"></i> Pilihan Pembayaran Transfer:
                    </div>
                    <div class="rekening-item">
                        <span class="small fw-semibold">
                            <span class="badge bg-primary me-1">BCA</span> <strong>123-456-7890</strong> a.n ACS Laundry
                        </span>
                    </div>
                    <div class="rekening-item">
                        <span class="small fw-semibold">
                            <span class="badge bg-info text-dark me-1">E-Wallet</span> DANA/OVO/GoPay: <strong>0812-3456-7890</strong>
                        </span>
                    </div>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-primary"><i class="fas fa-wallet me-1"></i>Pilih Metode Pembayaran</label>
                        <select name="metode_pembayaran" id="metodeSelect" class="form-select border-primary-subtle fw-semibold" required>
                            <option value="Transfer Bank BCA">Transfer Bank BCA</option>
                            <option value="DANA / OVO / GoPay">E-Wallet (DANA/OVO/GoPay)</option>
                            <option value="Bayar di Tempat (COD)">Bayar di Tempat (COD)</option>
                        </select>
                    </div>

                    <div class="mb-4 upload-box" id="uploadBuktiGroup">
                        <label class="form-label fw-bold" style="color: #0f766e;"><i class="fas fa-cloud-upload-alt me-1"></i>Upload Bukti Transfer</label>
                        <input type="file" name="bukti_bayar" class="form-control bg-white border-info-subtle" accept="image/*">
                        <small class="text-muted d-block mt-1">Format gambar: JPG, PNG, JPEG.</small>
                    </div>

                    <button type="submit" name="konfirmasi_bayar" class="btn btn-success btn-bayar-glow w-100 fw-bold py-2 rounded-3 shadow-sm">
                        <i class="fas fa-check-circle me-1"></i> Konfirmasi Pembayaran
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div class="card card-pay shadow-sm p-4 text-center">
                <i class="fas fa-receipt fa-2x text-primary opacity-75 mb-2"></i>
                <p class="text-muted mb-3">Pesanan tidak ditemukan atau belum dipilih.</p>
                <a href="keranjang.php" class="btn btn-primary fw-semibold px-4">Kembali ke Keranjang</a>
            </div>
        <?php endif; ?>
    </div>

    <script>
        const metodeSelect = document.getElementById('metodeSelect');
        const uploadBuktiGroup = document.getElementById('uploadBuktiGroup');

        metodeSelect.addEventListener('change', function() {
            if (this.value.includes('COD')) {
                uploadBuktiGroup.style.display = 'none';
            } else {
                uploadBuktiGroup.style.display = 'block';
            }
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>