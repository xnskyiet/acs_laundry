<?php
session_start();
require_once '../assets/config/database.php';

// Cek login dan pastikan role adalah admin atau owner sesuai login.php
$roleAkses = strtolower(trim($_SESSION['user']['role'] ?? ''));
if (empty($_SESSION['admin_logged']) || !in_array($roleAkses, ['admin', 'owner'], true)) {
    header('Location: ../login.php?error=akses_ditolak');
    exit;
}

$pesanSukses = '';
$pesanError  = '';
$allowedRoles = ['admin', 'owner', 'karyawan', 'employee', 'customer'];

// Proses Tambah / Simpan akun baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_tambah'])) {
    $namaBaru     = trim($_POST['nama'] ?? '');
    $emailBaru    = trim($_POST['email'] ?? '');
    $roleBaru     = strtolower(trim($_POST['role'] ?? 'customer'));
    $passwordBaru = trim($_POST['password'] ?? '');

    if ($namaBaru === '' || $emailBaru === '' || $passwordBaru === '') {
        $pesanError = "Nama, Email/Username, dan Password wajib diisi.";
    } elseif (!in_array($roleBaru, $allowedRoles, true)) {
        $pesanError = "Hak akses (role) tidak valid.";
    } else {
        try {
            $stmtCek = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmtCek->execute([$emailBaru]);
            if ((int)$stmtCek->fetchColumn() > 0) {
                $pesanError = "Email / username tersebut sudah terdaftar.";
            } else {
                $passwordHash = password_hash($passwordBaru, PASSWORD_DEFAULT);
                $stmtInsert = $pdo->prepare("INSERT INTO users (nama, email, password, role, created_at) VALUES (?, ?, ?, ?, NOW())");
                $stmtInsert->execute([$namaBaru, $emailBaru, $passwordHash, $roleBaru]);
                $pesanSukses = "Akun baru berhasil ditambahkan dan disimpan.";
            }
        } catch (PDOException $e) {
            try {
                $passwordHash = password_hash($passwordBaru, PASSWORD_DEFAULT);
                $stmtInsert = $pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)");
                $stmtInsert->execute([$namaBaru, $emailBaru, $passwordHash, $roleBaru]);
                $pesanSukses = "Akun baru berhasil ditambahkan dan disimpan.";
            } catch (PDOException $e2) {
                $pesanError = "Gagal menambahkan akun: " . $e2->getMessage();
            }
        }
    }
}

// Proses Edit / Simpan perubahan pengguna & hak akses
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_edit'])) {
    $idEdit       = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $namaEdit     = trim($_POST['nama'] ?? '');
    $emailEdit    = trim($_POST['email'] ?? '');
    $roleEdit     = strtolower(trim($_POST['role'] ?? 'customer'));
    $passwordEdit = trim($_POST['password_baru'] ?? '');

    if (!$idEdit || $namaEdit === '' || $emailEdit === '') {
        $pesanError = "ID, Nama, dan Email/Username wajib diisi.";
    } elseif (!in_array($roleEdit, $allowedRoles, true)) {
        $pesanError = "Hak akses (role) tidak valid.";
    } else {
        try {
            if ($passwordEdit !== '') {
                $passwordHash = password_hash($passwordEdit, PASSWORD_DEFAULT);
                $stmtUpdate = $pdo->prepare("UPDATE users SET nama = ?, email = ?, role = ?, password = ? WHERE id = ?");
                $stmtUpdate->execute([$namaEdit, $emailEdit, $roleEdit, $passwordHash, $idEdit]);
            } else {
                $stmtUpdate = $pdo->prepare("UPDATE users SET nama = ?, email = ?, role = ? WHERE id = ?");
                $stmtUpdate->execute([$namaEdit, $emailEdit, $roleEdit, $idEdit]);
            }

            // Jika yang diedit adalah akun yang sedang login, perbarui session-nya juga
            if (!empty($_SESSION['user']['id']) && (int)$_SESSION['user']['id'] === $idEdit) {
                $_SESSION['user']['nama']     = $namaEdit;
                $_SESSION['user']['username'] = $emailEdit;
                $_SESSION['user']['role']     = $roleEdit;
                if (!in_array($roleEdit, ['admin', 'owner'], true)) {
                    header('Location: ../login.php?error=role_diubah');
                    exit;
                }
            }

            $pesanSukses = "Perubahan data pengguna dan hak akses berhasil disimpan.";
        } catch (PDOException $e) {
            $pesanError = "Gagal menyimpan perubahan data pengguna: " . $e->getMessage();
        }
    }
}

// Proses Hapus pengguna
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_user'])) {
    $idHapus = filter_input(INPUT_POST, 'id_hapus', FILTER_VALIDATE_INT);

    if (!$idHapus) {
        $pesanError = "ID pengguna tidak valid untuk dihapus.";
    } elseif (!empty($_SESSION['user']['id']) && (int)$_SESSION['user']['id'] === $idHapus) {
        $pesanError = "Anda tidak dapat menghapus akun yang sedang aktif login.";
    } else {
        try {
            $stmtDelete = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmtDelete->execute([$idHapus]);
            $pesanSukses = "Data pengguna berhasil dihapus.";
        } catch (PDOException $e) {
            $pesanError = "Gagal menghapus data pengguna: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Admin & Hak Akses - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html {
            min-height: 100%;
            background: linear-gradient(135deg, #eef2ff 0%, #f8fafc 45%, #ecfeff 100%) fixed;
        }
        body {
            min-height: 100vh;
            margin: 0;
            background: transparent;
            color: #1e293b;
            overflow-x: hidden;
        }
        /* CSS UTAMA AGAR SIDEBAR STABIL DAN TIDAK ADA AREA PUTIH SAAT SCROLL */
        .app-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
            background: transparent;
        }
        .desktop-sidebar .sidebar-container {
            position: sticky;
            top: 0;
            height: 100vh !important;
            min-height: 100vh !important;
        }
        .main-wrapper {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background: transparent;
        }
        .main-content {
            flex: 1 0 auto;
            min-width: 0;
            padding: 25px;
            width: 100%;
            background: transparent;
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
            position: static !important;
        }

        .page-header-banner {
            background: linear-gradient(120deg, #2563eb 0%, #0ea5e9 55%, #06b6d4 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 25px rgba(37, 99, 235, 0.16);
        }
        .page-header-banner .sub-text {
            color: rgba(255, 255, 255, 0.88);
            font-size: 0.92rem;
        }
        .btn-add-custom {
            border-radius: 10px;
            font-weight: 600;
            padding: 8px 16px;
            transition: all 0.2s ease;
        }
        .btn-add-custom:hover {
            transform: translateY(-1px);
        }
        .table-card {
            border-radius: 16px;
            overflow: hidden;
            background-color: #ffffff;
        }
        .table-card .card-header {
            background: linear-gradient(90deg, #f8fafc 0%, #eff6ff 100%);
            border-bottom: 1px solid #e2e8f0;
            padding: 16px 22px;
        }
        .table thead th {
            background: linear-gradient(90deg, #1e293b 0%, #334155 100%);
            color: #f8fafc;
            border: none;
            font-weight: 600;
            font-size: 0.88rem;
            letter-spacing: 0.02em;
            padding: 14px 16px;
            white-space: nowrap;
        }
        .table tbody td {
            padding: 14px 16px;
            border-color: #f1f5f9;
            white-space: nowrap;
        }
        .table-hover tbody tr {
            transition: background-color 0.2s ease, transform 0.2s ease;
        }
        .table-hover tbody tr:hover {
            background-color: #f0f9ff;
        }
        .user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, #3b82f6, #06b6d4);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .role-badge {
            padding: 6px 12px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.78rem;
            letter-spacing: 0.02em;
            box-shadow: 0 2px 6px rgba(13, 110, 253, 0.18);
        }
        .btn-edit-custom,
        .btn-delete-custom {
            border-radius: 8px;
            font-weight: 600;
            padding: 6px 12px;
            transition: all 0.2s ease;
        }
        .btn-edit-custom {
            box-shadow: 0 2px 6px rgba(245, 158, 11, 0.22);
        }
        .btn-edit-custom:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(245, 158, 11, 0.32);
        }
        .btn-delete-custom {
            box-shadow: 0 2px 6px rgba(220, 53, 69, 0.2);
        }
        .btn-delete-custom:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(220, 53, 69, 0.3);
        }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-content {
                width: 100%;
                padding: 16px;
            }
            .page-header-banner {
                padding: 16px 18px;
            }
            .page-header-banner h2 {
                font-size: 1.35rem;
            }
        }

        @media (max-width: 575.98px) {
            .main-content {
                padding: 12px;
            }
            .page-header-banner {
                border-radius: 12px;
                padding: 14px 16px;
            }
            .page-header-banner h2 {
                font-size: 1.18rem;
            }
            .page-header-banner .sub-text {
                font-size: 0.84rem;
            }
            .btn-add-custom {
                padding: 6px 12px;
                font-size: 0.84rem;
            }
            .table-card {
                border-radius: 12px;
            }
            .table-card .card-header {
                padding: 12px 14px;
            }
            .table thead th,
            .table tbody td {
                padding: 10px 12px;
                font-size: 0.84rem;
            }
            .user-avatar {
                width: 30px;
                height: 30px;
                font-size: 0.82rem;
                border-radius: 8px;
            }
            .btn-edit-custom,
            .btn-delete-custom {
                padding: 5px 9px;
                font-size: 0.78rem;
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
                <div class="page-header-banner mb-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                    <div>
                        <h2 class="mb-1 fw-bold">Manajemen Pengguna &amp; Hak Akses</h2>
                        <div class="sub-text">Kelola data staf, admin, dan peran akses sistem ACS Laundry</div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="button" class="btn btn-light text-primary btn-add-custom shadow-sm" data-bs-toggle="modal" data-bs-target="#modalTambahUser">
                            <i class="bi bi-person-plus-fill me-1"></i> Tambah Akun
                        </button>
                        <span class="badge rounded-pill bg-white text-primary px-3 py-2 fw-semibold shadow-sm">
                            <i class="bi bi-shield-lock-fill me-1"></i> ACS Laundry Panel
                        </span>
                    </div>
                </div>

                <?php if ($pesanSukses !== ''): ?>
                    <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 rounded-3 mb-3" role="alert">
                        <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($pesanSukses); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if ($pesanError !== ''): ?>
                    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 rounded-3 mb-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($pesanError); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="card shadow-sm border-0 table-card">
                    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi bi-people-fill text-primary fs-5"></i>
                            <span class="fw-bold text-dark">Daftar Akun Staf &amp; Admin</span>
                        </div>
                        <small class="text-muted">Tabel: <code>users</code></small>
                    </div>
                    <div class="card-body p-0 p-md-3">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Staf / Admin</th>
                                        <th>Username</th>
                                        <th>Hak Akses (Role)</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    try {
                                        // Ambil data dari tabel users
                                        $stmt = $pdo->query("SELECT * FROM users ORDER BY id ASC");
                                        $rows = $stmt->fetchAll();

                                        if (count($rows) > 0) {
                                            $no = 1;
                                            foreach ($rows as $row) {
                                                $idUser     = (int)($row['id'] ?? 0);
                                                $namaRaw    = $row['nama'] ?? $row['nama_staf'] ?? 'Admin';
                                                $emailRaw   = $row['email'] ?? $row['username'] ?? '';
                                                $roleRaw    = strtolower(trim($row['role'] ?? 'customer'));

                                                $namaTampil  = htmlspecialchars($namaRaw);
                                                $emailTampil = htmlspecialchars($emailRaw !== '' ? $emailRaw : '-');
                                                $roleTampil  = htmlspecialchars($roleRaw !== '' ? $roleRaw : 'customer');
                                                $inisial     = strtoupper(mb_substr(strip_tags($namaTampil), 0, 1, 'UTF-8'));

                                                $badgeClass = 'bg-primary';
                                                if (in_array($roleRaw, ['admin', 'owner'], true)) {
                                                    $badgeClass = 'bg-danger';
                                                } elseif (in_array($roleRaw, ['karyawan', 'employee'], true)) {
                                                    $badgeClass = 'bg-info text-dark';
                                                } else {
                                                    $badgeClass = 'bg-secondary';
                                                }

                                                echo "<tr>";
                                                echo "<td><span class='badge bg-light text-dark border fw-semibold'>" . $no++ . "</span></td>";
                                                echo "<td><div class='d-flex align-items-center gap-2'><span class='user-avatar'>" . $inisial . "</span><span class='fw-semibold text-dark'>" . $namaTampil . "</span></div></td>";
                                                echo "<td><span class='text-secondary fw-medium'><i class='bi bi-at text-info me-1'></i>" . $emailTampil . "</span></td>";
                                                echo "<td><span class='badge " . $badgeClass . " role-badge'><i class='bi bi-person-badge me-1'></i>" . $roleTampil . "</span></td>";
                                                echo "<td><div class='d-flex flex-wrap gap-1'>";
                                                echo "<button type='button' class='btn btn-sm btn-warning btn-edit-custom btn-edit-user' "
                                                    . "data-bs-toggle='modal' data-bs-target='#modalEditUser' "
                                                    . "data-id='" . $idUser . "' "
                                                    . "data-nama='" . htmlspecialchars($namaRaw, ENT_QUOTES, 'UTF-8') . "' "
                                                    . "data-email='" . htmlspecialchars($emailRaw, ENT_QUOTES, 'UTF-8') . "' "
                                                    . "data-role='" . htmlspecialchars($roleRaw, ENT_QUOTES, 'UTF-8') . "'>"
                                                    . "<i class='bi bi-pencil-square me-1'></i>Edit</button>";
                                                echo "<form method='POST' action='' class='d-inline' onsubmit=\"return confirm('Yakin ingin menghapus akun " . htmlspecialchars($namaRaw, ENT_QUOTES, 'UTF-8') . " (" . htmlspecialchars($roleRaw, ENT_QUOTES, 'UTF-8') . ")?');\">"
                                                    . "<input type='hidden' name='id_hapus' value='" . $idUser . "'>"
                                                    . "<button type='submit' name='hapus_user' class='btn btn-sm btn-danger btn-delete-custom'>"
                                                    . "<i class='bi bi-trash3 me-1'></i>Hapus</button></form>";
                                                echo "</div></td>";
                                                echo "</tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='5' class='text-center text-muted py-4'><i class='bi bi-inbox fs-4 d-block mb-1 text-secondary'></i>Belum ada data pengguna.</td></tr>";
                                        }
                                    } catch (PDOException $e) {
                                        echo "<tr><td colspan='5' class='text-center text-danger py-4'><i class='bi bi-exclamation-triangle-fill fs-4 d-block mb-1'></i>Data admin belum tersedia.</td></tr>";
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH & SIMPAN AKUN BARU -->
    <div class="modal fade" id="modalTambahUser" tabindex="-1" aria-labelledby="modalTambahUserLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form method="POST" action="">
                    <div class="modal-header bg-success text-white rounded-top-4">
                        <h5 class="modal-title fw-bold" id="modalTambahUserLabel">
                            <i class="bi bi-person-plus-fill me-2"></i>Tambah Akun &amp; Hak Akses
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label for="tambahNama" class="form-label fw-semibold">Nama Lengkap</label>
                            <input type="text" class="form-control" id="tambahNama" name="nama" placeholder="Masukkan nama lengkap" required>
                        </div>

                        <div class="mb-3">
                            <label for="tambahEmail" class="form-label fw-semibold">Email / Username</label>
                            <input type="text" class="form-control" id="tambahEmail" name="email" placeholder="contoh@email.com" required>
                        </div>

                        <div class="mb-3">
                            <label for="tambahRole" class="form-label fw-semibold">Hak Akses (Role)</label>
                            <select class="form-select" id="tambahRole" name="role" required>
                                <option value="admin">admin</option>
                                <option value="owner">owner</option>
                                <option value="karyawan">karyawan</option>
                                <option value="employee">employee</option>
                                <option value="customer" selected>customer</option>
                            </select>
                        </div>

                        <div class="mb-0">
                            <label for="tambahPassword" class="form-label fw-semibold">Password</label>
                            <input type="password" class="form-control" id="tambahPassword" name="password" placeholder="Masukkan password akun" required>
                        </div>
                    </div>
                    <div class="modal-footer bg-light rounded-bottom-4">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="simpan_tambah" class="btn btn-success fw-semibold">
                            <i class="bi bi-check-lg me-1"></i>Simpan Akun
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL EDIT & SIMPAN PERUBAHAN PENGGUNA & HAK AKSES -->
    <div class="modal fade" id="modalEditUser" tabindex="-1" aria-labelledby="modalEditUserLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <form method="POST" action="">
                    <div class="modal-header bg-primary text-white rounded-top-4">
                        <h5 class="modal-title fw-bold" id="modalEditUserLabel">
                            <i class="bi bi-pencil-square me-2"></i>Edit Pengguna &amp; Hak Akses
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <input type="hidden" name="id" id="editUserId">

                        <div class="mb-3">
                            <label for="editNama" class="form-label fw-semibold">Nama Lengkap</label>
                            <input type="text" class="form-control" id="editNama" name="nama" required>
                        </div>

                        <div class="mb-3">
                            <label for="editEmail" class="form-label fw-semibold">Email / Username</label>
                            <input type="text" class="form-control" id="editEmail" name="email" required>
                        </div>

                        <div class="mb-3">
                            <label for="editRole" class="form-label fw-semibold">Hak Akses (Role)</label>
                            <select class="form-select" id="editRole" name="role" required>
                                <option value="admin">admin</option>
                                <option value="owner">owner</option>
                                <option value="karyawan">karyawan</option>
                                <option value="employee">employee</option>
                                <option value="customer">customer</option>
                            </select>
                        </div>

                        <div class="mb-0">
                            <label for="editPassword" class="form-label fw-semibold">Password Baru <small class="text-muted fw-normal">(Kosongkan jika tidak diubah)</small></label>
                            <input type="password" class="form-control" id="editPassword" name="password_baru" placeholder="Masukkan password baru jika ingin mengganti">
                        </div>
                    </div>
                    <div class="modal-footer bg-light rounded-bottom-4">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="simpan_edit" class="btn btn-primary fw-semibold">
                            <i class="bi bi-check-lg me-1"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.btn-edit-user').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('editUserId').value = this.getAttribute('data-id') || '';
                document.getElementById('editNama').value = this.getAttribute('data-nama') || '';
                document.getElementById('editEmail').value = this.getAttribute('data-email') || '';
                document.getElementById('editRole').value = this.getAttribute('data-role') || 'customer';
                document.getElementById('editPassword').value = '';
            });
        });
    </script>
</body>
</html>