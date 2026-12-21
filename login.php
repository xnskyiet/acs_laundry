<?php
// login.php
session_start();
require_once 'assets/config/database.php'; 

$error = '';

if (isset($_POST['login'])) {
    $input_login = trim($_POST['username']); 
    $password    = trim($_POST['password']);

    try {
        // Query aman untuk mencari berdasarkan email atau nama
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR nama = ?");
        // Menggunakan array terindeks agar parameter tanda tanya (?) cocok dengan input
        $stmt->execute([$input_login, $input_login]);
        $user = $stmt->fetch();

        if ($user) {
            $password_matches = false;

            if (isset($user['password'])) {
                // Mendukung password ter-hash (customer baru) maupun teks biasa (admin/karyawan lama)
                if (password_verify($password, $user['password'])) {
                    $password_matches = true;
                } elseif ($password === $user['password']) {
                    $password_matches = true;
                }
            }

            if ($password_matches) {
                $role = strtolower(trim($user['role'] ?? 'customer'));

                $_SESSION['admin_logged'] = true;
                $_SESSION['user'] = [
                    'id'       => $user['id'] ?? null,
                    'username' => $user['email'] ?? 'User',
                    'nama'     => $user['nama'] ?? 'User',
                    'role'     => $role
                ];

                // Redirect berdasarkan role masing-masing
                if (in_array($role, ['admin', 'owner'])) {
                    header("Location: admin/index.php");
                    exit();
                } elseif (in_array($role, ['karyawan', 'employee'])) {
                    header("Location: employee/index.php");
                    exit();
                } else {
                    header("Location: customer/index.php");
                    exit();
                }
            } else {
                $error = "Password yang Anda masukkan salah!";
            }
        } else {
            $error = "Akun dengan Email tersebut tidak ditemukan!";
        }
    } catch (PDOException $e) {
        $error = "Terjadi kesalahan sistem: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ACS Laundry</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome untuk ikon mata -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.62) 0%, rgba(29, 78, 216, 0.58) 55%, rgba(2, 132, 199, 0.62) 100%),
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
            background: radial-gradient(circle at top right, rgba(56, 189, 248, 0.25), transparent 55%),
                        radial-gradient(circle at bottom left, rgba(29, 78, 216, 0.3), transparent 55%);
            pointer-events: none;
            z-index: 0;
        }
        .login-card {
            width: 100%;
            max-width: 420px;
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
        .login-header {
            background: linear-gradient(135deg, rgba(30, 58, 138, 0.55) 0%, rgba(2, 132, 199, 0.45) 100%);
            color: #ffffff;
            text-align: center;
            padding: 28px 22px 22px 22px;
            position: relative;
            border-bottom: 1px solid rgba(255, 255, 255, 0.35);
        }
        .login-header h3 {
            margin: 0;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        .login-body {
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
        .password-container {
            position: relative;
        }
        .toggle-password {
            position: relative;
            cursor: pointer;
            color: #1d4ed8;
        }
        .btn-login {
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 100%);
            border: 1px solid rgba(255, 255, 255, 0.25);
            font-weight: 700;
            letter-spacing: 0.03em;
            padding: 11px;
            border-radius: 14px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-login:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(29, 78, 216, 0.38);
            background: linear-gradient(135deg, #1d4ed8 0%, #0369a1 100%);
        }
    </style>
</head>
<body>

    <div class="card login-card">
        <div class="login-header">
            <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                <i class="fas fa-sparkles me-1"></i> Portal Akses
            </span>
            <h3>🏢 ACS Laundry</h3>
            <p class="text-muted mb-0 text-white-50">Silakan login untuk masuk ke sistem</p>
        </div>
        <div class="login-body">
            
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show py-2 border-0 rounded-3" role="alert">
                    <small><?= htmlspecialchars($error); ?></small>
                    <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Email</label>
                    <div class="input-group">
                        <span class="input-group-text bg-primary-subtle text-primary border-primary-subtle"><i class="fas fa-envelope"></i></span>
                        <input type="text" name="username" class="form-control border-primary-subtle" placeholder="Masukkan Email Anda" required autocomplete="off">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">Password</label>
                    <div class="input-group password-container">
                        <span class="input-group-text bg-primary-subtle text-primary border-primary-subtle"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" id="passwordField" class="form-control border-primary-subtle border-end-0" placeholder="Masukkan password" required autocomplete="new-password">
                        <span class="input-group-text bg-white border-primary-subtle border-start-0">
                            <i class="fas fa-eye toggle-password" id="togglePassword"></i>
                        </span>
                    </div>
                </div>

                <button type="submit" name="login" class="btn btn-login btn-primary w-100 text-white shadow-sm mb-3">LOGIN</button>
            </form>

            <div class="text-center mt-3">
                <small class="text-muted">Belum punya akun? <a href="register.php" class="text-decoration-none fw-semibold" style="color: #1d4ed8;">Daftar Sekarang</a></small>
            </div>

            <div class="text-center mt-2">
                <small><a href="index.php" class="text-decoration-none text-secondary"><i class="fas fa-arrow-left me-1"></i> Kembali ke Beranda</a></small>
            </div>
        </div>
    </div>

    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordField = document.getElementById('passwordField');

        togglePassword.addEventListener('click', function () {
            const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordField.setAttribute('type', type);
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>