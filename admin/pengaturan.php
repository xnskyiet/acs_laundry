<?php
require_once '../assets/config/database.php';

// Ambil data profil/pengaturan web saat ini dari database
try {
    $stmt = $pdo->query("SELECT * FROM tb_profil_web WHERE id = 1");
    $profil = $stmt->fetch();
} catch (PDOException $e) {
    $profil = false;
}

// Proses simpan data saat form dikirim
if (isset($_POST['save_profil'])) {
    $nama_web   = $_POST['nama_web'];
    $no_telepon = $_POST['no_telepon'];
    $email      = $_POST['email'];
    $alamat     = $_POST['alamat'];

    try {
        if ($profil) {
            $stmt = $pdo->prepare("UPDATE tb_profil_web SET nama_web = :nama, no_telepon = :telp, email = :email, alamat = :alamat WHERE id = 1");
        } else {
            $stmt = $pdo->prepare("INSERT INTO tb_profil_web (id, nama_web, no_telepon, email, alamat) VALUES (1, :nama, :telp, :email, :alamat)");
        }
        $stmt->execute([
            'nama'   => $nama_web,
            'telp'   => $no_telepon,
            'email'  => $email,
            'alamat' => $alamat
        ]);
        $msg = "<div class='alert alert-success alert-dismissible fade show shadow-sm border-0 d-flex align-items-center' role='alert'><i class='bi bi-check-circle-fill fs-5 me-2'></i><div>Pengaturan Profil Web berhasil disimpan!</div><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>";
        
        // Refresh data profil
        $stmt = $pdo->query("SELECT * FROM tb_profil_web WHERE id = 1");
        $profil = $stmt->fetch();
    } catch (PDOException $e) {
        $msg = "<div class='alert alert-danger alert-dismissible fade show shadow-sm border-0 d-flex align-items-center' role='alert'><i class='bi bi-exclamation-triangle-fill fs-5 me-2'></i><div>Gagal menyimpan: " . htmlspecialchars($e->getMessage()) . "</div><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Profil Web - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            min-height: 100vh;
            margin: 0;
            background: linear-gradient(135deg, #eef4ff 0%, #f8fafc 55%, #ecfeff 100%);
            color: #1e293b;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .desktop-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            z-index: 1020;
        }
        .main-wrapper { flex: 1; min-width: 0; margin-left: 260px; display: flex; flex-direction: column; }
        .main-content {
            flex: 1;
            min-width: 0;
            padding: 24px 28px;
            overflow-y: auto;
            width: 100%;
            max-width: 1440px;
            margin: 0 auto;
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

        .page-banner {
            background: linear-gradient(120deg, #0284c7 0%, #2563eb 55%, #0ea5e9 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 22px 26px;
            box-shadow: 0 10px 25px rgba(37, 99, 235, 0.18);
        }
        .page-banner h2 {
            font-size: clamp(1.3rem, 2.2vw, 1.75rem);
        }
        .settings-card {
            width: 100%;
            max-width: 820px;
            border-radius: 18px;
            overflow: hidden;
            background: #ffffff;
            box-shadow: 0 12px 30px rgba(15, 23, 42, 0.07);
        }
        .card-top-accent {
            height: 6px;
            background: linear-gradient(90deg, #06b6d4, #2563eb, #6366f1);
        }
        .input-group {
            flex-wrap: nowrap;
        }
        .input-group-text {
            background-color: #f0f9ff;
            color: #0284c7;
            border-color: #cbd5e1;
            flex-shrink: 0;
        }
        .form-control {
            border-color: #cbd5e1;
            padding: 10px 14px;
            min-width: 0;
        }
        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 0.22rem rgba(37, 99, 235, 0.15);
        }
        .btn-save-custom {
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 100%);
            border: none;
            border-radius: 10px;
            padding: 11px 26px;
            font-weight: 600;
            box-shadow: 0 6px 16px rgba(37, 99, 235, 0.25);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .btn-save-custom:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.32);
        }

        /* Tablet & Layar Menengah */
        @media (max-width: 1199.98px) {
            .main-content {
                padding: 20px;
            }
        }

        /* Mobile & Tablet Offcanvas (<= 991.98px) */
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content {
                padding: 16px 14px;
            }
            .page-banner {
                padding: 18px;
                border-radius: 14px;
            }
            .settings-card {
                max-width: 100%;
                border-radius: 14px;
            }
        }

        /* HP (<= 767.98px) */
        @media (max-width: 767.98px) {
            .main-content {
                padding: 14px 12px;
            }
            .page-banner {
                padding: 16px;
                border-radius: 12px;
            }
            .settings-card {
                border-radius: 12px;
            }
            .btn-save-custom {
                width: 100%;
                justify-content: center;
            }
        }

        /* HP Sangat Kecil (<= 420px) */
        @media (max-width: 420px) {
            .mobile-navbar {
                padding: 10px 14px;
            }
            .form-control {
                padding: 9px 12px;
                font-size: 0.92rem;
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
            <?php include 'sidebar.php'; ?>
        </div>
    </div>

    <div class="app-container">
        <div class="desktop-sidebar">
            <?php include 'sidebar.php'; ?>
        </div>

        <div class="main-wrapper">
            <div class="main-content">
                <div class="page-banner mb-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <span class="badge bg-white bg-opacity-25 text-white mb-2 px-3 py-1 rounded-pill">
                                <i class="bi bi-sliders me-1"></i> Identitas &amp; Kontak
                            </span>
                            <h2 class="mb-1 fw-bold">Pengaturan Profil Web (General)</h2>
                            <p class="mb-0 text-white text-opacity-75 small">Kelola informasi utama, kontak layanan, dan lokasi operasional laundry.</p>
                        </div>
                    </div>
                </div>

                <?php if (isset($msg)) echo $msg; ?>

                <div class="card settings-card border-0">
                    <div class="card-top-accent"></div>
                    <div class="card-body p-3 p-sm-4 p-md-5">
                        <form method="POST">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label fw-bold text-dark">Nama Laundry / Web</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-shop"></i></span>
                                        <input type="text" name="nama_web" class="form-control" value="<?= htmlspecialchars($profil['nama_web'] ?? 'ACS Laundry'); ?>" required>
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-bold text-dark">No. WhatsApp / Telepon</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-whatsapp"></i></span>
                                        <input type="text" name="no_telepon" class="form-control" value="<?= htmlspecialchars($profil['no_telepon'] ?? ''); ?>" required>
                                    </div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label class="form-label fw-bold text-dark">Email Resmi</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-envelope-at"></i></span>
                                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($profil['email'] ?? ''); ?>" required>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label fw-bold text-dark">Alamat Operasional</label>
                                    <div class="input-group">
                                        <span class="input-group-text align-items-start pt-3"><i class="bi bi-geo-alt"></i></span>
                                        <textarea name="alamat" class="form-control" rows="4" required><?= htmlspecialchars($profil['alamat'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 pt-2 d-flex justify-content-end">
                                <button type="submit" name="save_profil" class="btn btn-primary btn-save-custom d-inline-flex align-items-center">
                                    <i class="bi bi-floppy me-2"></i>Simpan Perubahan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>