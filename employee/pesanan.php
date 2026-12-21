<?php
// employee/pesanan.php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['admin_logged']) && !isset($_SESSION['karyawan_logged'])) {
    header("Location: ../login.php");
    exit();
}

$message = '';
$error_msg = '';
$search = trim($_GET['search'] ?? '');
$edit_pesanan = null;

// Helper deteksi kolom tabel (PDO)
function getPesananTableColumns(PDO $pdo, string $tableName): array {
    try {
        return $pdo->query("SHOW COLUMNS FROM `{$tableName}`")->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

// Helper deteksi satuan default dari nama layanan (sepatu -> Pasang, dll.)
function deteksiSatuanDariNamaLayanan(string $teksLayanan): ?string {
    $low = strtolower(trim($teksLayanan));
    if ($low === '') {
        return null;
    }

    if (strpos($low, 'sepatu') !== false || strpos($low, 'sandal') !== false || strpos($low, 'pasang') !== false) {
        return 'Pasang';
    }
    if (strpos($low, 'helai') !== false || strpos($low, 'sprei') !== false || strpos($low, 'selimut') !== false) {
        return 'Helai';
    }
    if (strpos($low, 'bed cover') !== false || strpos($low, 'jas') !== false || strpos($low, 'set') !== false) {
        return 'Set';
    }
    if (strpos($low, 'kiloan') !== false || preg_match('/\bkg\b/i', $low)) {
        return 'Kg';
    }
    if (strpos($low, 'satuan') !== false || strpos($low, 'pcs') !== false || strpos($low, 'item') !== false) {
        return 'Pcs';
    }

    return null;
}

// Helper parse jumlah & satuan dari teks tanda kurung (...) secara tepat sesuai satuan/keterangannya
function parseJumlahDanSatuanPesanan(string $teks): array {
    if ($teks === '') {
        return ['jumlah' => null, 'satuan' => null];
    }

    $satuan_bawaan = deteksiSatuanDariNamaLayanan($teks);

    if (preg_match_all('/\(\s*(\d+(?:\.\d+)?)\s*(Pcs|Pasang|Helai|Set|Kg|Item)?\s*\)/i', $teks, $matches, PREG_SET_ORDER)) {
        $total_jml = 0.0;
        $satuan_list = [];
        foreach ($matches as $m) {
            $total_jml += floatval($m[1]);
            $sat_item = isset($m[2]) && trim($m[2]) !== ''
                ? ucfirst(strtolower(trim($m[2])))
                : ($satuan_bawaan ?: 'Pcs');
            $satuan_list[] = $sat_item;
        }
        $satuan_unik = array_values(array_unique($satuan_list));
        $satuan_hasil = count($satuan_unik) === 1 ? $satuan_unik[0] : (implode(', ', $satuan_unik) ?: ($satuan_bawaan ?: 'Pcs'));

        return [
            'jumlah' => $total_jml > 0 ? $total_jml : null,
            'satuan' => $total_jml > 0 ? $satuan_hasil : null,
        ];
    }

    return ['jumlah' => null, 'satuan' => $satuan_bawaan];
}

// Helper format angka agar bilangan bulat tampil tanpa .0
function formatAngkaPesanan($angka): string {
    $val = floatval($angka);
    if (abs($val - round($val)) < 0.00001) {
        return (string)(int)round($val);
    }
    return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
}

// Helper sinkronisasi otomatis pesanan masuk ke tabel `pelanggan` agar langsung tercantum di daftar pelanggan
function syncPesananKePelangganOtomatis(PDO $pdo, array $row, array $detailInfo = []): void {
    $colsPel = getPesananTableColumns($pdo, 'pelanggan');
    if (empty($colsPel)) {
        return;
    }

    $namaPel = trim((string)($row['nama_pemesan'] ?? $row['nama_pelanggan'] ?? $row['nama'] ?? $row['u_nama'] ?? ''));
    if ($namaPel === '' || stripos($namaPel, 'Pelanggan Walk-In') === 0 || preg_match('/^Pelanggan\s*#?\d*$/i', $namaPel)) {
        return;
    }

    $emailPel = trim((string)($row['email'] ?? $row['u_email'] ?? ''));
    $telpPel  = trim((string)($row['telepon'] ?? $row['no_telp'] ?? $row['no_hp'] ?? $row['u_telepon'] ?? $row['u_no_telp'] ?? ''));
    $alamatPel = trim((string)($row['alamat'] ?? $row['u_alamat'] ?? ''));

    // Lengkapi email/telepon/alamat dari tabel users jika ada id_user
    $uidTrx = (int)($row['id_user'] ?? $row['user_id'] ?? 0);
    if ($uidTrx > 0 && ($emailPel === '' || $telpPel === '' || $alamatPel === '')) {
        $colsU = getPesananTableColumns($pdo, 'users');
        $colPkU = in_array('id', $colsU) ? 'id' : (in_array('id_user', $colsU) ? 'id_user' : '');
        if ($colPkU !== '') {
            try {
                $stU = $pdo->prepare("SELECT * FROM users WHERE `{$colPkU}` = :uid LIMIT 1");
                $stU->execute(['uid' => $uidTrx]);
                if ($rU = $stU->fetch(PDO::FETCH_ASSOC)) {
                    if ($emailPel === '') $emailPel = trim((string)($rU['email'] ?? ''));
                    if ($telpPel === '')  $telpPel  = trim((string)($rU['telepon'] ?? $rU['no_telp'] ?? $rU['no_hp'] ?? ''));
                    if ($alamatPel === '') $alamatPel = trim((string)($rU['alamat'] ?? ''));
                }
            } catch (PDOException $eU) {
                // Abaikan
            }
        }
    }

    $jenisPel = trim((string)(
        $row['jenis_layanan_tampil']
        ?? ($row['jenis_pesanan'] ?? ($row['jenis_layanan'] ?? ($row['layanan'] ?? '')))
    ));
    if (($jenisPel === '' || $jenisPel === '-') && !empty($detailInfo['layanan'])) {
        $jenisPel = implode(', ', $detailInfo['layanan']);
    }

    $beratPel = null;
    if (isset($row['berat_tampil']) && $row['berat_tampil'] !== null && floatval($row['berat_tampil']) > 0) {
        $beratPel = floatval($row['berat_tampil']);
    } elseif (isset($row['berat']) && $row['berat'] !== '' && floatval($row['berat']) > 0) {
        $beratPel = floatval($row['berat']);
    } elseif (isset($row['berat_kg']) && $row['berat_kg'] !== '' && floatval($row['berat_kg']) > 0) {
        $beratPel = floatval($row['berat_kg']);
    } elseif (!empty($detailInfo['berat']) && floatval($detailInfo['berat']) > 0) {
        $beratPel = floatval($detailInfo['berat']);
    }

    $jumlahPel = null;
    if (isset($row['jumlah_tampil']) && $row['jumlah_tampil'] !== null && floatval($row['jumlah_tampil']) > 0) {
        $jumlahPel = floatval($row['jumlah_tampil']);
    } elseif (isset($row['jumlah']) && $row['jumlah'] !== '' && floatval($row['jumlah']) > 0) {
        $jumlahPel = floatval($row['jumlah']);
    } elseif (isset($row['qty']) && $row['qty'] !== '' && floatval($row['qty']) > 0) {
        $jumlahPel = floatval($row['qty']);
    } elseif (!empty($detailInfo['jumlah']) && floatval($detailInfo['jumlah']) > 0) {
        $jumlahPel = floatval($detailInfo['jumlah']);
    }

    $satuanPel = trim((string)($row['satuan_tampil'] ?? $row['keterangan'] ?? ''));
    if ($satuanPel === '') {
        $satuanPel = deteksiSatuanDariNamaLayanan($jenisPel) ?? 'Pcs';
    }

    $totalPel = floatval($row['total_harga'] ?? $row['total'] ?? 0);

    try {
        $existing = null;
        $pidTrx = (int)($row['id_pelanggan'] ?? $row['pelanggan_id'] ?? 0);
        $colPkPel = in_array('id_pelanggan', $colsPel) ? 'id_pelanggan' : (in_array('id', $colsPel) ? 'id' : '');

        if ($pidTrx > 0 && $colPkPel !== '') {
            $stPid = $pdo->prepare("SELECT * FROM pelanggan WHERE `{$colPkPel}` = :pid LIMIT 1");
            $stPid->execute(['pid' => $pidTrx]);
            $existing = $stPid->fetch(PDO::FETCH_ASSOC);
        }
        if (!$existing && $emailPel !== '' && $emailPel !== '-' && in_array('email', $colsPel)) {
            $stEm = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(email)) = LOWER(TRIM(:em)) LIMIT 1");
            $stEm->execute(['em' => $emailPel]);
            $existing = $stEm->fetch(PDO::FETCH_ASSOC);
        }
        if (!$existing && in_array('nama_pelanggan', $colsPel)) {
            $stNm = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(nama_pelanggan)) = LOWER(TRIM(:nm)) LIMIT 1");
            $stNm->execute(['nm' => $namaPel]);
            $existing = $stNm->fetch(PDO::FETCH_ASSOC);
        } elseif (!$existing && in_array('nama', $colsPel)) {
            $stNm = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(nama)) = LOWER(TRIM(:nm)) LIMIT 1");
            $stNm->execute(['nm' => $namaPel]);
            $existing = $stNm->fetch(PDO::FETCH_ASSOC);
        }

        if ($existing && $colPkPel !== '') {
            $sets = [];
            $params = ['id' => $existing[$colPkPel]];

            if ($emailPel !== '' && $emailPel !== '-' && in_array('email', $colsPel) && (empty($existing['email']) || $existing['email'] === '-')) {
                $sets[] = "email = :em";
                $params['em'] = $emailPel;
            }
            if ($telpPel !== '' && $telpPel !== '-') {
                if (in_array('telepon', $colsPel) && (empty($existing['telepon']) || $existing['telepon'] === '-')) {
                    $sets[] = "telepon = :tp";
                    $params['tp'] = $telpPel;
                } elseif (in_array('no_telp', $colsPel) && (empty($existing['no_telp']) || $existing['no_telp'] === '-')) {
                    $sets[] = "no_telp = :tp";
                    $params['tp'] = $telpPel;
                }
            }
            if ($alamatPel !== '' && $alamatPel !== '-' && in_array('alamat', $colsPel) && (empty($existing['alamat']) || $existing['alamat'] === '-')) {
                $sets[] = "alamat = :al";
                $params['al'] = $alamatPel;
            }
            if ($jenisPel !== '' && $jenisPel !== '-') {
                foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cj) {
                    if (in_array($cj, $colsPel)) {
                        $sets[] = "`{$cj}` = :jn";
                        $params['jn'] = $jenisPel;
                        break;
                    }
                }
            }
            if ($beratPel !== null && $beratPel > 0) {
                foreach (['berat', 'berat_kg'] as $cb) {
                    if (in_array($cb, $colsPel)) {
                        $sets[] = "`{$cb}` = :br";
                        $params['br'] = $beratPel;
                        break;
                    }
                }
            }
            if ($jumlahPel !== null && $jumlahPel > 0) {
                foreach (['jumlah', 'qty'] as $cjm) {
                    if (in_array($cjm, $colsPel)) {
                        $sets[] = "`{$cjm}` = :jm";
                        $params['jm'] = $jumlahPel;
                        break;
                    }
                }
            }
            if ($satuanPel !== '' && in_array('keterangan', $colsPel)) {
                $sets[] = "keterangan = :kt";
                $params['kt'] = $satuanPel;
            }
            if ($totalPel > 0) {
                foreach (['total_harga', 'total', 'harga'] as $ct) {
                    if (in_array($ct, $colsPel)) {
                        $sets[] = "`{$ct}` = :th";
                        $params['th'] = $totalPel;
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

            if (in_array('nama_pelanggan', $colsPel)) {
                $insCols[] = "nama_pelanggan";
                $insVals[] = ":nm";
                $params['nm'] = $namaPel;
            } elseif (in_array('nama', $colsPel)) {
                $insCols[] = "nama";
                $insVals[] = ":nm";
                $params['nm'] = $namaPel;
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

            if ($jenisPel !== '' && $jenisPel !== '-') {
                foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cj) {
                    if (in_array($cj, $colsPel)) {
                        $insCols[] = "`{$cj}`";
                        $insVals[] = ":jn";
                        $params['jn'] = $jenisPel;
                        break;
                    }
                }
            }

            if ($beratPel !== null && $beratPel > 0) {
                foreach (['berat', 'berat_kg'] as $cb) {
                    if (in_array($cb, $colsPel)) {
                        $insCols[] = "`{$cb}`";
                        $insVals[] = ":br";
                        $params['br'] = $beratPel;
                        break;
                    }
                }
            }

            if ($jumlahPel !== null && $jumlahPel > 0) {
                foreach (['jumlah', 'qty'] as $cjm) {
                    if (in_array($cjm, $colsPel)) {
                        $insCols[] = "`{$cjm}`";
                        $insVals[] = ":jm";
                        $params['jm'] = $jumlahPel;
                        break;
                    }
                }
            }

            if ($satuanPel !== '' && in_array('keterangan', $colsPel)) {
                $insCols[] = "keterangan";
                $insVals[] = ":kt";
                $params['kt'] = $satuanPel;
            }

            if ($totalPel > 0) {
                foreach (['total_harga', 'total', 'harga'] as $ct) {
                    if (in_array($ct, $colsPel)) {
                        $insCols[] = "`{$ct}`";
                        $insVals[] = ":th";
                        $params['th'] = $totalPel;
                        break;
                    }
                }
            }

            if (!empty($insCols)) {
                $pdo->prepare("INSERT INTO pelanggan (" . implode(', ', $insCols) . ") VALUES (" . implode(', ', $insVals) . ")")->execute($params);
            }
        }
    } catch (PDOException $eSync) {
        // Abaikan jika gagal sinkron
    }
}

// Helper deteksi path/URL bukti pembayaran secara aman (read-only untuk karyawan)
function resolveBuktiPembayaranKaryawan(array $row, array $cols_t = []): ?array {
    $kandidat_kolom = [
        'bukti_pembayaran',
        'bukti_bayar',
        'bukti_transfer',
        'foto_bukti',
        'file_bukti',
        'bukti',
        'gambar_bukti',
        'struk_pembayaran',
        'struk_bayar',
        'struk',
        'bukti_payment',
        'payment_proof',
        'gambar',
        'foto',
    ];

    foreach ($row as $colKey => $valTmp) {
        $lowKey = strtolower((string)$colKey);
        if (
            !in_array($colKey, $kandidat_kolom, true)
            && (
                strpos($lowKey, 'bukti') !== false
                || strpos($lowKey, 'bayar') !== false
                || strpos($lowKey, 'transfer') !== false
                || strpos($lowKey, 'struk') !== false
            )
        ) {
            $kandidat_kolom[] = $colKey;
        }
    }

    $nilai_raw = '';
    foreach ($kandidat_kolom as $col) {
        if (isset($row[$col]) && trim((string)$row[$col]) !== '') {
            $nilai_raw = trim((string)$row[$col]);
            break;
        }
    }

    if ($nilai_raw === '' || $nilai_raw === '-' || strtoupper($nilai_raw) === 'NULL') {
        return null;
    }

    // Jika sudah berupa URL http/https atau path berawalan slash
    if (preg_match('#^(https?://)#i', $nilai_raw)) {
        $url = $nilai_raw;
    } elseif (strpos($nilai_raw, '/') === 0) {
        $url = $nilai_raw;
    } else {
        $bersih = ltrim(str_replace('\\', '/', $nilai_raw), '/');
        $nama_file = basename($bersih);
        $kandidat_relatif = [
            $bersih,
            '../' . $bersih,
            '../assets/img/bukti/' . $nama_file,
            '../assets/img/' . $nama_file,
            '../assets/uploads/bukti/' . $nama_file,
            '../assets/uploads/pembayaran/' . $nama_file,
            '../assets/uploads/' . $nama_file,
            '../uploads/bukti/' . $nama_file,
            '../uploads/pembayaran/' . $nama_file,
            '../uploads/' . $nama_file,
        ];

        $url = (strpos($bersih, 'assets/') === 0 || strpos($bersih, 'uploads/') === 0)
            ? '../' . $bersih
            : '../assets/img/bukti/' . $nama_file;

        foreach ($kandidat_relatif as $rel) {
            if (file_exists(__DIR__ . '/' . $rel)) {
                $url = $rel;
                break;
            }
        }
    }

    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: $url, PATHINFO_EXTENSION));
    $is_pdf = ($ext === 'pdf');

    return [
        'url'    => $url,
        'is_pdf' => $is_pdf,
        'nama'   => basename($nilai_raw),
    ];
}

$cols_t_crud = getPesananTableColumns($pdo, 'transaksi');
$col_t_pk_crud = in_array('id_transaksi', $cols_t_crud) ? 'id_transaksi' : (in_array('id', $cols_t_crud) ? 'id' : 'id_transaksi');
$col_t_usr_crud = in_array('id_user', $cols_t_crud) ? 'id_user' : (in_array('user_id', $cols_t_crud) ? 'user_id' : '');
$col_t_jenis_crud = in_array('jenis_pesanan', $cols_t_crud) ? 'jenis_pesanan' : (in_array('jenis_layanan', $cols_t_crud) ? 'jenis_layanan' : (in_array('layanan', $cols_t_crud) ? 'layanan' : ''));
$col_t_jml_crud = in_array('jumlah', $cols_t_crud) ? 'jumlah' : (in_array('qty', $cols_t_crud) ? 'qty' : '');
$col_t_brt_crud = in_array('berat', $cols_t_crud) ? 'berat' : (in_array('berat_kg', $cols_t_crud) ? 'berat_kg' : '');
$col_t_tot_crud = in_array('total_harga', $cols_t_crud) ? 'total_harga' : (in_array('total', $cols_t_crud) ? 'total' : '');
$col_t_st_crud = in_array('status_cucian', $cols_t_crud) ? 'status_cucian' : (in_array('status', $cols_t_crud) ? 'status' : '');

// Helper sinkronisasi edit/hapus pesanan karyawan ke tabel detail & pelanggan
function syncPesananKaryawan(PDO $pdo, string $mode, string $idTrx, array $data = []): void {
    $idInt = (int)$idTrx;
    if ($idInt <= 0) {
        return;
    }

    $trxOld = [];
    try {
        $colsT = getPesananTableColumns($pdo, 'transaksi');
        $colPk = in_array('id_transaksi', $colsT) ? 'id_transaksi' : (in_array('id', $colsT) ? 'id' : '');
        if ($colPk !== '') {
            $st = $pdo->prepare("SELECT * FROM transaksi WHERE `{$colPk}` = :id LIMIT 1");
            $st->execute(['id' => $idInt]);
            $trxOld = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (PDOException $eOld) {
        $trxOld = [];
    }

    $namaLama = trim((string)($trxOld['nama_pelanggan'] ?? $trxOld['nama'] ?? ''));
    $uidTrx = (int)($trxOld['id_user'] ?? $trxOld['user_id'] ?? 0);
    $emailLama = '';
    if ($uidTrx > 0) {
        try {
            $colsU = getPesananTableColumns($pdo, 'users');
            $colPkU = in_array('id', $colsU) ? 'id' : (in_array('id_user', $colsU) ? 'id_user' : '');
            if ($colPkU !== '' && in_array('email', $colsU)) {
                $stU = $pdo->prepare("SELECT email, nama FROM users WHERE `{$colPkU}` = :uid LIMIT 1");
                $stU->execute(['uid' => $uidTrx]);
                $rU = $stU->fetch(PDO::FETCH_ASSOC);
                if ($rU) {
                    $emailLama = trim((string)($rU['email'] ?? ''));
                    if ($namaLama === '') $namaLama = trim((string)($rU['nama'] ?? ''));
                }
            }
        } catch (PDOException $eU) {
            // Abaikan
        }
    }

    if ($mode === 'delete') {
        foreach (['detail_transaksi', 'transaksi_detail', 'item_transaksi', 'detail_pesanan', 'laporan_transaksi'] as $tblChild) {
            $colsChild = getPesananTableColumns($pdo, $tblChild);
            if (!empty($colsChild)) {
                $colFk = in_array('id_transaksi', $colsChild) ? 'id_transaksi' : (in_array('transaksi_id', $colsChild) ? 'transaksi_id' : (in_array('pesanan_id', $colsChild) ? 'pesanan_id' : ''));
                if ($colFk !== '') {
                    try {
                        $pdo->prepare("DELETE FROM `{$tblChild}` WHERE `{$colFk}` = :id")->execute(['id' => $idInt]);
                    } catch (PDOException $eChild) {
                        // Abaikan
                    }
                }
            }
        }

        // Hapus juga data pelanggan terkait jika tidak ada pesanan lain atas pelanggan tersebut
        $colsPel = getPesananTableColumns($pdo, 'pelanggan');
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
                try {
                    $pdo->prepare("DELETE FROM pelanggan WHERE `{$colPkPel}` > 0 AND (" . implode(' OR ', $condsPel) . ")")->execute($paramsPel);
                } catch (PDOException $ePelDel) {
                    // Abaikan
                }
            }
        }
    } elseif ($mode === 'update') {
        $colsPel = getPesananTableColumns($pdo, 'pelanggan');
        if (!empty($colsPel)) {
            $setsPel = [];
            $paramsPel = [];
            $namaBaru = trim((string)($data['nama_pelanggan'] ?? ''));
            $jenisBaru = trim((string)($data['jenis_pesanan'] ?? ''));
            $beratBaru = $data['berat'] ?? null;
            $jumlahBaru = $data['jumlah'] ?? null;

            if ($namaBaru !== '') {
                foreach (['nama_pelanggan', 'nama'] as $cnPel) {
                    if (in_array($cnPel, $colsPel)) {
                        $setsPel[] = "`{$cnPel}` = :nb";
                        $paramsPel['nb'] = $namaBaru;
                        break;
                    }
                }
            }
            if ($jenisBaru !== '') {
                foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cjPel) {
                    if (in_array($cjPel, $colsPel)) {
                        $setsPel[] = "`{$cjPel}` = :jb";
                        $paramsPel['jb'] = $jenisBaru;
                        break;
                    }
                }
            }
            if ($beratBaru !== null && $beratBaru > 0) {
                foreach (['berat', 'berat_kg'] as $cbPel) {
                    if (in_array($cbPel, $colsPel)) {
                        $setsPel[] = "`{$cbPel}` = :bb";
                        $paramsPel['bb'] = $beratBaru;
                        break;
                    }
                }
            }
            if ($jumlahBaru !== null && $jumlahBaru > 0 && in_array('jumlah', $colsPel)) {
                $setsPel[] = "`jumlah` = :jmb";
                $paramsPel['jmb'] = $jumlahBaru;
            }

            if (!empty($setsPel)) {
                $wherePel = [];
                if ($emailLama !== '' && in_array('email', $colsPel)) {
                    $wherePel[] = "LOWER(TRIM(email)) = LOWER(TRIM(:wem))";
                    $paramsPel['wem'] = $emailLama;
                }
                if ($namaLama !== '') {
                    foreach (['nama_pelanggan', 'nama'] as $cnPel) {
                        if (in_array($cnPel, $colsPel)) {
                            $wherePel[] = "LOWER(TRIM(`{$cnPel}`)) = LOWER(TRIM(:wnm))";
                            $paramsPel['wnm'] = $namaLama;
                        }
                    }
                }
                if (!empty($wherePel)) {
                    try {
                        $pdo->prepare("UPDATE pelanggan SET " . implode(', ', $setsPel) . " WHERE " . implode(' OR ', $wherePel))->execute($paramsPel);
                    } catch (PDOException $ePelUpd) {
                        // Abaikan
                    }
                }
            }
        }
    }
}

// Ambil daftar katalog produk untuk form edit pesanan
$katalog_pesanan_crud = [];
try {
    $cols_p_crud = getPesananTableColumns($pdo, 'produk');
    if (!empty($cols_p_crud)) {
        $col_p_nama_crud = in_array('nama_produk', $cols_p_crud) ? 'nama_produk' : (in_array('nama', $cols_p_crud) ? 'nama' : '');
        if ($col_p_nama_crud !== '') {
            $stmtPCrud = $pdo->query("SELECT * FROM produk ORDER BY `{$col_p_nama_crud}` ASC");
            foreach ($stmtPCrud->fetchAll(PDO::FETCH_ASSOC) as $rpCrud) {
                $nmC = trim((string)($rpCrud[$col_p_nama_crud] ?? ''));
                if ($nmC !== '') {
                    $katalog_pesanan_crud[] = [
                        'nama'  => $nmC,
                        'harga' => (float)($rpCrud['harga'] ?? 0),
                    ];
                }
            }
        }
    }
} catch (PDOException $ePCrud) {
    $katalog_pesanan_crud = [];
}

// CRUD: EDIT DATA PESANAN
if (isset($_POST['simpan_edit_pesanan']) && !empty($cols_t_crud)) {
    $id_edit_trx = trim((string)($_POST['id_edit_transaksi'] ?? ''));
    $nama_p_edit = trim((string)($_POST['nama_pelanggan_edit'] ?? ''));
    $jenis_p_edit = trim((string)($_POST['jenis_pesanan_edit'] ?? ''));
    $jml_p_edit = isset($_POST['jumlah_edit']) && $_POST['jumlah_edit'] !== '' ? floatval($_POST['jumlah_edit']) : null;
    $brt_p_edit = isset($_POST['berat_edit']) && $_POST['berat_edit'] !== '' ? floatval($_POST['berat_edit']) : null;
    $tot_p_edit = isset($_POST['total_harga_edit']) ? floatval($_POST['total_harga_edit']) : 0;
    $st_p_edit = trim((string)($_POST['status_edit'] ?? 'Menunggu Pembayaran'));

    if ($id_edit_trx === '' || $nama_p_edit === '' || $jenis_p_edit === '') {
        $error_msg = "ID transaksi, nama pelanggan, dan jenis layanan wajib diisi.";
    } else {
        $updSets = [];
        $updParams = ['id_trx' => $id_edit_trx];

        if (in_array('nama_pelanggan', $cols_t_crud)) {
            $updSets[] = "`nama_pelanggan` = :nama_pelanggan";
            $updParams['nama_pelanggan'] = $nama_p_edit;
        }
        if ($col_t_jenis_crud !== '') {
            $updSets[] = "`{$col_t_jenis_crud}` = :jenis";
            $updParams['jenis'] = $jenis_p_edit;
        }
        if ($col_t_jml_crud !== '') {
            $updSets[] = "`{$col_t_jml_crud}` = :jumlah";
            $updParams['jumlah'] = ($jml_p_edit !== null && $jml_p_edit > 0) ? $jml_p_edit : null;
        }
        if ($col_t_brt_crud !== '') {
            $updSets[] = "`{$col_t_brt_crud}` = :berat";
            $updParams['berat'] = ($brt_p_edit !== null && $brt_p_edit > 0) ? $brt_p_edit : null;
        }
        if ($col_t_tot_crud !== '') {
            $updSets[] = "`{$col_t_tot_crud}` = :total";
            $updParams['total'] = $tot_p_edit;
        }
        if ($col_t_st_crud !== '') {
            $updSets[] = "`{$col_t_st_crud}` = :status";
            $updParams['status'] = $st_p_edit;
        }

        if (!empty($updSets)) {
            try {
                syncPesananKaryawan($pdo, 'update', $id_edit_trx, [
                    'nama_pelanggan' => $nama_p_edit,
                    'jenis_pesanan'  => $jenis_p_edit,
                    'berat'          => $brt_p_edit,
                    'jumlah'         => $jml_p_edit,
                ]);

                $sqlUpd = "UPDATE transaksi SET " . implode(', ', $updSets) . " WHERE `{$col_t_pk_crud}` = :id_trx";
                $pdo->prepare($sqlUpd)->execute($updParams);
                $message = "Data pesanan #TRX-" . htmlspecialchars($id_edit_trx) . " berhasil diperbarui dan disinkronkan!";
            } catch (PDOException $eUpd) {
                $error_msg = "Gagal mengedit pesanan: " . $eUpd->getMessage();
            }
        }
    }
}

// CRUD: HAPUS PESANAN
if (isset($_GET['hapus']) && !empty($cols_t_crud)) {
    $id_hapus_trx = trim((string)$_GET['hapus']);
    if ($id_hapus_trx !== '') {
        try {
            syncPesananKaryawan($pdo, 'delete', $id_hapus_trx);
            $pdo->prepare("DELETE FROM transaksi WHERE `{$col_t_pk_crud}` = :id_trx")->execute(['id_trx' => $id_hapus_trx]);
            $message = "Pesanan #TRX-" . htmlspecialchars($id_hapus_trx) . " berhasil dihapus dan disinkronkan!";
        } catch (PDOException $eDel) {
            $error_msg = "Gagal menghapus pesanan: " . $eDel->getMessage();
        }
    }
}

// Proses Update Status Pengerjaan Cucian
if (isset($_POST['update_status'])) {
    $id_transaksi = $_POST['id'];
    $status_baru  = $_POST['status'];

    try {
        $stmt = $pdo->prepare("UPDATE transaksi SET status_cucian = ? WHERE id_transaksi = ?");
        $stmt->execute([$status_baru, $id_transaksi]);
        $message = "Status pesanan #TRX-" . htmlspecialchars($id_transaksi) . " berhasil diperbarui!";
    } catch (PDOException $e) {
        $error_msg = "Gagal memperbarui status: " . $e->getMessage();
    }
}

// Fetch Data Transaksi (otomatis mendeteksi nama pelanggan, jenis layanan, jumlah, satuan, & berat tanpa duplikasi)
try {
    $cols_u = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    $col_u_id = in_array('id', $cols_u) ? 'id' : 'id_user';
    $has_u_nama = in_array('nama', $cols_u);
    $has_u_email = in_array('email', $cols_u);
    $has_u_telp = in_array('telepon', $cols_u) ? 'telepon' : (in_array('no_telp', $cols_u) ? 'no_telp' : '');
    $has_u_alamat = in_array('alamat', $cols_u);

    $cols_t = $pdo->query("SHOW COLUMNS FROM transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $col_t_user = in_array('id_user', $cols_t) ? 'id_user' : 'user_id';
    $col_t_id = in_array('id_transaksi', $cols_t) ? 'id_transaksi' : 'id';

    // Map nama pelanggan dari tabel `pelanggan` jika transaksi walk-in menyertakan id_pelanggan / pelanggan_id
    $pelanggan_by_id = [];
    $pelanggan_terbaru_nama = null;
    try {
        $cols_pel = $pdo->query("SHOW COLUMNS FROM pelanggan")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($cols_pel)) {
            $col_pel_id = in_array('id_pelanggan', $cols_pel) ? 'id_pelanggan' : (in_array('id', $cols_pel) ? 'id' : '');
            $col_pel_nama = in_array('nama_pelanggan', $cols_pel) ? 'nama_pelanggan' : (in_array('nama', $cols_pel) ? 'nama' : '');
            if ($col_pel_id !== '' && $col_pel_nama !== '') {
                foreach ($pdo->query("SELECT `{$col_pel_id}` AS pid, `{$col_pel_nama}` AS pnama FROM pelanggan ORDER BY `{$col_pel_id}` DESC")->fetchAll(PDO::FETCH_ASSOC) as $rp) {
                    if (!empty($rp['pnama'])) {
                        $pnama_clean = trim((string)$rp['pnama']);
                        $pelanggan_by_id[(string)$rp['pid']] = $pnama_clean;
                        if ($pelanggan_terbaru_nama === null) {
                            $pelanggan_terbaru_nama = $pnama_clean;
                        }
                    }
                }
            }
        }
    } catch (PDOException $ePel) {
        $pelanggan_by_id = [];
    }

    $select_u = [];
    if ($has_u_nama) {
        $select_u[] = "u.nama AS u_nama";
    }
    if ($has_u_email) {
        $select_u[] = "u.email AS u_email";
    }
    if ($has_u_telp !== '') {
        $select_u[] = "u.`{$has_u_telp}` AS u_telepon";
    }
    if ($has_u_alamat) {
        $select_u[] = "u.alamat AS u_alamat";
    }
    $extra_select = !empty($select_u) ? ", " . implode(", ", $select_u) : "";

    $query = "SELECT t.*{$extra_select}
              FROM transaksi t 
              LEFT JOIN users u ON t.{$col_t_user} = u.{$col_u_id}
              ORDER BY t.{$col_t_id} DESC";
    $stmt = $pdo->query($query);
    $rows_raw = $stmt->fetchAll();

    // Cek apakah ada tabel detail/item transaksi untuk melengkapi jenis layanan, jumlah, & berat jika belum ada di kolom transaksi
    $detail_by_trx = [];
    foreach (['detail_transaksi', 'transaksi_detail', 'item_transaksi', 'detail_pesanan'] as $tbl_det) {
        try {
            $cols_d = $pdo->query("SHOW COLUMNS FROM `{$tbl_det}`")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($cols_d)) {
                $col_d_trx = in_array('id_transaksi', $cols_d) ? 'id_transaksi' : (in_array('transaksi_id', $cols_d) ? 'transaksi_id' : (in_array('pesanan_id', $cols_d) ? 'pesanan_id' : ''));
                $col_d_prod = in_array('id_produk', $cols_d) ? 'id_produk' : (in_array('produk_id', $cols_d) ? 'produk_id' : '');
                $col_d_jml = in_array('jumlah', $cols_d) ? 'jumlah' : (in_array('qty', $cols_d) ? 'qty' : '');
                $col_d_brt = in_array('berat', $cols_d) ? 'berat' : (in_array('berat_kg', $cols_d) ? 'berat_kg' : '');

                if ($col_d_trx !== '') {
                    $has_prod_table = false;
                    $col_p_id = 'id';
                    $col_p_nama = 'nama_produk';
                    try {
                        $cols_p = $pdo->query("SHOW COLUMNS FROM produk")->fetchAll(PDO::FETCH_COLUMN);
                        if (!empty($cols_p)) {
                            $has_prod_table = true;
                            $col_p_id = in_array('id', $cols_p) ? 'id' : 'id_produk';
                            $col_p_nama = in_array('nama_produk', $cols_p) ? 'nama_produk' : (in_array('nama', $cols_p) ? 'nama' : 'nama_produk');
                        }
                    } catch (PDOException $eP) {
                        $has_prod_table = false;
                    }

                    if ($has_prod_table && $col_d_prod !== '') {
                        $sql_d = "SELECT d.*, p.`{$col_p_nama}` AS nama_layanan_det
                                  FROM `{$tbl_det}` d
                                  LEFT JOIN produk p ON d.`{$col_d_prod}` = p.`{$col_p_id}`";
                    } else {
                        $sql_d = "SELECT * FROM `{$tbl_det}`";
                    }

                    foreach ($pdo->query($sql_d)->fetchAll(PDO::FETCH_ASSOC) as $rd) {
                        $tid = (string)($rd[$col_d_trx] ?? '');
                        if ($tid === '') {
                            continue;
                        }
                        if (!isset($detail_by_trx[$tid])) {
                            $detail_by_trx[$tid] = ['layanan' => [], 'berat' => 0.0, 'jumlah' => 0.0, 'satuan' => []];
                        }
                        $nama_l = trim((string)($rd['nama_layanan_det'] ?? $rd['nama_produk'] ?? $rd['nama_layanan'] ?? ''));
                        if ($nama_l !== '' && !in_array($nama_l, $detail_by_trx[$tid]['layanan'])) {
                            $detail_by_trx[$tid]['layanan'][] = $nama_l;
                            $sat_det = deteksiSatuanDariNamaLayanan($nama_l);
                            if ($sat_det !== null && !in_array($sat_det, $detail_by_trx[$tid]['satuan'])) {
                                $detail_by_trx[$tid]['satuan'][] = $sat_det;
                            }
                        }
                        if ($col_d_jml !== '' && isset($rd[$col_d_jml]) && $rd[$col_d_jml] !== '' && $rd[$col_d_jml] !== null) {
                            $detail_by_trx[$tid]['jumlah'] += (float)$rd[$col_d_jml];
                        }
                        if ($col_d_brt !== '' && isset($rd[$col_d_brt]) && $rd[$col_d_brt] !== '' && $rd[$col_d_brt] !== null) {
                            $detail_by_trx[$tid]['berat'] += (float)$rd[$col_d_brt];
                        }
                    }
                }
                break;
            }
        } catch (PDOException $eD) {
            // Lanjut ke kandidat tabel detail berikutnya
        }
    }

    $semua_pesanan = [];
    $seen_trx_ids = [];
    foreach ($rows_raw as $r) {
        $r['id_transaksi'] = $r['id_transaksi'] ?? $r['id'];
        $tid_str = (string)$r['id_transaksi'];
        if ($tid_str !== '' && isset($seen_trx_ids[$tid_str])) {
            continue;
        }
        if ($tid_str !== '') {
            $seen_trx_ids[$tid_str] = true;
        }

        $pid_trx = (string)($r['id_pelanggan'] ?? ($r['pelanggan_id'] ?? ''));
        $uid_trx = (string)($r[$col_t_user] ?? '');
        $nama_dari_pelanggan = ($pid_trx !== '' && isset($pelanggan_by_id[$pid_trx])) ? $pelanggan_by_id[$pid_trx] : null;

        $kandidat_nama = [
            trim((string)($r['nama_pelanggan'] ?? '')),
            trim((string)($r['nama'] ?? '')),
            trim((string)($r['u_nama'] ?? '')),
            $nama_dari_pelanggan ? trim((string)$nama_dari_pelanggan) : '',
            trim((string)($r['u_email'] ?? '')),
        ];

        $nama_cust_deteksi = '';
        foreach ($kandidat_nama as $kn) {
            if ($kn !== '' && stripos($kn, 'Pelanggan Walk-In') !== 0 && !preg_match('/^Pelanggan\s*#?\d*$/i', $kn)) {
                $nama_cust_deteksi = $kn;
                break;
            }
        }
        if ($nama_cust_deteksi === '') {
            if ($pid_trx === '' && ($uid_trx === '' || $uid_trx === '0') && !empty($pelanggan_terbaru_nama)) {
                $nama_cust_deteksi = $pelanggan_terbaru_nama;
            } else {
                $nama_cust_deteksi = 'Pelanggan Walk-In';
            }
        }
        $r['nama_pemesan'] = $nama_cust_deteksi;

        // Deteksi Jenis Layanan
        $jenis_deteksi = trim((string)(
            $r['jenis_pesanan']
            ?? ($r['jenis_layanan'] ?? ($r['layanan'] ?? ($r['nama_layanan'] ?? ($r['nama_produk'] ?? ''))))
        ));
        if ($jenis_deteksi === '' && !empty($detail_by_trx[$tid_str]['layanan'])) {
            $jenis_deteksi = implode(', ', $detail_by_trx[$tid_str]['layanan']);
        }
        $r['jenis_layanan_tampil'] = $jenis_deteksi !== '' ? $jenis_deteksi : '-';

        // Deteksi Jumlah item & satuannya (dari format "(X Satuan)" pada jenis_pesanan, nama layanan seperti sepatu -> Pasang, atau kolom tabel)
        $parsed_kurung = parseJumlahDanSatuanPesanan($jenis_deteksi);
        $satuan_kolom = isset($r['keterangan']) && trim((string)$r['keterangan']) !== ''
            ? ucfirst(strtolower(trim((string)$r['keterangan'])))
            : null;
        $satuan_detail = (!empty($detail_by_trx[$tid_str]['satuan']))
            ? (count($detail_by_trx[$tid_str]['satuan']) === 1 ? $detail_by_trx[$tid_str]['satuan'][0] : implode(', ', $detail_by_trx[$tid_str]['satuan']))
            : null;
        $satuan_fallback = $satuan_kolom ?: ($satuan_detail ?: 'Pcs');
        $jumlah_raw = $r['jumlah'] ?? ($r['qty'] ?? null);

        if ($parsed_kurung['jumlah'] !== null) {
            $r['jumlah_tampil'] = $parsed_kurung['jumlah'];
            $r['satuan_tampil'] = $parsed_kurung['satuan'] ?? $satuan_fallback;
        } elseif ($jumlah_raw !== null && $jumlah_raw !== '' && (float)$jumlah_raw > 0) {
            $r['jumlah_tampil'] = (float)$jumlah_raw;
            $r['satuan_tampil'] = $satuan_fallback;
        } elseif (!empty($detail_by_trx[$tid_str]['jumlah']) && (float)$detail_by_trx[$tid_str]['jumlah'] > 0) {
            $r['jumlah_tampil'] = (float)$detail_by_trx[$tid_str]['jumlah'];
            $r['satuan_tampil'] = $satuan_fallback;
        } else {
            $r['jumlah_tampil'] = null;
            $r['satuan_tampil'] = $parsed_kurung['satuan'] ?? ($satuan_kolom ?: $satuan_detail);
        }

        // Deteksi Berat
        $berat_raw = $r['berat'] ?? ($r['berat_kg'] ?? ($r['total_berat'] ?? null));
        if ($berat_raw !== null && $berat_raw !== '' && (float)$berat_raw > 0) {
            $r['berat_tampil'] = (float)$berat_raw;
        } elseif (!empty($detail_by_trx[$tid_str]['berat']) && (float)$detail_by_trx[$tid_str]['berat'] > 0) {
            $r['berat_tampil'] = (float)$detail_by_trx[$tid_str]['berat'];
        } else {
            $r['berat_tampil'] = null;
        }

        // Deteksi Bukti Pembayaran (Read-Only)
        $r['bukti_info'] = resolveBuktiPembayaranKaryawan($r, $cols_t);

        // Sinkronkan otomatis pesanan masuk ke tabel pelanggan agar langsung tercantum di daftar pelanggan
        syncPesananKePelangganOtomatis($pdo, $r, $detail_by_trx[$tid_str] ?? []);

        $semua_pesanan[] = $r;
    }
} catch (PDOException $e) {
    try {
        $stmt = $pdo->query("SELECT * FROM transaksi ORDER BY id_transaksi DESC");
        $rows_raw = $stmt->fetchAll();
        $semua_pesanan = [];
        $seen_trx_ids = [];
        foreach ($rows_raw as $r) {
            $r['id_transaksi'] = $r['id_transaksi'] ?? $r['id'];
            $tid_str = (string)$r['id_transaksi'];
            if ($tid_str !== '' && isset($seen_trx_ids[$tid_str])) {
                continue;
            }
            if ($tid_str !== '') {
                $seen_trx_ids[$tid_str] = true;
            }
            $nama_tmp = trim((string)($r['nama_pelanggan'] ?? ($r['nama'] ?? 'Pelanggan Walk-In')));
            $r['nama_pemesan'] = $nama_tmp !== '' ? $nama_tmp : 'Pelanggan Walk-In';
            $jenis_tmp = trim((string)($r['jenis_pesanan'] ?? ($r['jenis_layanan'] ?? ($r['layanan'] ?? '-')))) ?: '-';
            $r['jenis_layanan_tampil'] = $jenis_tmp;
            $parsed_kurung = parseJumlahDanSatuanPesanan($jenis_tmp);
            $satuan_kolom = isset($r['keterangan']) && trim((string)$r['keterangan']) !== ''
                ? ucfirst(strtolower(trim((string)$r['keterangan'])))
                : null;
            $satuan_fallback = $satuan_kolom ?: 'Pcs';
            $jumlah_raw = $r['jumlah'] ?? ($r['qty'] ?? null);
            if ($parsed_kurung['jumlah'] !== null) {
                $r['jumlah_tampil'] = $parsed_kurung['jumlah'];
                $r['satuan_tampil'] = $parsed_kurung['satuan'] ?? $satuan_fallback;
            } elseif ($jumlah_raw !== null && $jumlah_raw !== '' && (float)$jumlah_raw > 0) {
                $r['jumlah_tampil'] = (float)$jumlah_raw;
                $r['satuan_tampil'] = $satuan_fallback;
            } else {
                $r['jumlah_tampil'] = null;
                $r['satuan_tampil'] = $parsed_kurung['satuan'] ?? $satuan_kolom;
            }
            $berat_raw = $r['berat'] ?? ($r['berat_kg'] ?? null);
            $r['berat_tampil'] = ($berat_raw !== null && $berat_raw !== '' && (float)$berat_raw > 0) ? (float)$berat_raw : null;
            $r['bukti_info'] = resolveBuktiPembayaranKaryawan($r);

            // Sinkronkan otomatis pesanan masuk ke tabel pelanggan agar langsung tercantum di daftar pelanggan
            syncPesananKePelangganOtomatis($pdo, $r);

            $semua_pesanan[] = $r;
        }
    } catch (PDOException $ex) {
        $semua_pesanan = [];
    }
}

// Ambil data pesanan jika tombol Edit diklik
if (isset($_GET['edit']) && $_GET['edit'] !== '') {
    $id_edit_target = (string)$_GET['edit'];
    foreach ($semua_pesanan as $item_ed) {
        if ((string)($item_ed['id_transaksi'] ?? '') === $id_edit_target) {
            $edit_pesanan = $item_ed;
            break;
        }
    }
}

// Filter hasil pencarian jika ada kata kunci
if ($search !== '') {
    $keyword = strtolower(ltrim($search, '#'));
    $keyword_id = preg_replace('/^trx[-_\s]*/i', '', $keyword);
    $pesanan_list = [];

    foreach ($semua_pesanan as $row_trx) {
        $id_val = strtolower((string) ($row_trx['id_transaksi'] ?? ''));
        $kode_trx = 'trx-' . $id_val;
        $nama_val = strtolower((string) ($row_trx['nama_pemesan'] ?? ''));
        $jenis_val = strtolower((string) ($row_trx['jenis_layanan_tampil'] ?? ''));
        $satuan_jml = strtolower((string)($row_trx['satuan_tampil'] ?? 'pcs'));
        $jumlah_val = ($row_trx['jumlah_tampil'] !== null) ? strtolower(formatAngkaPesanan($row_trx['jumlah_tampil']) . ' ' . $satuan_jml) : '';
        $berat_val = ($row_trx['berat_tampil'] !== null) ? strtolower(formatAngkaPesanan($row_trx['berat_tampil']) . ' kg') : '';
        $status_val = strtolower((string) ($row_trx['status_cucian'] ?? ''));

        $cocok_id = ($keyword_id !== '' && (strpos($id_val, $keyword_id) !== false || strpos($kode_trx, $keyword) !== false));
        $cocok_nama = (strpos($nama_val, $keyword) !== false);
        $cocok_jenis = (strpos($jenis_val, $keyword) !== false);
        $cocok_jumlah = ($jumlah_val !== '' && strpos($jumlah_val, $keyword) !== false);
        $cocok_berat = ($berat_val !== '' && strpos($berat_val, $keyword) !== false);
        $cocok_status = (strpos($status_val, $keyword) !== false);

        if ($cocok_id || $cocok_nama || $cocok_jenis || $cocok_jumlah || $cocok_berat || $cocok_status) {
            $pesanan_list[] = $row_trx;
        }
    }
} else {
    $pesanan_list = $semua_pesanan;
}

// Hitung ringkasan status pengerjaan (Sudah Selesai vs Belum Selesai)
$total_pesanan_count = count($pesanan_list);
$sudah_selesai_count = 0;
$belum_selesai_count = 0;

foreach ($pesanan_list as $item_pesanan) {
    $st_cek = strtolower((string) ($item_pesanan['status_cucian'] ?? ''));
    if (strpos($st_cek, 'selesai') !== false || strpos($st_cek, 'lunas') !== false) {
        $sudah_selesai_count++;
    } else {
        $belum_selesai_count++;
    }
}

$opsi_status_cucian = [
    'Menunggu Pembayaran',
    'Menunggu Verifikasi Pembayaran',
    'Diproses (COD - Bayar Saat Terima/Ambil)',
    'Sedang Dicuci / Diproses',
    'Sedang Dikeringkan',
    'Sedang Disetrika',
    'Proses Packing / Siap Diambil',
    'Cucian Selesai (Siap Diambil/Diantar)',
    'Sudah Diambil / Selesai Transaksi',
];

function renderBadgeStatusKaryawan(string $status): string {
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
        $cls = 'bg-violet-emp text-white';
        $icon = 'fa-shirt';
    } elseif (strpos($low, 'packing') !== false || strpos($low, 'siap') !== false) {
        $cls = 'bg-teal-emp text-white';
        $icon = 'fa-box-open';
    } elseif (strpos($low, 'dicuci') !== false || strpos($low, 'cod') !== false) {
        $cls = 'bg-primary text-white';
        $icon = 'fa-soap';
    }

    return "<span class='badge {$cls} status-badge-custom shadow-sm'><i class='fas {$icon}'></i>" . htmlspecialchars($status) . "</span>";
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Progress Pesanan Karyawan - ACS Laundry</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        html, body {
            background: linear-gradient(135deg, #eff6ff 0%, #f4f6f9 55%, #f0fdfa 100%);
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 0.92rem;
            overflow-x: hidden;
            min-height: 100vh;
        }
        .app-container { display: flex; width: 100%; min-height: 100vh; align-items: stretch; }
        .desktop-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            z-index: 1020;
            background-color: #1e293b;
        }
        .main-wrapper { flex: 1; min-width: 0; margin-left: 260px; display: flex; flex-direction: column; background: linear-gradient(135deg, #eff6ff 0%, #f4f6f9 55%, #f0fdfa 100%); }
        .main-content { padding: 25px; flex: 1; width: 100%; max-width: 100%; overflow-x: hidden; }
        .emp-hero {
            background: linear-gradient(135deg, #2563eb 0%, #0284c7 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 20px 24px;
            box-shadow: 0 10px 24px -8px rgba(37, 99, 235, 0.35);
        }
        .emp-stat {
            border: none;
            border-radius: 14px;
            color: #ffffff;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08);
            transition: transform 0.2s ease;
        }
        .emp-stat:hover { transform: translateY(-2px); }
        .emp-stat-blue { background: linear-gradient(135deg, #1d4ed8, #3b82f6); }
        .emp-stat-green { background: linear-gradient(135deg, #059669, #10b981); }
        .emp-stat-cyan { background: linear-gradient(135deg, #0284c7, #06b6d4); }
        .card-custom { background: #ffffff; border-radius: 14px; border: 1px solid #e0e7ff; box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05); }

        /* PERAPIAN FONT & PERATAAN TABEL */
        .table thead th {
            background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
            color: #ffffff;
            border: none;
            font-size: 0.84rem;
            font-weight: 600;
            white-space: nowrap;
            vertical-align: middle;
            padding: 12px 14px;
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
        .bg-violet-emp { background-color: #7c3aed !important; }
        .bg-teal-emp { background-color: #0d9488 !important; }
        .trx-badge-emp {
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
        }
        .nominal-badge-emp {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 700;
            display: inline-block;
        }
        .btn-bukti-emp {
            background-color: #f0f9ff;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            font-weight: 600;
            white-space: nowrap;
        }
        .btn-bukti-emp:hover {
            background-color: #0284c7;
            color: #ffffff;
            border-color: #0284c7;
        }
        .bukti-preview-img {
            max-width: 100%;
            max-height: 420px;
            object-fit: contain;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            background-color: #f8fafc;
        }
        
        /* WARNA SIDEBAR PORTAL KARYAWAN: KEMBALI KE KODE AWAL #1e293b */
        .karyawan-sidebar {
            width: 260px;
            min-width: 260px;
            background-color: #1e293b;
            color: #ffffff;
            min-height: 100%;
            display: flex;
            flex-direction: column;
            padding: 20px 0;
        }
        .karyawan-sidebar .brand-title {
            padding: 10px 20px 25px 20px;
            font-size: 1.25rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #ffffff;
        }
        .karyawan-sidebar .nav-menu {
            list-style: none;
            padding: 0 12px;
            margin: 0;
            flex: 1;
        }
        .karyawan-sidebar .nav-item {
            margin-bottom: 6px;
        }
        .karyawan-sidebar .nav-link-custom {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            color: #94a3b8;
            text-decoration: none;
            font-weight: 500;
            border-radius: 8px;
            transition: all 0.2s;
        }
        .karyawan-sidebar .nav-link-custom:hover {
            background-color: rgba(255, 255, 255, 0.06);
            color: #ffffff;
        }
        .karyawan-sidebar .nav-link-custom.active {
            background-color: #2563eb;
            color: #ffffff;
            font-weight: 600;
        }

        /* TOPBAR MOBILE */
        .mobile-navbar {
            display: none;
            background-color: #1e293b;
            color: #ffffff;
            padding: 12px 20px;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1030;
            box-shadow: 0 2px 10px rgba(0,0,0,0.3);
        }
        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .app-container { background-color: #f4f6f9; }
            .main-content { padding: 15px; }
            .emp-hero { padding: 16px 18px; }
            .card-custom { padding: 16px !important; }
        }

        /* TAMPILAN PESANAN MENURUN KE BAWAH DI HP */
        @media (max-width: 767.98px) {
            .table-responsive {
                overflow-x: visible;
            }
            .table thead {
                display: none;
            }
            .table,
            .table tbody,
            .table tr,
            .table td {
                display: block;
                width: 100%;
            }
            .table tbody tr {
                background-color: #ffffff !important;
                border: 1px solid #dbeafe;
                border-radius: 12px;
                padding: 12px 14px;
                margin-bottom: 14px;
                box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
            }
            .table tbody td {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed #e2e8f0;
                font-size: 0.85rem;
                text-align: right;
            }
            .table tbody td:last-child {
                border-bottom: none;
                padding-bottom: 2px;
                padding-top: 10px;
            }
            .table tbody td::before {
                content: attr(data-label);
                font-weight: 700;
                color: #475569;
                text-align: left;
                flex-shrink: 0;
                font-size: 0.8rem;
            }
            .table tbody td[data-label="Update Status"],
            .table tbody td[data-label="Aksi"] {
                flex-direction: column;
                align-items: stretch;
                text-align: left;
            }
            .table tbody td[data-label="Update Status"] form {
                width: 100%;
                flex-wrap: wrap;
            }
            .table tbody td[data-label="Update Status"] select {
                flex: 1 1 160px;
                min-width: 0 !important;
            }
            .table tbody td[data-label="Aksi"] > div {
                width: 100%;
            }
            .table tbody td[data-label="Aksi"] > div a {
                flex: 1;
                text-align: center;
            }
            .col-nowrap {
                white-space: normal;
            }
            .status-badge-custom {
                white-space: normal;
                text-align: left;
            }
        }
    </style>
</head>
<body>

    <!-- TOP NAVBAR MOBILE -->
    <div class="mobile-navbar">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-light btn-sm px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas">
                <i class="fas fa-bars fs-5"></i>
            </button>
            <span class="fw-bold fs-6 mb-0">Portal Karyawan</span>
        </div>
        <span class="badge bg-primary">Staff</span>
    </div>

    <!-- DRAWER SIDEBAR MOBILE -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <div class="karyawan-sidebar w-100">
                <div class="brand-title">
                    <span>Portal Karyawan</span>
                </div>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="index.php" class="nav-link-custom <?= ($current_page == 'index.php' || $current_page == 'dashboard.php') ? 'active' : ''; ?>">
                            <i class="fas fa-home"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="absensi.php" class="nav-link-custom <?= ($current_page == 'absensi.php') ? 'active' : ''; ?>">
                            <i class="fas fa-camera"></i> Absensi & Shift
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="pesanan.php" class="nav-link-custom <?= ($current_page == 'pesanan.php') ? 'active' : ''; ?>">
                            <i class="fas fa-tshirt"></i> Progress Pesanan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="pelanggan.php" class="nav-link-custom <?= ($current_page == 'pelanggan.php') ? 'active' : ''; ?>">
                            <i class="fas fa-users"></i> Manajemen Pelanggan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="stok.php" class="nav-link-custom <?= ($current_page == 'stok.php') ? 'active' : ''; ?>">
                            <i class="fas fa-boxes-stacked"></i> Stok Bahan Baku
                        </a>
                    </li>
                    <li class="nav-item mt-4">
                        <a href="../logout.php" class="nav-link-custom text-danger">
                            <i class="fas fa-sign-out-alt"></i> Keluar
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="app-container">
        <!-- SIDEBAR DESKTOP PORTAL KARYAWAN -->
        <div class="desktop-sidebar">
            <div class="karyawan-sidebar">
                <div class="brand-title">
                    <span>Portal Karyawan</span>
                </div>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="index.php" class="nav-link-custom <?= ($current_page == 'index.php' || $current_page == 'dashboard.php') ? 'active' : ''; ?>">
                            <i class="fas fa-home"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="absensi.php" class="nav-link-custom <?= ($current_page == 'absensi.php') ? 'active' : ''; ?>">
                            <i class="fas fa-camera"></i> Absensi & Shift
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="pesanan.php" class="nav-link-custom <?= ($current_page == 'pesanan.php') ? 'active' : ''; ?>">
                            <i class="fas fa-tshirt"></i> Progress Pesanan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="pelanggan.php" class="nav-link-custom <?= ($current_page == 'pelanggan.php') ? 'active' : ''; ?>">
                            <i class="fas fa-users"></i> Manajemen Pelanggan
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="stok.php" class="nav-link-custom <?= ($current_page == 'stok.php') ? 'active' : ''; ?>">
                            <i class="fas fa-boxes-stacked"></i> Stok Bahan Baku
                        </a>
                    </li>
                    <li class="nav-item mt-4">
                        <a href="../logout.php" class="nav-link-custom text-danger">
                            <i class="fas fa-sign-out-alt"></i> Keluar
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <!-- KONTEN UTAMA -->
        <div class="main-wrapper">
            <div class="main-content">
                <div class="emp-hero d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h3 class="fw-bold mb-1"><i class="fas fa-tshirt me-2"></i>Progress Pesanan Karyawan</h3>
                        <p class="mb-0 small opacity-90">Pantau dan perbarui tahapan cuci, keringkan, setrika, hingga selesai</p>
                    </div>
                    <span class="badge bg-white text-primary px-3 py-2 rounded-pill shadow-sm fs-6">
                        <i class="fas fa-boxes-packing me-1"></i> <?= $total_pesanan_count; ?> Pesanan
                    </span>
                </div>

                <!-- RINGKASAN STATUS PENGERJAAN -->
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <div class="card emp-stat emp-stat-blue p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Total Pesanan</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $total_pesanan_count; ?> <span class="fs-6 fw-normal opacity-90">Pesanan</span></div>
                                </div>
                                <i class="fas fa-clipboard-list fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card emp-stat emp-stat-green p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="small opacity-90 fw-semibold">Sudah Selesai Pengerjaan</div>
                                    <div class="fs-4 fw-bold mt-1"><?= $sudah_selesai_count; ?> <span class="fs-6 fw-normal opacity-90">Pesanan</span></div>
                                </div>
                                <i class="fas fa-check-circle fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card emp-stat emp-stat-cyan p-3">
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

                <?php if ($message !== ''): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error_msg !== ''): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($error_msg); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($edit_pesanan): ?>
                <!-- FORM EDIT PESANAN -->
                <div class="card card-custom p-4 mb-4" style="border-left: 5px solid #f59e0b;">
                    <h5 class="fw-bold text-dark mb-3">
                        <i class="fas fa-edit text-warning me-2"></i>Edit Pesanan #TRX-<?= htmlspecialchars((string)($edit_pesanan['id_transaksi'] ?? '')); ?>
                    </h5>
                    <form method="POST" class="row g-3 align-items-end">
                        <input type="hidden" name="id_edit_transaksi" value="<?= htmlspecialchars((string)($edit_pesanan['id_transaksi'] ?? '')); ?>">

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Nama Pelanggan</label>
                            <input type="text" name="nama_pelanggan_edit" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($edit_pesanan['nama_pemesan'] ?? '')); ?>" required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label small fw-semibold text-muted">Jenis Layanan</label>
                            <input type="text" name="jenis_pesanan_edit" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($edit_pesanan['jenis_layanan_tampil'] ?? '')); ?>" required>
                        </div>

                        <div class="col-md-1">
                            <label class="form-label small fw-semibold text-muted">Berat (Kg)</label>
                            <input type="number" name="berat_edit" step="0.1" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($edit_pesanan['berat_tampil'] ?? '')); ?>">
                        </div>

                        <div class="col-md-1">
                            <label class="form-label small fw-semibold text-muted">Jumlah</label>
                            <input type="number" name="jumlah_edit" step="1" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($edit_pesanan['jumlah_tampil'] ?? '')); ?>">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-muted">Total Tagihan (Rp)</label>
                            <input type="number" name="total_harga_edit" step="100" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($edit_pesanan['total_harga'] ?? $edit_pesanan['total'] ?? '0')); ?>" required>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label small fw-semibold text-muted">Status Cucian</label>
                            <?php $st_ed = $edit_pesanan['status_cucian'] ?? 'Menunggu Pembayaran'; ?>
                            <select name="status_edit" class="form-select form-select-sm">
                                <?php foreach ($opsi_status_cucian as $optSt): ?>
                                    <option value="<?= htmlspecialchars($optSt); ?>" <?= $st_ed == $optSt ? 'selected' : ''; ?>><?= htmlspecialchars($optSt); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 d-flex gap-2">
                            <button type="submit" name="simpan_edit_pesanan" class="btn btn-warning btn-sm fw-semibold text-dark">Simpan Perubahan</button>
                            <a href="pesanan.php" class="btn btn-outline-secondary btn-sm">Batal</a>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <div class="card card-custom p-4">
                    <!-- Indikator Tahapan Pengerjaan -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3 border-bottom">
                        <div class="small fw-semibold text-muted">
                            <i class="fas fa-layer-group text-primary me-1"></i> Tahapan Cucian:
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-1"><i class="fas fa-soap me-1"></i>Dicuci</span>
                            <span class="badge rounded-pill bg-info-subtle text-dark border border-info-subtle px-3 py-1"><i class="fas fa-wind me-1"></i>Dikeringkan</span>
                            <span class="badge rounded-pill bg-light text-dark border px-3 py-1"><i class="fas fa-shirt me-1"></i>Disetrika</span>
                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1"><i class="fas fa-box-open me-1"></i>Packing & Selesai</span>
                        </div>
                    </div>

                    <!-- Form Pencarian -->
                    <form method="GET" class="row g-2 mb-4 align-items-center">
                        <div class="col-md-6 col-lg-5">
                            <div class="input-group">
                                <span class="input-group-text bg-primary-subtle text-primary border-primary-subtle"><i class="fas fa-search"></i></span>
                                <input type="text" name="search" class="form-control border-primary-subtle" placeholder="Cari ID transaksi, nama pelanggan, layanan, status..." value="<?= htmlspecialchars($search); ?>">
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
                                    <th>Berat</th>
                                    <th>Jumlah</th>
                                    <th>Total Tagihan</th>
                                    <th>Bukti Pembayaran</th>
                                    <th>Status Cucian</th>
                                    <th>Update Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($pesanan_list)): ?>
                                    <?php foreach ($pesanan_list as $idx => $p): ?>
                                        <?php
                                        $id_trx_row = $p['id_transaksi'] ?? '';
                                        $status_row = $p['status_cucian'] ?? 'Menunggu Pembayaran';
                                        $total_row = (float)($p['total_harga'] ?? $p['total'] ?? 0);
                                        $badge_html = renderBadgeStatusKaryawan((string)$status_row);
                                        $bukti = $p['bukti_info'] ?? null;
                                        $satuan_jml_row = ($p['satuan_tampil'] ?? '') !== '' ? (string)$p['satuan_tampil'] : 'Pcs';
                                        ?>
                                        <tr>
                                            <td class="col-nowrap" data-label="No"><span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle"><?= $idx + 1; ?></span></td>
                                            <td class="col-nowrap" data-label="ID Transaksi"><span class="trx-badge-emp">#TRX-<?= htmlspecialchars((string)$id_trx_row); ?></span></td>
                                            <td class="col-nowrap" data-label="Nama Pelanggan"><span class="badge rounded-pill bg-indigo-subtle text-dark bg-light border px-3 py-2 fw-semibold"><i class="fas fa-user text-primary me-1"></i><?= htmlspecialchars((string)($p['nama_pemesan'] ?? 'Pelanggan Walk-In')); ?></span></td>
                                            <td data-label="Jenis Layanan"><span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1"><?= htmlspecialchars((string)($p['jenis_layanan_tampil'] ?? '-')); ?></span></td>
                                            <td class="col-nowrap" data-label="Berat">
                                                <?php if ($p['berat_tampil'] !== null): ?>
                                                    <span class="badge bg-info-subtle text-dark border border-info-subtle px-2 py-1"><?= htmlspecialchars(formatAngkaPesanan($p['berat_tampil'])); ?> Kg</span>
                                                <?php else: ?>
                                                    <span class="text-muted small">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="col-nowrap" data-label="Jumlah">
                                                <?php if ($p['jumlah_tampil'] !== null): ?>
                                                    <span class="badge bg-warning-subtle text-dark border border-warning-subtle px-2 py-1"><?= htmlspecialchars(formatAngkaPesanan($p['jumlah_tampil']) . ' ' . $satuan_jml_row); ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted small">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="col-nowrap" data-label="Total Tagihan"><span class="nominal-badge-emp">Rp <?= number_format($total_row, 0, ',', '.'); ?></span></td>
                                            <td class="col-nowrap" data-label="Bukti Pembayaran">
                                                <?php if ($bukti !== null): ?>
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-bukti-emp shadow-sm"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalBuktiBayar"
                                                        data-trx="#TRX-<?= htmlspecialchars((string)$id_trx_row, ENT_QUOTES); ?>"
                                                        data-pelanggan="<?= htmlspecialchars((string)($p['nama_pemesan'] ?? 'Pelanggan Walk-In'), ENT_QUOTES); ?>"
                                                        data-url="<?= htmlspecialchars($bukti['url'], ENT_QUOTES); ?>"
                                                        data-pdf="<?= $bukti['is_pdf'] ? '1' : '0'; ?>"
                                                    >
                                                        <i class="fas fa-image me-1"></i>Lihat Bukti
                                                    </button>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary border px-2 py-1">Belum Ada Bukti</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Status Cucian"><?= $badge_html; ?></td>
                                            <td class="col-nowrap" data-label="Update Status">
                                                <form method="POST" class="d-flex align-items-center gap-1 mb-0">
                                                    <input type="hidden" name="id" value="<?= htmlspecialchars((string)$id_trx_row); ?>">
                                                    <select name="status" class="form-select form-select-sm" style="min-width: 195px;">
                                                        <?php foreach ($opsi_status_cucian as $optSt): ?>
                                                            <option value="<?= htmlspecialchars($optSt); ?>" <?= $status_row == $optSt ? 'selected' : ''; ?>><?= htmlspecialchars($optSt); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" name="update_status" class="btn btn-primary btn-sm fw-semibold shadow-sm">Simpan</button>
                                                </form>
                                            </td>
                                            <td class="col-nowrap" data-label="Aksi">
                                                <div class="d-flex align-items-center gap-1">
                                                    <a href="pesanan.php?edit=<?= urlencode((string)$id_trx_row); ?>" class="btn btn-warning btn-sm fw-semibold text-dark shadow-sm">Edit</a>
                                                    <a href="pesanan.php?hapus=<?= urlencode((string)$id_trx_row); ?>" class="btn btn-danger btn-sm fw-semibold shadow-sm" onclick="return confirm('Yakin ingin menghapus pesanan #TRX-<?= htmlspecialchars((string)$id_trx_row); ?>?');">Hapus</a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="11" class="text-center text-muted py-4">
                                            <?= $search !== '' ? 'Tidak ada pesanan yang cocok dengan pencarian "' . htmlspecialchars($search) . '".' : 'Belum ada data pesanan.'; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL LIHAT BUKTI PEMBAYARAN (READ-ONLY KARYAWAN) -->
    <div class="modal fade" id="modalBuktiBayar" tabindex="-1" aria-labelledby="modalBuktiBayarLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="modalBuktiBayarLabel">
                        <i class="fas fa-file-invoice me-2"></i>Bukti Pembayaran <span id="buktiModalTrx"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body text-center">
                    <p class="text-muted small mb-3">
                        Pelanggan: <strong id="buktiModalPelanggan" class="text-dark"></strong> &bull; <span class="badge bg-light text-secondary border">Mode Lihat Saja</span>
                    </p>
                    <div id="buktiPreviewGambarWrap">
                        <img id="buktiPreviewImg" src="" alt="Bukti Pembayaran" class="bukti-preview-img">
                    </div>
                    <div id="buktiPreviewPdfWrap" class="d-none">
                        <iframe id="buktiPreviewPdf" src="" style="width: 100%; height: 420px; border: 1px solid #e2e8f0; border-radius: 10px;"></iframe>
                    </div>
                </div>
                <div class="modal-footer justify-content-between flex-wrap gap-2">
                    <a id="buktiBukaTabBaru" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm fw-semibold">
                        <i class="fas fa-up-right-from-square me-1"></i>Buka Ukuran Penuh
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm fw-semibold" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const modalBuktiEl = document.getElementById('modalBuktiBayar');
        if (modalBuktiEl) {
            modalBuktiEl.addEventListener('show.bs.modal', function (event) {
                const btn = event.relatedTarget;
                if (!btn) return;

                const trx = btn.getAttribute('data-trx') || '';
                const pelanggan = btn.getAttribute('data-pelanggan') || '';
                const url = btn.getAttribute('data-url') || '';
                const isPdf = btn.getAttribute('data-pdf') === '1';

                document.getElementById('buktiModalTrx').textContent = trx;
                document.getElementById('buktiModalPelanggan').textContent = pelanggan;
                document.getElementById('buktiBukaTabBaru').href = url;

                const imgWrap = document.getElementById('buktiPreviewGambarWrap');
                const pdfWrap = document.getElementById('buktiPreviewPdfWrap');
                const imgEl = document.getElementById('buktiPreviewImg');
                const pdfEl = document.getElementById('buktiPreviewPdf');

                if (isPdf) {
                    imgWrap.classList.add('d-none');
                    pdfWrap.classList.remove('d-none');
                    imgEl.src = '';
                    pdfEl.src = url;
                } else {
                    pdfWrap.classList.add('d-none');
                    imgWrap.classList.remove('d-none');
                    pdfEl.src = '';
                    imgEl.src = url;
                }
            });
        }
    </script>
</body>
</html>