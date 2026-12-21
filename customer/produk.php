<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'customer') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user']['id'];
$pesan = '';

// Helper deteksi satuan layanan secara jelas (sepatu -> Pasang, dll.)
function getSatuanLayananCustomer(string $namaLayanan, string $kategoriDb = ''): string {
    $low = strtolower(trim($namaLayanan . ' ' . $kategoriDb));
    if ($low === '') {
        return 'Pcs';
    }

    if (strpos($low, 'sepatu') !== false || strpos($low, 'sandal') !== false || strpos($low, 'pasang') !== false) {
        return 'Pasang';
    }
    if (strpos($low, 'sprei') !== false || strpos($low, 'selimut') !== false || strpos($low, 'helai') !== false) {
        return 'Helai';
    }
    if (strpos($low, 'bed cover') !== false || strpos($low, 'jas') !== false || strpos($low, 'set') !== false) {
        return 'Set';
    }
    if (strpos($low, 'kiloan') !== false || strpos($low, 'reguler') !== false || strpos($low, 'express') !== false || strpos($low, 'kilo') !== false || preg_match('/\bkg\b/', $low) === 1) {
        return 'Kg';
    }

    return 'Pcs';
}

// Helper sinkronisasi data customer ke tabel `pelanggan` agar online & walk-in sama-sama masuk
function sinkronkanPelangganKeDb(PDO $pdo, array $sessionUser, string $jenisPesanan = ''): void {
    try {
        $colsPelanggan = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($colsPelanggan)) {
            return;
        }

        $namaUser = trim((string)($sessionUser['nama'] ?? $sessionUser['nama_pelanggan'] ?? $sessionUser['nama_lengkap'] ?? ''));
        $emailUser = trim((string)($sessionUser['email'] ?? ''));
        $telpUser = trim((string)($sessionUser['telepon'] ?? $sessionUser['no_telp'] ?? $sessionUser['no_hp'] ?? ''));
        $alamatUser = trim((string)($sessionUser['alamat'] ?? ''));

        // Coba lengkapi dari tabel users jika ada kolom yang belum ada di session
        try {
            $colsUsers = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
            $colUId = in_array('id', $colsUsers) ? 'id' : (in_array('id_user', $colsUsers) ? 'id_user' : '');
            if ($colUId !== '' && !empty($sessionUser['id'])) {
                $stmtU = $pdo->prepare("SELECT * FROM users WHERE {$colUId} = :uid LIMIT 1");
                $stmtU->execute(['uid' => $sessionUser['id']]);
                if ($rowU = $stmtU->fetch(PDO::FETCH_ASSOC)) {
                    if ($namaUser === '') {
                        $namaUser = trim((string)($rowU['nama'] ?? $rowU['nama_pelanggan'] ?? $rowU['nama_lengkap'] ?? ''));
                    }
                    if ($emailUser === '') {
                        $emailUser = trim((string)($rowU['email'] ?? ''));
                    }
                    if ($telpUser === '') {
                        $telpUser = trim((string)($rowU['telepon'] ?? $rowU['no_telp'] ?? $rowU['no_hp'] ?? ''));
                    }
                    if ($alamatUser === '') {
                        $alamatUser = trim((string)($rowU['alamat'] ?? ''));
                    }
                }
            }
        } catch (PDOException $eU) {
            // Abaikan jika gagal membaca users
        }

        if ($namaUser === '' && $emailUser === '') {
            return;
        }
        if ($namaUser === '') {
            $namaUser = $emailUser;
        }

        // Cek apakah pelanggan sudah ada berdasarkan email atau nama_pelanggan
        $existingPelanggan = null;
        if ($emailUser !== '' && in_array('email', $colsPelanggan)) {
            $stmtCek = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(email) = LOWER(:email) LIMIT 1");
            $stmtCek->execute(['email' => $emailUser]);
            $existingPelanggan = $stmtCek->fetch(PDO::FETCH_ASSOC);
        }
        if (!$existingPelanggan && $namaUser !== '' && in_array('nama_pelanggan', $colsPelanggan)) {
            $stmtCekNama = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(nama_pelanggan) = LOWER(:nama) LIMIT 1");
            $stmtCekNama->execute(['nama' => $namaUser]);
            $existingPelanggan = $stmtCekNama->fetch(PDO::FETCH_ASSOC);
        }

        $colPk = in_array('id_pelanggan', $colsPelanggan) ? 'id_pelanggan' : (in_array('id', $colsPelanggan) ? 'id' : '');

        if ($existingPelanggan && $colPk !== '') {
            $updates = [];
            $params = ['id' => $existingPelanggan[$colPk]];

            if ($namaUser !== '' && in_array('nama_pelanggan', $colsPelanggan) && empty($existingPelanggan['nama_pelanggan'])) {
                $updates[] = "nama_pelanggan = :nama";
                $params['nama'] = $namaUser;
            }
            if ($emailUser !== '' && in_array('email', $colsPelanggan) && empty($existingPelanggan['email'])) {
                $updates[] = "email = :email";
                $params['email'] = $emailUser;
            }
            if ($telpUser !== '' && in_array('telepon', $colsPelanggan)) {
                $updates[] = "telepon = :telepon";
                $params['telepon'] = $telpUser;
            } elseif ($telpUser !== '' && in_array('no_telp', $colsPelanggan)) {
                $updates[] = "no_telp = :telepon";
                $params['telepon'] = $telpUser;
            }
            if ($alamatUser !== '' && in_array('alamat', $colsPelanggan)) {
                $updates[] = "alamat = :alamat";
                $params['alamat'] = $alamatUser;
            }
            if ($jenisPesanan !== '' && in_array('jenis_pesanan', $colsPelanggan)) {
                $updates[] = "jenis_pesanan = :jenis";
                $params['jenis'] = $jenisPesanan;
            } elseif ($jenisPesanan !== '' && in_array('layanan', $colsPelanggan)) {
                $updates[] = "layanan = :jenis";
                $params['jenis'] = $jenisPesanan;
            }

            if (!empty($updates)) {
                $sqlUpd = "UPDATE pelanggan SET " . implode(', ', $updates) . " WHERE {$colPk} = :id";
                $stmtUpd = $pdo->prepare($sqlUpd);
                $stmtUpd->execute($params);
            }
        } else {
            $insertCols = [];
            $insertVals = [];
            $params = [];

            if (in_array('nama_pelanggan', $colsPelanggan)) {
                $insertCols[] = 'nama_pelanggan';
                $insertVals[] = ':nama';
                $params['nama'] = $namaUser;
            }
            if (in_array('email', $colsPelanggan)) {
                $insertCols[] = 'email';
                $insertVals[] = ':email';
                $params['email'] = $emailUser !== '' ? $emailUser : '-';
            }
            if (in_array('telepon', $colsPelanggan)) {
                $insertCols[] = 'telepon';
                $insertVals[] = ':telepon';
                $params['telepon'] = $telpUser !== '' ? $telpUser : '-';
            } elseif (in_array('no_telp', $colsPelanggan)) {
                $insertCols[] = 'no_telp';
                $insertVals[] = ':telepon';
                $params['telepon'] = $telpUser !== '' ? $telpUser : '-';
            }
            if (in_array('alamat', $colsPelanggan)) {
                $insertCols[] = 'alamat';
                $insertVals[] = ':alamat';
                $params['alamat'] = $alamatUser !== '' ? $alamatUser : '-';
            }
            if ($jenisPesanan !== '') {
                if (in_array('jenis_pesanan', $colsPelanggan)) {
                    $insertCols[] = 'jenis_pesanan';
                    $insertVals[] = ':jenis';
                    $params['jenis'] = $jenisPesanan;
                } elseif (in_array('layanan', $colsPelanggan)) {
                    $insertCols[] = 'layanan';
                    $insertVals[] = ':jenis';
                    $params['jenis'] = $jenisPesanan;
                }
            }

            if (!empty($insertCols)) {
                $sqlIns = "INSERT INTO pelanggan (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertVals) . ")";
                $stmtIns = $pdo->prepare($sqlIns);
                $stmtIns->execute($params);
            }
        }
    } catch (PDOException $eSync) {
        // Abaikan agar tidak menghambat proses utama keranjang
    }
}

if (isset($_POST['tambah_keranjang'])) {
    $id_produk = intval($_POST['id_produk']);
    $jumlah_item = isset($_POST['jumlah_item']) ? max(0, intval($_POST['jumlah_item'])) : 0;
    $berat_kg = isset($_POST['berat_kg']) ? max(0.0, floatval($_POST['berat_kg'])) : 0.0;

    // Nilai kuantitas utama ke kolom jumlah: prioritas berat jika diisi, atau jumlah item jika diisi
    $jumlah_input = $berat_kg > 0 ? $berat_kg : ($jumlah_item > 0 ? $jumlah_item : 1);
    $jumlah_simpan = (fmod($jumlah_input, 1.0) === 0.0) ? intval($jumlah_input) : $jumlah_input;

    try {
        // Ambil nama layanan untuk sinkronisasi jenis pesanan & satuan ke tabel pelanggan
        $nama_layanan_dipilih = '';
        $kategori_layanan_dipilih = '';
        try {
            $colsProd = $pdo->query("SHOW COLUMNS FROM produk")->fetchAll(PDO::FETCH_COLUMN);
            $colPKProd = in_array('id', $colsProd) ? 'id' : 'id_produk';
            $stmtProd = $pdo->prepare("SELECT * FROM produk WHERE {$colPKProd} = :pid LIMIT 1");
            $stmtProd->execute(['pid' => $id_produk]);
            if ($rowProd = $stmtProd->fetch(PDO::FETCH_ASSOC)) {
                $nama_layanan_dipilih = (string)($rowProd['nama_produk'] ?? $rowProd['nama'] ?? '');
                $kategori_layanan_dipilih = (string)($rowProd['kategori'] ?? $rowProd['satuan'] ?? '');
            }
        } catch (PDOException $eP) {
            // Abaikan jika gagal mengambil detail produk
        }

        $satuan_item = getSatuanLayananCustomer($nama_layanan_dipilih, $kategori_layanan_dipilih);
        $jml_ket = $jumlah_item > 0 ? $jumlah_item : 1;
        $jenis_pesanan_sinkron = $nama_layanan_dipilih !== ''
            ? ($nama_layanan_dipilih . " (" . $jml_ket . " " . $satuan_item . ")")
            : '';

        // Deteksi kolom tabel keranjang
        $cols = $pdo->query("SHOW COLUMNS FROM keranjang")->fetchAll(PDO::FETCH_COLUMN);
        $col_user = in_array('id_user', $cols) ? 'id_user' : (in_array('user_id', $cols) ? 'user_id' : 'id_pelanggan');
        $col_produk = in_array('id_produk', $cols) ? 'id_produk' : 'produk_id';

        // Cek item di keranjang
        $stmt = $pdo->prepare("SELECT * FROM keranjang WHERE {$col_user} = :user AND {$col_produk} = :produk");
        $stmt->execute(['user' => $user_id, 'produk' => $id_produk]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE keranjang SET jumlah = jumlah + :jml WHERE {$col_user} = :user AND {$col_produk} = :produk");
            $stmt->execute(['jml' => $jumlah_simpan, 'user' => $user_id, 'produk' => $id_produk]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO keranjang ({$col_user}, {$col_produk}, jumlah) VALUES (:user, :produk, :jml)");
            $stmt->execute(['user' => $user_id, 'produk' => $id_produk, 'jml' => $jumlah_simpan]);
        }

        // Jika kolom terpisah tersedia di tabel keranjang, simpan juga jumlah_item & berat
        if (in_array('jumlah_item', $cols)) {
            $pdo->prepare("UPDATE keranjang SET jumlah_item = :jitem WHERE {$col_user} = :user AND {$col_produk} = :produk")
                ->execute(['jitem' => $jumlah_item, 'user' => $user_id, 'produk' => $id_produk]);
        }
        if (in_array('berat', $cols)) {
            $pdo->prepare("UPDATE keranjang SET berat = :berat WHERE {$col_user} = :user AND {$col_produk} = :produk")
                ->execute(['berat' => $berat_kg, 'user' => $user_id, 'produk' => $id_produk]);
        } elseif (in_array('berat_kg', $cols)) {
            $pdo->prepare("UPDATE keranjang SET berat_kg = :berat WHERE {$col_user} = :user AND {$col_produk} = :produk")
                ->execute(['berat' => $berat_kg, 'user' => $user_id, 'produk' => $id_produk]);
        }

        // Sinkronkan customer ke tabel `pelanggan` agar muncul di Manajemen Pelanggan & CRM
        sinkronkanPelangganKeDb($pdo, $_SESSION['user'], $jenis_pesanan_sinkron);

        $label_info = [];
        if ($jumlah_item > 0) $label_info[] = "{$jumlah_item} {$satuan_item}";
        if ($berat_kg > 0) $label_info[] = "{$berat_kg} Kg";
        $teks_info = !empty($label_info) ? implode(' & ', $label_info) : (string)$jumlah_simpan;

        $pesan = "<div class='alert alert-success alert-dismissible fade show border-0 shadow-sm' role='alert'>
                    <i class='fas fa-check-circle me-1'></i> Layanan (" . htmlspecialchars($teks_info) . ") berhasil masuk ke keranjang! <a href='keranjang.php' class='fw-bold text-decoration-underline'>Lihat Keranjang</a>
                    <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                  </div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger'>Gagal menambahkan ke keranjang: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

$palet_warna = [
    ['banner' => 'linear-gradient(135deg, #0284c7 0%, #2563eb 100%)', 'badge' => 'bg-info-subtle text-primary border-info-subtle', 'icon' => 'fa-soap'],
    ['banner' => 'linear-gradient(135deg, #059669 0%, #0d9488 100%)', 'badge' => 'bg-success-subtle text-success border-success-subtle', 'icon' => 'fa-bolt'],
    ['banner' => 'linear-gradient(135deg, #7c3aed 0%, #4f46e5 100%)', 'badge' => 'bg-primary-subtle text-primary border-primary-subtle', 'icon' => 'fa-shoe-prints'],
    ['banner' => 'linear-gradient(135deg, #d97706 0%, #ea580c 100%)', 'badge' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle', 'icon' => 'fa-bed'],
    ['banner' => 'linear-gradient(135deg, #db2777 0%, #e11d48 100%)', 'badge' => 'bg-danger-subtle text-danger border-danger-subtle', 'icon' => 'fa-user-tie'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Layanan - ACS Laundry</title>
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
        .hero-katalog {
            background: linear-gradient(135deg, #2563eb 0%, #7c3aed 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 26px 30px;
            box-shadow: 0 16px 32px -12px rgba(37, 99, 235, 0.45);
            position: relative;
            overflow: hidden;
        }
        .hero-katalog::after {
            content: "";
            position: absolute;
            right: -40px;
            top: -40px;
            width: 170px;
            height: 170px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.14);
            pointer-events: none;
        }
        .card-layanan {
            border-radius: 16px;
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .card-layanan:hover {
            transform: translateY(-4px);
            box-shadow: 0 14px 28px -10px rgba(15, 23, 42, 0.16) !important;
        }
        .header-layanan {
            padding: 16px 20px;
            color: #ffffff;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .icon-bulat {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.22);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
        }
        .box-pisah {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 10px 12px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">🏢 ACS Laundry</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarProduk">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarProduk">
                <div class="navbar-nav ms-auto">
                    <a class="nav-link" href="index.php">Beranda</a>
                    <a class="nav-link active fw-semibold" href="produk.php">Layanan</a>
                    <a class="nav-link" href="keranjang.php">Keranjang</a>
                    <a class="nav-link" href="riwayat.php">Lacak Status Cucian</a>
                    <a class="nav-link text-warning fw-semibold" href="../logout.php">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <div class="hero-katalog mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                    <i class="fas fa-sparkles me-1"></i> ACS Laundry Online
                </span>
                <h2 class="fw-bold mb-1">🧺 Katalog Layanan Cuci</h2>
                <p class="mb-0 text-white-50">Pilih layanan dan isi <strong>Jumlah (Satuan Layanan)</strong> serta <strong>Berat (Kg)</strong> secara terpisah.</p>
            </div>
            <a href="keranjang.php" class="btn btn-light text-primary fw-bold px-4 py-2 rounded-3 shadow-sm">
                <i class="fas fa-shopping-cart me-2"></i>Lihat Keranjang
            </a>
        </div>

        <?= $pesan; ?>

        <div class="row">
            <?php
            try {
                $stmt = $pdo->query("SELECT * FROM produk");
                $produks = $stmt->fetchAll();

                if (count($produks) > 0) {
                    $idx = 0;
                    foreach ($produks as $prod) {
                        $warna = $palet_warna[$idx % count($palet_warna)];
                        $idx++;

                        $id_p  = $prod['id'] ?? $prod['id_produk'] ?? 1;
                        $nama  = $prod['nama_produk'] ?? $prod['nama'] ?? 'Layanan Laundry';
                        $desc  = $prod['deskripsi'] ?? 'Pencucian bersih dan terawat.';
                        $harga = (float)($prod['harga'] ?? 0);
                        $kategori_p = (string)($prod['kategori'] ?? $prod['satuan'] ?? '');
                        $satuan_p = getSatuanLayananCustomer((string)$nama, $kategori_p);
                        $is_kiloan = ($satuan_p === 'Kg');
                        $default_item = $is_kiloan ? '0' : '1';
                        $default_kg   = $is_kiloan ? '3' : '0';

                        echo '<div class="col-md-4 mb-4">
                                <div class="card shadow-sm border-0 h-100 card-layanan">
                                    <div class="header-layanan" style="background: ' . $warna['banner'] . ';">
                                        <div>
                                            <span class="badge bg-white text-dark fw-semibold mb-1">' . ($is_kiloan ? 'Layanan Kiloan (Kg)' : 'Layanan ' . htmlspecialchars($satuan_p)) . '</span>
                                            <h5 class="card-title fw-bold mb-0">' . htmlspecialchars($nama) . '</h5>
                                        </div>
                                        <div class="icon-bulat"><i class="fas ' . $warna['icon'] . '"></i></div>
                                    </div>
                                    <div class="card-body d-flex flex-column">
                                        <p class="text-muted small">' . htmlspecialchars($desc) . '</p>
                                        <p class="text-primary fw-bold mt-auto fs-5 mb-2">Rp ' . number_format($harga, 0, ',', '.') . ' <span class="fs-6 fw-semibold text-muted">/ ' . htmlspecialchars($satuan_p) . '</span></p>
                                        <form method="POST" class="mt-2">
                                            <input type="hidden" name="id_produk" value="' . $id_p . '">
                                            <div class="box-pisah mb-3">
                                                <div class="row g-2">
                                                    <div class="col-6">
                                                        <label class="form-label small text-primary fw-semibold mb-1">Jumlah (' . htmlspecialchars($satuan_p) . ')</label>
                                                        <input type="number" name="jumlah_item" class="form-control form-control-sm" step="1" min="0" value="' . $default_item . '" required>
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label small text-success fw-semibold mb-1">Berat (Kg)</label>
                                                        <input type="number" name="berat_kg" class="form-control form-control-sm" step="0.5" min="0" value="' . $default_kg . '" required>
                                                    </div>
                                                </div>
                                            </div>
                                            <button type="submit" name="tambah_keranjang" class="btn btn-primary w-100 fw-semibold">
                                                <i class="fas fa-cart-plus me-1"></i> Pilih Layanan Ini
                                            </button>
                                        </form>
                                    </div>
                                </div>
                              </div>';
                    }
                } else {
                    echo '<div class="col-12 text-center text-muted py-5">Belum ada layanan yang tersedia.</div>';
                }
            } catch (PDOException $e) {
                echo '<div class="col-12 text-center text-danger py-5">Gagal memuat layanan: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
            ?>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>