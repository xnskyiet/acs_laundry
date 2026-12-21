<?php
session_start();
require_once '../assets/config/database.php';

// Pastikan hanya role Karyawan / Operasional yang bisa akses
if (!isset($_SESSION['user_logged']) && !isset($_SESSION['karyawan_logged'])) {
    header("Location: ../login.php");
    exit();
}

$pesan = '';

// Karyawan Update Status Pengerjaan Cucian
if (isset($_POST['update_pengerjaan'])) {
    $id_transaksi = intval($_POST['id_transaksi']);
    $status_baru  = trim($_POST['status_cucian']);

    try {
        $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
        $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

        $stmt = $pdo->prepare("UPDATE transaksi SET status_cucian = :status WHERE {$col_t_id} = :id");
        $stmt->execute(['status' => $status_baru, 'id' => $id_transaksi]);

        $pesan = "<div class='alert alert-success alert-dismissible fade show py-2'>
                    <small><i class='fas fa-check-circle me-1'></i> Status cucian #TRX-$id_transaksi berhasil diperbarui menjadi <strong>" . htmlspecialchars($status_baru) . "</strong></small>
                    <button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button>
                  </div>";
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal update status: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Operasional Karyawan - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-light">

    <div class="container py-4">
        <h3 class="fw-bold text-dark mb-4">🧺 Portal Pengerjaan Cucian Karyawan</h3>

        <?= $pesan; ?>

        <div class="card border-0 shadow-sm p-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-primary">
                        <tr>
                            <th>No</th>
                            <th>ID Transaksi</th>
                            <th>Status Saat Ini</th>
                            <th style="min-width: 280px;">Filter & Update Progress Pengerjaan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        try {
                            $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
                            $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

                            $stmt = $pdo->query("SELECT * FROM transaksi ORDER BY {$col_t_id} DESC");
                            $rows = $stmt->fetchAll();

                            if (count($rows) > 0) {
                                $no = 1;
                                $options = [
                                    'Sedang Dicuci / Diproses',
                                    'Sedang Dikeringkan',
                                    'Sedang Disetrika',
                                    'Cucian Selesai (Siap Diambil/Diantar)',
                                    'Selesai Transaksi'
                                ];

                                foreach ($rows as $r) {
                                    $id_trx = $r[$col_t_id];
                                    $status = $r['status_cucian'] ?? 'Sedang Dicuci / Diproses';

                                    echo "<tr>
                                            <td>" . $no++ . "</td>
                                            <td><strong class='text-primary'>#TRX-" . $id_trx . "</strong></td>
                                            <td><span class='badge bg-info text-dark px-3 py-2 fs-6'>" . htmlspecialchars($status) . "</span></td>
                                            <td>
                                                <form method='POST' class='d-flex gap-2 align-items-center'>
                                                    <input type='hidden' name='id_transaksi' value='" . $id_trx . "'>
                                                    <select name='status_cucian' class='form-select form-select-sm' required>";
                                                        foreach ($options as $opt) {
                                                            $selected = (strtolower($status) == strtolower($opt)) ? 'selected' : '';
                                                            echo "<option value='" . htmlspecialchars($opt) . "' $selected>" . htmlspecialchars($opt) . "</option>";
                                                        }
                                    echo "              </select>
                                                    <button type='submit' name='update_pengerjaan' class='btn btn-primary btn-sm fw-bold text-nowrap'>
                                                        <i class='fas fa-sync-alt me-1'></i> Simpan Progress
                                                    </button>
                                                </form>
                                            </td>
                                          </tr>";
                                }
                            } else {
                                echo '<tr><td colspan="4" class="text-center text-muted py-4">Belum ada tugas pesanan pengerjaan.</td></tr>';
                            }
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="4" class="text-center text-danger">Gagal membaca data pesanan.</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>