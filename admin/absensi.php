<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    header("Location: ../login.php");
    exit();
}

// Deteksi struktur kolom tabel karyawan & absensi secara dinamis
$col_k_id = 'id_karyawan';
$col_k_nama = 'nama_karyawan';
$col_a_fk = 'id_karyawan';

try {
    $cols_k = $pdo->query("SHOW COLUMNS FROM karyawan")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($cols_k)) {
        $col_k_id = in_array('id_karyawan', $cols_k, true) ? 'id_karyawan' : (in_array('id', $cols_k, true) ? 'id' : $cols_k[0]);
        $col_k_nama = in_array('nama_karyawan', $cols_k, true) ? 'nama_karyawan' : (in_array('nama', $cols_k, true) ? 'nama' : $cols_k[0]);
    }

    $cols_a = $pdo->query("SHOW COLUMNS FROM absensi")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($cols_a)) {
        foreach (['id_karyawan', 'karyawan_id', 'id_user', 'user_id', 'id'] as $candidate) {
            if (in_array($candidate, $cols_a, true)) {
                $col_a_fk = $candidate;
                break;
            }
        }
    }
} catch (PDOException $e) {
    // Gunakan fallback nama kolom default jika query struktur gagal
}

// Helper resolve path foto bukti absensi agar kompatibel dengan berbagai folder & format penyimpanan
function resolveFotoBuktiAdmin(array $row): string {
    $kandidatKolom = ['foto', 'foto_bukti', 'bukti_foto', 'foto_absen', 'foto_masuk', 'foto_keluar', 'gambar', 'image', 'bukti'];
    $raw = '';
    foreach ($kandidatKolom as $col) {
        if (isset($row[$col]) && is_string($row[$col])) {
            $val = trim($row[$col]);
            if ($val !== '' && $val !== '-' && strtolower($val) !== 'null') {
                $raw = $val;
                break;
            }
        }
    }

    if ($raw === '') {
        return '';
    }

    if (preg_match('#^(https?://|data:image/)#i', $raw)) {
        return $raw;
    }

    $bersih = ltrim(str_replace('\\', '/', $raw), '/');
    while (strpos($bersih, '../') === 0) {
        $bersih = substr($bersih, 3);
    }

    $kandidatUrl = [];
    if (strpos($bersih, 'uploads/') === 0) {
        $kandidatUrl[] = '../' . $bersih;
        $kandidatUrl[] = '../../' . $bersih;
        $kandidatUrl[] = '/' . $bersih;
    } else {
        $kandidatUrl[] = '../uploads/karyawan/' . $bersih;
        $kandidatUrl[] = '../uploads/' . $bersih;
        $kandidatUrl[] = '../uploads/absensi/' . $bersih;
        $kandidatUrl[] = '../assets/uploads/' . $bersih;
        $kandidatUrl[] = '../../uploads/' . $bersih;
    }

    foreach ($kandidatUrl as $url) {
        if (strpos($url, '/') === 0) {
            $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
            if ($docRoot !== '' && is_file($docRoot . $url)) {
                return $url;
            }
        } else {
            $real = realpath(__DIR__ . '/' . $url);
            if ($real !== false && is_file($real)) {
                return $url;
            }
        }
    }

    return $kandidatUrl[0] ?? '';
}

// Siapkan data absensi, mapping karyawan, dan rekap per hari (Hadir, Izin, Tidak Hadir)
$list = [];
$karyawan_map = [];
$rekap_harian = [];
$db_error_msg = '';

try {
    $stmtAbs = $pdo->query("SELECT * FROM absensi ORDER BY 1 DESC");
    $list = $stmtAbs->fetchAll(PDO::FETCH_ASSOC);

    $k_stmt = $pdo->query("SELECT * FROM karyawan");
    while ($k_row = $k_stmt->fetch(PDO::FETCH_ASSOC)) {
        $k_id = $k_row[$col_k_id] ?? 1;
        $k_name = $k_row[$col_k_nama] ?? 'Staf';
        $karyawan_map[$k_id] = $k_name;
    }

    foreach ($list as $row) {
        $tgl = $row['tanggal'] ?? $row['tgl'] ?? $row['date'] ?? date('Y-m-d');
        $status_raw = trim((string)($row['status_kehadiran'] ?? $row['status'] ?? 'Hadir'));
        $status_lower = strtolower($status_raw);

        if (!isset($rekap_harian[$tgl])) {
            $rekap_harian[$tgl] = [
                'hadir' => 0,
                'izin' => 0,
                'tidak_hadir' => 0,
                'total' => 0
            ];
        }

        if (
            strpos($status_lower, 'tidak') !== false ||
            strpos($status_lower, 'alpha') !== false ||
            strpos($status_lower, 'alpa') !== false ||
            strpos($status_lower, 'absen') !== false ||
            strpos($status_lower, 'mangkir') !== false ||
            strpos($status_lower, 'bolos') !== false
        ) {
            $rekap_harian[$tgl]['tidak_hadir']++;
        } elseif (
            strpos($status_lower, 'izin') !== false ||
            strpos($status_lower, 'ijin') !== false ||
            strpos($status_lower, 'sakit') !== false ||
            strpos($status_lower, 'cuti') !== false
        ) {
            $rekap_harian[$tgl]['izin']++;
        } else {
            $rekap_harian[$tgl]['hadir']++;
        }
        $rekap_harian[$tgl]['total']++;
    }

    krsort($rekap_harian);
} catch (PDOException $e) {
    $db_error_msg = $e->getMessage();
}

$tanggal_terpilih = isset($_GET['tanggal']) ? (string)$_GET['tanggal'] : '';
if ($tanggal_terpilih === '' && !empty($rekap_harian)) {
    $keys = array_keys($rekap_harian);
    $tanggal_terpilih = (string)$keys[0];
}
$ringkasan_aktif = $rekap_harian[$tanggal_terpilih] ?? ['hadir' => 0, 'izin' => 0, 'tidak_hadir' => 0, 'total' => 0];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Rekap Absensi - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html { font-size: 16px; min-height: 100%; overflow-x: hidden; }
        body {
            background-color: #f1f5f9;
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 0.95rem;
            margin: 0;
            min-height: 100vh;
            color: #0f172a;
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
        .main-content { flex: 1; min-width: 0; padding: 28px; overflow-y: auto; max-width: 1480px; width: 100%; }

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

        .card-custom { background: white; border-radius: 14px; border: 1px solid #e2e8f0; box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.06); }
        .table { font-size: 0.92rem; }

        .rekap-banner {
            background: linear-gradient(135deg, #0369a1 0%, #0284c7 55%, #0ea5e9 100%);
            color: #ffffff;
            border-radius: 14px;
            padding: 22px 26px;
            margin-bottom: 22px;
            box-shadow: 0 12px 24px -8px rgba(2, 132, 199, 0.35);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
        }

        .stat-box {
            border-radius: 12px;
            padding: 16px 18px;
            color: #ffffff;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            height: 100%;
        }

        .stat-hadir { background: linear-gradient(135deg, #059669, #10b981); }
        .stat-izin { background: linear-gradient(135deg, #d97706, #f59e0b); }
        .stat-tidak { background: linear-gradient(135deg, #dc2626, #ef4444); }
        .stat-total { background: linear-gradient(135deg, #4f46e5, #6366f1); }

        .stat-num { font-size: 1.65rem; font-weight: 800; line-height: 1.1; }
        .stat-label { font-size: 0.82rem; font-weight: 600; opacity: 0.95; }
        .stat-icon { font-size: 1.8rem; opacity: 0.85; }

        .rekap-table thead th {
            background: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 100%);
            color: #0369a1;
            font-weight: 700;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 2px solid #7dd3fc;
            white-space: nowrap;
        }

        .rekap-table tbody tr:nth-child(even) { background-color: #f8fafc; }
        .rekap-table tbody tr:hover { background-color: #f0f9ff; }

        .foto-bukti-thumb {
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .foto-bukti-thumb:hover {
            transform: scale(1.08);
            box-shadow: 0 4px 12px rgba(2, 132, 199, 0.35);
        }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content { padding: 16px 14px; }
            .rekap-banner { padding: 18px; }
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
                <div class="rekap-banner">
                    <div>
                        <h3 class="fw-bold m-0"><i class="fas fa-calendar-check me-2"></i>Rekapitulasi Absensi Karyawan</h3>
                    </div>
                    <?php if (!empty($rekap_harian)): ?>
                        <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
                            <label for="pilihTanggal" class="small fw-semibold text-white mb-0"><i class="far fa-calendar-alt me-1"></i>Tanggal:</label>
                            <select name="tanggal" id="pilihTanggal" class="form-select form-select-sm fw-semibold" style="width: auto;" onchange="this.form.submit()">
                                <?php foreach ($rekap_harian as $tgl_opt => $r_opt): ?>
                                    <option value="<?= htmlspecialchars((string)$tgl_opt); ?>" <?= ((string)$tgl_opt === $tanggal_terpilih) ? 'selected' : ''; ?>>
                                        <?= htmlspecialchars((string)$tgl_opt); ?> (<?= (int)$r_opt['total']; ?> data)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Ringkasan Total Hadir, Izin & Tidak Hadir pada Tanggal Terpilih -->
                <div class="row g-3 mb-4">
                    <div class="col-6 col-lg-3">
                        <div class="stat-box stat-hadir">
                            <div>
                                <div class="stat-label">Hadir (<?= htmlspecialchars($tanggal_terpilih ?: '-'); ?>)</div>
                                <div class="stat-num"><?= (int)$ringkasan_aktif['hadir']; ?> <span class="fs-6 fw-semibold">Orang</span></div>
                            </div>
                            <i class="fas fa-user-check stat-icon"></i>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-box stat-izin">
                            <div>
                                <div class="stat-label">Izin (<?= htmlspecialchars($tanggal_terpilih ?: '-'); ?>)</div>
                                <div class="stat-num"><?= (int)$ringkasan_aktif['izin']; ?> <span class="fs-6 fw-semibold">Orang</span></div>
                            </div>
                            <i class="fas fa-user-clock stat-icon"></i>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-box stat-tidak">
                            <div>
                                <div class="stat-label">Tidak Hadir (<?= htmlspecialchars($tanggal_terpilih ?: '-'); ?>)</div>
                                <div class="stat-num"><?= (int)$ringkasan_aktif['tidak_hadir']; ?> <span class="fs-6 fw-semibold">Orang</span></div>
                            </div>
                            <i class="fas fa-user-times stat-icon"></i>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="stat-box stat-total">
                            <div>
                                <div class="stat-label">Total Tercatat (<?= htmlspecialchars($tanggal_terpilih ?: '-'); ?>)</div>
                                <div class="stat-num"><?= (int)$ringkasan_aktif['total']; ?> <span class="fs-6 fw-semibold">Orang</span></div>
                            </div>
                            <i class="fas fa-users stat-icon"></i>
                        </div>
                    </div>
                </div>

                <!-- Tabel Rekap Total Per Hari -->
                <div class="card card-custom p-4 mb-4">
                    <h5 class="fw-bold text-dark mb-3"><i class="fas fa-chart-bar text-primary me-2"></i>Rekap Total Kehadiran</h5>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 rekap-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal</th>
                                    <th class="text-center">Hadir</th>
                                    <th class="text-center">Izin</th>
                                    <th class="text-center">Tidak Hadir</th>
                                    <th class="text-center">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($db_error_msg)): ?>
                                    <tr><td colspan="6" class="text-center text-danger py-3">Gagal memuat rekap harian: <?= htmlspecialchars($db_error_msg); ?></td></tr>
                                <?php elseif (empty($rekap_harian)): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-3">Belum ada rekap absensi harian.</td></tr>
                                <?php else: ?>
                                    <?php $no_r = 1; foreach ($rekap_harian as $tgl_key => $rk): ?>
                                        <?php $is_selected = ((string)$tgl_key === $tanggal_terpilih); ?>
                                        <tr class="<?= $is_selected ? 'table-info' : ''; ?>">
                                            <td><?= $no_r++; ?></td>
                                            <td class="fw-bold">
                                                <a href="?tanggal=<?= urlencode((string)$tgl_key); ?>" class="text-decoration-none text-dark">
                                                    <i class="far fa-calendar me-1 text-primary"></i><?= htmlspecialchars((string)$tgl_key); ?>
                                                </a>
                                            </td>
                                            <td class="text-center"><span class="badge bg-success px-3 py-2"><?= (int)$rk['hadir']; ?> Orang</span></td>
                                            <td class="text-center"><span class="badge bg-warning text-dark px-3 py-2"><?= (int)$rk['izin']; ?> Orang</span></td>
                                            <td class="text-center"><span class="badge bg-danger px-3 py-2"><?= (int)$rk['tidak_hadir']; ?> Orang</span></td>
                                            <td class="text-center"><span class="badge bg-primary px-3 py-2"><?= (int)$rk['total']; ?> Orang</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tabel Detail Absensi -->
                <div class="card card-custom p-4">
                    <h5 class="fw-bold text-dark mb-3"><i class="fas fa-list-ul text-primary me-2"></i>Detail Log Absensi Karyawan</h5>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 rekap-table">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Karyawan</th>
                                    <th>Tanggal</th>
                                    <th>Jam Masuk</th>
                                    <th>Jam Keluar</th>
                                    <th>Status Kehadiran</th>
                                    <th>Foto Bukti</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($db_error_msg)): ?>
                                    <tr><td colspan="8" class="text-center text-danger">Gagal memuat data absensi: <?= htmlspecialchars($db_error_msg); ?></td></tr>
                                <?php elseif (count($list) > 0): ?>
                                    <?php $no = 1; foreach ($list as $row): ?>
                                        <?php
                                        $emp_id = 0;
                                        foreach ([$col_a_fk, 'id_karyawan', 'karyawan_id', 'id_user', 'user_id', 'id'] as $col) {
                                            if (isset($row[$col]) && $row[$col] !== '') {
                                                $emp_id = $row[$col];
                                                break;
                                            }
                                        }

                                        $nama = $karyawan_map[$emp_id] ?? 'Karyawan ID #' . $emp_id;
                                        $tgl = $row['tanggal'] ?? $row['tgl'] ?? $row['date'] ?? date('Y-m-d');
                                        $jam_masuk = !empty($row['jam_masuk']) ? (string)$row['jam_masuk'] : '-';
                                        $jam_keluar = !empty($row['jam_keluar']) ? '<span class="badge bg-secondary">' . htmlspecialchars((string)$row['jam_keluar']) . '</span>' : '<span class="badge bg-secondary">Belum Absen Keluar</span>';
                                        $status = $row['status_kehadiran'] ?? $row['status'] ?? 'Hadir';
                                        $ket = $row['keterangan'] ?? $row['ket'] ?? '-';
                                        $foto_src = resolveFotoBuktiAdmin($row);

                                        $st_low = strtolower(trim((string)$status));
                                        $badge_cls = 'bg-primary';
                                        if (strpos($st_low, 'tidak') !== false || strpos($st_low, 'alpha') !== false || strpos($st_low, 'alpa') !== false || strpos($st_low, 'absen') !== false) {
                                            $badge_cls = 'bg-danger';
                                        } elseif (strpos($st_low, 'izin') !== false || strpos($st_low, 'ijin') !== false || strpos($st_low, 'sakit') !== false || strpos($st_low, 'cuti') !== false) {
                                            $badge_cls = 'bg-warning text-dark';
                                        } elseif (strpos($st_low, 'hadir') !== false) {
                                            $badge_cls = 'bg-success';
                                        }

                                        $info_detail = (string)$tgl . ' • ' . (string)$status . ((string)$ket !== '' && (string)$ket !== '-' ? ' (' . (string)$ket . ')' : '');
                                        $data_attr = htmlspecialchars((string)json_encode([
                                            'url' => $foto_src,
                                            'nama' => (string)$nama,
                                            'info' => $info_detail
                                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <tr>
                                            <td><?= $no++; ?></td>
                                            <td class="fw-bold"><?= htmlspecialchars((string)$nama); ?></td>
                                            <td><?= htmlspecialchars((string)$tgl); ?></td>
                                            <td><span class="badge bg-success"><?= htmlspecialchars($jam_masuk); ?></span></td>
                                            <td><?= $jam_keluar; ?></td>
                                            <td><span class="badge <?= $badge_cls; ?>"><?= htmlspecialchars((string)$status); ?></span></td>
                                            <td>
                                                <?php if ($foto_src !== ''): ?>
                                                    <img
                                                        src="<?= htmlspecialchars($foto_src, ENT_QUOTES, 'UTF-8'); ?>"
                                                        alt="Bukti Foto"
                                                        class="rounded border foto-bukti-thumb"
                                                        width="45"
                                                        height="45"
                                                        style="object-fit: cover;"
                                                        title="Klik untuk melihat foto bukti"
                                                        data-bukti="<?= $data_attr; ?>"
                                                        onclick="bukaModalFotoAdmin(this)"
                                                        onerror="this.style.display='none'; if(this.nextElementSibling){ this.nextElementSibling.style.display='inline'; }"
                                                    >
                                                    <span class="text-muted small" style="display:none;">-</span>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars((string)$ket); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="8" class="text-center text-muted py-4">Belum ada data absensi karyawan yang masuk.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Preview Foto Bukti Absensi -->
    <div class="modal fade" id="modalFotoAdmin" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header bg-dark text-white">
                    <div>
                        <h5 class="modal-title fw-bold fs-6 mb-0" id="judulModalFotoAdmin"><i class="fas fa-image me-2 text-info"></i>Bukti Foto Absensi</h5>
                        <small class="text-white-50" id="infoModalFotoAdmin"></small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body text-center bg-light">
                    <img id="imgModalFotoAdmin" src="" alt="Foto Bukti Absensi" class="img-fluid rounded-3 shadow-sm border" style="max-height: 68vh; object-fit: contain;">
                </div>
                <div class="modal-footer justify-content-between">
                    <a id="btnTabBaruFotoAdmin" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-external-link-alt me-1"></i> Buka Ukuran Penuh
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function bukaModalFotoAdmin(el) {
            try {
                const raw = el.getAttribute('data-bukti') || '{}';
                const data = JSON.parse(raw);
                if (!data.url) return;

                document.getElementById('imgModalFotoAdmin').src = data.url;
                document.getElementById('judulModalFotoAdmin').innerHTML = '<i class="fas fa-image me-2 text-info"></i>Bukti Foto - ' + (data.nama || 'Karyawan');
                document.getElementById('infoModalFotoAdmin').textContent = data.info || '';
                document.getElementById('btnTabBaruFotoAdmin').href = data.url;

                const modalEl = document.getElementById('modalFotoAdmin');
                const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
                modalInstance.show();
            } catch (e) {
                console.error('Gagal membuka preview foto:', e);
            }
        }
    </script>
</body>
</html>