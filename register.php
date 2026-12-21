<?php
// register.php
session_start();
require_once 'assets/config/database.php';

$error = '';
$success = '';

if (isset($_POST['register'])) {
    $nama     = trim($_POST['nama']);
    $email    = trim($_POST['email']);
    $password = trim($_POST['password']);
    $confirm  = trim($_POST['confirm_password']);

    if ($password !== $confirm) {
        $error = "Konfirmasi password tidak cocok!";
    } else {
        try {
            // Cek apakah email sudah terdaftar
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
            $stmt->execute(['email' => $email]);
            if ($stmt->fetchColumn() > 0) {
                $error = "Email sudah terdaftar! Silakan gunakan email lain atau login.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                $role = 'customer'; // Kunci utama: simpan sebagai customer

                // Cek ketersediaan kolom username & role/level di tabel users
                $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
                $has_username = in_array('username', $cols);
                $col_role     = in_array('role', $cols) ? 'role' : (in_array('level', $cols) ? 'level' : 'role');

                if ($has_username) {
                    $stmt = $pdo->prepare("INSERT INTO users (nama, email, username, password, {$col_role}) VALUES (:nama, :email, :email, :password, :role)");
                } else {
                    $stmt = $pdo->prepare("INSERT INTO users (nama, email, password, {$col_role}) VALUES (:nama, :email, :password, :role)");
                }

                $stmt->execute([
                    'nama'     => $nama,
                    'email'    => $email,
                    'password' => $hashed_password,
                    'role'     => $role
                ]);

                $success = "Pendaftaran berhasil! Silahkan login.";
            }
        } catch (PDOException $e) {
            $error = "Terjadi kesalahan sistem: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.62) 0%, rgba(2, 132, 199, 0.58) 55%, rgba(29, 78, 216, 0.65) 100%),
                        url('https://images.unsplash.com/photo-1582735689369-4fe89db7114c?q=80&w=1400&auto=format&fit=crop') center/cover fixed no-repeat;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background: radial-gradient(circle at top left, rgba(56, 189, 248, 0.25), transparent 55%),
                        radial-gradient(circle at bottom right, rgba(37, 99, 235, 0.3), transparent 55%);
            pointer-events: none;
            z-index: 0;
        }
        .register-card {
            width: 100%;
            max-width: 440px;
            border: 1px solid rgba(255, 255, 255, 0.42);
            border-radius: 26px;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.38);
            overflow: hidden;
            position: relative;
            z-index: 1;
            background: rgba(239, 246, 255, 0.78);
            backdrop-filter: blur(16px) saturate(135%);
            -webkit-backdrop-filter: blur(16px) saturate(135%);
        }
        .register-header {
            background: linear-gradient(135deg, rgba(2, 132, 199, 0.55) 0%, rgba(30, 58, 138, 0.5) 100%);
            color: #ffffff;
            text-align: center;
            padding: 28px 22px 22px 22px;
            position: relative;
            border-bottom: 1px solid rgba(255, 255, 255, 0.35);
        }
        .register-header h3 {
            margin: 0;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        .register-body {
            padding: 28px;
            background-color: transparent;
            position: relative;
        }
        .form-control {
            background: rgba(255, 255, 255, 0.72) !important;
            color: #0f172a !important;
        }
        .form-control:focus {
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.18);
            border-color: #0284c7;
            background: rgba(255, 255, 255, 0.9) !important;
        }
        .input-group-text {
            background: rgba(219, 234, 254, 0.75) !important;
            color: #1d4ed8 !important;
            border-color: rgba(147, 197, 253, 0.85) !important;
        }
        .btn-register {
            background: linear-gradient(135deg, #0284c7 0%, #2563eb 100%);
            border: 1px solid rgba(255, 255, 255, 0.25);
            font-weight: 700;
            letter-spacing: 0.03em;
            padding: 11px;
            border-radius: 14px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-register:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(2, 132, 199, 0.38);
            background: linear-gradient(135deg, #0369a1 0%, #1d4ed8 100%);
        }
        .toggle-password {
            cursor: pointer;
        }
        @media (max-width: 576px) {
            .register-body {
                padding: 20px;
            }
            .register-header {
                padding: 20px 15px;
            }
        }
    </style>
</head>
<body>

    <div class="card register-card">
        <div class="register-header">
            <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                <i class="fas fa-user-plus me-1"></i> Registrasi Pelanggan
            </span>
            <h3>🏢 ACS Laundry</h3>
            <p class="text-muted mb-0 text-white-50">Daftar Akun</p>
        </div>
        <div class="register-body">
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show py-2 border-0 rounded-3" role="alert">
                    <small><?= htmlspecialchars($error); ?></small>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success alert-dismissible fade show py-2 border-0 rounded-3" role="alert">
                    <small><?= htmlspecialchars($success); ?> <a href="login.php" class="fw-bold">Klik Login</a></small>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Nama Lengkap</label>
                    <div class="input-group">
                        <span class="input-group-text bg-teal-subtle bg-light text-primary border-primary-subtle"><i class="fas fa-id-card"></i></span>
                        <input type="text" name="nama" class="form-control border-primary-subtle" placeholder="Masukkan nama lengkap" required autocomplete="off">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Email</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-primary border-primary-subtle"><i class="fas fa-envelope"></i></span>
                        <input type="email" name="email" class="form-control border-primary-subtle" placeholder="Masukkan alamat email" required autocomplete="off">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-primary border-primary-subtle"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" id="password" class="form-control border-primary-subtle" placeholder="Buat password" required autocomplete="new-password">
                        <span class="input-group-text bg-white border-primary-subtle toggle-password" onclick="togglePassword('password', 'eye-password')">
                            <i class="fas fa-eye text-muted" id="eye-password"></i>
                        </span>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">Konfirmasi Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-primary border-primary-subtle"><i class="fas fa-check-circle"></i></span>
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control border-primary-subtle" placeholder="Ulangi password" required autocomplete="new-password">
                        <span class="input-group-text bg-white border-primary-subtle toggle-password" onclick="togglePassword('confirm_password', 'eye-confirm')">
                            <i class="fas fa-eye text-muted" id="eye-confirm"></i>
                        </span>
                    </div>
                </div>

                <button type="submit" name="register" class="btn btn-register btn-primary w-100 text-white shadow-sm mb-3">Daftar Akun</button>
            </form>

            <div class="text-center mt-3">
                <small class="text-muted">Sudah punya akun? <a href="login.php" class="text-decoration-none fw-semibold" style="color: #1d4ed8;">Login Sekarang</a></small>
            </div>

            <!-- Tombol Kembali ke Beranda -->
            <div class="text-center mt-2">
                <small><a href="index.php" class="text-decoration-none text-secondary"><i class="fas fa-arrow-left me-1"></i> Kembali ke Beranda</a></small>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword(inputId, iconId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            
            if (input.type === "password") {
                input.type = "text";
                icon.classList.remove("fa-eye");
                icon.classList.add("fa-eye-slash");
            } else {
                input.type = "password";
                icon.classList.remove("fa-eye-slash");
                icon.classList.add("fa-eye");
            }
        }
    </script>
</body>
</html>