<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Helper deteksi satuan sesuai nama layanan (sepatu -> Pasang, bed cover/karpet -> Set, dll.)
function deteksiSatuanAdminPelanggan(string $teksLayanan): string {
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
    if (strpos($low, 'bed cover') !== false || strpos($low, 'karpet') !== false || strpos($low, 'jas') !== false || strpos($low, 'set') !== false) {
        return 'Set';
    }
    if (strpos($low, 'kiloan') !== false || preg_match('/\bkg\b/i', $low)) {
        return 'Kg';
    }
    return 'Pcs';
}

// Helper hitung total jumlah dari teks layanan (menjumlahkan seluruh item, misal 1 + 1 = 2)
function hitungJumlahDariLayananPelanggan(string $teksLayanan) {
    $teks = trim($teksLayanan);
    if ($teks === '' || $teks === '-') {
        return null;
    }

    $bagian_item = preg_split('/\s*,\s*/', $teks);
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

    if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:pcs|item|buah|lembar|helai|pasang|set|kg)/i', $teks, $matches)) {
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

// Helper kumpulkan semua satuan unik dari teks layanan (misal: "Pasang, Set")
function deteksiSemuaSatuanPelanggan(string $teksLayanan): string {
    $teks = trim($teksLayanan);
    if ($teks === '' || $teks === '-') {
        return 'Pcs';
    }

    $satuan_list = [];
    $bagian_item = preg_split('/\s*,\s*/', $teks);

    foreach ($bagian_item as $bag) {
        $bag = trim($bag);
        if ($bag === '') {
            continue;
        }
        if (preg_match_all('/\(\s*\d+(?:[.,]\d+)?\s*([a-zA-Z]+)?\s*\)/i', $bag, $mSatList, PREG_SET_ORDER)) {
            foreach ($mSatList as $ms) {
                $sat_item = (isset($ms[1]) && trim($ms[1]) !== '')
                    ? ucfirst(strtolower(trim($ms[1])))
                    : deteksiSatuanAdminPelanggan($bag);
                if ($sat_item !== '' && !in_array($sat_item, $satuan_list, true)) {
                    $satuan_list[] = $sat_item;
                }
            }
        } else {
            $sat_bag = deteksiSatuanAdminPelanggan($bag);
            if ($sat_bag !== '' && !in_array($sat_bag, $satuan_list, true)) {
                $satuan_list[] = $sat_bag;
            }
        }
    }

    return !empty($satuan_list) ? implode(', ', $satuan_list) : deteksiSatuanAdminPelanggan($teks);
}

// Helper deteksi kolom tabel (PDO) agar aman terhadap variasi nama kolom
function getPdoTableColumns($pdo, $tableName) {
    try {
        return $pdo->query("SHOW COLUMNS FROM `{$tableName}`")->fetchAll(PDO::FETCH_COLUMN);
    } catch (\PDOException $e) {
        return [];
    }
}

// Helper parsing angka harga (menangani format angka atau string berformat Rupiah)
function parseHargaAngka($val) {
    if ($val === null || $val === '') {
        return null;
    }
    if (is_int($val) || is_float($val)) {
        return (float)$val;
    }
    $str = trim((string)$val);
    if ($str === '' || $str === '-') {
        return null;
    }
    $clean = preg_replace('/[^\d.,-]/', '', $str);
    if ($clean === '' || $clean === '-') {
        return null;
    }
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
    } elseif (strpos($clean, ',') !== false && strpos($clean, '.') === false) {
        $clean = str_replace(',', '.', $clean);
    } else {
        $clean = str_replace(',', '', $clean);
    }
    return is_numeric($clean) ? (float)$clean : null;
}

// Helper untuk membuat semua kemungkinan kunci pencocokan dari sebuah baris data
function buildMatchKeys($row) {
    $keys = [];
    foreach (['id_pelanggan', 'pelanggan_id'] as $kp) {
        if (!empty($row[$kp]) && (string)$row[$kp] !== '0') {
            $keys[] = 'pid:' . trim((string)$row[$kp]);
        }
    }
    foreach (['id_user', 'user_id'] as $ku) {
        if (!empty($row[$ku]) && (string)$row[$ku] !== '0') {
            $keys[] = 'uid:' . trim((string)$row[$ku]);
        }
    }
    if (!empty($row['email']) && $row['email'] !== '-') {
        $keys[] = 'email:' . mb_strtolower(trim((string)$row['email']), 'UTF-8');
    }
    foreach (['telepon', 'no_telp', 'no_hp', 'whatsapp'] as $kt) {
        if (!empty($row[$kt]) && $row[$kt] !== '-') {
            $telpClean = preg_replace('/\D+/', '', (string)$row[$kt]);
            if ($telpClean !== '') {
                $keys[] = 'telp:' . $telpClean;
            }
        }
    }
    foreach (['nama_pelanggan', 'nama', 'nama_lengkap', 'username'] as $kn) {
        if (!empty($row[$kn]) && $row[$kn] !== '-') {
            $namaClean = mb_strtolower(trim((string)$row[$kn]), 'UTF-8');
            $keys[] = 'nama:' . $namaClean;
        }
    }
    return array_unique($keys);
}

// Helper ekstrak harga terbaik dari sebuah baris data berdasarkan nama kolom
function ekstrakHargaDariRow($row, $cols = []) {
    $prioritasCols = [
        'total_harga', 'grand_total', 'total_bayar', 'total',
        'subtotal_harga', 'subtotal', 'harga_total', 'total_biaya',
        'harga', 'tarif', 'biaya', 'bayar', 'nominal', 'jumlah_bayar', 'jumlah_harga'
    ];

    $availableCols = !empty($cols) ? $cols : array_keys($row);

    foreach ($prioritasCols as $pCol) {
        if (in_array($pCol, $availableCols) && isset($row[$pCol])) {
            $num = parseHargaAngka($row[$pCol]);
            if ($num !== null && $num > 0) {
                return $num;
            }
        }
    }

    foreach ($availableCols as $cName) {
        $lowCol = strtolower((string)$cName);
        if (
            strpos($lowCol, 'harga') !== false ||
            strpos($lowCol, 'total') !== false ||
            strpos($lowCol, 'bayar') !== false ||
            strpos($lowCol, 'tarif') !== false ||
            strpos($lowCol, 'subtotal') !== false ||
            strpos($lowCol, 'nominal') !== false
        ) {
            if (isset($row[$cName])) {
                $num = parseHargaAngka($row[$cName]);
                if ($num !== null && $num > 0) {
                    return $num;
                }
            }
        }
    }

    return null;
}

// Helper cari id_user terkait berdasarkan email / nama pelanggan dari tabel users
function cariUserIdsTerkait($pdo, $email = '', $nama = '') {
    $userIds = [];
    $colsUsers = getPdoTableColumns($pdo, 'users');
    if (empty($colsUsers)) {
        return $userIds;
    }

    $colPkU = in_array('id', $colsUsers) ? 'id' : (in_array('id_user', $colsUsers) ? 'id_user' : '');
    if ($colPkU === '') {
        return $userIds;
    }

    $conds = [];
    $params = [];

    if ($email !== '' && $email !== '-' && in_array('email', $colsUsers)) {
        $conds[] = "LOWER(TRIM(email)) = LOWER(TRIM(:email))";
        $params['email'] = $email;
    }
    if ($nama !== '' && $nama !== '-') {
        foreach (['nama', 'nama_lengkap', 'username'] as $cnU) {
            if (in_array($cnU, $colsUsers)) {
                $ph = 'nama_' . $cnU;
                $conds[] = "LOWER(TRIM(`{$cnU}`)) = LOWER(TRIM(:{$ph}))";
                $params[$ph] = $nama;
            }
        }
    }

    if (!empty($conds)) {
        try {
            $sql = "SELECT DISTINCT `{$colPkU}` AS uid FROM `users` WHERE " . implode(' OR ', $conds);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $rU) {
                if (!empty($rU['uid']) && (string)$rU['uid'] !== '0') {
                    $userIds[] = (int)$rU['uid'];
                }
            }
        } catch (\PDOException $eU) {
            // Abaikan
        }
    }

    return array_values(array_unique($userIds));
}

// Helper sinkronkan pesanan masuk ke tabel pelanggan agar otomatis tampil di daftar pelanggan
function syncPesananMasukKePelangganAdmin($pdo, array $trxRow, array $usersMap = []): void {
    $colsPel = getPdoTableColumns($pdo, 'pelanggan');
    if (empty($colsPel)) {
        return;
    }

    $uidTrx = (int)($trxRow['id_user'] ?? $trxRow['user_id'] ?? 0);
    $uInfo = ($uidTrx > 0 && isset($usersMap[$uidTrx])) ? $usersMap[$uidTrx] : [];

    $namaPel = trim((string)($trxRow['nama_pelanggan'] ?? $trxRow['nama'] ?? ($uInfo['nama'] ?? '')));
    $emailPel = trim((string)($trxRow['email'] ?? ($uInfo['email'] ?? '')));
    $telpPel = trim((string)($trxRow['telepon'] ?? $trxRow['no_telp'] ?? ($uInfo['telepon'] ?? '')));
    $alamatPel = trim((string)($trxRow['alamat'] ?? ($uInfo['alamat'] ?? '')));
    $jenisPel = trim((string)($trxRow['jenis_pesanan'] ?? $trxRow['jenis_layanan'] ?? $trxRow['layanan'] ?? ''));
    $beratPel = isset($trxRow['berat']) && $trxRow['berat'] !== '' ? (float)$trxRow['berat'] : (isset($trxRow['berat_kg']) && $trxRow['berat_kg'] !== '' ? (float)$trxRow['berat_kg'] : null);
    $jumlahPel = isset($trxRow['jumlah']) && $trxRow['jumlah'] !== '' ? (float)$trxRow['jumlah'] : (isset($trxRow['qty']) && $trxRow['qty'] !== '' ? (float)$trxRow['qty'] : null);
    if ($jumlahPel === null && $jenisPel !== '') {
        $jumlahPel = hitungJumlahDariLayananPelanggan($jenisPel);
    }
    $totalPel = ekstrakHargaDariRow($trxRow);

    if ($namaPel === '' && $emailPel === '') {
        return;
    }
    if ($namaPel === '') {
        $namaPel = $emailPel;
    }

    try {
        $existing = null;
        if ($emailPel !== '' && $emailPel !== '-' && in_array('email', $colsPel)) {
            $stE = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(email)) = LOWER(TRIM(:em)) LIMIT 1");
            $stE->execute(['em' => $emailPel]);
            $existing = $stE->fetch(\PDO::FETCH_ASSOC);
        }
        if (!$existing && $namaPel !== '' && $namaPel !== '-') {
            foreach (['nama_pelanggan', 'nama'] as $cn) {
                if (in_array($cn, $colsPel)) {
                    $stN = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(TRIM(`{$cn}`)) = LOWER(TRIM(:nm)) LIMIT 1");
                    $stN->execute(['nm' => $namaPel]);
                    $existing = $stN->fetch(\PDO::FETCH_ASSOC);
                    if ($existing) break;
                }
            }
        }

        $colPkPel = in_array('id_pelanggan', $colsPel) ? 'id_pelanggan' : (in_array('id', $colsPel) ? 'id' : '');

        if ($existing && $colPkPel !== '') {
            $sets = [];
            $params = ['id' => $existing[$colPkPel]];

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
            if ($totalPel !== null && $totalPel > 0) {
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
            if ($totalPel !== null && $totalPel > 0) {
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
    } catch (\PDOException $eSyncIn) {
        // Abaikan
    }
}

// Helper sinkronisasi UPDATE/DELETE ke tabel terkait (untuk role karyawan / transaksi / users)
function syncPerubahanPelanggan($pdo, $mode, $dataPelanggan, $idPelanggan = 0) {
    $namaBaru   = trim((string)($dataPelanggan['nama'] ?? ''));
    $namaLama   = trim((string)($dataPelanggan['nama_lama'] ?? ''));
    $emailBaru  = trim((string)($dataPelanggan['email'] ?? ''));
    $emailLama  = trim((string)($dataPelanggan['email_lama'] ?? ''));
    $telpBaru   = trim((string)($dataPelanggan['telepon'] ?? ''));
    $jenisBaru  = trim((string)($dataPelanggan['jenis_pesanan'] ?? ''));
    $beratBaru  = $dataPelanggan['berat'] ?? null;
    $jumlahBaru = $dataPelanggan['jumlah'] ?? null;
    $totalBaru  = $dataPelanggan['total_harga'] ?? null;
    $alamatBaru = trim((string)($dataPelanggan['alamat'] ?? ''));

    $userIdsLama = cariUserIdsTerkait($pdo, $emailLama !== '' ? $emailLama : $emailBaru, $namaLama !== '' ? $namaLama : $namaBaru);

    foreach (['transaksi', 'pesanan', 'order_laundry', 'orders'] as $tblOrder) {
        $colsOrder = getPdoTableColumns($pdo, $tblOrder);
        if (empty($colsOrder)) {
            continue;
        }

        $colPkTrx = in_array('id_transaksi', $colsOrder) ? 'id_transaksi' : (in_array('id_pesanan', $colsOrder) ? 'id_pesanan' : (in_array('id', $colsOrder) ? 'id' : ''));

        try {
            if ($mode === 'delete') {
                $conds = [];
                $params = [];
                if ($idPelanggan > 0) {
                    foreach (['id_pelanggan', 'pelanggan_id'] as $cid) {
                        if (in_array($cid, $colsOrder)) {
                            $conds[] = "`{$cid}` = :id_p";
                            $params['id_p'] = $idPelanggan;
                        }
                    }
                }
                if (!empty($userIdsLama)) {
                    foreach (['id_user', 'user_id'] as $cuid) {
                        if (in_array($cuid, $colsOrder)) {
                            $placeholders = [];
                            foreach ($userIdsLama as $idxUid => $uidVal) {
                                $ph = ':uid_del_' . $idxUid;
                                $placeholders[] = $ph;
                                $params['uid_del_' . $idxUid] = $uidVal;
                            }
                            $conds[] = "`{$cuid}` IN (" . implode(', ', $placeholders) . ")";
                        }
                    }
                }
                if ($namaLama !== '') {
                    foreach (['nama_pelanggan', 'nama'] as $cn) {
                        if (in_array($cn, $colsOrder)) {
                            $conds[] = "LOWER(TRIM(`{$cn}`)) = LOWER(TRIM(:nama_l))";
                            $params['nama_l'] = $namaLama;
                        }
                    }
                }
                if (!empty($conds)) {
                    if ($colPkTrx !== '') {
                        $stmtFind = $pdo->prepare("SELECT `{$colPkTrx}` AS tid FROM `{$tblOrder}` WHERE " . implode(' OR ', $conds));
                        $stmtFind->execute($params);
                        $idsToDelete = [];
                        foreach ($stmtFind->fetchAll(\PDO::FETCH_ASSOC) as $rFound) {
                            if (!empty($rFound['tid'])) {
                                $idsToDelete[] = (int)$rFound['tid'];
                            }
                        }
                        if (!empty($idsToDelete)) {
                            foreach (['detail_transaksi', 'transaksi_detail', 'detail_pesanan', 'detail_order', 'laporan_transaksi'] as $tblChild) {
                                $colsChild = getPdoTableColumns($pdo, $tblChild);
                                if (!empty($colsChild)) {
                                    $colChildFk = in_array('id_transaksi', $colsChild) ? 'id_transaksi' : (in_array('transaksi_id', $colsChild) ? 'transaksi_id' : (in_array('pesanan_id', $colsChild) ? 'pesanan_id' : ''));
                                    if ($colChildFk !== '') {
                                        $inPh = implode(',', array_fill(0, count($idsToDelete), '?'));
                                        $pdo->prepare("DELETE FROM `{$tblChild}` WHERE `{$colChildFk}` IN ({$inPh})")->execute($idsToDelete);
                                    }
                                }
                            }
                        }
                    }

                    $sqlDelOrder = "DELETE FROM `{$tblOrder}` WHERE " . implode(' OR ', $conds);
                    $pdo->prepare($sqlDelOrder)->execute($params);
                }
            } elseif ($mode === 'update') {
                $sets = [];
                $params = [];

                if ($namaBaru !== '') {
                    foreach (['nama_pelanggan', 'nama'] as $cn) {
                        if (in_array($cn, $colsOrder)) {
                            $sets[] = "`{$cn}` = :nama_baru";
                            $params['nama_baru'] = $namaBaru;
                            break;
                        }
                    }
                }
                if ($jenisBaru !== '') {
                    foreach (['jenis_pesanan', 'jenis_layanan', 'layanan', 'nama_layanan', 'paket'] as $cj) {
                        if (in_array($cj, $colsOrder)) {
                            $sets[] = "`{$cj}` = :jenis_baru";
                            $params['jenis_baru'] = $jenisBaru;
                            break;
                        }
                    }
                }
                if ($beratBaru !== null) {
                    foreach (['berat', 'berat_kg', 'total_berat', 'jumlah_berat'] as $cb) {
                        if (in_array($cb, $colsOrder)) {
                            $sets[] = "`{$cb}` = :berat_baru";
                            $params['berat_baru'] = $beratBaru;
                            break;
                        }
                    }
                }
                if ($jumlahBaru !== null) {
                    foreach (['jumlah', 'qty', 'total_item', 'jumlah_item'] as $cjm) {
                        if (in_array($cjm, $colsOrder)) {
                            $sets[] = "`{$cjm}` = :jumlah_baru";
                            $params['jumlah_baru'] = $jumlahBaru;
                            break;
                        }
                    }
                }
                if ($totalBaru !== null) {
                    foreach (['total_harga', 'total', 'harga'] as $ct) {
                        if (in_array($ct, $colsOrder)) {
                            $sets[] = "`{$ct}` = :total_baru";
                            $params['total_baru'] = $totalBaru;
                            break;
                        }
                    }
                }
                if ($alamatBaru !== '') {
                    if (in_array('alamat', $colsOrder)) {
                        $sets[] = "`alamat` = :alamat_baru";
                        $params['alamat_baru'] = $alamatBaru;
                    }
                }

                if (!empty($sets)) {
                    $whereParts = [];
                    if ($idPelanggan > 0) {
                        foreach (['id_pelanggan', 'pelanggan_id'] as $cid) {
                            if (in_array($cid, $colsOrder)) {
                                $whereParts[] = "`{$cid}` = :w_id";
                                $params['w_id'] = $idPelanggan;
                            }
                        }
                    }
                    if (!empty($userIdsLama)) {
                        foreach (['id_user', 'user_id'] as $cuid) {
                            if (in_array($cuid, $colsOrder)) {
                                $placeholders = [];
                                foreach ($userIdsLama as $idxUid => $uidVal) {
                                    $ph = ':w_uid_' . $idxUid;
                                    $placeholders[] = $ph;
                                    $params['w_uid_' . $idxUid] = $uidVal;
                                }
                                $whereParts[] = "`{$cuid}` IN (" . implode(', ', $placeholders) . ")";
                            }
                        }
                    }
                    if ($namaLama !== '' || $namaBaru !== '') {
                        $patNama = $namaLama !== '' ? $namaLama : $namaBaru;
                        foreach (['nama_pelanggan', 'nama'] as $cn) {
                            if (in_array($cn, $colsOrder)) {
                                $whereParts[] = "LOWER(TRIM(`{$cn}`)) = LOWER(TRIM(:w_nama))";
                                $params['w_nama'] = $patNama;
                            }
                        }
                    }
                    if (!empty($whereParts)) {
                        $sqlUpdOrder = "UPDATE `{$tblOrder}` SET " . implode(', ', $sets) . " WHERE " . implode(' OR ', $whereParts);
                        $pdo->prepare($sqlUpdOrder)->execute($params);
                    }
                }
            }
        } catch (\PDOException $eSyncOrder) {
            // Abaikan jika struktur kolom berbeda
        }
    }

    if ($mode === 'update') {
        $colsUsers = getPdoTableColumns($pdo, 'users');
        if (!empty($colsUsers) && in_array('role', $colsUsers)) {
            try {
                $uSets = [];
                $uParams = [];
                if ($namaBaru !== '') {
                    if (in_array('nama', $colsUsers)) {
                        $uSets[] = "`nama` = :u_nama";
                        $uParams['u_nama'] = $namaBaru;
                    } elseif (in_array('nama_lengkap', $colsUsers)) {
                        $uSets[] = "`nama_lengkap` = :u_nama";
                        $uParams['u_nama'] = $namaBaru;
                    }
                }
                if ($emailBaru !== '' && $emailBaru !== '-' && in_array('email', $colsUsers)) {
                    $uSets[] = "`email` = :u_email";
                    $uParams['u_email'] = $emailBaru;
                }
                if ($telpBaru !== '' && $telpBaru !== '-') {
                    foreach (['telepon', 'no_telp', 'no_hp'] as $ctp) {
                        if (in_array($ctp, $colsUsers)) {
                            $uSets[] = "`{$ctp}` = :u_telp";
                            $uParams['u_telp'] = $telpBaru;
                            break;
                        }
                    }
                }
                if ($alamatBaru !== '' && $alamatBaru !== '-' && in_array('alamat', $colsUsers)) {
                    $uSets[] = "`alamat` = :u_alamat";
                    $uParams['u_alamat'] = $alamatBaru;
                }

                $keyMatch = ($namaLama !== '') ? $namaLama : $namaBaru;
                $emailMatch = ($emailLama !== '') ? $emailLama : $emailBaru;
                if (!empty($uSets) && ($keyMatch !== '' || ($emailMatch !== '' && $emailMatch !== '-'))) {
                    $uWhere = [];
                    if ($keyMatch !== '') {
                        $colMatch = in_array('nama', $colsUsers) ? 'nama' : (in_array('nama_lengkap', $colsUsers) ? 'nama_lengkap' : '');
                        if ($colMatch !== '') {
                            $uParams['w_unama'] = $keyMatch;
                            $uWhere[] = "LOWER(TRIM(`{$colMatch}`)) = LOWER(TRIM(:w_unama))";
                        }
                    }
                    if ($emailMatch !== '' && $emailMatch !== '-' && in_array('email', $colsUsers)) {
                        $uParams['w_uemail'] = $emailMatch;
                        $uWhere[] = "LOWER(TRIM(`email`)) = LOWER(TRIM(:w_uemail))";
                    }
                    if (!empty($uWhere)) {
                        $sqlUpdUser = "UPDATE `users` SET " . implode(', ', $uSets) . " WHERE role = 'customer' AND (" . implode(' OR ', $uWhere) . ")";
                        $pdo->prepare($sqlUpdUser)->execute($uParams);
                    }
                }
            } catch (\PDOException $eSyncUser) {
                // Abaikan jika gagal sinkron users
            }
        }
    }
}

$pesan_crud = '';
$edit_pelanggan = null;
$cols_pelanggan = getPdoTableColumns($pdo, 'pelanggan');
$col_pk_pelanggan = in_array('id_pelanggan', $cols_pelanggan) ? 'id_pelanggan' : (in_array('id', $cols_pelanggan) ? 'id' : '');

// UPDATE: Perbarui Data Pelanggan + Sinkronisasi Otomatis ke Role Karyawan & Pesanan
if (isset($_POST['update_pelanggan']) && !empty($cols_pelanggan) && $col_pk_pelanggan !== '') {
    $id_upd    = intval($_POST['id_pelanggan'] ?? 0);
    $nama_in   = trim((string)($_POST['nama_pelanggan'] ?? ''));
    $email_in  = trim((string)($_POST['email'] ?? ''));
    $telp_in   = trim((string)($_POST['telepon'] ?? ''));
    $jenis_in  = trim((string)($_POST['jenis_pesanan'] ?? ''));
    $berat_in  = ($_POST['berat'] ?? '') !== '' ? floatval($_POST['berat']) : null;
    $jumlah_in = ($_POST['jumlah'] ?? '') !== '' ? floatval($_POST['jumlah']) : null;
    $total_in  = ($_POST['total_harga'] ?? '') !== '' ? parseHargaAngka($_POST['total_harga']) : null;
    $alamat_in = trim((string)($_POST['alamat'] ?? ''));

    $nama_lama = '';
    $email_lama = '';
    try {
        $stmtOld = $pdo->prepare("SELECT * FROM pelanggan WHERE {$col_pk_pelanggan} = :id LIMIT 1");
        $stmtOld->execute(['id' => $id_upd]);
        $rowOld = $stmtOld->fetch(\PDO::FETCH_ASSOC);
        if ($rowOld) {
            $nama_lama = trim((string)($rowOld['nama_pelanggan'] ?? $rowOld['nama'] ?? ''));
            $email_lama = trim((string)($rowOld['email'] ?? ''));
        }
    } catch (\PDOException $eOld) {
        // Abaikan
    }

    try {
        $sets = [];
        $params = ['id' => $id_upd];

        if ($nama_in !== '') {
            if (in_array('nama_pelanggan', $cols_pelanggan)) {
                $sets[] = "nama_pelanggan = :nama";
                $params['nama'] = $nama_in;
            } elseif (in_array('nama', $cols_pelanggan)) {
                $sets[] = "nama = :nama";
                $params['nama'] = $nama_in;
            }
        }

        if (in_array('email', $cols_pelanggan)) {
            $sets[] = "email = :email";
            $params['email'] = $email_in !== '' ? $email_in : '-';
        }

        if (in_array('telepon', $cols_pelanggan)) {
            $sets[] = "telepon = :telp";
            $params['telp'] = $telp_in !== '' ? $telp_in : '-';
        } elseif (in_array('no_telp', $cols_pelanggan)) {
            $sets[] = "no_telp = :telp";
            $params['telp'] = $telp_in !== '' ? $telp_in : '-';
        }

        if ($jenis_in !== '') {
            foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cj) {
                if (in_array($cj, $cols_pelanggan)) {
                    $sets[] = "{$cj} = :jenis";
                    $params['jenis'] = $jenis_in;
                    break;
                }
            }
        }

        if ($berat_in !== null) {
            foreach (['berat', 'berat_kg'] as $cb) {
                if (in_array($cb, $cols_pelanggan)) {
                    $sets[] = "{$cb} = :berat";
                    $params['berat'] = $berat_in;
                    break;
                }
            }
        }

        if ($jumlah_in !== null) {
            foreach (['jumlah', 'qty'] as $cjm) {
                if (in_array($cjm, $cols_pelanggan)) {
                    $sets[] = "{$cjm} = :jumlah";
                    $params['jumlah'] = $jumlah_in;
                    break;
                }
            }
        }

        if ($total_in !== null) {
            foreach (['total_harga', 'total', 'harga'] as $ct) {
                if (in_array($ct, $cols_pelanggan)) {
                    $sets[] = "{$ct} = :total";
                    $params['total'] = $total_in;
                    break;
                }
            }
        }

        if (in_array('alamat', $cols_pelanggan)) {
            $sets[] = "alamat = :alamat";
            $params['alamat'] = $alamat_in !== '' ? $alamat_in : '-';
        }

        if (!empty($sets) && $id_upd > 0) {
            $sqlUpd = "UPDATE pelanggan SET " . implode(', ', $sets) . " WHERE {$col_pk_pelanggan} = :id";
            $pdo->prepare($sqlUpd)->execute($params);

            syncPerubahanPelanggan($pdo, 'update', [
                'nama'          => $nama_in,
                'nama_lama'     => $nama_lama,
                'email'         => $email_in,
                'email_lama'    => $email_lama,
                'telepon'       => $telp_in,
                'jenis_pesanan' => $jenis_in,
                'berat'         => $berat_in,
                'jumlah'        => $jumlah_in,
                'total_harga'   => $total_in,
                'alamat'        => $alamat_in,
            ], $id_upd);

            $pesan_crud = "<div class='alert alert-success alert-dismissible fade show mb-4' role='alert'>
                             <i class='fas fa-check-circle me-1'></i> Data pelanggan berhasil diperbarui dan disinkronkan.
                             <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                           </div>";
        }
    } catch (\PDOException $e) {
        $pesan_crud = "<div class='alert alert-danger alert-dismissible fade show mb-4' role='alert'>
                         <i class='fas fa-exclamation-circle me-1'></i> Gagal memperbarui pelanggan: " . htmlspecialchars($e->getMessage()) . "
                         <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                       </div>";
    }
}

// DELETE: Hapus Data Pelanggan + Sinkronisasi Otomatis ke Pesanan & Role Karyawan
if (isset($_GET['hapus']) && !empty($cols_pelanggan) && $col_pk_pelanggan !== '') {
    $id_del = intval($_GET['hapus']);
    $nama_del = '';
    $email_del = '';
    try {
        $stmtGetDel = $pdo->prepare("SELECT * FROM pelanggan WHERE {$col_pk_pelanggan} = :id LIMIT 1");
        $stmtGetDel->execute(['id' => $id_del]);
        $rowDel = $stmtGetDel->fetch(\PDO::FETCH_ASSOC);
        if ($rowDel) {
            $nama_del = trim((string)($rowDel['nama_pelanggan'] ?? $rowDel['nama'] ?? ''));
            $email_del = trim((string)($rowDel['email'] ?? ''));
        }

        $stmtDel = $pdo->prepare("DELETE FROM pelanggan WHERE {$col_pk_pelanggan} = :id");
        $stmtDel->execute(['id' => $id_del]);

        syncPerubahanPelanggan($pdo, 'delete', [
            'nama_lama'  => $nama_del,
            'email_lama' => $email_del,
        ], $id_del);

        $pesan_crud = "<div class='alert alert-success alert-dismissible fade show mb-4' role='alert'>
                         <i class='fas fa-check-circle me-1'></i> Data pelanggan berhasil dihapus dan disinkronkan.
                         <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                       </div>";
    } catch (\PDOException $e) {
        $pesan_crud = "<div class='alert alert-danger alert-dismissible fade show mb-4' role='alert'>
                         <i class='fas fa-exclamation-circle me-1'></i> Gagal menghapus pelanggan: " . htmlspecialchars($e->getMessage()) . "
                         <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                       </div>";
    }
}

// Ambil data pelanggan untuk mode Edit (?edit=ID)
if (isset($_GET['edit']) && !empty($cols_pelanggan) && $col_pk_pelanggan !== '') {
    $id_edit = intval($_GET['edit']);
    try {
        $stmtEdit = $pdo->prepare("SELECT * FROM pelanggan WHERE {$col_pk_pelanggan} = :id LIMIT 1");
        $stmtEdit->execute(['id' => $id_edit]);
        $edit_pelanggan = $stmtEdit->fetch(\PDO::FETCH_ASSOC);
    } catch (\PDOException $e) {
        $edit_pelanggan = null;
    }
}

// Bangun jembatan relasi antara tabel `users` (email / nama) <-> `id_user` di `transaksi`
$uid_by_email = [];
$uid_by_nama  = [];
$users_by_id  = [];
$cols_users_bridge = getPdoTableColumns($pdo, 'users');
if (!empty($cols_users_bridge)) {
    try {
        $rowsUsersBridge = $pdo->query("SELECT * FROM `users`")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rowsUsersBridge as $rub) {
            $uIdVal = $rub['id_user'] ?? $rub['user_id'] ?? $rub['id'] ?? '';
            if ($uIdVal === '' || (string)$uIdVal === '0') {
                continue;
            }
            $uIdInt = (int)$uIdVal;
            $uIdStr = trim((string)$uIdVal);
            $users_by_id[$uIdInt] = $rub;
            if (!empty($rub['email'])) {
                $uid_by_email[mb_strtolower(trim((string)$rub['email']), 'UTF-8')] = $uIdStr;
            }
            foreach (['nama', 'nama_lengkap', 'username'] as $cnU) {
                if (!empty($rub[$cnU])) {
                    $uid_by_nama[mb_strtolower(trim((string)$rub[$cnU]), 'UTF-8')] = $uIdStr;
                }
            }
        }
    } catch (\PDOException $eUb) {
        // Abaikan
    }
}

// Sinkronkan semua pesanan yang sudah masuk ke tabel `pelanggan` sebelum membaca daftar pelanggan
foreach (['transaksi', 'pesanan', 'order_laundry', 'orders'] as $tblSyncIn) {
    $colsSyncIn = getPdoTableColumns($pdo, $tblSyncIn);
    if (!empty($colsSyncIn)) {
        try {
            $rowsSyncIn = $pdo->query("SELECT * FROM `{$tblSyncIn}`")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rowsSyncIn as $rSi) {
                syncPesananMasukKePelangganAdmin($pdo, $rSi, $users_by_id);
            }
        } catch (\PDOException $eSi) {
            // Abaikan
        }
    }
}

// Mengambil data pelanggan agar tersinkronisasi dengan tabel pelanggan
try {
    $orderColPel = in_array('id_pelanggan', $cols_pelanggan) ? 'id_pelanggan' : (in_array('id', $cols_pelanggan) ? 'id' : '1');
    $stmt = $pdo->query("SELECT * FROM pelanggan ORDER BY {$orderColPel} DESC");
    $list_pelanggan = $stmt->fetchAll(\PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    try {
        $stmt = $pdo->query("SELECT * FROM users WHERE role = 'customer' ORDER BY id DESC");
        $list_pelanggan = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\PDOException $ex) {
        $list_pelanggan = [];
    }
}

// Ambil pemetaan jenis layanan, berat, jumlah, dan harga dari tabel transaksi / pesanan
$jenis_by_key       = [];
$berat_by_key       = [];
$jumlah_by_key      = [];
$total_by_key       = [];
$harga_by_trx_id    = [];
$trx_list_by_jenis  = [];
$all_trx_records    = [];

$detail_by_trx_id = [];
foreach (['detail_transaksi', 'transaksi_detail', 'detail_pesanan', 'detail_order'] as $tblDet) {
    $cols_det = getPdoTableColumns($pdo, $tblDet);
    if (!empty($cols_det)) {
        try {
            $rowsDet = $pdo->query("SELECT * FROM `{$tblDet}`")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rowsDet as $rd) {
                $tid = $rd['id_transaksi'] ?? $rd['transaksi_id'] ?? $rd['id_pesanan'] ?? $rd['pesanan_id'] ?? $rd['id_order'] ?? $rd['order_id'] ?? '';
                if ($tid !== '') {
                    $detail_by_trx_id[(string)$tid][] = ['row' => $rd, 'cols' => $cols_det];
                }
            }
        } catch (\PDOException $eDet) {
            // Abaikan
        }
    }
}

foreach (['pembayaran', 'payment', 'payments'] as $tblPay) {
    $cols_pay = getPdoTableColumns($pdo, $tblPay);
    if (!empty($cols_pay)) {
        try {
            $rowsPay = $pdo->query("SELECT * FROM `{$tblPay}`")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rowsPay as $rp) {
                $hPay = ekstrakHargaDariRow($rp, $cols_pay);
                if ($hPay !== null && $hPay > 0) {
                    foreach (buildMatchKeys($rp) as $kPay) {
                        $total_by_key[$kPay] = $hPay;
                    }
                    $tidPay = $rp['id_transaksi'] ?? $rp['transaksi_id'] ?? $rp['id_pesanan'] ?? $rp['pesanan_id'] ?? '';
                    if ($tidPay !== '') {
                        $harga_by_trx_id[(string)$tidPay] = $hPay;
                    }
                }
            }
        } catch (\PDOException $ePay) {
            // Abaikan
        }
    }
}

foreach (['transaksi', 'pesanan', 'order_laundry', 'orders'] as $tblTrx) {
    $cols_transaksi = getPdoTableColumns($pdo, $tblTrx);
    if (empty($cols_transaksi)) {
        continue;
    }

    $col_pk_trx = in_array('id_transaksi', $cols_transaksi) ? 'id_transaksi' : (in_array('id_pesanan', $cols_transaksi) ? 'id_pesanan' : (in_array('id', $cols_transaksi) ? 'id' : ''));

    $col_jenis_trx = '';
    foreach (['jenis_pesanan', 'jenis_layanan', 'layanan', 'nama_layanan', 'paket', 'keterangan'] as $cand_j) {
        if (in_array($cand_j, $cols_transaksi)) {
            $col_jenis_trx = $cand_j;
            break;
        }
    }

    $col_berat_trx = '';
    foreach (['berat', 'berat_kg', 'total_berat', 'jumlah_berat'] as $cand_b) {
        if (in_array($cand_b, $cols_transaksi)) {
            $col_berat_trx = $cand_b;
            break;
        }
    }

    $col_jumlah_trx = '';
    foreach (['jumlah', 'qty', 'total_item', 'jumlah_item'] as $cand_jm) {
        if (in_array($cand_jm, $cols_transaksi)) {
            $col_jumlah_trx = $cand_jm;
            break;
        }
    }

    try {
        $orderTrxSql = ($col_pk_trx !== '') ? " ORDER BY `{$col_pk_trx}` ASC" : "";
        $stmtTrxJenis = $pdo->query("SELECT * FROM `{$tblTrx}`{$orderTrxSql}");
        $rowsTrxJenis = $stmtTrxJenis->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rowsTrxJenis as $rtj) {
            $keys = buildMatchKeys($rtj);
            $trxIdStr = ($col_pk_trx !== '' && isset($rtj[$col_pk_trx])) ? (string)$rtj[$col_pk_trx] : '';

            $jn = ($col_jenis_trx !== '') ? trim((string)($rtj[$col_jenis_trx] ?? '')) : '';
            $br = ($col_berat_trx !== '' && isset($rtj[$col_berat_trx]) && $rtj[$col_berat_trx] !== '' && (float)$rtj[$col_berat_trx] > 0) ? (float)$rtj[$col_berat_trx] : null;
            $jm = ($col_jumlah_trx !== '' && isset($rtj[$col_jumlah_trx]) && $rtj[$col_jumlah_trx] !== '' && (float)$rtj[$col_jumlah_trx] > 0) ? (float)$rtj[$col_jumlah_trx] : null;
            $th = ekstrakHargaDariRow($rtj, $cols_transaksi);

            if ($th === null && $trxIdStr !== '' && isset($harga_by_trx_id[$trxIdStr])) {
                $th = $harga_by_trx_id[$trxIdStr];
            }

            if ($trxIdStr !== '' && isset($detail_by_trx_id[$trxIdStr])) {
                $detNames = [];
                $detBerat = 0.0;
                $detQty   = 0.0;
                $detTotal = 0.0;
                foreach ($detail_by_trx_id[$trxIdStr] as $detPack) {
                    $dItem = $detPack['row'];
                    $dCols = $detPack['cols'];
                    $dNama = trim((string)($dItem['nama_layanan'] ?? $dItem['jenis_layanan'] ?? $dItem['layanan'] ?? ''));
                    $dQtyItem = (float)($dItem['jumlah'] ?? $dItem['qty'] ?? $dItem['berat'] ?? 0);
                    if ($dNama !== '') {
                        $detNames[] = $dQtyItem > 0 ? "{$dNama} ({$dQtyItem})" : $dNama;
                    }
                    if (!empty($dItem['berat'])) $detBerat += (float)$dItem['berat'];
                    if (!empty($dItem['jumlah'])) $detQty += (float)$dItem['jumlah'];

                    $hDet = ekstrakHargaDariRow($dItem, $dCols);
                    if ($hDet !== null && $hDet > 0) {
                        $detTotal += $hDet;
                    }
                }
                if ($jn === '' && !empty($detNames)) $jn = implode(', ', $detNames);
                if ($br === null && $detBerat > 0) $br = $detBerat;
                if ($jm === null && $detQty > 0) $jm = $detQty;
                if ($th === null && $detTotal > 0) $th = $detTotal;
            }

            if ($jn !== '') {
                $sumKurungTrx = hitungJumlahDariLayananPelanggan($jn);
                if ($sumKurungTrx !== null && $sumKurungTrx > 0) {
                    $jm = $sumKurungTrx;
                }
            }

            if ($th === null) {
                $satuan = null;
                foreach (['harga_satuan', 'tarif_per_kg', 'harga_per_kg', 'harga_kg'] as $csat) {
                    if (in_array($csat, $cols_transaksi) && isset($rtj[$csat])) {
                        $nSat = parseHargaAngka($rtj[$csat]);
                        if ($nSat !== null && $nSat > 0) {
                            $satuan = $nSat;
                            break;
                        }
                    }
                }
                $pengali = $br ?? $jm;
                if ($satuan !== null && $pengali !== null && $pengali > 0) {
                    $th = $satuan * $pengali;
                }
            }

            $all_trx_records[] = [
                'jenis'  => $jn,
                'berat'  => $br,
                'jumlah' => $jm,
                'harga'  => $th,
            ];

            if ($jn !== '' && $th !== null && $th > 0) {
                $trx_list_by_jenis[mb_strtolower($jn, 'UTF-8')] = $th;
            }

            foreach ($keys as $k) {
                if ($jn !== '' && $jn !== '-') {
                    $jenis_by_key[$k] = $jn;
                }
                if ($br !== null && $br > 0) {
                    $berat_by_key[$k] = $br;
                }
                if ($jm !== null && $jm > 0) {
                    $jumlah_by_key[$k] = $jm;
                }
                if ($th !== null && $th > 0) {
                    $total_by_key[$k] = $th;
                }
            }
        }
    } catch (\PDOException $eTrx) {
        // Abaikan
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pelanggan - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-body: #f1f5f9;
            --bg-card: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --primary: #0ea5e9;
            --primary-dark: #0284c7;
            --accent-indigo: #4f46e5;
            --accent-teal: #0d9488;
            --table-head-bg: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 100%);
            --table-head-text: #0369a1;
            --table-stripe: #f8fafc;
            --table-hover: #f0f9ff;
            --radius: 14px;
            --shadow-md: 0 10px 25px -5px rgba(15, 23, 42, 0.07), 0 4px 10px -6px rgba(15, 23, 42, 0.04);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-main);
            min-height: 100vh;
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
            padding: 28px 32px;
            max-width: 1440px;
            width: 100%;
            margin: 0 auto;
        }

        /* Header Navbar Mobile & Tablet (Selaras dengan index.php) */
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
            min-height: 100% !important;
        }

        .page-banner {
            background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 55%, #38bdf8 100%);
            color: #ffffff;
            border-radius: var(--radius);
            padding: 24px 28px;
            margin-bottom: 24px;
            box-shadow: 0 12px 24px -8px rgba(2, 132, 199, 0.35);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
        }

        .page-banner h1 {
            font-size: clamp(1.3rem, 2.2vw, 1.75rem);
            font-weight: 700;
            margin: 0;
            letter-spacing: -0.02em;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-banner p {
            margin: 6px 0 0;
            font-size: 0.92rem;
            color: rgba(255, 255, 255, 0.9);
        }

        .stat-pill {
            background: rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(6px);
            border: 1px solid rgba(255, 255, 255, 0.35);
            color: #ffffff;
            padding: 10px 18px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 0.88rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
        }

        .card-custom {
            background: var(--bg-card);
            border-radius: var(--radius);
            border: 1px solid #e2e8f0;
            box-shadow: var(--shadow-md);
            padding: 24px 28px;
        }

        .toolbar-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding-bottom: 18px;
            margin-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
        }

        .toolbar-title {
            flex: 1 1 260px;
            min-width: 0;
        }

        .toolbar-title h5 {
            font-size: 1.08rem;
            font-weight: 700;
            color: var(--text-main);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .toolbar-title p {
            color: var(--text-muted);
            font-size: 0.88rem;
            margin: 4px 0 0;
        }

        .search-box {
            position: relative;
            flex: 1 1 280px;
            max-width: 380px;
        }

        .search-box .search-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #0284c7;
            font-size: 0.92rem;
            pointer-events: none;
        }

        .search-input {
            width: 100%;
            padding: 10px 38px 10px 40px;
            border: 1.5px solid #cbd5e1;
            border-radius: 10px;
            font-size: 0.9rem;
            color: var(--text-main);
            background-color: #f8fafc;
            transition: all 0.2s ease;
        }

        .search-input:focus {
            outline: none;
            background-color: #ffffff;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.16);
        }

        .clear-search-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: #e2e8f0;
            color: #475569;
            border: none;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            font-size: 0.75rem;
            display: none;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .clear-search-btn:hover {
            background: #cbd5e1;
            color: #0f172a;
        }

        .search-meta {
            font-size: 0.84rem;
            color: var(--text-muted);
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            border-radius: 10px;
            border: 1px solid #bae6fd;
            -webkit-overflow-scrolling: touch;
        }

        table.custom-table {
            width: 100%;
            min-width: 1180px;
            border-collapse: collapse;
            margin: 0;
            background: #ffffff;
        }

        table.custom-table th,
        table.custom-table td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.9rem;
            vertical-align: middle;
        }

        table.custom-table thead th {
            background: var(--table-head-bg);
            color: var(--table-head-text);
            font-weight: 700;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            white-space: nowrap;
            border-bottom: 2px solid #7dd3fc;
        }

        table.custom-table tbody tr {
            background-color: #ffffff;
            transition: background-color 0.16s ease, box-shadow 0.16s ease;
        }

        table.custom-table tbody tr:nth-child(even) {
            background-color: var(--table-stripe);
        }

        table.custom-table tbody tr:hover {
            background-color: var(--table-hover);
            box-shadow: inset 3px 0 0 var(--primary);
        }

        table.custom-table tbody tr:last-child td {
            border-bottom: none;
        }

        .num-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: #e0f2fe;
            color: #0369a1;
            font-weight: 700;
            font-size: 0.82rem;
        }

        .customer-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            white-space: nowrap;
        }

        .avatar-circle {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: linear-gradient(135deg, #6366f1, #0ea5e9);
            color: #ffffff;
            font-weight: 700;
            font-size: 0.88rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 3px 8px rgba(14, 165, 233, 0.25);
        }

        .customer-name {
            font-weight: 700;
            color: var(--text-main);
        }

        .email-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #eef2ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 500;
            white-space: nowrap;
        }

        .phone-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #ccfbf1;
            color: #0f766e;
            border: 1px solid #99f6e4;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 0.83rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .service-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #e0f2fe;
            color: #0369a1;
            border: 1px solid #7dd3fc;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            max-width: 280px;
            line-height: 1.35;
        }

        .weight-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #fef9c3;
            color: #854d0e;
            border: 1px solid #fde047;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .qty-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            color: #0f172a;
            border: 1px solid #cbd5e1;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .price-text {
            font-weight: 700;
            color: #0f172a;
            white-space: nowrap;
        }

        .address-text {
            color: #334155;
            font-size: 0.88rem;
            line-height: 1.45;
            max-width: 260px;
        }

        .action-btns {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .empty-row td {
            text-align: center !important;
            color: var(--text-muted);
            padding: 36px 20px !important;
            font-size: 0.94rem;
        }

        /* Tablet & Layar Menengah (769px - 1199px) */
        @media (max-width: 1199.98px) {
            .main-content {
                padding: 22px 20px;
            }
            .card-custom {
                padding: 20px;
            }
        }

        /* Mobile & Tablet Offcanvas (<= 991.98px, selaras dengan index.php) */
        @media (max-width: 991.98px) {
            .mobile-navbar {
                display: flex;
            }
            .desktop-sidebar {
                display: none !important;
            }
            .main-wrapper {
                margin-left: 0;
            }
            .main-content {
                width: 100%;
                max-width: 100%;
                padding: 16px 14px;
            }
            .page-banner {
                padding: 18px 20px;
                margin-bottom: 18px;
                border-radius: 12px;
            }
        }

        /* HP / Layar Kecil (<= 768px) */
        @media (max-width: 768px) {
            .main-content {
                padding: 14px 12px;
            }
            .page-banner {
                padding: 16px;
                border-radius: 12px;
            }
            .stat-pill {
                width: 100%;
                justify-content: center;
            }
            .card-custom {
                padding: 16px 14px;
                border-radius: 12px;
            }
            .toolbar-header {
                gap: 12px;
                padding-bottom: 14px;
                margin-bottom: 14px;
            }
            .search-box {
                max-width: 100%;
                width: 100%;
                flex: 1 1 100%;
            }
            .table-responsive {
                border: none;
                overflow-x: visible;
                border-radius: 0;
            }
            table.custom-table,
            table.custom-table thead,
            table.custom-table tbody,
            table.custom-table th,
            table.custom-table td,
            table.custom-table tr {
                display: block;
                width: 100%;
                min-width: 0;
            }
            table.custom-table thead {
                display: none;
            }
            table.custom-table tbody tr.data-row {
                background: #ffffff;
                border: 1px solid #bae6fd;
                border-left: 4px solid var(--primary);
                border-radius: 12px;
                padding: 10px 14px;
                margin-bottom: 12px;
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
            }
            table.custom-table tbody tr.data-row:nth-child(even) {
                background: #f0f9ff;
            }
            table.custom-table tbody tr.data-row:hover {
                background: #e0f2fe;
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
            }
            table.custom-table tbody tr.data-row td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                padding: 8px 0;
                border-bottom: 1px dashed #cbd5e1;
                text-align: right;
            }
            table.custom-table tbody tr.data-row td:last-child {
                border-bottom: none;
            }
            table.custom-table tbody tr.data-row td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.75rem;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #0369a1;
                text-align: left;
                flex-shrink: 0;
            }
            .customer-cell,
            .email-pill,
            .service-pill {
                justify-content: flex-end;
                white-space: normal;
                word-break: break-word;
            }
            .service-pill {
                max-width: 100%;
            }
            .address-text {
                max-width: 100%;
                text-align: right;
            }
            .empty-row td {
                border: 1px solid #bae6fd;
                border-radius: 12px;
                background: #f0f9ff;
            }
            .empty-row td::before {
                display: none;
            }
        }

        /* HP Sangat Kecil (<= 420px) */
        @media (max-width: 420px) {
            .mobile-navbar {
                padding: 10px 14px;
            }
            .page-banner p {
                font-size: 0.85rem;
            }
            table.custom-table tbody tr.data-row td {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }
            .customer-cell,
            .email-pill,
            .service-pill,
            .address-text {
                justify-content: flex-start;
                text-align: left;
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
        <span class="badge bg-info text-dark fw-semibold">ACS Laundry</span>
    </div>

    <!-- OFFCANVAS SIDEBAR (Drawer Menu yang muncul saat diklik di HP/Tablet) -->
    <div class="offcanvas offcanvas-start p-0 bg-dark text-white" tabindex="-1" id="sidebarOffcanvas" aria-labelledby="sidebarOffcanvasLabel" style="width: 260px;">
        <div class="offcanvas-body p-0">
            <?php include 'sidebar.php'; ?>
        </div>
    </div>

    <!-- MAIN APP CONTAINER -->
    <div class="app-container">
        <!-- SIDEBAR PERMANEN UNTUK DESKTOP (Layar > 991px) -->
        <div class="desktop-sidebar">
            <?php include 'sidebar.php'; ?>
        </div>

        <!-- AREA KONTEN UTAMA -->
        <div class="main-wrapper">
            <div class="main-content">
                <div class="page-banner">
                    <div>
                        <h1><i class="fas fa-users"></i> Manajemen Pelanggan</h1>
                        <p>Kelola dan pantau data pelanggan ACS Laundry yang terintegrasi di sistem</p>
                    </div>
                    <div class="stat-pill">
                        <i class="fas fa-user-check"></i>
                        <span>Total: <?= count($list_pelanggan); ?> Pelanggan</span>
                    </div>
                </div>

                <?= $pesan_crud; ?>

                <?php if ($edit_pelanggan): ?>
                <!-- FORM EDIT PELANGGAN -->
                <div class="card card-custom mb-4">
                    <h5 class="fw-bold mb-3">
                        <i class="fas fa-user-edit text-warning me-2"></i>Edit Data Pelanggan
                    </h5>

                    <?php
                    $edit_nama   = $edit_pelanggan['nama_pelanggan'] ?? $edit_pelanggan['nama'] ?? '';
                    $edit_email  = $edit_pelanggan['email'] ?? '';
                    $edit_telp   = $edit_pelanggan['telepon'] ?? $edit_pelanggan['no_telp'] ?? '';
                    $edit_jenis  = $edit_pelanggan['jenis_pesanan'] ?? $edit_pelanggan['jenis_layanan'] ?? $edit_pelanggan['layanan'] ?? '';
                    $edit_berat  = $edit_pelanggan['berat'] ?? $edit_pelanggan['berat_kg'] ?? '';
                    $edit_jumlah = $edit_pelanggan['jumlah'] ?? $edit_pelanggan['qty'] ?? '';
                    $edit_total  = ekstrakHargaDariRow($edit_pelanggan ?? [], $cols_pelanggan) ?? '';
                    $edit_alamat = $edit_pelanggan['alamat'] ?? '';
                    ?>

                    <form method="POST" class="row g-3 align-items-end">
                        <?php if ($col_pk_pelanggan !== ''): ?>
                            <input type="hidden" name="id_pelanggan" value="<?= htmlspecialchars((string)($edit_pelanggan[$col_pk_pelanggan] ?? '')); ?>">
                        <?php endif; ?>

                        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                            <label class="form-label small fw-semibold text-secondary">Nama Pelanggan <span class="text-danger">*</span></label>
                            <input type="text" name="nama_pelanggan" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_nama); ?>" required>
                        </div>

                        <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                            <label class="form-label small fw-semibold text-secondary">Email</label>
                            <input type="email" name="email" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_email); ?>">
                        </div>

                        <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                            <label class="form-label small fw-semibold text-secondary">No Telp / WA</label>
                            <input type="text" name="telepon" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_telp); ?>">
                        </div>

                        <div class="col-12 col-sm-6 col-md-6 col-lg-4">
                            <label class="form-label small fw-semibold text-secondary">Jenis Layanan</label>
                            <input type="text" name="jenis_pesanan" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_jenis); ?>" placeholder="Cuci Komplit">
                        </div>

                        <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                            <label class="form-label small fw-semibold text-secondary">Berat (Kg)</label>
                            <input type="number" name="berat" step="0.1" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_berat); ?>" placeholder="3">
                        </div>

                        <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                            <label class="form-label small fw-semibold text-secondary">Jumlah</label>
                            <input type="number" name="jumlah" step="1" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_jumlah); ?>" placeholder="1">
                        </div>

                        <div class="col-12 col-sm-4 col-md-6 col-lg-3">
                            <label class="form-label small fw-semibold text-secondary">Total Harga (Rp)</label>
                            <input type="number" name="total_harga" step="100" min="0" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_total); ?>" placeholder="25000">
                        </div>

                        <div class="col-12 col-md-6 col-lg-5">
                            <label class="form-label small fw-semibold text-secondary">Alamat</label>
                            <input type="text" name="alamat" class="form-control form-control-sm" value="<?= htmlspecialchars((string)$edit_alamat); ?>" placeholder="Jl. Raya...">
                        </div>

                        <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                            <button type="submit" name="update_pelanggan" class="btn btn-warning btn-sm fw-semibold">
                                <i class="fas fa-save me-1"></i> Simpan Perubahan
                            </button>
                            <a href="pelanggan.php" class="btn btn-secondary btn-sm">Batal</a>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <div class="card-custom">
                    <div class="toolbar-header">
                        <div class="toolbar-title">
                            <h5><i class="fas fa-address-book text-primary"></i> Daftar Seluruh Pelanggan</h5>
                            <p>Cari berdasarkan nama, email, nomor telepon, layanan, atau alamat secara instan</p>
                        </div>
                        <div class="search-box">
                            <i class="fas fa-search search-icon"></i>
                            <input
                                type="text"
                                id="searchPelanggan"
                                class="search-input"
                                placeholder="Cari nama, email, telp, layanan, alamat..."
                                autocomplete="off"
                            >
                            <button type="button" id="clearSearch" class="clear-search-btn" title="Hapus pencarian">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>

                    <div class="search-meta">
                        <span id="resultCount">Menampilkan <?= count($list_pelanggan); ?> pelanggan</span>
                        <span><i class="fas fa-bolt text-warning"></i> Pencarian aktif otomatis</span>
                    </div>

                    <div class="table-responsive">
                        <table class="custom-table" id="tabelPelanggan">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Email</th>
                                    <th>No Telp</th>
                                    <th>Jenis Layanan</th>
                                    <th>Berat</th>
                                    <th>Jumlah</th>
                                    <th>Harga</th>
                                    <th>Alamat</th>
                                    <?php if ($col_pk_pelanggan !== ''): ?>
                                        <th>Aksi</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($list_pelanggan)): ?>
                                    <?php foreach ($list_pelanggan as $index => $p): ?>
                                        <?php
                                        $namaTampil  = $p['nama_pelanggan'] ?? $p['nama'] ?? '-';
                                        $emailTampil = $p['email'] ?? '-';
                                        $telpTampil  = $p['telepon'] ?? $p['no_telp'] ?? $p['no_hp'] ?? '-';
                                        $alamatTampil= $p['alamat'] ?? '-';

                                        $rowKeys = buildMatchKeys($p);

                                        $emailLow = mb_strtolower(trim((string)$emailTampil), 'UTF-8');
                                        $namaLow  = mb_strtolower(trim((string)$namaTampil), 'UTF-8');
                                        if ($emailLow !== '' && $emailLow !== '-' && isset($uid_by_email[$emailLow])) {
                                            $rowKeys[] = 'uid:' . $uid_by_email[$emailLow];
                                        }
                                        if ($namaLow !== '' && $namaLow !== '-' && isset($uid_by_nama[$namaLow])) {
                                            $rowKeys[] = 'uid:' . $uid_by_nama[$namaLow];
                                        }
                                        $rowKeys = array_unique($rowKeys);

                                        $jenisTampil = trim((string)($p['jenis_pesanan'] ?? $p['jenis_layanan'] ?? $p['layanan'] ?? ''));
                                        if ($jenisTampil === '' || $jenisTampil === '-') {
                                            foreach ($rowKeys as $rk) {
                                                if (!empty($jenis_by_key[$rk])) {
                                                    $jenisTampil = $jenis_by_key[$rk];
                                                    break;
                                                }
                                            }
                                        }
                                        if (($jenisTampil === '' || $jenisTampil === '-') && $namaTampil !== '-') {
                                            foreach ($jenis_by_key as $kMap => $vMap) {
                                                if (strpos($kMap, 'nama:') === 0) {
                                                    $nTrx = substr($kMap, 5);
                                                    if ($nTrx !== '' && (strpos($namaLow, $nTrx) !== false || strpos($nTrx, $namaLow) !== false)) {
                                                        $jenisTampil = $vMap;
                                                        break;
                                                    }
                                                }
                                            }
                                        }

                                        $beratVal = null;
                                        foreach (['berat', 'berat_kg'] as $cbCol) {
                                            if (isset($p[$cbCol]) && $p[$cbCol] !== '' && (float)$p[$cbCol] > 0) {
                                                $beratVal = (float)$p[$cbCol];
                                                break;
                                            }
                                        }
                                        if ($beratVal === null) {
                                            foreach ($rowKeys as $rk) {
                                                if (isset($berat_by_key[$rk]) && $berat_by_key[$rk] > 0) {
                                                    $beratVal = $berat_by_key[$rk];
                                                    break;
                                                }
                                            }
                                        }
                                        if ($beratVal === null && $namaTampil !== '-') {
                                            foreach ($berat_by_key as $kMap => $vMap) {
                                                if (strpos($kMap, 'nama:') === 0) {
                                                    $nTrx = substr($kMap, 5);
                                                    if ($nTrx !== '' && (strpos($namaLow, $nTrx) !== false || strpos($nTrx, $namaLow) !== false)) {
                                                        $beratVal = $vMap;
                                                        break;
                                                    }
                                                }
                                            }
                                        }

                                        $jumlahVal = null;
                                        $sumDariLayanan = hitungJumlahDariLayananPelanggan((string)$jenisTampil);
                                        if ($sumDariLayanan !== null && $sumDariLayanan > 0) {
                                            $jumlahVal = $sumDariLayanan;
                                        }

                                        if ($jumlahVal === null) {
                                            foreach (['jumlah', 'qty'] as $cjmCol) {
                                                if (isset($p[$cjmCol]) && $p[$cjmCol] !== '' && (float)$p[$cjmCol] > 0) {
                                                    $jumlahVal = (float)$p[$cjmCol];
                                                    break;
                                                }
                                            }
                                        }
                                        if ($jumlahVal === null) {
                                            foreach ($rowKeys as $rk) {
                                                if (isset($jumlah_by_key[$rk]) && $jumlah_by_key[$rk] > 0) {
                                                    $jumlahVal = $jumlah_by_key[$rk];
                                                    break;
                                                }
                                            }
                                        }
                                        if ($jumlahVal === null && $namaTampil !== '-') {
                                            foreach ($jumlah_by_key as $kMap => $vMap) {
                                                if (strpos($kMap, 'nama:') === 0) {
                                                    $nTrx = substr($kMap, 5);
                                                    if ($nTrx !== '' && (strpos($namaLow, $nTrx) !== false || strpos($nTrx, $namaLow) !== false)) {
                                                        $jumlahVal = $vMap;
                                                        break;
                                                    }
                                                }
                                            }
                                        }

                                        $hargaVal = ekstrakHargaDariRow($p, $cols_pelanggan);
                                        if ($hargaVal === null) {
                                            foreach ($rowKeys as $rk) {
                                                if (isset($total_by_key[$rk]) && $total_by_key[$rk] > 0) {
                                                    $hargaVal = $total_by_key[$rk];
                                                    break;
                                                }
                                            }
                                        }
                                        if ($hargaVal === null && $namaTampil !== '-') {
                                            foreach ($total_by_key as $kMap => $vMap) {
                                                if (strpos($kMap, 'nama:') === 0) {
                                                    $nTrx = substr($kMap, 5);
                                                    if ($nTrx !== '' && (strpos($namaLow, $nTrx) !== false || strpos($nTrx, $namaLow) !== false)) {
                                                        $hargaVal = $vMap;
                                                        break;
                                                    }
                                                }
                                            }
                                        }
                                        if ($hargaVal === null && $jenisTampil !== '' && $jenisTampil !== '-') {
                                            $jLow = mb_strtolower(trim($jenisTampil), 'UTF-8');
                                            if (isset($trx_list_by_jenis[$jLow])) {
                                                $hargaVal = $trx_list_by_jenis[$jLow];
                                            }
                                        }

                                        // Fallback transaksi berdasarkan urutan index jika tidak ada relasi langsung nama/ID
                                        if (($jenisTampil === '' || $jenisTampil === '-') && $beratVal === null && $jumlahVal === null && $hargaVal === null && isset($all_trx_records[$index])) {
                                            $fbTrx = $all_trx_records[$index];
                                            if (!empty($fbTrx['jenis'])) $jenisTampil = $fbTrx['jenis'];
                                            if (!empty($fbTrx['berat'])) $beratVal = $fbTrx['berat'];
                                            if (!empty($fbTrx['jumlah'])) $jumlahVal = $fbTrx['jumlah'];
                                            if (!empty($fbTrx['harga'])) $hargaVal = $fbTrx['harga'];
                                        }

                                        if ($jenisTampil === '') $jenisTampil = '-';

                                        $satuanPel = deteksiSemuaSatuanPelanggan((string)$jenisTampil);

                                        $beratTampil = ($beratVal !== null)
                                            ? (fmod($beratVal, 1.0) === 0.0 ? number_format($beratVal, 0, ',', '.') : rtrim(rtrim(number_format($beratVal, 2, ',', '.'), '0'), ',')) . ' Kg'
                                            : '-';

                                        $jumlahTampil = ($jumlahVal !== null)
                                            ? (fmod($jumlahVal, 1.0) === 0.0 ? number_format($jumlahVal, 0, ',', '.') : number_format($jumlahVal, 1, ',', '.')) . ' ' . $satuanPel
                                            : '-';

                                        $hargaTampil = ($hargaVal !== null && $hargaVal > 0) ? 'Rp ' . number_format($hargaVal, 0, ',', '.') : '-';

                                        $inisial = mb_strtoupper(mb_substr(trim((string)$namaTampil), 0, 1, 'UTF-8'), 'UTF-8');
                                        if ($inisial === '' || $inisial === '-') {
                                            $inisial = 'P';
                                        }
                                        $idRow = ($col_pk_pelanggan !== '' && isset($p[$col_pk_pelanggan])) ? intval($p[$col_pk_pelanggan]) : 0;
                                        ?>
                                        <tr class="data-row">
                                            <td data-label="No"><span class="num-badge"><?= $index + 1; ?></span></td>
                                            <td data-label="Nama Pelanggan">
                                                <div class="customer-cell">
                                                    <span class="avatar-circle"><?= htmlspecialchars($inisial); ?></span>
                                                    <span class="customer-name"><?= htmlspecialchars((string)$namaTampil); ?></span>
                                                </div>
                                            </td>
                                            <td data-label="Email">
                                                <span class="email-pill">
                                                    <i class="fas fa-envelope"></i>
                                                    <?= htmlspecialchars((string)$emailTampil); ?>
                                                </span>
                                            </td>
                                            <td data-label="No Telp">
                                                <span class="phone-pill">
                                                    <i class="fas fa-phone-alt"></i>
                                                    <?= htmlspecialchars((string)$telpTampil); ?>
                                                </span>
                                            </td>
                                            <td data-label="Jenis Layanan">
                                                <span class="service-pill">
                                                    <i class="fas fa-tshirt"></i>
                                                    <?= htmlspecialchars((string)$jenisTampil); ?>
                                                </span>
                                            </td>
                                            <td data-label="Berat">
                                                <span class="weight-pill">
                                                    <i class="fas fa-weight-hanging"></i>
                                                    <?= htmlspecialchars((string)$beratTampil); ?>
                                                </span>
                                            </td>
                                            <td data-label="Jumlah">
                                                <span class="qty-pill">
                                                    <i class="fas fa-layer-group"></i>
                                                    <?= htmlspecialchars((string)$jumlahTampil); ?>
                                                </span>
                                            </td>
                                            <td data-label="Harga">
                                                <span class="price-text"><?= htmlspecialchars((string)$hargaTampil); ?></span>
                                            </td>
                                            <td data-label="Alamat">
                                                <div class="address-text"><?= htmlspecialchars((string)$alamatTampil); ?></div>
                                            </td>
                                            <?php if ($col_pk_pelanggan !== ''): ?>
                                                <td data-label="Aksi">
                                                    <div class="action-btns">
                                                        <a href="?edit=<?= $idRow; ?>" class="btn btn-sm btn-outline-warning" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="?hapus=<?= $idRow; ?>" class="btn btn-sm btn-outline-danger" title="Hapus" onclick="return confirm('Yakin ingin menghapus data pelanggan ini? Data terkait juga akan ikut terhapus.')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="empty-row">
                                        <td colspan="<?= $col_pk_pelanggan !== '' ? '10' : '9'; ?>">
                                            <i class="fas fa-inbox fa-2x mb-2 d-block text-secondary"></i>
                                            Belum ada data pelanggan yang terdaftar.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                <tr id="noSearchResult" class="empty-row" style="display: none;">
                                    <td colspan="<?= $col_pk_pelanggan !== '' ? '10' : '9'; ?>">
                                        <i class="fas fa-search fa-2x mb-2 d-block text-secondary"></i>
                                        Data pelanggan tidak ditemukan untuk kata kunci "<span id="keywordText"></span>".
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            const searchInput = document.getElementById('searchPelanggan');
            const clearBtn = document.getElementById('clearSearch');
            const resultCount = document.getElementById('resultCount');
            const noSearchResult = document.getElementById('noSearchResult');
            const keywordText = document.getElementById('keywordText');
            const rows = Array.from(document.querySelectorAll('#tabelPelanggan tbody tr.data-row'));
            const totalRows = rows.length;

            function filterTable() {
                const query = searchInput.value.trim().toLowerCase();
                clearBtn.style.display = query.length > 0 ? 'inline-flex' : 'none';

                let visibleCount = 0;
                rows.forEach((row) => {
                    const text = row.textContent.toLowerCase();
                    const isMatch = query === '' || text.includes(query);
                    row.style.display = isMatch ? '' : 'none';
                    if (isMatch) {
                        visibleCount++;
                    }
                });

                if (query === '') {
                    resultCount.textContent = `Menampilkan ${totalRows} pelanggan`;
                } else {
                    resultCount.textContent = `Menampilkan ${visibleCount} dari ${totalRows} pelanggan`;
                }

                if (totalRows > 0 && noSearchResult) {
                    if (visibleCount === 0) {
                        keywordText.textContent = searchInput.value.trim();
                        noSearchResult.style.display = '';
                    } else {
                        noSearchResult.style.display = 'none';
                    }
                }
            }

            if (searchInput) {
                searchInput.addEventListener('input', filterTable);
            }

            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    filterTable();
                    searchInput.focus();
                });
            }
        })();
    </script>
</body>
</html>