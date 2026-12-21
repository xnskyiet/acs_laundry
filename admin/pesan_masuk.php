<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
require_once '../assets/config/database.php';

// Hanya role admin yang boleh mengakses halaman ini
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$email_pengirim = 'febiolafrn.827@gmail.com';
$notif = '';
$gmail_url_terakhir = '';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS pesan_kontak (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        pesan TEXT NOT NULL,
        status ENUM('belum_dibaca', 'sudah_dibaca') DEFAULT 'belum_dibaca',
        balasan TEXT NULL,
        tanggal_balas DATETIME NULL,
        tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $cols_pk = $pdo->query("SHOW COLUMNS FROM pesan_kontak")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('status', $cols_pk)) {
        $pdo->exec("ALTER TABLE pesan_kontak ADD COLUMN status ENUM('belum_dibaca', 'sudah_dibaca') DEFAULT 'belum_dibaca' AFTER pesan");
    }
    if (!in_array('balasan', $cols_pk)) {
        $pdo->exec("ALTER TABLE pesan_kontak ADD COLUMN balasan TEXT NULL AFTER status");
    }
    if (!in_array('tanggal_balas', $cols_pk)) {
        $pdo->exec("ALTER TABLE pesan_kontak ADD COLUMN tanggal_balas DATETIME NULL AFTER balasan");
    }
} catch (\PDOException $e) {
    // Abaikan jika tabel sudah sesuai
}

// Proses Simpan Balasan & Siapkan Link Gmail Browser
if (isset($_POST['kirim_balasan_email'])) {
    $id_pesan       = intval($_POST['id_pesan'] ?? 0);
    $email_tujuan   = trim((string)($_POST['email_tujuan'] ?? ''));
    $nama_tujuan    = trim((string)($_POST['nama_tujuan'] ?? ''));
    $subjek_balasan = trim((string)($_POST['subjek_balasan'] ?? ''));
    $isi_balasan    = trim((string)($_POST['isi_balasan'] ?? ''));

    if ($id_pesan > 0 && filter_var($email_tujuan, FILTER_VALIDATE_EMAIL) && $isi_balasan !== '') {
        $subjek_final = $subjek_balasan !== '' ? $subjek_balasan : 'Balasan Pertanyaan - ACS Laundry';
        $body_final   = "Halo " . ($nama_tujuan !== '' ? $nama_tujuan : 'Pelanggan') . ",\n\n"
                      . $isi_balasan . "\n\n"
                      . "Salam hangat,\nTim ACS Laundry (" . $email_pengirim . ")";

        try {
            $stmt = $pdo->prepare("UPDATE pesan_kontak SET status = 'sudah_dibaca', balasan = :balasan, tanggal_balas = NOW() WHERE id = :id");
            $stmt->execute([
                'balasan' => $isi_balasan,
                'id'      => $id_pesan
            ]);
        } catch (\PDOException $e) {
            // Abaikan jika gagal update balasan
        }

        $gmail_url_terakhir = "https://mail.google.com/mail/?view=cm&fs=1"
                            . "&to=" . rawurlencode($email_tujuan)
                            . "&su=" . rawurlencode($subjek_final)
                            . "&body=" . rawurlencode($body_final);

        $notif = "<div class='alert alert-success alert-dismissible fade show mb-4' role='alert'>
                    <i class='fas fa-check-circle me-1'></i> Balasan disimpan &amp; status diubah menjadi <b>Sudah Dibaca</b>. Klik tombol berikut untuk membuka Gmail di browser (akun <b>" . htmlspecialchars($email_pengirim) . "</b>):
                    <a href='" . htmlspecialchars($gmail_url_terakhir) . "' target='_blank' rel='noopener noreferrer' class='btn btn-sm btn-primary ms-0 ms-sm-2 mt-2 mt-sm-0 fw-semibold'>
                        <i class='fas fa-external-link-alt me-1'></i>Buka Gmail Browser
                    </a>
                    <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                  </div>";
    } else {
        $notif = "<div class='alert alert-warning alert-dismissible fade show mb-4' role='alert'>
                    <i class='fas fa-exclamation-triangle me-1'></i> Pastikan alamat email tujuan valid dan isi balasan tidak kosong.
                    <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                  </div>";
    }
}

if (isset($_GET['baca'])) {
    $id_baca = intval($_GET['baca']);
    if ($id_baca > 0) {
        try {
            $stmt = $pdo->prepare("UPDATE pesan_kontak SET status = 'sudah_dibaca' WHERE id = :id");
            $stmt->execute(['id' => $id_baca]);
            $notif = "<div class='alert alert-success alert-dismissible fade show mb-4' role='alert'>
                        <i class='fas fa-check-circle me-1'></i> Pesan ditandai sebagai sudah dibaca.
                        <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                      </div>";
        } catch (\PDOException $e) {
            // Abaikan
        }
    }
}

if (isset($_GET['hapus'])) {
    $id_hapus = intval($_GET['hapus']);
    if ($id_hapus > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM pesan_kontak WHERE id = :id");
            $stmt->execute(['id' => $id_hapus]);
            $notif = "<div class='alert alert-success alert-dismissible fade show mb-4' role='alert'>
                        <i class='fas fa-trash-alt me-1'></i> Pesan berhasil dihapus.
                        <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                      </div>";
        } catch (\PDOException $e) {
            // Abaikan
        }
    }
}

try {
    $stmt = $pdo->query("SELECT * FROM pesan_kontak ORDER BY id DESC");
    $list_pesan = $stmt->fetchAll();
} catch (\PDOException $e) {
    $list_pesan = [];
}

$belum_dibaca = count(array_filter($list_pesan, function ($p) {
    return ($p['status'] ?? 'belum_dibaca') === 'belum_dibaca';
}));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesan Masuk Kontak - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background: linear-gradient(135deg, #eef6ff 0%, #f4f8fb 50%, #fdf8ee 100%); min-height: 100vh; overflow-x: hidden; }
        .app-container { display: flex; width: 100%; min-height: 100vh; }
        .desktop-sidebar { position: fixed; top: 0; left: 0; width: 260px; height: 100vh; z-index: 1020; }
        .main-wrapper { flex: 1; min-width: 0; margin-left: 260px; display: flex; flex-direction: column; }
        .main-content { flex: 1; min-width: 0; padding: 28px; width: 100%; }
        .mobile-navbar {
            display: none;
            background: linear-gradient(90deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff;
            padding: 12px 18px;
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
        }
        .hero-banner {
            background: linear-gradient(120deg, #1d4ed8 0%, #0284c7 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 22px 26px;
            box-shadow: 0 10px 24px rgba(29, 78, 216, 0.16);
        }
        .card-custom {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid rgba(14, 165, 233, 0.14);
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
            padding: 22px;
        }
        .reply-preview {
            background: #f0f9ff;
            border-left: 3px solid #0284c7;
            padding: 8px 10px;
            border-radius: 6px;
            margin-top: 8px;
            font-size: 0.84rem;
            color: #0f172a;
            word-break: break-word;
        }
        .msg-body-text, .email-text {
            word-break: break-word;
        }
        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content { padding: 16px 14px; }
            .hero-banner { padding: 18px; border-radius: 14px; }
            .card-custom { padding: 16px 14px; border-radius: 14px; }
        }

        @media (max-width: 767.98px) {
            .table-responsive { border: none; overflow: visible; }
            table.pesan-table,
            table.pesan-table thead,
            table.pesan-table tbody,
            table.pesan-table th,
            table.pesan-table td,
            table.pesan-table tr {
                display: block;
                width: 100%;
            }
            table.pesan-table thead { display: none; }
            table.pesan-table tbody tr.pesan-row {
                background: #ffffff;
                border: 1px solid #cbd5e1;
                border-left: 4px solid #0284c7;
                border-radius: 12px;
                padding: 12px 14px;
                margin-bottom: 12px;
                box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            }
            table.pesan-table tbody tr.pesan-row td {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 10px;
                padding: 7px 0;
                border-bottom: 1px dashed #e2e8f0;
                text-align: right;
            }
            table.pesan-table tbody tr.pesan-row td:last-child {
                border-bottom: none;
                padding-bottom: 0;
            }
            table.pesan-table tbody tr.pesan-row td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.74rem;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #0369a1;
                text-align: left;
                flex-shrink: 0;
            }
            .msg-cell-content {
                text-align: left;
                width: 100%;
            }
            .action-group {
                justify-content: flex-end;
                width: 100%;
            }
            .modal-dialog {
                margin: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="mobile-navbar">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-light btn-sm px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-label="Buka Menu">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <span class="fw-bold fs-6 mb-0">Portal Admin</span>
        </div>
        <span class="badge bg-info text-dark fw-semibold">ACS Laundry</span>
    </div>

    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" style="width: 260px;">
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
                <div class="hero-banner d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h1 class="fw-bold mb-1 fs-4 fs-md-3"><i class="fas fa-envelope-open-text me-2"></i>Pesan Masuk Pelanggan</h1>
                        <p class="mb-0 small opacity-90">Pertanyaan dan pesan pengunjung dari halaman kontak ACS Laundry (Email: <?= htmlspecialchars($email_pengirim); ?>)</p>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <span class="badge bg-warning text-dark fw-bold px-3 py-2 rounded-pill">
                            <?= $belum_dibaca; ?> Belum Dibaca
                        </span>
                        <span class="badge bg-white text-primary fw-bold px-3 py-2 rounded-pill">
                            Total: <?= count($list_pesan); ?> Pesan
                        </span>
                    </div>
                </div>

                <?= $notif; ?>

                <div class="card card-custom">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 pesan-table">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Nama</th>
                                    <th>Email</th>
                                    <th>Pesan &amp; Riwayat Balasan</th>
                                    <th>Tanggal</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($list_pesan)): ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada pesan masuk dari halaman kontak.</td></tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($list_pesan as $row): ?>
                                        <?php
                                        $st = $row['status'] ?? 'belum_dibaca';
                                        $tglTampil = $row['tanggal'] ?? ($row['created_at'] ?? '-');
                                        $balasanAdmin = trim((string)($row['balasan'] ?? ''));
                                        ?>
                                        <tr class="pesan-row">
                                            <td data-label="No" class="fw-semibold"><?= $no++; ?></td>
                                            <td data-label="Nama" class="fw-bold"><?= htmlspecialchars($row['nama'] ?? '-'); ?></td>
                                            <td data-label="Email" class="email-text"><?= htmlspecialchars($row['email'] ?? '-'); ?></td>
                                            <td data-label="Pesan" style="min-width: 240px;">
                                                <div class="msg-cell-content">
                                                    <div class="msg-body-text"><?= nl2br(htmlspecialchars($row['pesan'] ?? '-')); ?></div>
                                                    <?php if ($balasanAdmin !== ''): ?>
                                                        <div class="reply-preview">
                                                            <strong class="text-primary"><i class="fas fa-reply me-1"></i>Balasan Admin:</strong><br>
                                                            <?= nl2br(htmlspecialchars($balasanAdmin)); ?>
                                                            <?php if (!empty($row['tanggal_balas'])): ?>
                                                                <div class="text-muted mt-1" style="font-size: 0.75rem;">Dicatat: <?= htmlspecialchars($row['tanggal_balas']); ?></div>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td data-label="Tanggal" class="text-nowrap"><?= htmlspecialchars((string)$tglTampil); ?></td>
                                            <td data-label="Status">
                                                <?php if ($st === 'belum_dibaca'): ?>
                                                    <span class="badge bg-warning text-dark rounded-pill px-3 py-2">Belum Dibaca</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success rounded-pill px-3 py-2">Sudah Dibaca</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Aksi">
                                                <div class="action-group">
                                                    <button type="button"
                                                            class="btn btn-sm btn-success fw-semibold"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#modalBalasEmail"
                                                            data-id="<?= (int)$row['id']; ?>"
                                                            data-nama="<?= htmlspecialchars($row['nama'] ?? '', ENT_QUOTES); ?>"
                                                            data-email="<?= htmlspecialchars($row['email'] ?? '', ENT_QUOTES); ?>"
                                                            data-pesan="<?= htmlspecialchars($row['pesan'] ?? '', ENT_QUOTES); ?>"
                                                            data-balasan="<?= htmlspecialchars($balasanAdmin, ENT_QUOTES); ?>">
                                                        <i class="fas fa-envelope me-1"></i>Balas via Email Browser
                                                    </button>
                                                    <?php if ($st === 'belum_dibaca'): ?>
                                                        <a href="?baca=<?= (int)$row['id']; ?>" class="btn btn-sm btn-primary fw-semibold">
                                                            <i class="fas fa-check me-1"></i>Tandai Dibaca
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="?hapus=<?= (int)$row['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus pesan ini?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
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

    <!-- Modal Balas Pesan ke Email Browser -->
    <div class="modal fade" id="modalBalasEmail" tabindex="-1" aria-labelledby="modalBalasEmailLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form method="POST">
                    <div class="modal-header bg-primary text-white rounded-top-4">
                        <h5 class="modal-title fw-bold fs-6" id="modalBalasEmailLabel"><i class="fas fa-envelope me-2"></i>Balas ke Email Browser</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-3 p-sm-4">
                        <input type="hidden" name="id_pesan" id="reply_id_pesan">
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted mb-1">Email Pengirim (ACS Laundry)</label>
                            <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($email_pengirim); ?>" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted mb-1">Kepada</label>
                            <input type="text" name="nama_tujuan" id="reply_nama_tujuan" class="form-control bg-light" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted mb-1">Alamat Email Tujuan</label>
                            <input type="email" name="email_tujuan" id="reply_email_tujuan" class="form-control bg-light" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted mb-1">Pesan Pelanggan</label>
                            <textarea id="reply_pesan_asal" class="form-control bg-light" rows="2" readonly></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold small text-muted mb-1">Subjek Email</label>
                            <input type="text" name="subjek_balasan" id="reply_subjek" class="form-control" required value="Balasan Pertanyaan - ACS Laundry">
                        </div>
                        <div class="mb-2">
                            <label class="form-label fw-semibold small text-muted mb-1">Isi Balasan</label>
                            <textarea name="isi_balasan" id="reply_isi_balasan" class="form-control" rows="4" required placeholder="Tulis balasan untuk pelanggan di sini..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light rounded-bottom-4 flex-wrap gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="kirim_balasan_email" class="btn btn-primary btn-sm fw-semibold">
                            <i class="fas fa-paper-plane me-1"></i>Simpan &amp; Buka Gmail Browser
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const modalBalas = document.getElementById('modalBalasEmail');
        if (modalBalas) {
            modalBalas.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) return;

                document.getElementById('reply_id_pesan').value = button.getAttribute('data-id') || '';
                document.getElementById('reply_nama_tujuan').value = button.getAttribute('data-nama') || '';
                document.getElementById('reply_email_tujuan').value = button.getAttribute('data-email') || '';
                document.getElementById('reply_pesan_asal').value = button.getAttribute('data-pesan') || '';
                document.getElementById('reply_subjek').value = 'Balasan Pertanyaan - ACS Laundry';
                document.getElementById('reply_isi_balasan').value = button.getAttribute('data-balasan') || '';
            });
        }
    </script>
</body>
</html>