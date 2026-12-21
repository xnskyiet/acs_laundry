<?php
session_start();
require_once '../assets/config/database.php';

$isAdminLogged = (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true)
    || (isset($_SESSION['user']['role']) && $_SESSION['user']['role'] === 'admin');

if (!$isAdminLogged) {
    header("Location: ../login.php");
    exit();
}

$pesan = '';
if (!empty($_SESSION['admin_pesanan_flash'])) {
    $pesan = (string)$_SESSION['admin_pesanan_flash'];
    unset($_SESSION['admin_pesanan_flash']);
}

$search = trim($_GET['search'] ?? '');
$edit_trx = null;

// Helper deteksi satuan sesuai nama layanan (sepatu, bed cover, karpet, kiloan, satuan, dll.)
function deteksiSatuanAdminPesanan(string $teksLayanan): string {
    $low = strtolower(trim($teksLayanan));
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
    if (strpos($low, 'kiloan') !== false || preg_match('/\bkg\b/i', $low)) {
        return 'Kg';
    }
    return 'Pcs';
}

// Helper sinkronkan pesanan ke tabel pelanggan agar saat customer pesan langsung muncul di daftar pelanggan
function syncPesananKeDaftarPelangganAdmin(PDO $pdo, array $trxRow, array $dataOverride = []): void {
    try {
        $colsPel = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($colsPel)) {
            return;
        }

        $uidTrx = (int)($dataOverride['id_user'] ?? $trxRow['id_user'] ?? $trxRow['user_id'] ?? 0);
        $namaPel = trim((string)($dataOverride['nama_pelanggan'] ?? $trxRow['nama_pelanggan'] ?? $trxRow['nama'] ?? ''));
        $emailPel = trim((string)($dataOverride['email'] ?? $trxRow['email'] ?? ''));
        $telpPel = trim((string)($dataOverride['telepon'] ?? $trxRow['telepon'] ?? $trxRow['no_telp'] ?? ''));
        $alamatPel = trim((string)($dataOverride['alamat'] ?? $trxRow['alamat'] ?? ''));
        $jenisPel = trim((string)($dataOverride['jenis_layanan'] ?? $trxRow['jenis_pesanan'] ?? $trxRow['jenis_layanan'] ?? $trxRow['layanan'] ?? ''));
        $beratPel = $dataOverride['berat'] ?? ($trxRow['berat'] ?? $trxRow['berat_kg'] ?? null);
        $jumlahPel = $dataOverride['jumlah'] ?? ($trxRow['jumlah'] ?? $trxRow['qty'] ?? null);
        $totalPel = $dataOverride['total_harga'] ?? ($trxRow['total_harga'] ?? $trxRow['total'] ?? null);

        if ($uidTrx > 0 && ($namaPel === '' || $emailPel === '' || $telpPel === '' || $alamatPel === '')) {
            $colsU = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
            $colPkU = in_array('id', $colsU) ? 'id' : (in_array('id_user', $colsU) ? 'id_user' : '');
            if ($colPkU !== '') {
                $stU = $pdo->prepare("SELECT * FROM users WHERE `{$colPkU}` = :uid LIMIT 1");
                $stU->execute(['uid' => $uidTrx]);
                if ($rU = $stU->fetch(PDO::FETCH_ASSOC)) {
                    if ($namaPel === '') $namaPel = trim((string)($rU['nama'] ?? $rU['nama_lengkap'] ?? ''));
                    if ($emailPel === '') $emailPel = trim((string)($rU['email'] ?? ''));
                    if ($telpPel === '') $telpPel = trim((string)($rU['telepon'] ?? $rU['no_telp'] ?? $rU['no_hp'] ?? ''));
                    if ($alamatPel === '') $alamatPel = trim((string)($rU['alamat'] ?? ''));
                }
            }
        }

        if ($namaPel === '' && $emailPel === '') {
            return;
        }
        if ($namaPel === '') {
            $namaPel = $emailPel;
        }

        $existing = null;
        if ($emailPel !== '' && $emailPel !== '-' && in_array('email', $colsPel)) {
            $stC = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(email)) = LOWER(TRIM(:em)) LIMIT 1");
            $stC->execute(['em' => $emailPel]);
            $existing = $stC->fetch(PDO::FETCH_ASSOC);
        }
        if (!$existing && $namaPel !== '' && $namaPel !== '-') {
            foreach (['nama_pelanggan', 'nama'] as $cn) {
                if (in_array($cn, $colsPel)) {
                    $stCN = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(`{$cn}`)) = LOWER(TRIM(:nm)) LIMIT 1");
                    $stCN->execute(['nm' => $namaPel]);
                    $existing = $stCN->fetch(PDO::FETCH_ASSOC);
                    if ($existing) break;
                }
            }
        }

        $colPkPel = in_array('id_pelanggan', $colsPel) ? 'id_pelanggan' : (in_array('id', $colsPel) ? 'id' : '');

        if ($existing && $colPkPel !== '') {
            $sets = [];
            $params = ['id' => $existing[$colPkPel]];

            if ($namaPel !== '' && $namaPel !== '-') {
                foreach (['nama_pelanggan', 'nama'] as $cn) {
                    if (in_array($cn, $colsPel) && empty($existing[$cn])) {
                        $sets[] = "`{$cn}` = :nm";
                        $params['nm'] = $namaPel;
                        break;
                    }
                }
            }
            if ($emailPel !== '' && $emailPel !== '-' && in_array('email', $colsPel) && empty($existing['email'])) {
                $sets[] = "email = :em";
                $params['em'] = $emailPel;
            }
            if ($telpPel !== '' && $telpPel !== '-') {
                if (in_array('telepon', $colsPel)) {
                    $sets[] = "telepon = :tp";
                    $params['tp'] = $telpPel;
                } elseif (in_array('no_telp', $colsPel)) {
                    $sets[] = "no_telp = :tp";
                    $params['tp'] = $telpPel;
                }
            }
            if ($alamatPel !== '' && $alamatPel !== '-' && in_array('alamat', $colsPel)) {
                $sets[] = "alamat = :al";
                $params['al'] = $alamatPel;
            }
            if ($jenisPel !== '') {
                foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cj) {
                    if (in_array($cj, $colsPel)) {
                        $sets[] = "`{$cj}` = :jn";
                        $params['jn'] = $jenisPel;
                        break;
                    }
                }
            }
            if ($beratPel !== null && $beratPel !== '' && floatval($beratPel) > 0) {
                foreach (['berat', 'berat_kg'] as $cb) {
                    if (in_array($cb, $colsPel)) {
                        $sets[] = "`{$cb}` = :br";
                        $params['br'] = floatval($beratPel);
                        break;
                    }
                }
            }
            if ($jumlahPel !== null && $jumlahPel !== '' && floatval($jumlahPel) > 0) {
                foreach (['jumlah', 'qty'] as $cjm) {
                    if (in_array($cjm, $colsPel)) {
                        $sets[] = "`{$cjm}` = :jm";
                        $params['jm'] = floatval($jumlahPel);
                        break;
                    }
                }
            }
            if ($totalPel !== null && $totalPel !== '' && floatval($totalPel) > 0) {
                foreach (['total_harga', 'total', 'harga'] as $ct) {
                    if (in_array($ct, $colsPel)) {
                        $sets[] = "`{$ct}` = :th";
                        $params['th'] = floatval($totalPel);
                        break;
                    }
                }
            }

            if (!empty($sets)) {
                $pdo->prepare("UPDATE pelanggan SET " . implode(', ', $sets) . " WHERE `{$colPkPel}` = :id")->execute($params);
            }
        } else {
            $insCols = [];
            $insVals = [];
            $params = [];

            foreach (['nama_pelanggan', 'nama'] as $cn) {
                if (in_array($cn, $colsPel)) {
                    $insCols[] = "`{$cn}`";
                    $insVals[] = ":nm";
                    $params['nm'] = $namaPel;
                    break;
                }
            }
            if (in_array('email', $colsPel)) {
                $insCols[] = "email";
                $insVals[] = ":em";
                $params['em'] = $emailPel !== '' ? $emailPel : '-';
            }
            if (in_array('telepon', $colsPel)) {
                $insCols[] = "telepon";
                $insVals[] = ":tp";
                $params['tp'] = $telpPel !== '' ? $telpPel : '-';
            } elseif (in_array('no_telp', $colsPel)) {
                $insCols[] = "no_telp";
                $insVals[] = ":tp";
                $params['tp'] = $telpPel !== '' ? $telpPel : '-';
            }
            if (in_array('alamat', $colsPel)) {
                $insCols[] = "alamat";
                $insVals[] = ":al";
                $params['al'] = $alamatPel !== '' ? $alamatPel : '-';
            }
            if ($jenisPel !== '') {
                foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cj) {
                    if (in_array($cj, $colsPel)) {
                        $insCols[] = "`{$cj}`";
                        $insVals[] = ":jn";
                        $params['jn'] = $jenisPel;
                        break;
                    }
                }
            }
            if ($beratPel !== null && $beratPel !== '' && floatval($beratPel) > 0) {
                foreach (['berat', 'berat_kg'] as $cb) {
                    if (in_array($cb, $colsPel)) {
                        $insCols[] = "`{$cb}`";
                        $insVals[] = ":br";
                        $params['br'] = floatval($beratPel);
                        break;
                    }
                }
            }
            if ($jumlahPel !== null && $jumlahPel !== '' && floatval($jumlahPel) > 0) {
                foreach (['jumlah', 'qty'] as $cjm) {
                    if (in_array($cjm, $colsPel)) {
                        $insCols[] = "`{$cjm}`";
                        $insVals[] = ":jm";
                        $params['jm'] = floatval($jumlahPel);
                        break;
                    }
                }
            }
            if ($totalPel !== null && $totalPel !== '' && floatval($totalPel) > 0) {
                foreach (['total_harga', 'total', 'harga'] as $ct) {
                    if (in_array($ct, $colsPel)) {
                        $insCols[] = "`{$ct}`";
                        $insVals[] = ":th";
                        $params['th'] = floatval($totalPel);
                        break;
                    }
                }
            }

            if (!empty($insCols)) {
                $pdo->prepare("INSERT INTO pelanggan (" . implode(', ', $insCols) . ") VALUES (" . implode(', ', $insVals) . ")")->execute($params);
            }
        }
    } catch (PDOException $eSyncPel) {
        // Abaikan jika gagal sinkron
    }
}

// Deteksi kolom tabel transaksi untuk dipakai di CRUD & keterangan berat/jumlah/layanan
$cols_t = [];
$col_t_id = 'id_transaksi';
$col_t_user = 'id_user';

try {
    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($cols_t)) {
        $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : (in_array('id', $cols_t) ? 'id' : $cols_t[0]);
        $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : (in_array('user_id', $cols_t) ? 'user_id' : '');
    }
} catch (PDOException $e) {
    // Ditangani saat query utama
}

// Helper sinkronisasi UPDATE/DELETE pesanan ke tabel detail & pelanggan/users
function syncPerubahanPesananAdmin(PDO $pdo, string $mode, array $trxRow, array $dataBaru = []): void {
    $idTrx = (int)($trxRow['id_transaksi'] ?? $trxRow['id'] ?? $dataBaru['id_transaksi'] ?? 0);
    $uidTrx = (int)($trxRow['id_user'] ?? $trxRow['user_id'] ?? 0);
    $namaLama = trim((string)($trxRow['nama_pelanggan'] ?? $trxRow['nama'] ?? ''));
    $emailLama = trim((string)($trxRow['email'] ?? ''));

    // Ambil email/nama dari tabel users jika id_user tersedia
    if ($uidTrx > 0) {
        try {
            $colsU = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($colsU)) {
                $colPkU = in_array('id', $colsU) ? 'id' : (in_array('id_user', $colsU) ? 'id_user' : '');
                if ($colPkU !== '') {
                    $stU = $pdo->prepare("SELECT * FROM users WHERE `{$colPkU}` = :uid LIMIT 1");
                    $stU->execute(['uid' => $uidTrx]);
                    $rU = $stU->fetch(PDO::FETCH_ASSOC);
                    if ($rU) {
                        if ($namaLama === '') $namaLama = trim((string)($rU['nama'] ?? ''));
                        if ($emailLama === '') $emailLama = trim((string)($rU['email'] ?? ''));
                    }
                }
            }
        } catch (PDOException $eU) {
            // Abaikan
        }
    }

    if ($mode === 'delete' && $idTrx > 0) {
        foreach (['detail_transaksi', 'transaksi_detail', 'detail_pesanan', 'laporan_transaksi'] as $tblChild) {
            try {
                $colsChild = $pdo->query("SHOW COLUMNS FROM `{$tblChild}`")->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($colsChild)) {
                    $colFk = in_array('id_transaksi', $colsChild) ? 'id_transaksi' : (in_array('transaksi_id', $colsChild) ? 'transaksi_id' : (in_array('pesanan_id', $colsChild) ? 'pesanan_id' : ''));
                    if ($colFk !== '') {
                        $pdo->prepare("DELETE FROM `{$tblChild}` WHERE `{$colFk}` = :id")->execute(['id' => $idTrx]);
                    }
                }
            } catch (PDOException $eChild) {
                // Abaikan
            }
        }

        // Jika pelanggan ini tidak lagi memiliki transaksi lain, hapus juga data pelanggannya agar tersinkron
        try {
            $colsPel = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($colsPel)) {
                $colPkPel = in_array('id_pelanggan', $colsPel) ? 'id_pelanggan' : (in_array('id', $colsPel) ? 'id' : '');
                $condsPel = [];
                $paramsPel = [];

                if ($emailLama !== '' && in_array('email', $colsPel)) {
                    $condsPel[] = "LOWER(TRIM(email)) = LOWER(TRIM(:em))";
                    $paramsPel['em'] = $emailLama;
                }
                if ($namaLama !== '') {
                    foreach (['nama_pelanggan', 'nama'] as $cnPel) {
                        if (in_array($cnPel, $colsPel)) {
                            $condsPel[] = "LOWER(TRIM(`{$cnPel}`)) = LOWER(TRIM(:nm))";
                            $paramsPel['nm'] = $namaLama;
                        }
                    }
                }

                if (!empty($condsPel) && $colPkPel !== '') {
                    $pdo->prepare("DELETE FROM pelanggan WHERE `{$colPkPel}` > 0 AND (" . implode(' OR ', $condsPel) . ")")->execute($paramsPel);
                }
            }
        } catch (PDOException $ePelDel) {
            // Abaikan
        }
    } elseif ($mode === 'update') {
        syncPesananKeDaftarPelangganAdmin($pdo, $trxRow, $dataBaru);
    }
}

// UPDATE: Edit Data Pesanan
if (isset($_POST['update_pesanan'])) {
    $id_transaksi  = intval($_POST['id_transaksi'] ?? 0);
    $total_baru    = floatval($_POST['total_harga'] ?? 0);
    $status_baru   = (string)($_POST['status_cucian'] ?? '');
    $nama_baru     = isset($_POST['nama_pelanggan']) ? trim((string)$_POST['nama_pelanggan']) : null;
    $berat_baru    = (isset($_POST['berat_cucian']) && $_POST['berat_cucian'] !== '') ? floatval($_POST['berat_cucian']) : null;
    $jumlah_baru   = (isset($_POST['jumlah_cucian']) && $_POST['jumlah_cucian'] !== '') ? floatval($_POST['jumlah_cucian']) : null;
    $layanan_baru  = isset($_POST['jenis_layanan']) ? trim((string)$_POST['jenis_layanan']) : null;

    try {
        $oldTrxRow = [];
        if ($id_transaksi > 0) {
            $stOld = $pdo->prepare("SELECT * FROM transaksi WHERE {$col_t_id} = :id LIMIT 1");
            $stOld->execute(['id' => $id_transaksi]);
            $oldTrxRow = $stOld->fetch(PDO::FETCH_ASSOC) ?: [];
        }

        $sets = [];
        $params = ['id' => $id_transaksi];

        if ($nama_baru !== null && $nama_baru !== '') {
            foreach (['nama_pelanggan', 'nama'] as $cn) {
                if (in_array($cn, $cols_t)) {
                    $sets[] = "{$cn} = :nama_pelanggan";
                    $params['nama_pelanggan'] = $nama_baru;
                    break;
                }
            }
        }

        if ($layanan_baru !== null) {
            foreach (['jenis_pesanan', 'jenis_layanan', 'layanan', 'nama_layanan', 'paket'] as $cl) {
                if (in_array($cl, $cols_t)) {
                    $sets[] = "{$cl} = :layanan";
                    $params['layanan'] = $layanan_baru;
                    break;
                }
            }
        }

        if ($berat_baru !== null) {
            foreach (['berat', 'berat_kg', 'jumlah_berat'] as $cb) {
                if (in_array($cb, $cols_t)) {
                    $sets[] = "{$cb} = :berat";
                    $params['berat'] = $berat_baru;
                    break;
                }
            }
        }

        if ($jumlah_baru !== null) {
            foreach (['jumlah', 'qty', 'total_item', 'jumlah_item'] as $cj) {
                if (in_array($cj, $cols_t)) {
                    $sets[] = "{$cj} = :jumlah";
                    $params['jumlah'] = $jumlah_baru;
                    break;
                }
            }
        }

        if ($status_baru !== '') {
            if (in_array('total_harga', $cols_t)) {
                $sets[] = "total_harga = :total";
                $params['total'] = $total_baru;
            } elseif (in_array('total', $cols_t)) {
                $sets[] = "total = :total";
                $params['total'] = $total_baru;
            }

            if (in_array('status_cucian', $cols_t)) {
                $sets[] = "status_cucian = :status";
                $params['status'] = $status_baru;
            } elseif (in_array('status', $cols_t)) {
                $sets[] = "status = :status";
                $params['status'] = $status_baru;
            }
        }

        if (!empty($sets) && $id_transaksi > 0) {
            $stmtUpd = $pdo->prepare("UPDATE transaksi SET " . implode(', ', $sets) . " WHERE {$col_t_id} = :id");
            $stmtUpd->execute($params);

            syncPerubahanPesananAdmin($pdo, 'update', $oldTrxRow, [
                'id_transaksi'   => $id_transaksi,
                'nama_pelanggan' => $nama_baru ?? '',
                'jenis_layanan'  => $layanan_baru ?? '',
                'berat'          => $berat_baru,
                'jumlah'         => $jumlah_baru,
                'total_harga'    => $total_baru,
            ]);

            $_SESSION['admin_pesanan_flash'] = "<div class='alert alert-success alert-dismissible fade show py-2'>
                        <small>Data pesanan #TRX-$id_transaksi berhasil diperbarui dan disinkronkan!</small>
                        <button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button>
                      </div>";
            header("Location: pesanan.php");
            exit();
        }
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal mengupdate pesanan: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// Process Update Status Pesanan dari Admin
if (isset($_POST['update_status'])) {
    $id_transaksi = intval($_POST['id_transaksi'] ?? 0);
    $status_baru  = (string)($_POST['status_cucian'] ?? '');

    try {
        $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
        $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';
        $col_status = in_array('status_cucian', $cols_t) ? 'status_cucian' : 'status';

        $stmt = $pdo->prepare("UPDATE transaksi SET {$col_status} = :status WHERE {$col_t_id} = :id");
        $stmt->execute(['status' => $status_baru, 'id' => $id_transaksi]);

        $stTrxSync = $pdo->prepare("SELECT * FROM transaksi WHERE {$col_t_id} = :id LIMIT 1");
        $stTrxSync->execute(['id' => $id_transaksi]);
        if ($rTrxSync = $stTrxSync->fetch(PDO::FETCH_ASSOC)) {
            syncPesananKeDaftarPelangganAdmin($pdo, $rTrxSync);
        }

        $_SESSION['admin_pesanan_flash'] = "<div class='alert alert-success alert-dismissible fade show py-2'>
                    <small>Status pesanan #TRX-$id_transaksi berhasil diperbarui menjadi: <strong>" . htmlspecialchars($status_baru) . "</strong></small>
                    <button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button>
                  </div>";
        header("Location: pesanan.php");
        exit();
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal memperbarui status: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// DELETE: Hapus Pesanan secara bersih & sinkron
if (isset($_GET['hapus'])) {
    $id_hapus = intval($_GET['hapus']);
    try {
        if ($id_hapus > 0) {
            $stOldDel = $pdo->prepare("SELECT * FROM transaksi WHERE {$col_t_id} = :id LIMIT 1");
            $stOldDel->execute(['id' => $id_hapus]);
            $oldTrxDel = $stOldDel->fetch(PDO::FETCH_ASSOC) ?: [];

            foreach (['detail_transaksi', 'transaksi_detail', 'detail_pesanan'] as $tblDetDel) {
                try {
                    $colsDetDel = $pdo->query("SHOW COLUMNS FROM `{$tblDetDel}`")->fetchAll(PDO::FETCH_COLUMN);
                    if (!empty($colsDetDel)) {
                        $colDetTrx = in_array('id_transaksi', $colsDetDel) ? 'id_transaksi' : (in_array('transaksi_id', $colsDetDel) ? 'transaksi_id' : '');
                        if ($colDetTrx !== '') {
                            $pdo->prepare("DELETE FROM `{$tblDetDel}` WHERE `{$colDetTrx}` = :id")->execute(['id' => $id_hapus]);
                        }
                    }
                } catch (PDOException $eDetDel) {
                    // Abaikan jika tabel detail tidak ada
                }
            }

            $stmtDel = $pdo->prepare("DELETE FROM transaksi WHERE {$col_t_id} = :id");
            $stmtDel->execute(['id' => $id_hapus]);

            syncPerubahanPesananAdmin($pdo, 'delete', $oldTrxDel, ['id_transaksi' => $id_hapus]);

            $_SESSION['admin_pesanan_flash'] = "<div class='alert alert-success alert-dismissible fade show py-2'>
                        <small>Pesanan #TRX-$id_hapus berhasil dihapus dan disinkronkan.</small>
                        <button type='button' class='btn-close py-2' data-bs-dismiss='alert'></button>
                      </div>";
        }
        header("Location: pesanan.php");
        exit();
    } catch (PDOException $e) {
        $pesan = "<div class='alert alert-danger py-2'><small>Gagal menghapus pesanan: " . htmlspecialchars($e->getMessage()) . "</small></div>";
    }
}

// Ambil data pesanan untuk mode Edit (?edit=ID)
if (isset($_GET['edit'])) {
    $id_edit = intval($_GET['edit']);
    try {
        $stmtEdit = $pdo->prepare("SELECT * FROM transaksi WHERE {$col_t_id} = :id LIMIT 1");
        $stmtEdit->execute(['id' => $id_edit]);
        $edit_trx = $stmtEdit->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $edit_trx = null;
    }
}

// Ambil & filter data transaksi untuk ringkasan dan tabel
$transaksi = [];
$db_error = '';
$total_pesanan_count = 0;
$sudah_selesai_count = 0;
$belum_selesai_count = 0;
$layanan_per_trx = [];
$layanan_per_user = [];
$layanan_per_nama = [];
$berat_per_trx = [];
$jumlah_per_trx = [];
$satuan_per_trx = [];
$nama_pelanggan_by_uid = [];
$nama_pelanggan_by_email = [];
$semua_nama_pelanggan = [];
$nama_produk_by_id = [];

try {
    $cols_u = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $col_u_id = in_array('id', $cols_u) ? 'id' : 'id_user';

    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
    $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

    $stmt = $pdo->query("SELECT t.*, u.nama, u.email FROM transaksi t LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id} ORDER BY t.{$col_t_id} DESC");
    $semua_transaksi = $stmt->fetchAll();

    foreach (['produk', 'layanan'] as $tblProd) {
        try {
            $colsP = $pdo->query("SHOW COLUMNS FROM `{$tblProd}`")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($colsP)) {
                $colPK = in_array('id', $colsP) ? 'id' : (in_array('id_produk', $colsP) ? 'id_produk' : (in_array('id_layanan', $colsP) ? 'id_layanan' : ''));
                $colNP = in_array('nama_produk', $colsP) ? 'nama_produk' : (in_array('nama_layanan', $colsP) ? 'nama_layanan' : (in_array('nama', $colsP) ? 'nama' : ''));
                if ($colPK !== '' && $colNP !== '') {
                    $rowsP = $pdo->query("SELECT `{$colPK}` AS pid, `{$colNP}` AS pnama FROM `{$tblProd}`")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rowsP as $rp) {
                        $nama_produk_by_id[(string)$rp['pid']] = (string)$rp['pnama'];
                    }
                }
            }
        } catch (PDOException $eP) {
            // Abaikan
        }
    }

    foreach (['detail_transaksi', 'transaksi_detail', 'detail_pesanan'] as $tblDetail) {
        try {
            $colsD = $pdo->query("SHOW COLUMNS FROM `{$tblDetail}`")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($colsD)) {
                $colDTrx = in_array('id_transaksi', $colsD) ? 'id_transaksi' : (in_array('transaksi_id', $colsD) ? 'transaksi_id' : '');
                $colDBerat = '';
                foreach (['berat', 'berat_kg', 'jumlah_berat'] as $cb) {
                    if (in_array($cb, $colsD)) {
                        $colDBerat = $cb;
                        break;
                    }
                }
                $colDJumlah = '';
                foreach (['jumlah', 'qty', 'total_item', 'jumlah_item'] as $cj) {
                    if (in_array($cj, $colsD)) {
                        $colDJumlah = $cj;
                        break;
                    }
                }
                $colDLayanan = '';
                foreach (['jenis_pesanan', 'jenis_layanan', 'layanan', 'nama_layanan', 'nama_produk'] as $cl) {
                    if (in_array($cl, $colsD)) {
                        $colDLayanan = $cl;
                        break;
                    }
                }
                $colDProdId = in_array('id_produk', $colsD) ? 'id_produk' : (in_array('produk_id', $colsD) ? 'produk_id' : '');

                if ($colDTrx !== '') {
                    $rowsD = $pdo->query("SELECT * FROM `{$tblDetail}`")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rowsD as $rd) {
                        $tid = (string)($rd[$colDTrx] ?? '');
                        if ($tid === '') continue;

                        if ($colDBerat !== '' && isset($rd[$colDBerat]) && floatval($rd[$colDBerat]) > 0) {
                            $berat_per_trx[$tid] = ($berat_per_trx[$tid] ?? 0) + (float)$rd[$colDBerat];
                        }

                        if ($colDJumlah !== '' && isset($rd[$colDJumlah]) && floatval($rd[$colDJumlah]) > 0) {
                            $jumlah_per_trx[$tid] = ($jumlah_per_trx[$tid] ?? 0) + (float)$rd[$colDJumlah];
                        }

                        $namaL = '';
                        if ($colDLayanan !== '' && !empty($rd[$colDLayanan])) {
                            $namaL = trim((string)$rd[$colDLayanan]);
                        } elseif ($colDProdId !== '' && !empty($rd[$colDProdId]) && isset($nama_produk_by_id[(string)$rd[$colDProdId]])) {
                            $namaL = $nama_produk_by_id[(string)$rd[$colDProdId]];
                        }

                        if ($namaL !== '') {
                            $layanan_per_trx[$tid][] = $namaL;
                            $satDet = deteksiSatuanAdminPesanan($namaL);
                            if (!isset($satuan_per_trx[$tid])) {
                                $satuan_per_trx[$tid] = [];
                            }
                            if (!in_array($satDet, $satuan_per_trx[$tid], true)) {
                                $satuan_per_trx[$tid][] = $satDet;
                            }
                        }
                    }
                    break;
                }
            }
        } catch (PDOException $eD) {
            // Abaikan
        }
    }

    try {
        $colsPel = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($colsPel)) {
            $colPelJenis = '';
            foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cpj) {
                if (in_array($cpj, $colsPel)) {
                    $colPelJenis = $cpj;
                    break;
                }
            }
            $rowsPel = $pdo->query("SELECT * FROM pelanggan")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rowsPel as $rpel) {
                $namaPel = trim((string)($rpel['nama_pelanggan'] ?? $rpel['nama'] ?? ''));
                $emailPel = mb_strtolower(trim((string)($rpel['email'] ?? '')), 'UTF-8');
                $uidPel = trim((string)($rpel['id_user'] ?? $rpel['user_id'] ?? ''));

                if ($namaPel !== '' && $namaPel !== '-') {
                    $semua_nama_pelanggan[] = $namaPel;
                    if ($uidPel !== '' && $uidPel !== '0') {
                        $nama_pelanggan_by_uid[$uidPel] = $namaPel;
                    }
                    if ($emailPel !== '' && $emailPel !== '-') {
                        $nama_pelanggan_by_email[$emailPel] = $namaPel;
                    }
                }

                if ($colPelJenis !== '') {
                    $jnPel = trim((string)($rpel[$colPelJenis] ?? ''));
                    if ($jnPel !== '') {
                        if ($namaPel !== '') {
                            $layanan_per_nama[mb_strtolower($namaPel, 'UTF-8')] = $jnPel;
                        }
                        if ($emailPel !== '') {
                            $layanan_per_nama[$emailPel] = $jnPel;
                        }
                    }
                }
            }
        }
    } catch (PDOException $ePel) {
        // Abaikan
    }

    try {
        $colsKer = $pdo->query("SHOW COLUMNS FROM keranjang")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($colsKer)) {
            $colKUser = in_array('id_user', $colsKer) ? 'id_user' : (in_array('user_id', $colsKer) ? 'user_id' : '');
            $colKProd = in_array('id_produk', $colsKer) ? 'id_produk' : (in_array('produk_id', $colsKer) ? 'produk_id' : '');
            if ($colKUser !== '' && $colKProd !== '' && !empty($nama_produk_by_id)) {
                $rowsKer = $pdo->query("SELECT * FROM keranjang")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rowsKer as $rk) {
                    $uidK = (string)($rk[$colKUser] ?? '');
                    $pidK = (string)($rk[$colKProd] ?? '');
                    if ($uidK !== '' && $pidK !== '' && isset($nama_produk_by_id[$pidK])) {
                        $layanan_per_user[$uidK][] = $nama_produk_by_id[$pidK];
                    }
                }
            }
        }
    } catch (PDOException $eKer) {
        // Abaikan
    }

    $semua_nama_pelanggan_asc = array_values(array_reverse($semua_nama_pelanggan));
    foreach ($semua_transaksi as $idxTrx => &$row_item) {
        $namaLangsung = trim((string)($row_item['nama_pelanggan'] ?? $row_item['nama'] ?? ''));
        if ($namaLangsung === '' || $namaLangsung === '-') {
            $uidTrx = trim((string)($row_item['id_user'] ?? $row_item['user_id'] ?? ''));
            $emailTrx = mb_strtolower(trim((string)($row_item['email'] ?? '')), 'UTF-8');
            if ($uidTrx !== '' && $uidTrx !== '0' && isset($nama_pelanggan_by_uid[$uidTrx])) {
                $namaLangsung = $nama_pelanggan_by_uid[$uidTrx];
            } elseif ($emailTrx !== '' && isset($nama_pelanggan_by_email[$emailTrx])) {
                $namaLangsung = $nama_pelanggan_by_email[$emailTrx];
            } elseif (isset($semua_nama_pelanggan_asc[$idxTrx])) {
                $namaLangsung = $semua_nama_pelanggan_asc[$idxTrx];
            } else {
                $namaLangsung = 'Pelanggan #' . ($row_item['id_user'] ?? $row_item['user_id'] ?? '0');
            }
        }
        $row_item['nama_tampil'] = $namaLangsung;

        // Pastikan setiap pesanan yang masuk otomatis tersinkron ke daftar pelanggan
        syncPesananKeDaftarPelangganAdmin($pdo, $row_item, ['nama_pelanggan' => $namaLangsung]);
    }
    unset($row_item);

    if ($search !== '') {
        $keyword = strtolower(ltrim($search, '#'));
        $keyword_id = preg_replace('/^trx[-_\s]*/i', '', $keyword);
        $transaksi = [];

        foreach ($semua_transaksi as $row_trx) {
            $id_val = strtolower((string) ($row_trx['id_transaksi'] ?? $row_trx['id'] ?? ''));
            $kode_trx = 'trx-' . $id_val;
            $nama_val = strtolower((string) ($row_trx['nama_tampil'] ?? $row_trx['nama'] ?? ''));
            $email_val = strtolower((string) ($row_trx['email'] ?? ''));
            $status_val = strtolower((string) ($row_trx['status_cucian'] ?? $row_trx['status'] ?? ''));
            $layanan_val = strtolower((string) ($row_trx['jenis_pesanan'] ?? $row_trx['jenis_layanan'] ?? $row_trx['layanan'] ?? ''));

            $cocok_id = ($keyword_id !== '' && (strpos($id_val, $keyword_id) !== false || strpos($kode_trx, $keyword) !== false));
            $cocok_nama = (strpos($nama_val, $keyword) !== false || strpos($email_val, $keyword) !== false);
            $cocok_status = (strpos($status_val, $keyword) !== false);
            $cocok_layanan = ($layanan_val !== '' && strpos($layanan_val, $keyword) !== false);

            if ($cocok_id || $cocok_nama || $cocok_status || $cocok_layanan) {
                $transaksi[] = $row_trx;
            }
        }
    } else {
        $transaksi = $semua_transaksi;
    }

    $total_pesanan_count = count($transaksi);
    foreach ($transaksi as $item_trx) {
        $st_cek = strtolower((string) ($item_trx['status_cucian'] ?? $item_trx['status'] ?? ''));
        if (strpos($st_cek, 'selesai') !== false || strpos($st_cek, 'lunas') !== false) {
            $sudah_selesai_count++;
        } else {
            $belum_selesai_count++;
        }
    }
} catch (PDOException $e) {
    $db_error = $e->getMessage();
}

function getJenisLayananPesanan(array $trx, array $layanan_per_trx, array $layanan_per_user, array $layanan_per_nama, array $nama_produk_by_id): string {
    $id_trx = (string)($trx['id_transaksi'] ?? $trx['id'] ?? '');
    $uid = (string)($trx['id_user'] ?? $trx['user_id'] ?? '');
    $nama_key = mb_strtolower(trim((string)($trx['nama_tampil'] ?? $trx['nama'] ?? '')), 'UTF-8');
    $email_key = mb_strtolower(trim((string)($trx['email'] ?? '')), 'UTF-8');

    foreach (['jenis_pesanan', 'jenis_layanan', 'layanan', 'nama_layanan', 'paket'] as $colL) {
        if (!empty($trx[$colL])) {
            return trim((string)$trx[$colL]);
        }
    }

    foreach (['id_produk', 'produk_id', 'id_layanan'] as $colP) {
        if (!empty($trx[$colP])) {
            $pid = (string)$trx[$colP];
            if (isset($nama_produk_by_id[$pid])) {
                return $nama_produk_by_id[$pid];
            }
        }
    }

    if ($id_trx !== '' && !empty($layanan_per_trx[$id_trx])) {
        return implode(', ', array_unique($layanan_per_trx[$id_trx]));
    }

    if ($uid !== '' && !empty($layanan_per_user[$uid])) {
        return implode(', ', array_unique($layanan_per_user[$uid]));
    }

    if ($nama_key !== '' && isset($layanan_per_nama[$nama_key])) {
        return $layanan_per_nama[$nama_key];
    }

    if ($email_key !== '' && isset($layanan_per_nama[$email_key])) {
        return $layanan_per_nama[$email_key];
    }

    return '';
}

function getJumlahPesanan(array $trx, array $jumlah_per_trx, string $teksLayanan = '') {
    $id_trx = (string)($trx['id_transaksi'] ?? $trx['id'] ?? '');

    if ($teksLayanan !== '') {
        $bagian_item = preg_split('/\s*,\s*/', $teksLayanan);
        $sum_kurung = 0.0;
        $ada_kurung = false;
        foreach ($bagian_item as $bag) {
            if (preg_match_all('/\(\s*(\d+(?:[.,]\d+)?)\s*([a-zA-Z]+)?\s*\)/i', $bag, $mKur)) {
                foreach ($mKur[1] as $mVal) {
                    $ada_kurung = true;
                    $sum_kurung += floatval(str_replace(',', '.', $mVal));
                }
            }
        }
        if ($ada_kurung && $sum_kurung > 0) {
            return $sum_kurung;
        }
    }

    foreach (['jumlah', 'qty', 'total_item', 'jumlah_item'] as $cj) {
        if (isset($trx[$cj]) && $trx[$cj] !== '' && floatval($trx[$cj]) > 0) {
            return floatval($trx[$cj]);
        }
    }

    if ($id_trx !== '' && isset($jumlah_per_trx[$id_trx]) && floatval($jumlah_per_trx[$id_trx]) > 0) {
        return floatval($jumlah_per_trx[$id_trx]);
    }

    if ($teksLayanan !== '' && preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:pcs|item|buah|lembar|helai|pasang|set|kg)/i', $teksLayanan, $matches)) {
        $sum = 0.0;
        foreach ($matches[1] as $mVal) {
            $sum += floatval(str_replace(',', '.', $mVal));
        }
        if ($sum > 0) {
            return $sum;
        }
    }

    return null;
}

function getSatuanPesananAdmin(array $trx, array $satuan_per_trx, string $teksLayanan = ''): string {
    $id_trx = (string)($trx['id_transaksi'] ?? $trx['id'] ?? '');
    $satuan_list = [];

    if ($teksLayanan !== '') {
        $bagian_item = preg_split('/\s*,\s*/', $teksLayanan);
        foreach ($bagian_item as $bag) {
            $bag = trim($bag);
            if ($bag === '') {
                continue;
            }
            if (preg_match_all('/\(\s*\d+(?:[.,]\d+)?\s*([a-zA-Z]+)?\s*\)/i', $bag, $mSatList, PREG_SET_ORDER)) {
                foreach ($mSatList as $ms) {
                    $sat_item = (isset($ms[1]) && trim($ms[1]) !== '')
                        ? ucfirst(strtolower(trim($ms[1])))
                        : deteksiSatuanAdminPesanan($bag);
                    if ($sat_item !== '' && !in_array($sat_item, $satuan_list, true)) {
                        $satuan_list[] = $sat_item;
                    }
                }
            } else {
                $sat_bag = deteksiSatuanAdminPesanan($bag);
                if ($sat_bag !== '' && !in_array($sat_bag, $satuan_list, true)) {
                    $satuan_list[] = $sat_bag;
                }
            }
        }
    }

    if (!empty($satuan_list)) {
        return implode(', ', $satuan_list);
    }

    if ($id_trx !== '' && !empty($satuan_per_trx[$id_trx])) {
        if (is_array($satuan_per_trx[$id_trx])) {
            return implode(', ', array_unique($satuan_per_trx[$id_trx]));
        }
        return (string)$satuan_per_trx[$id_trx];
    }

    $det = deteksiSatuanAdminPesanan($teksLayanan);
    if ($det !== 'Pcs' || stripos($teksLayanan, 'satuan') !== false || stripos($teksLayanan, 'pcs') !== false) {
        return $det;
    }

    return 'Pcs';
}

function formatAngkaBersih($val): string {
    $f = floatval($val);
    if (fmod($f, 1.0) === 0.0) {
        return (string)intval($f);
    }
    return rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
}

function renderBadgeAdminStatus(string $status): string {
    $low = strtolower($status);
    $icon = 'fa-clock';
    $cls = 'bg-primary text-white';

    if (strpos($low, 'selesai') !== false || strpos($low, 'lunas') !== false) {
        $cls = 'bg-success text-white';
        $icon = 'fa-check-circle';
    } elseif (strpos($low, 'menunggu') !== false) {
        $cls = 'bg-warning text-dark';
        $icon = 'fa-hourglass-half';
    } elseif (strpos($low, 'kering') !== false) {
        $cls = 'bg-info text-dark';
        $icon = 'fa-wind';
    } elseif (strpos($low, 'setrika') !== false) {
        $cls = 'bg-purple-pill text-white';
        $icon = 'fa-shirt';
    } elseif (strpos($low, 'packing') !== false || strpos($low, 'siap') !== false) {
        $cls = 'bg-teal-pill text-white';
        $icon = 'fa-box-open';
    } elseif (strpos($low, 'dicuci') !== false || strpos($low, 'cod') !== false) {
        $cls = 'bg-primary text-white';
        $icon = 'fa-soap';
    }

    return "<span class='badge {$cls} status-badge-custom shadow-sm'><i class='fas {$icon}'></i>" . htmlspecialchars($status) . "</span>";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pesanan - ACS Laundry Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background: linear-gradient(135deg, #eef2ff 0%, #f1f5f9 55%, #ecfeff 100%);
            min-height: 100vh;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 0.92rem;
            overflow-x: hidden;
        }

        /* Container Pembungkus Layar Desktop (Selaras dengan index.php) */
        .app-container {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }
        .desktop-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            z-index: 1020;
        }
        .main-wrapper {
            flex: 1;
            min-width: 0;
            margin-left: 260px;
            display: flex;
            flex-direction: column;
        }
        .main-content {
            flex: 1;
            min-width: 0;
            padding: 25px;
            overflow-x: hidden;
            width: 100%;
        }

        /* Header Navbar Mobile & Tablet (Selaras dengan index.php) */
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
            background: linear-gradient(135deg, #1d4ed8 0%, #0284c7 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 24px -8px rgba(29, 78, 216, 0.35);
        }
        .page-banner h3 {
            font-size: clamp(1.25rem, 2.2vw, 1.65rem);
        }
        .stat-card {
            border: none;
            border-radius: 14px;
            color: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            transition: transform 0.2s ease;
        }
        .stat-card:hover { transform: translateY(-2px); }
        .stat-indigo { background: linear-gradient(135deg, #3730a3, #4f46e5); }
        .stat-emerald { background: linear-gradient(135deg, #059669, #10b981); }
        .stat-sky { background: linear-gradient(135deg, #0284c7, #38bdf8); }
        .card-custom {
            background: white;
            border-radius: 14px;
            border: 1px solid #dbeafe;
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
        }
        .edit-card-highlight {
            border-left: 5px solid #f59e0b;
            background: linear-gradient(135deg, #fffbeb 0%, #ffffff 100%);
        }
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .table thead th {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff;
            border: none;
            font-size: 0.82rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            white-space: nowrap;
            vertical-align: middle;
            padding: 13px 14px;
        }
        .table tbody tr:nth-child(even) { background-color: #f8faff; }
        .table tbody tr:hover { background-color: #eff6ff; }
        .table tbody td {
            font-size: 0.88rem;
            vertical-align: middle;
            padding: 12px 14px;
        }
        .col-nowrap {
            white-space: nowrap;
        }
        .trx-code-pill {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
        }
        .customer-pill {
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            padding: 4px 10px;
            border-radius: 999px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .nominal-pill {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
            white-space: nowrap;
        }
        .status-badge-custom {
            font-size: 0.8rem !important;
            font-weight: 600 !important;
            padding: 6px 12px !important;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
            border-radius: 999px;
        }
        .bg-purple-pill { background-color: #7c3aed !important; }
        .bg-teal-pill { background-color: #0d9488 !important; }
        .aksi-admin-group {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 6px;
        }
        .aksi-admin-group .form-select-sm {
            min-width: 195px;
            max-width: 230px;
        }

        /* Tablet & Layar Menengah */
        @media (max-width: 1199.98px) {
            .main-content {
                padding: 20px;
            }
            .aksi-admin-group {
                flex-wrap: wrap;
            }
            .aksi-admin-group .form-select-sm {
                min-width: 165px;
                max-width: 100%;
                flex: 1 1 165px;
            }
        }

        /* Mobile & Tablet Offcanvas (<= 991.98px, selaras dengan index.php) */
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper {
                margin-left: 0;
            }
            .main-content {
                padding: 16px 14px;
            }
            .page-banner {
                padding: 18px;
                border-radius: 14px;
            }
        }

        /* HP (<= 768px) - Tabel menjadi kartu berlabel */
        @media (max-width: 768px) {
            .main-content {
                padding: 14px 12px;
            }
            .page-banner {
                padding: 16px;
                border-radius: 12px;
            }
            .page-banner .badge.fs-6 {
                width: 100%;
                justify-content: center;
                display: inline-flex;
                align-items: center;
                font-size: 0.88rem !important;
            }
            .card-custom.p-4 {
                padding: 14px !important;
                border-radius: 12px;
            }

            .table-responsive { overflow-x: visible; }
            .table,
            .table thead,
            .table tbody,
            .table th,
            .table td,
            .table tr {
                display: block;
                width: 100%;
            }
            .table thead { display: none; }
            .table tbody tr {
                background: #ffffff;
                border: 1px solid #bfdbfe;
                border-left: 4px solid #0284c7;
                border-radius: 12px;
                padding: 10px 14px;
                margin-bottom: 12px;
                box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            }
            .table tbody tr:nth-child(even) { background-color: #f8faff; }
            .table tbody tr:hover { background-color: #eff6ff; }
            .table tbody td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed #cbd5e1;
                text-align: right;
            }
            .table tbody td:last-child { border-bottom: none; }
            .table tbody td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.74rem;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #1e3a8a;
                text-align: left;
                flex-shrink: 0;
            }
            .col-nowrap {
                white-space: normal;
            }
            .customer-pill {
                justify-content: flex-end;
                word-break: break-word;
            }
            .aksi-admin-group {
                flex-wrap: wrap;
                justify-content: flex-end;
                width: 100%;
            }
            .aksi-admin-group form {
                flex-wrap: wrap;
                justify-content: flex-end;
                width: 100%;
            }
            .aksi-admin-group .form-select-sm {
                min-width: 100%;
                max-width: 100%;
                flex: 1 1 100%;
            }
        }

        /* HP Sangat Kecil (<= 420px) */
        @media (max-width: 420px) {
            .mobile-navbar { padding: 10px 14px; }
            .table tbody td {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }
            .customer-pill,
            .aksi-admin-group,
            .aksi-admin-group form {
                justify-content: flex-start;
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
                <div class="page-banner d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h3 class="fw-bold mb-1"><i class="fas fa-shopping-bag me-2"></i>Manajemen Pesanan Pelanggan</h3>
                        <p class="mb-0 small opacity-90">Kelola antrean cucian, rincian berat &amp; jumlah, serta pembaruan status pengerjaan</p>
                    </div>
                    <span class="badge bg-white text-primary px-3 py-2 rounded-pill shadow-sm fs-6">
                        <i class="fas fa-layer-group me-1"></i> <?= $total_pesanan_count; ?> Pesanan Terdata
                    </span>
                </div>

                <!-- RINGKASAN STATUS PENGERJAAN -->
                <div class="row g-3 mb-4">
                    <div class="col-12 col-sm-6 col-lg-4">
                        <div class="card stat-card stat-indigo p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Total Pesanan</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $total_pesanan_count; ?> <span class="fs-6 fw-normal opacity-90">Pesanan</span></div>
                                </div>
                                <i class="fas fa-clipboard-list fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-lg-4">
                        <div class="card stat-card stat-emerald p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Sudah Selesai Pengerjaan</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $sudah_selesai_count; ?> <span class="fs-6 fw-normal opacity-90">Pesanan</span></div>
                                </div>
                                <i class="fas fa-check-circle fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-4">
                        <div class="card stat-card stat-sky p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Belum Selesai / Diproses</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $belum_selesai_count; ?> <span class="fs-6 fw-normal opacity-90">Pesanan</span></div>
                                </div>
                                <i class="fas fa-spinner fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <?= $pesan; ?>

                <?php if ($edit_trx): ?>
                <!-- FORM EDIT PESANAN (UPDATE) -->
                <div class="card card-custom edit-card-highlight p-4 mb-4">
                    <h5 class="fw-bold text-dark mb-3">
                        <i class="fas fa-edit text-warning me-2"></i>Edit Pesanan #TRX-<?= htmlspecialchars((string)($edit_trx[$col_t_id] ?? '')); ?>
                    </h5>

                    <?php
                    $edit_id_val = (string)($edit_trx[$col_t_id] ?? '');
                    $edit_nama_val = (string)($edit_trx['nama_pelanggan'] ?? $edit_trx['nama'] ?? ($nama_pelanggan_by_uid[(string)($edit_trx[$col_t_user] ?? '')] ?? ''));
                    $edit_berat_val = $edit_trx['berat'] ?? $edit_trx['berat_kg'] ?? $edit_trx['jumlah_berat'] ?? ($berat_per_trx[$edit_id_val] ?? '');
                    $edit_layanan_val = getJenisLayananPesanan($edit_trx, $layanan_per_trx, $layanan_per_user, $layanan_per_nama, $nama_produk_by_id);
                    $edit_jumlah_val = getJumlahPesanan($edit_trx, $jumlah_per_trx, $edit_layanan_val) ?? '';
                    ?>

                    <form method="POST" class="row g-3 align-items-end">
                        <input type="hidden" name="id_transaksi" value="<?= htmlspecialchars($edit_id_val); ?>">

                        <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                            <label class="form-label small fw-semibold text-muted">Nama Pelanggan</label>
                            <input type="text" name="nama_pelanggan" class="form-control form-control-sm" value="<?= htmlspecialchars($edit_nama_val); ?>" placeholder="Nama pelanggan">
                        </div>

                        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                            <label class="form-label small fw-semibold text-muted">Jenis Layanan</label>
                            <input type="text" name="jenis_layanan" class="form-control form-control-sm" value="<?= htmlspecialchars($edit_layanan_val); ?>" placeholder="Contoh: Cuci Komplit Reguler">
                        </div>

                        <div class="col-6 col-sm-4 col-md-4 col-lg-1">
                            <label class="form-label small fw-semibold text-muted">Berat (Kg)</label>
                            <input type="number" name="berat_cucian" step="0.1" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_berat_val); ?>" placeholder="3">
                        </div>

                        <div class="col-6 col-sm-4 col-md-4 col-lg-1">
                            <label class="form-label small fw-semibold text-muted">Jumlah</label>
                            <input type="number" name="jumlah_cucian" step="1" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_jumlah_val); ?>" placeholder="1">
                        </div>

                        <div class="col-12 col-sm-4 col-md-4 col-lg-2">
                            <label class="form-label small fw-semibold text-muted">Total Tagihan (Rp)</label>
                            <input type="number" name="total_harga" step="100" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($edit_trx['total_harga'] ?? $edit_trx['total'] ?? '0')); ?>" required>
                        </div>

                        <div class="col-12 col-sm-8 col-md-8 col-lg-2">
                            <label class="form-label small fw-semibold text-muted">Status Cucian</label>
                            <?php $status_form = $edit_trx['status_cucian'] ?? $edit_trx['status'] ?? 'Menunggu Pembayaran'; ?>
                            <select name="status_cucian" class="form-select form-select-sm">
                                <option value="Menunggu Pembayaran" <?= $status_form == 'Menunggu Pembayaran' ? 'selected' : ''; ?>>Menunggu Pembayaran</option>
                                <option value="Menunggu Verifikasi Pembayaran" <?= $status_form == 'Menunggu Verifikasi Pembayaran' ? 'selected' : ''; ?>>Menunggu Verifikasi Pembayaran</option>
                                <option value="Diproses (COD - Bayar Saat Terima/Ambil)" <?= $status_form == 'Diproses (COD - Bayar Saat Terima/Ambil)' ? 'selected' : ''; ?>>Diproses (COD - Bayar Saat Terima/Ambil)</option>
                                <option value="Sedang Dicuci / Diproses" <?= $status_form == 'Sedang Dicuci / Diproses' ? 'selected' : ''; ?>>Sedang Dicuci / Diproses</option>
                                <option value="Sedang Dikeringkan" <?= $status_form == 'Sedang Dikeringkan' ? 'selected' : ''; ?>>Sedang Dikeringkan</option>
                                <option value="Sedang Disetrika" <?= $status_form == 'Sedang Disetrika' ? 'selected' : ''; ?>>Sedang Disetrika</option>
                                <option value="Proses Packing / Siap Diambil" <?= $status_form == 'Proses Packing / Siap Diambil' ? 'selected' : ''; ?>>Proses Packing / Siap Diambil</option>
                                <option value="Cucian Selesai (Siap Diambil/Diantar)" <?= $status_form == 'Cucian Selesai (Siap Diambil/Diantar)' ? 'selected' : ''; ?>>Cucian Selesai (Siap Diambil/Diantar)</option>
                                <option value="Sudah Diambil / Selesai Transaksi" <?= $status_form == 'Sudah Diambil / Selesai Transaksi' ? 'selected' : ''; ?>>Sudah Diambil / Selesai Transaksi</option>
                            </select>
                        </div>

                        <div class="col-12 col-sm-4 col-md-4 col-lg-1 d-flex gap-1">
                            <button type="submit" name="update_pesanan" class="btn btn-warning btn-sm fw-semibold text-dark w-100">Update</button>
                            <a href="pesanan.php" class="btn btn-outline-secondary btn-sm">Batal</a>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <div class="card card-custom p-4">
                    <!-- Legenda Tahap Pengerjaan Cucian -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3 border-bottom">
                        <div class="small fw-semibold text-muted">
                            <i class="fas fa-tags text-primary me-1"></i> Alur Status Pengerjaan:
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-1"><i class="fas fa-soap me-1"></i>Dicuci</span>
                            <span class="badge rounded-pill bg-info-subtle text-dark border border-info-subtle px-3 py-1"><i class="fas fa-wind me-1"></i>Dikeringkan</span>
                            <span class="badge rounded-pill bg-light text-dark border px-3 py-1"><i class="fas fa-shirt me-1"></i>Disetrika</span>
                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1"><i class="fas fa-box-open me-1"></i>Packing &amp; Selesai</span>
                        </div>
                    </div>

                    <!-- Form Pencarian Pesanan -->
                    <form method="GET" class="row g-2 mb-4 align-items-center">
                        <div class="col-12 col-sm-8 col-md-6 col-lg-5">
                            <div class="input-group">
                                <span class="input-group-text bg-primary-subtle text-primary border-primary-subtle"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control border-primary-subtle" placeholder="Cari ID transaksi, pelanggan, layanan, status..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary fw-semibold shadow-sm"><i class="fas fa-search me-1"></i>Cari</button>
                        </div>
                        <?php if ($search !== ''): ?>
                        <div class="col-auto">
                            <a href="pesanan.php" class="btn btn-outline-secondary">Reset</a>
                        </div>
                        <?php endif; ?>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>ID Transaksi</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Jenis Layanan</th>
                                    <th>Tanggal Masuk</th>
                                    <th>Berat</th>
                                    <th>Jumlah</th>
                                    <th>Total Tagihan</th>
                                    <th>Status Cucian</th>
                                    <th style="min-width: 360px;">Aksi Admin</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if (!empty($db_error)) {
                                    echo '<tr><td colspan="10" class="text-center text-danger">Gagal membaca pesanan: ' . htmlspecialchars($db_error) . '</td></tr>';
                                } elseif (count($transaksi) > 0) {
                                    $no = 1;
                                    foreach ($transaksi as $trx) {
                                        $id_trx = $trx['id_transaksi'] ?? $trx['id'];
                                        $status = $trx['status_cucian'] ?? $trx['status'] ?? 'Menunggu Pembayaran';
                                        $nama_pemesan = $trx['nama_tampil'] ?? $trx['nama'] ?? $trx['email'] ?? 'Pelanggan #' . ($trx['id_user'] ?? $trx['user_id']);
                                        $total = $trx['total_harga'] ?? $trx['total'] ?? 0;
                                        $tanggal = $trx['tanggal'] ?? $trx['created_at'] ?? date('Y-m-d');

                                        $jenis_layanan_tampil = getJenisLayananPesanan($trx, $layanan_per_trx, $layanan_per_user, $layanan_per_nama, $nama_produk_by_id);
                                        if ($jenis_layanan_tampil !== '') {
                                            $badge_layanan = "<span class='badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1'>" . htmlspecialchars($jenis_layanan_tampil) . "</span>";
                                        } else {
                                            $badge_layanan = "<span class='text-muted small'>-</span>";
                                        }

                                        // Keterangan berat terpisah
                                        $raw_berat = $trx['berat'] ?? $trx['berat_kg'] ?? $trx['jumlah_berat'] ?? ($berat_per_trx[(string)$id_trx] ?? null);
                                        if ($raw_berat !== null && $raw_berat !== '' && floatval($raw_berat) > 0) {
                                            $keterangan_berat = "<span class='badge bg-info-subtle text-dark border border-info-subtle px-2 py-1'>" . formatAngkaBersih($raw_berat) . " Kg</span>";
                                        } else {
                                            $keterangan_berat = "<span class='text-muted small'>-</span>";
                                        }

                                        // Keterangan jumlah terpisah dengan seluruh satuan yang sesuai
                                        $raw_jumlah = getJumlahPesanan($trx, $jumlah_per_trx, $jenis_layanan_tampil);
                                        $satuan_tampil = getSatuanPesananAdmin($trx, $satuan_per_trx, $jenis_layanan_tampil);
                                        if ($raw_jumlah !== null && floatval($raw_jumlah) > 0) {
                                            $keterangan_jumlah = "<span class='badge bg-warning-subtle text-dark border border-warning-subtle px-2 py-1'>" . formatAngkaBersih($raw_jumlah) . " " . htmlspecialchars($satuan_tampil) . "</span>";
                                        } else {
                                            $keterangan_jumlah = "<span class='text-muted small'>-</span>";
                                        }

                                        $badge_status_html = renderBadgeAdminStatus((string)$status);

                                        echo "<tr>
                                                <td data-label='No' class='col-nowrap'><span class='badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle'>" . $no++ . "</span></td>
                                                <td data-label='ID Transaksi' class='col-nowrap'><span class='trx-code-pill'>#TRX-" . htmlspecialchars((string)$id_trx) . "</span></td>
                                                <td data-label='Nama Pelanggan' class='col-nowrap'><span class='customer-pill'><i class='fas fa-user-circle'></i>" . htmlspecialchars((string)$nama_pemesan) . "</span></td>
                                                <td data-label='Jenis Layanan'>" . $badge_layanan . "</td>
                                                <td data-label='Tanggal Masuk' class='col-nowrap'><span class='badge bg-light text-secondary border'><i class='far fa-calendar-alt me-1'></i>" . htmlspecialchars((string)$tanggal) . "</span></td>
                                                <td data-label='Berat' class='col-nowrap'>" . $keterangan_berat . "</td>
                                                <td data-label='Jumlah' class='col-nowrap'>" . $keterangan_jumlah . "</td>
                                                <td data-label='Total Tagihan' class='col-nowrap'><span class='nominal-pill'>Rp " . number_format(floatval($total), 0, ',', '.') . "</span></td>
                                                <td data-label='Status Cucian'>" . $badge_status_html . "</td>
                                                <td data-label='Aksi Admin'>
                                                    <div class='aksi-admin-group'>
                                                        <form method='POST' class='d-flex align-items-center gap-1 mb-0'>
                                                            <input type='hidden' name='id_transaksi' value='" . htmlspecialchars((string)$id_trx) . "'>
                                                            <select name='status_cucian' class='form-select form-select-sm'>
                                                                <option value='Menunggu Pembayaran' " . ($status == 'Menunggu Pembayaran' ? 'selected' : '') . ">Menunggu Pembayaran</option>
                                                                <option value='Menunggu Verifikasi Pembayaran' " . ($status == 'Menunggu Verifikasi Pembayaran' ? 'selected' : '') . ">Menunggu Verifikasi</option>
                                                                <option value='Diproses (COD - Bayar Saat Terima/Ambil)' " . (strpos($status, 'COD') !== false ? 'selected' : '') . ">Diproses (COD)</option>
                                                                <option value='Sedang Dicuci / Diproses' " . (strpos($status, 'Dicuci') !== false ? 'selected' : '') . ">Sedang Dicuci / Diproses</option>
                                                                <option value='Sedang Dikeringkan' " . (strpos($status, 'Dikeringkan') !== false ? 'selected' : '') . ">Sedang Dikeringkan</option>
                                                                <option value='Sedang Disetrika' " . (strpos($status, 'Disetrika') !== false ? 'selected' : '') . ">Sedang Disetrika</option>
                                                                <option value='Proses Packing / Siap Diambil' " . (strpos($status, 'Packing') !== false ? 'selected' : '') . ">Proses Packing / Siap Diambil</option>
                                                                <option value='Cucian Selesai (Siap Diambil/Diantar)' " . (strpos($status, 'Cucian Selesai') !== false ? 'selected' : '') . ">Selesai (Siap Diambil)</option>
                                                                <option value='Sudah Diambil / Selesai Transaksi' " . (strpos($status, 'Diambil') !== false ? 'selected' : '') . ">Sudah Diambil / Selesai</option>
                                                            </select>
                                                            <button type='submit' name='update_status' class='btn btn-primary btn-sm fw-semibold text-nowrap shadow-sm'>Simpan</button>
                                                        </form>
                                                        <a href='pesanan.php?edit=" . urlencode((string)$id_trx) . "' class='btn btn-warning btn-sm fw-semibold text-dark text-nowrap shadow-sm' title='Edit Pesanan'>Edit</a>
                                                        <a href='pesanan.php?hapus=" . urlencode((string)$id_trx) . "' class='btn btn-danger btn-sm fw-semibold text-nowrap shadow-sm' title='Hapus Pesanan' onclick=\"return confirm('Yakin ingin menghapus pesanan #TRX-" . htmlspecialchars((string)$id_trx) . "?');\">Hapus</a>
                                                    </div>
                                                </td>
                                              </tr>";
                                    }
                                } else {
                                    $pesan_kosong = ($search !== '')
                                        ? 'Tidak ada pesanan yang cocok dengan pencarian "' . htmlspecialchars($search) . '".'
                                        : 'Belum ada pesanan masuk dari pelanggan. Silakan coba buat pesanan dari akun pelanggan.';
                                    echo '<tr><td colspan="10" class="text-center text-muted py-4">' . $pesan_kosong . '</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>