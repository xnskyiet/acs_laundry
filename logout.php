<?php
session_start();
$sudah_logout = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['konfirmasi_logout'])) {
    session_unset();
    session_destroy();
    $sudah_logout = true;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keluar - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            overflow: hidden;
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
        .logout-card {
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
            text-align: center;
        }
        .logout-header {
            background: linear-gradient(135deg, rgba(30, 58, 138, 0.55) 0%, rgba(2, 132, 199, 0.45) 100%);
            color: #ffffff;
            padding: 28px 22px 22px 22px;
            position: relative;
            border-bottom: 1px solid rgba(255, 255, 255, 0.35);
        }
        .logout-header > * { position: relative; z-index: 1; }
        .logout-icon-ring {
            width: 68px;
            height: 68px;
            margin: 0 auto 12px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.22);
            border: 1px solid rgba(255, 255, 255, 0.38);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.7rem;
        }
        .logout-body {
            padding: 28px 26px;
            background-color: transparent;
            position: relative;
        }
        .logout-body > * { position: relative; z-index: 1; }
        .btn-logout-grad {
            background: linear-gradient(135deg, #ef4444 0%, #db2777 100%);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            font-weight: 700;
            padding: 10px 18px;
            border-radius: 14px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-logout-grad:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(219, 39, 119, 0.35);
            color: #ffffff;
        }
        .btn-login-grad {
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 100%);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            font-weight: 700;
            padding: 10px 18px;
            border-radius: 14px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-login-grad:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(29, 78, 216, 0.38);
            background: linear-gradient(135deg, #1d4ed8 0%, #0369a1 100%);
            color: #ffffff;
        }
    </style>
</head>
<body>
    <div class="card logout-card">
        <div class="logout-header">
            <div class="logout-icon-ring">
                <i class="fas <?= $sudah_logout ? 'fa-check-circle' : 'fa-right-from-bracket'; ?>"></i>
            </div>
            <h4 class="fw-bold mb-1">ACS Laundry</h4>
            <p class="mb-0 small text-white-50">
                <?= $sudah_logout ? 'Sesi Anda telah berakhir dengan aman' : 'Konfirmasi keluar dari sistem'; ?>
            </p>
        </div>
        <div class="logout-body">
            <?php if ($sudah_logout): ?>
                <div class="alert alert-success border-0 rounded-3 py-2 small mb-4">
                    <i class="fas fa-shield-check me-1"></i> Anda telah berhasil <strong>Logout</strong>.
                </div>
                <div class="d-grid gap-2">
                    <a href="login.php" class="btn btn-login-grad shadow-sm">
                        <i class="fas fa-sign-in-alt me-1"></i> Login Kembali
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-3">
                        <i class="fas fa-home me-1"></i> Kembali ke Beranda
                    </a>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-4">
                    Apakah Anda yakin ingin keluar dari akun <strong>ACS Laundry</strong> saat ini?
                </p>
                <form method="POST" class="d-grid gap-2">
                    <button type="submit" name="konfirmasi_logout" class="btn btn-logout-grad shadow-sm">
                        <i class="fas fa-sign-out-alt me-1"></i> Ya, Keluar Sekarang
                    </button>
                    <a href="javascript:history.back()" class="btn btn-outline-primary btn-sm fw-semibold rounded-3">
                        <i class="fas fa-arrow-left me-1"></i> Batal & Kembali
                    </a>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>