<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    if (isset($koneksi) && ($koneksi instanceof mysqli)) {
        $conn = $koneksi;
    } elseif (isset($db) && ($db instanceof mysqli)) {
        $conn = $db;
    } elseif (isset($pdo) && ($pdo instanceof PDO)) {
        $conn = new mysqli($host, $user, $pass, $db);
        if ($conn->connect_error) {
            die("Koneksi database gagal: " . $conn->connect_error);
        }
        $conn->set_charset($charset ?? 'utf8mb4');
    } else {
        die("Koneksi database mysqli tidak ditemukan.");
    }
}

if (!isset($_SESSION['user_logged']) && !isset($_SESSION['karyawan_logged']) && !isset($_SESSION['admin_logged'])) {
    header("Location: ../login.php");
    exit();
}

$pesan = "";
$error = "";

// Helper deteksi kolom tabel agar aman terhadap variasi struktur schema
function getTableColumns($conn, $tableName) {
    $cols = [];
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `$tableName`");
    if ($res) {
        while ($c = mysqli_fetch_assoc($res)) {
            $cols[] = $c['Field'];
        }
    }
    return $cols;
}

// Helper deteksi satuan otomatis dari nama layanan (sepatu -> Pasang, dll.)
function deteksiSatuanDariLayananPelanggan(string $teksLayanan): ?string {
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

// Helper parse jumlah & satuan dari teks layanan seperti "(1 Kg)" atau "(2 Pasang)"
function parseJumlahDanSatuanDariTeks(string $teks): array {
    if ($teks === '') {
        return ['jumlah' => null, 'satuan' => null];
    }

    $satuan_bawaan = deteksiSatuanDariLayananPelanggan($teks);

    if (preg_match_all('/\(\s*(\d+(?:\.\d+)?)\s*(Pcs|Pasang|Helai|Set|Kg|Item)?\s*\)/i', $teks, $matches, PREG_SET_ORDER)) {
        $total_jml = 0.0;
        $satuan_ditemukan = [];
        foreach ($matches as $m) {
            $total_jml += floatval($m[1]);
            $sat_item = (isset($m[2]) && trim($m[2]) !== '')
                ? ucfirst(strtolower(trim($m[2])))
                : ($satuan_bawaan ?: 'Pcs');
            $satuan_ditemukan[] = $sat_item;
        }
        $satuan_unik = array_values(array_unique($satuan_ditemukan));
        $satuan_hasil = count($satuan_unik) === 1 ? $satuan_unik[0] : (implode(', ', $satuan_unik) ?: ($satuan_bawaan ?: 'Pcs'));

        return [
            'jumlah' => $total_jml > 0 ? $total_jml : null,
            'satuan' => $total_jml > 0 ? $satuan_hasil : null,
        ];
    }

    return ['jumlah' => null, 'satuan' => $satuan_bawaan];
}

// Helper format angka agar bilangan bulat tampil tanpa .0
function formatAngkaJumlah($angka): string {
    $val = floatval($angka);
    if (abs($val - round($val)) < 0.00001) {
        return (string)(int)round($val);
    }
    return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
}

// Helper sinkronisasi edit/hapus pelanggan ke tabel transaksi & detail terkait (mysqli)
function syncPelangganKeTransaksiMysqli($conn, $mode, $dataPelanggan, array $cols_transaksi, array $cols_users) {
    if (empty($cols_transaksi)) {
        return;
    }

    $idP = intval($dataPelanggan['id_pelanggan'] ?? 0);
    $namaBaru = trim((string)($dataPelanggan['nama_pelanggan'] ?? ''));
    $namaLama = trim((string)($dataPelanggan['nama_lama'] ?? ''));
    $emailLama = trim((string)($dataPelanggan['email_lama'] ?? ''));
    $jenisBaru = trim((string)($dataPelanggan['jenis_pesanan'] ?? ''));
    $beratBaru = isset($dataPelanggan['berat']) ? floatval($dataPelanggan['berat']) : null;
    $jumlahBaru = isset($dataPelanggan['jumlah']) ? floatval($dataPelanggan['jumlah']) : null;

    $colIdTrx = in_array('id_transaksi', $cols_transaksi) ? 'id_transaksi' : (in_array('id', $cols_transaksi) ? 'id' : '');
    $whereTrx = [];

    if ($idP > 0 && in_array('id_pelanggan', $cols_transaksi)) {
        $whereTrx[] = "id_pelanggan = $idP";
    }
    if ($namaLama !== '' && in_array('nama_pelanggan', $cols_transaksi)) {
        $nlEsc = mysqli_real_escape_string($conn, $namaLama);
        $whereTrx[] = "LOWER(TRIM(nama_pelanggan)) = LOWER(TRIM('$nlEsc'))";
    }
    if (!empty($cols_users) && (in_array('id_user', $cols_transaksi) || in_array('user_id', $cols_transaksi))) {
        $colUTrx = in_array('id_user', $cols_transaksi) ? 'id_user' : 'user_id';
        $colUPk = in_array('id', $cols_users) ? 'id' : (in_array('id_user', $cols_users) ? 'id_user' : '');
        $uConds = [];
        if ($emailLama !== '' && in_array('email', $cols_users)) {
            $elEsc = mysqli_real_escape_string($conn, $emailLama);
            $uConds[] = "LOWER(TRIM(email)) = LOWER(TRIM('$elEsc'))";
        }
        if ($namaLama !== '' && in_array('nama', $cols_users)) {
            $nlEsc = mysqli_real_escape_string($conn, $namaLama);
            $uConds[] = "LOWER(TRIM(nama)) = LOWER(TRIM('$nlEsc'))";
        }
        if ($colUPk !== '' && !empty($uConds)) {
            $whereTrx[] = "`$colUTrx` IN (SELECT `$colUPk` FROM users WHERE " . implode(' OR ', $uConds) . ")";
        }
    }

    if (empty($whereTrx)) {
        return;
    }

    $condSql = implode(' OR ', $whereTrx);

    if ($mode === 'delete') {
        if ($colIdTrx !== '') {
            $resIds = mysqli_query($conn, "SELECT `$colIdTrx` AS tid FROM transaksi WHERE ($condSql)");
            $ids = [];
            if ($resIds) {
                while ($rId = mysqli_fetch_assoc($resIds)) {
                    if (!empty($rId['tid'])) {
                        $ids[] = intval($rId['tid']);
                    }
                }
            }
            if (!empty($ids)) {
                $inList = implode(',', array_unique($ids));
                foreach (['detail_transaksi', 'transaksi_detail', 'detail_pesanan', 'laporan_transaksi'] as $tblChild) {
                    $colsChild = getTableColumns($conn, $tblChild);
                    if (!empty($colsChild)) {
                        $colFk = in_array('id_transaksi', $colsChild) ? 'id_transaksi' : (in_array('transaksi_id', $colsChild) ? 'transaksi_id' : (in_array('pesanan_id', $colsChild) ? 'pesanan_id' : ''));
                        if ($colFk !== '') {
                            mysqli_query($conn, "DELETE FROM `$tblChild` WHERE `$colFk` IN ($inList)");
                        }
                    }
                }
            }
        }
        mysqli_query($conn, "DELETE FROM transaksi WHERE ($condSql)");
    } elseif ($mode === 'update') {
        $sets = [];
        if ($namaBaru !== '' && in_array('nama_pelanggan', $cols_transaksi)) {
            $nbEsc = mysqli_real_escape_string($conn, $namaBaru);
            $sets[] = "nama_pelanggan = '$nbEsc'";
        }
        if ($jenisBaru !== '') {
            foreach (['jenis_pesanan', 'jenis_layanan', 'layanan'] as $cj) {
                if (in_array($cj, $cols_transaksi)) {
                    $jbEsc = mysqli_real_escape_string($conn, $jenisBaru);
                    $sets[] = "`$cj` = '$jbEsc'";
                    break;
                }
            }
        }
        if ($beratBaru !== null && $beratBaru > 0) {
            foreach (['berat', 'berat_kg'] as $cb) {
                if (in_array($cb, $cols_transaksi)) {
                    $sets[] = "`$cb` = $beratBaru";
                    break;
                }
            }
        }
        if ($jumlahBaru !== null && $jumlahBaru > 0 && in_array('jumlah', $cols_transaksi)) {
            $sets[] = "`$cb` = $jumlahBaru";
        }
        if (!empty($sets)) {
            mysqli_query($conn, "UPDATE transaksi SET " . implode(', ', $sets) . " WHERE ($condSql)");
        }
    }
}

// Ambil daftar katalog layanan dari tabel `produk` (dengan fallback tabel/data lain)
function getKatalogLayanan($conn) {
    $katalog = [];
    $kandidat_tabel = ['produk', 'layanan', 'paket_layanan', 'jasa_laundry', 'katalog_layanan', 'daftar_layanan', 'item_layanan'];

    foreach ($kandidat_tabel as $tbl) {
        $cols = getTableColumns($conn, $tbl);
        if (empty($cols)) {
            continue;
        }

        $col_nama = '';
        foreach (['nama_produk', 'nama_layanan', 'nama_paket', 'nama', 'judul', 'jenis_layanan', 'layanan'] as $cn) {
            if (in_array($cn, $cols)) {
                $col_nama = $cn;
                break;
            }
        }
        if ($col_nama === '') {
            continue;
        }

        $col_harga = '';
        foreach (['harga', 'tarif', 'harga_per_kg', 'harga_satuan', 'biaya'] as $ch) {
            if (in_array($ch, $cols)) {
                $col_harga = $ch;
                break;
            }
        }

        $col_kategori = '';
        foreach (['satuan', 'unit', 'tipe_satuan', 'kategori'] as $cs) {
            if (in_array($cs, $cols)) {
                $col_kategori = $cs;
                break;
            }
        }

        $sql = "SELECT * FROM `$tbl`";
        if (in_array('status', $cols)) {
            $sql .= " WHERE status IS NULL OR status = '' OR LOWER(status) IN ('aktif', 'active', 'tersedia', '1')";
        }
        $sql .= " ORDER BY `$col_nama` ASC";

        $res = mysqli_query($conn, $sql);
        if ($res && mysqli_num_rows($res) > 0) {
            while ($r = mysqli_fetch_assoc($res)) {
                $nama_item = trim((string)($r[$col_nama] ?? ''));
                if ($nama_item === '') {
                    continue;
                }
                $harga_item = ($col_harga !== '' && isset($r[$col_harga])) ? floatval($r[$col_harga]) : 0;
                $satuan_db = ($col_kategori !== '' && !empty($r[$col_kategori])) ? trim((string)$r[$col_kategori]) : '';
                $satuan_deteksi = deteksiSatuanDariLayananPelanggan($nama_item);
                $satuan_item = $satuan_deteksi ?? ($satuan_db !== '' ? $satuan_db : 'Layanan');

                $katalog[] = [
                    'nama'   => $nama_item,
                    'harga'  => $harga_item,
                    'satuan' => $satuan_item
                ];
            }
        }

        if (!empty($katalog)) {
            break;
        }
    }

    // Fallback jika tabel produk di DB masih kosong
    if (empty($katalog)) {
        $katalog = [
            ['nama' => 'Cuci Komplit Kiloan', 'harga' => 7000, 'satuan' => 'Kg'],
            ['nama' => 'Cuci Kering Lipat', 'harga' => 6000, 'satuan' => 'Kg'],
            ['nama' => 'Setrika Saja', 'harga' => 5000, 'satuan' => 'Kg'],
            ['nama' => 'Cuci Satuan / Bed Cover', 'harga' => 20000, 'satuan' => 'Set'],
            ['nama' => 'Cuci & Treatment Sepatu', 'harga' => 30000, 'satuan' => 'Pasang'],
            ['nama' => 'Express 1 Hari', 'harga' => 12000, 'satuan' => 'Kg'],
        ];
    }

    return $katalog;
}

// Helper hitung harga sesuai pesanan berdasarkan katalog, berat, dan jumlah
function hitungHargaSesuaiPesanan($jenis_pesanan, $berat, $jumlah, array $katalog_layanan, $harga_db = null, string $keterangan_jumlah = ''): float {
    if ($harga_db !== null && $harga_db !== '' && floatval($harga_db) > 0) {
        return floatval($harga_db);
    }

    $jenis_clean = strtolower(trim((string)$jenis_pesanan));
    if ($jenis_clean === '' || $jenis_clean === '-') {
        return 0;
    }

    $harga_satuan_katalog = 0;
    foreach ($katalog_layanan as $item) {
        $nama_k = strtolower(trim((string)($item['nama'] ?? '')));
        if ($nama_k !== '' && ($jenis_clean === $nama_k || strpos($jenis_clean, $nama_k) !== false || strpos($nama_k, $jenis_clean) !== false)) {
            $harga_satuan_katalog = floatval($item['harga'] ?? 0);
            break;
        }
    }

    if ($harga_satuan_katalog <= 0) {
        return 0;
    }

    $ket_low = strtolower(trim($keterangan_jumlah));
    $isKiloan = ($ket_low === 'kg') || (
        strpos($jenis_clean, 'kiloan') !== false ||
        strpos($jenis_clean, 'kg') !== false
    );
    $isSatuan = !$isKiloan && (
        in_array($ket_low, ['pcs', 'pasang', 'helai', 'set', 'item'], true) ||
        strpos($jenis_clean, 'satuan') !== false ||
        strpos($jenis_clean, 'sepatu') !== false ||
        strpos($jenis_clean, 'sandal') !== false ||
        strpos($jenis_clean, 'bed cover') !== false ||
        strpos($jenis_clean, 'karpet') !== false ||
        strpos($jenis_clean, 'jas') !== false
    );

    if ($isSatuan) {
        $pengali = ($jumlah !== null && floatval($jumlah) > 0) ? floatval($jumlah) : 1;
    } elseif ($isKiloan) {
        $pengali = ($berat !== null && floatval($berat) > 0) ? floatval($berat) : (($jumlah !== null && floatval($jumlah) > 0) ? floatval($jumlah) : 1);
    } else {
        $pengali = ($jumlah !== null && floatval($jumlah) > 0) ? floatval($jumlah) : (($berat !== null && floatval($berat) > 0) ? floatval($berat) : 1);
    }

    return round($harga_satuan_katalog * $pengali);
}

$katalog_layanan = getKatalogLayanan($conn);
$cols_pelanggan = getTableColumns($conn, 'pelanggan');
$cols_transaksi = getTableColumns($conn, 'transaksi');
$cols_users = getTableColumns($conn, 'users');

// Helper ambil info pesanan (jenis layanan, berat, jumlah, satuan, harga sesuai pesanan) untuk pelanggan online maupun walk-in
function getInfoPesananPelanggan($conn, array $row, array $cols_transaksi, array $cols_users, array $katalog_layanan = []): array {
    $jenis_val = trim((string)($row['jenis_pesanan'] ?? $row['layanan'] ?? ''));

    $berat_raw = $row['berat'] ?? ($row['berat_kg'] ?? null);
    $berat_val = ($berat_raw !== null && $berat_raw !== '' && floatval($berat_raw) > 0) ? floatval($berat_raw) : null;

    $jumlah_raw_p = $row['jumlah'] ?? ($row['qty'] ?? null);
    $jumlah_val = ($jumlah_raw_p !== null && $jumlah_raw_p !== '' && floatval($jumlah_raw_p) > 0) ? floatval($jumlah_raw_p) : null;

    $satuan_val = isset($row['keterangan']) && trim((string)$row['keterangan']) !== ''
        ? ucfirst(strtolower(trim((string)$row['keterangan'])))
        : null;

    $harga_raw_p = $row['total_harga'] ?? ($row['total'] ?? ($row['harga'] ?? null));
    $harga_val = ($harga_raw_p !== null && $harga_raw_p !== '' && floatval($harga_raw_p) > 0) ? floatval($harga_raw_p) : null;

    if (!empty($cols_transaksi)) {
        $col_jenis_trx = in_array('jenis_pesanan', $cols_transaksi) ? 'jenis_pesanan' : (in_array('jenis_layanan', $cols_transaksi) ? 'jenis_layanan' : (in_array('layanan', $cols_transaksi) ? 'layanan' : ''));
        $col_berat_trx = in_array('berat', $cols_transaksi) ? 'berat' : (in_array('berat_kg', $cols_transaksi) ? 'berat_kg' : '');
        $col_jumlah_trx = in_array('jumlah', $cols_transaksi) ? 'jumlah' : (in_array('qty', $cols_transaksi) ? 'qty' : '');
        $col_ket_trx = in_array('keterangan', $cols_transaksi) ? 'keterangan' : '';
        $col_harga_trx = in_array('total_harga', $cols_transaksi) ? 'total_harga' : (in_array('total', $cols_transaksi) ? 'total' : (in_array('harga', $cols_transaksi) ? 'harga' : ''));
        $col_id_trx = in_array('id_transaksi', $cols_transaksi) ? 'id_transaksi' : (in_array('id', $cols_transaksi) ? 'id' : '');

        $id_p = intval($row['id_pelanggan'] ?? 0);
        $nama_p = trim((string)($row['nama_pelanggan'] ?? ''));
        $email_p = trim((string)($row['email'] ?? ''));

        $where_parts = [];
        if ($id_p > 0 && in_array('id_pelanggan', $cols_transaksi)) {
            $where_parts[] = "t.id_pelanggan = $id_p";
        }
        if ($nama_p !== '' && in_array('nama_pelanggan', $cols_transaksi)) {
            $nama_esc = mysqli_real_escape_string($conn, $nama_p);
            $where_parts[] = "LOWER(t.nama_pelanggan) = LOWER('$nama_esc')";
        }

        // Cocokkan juga lewat tabel users (email / nama) untuk pelanggan online
        if (!empty($cols_users) && (in_array('id_user', $cols_transaksi) || in_array('user_id', $cols_transaksi))) {
            $col_u_trx = in_array('id_user', $cols_transaksi) ? 'id_user' : 'user_id';
            $col_u_pk = in_array('id', $cols_users) ? 'id' : (in_array('id_user', $cols_users) ? 'id_user' : '');
            $u_conds = [];
            if ($email_p !== '' && in_array('email', $cols_users)) {
                $email_esc = mysqli_real_escape_string($conn, $email_p);
                $u_conds[] = "LOWER(u.email) = LOWER('$email_esc')";
            }
            if ($nama_p !== '' && in_array('nama', $cols_users)) {
                $nama_esc = mysqli_real_escape_string($conn, $nama_p);
                $u_conds[] = "LOWER(u.nama) = LOWER('$nama_esc')";
            }
            if ($col_u_pk !== '' && !empty($u_conds)) {
                $where_parts[] = "t.`$col_u_trx` IN (SELECT u.`$col_u_pk` FROM users u WHERE " . implode(' OR ', $u_conds) . ")";
            }
        }

        if (!empty($where_parts)) {
            $order_by = $col_id_trx !== '' ? "ORDER BY t.`$col_id_trx` DESC" : "";
            $sql_t = "SELECT t.* FROM transaksi t WHERE (" . implode(' OR ', $where_parts) . ") $order_by LIMIT 1";
            $res_t = mysqli_query($conn, $sql_t);
            if ($res_t && $r_t = mysqli_fetch_assoc($res_t)) {
                if ($jenis_val === '' && $col_jenis_trx !== '' && !empty($r_t[$col_jenis_trx])) {
                    $jenis_val = trim((string)$r_t[$col_jenis_trx]);
                }
                if ($berat_val === null && $col_berat_trx !== '' && isset($r_t[$col_berat_trx]) && $r_t[$col_berat_trx] !== '' && floatval($r_t[$col_berat_trx]) > 0) {
                    $berat_val = floatval($r_t[$col_berat_trx]);
                }
                if ($jumlah_val === null && $col_jumlah_trx !== '' && isset($r_t[$col_jumlah_trx]) && $r_t[$col_jumlah_trx] !== '' && floatval($r_t[$col_jumlah_trx]) > 0) {
                    $jumlah_val = floatval($r_t[$col_jumlah_trx]);
                }
                if ($satuan_val === null && $col_ket_trx !== '' && !empty($r_t[$col_ket_trx])) {
                    $satuan_val = ucfirst(strtolower(trim((string)$r_t[$col_ket_trx])));
                }
                if ($harga_val === null && $col_harga_trx !== '' && isset($r_t[$col_harga_trx]) && $r_t[$col_harga_trx] !== '' && floatval($r_t[$col_harga_trx]) > 0) {
                    $harga_val = floatval($r_t[$col_harga_trx]);
                }
            }
        }
    }

    $parsed_teks = parseJumlahDanSatuanDariTeks($jenis_val);
    $satuan_layanan = deteksiSatuanDariLayananPelanggan($jenis_val);

    if ($parsed_teks['jumlah'] !== null) {
        $jumlah_val = $parsed_teks['jumlah'];
        $satuan_val = $parsed_teks['satuan'] ?? ($satuan_layanan ?: ($satuan_val ?: 'Pcs'));
    } elseif ($jumlah_val !== null && $satuan_val === null) {
        $satuan_val = $satuan_layanan ?: 'Pcs';
    } elseif ($satuan_val === null && $satuan_layanan !== null) {
        $satuan_val = $satuan_layanan;
    }

    $harga_final = hitungHargaSesuaiPesanan($jenis_val, $berat_val, $jumlah_val, $katalog_layanan, $harga_val, (string)($satuan_val ?? ''));

    return [
        'jenis'  => $jenis_val !== '' ? $jenis_val : '-',
        'berat'  => $berat_val,
        'jumlah' => $jumlah_val,
        'satuan' => $satuan_val,
        'harga'  => $harga_final > 0 ? $harga_final : null,
    ];
}

// PROSES TAMBAH / EDIT / HAPUS (CRUD)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['aksi'])) {
        $aksi = $_POST['aksi'];
        $nama = mysqli_real_escape_string($conn, $_POST['nama_pelanggan']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $telepon = mysqli_real_escape_string($conn, $_POST['no_telp']);
        $alamat = mysqli_real_escape_string($conn, $_POST['alamat']);
        $jenis_pesanan_raw = isset($_POST['jenis_pesanan']) ? trim($_POST['jenis_pesanan']) : '';
        $jumlah_item = isset($_POST['jumlah_item']) ? intval($_POST['jumlah_item']) : 1;
        if ($jumlah_item <= 0) {
            $jumlah_item = 1;
        }
        $satuan_auto = deteksiSatuanDariLayananPelanggan($jenis_pesanan_raw);
        $keterangan_jumlah = isset($_POST['keterangan_jumlah']) ? trim($_POST['keterangan_jumlah']) : ($satuan_auto ?: 'Pcs');
        if ($keterangan_jumlah === '') {
            $keterangan_jumlah = $satuan_auto ?: 'Pcs';
        }
        $keterangan_jumlah = ucfirst(strtolower($keterangan_jumlah));
        $keterangan_safe = mysqli_real_escape_string($conn, $keterangan_jumlah);

        $jenis_pesanan_final = $jenis_pesanan_raw;
        if ($jenis_pesanan_raw !== '') {
            $pattern_sudah_ada = '/\(\s*' . preg_quote((string)$jumlah_item, '/') . '\s*' . preg_quote($keterangan_jumlah, '/') . '\s*\)/i';
            if (!preg_match($pattern_sudah_ada, $jenis_pesanan_raw)) {
                $jenis_pesanan_final = $jenis_pesanan_raw . " (" . $jumlah_item . " " . $keterangan_jumlah . ")";
            }
        }
        $jenis_pesanan = mysqli_real_escape_string($conn, $jenis_pesanan_final);

        $berat_qty = isset($_POST['berat_qty']) ? floatval($_POST['berat_qty']) : 1;
        if ($berat_qty <= 0) {
            $berat_qty = 1;
        }
        $total_tagihan_input = isset($_POST['total_tagihan']) ? floatval($_POST['total_tagihan']) : 0;
        $total_tagihan = hitungHargaSesuaiPesanan(
            $jenis_pesanan_raw !== '' ? $jenis_pesanan_raw : $jenis_pesanan_final,
            $berat_qty,
            $jumlah_item,
            $katalog_layanan,
            $total_tagihan_input > 0 ? $total_tagihan_input : null,
            $keterangan_jumlah
        );

        if ($aksi === 'tambah') {
            $insert_cols = ['nama_pelanggan', 'email', 'telepon', 'alamat'];
            $insert_vals = ["'$nama'", "'$email'", "'$telepon'", "'$alamat'"];

            if (!empty($jenis_pesanan)) {
                if (in_array('jenis_pesanan', $cols_pelanggan)) {
                    $insert_cols[] = 'jenis_pesanan';
                    $insert_vals[] = "'$jenis_pesanan'";
                } elseif (in_array('layanan', $cols_pelanggan)) {
                    $insert_cols[] = 'layanan';
                    $insert_vals[] = "'$jenis_pesanan'";
                }
            }

            if (in_array('berat', $cols_pelanggan)) {
                $insert_cols[] = 'berat';
                $insert_vals[] = $berat_qty;
            } elseif (in_array('berat_kg', $cols_pelanggan)) {
                $insert_cols[] = 'berat_kg';
                $insert_vals[] = $berat_qty;
            }

            if (in_array('jumlah', $cols_pelanggan)) {
                $insert_cols[] = 'jumlah';
                $insert_vals[] = $jumlah_item;
            } elseif (in_array('qty', $cols_pelanggan)) {
                $insert_cols[] = 'qty';
                $insert_vals[] = $jumlah_item;
            }

            if (in_array('keterangan', $cols_pelanggan)) {
                $insert_cols[] = 'keterangan';
                $insert_vals[] = "'$keterangan_safe'";
            }

            if ($total_tagihan > 0) {
                if (in_array('total_harga', $cols_pelanggan)) {
                    $insert_cols[] = 'total_harga';
                    $insert_vals[] = $total_tagihan;
                } elseif (in_array('total', $cols_pelanggan)) {
                    $insert_cols[] = 'total';
                    $insert_vals[] = $total_tagihan;
                } elseif (in_array('harga', $cols_pelanggan)) {
                    $insert_cols[] = 'harga';
                    $insert_vals[] = $total_tagihan;
                }
            }

            $query = "INSERT INTO pelanggan (" . implode(', ', $insert_cols) . ") VALUES (" . implode(', ', $insert_vals) . ")";
            if (mysqli_query($conn, $query)) {
                $id_pelanggan_baru = mysqli_insert_id($conn);

                // Jika Walk-In menyertakan jenis pesanan, catat juga ke tabel transaksi agar masuk ke total pesanan & laporan
                if (!empty($jenis_pesanan) && !empty($cols_transaksi)) {
                    $trx_cols = [];
                    $trx_vals = [];

                    if (in_array('id_pelanggan', $cols_transaksi)) {
                        $trx_cols[] = 'id_pelanggan';
                        $trx_vals[] = intval($id_pelanggan_baru);
                    } elseif (in_array('pelanggan_id', $cols_transaksi)) {
                        $trx_cols[] = 'pelanggan_id';
                        $trx_vals[] = intval($id_pelanggan_baru);
                    }

                    if (in_array('nama_pelanggan', $cols_transaksi)) {
                        $trx_cols[] = 'nama_pelanggan';
                        $trx_vals[] = "'$nama'";
                    }

                    if (in_array('jenis_pesanan', $cols_transaksi)) {
                        $trx_cols[] = 'jenis_pesanan';
                        $trx_vals[] = "'$jenis_pesanan'";
                    } elseif (in_array('jenis_layanan', $cols_transaksi)) {
                        $trx_cols[] = 'jenis_layanan';
                        $trx_vals[] = "'$jenis_pesanan'";
                    } elseif (in_array('layanan', $cols_transaksi)) {
                        $trx_cols[] = 'layanan';
                        $trx_vals[] = "'$jenis_pesanan'";
                    }

                    if (in_array('berat', $cols_transaksi)) {
                        $trx_cols[] = 'berat';
                        $trx_vals[] = $berat_qty;
                    } elseif (in_array('berat_kg', $cols_transaksi)) {
                        $trx_cols[] = 'berat_kg';
                        $trx_vals[] = $berat_qty;
                    }

                    if (in_array('jumlah', $cols_transaksi)) {
                        $trx_cols[] = 'jumlah';
                        $trx_vals[] = $jumlah_item;
                    } elseif (in_array('qty', $cols_transaksi)) {
                        $trx_cols[] = 'qty';
                        $trx_vals[] = $jumlah_item;
                    }

                    if (in_array('keterangan', $cols_transaksi)) {
                        $trx_cols[] = 'keterangan';
                        $trx_vals[] = "'$keterangan_safe'";
                    }

                    if (in_array('total_harga', $cols_transaksi)) {
                        $trx_cols[] = 'total_harga';
                        $trx_vals[] = $total_tagihan;
                    } elseif (in_array('total', $cols_transaksi)) {
                        $trx_cols[] = 'total';
                        $trx_vals[] = $total_tagihan;
                    }

                    if (in_array('status_cucian', $cols_transaksi)) {
                        $trx_cols[] = 'status_cucian';
                        $trx_vals[] = "'Sedang Dicuci / Diproses'";
                    } elseif (in_array('status', $cols_transaksi)) {
                        $trx_cols[] = 'status';
                        $trx_vals[] = "'Sedang Dicuci / Diproses'";
                    }

                    if (in_array('tanggal', $cols_transaksi)) {
                        $trx_cols[] = 'tanggal';
                        $trx_vals[] = "'" . date('Y-m-d H:i:s') . "'";
                    } elseif (in_array('created_at', $cols_transaksi)) {
                        $trx_cols[] = 'created_at';
                        $trx_vals[] = "'" . date('Y-m-d H:i:s') . "'";
                    }

                    if (!empty($trx_cols)) {
                        $sql_trx = "INSERT INTO transaksi (" . implode(', ', $trx_cols) . ") VALUES (" . implode(', ', $trx_vals) . ")";
                        mysqli_query($conn, $sql_trx);
                    }
                }

                $pesan = !empty($jenis_pesanan)
                    ? "Pelanggan berhasil ditambahkan! Total harga pesanan: Rp " . number_format($total_tagihan, 0, ',', '.')
                    : "Pelanggan berhasil ditambahkan!";
            } else {
                $error = "Gagal menyimpan: " . mysqli_error($conn);
            }
        } elseif ($aksi === 'edit') {
            $id = intval($_POST['id_pelanggan']);
            $nama_lama = '';
            $email_lama = '';
            $resOld = mysqli_query($conn, "SELECT * FROM pelanggan WHERE id_pelanggan='$id' LIMIT 1");
            if ($resOld && $rOld = mysqli_fetch_assoc($resOld)) {
                $nama_lama = trim((string)($rOld['nama_pelanggan'] ?? ''));
                $email_lama = trim((string)($rOld['email'] ?? ''));
            }

            $update_sets = [
                "nama_pelanggan='$nama'",
                "email='$email'",
                "telepon='$telepon'",
                "alamat='$alamat'"
            ];

            if (!empty($jenis_pesanan)) {
                if (in_array('jenis_pesanan', $cols_pelanggan)) {
                    $update_sets[] = "jenis_pesanan='$jenis_pesanan'";
                } elseif (in_array('layanan', $cols_pelanggan)) {
                    $update_sets[] = "layanan='$jenis_pesanan'";
                }
            }

            if (in_array('berat', $cols_pelanggan)) {
                $update_sets[] = "berat=$berat_qty";
            } elseif (in_array('berat_kg', $cols_pelanggan)) {
                $update_sets[] = "berat_kg=$berat_qty";
            }

            if (in_array('jumlah', $cols_pelanggan)) {
                $update_sets[] = "jumlah=$jumlah_item";
            } elseif (in_array('qty', $cols_pelanggan)) {
                $update_sets[] = "qty=$jumlah_item";
            }

            if (in_array('keterangan', $cols_pelanggan)) {
                $update_sets[] = "keterangan='$keterangan_safe'";
            }

            $query = "UPDATE pelanggan SET " . implode(', ', $update_sets) . " WHERE id_pelanggan='$id'";
            if (mysqli_query($conn, $query)) {
                syncPelangganKeTransaksiMysqli($conn, 'update', [
                    'id_pelanggan'   => $id,
                    'nama_pelanggan' => trim((string)$_POST['nama_pelanggan']),
                    'nama_lama'      => $nama_lama,
                    'email_lama'     => $email_lama,
                    'jenis_pesanan'  => $jenis_pesanan_final,
                    'berat'          => $berat_qty,
                    'jumlah'         => $jumlah_item,
                ], $cols_transaksi, $cols_users);

                $pesan = "Pelanggan berhasil diupdate dan disinkronkan!";
            } else {
                $error = "Gagal mengupdate: " . mysqli_error($conn);
            }
        }
    }
}

if (isset($_GET['hapus'])) {
    $id = intval($_GET['hapus']);
    $nama_del = '';
    $email_del = '';
    $resDelOld = mysqli_query($conn, "SELECT * FROM pelanggan WHERE id_pelanggan='$id' LIMIT 1");
    if ($resDelOld && $rDelOld = mysqli_fetch_assoc($resDelOld)) {
        $nama_del = trim((string)($rDelOld['nama_pelanggan'] ?? ''));
        $email_del = trim((string)($rDelOld['email'] ?? ''));
    }

    $query = "DELETE FROM pelanggan WHERE id_pelanggan='$id'";
    if (mysqli_query($conn, $query)) {
        syncPelangganKeTransaksiMysqli($conn, 'delete', [
            'id_pelanggan' => $id,
            'nama_lama'    => $nama_del,
            'email_lama'   => $email_del,
        ], $cols_transaksi, $cols_users);

        $pesan = "Pelanggan berhasil dihapus dan disinkronkan!";
    } else {
        $error = "Gagal menghapus: " . mysqli_error($conn);
    }
}

$edit_data = null;
if (isset($_GET['edit'])) {
    $id_edit = intval($_GET['edit']);
    $result_edit = mysqli_query($conn, "SELECT * FROM pelanggan WHERE id_pelanggan='$id_edit'");
    if ($result_edit && mysqli_num_rows($result_edit) > 0) {
        $edit_data = mysqli_fetch_assoc($result_edit);
    }
}

// FITUR PENCARIAN (SERVER-SIDE + INSTANT FILTER)
$keyword = isset($_GET['cari']) ? trim($_GET['cari']) : '';
$total_semua_pelanggan = 0;
$res_total = mysqli_query($conn, "SELECT COUNT(*) AS total FROM pelanggan");
if ($res_total && $row_total = mysqli_fetch_assoc($res_total)) {
    $total_semua_pelanggan = intval($row_total['total']);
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
            --sidebar-width: 260px;
            --primary-accent: #2563eb;
            --surface-bg: #f1f5f9;
        }

        body {
            background-color: var(--surface-bg);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #1e293b;
            overflow-x: hidden;
        }

        .sidebar {
            background: linear-gradient(180deg, #1e2b37 0%, #2b3d4f 100%);
            min-height: 100vh;
            color: white;
            width: var(--sidebar-width);
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1040;
            transition: transform 0.3s ease;
        }

        .sidebar .brand-title {
            letter-spacing: 0.3px;
        }

        .sidebar a {
            color: #cbd5e1;
            text-decoration: none;
            display: flex;
            align-items: center;
            padding: 11px 16px;
            font-weight: 500;
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }

        .sidebar a i {
            width: 22px;
            text-align: center;
        }

        .sidebar a:hover,
        .sidebar a.active {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.12);
            border-left: 4px solid #38bdf8;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 28px 32px;
            min-height: 100vh;
            transition: margin-left 0.3s ease;
        }

        .page-header {
            background: #ffffff;
            border-radius: 14px;
            padding: 18px 24px;
            box-shadow: 0 2px 12px rgba(15, 23, 42, 0.04);
            border: 1px solid #e2e8f0;
        }

        .card-custom {
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
        }

        .form-control,
        .form-select,
        .input-group-text {
            border-color: #cbd5e1;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-accent);
            box-shadow: 0 0 0 0.2rem rgba(37, 99, 235, 0.15);
        }

        .table thead th {
            background-color: #1e293b;
            color: #f8fafc;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border: none;
            padding: 13px 14px;
            white-space: nowrap;
        }

        .table tbody td {
            padding: 13px 14px;
            border-color: #f1f5f9;
            font-size: 0.92rem;
        }

        .table tbody tr:hover {
            background-color: #f8fafc;
        }

        .avatar-circle {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.85rem;
            flex-shrink: 0;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            z-index: 1035;
        }

        .sidebar-overlay.show {
            display: block;
        }

        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 20px 16px;
            }
        }
    </style>
</head>
<body>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

    <div class="sidebar d-flex flex-column p-3" id="sidebarMenu">
        <div class="d-flex align-items-center justify-content-between py-2 px-2">
            <h4 class="fw-bold mb-0 text-white brand-title fs-5">Portal Karyawan</h4>
            <button type="button" class="btn btn-sm btn-outline-light d-lg-none" onclick="toggleSidebar()" aria-label="Tutup Menu">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <hr class="text-secondary my-2">
        <ul class="nav flex-column gap-1">
            <li class="nav-item"><a href="index.php" class="rounded"><i class="fas fa-home me-2"></i> Dashboard</a></li>
            <li class="nav-item"><a href="absensi.php" class="rounded"><i class="fas fa-camera me-2"></i> Absensi & Foto Bukti</a></li>
            <li class="nav-item"><a href="pesanan.php" class="rounded"><i class="fas fa-tshirt me-2"></i> Progress Pesanan</a></li>
            <li class="nav-item"><a href="pelanggan.php" class="active rounded"><i class="fas fa-users me-2"></i> Manajemen Pelanggan</a></li>
            <li class="nav-item"><a href="stok.php" class="rounded"><i class="fas fa-boxes-stacked me-2"></i> Stok Bahan Baku</a></li>
            <li class="nav-item mt-4"><a href="../logout.php" class="text-danger rounded"><i class="fas fa-sign-out-alt me-2"></i> Keluar</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-outline-secondary d-lg-none" onclick="toggleSidebar()" aria-label="Buka Menu">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <h3 class="fw-bold text-dark mb-1 fs-4">Manajemen Pelanggan</h3>
                    <p class="text-muted small mb-0">Kelola data pelanggan walk-in, kontak, jenis pesanan, harga sesuai pesanan, dan alamat pengiriman ACS Laundry</p>
                </div>
            </div>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill fs-6">
                <i class="fas fa-users me-1"></i> Total: <strong id="totalBadge"><?= $total_semua_pelanggan; ?></strong> Pelanggan
            </span>
        </div>

        <?php if (!empty($pesan)): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 rounded-3" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= $pesan; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 rounded-3" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?= $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-xl-4 col-lg-12">
                <div class="card card-custom p-4">
                    <h5 class="fw-bold text-primary mb-3 pb-2 border-bottom">
                        <i class="fas <?= $edit_data ? 'fa-user-edit' : 'fa-user-plus'; ?> me-2"></i>
                        <?= $edit_data ? 'Form Edit Pelanggan' : 'Form Input Pelanggan (Walk-In)'; ?>
                    </h5>
                    <form action="pelanggan.php" method="POST">
                        <input type="hidden" name="aksi" value="<?= $edit_data ? 'edit' : 'tambah'; ?>">
                        <?php if ($edit_data): ?>
                            <input type="hidden" name="id_pelanggan" value="<?= $edit_data['id_pelanggan']; ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label text-secondary fw-semibold small">Nama Lengkap</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-user"></i></span>
                                <input type="text" class="form-control" name="nama_pelanggan" placeholder="Contoh: Rina Melati" value="<?= $edit_data ? htmlspecialchars($edit_data['nama_pelanggan']) : ''; ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-secondary fw-semibold small">Email</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-envelope"></i></span>
                                <input type="email" class="form-control" name="email" placeholder="Contoh: rina@example.com" value="<?= $edit_data ? htmlspecialchars($edit_data['email']) : ''; ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-secondary fw-semibold small">No Telp</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-phone"></i></span>
                                <input type="text" class="form-control" name="no_telp" placeholder="Contoh: 081234567890" value="<?= $edit_data ? htmlspecialchars($edit_data['telepon']) : ''; ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-secondary fw-semibold small">Jenis Pesanan / Layanan (Katalog Produk)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted"><i class="fas fa-tshirt"></i></span>
                                <select class="form-select" name="jenis_pesanan" id="jenisPesananSelect">
                                    <option value="" data-harga="0" data-satuan="Pcs">-- Pilih Layanan Katalog / Opsional --</option>
                                    <?php
                                    $jenis_terpilih = $edit_data['jenis_pesanan'] ?? $edit_data['layanan'] ?? '';
                                    $jenis_terpilih_bersih = trim((string)preg_replace('/\s*\([^)]*\)\s*$/', '', (string)$jenis_terpilih));
                                    foreach ($katalog_layanan as $kl):
                                        $is_sel = ($jenis_terpilih_bersih !== '' && strcasecmp($jenis_terpilih_bersih, $kl['nama']) === 0) ? 'selected' : '';
                                        $label_harga = $kl['harga'] > 0 ? ' (Rp ' . number_format($kl['harga'], 0, ',', '.') . ' / ' . htmlspecialchars($kl['satuan']) . ')' : '';
                                    ?>
                                        <option value="<?= htmlspecialchars($kl['nama']); ?>" data-harga="<?= htmlspecialchars((string)$kl['harga']); ?>" data-satuan="<?= htmlspecialchars((string)$kl['satuan']); ?>" <?= $is_sel; ?>>
                                            <?= htmlspecialchars($kl['nama']) . $label_harga; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-text small">Mengambil otomatis dari katalog produk admin. Jika dipilih saat input walk-in, pesanan ikut tercatat ke transaksi & laporan.</div>
                        </div>

                        <?php if (!$edit_data): ?>
                        <div class="row g-2 mb-3">
                            <div class="col-4">
                                <label class="form-label text-secondary fw-semibold small">Jumlah</label>
                                <input type="number" min="1" step="1" class="form-control" name="jumlah_item" id="jumlahItemInput" value="1">
                            </div>
                            <div class="col-8">
                                <label class="form-label text-secondary fw-semibold small">Keterangan Jumlah</label>
                                <select class="form-select" name="keterangan_jumlah" id="keteranganJumlahSelect">
                                    <option value="Pcs" selected>Pcs (Potong / Item)</option>
                                    <option value="Pasang">Pasang (Sepatu / Sandal)</option>
                                    <option value="Helai">Helai (Baju / Selimut / Sprei)</option>
                                    <option value="Set">Set (Bed Cover / Jas)</option>
                                    <option value="Kg">Kg (Timbangan Kiloan)</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label text-secondary fw-semibold small">Berat / Qty (Kg)</label>
                                <input type="number" step="0.1" min="0.1" class="form-control" name="berat_qty" id="beratQtyInput" value="1">
                            </div>
                            <div class="col-6">
                                <label class="form-label text-secondary fw-semibold small">Harga Sesuai Pesanan (Rp)</label>
                                <input type="number" min="0" step="500" class="form-control" name="total_tagihan" id="totalTagihanInput" placeholder="0" value="0">
                                <div class="form-text small fw-semibold text-primary" id="previewHargaPesanan">Estimasi: Rp 0</div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="mb-4">
                            <label class="form-label text-secondary fw-semibold small">Alamat</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted align-items-start pt-2"><i class="fas fa-map-marker-alt"></i></span>
                                <textarea class="form-control" name="alamat" rows="3" placeholder="Contoh: Jl. Merdeka No. 10" required><?= $edit_data ? htmlspecialchars($edit_data['alamat']) : ''; ?></textarea>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary fw-semibold px-4">
                                <i class="fas <?= $edit_data ? 'fa-save' : 'fa-plus-circle'; ?> me-1"></i>
                                <?= $edit_data ? 'Update Pelanggan' : 'Simpan Pelanggan'; ?>
                            </button>
                            <?php if ($edit_data): ?>
                                <a href="pelanggan.php" class="btn btn-outline-secondary fw-semibold">
                                    <i class="fas fa-times me-1"></i> Batal
                                </a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-xl-8 col-lg-12">
                <div class="card card-custom p-4">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3 pb-2 border-bottom">
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="fas fa-address-book me-2 text-primary"></i> Daftar Seluruh Pelanggan
                        </h5>

                        <!-- Form Pencarian -->
                        <form action="pelanggan.php" method="GET" class="w-100" style="max-width: 360px;" id="searchForm">
                            <div class="input-group">
                                <span class="input-group-text bg-white text-muted"><i class="fas fa-search"></i></span>
                                <input
                                    type="text"
                                    id="searchInput"
                                    name="cari"
                                    class="form-control"
                                    placeholder="Cari nama, email, telp, alamat..."
                                    value="<?= htmlspecialchars($keyword); ?>"
                                    autocomplete="off"
                                >
                                <?php if ($keyword !== ''): ?>
                                    <a href="pelanggan.php" class="btn btn-outline-secondary" title="Reset Pencarian">
                                        <i class="fas fa-times"></i>
                                    </a>
                                <?php else: ?>
                                    <button type="button" id="clearSearchBtn" class="btn btn-outline-secondary d-none" title="Bersihkan" onclick="resetSearch()">
                                        <i class="fas fa-times"></i>
                                    </button>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-primary fw-semibold">Cari</button>
                            </div>
                        </form>
                    </div>

                    <div id="searchInfo" class="small text-muted mb-2 <?= $keyword !== '' ? '' : 'd-none'; ?>">
                        Menampilkan hasil pencarian untuk: <strong class="text-dark" id="searchKeywordText"><?= htmlspecialchars($keyword); ?></strong>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="tabelPelanggan">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 55px;">No</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Email</th>
                                    <th>No Telp</th>
                                    <th>Jenis Pesanan</th>
                                    <th>Berat</th>
                                    <th>Jumlah</th>
                                    <th>Harga Pesanan</th>
                                    <th>Alamat</th>
                                    <th class="text-center" style="width: 110px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $no = 1;
                                if ($keyword !== '') {
                                    $safe_keyword = mysqli_real_escape_string($conn, $keyword);
                                    $sql_pelanggan = "SELECT * FROM pelanggan 
                                                      WHERE nama_pelanggan LIKE '%$safe_keyword%' 
                                                         OR email LIKE '%$safe_keyword%' 
                                                         OR telepon LIKE '%$safe_keyword%' 
                                                         OR alamat LIKE '%$safe_keyword%' 
                                                      ORDER BY id_pelanggan DESC";
                                } else {
                                    $sql_pelanggan = "SELECT * FROM pelanggan ORDER BY id_pelanggan DESC";
                                }

                                $query_pelanggan = mysqli_query($conn, $sql_pelanggan);
                                if ($query_pelanggan && mysqli_num_rows($query_pelanggan) > 0) {
                                    while ($row = mysqli_fetch_assoc($query_pelanggan)) {
                                        $nama_bersih_row = trim((string)($row['nama_pelanggan'] ?? ''));
                                        $inisial = function_exists('mb_substr')
                                            ? strtoupper(mb_substr($nama_bersih_row, 0, 1, 'UTF-8'))
                                            : strtoupper(substr($nama_bersih_row, 0, 1));
                                        $info_psn = getInfoPesananPelanggan($conn, $row, $cols_transaksi, $cols_users, $katalog_layanan);
                                        $jenis_tampil = $info_psn['jenis'];
                                        $berat_tampil = ($info_psn['berat'] !== null) ? htmlspecialchars(formatAngkaJumlah($info_psn['berat'])) . ' Kg' : '-';
                                        $satuan_tampil = ($info_psn['satuan'] !== null && $info_psn['satuan'] !== '') ? $info_psn['satuan'] : 'Pcs';
                                        $jumlah_tampil = ($info_psn['jumlah'] !== null)
                                            ? htmlspecialchars(formatAngkaJumlah($info_psn['jumlah']) . ' ' . $satuan_tampil)
                                            : '-';
                                        $harga_tampil = ($info_psn['harga'] !== null) ? '<span class="fw-semibold text-success text-nowrap">Rp ' . number_format($info_psn['harga'], 0, ',', '.') . '</span>' : '<span class="text-muted">-</span>';
                                        ?>
                                        <tr class="pelanggan-row">
                                            <td class="text-center text-muted fw-semibold row-number"><?= $no++; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="avatar-circle"><?= htmlspecialchars($inisial ?: 'P'); ?></span>
                                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($nama_bersih_row); ?></span>
                                                </div>
                                            </td>
                                            <td><span class="text-secondary"><?= htmlspecialchars((string)($row['email'] ?? '')); ?></span></td>
                                            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string)($row['telepon'] ?? '')); ?></span></td>
                                            <td><span class="text-dark"><?= htmlspecialchars($jenis_tampil); ?></span></td>
                                            <td><span class="text-dark"><?= $berat_tampil; ?></span></td>
                                            <td><span class="text-dark"><?= $jumlah_tampil; ?></span></td>
                                            <td><?= $harga_tampil; ?></td>
                                            <td><span class="text-secondary"><?= htmlspecialchars((string)($row['alamat'] ?? '')); ?></span></td>
                                            <td class="text-center text-nowrap">
                                                <a href="pelanggan.php?edit=<?= intval($row['id_pelanggan']); ?>" class="btn btn-sm btn-warning text-dark me-1" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="pelanggan.php?hapus=<?= intval($row['id_pelanggan']); ?>" class="btn btn-sm btn-danger" onclick="return confirm('Yakin ingin menghapus pelanggan ini?');" title="Hapus">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                } else {
                                    ?>
                                    <tr id="emptyServerRow">
                                        <td colspan="10" class="text-center text-muted py-4">
                                            <?= ($keyword !== '') ? 'Tidak ada data pelanggan yang cocok dengan kata kunci "' . htmlspecialchars($keyword) . '".' : 'Belum ada data pelanggan.'; ?>
                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>
                                <tr id="emptyInstantRow" class="d-none">
                                    <td colspan="10" class="text-center text-muted py-4">
                                        Tidak ada data pelanggan yang cocok dengan pencarian instan.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebarMenu');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('show');
            overlay.classList.toggle('show');
        }

        const jenisSelect = document.getElementById('jenisPesananSelect');
        const jumlahItemInput = document.getElementById('jumlahItemInput');
        const keteranganJumlahSelect = document.getElementById('keteranganJumlahSelect');
        const beratQtyInput = document.getElementById('beratQtyInput');
        const totalTagihanInput = document.getElementById('totalTagihanInput');
        const previewHargaPesanan = document.getElementById('previewHargaPesanan');

        function formatRupiah(angka) {
            return 'Rp ' + Math.round(angka || 0).toLocaleString('id-ID');
        }

        function updatePreviewHarga() {
            if (!previewHargaPesanan) return;
            const nilai = totalTagihanInput ? (parseFloat(totalTagihanInput.value || '0') || 0) : 0;
            previewHargaPesanan.textContent = 'Estimasi: ' + formatRupiah(nilai);
        }

        function sinkronSatuanOtomatis() {
            if (!jenisSelect || !keteranganJumlahSelect) return;
            const selectedOption = jenisSelect.options[jenisSelect.selectedIndex];
            const teksLayanan = (selectedOption ? (selectedOption.value + ' ' + selectedOption.text) : '').toLowerCase();
            const satuanAttr = (selectedOption ? (selectedOption.getAttribute('data-satuan') || '') : '').toLowerCase();

            if (teksLayanan.includes('sepatu') || teksLayanan.includes('sandal') || satuanAttr === 'pasang') {
                keteranganJumlahSelect.value = 'Pasang';
            } else if (teksLayanan.includes('sprei') || teksLayanan.includes('selimut') || teksLayanan.includes('helai') || satuanAttr === 'helai') {
                keteranganJumlahSelect.value = 'Helai';
            } else if (teksLayanan.includes('bed cover') || teksLayanan.includes('jas') || satuanAttr === 'set') {
                keteranganJumlahSelect.value = 'Set';
            } else if (teksLayanan.includes('kiloan') || satuanAttr === 'kg') {
                keteranganJumlahSelect.value = 'Kg';
            } else if (selectedOption && selectedOption.value !== '') {
                keteranganJumlahSelect.value = 'Pcs';
            }
        }

        function hitungOtomatisTagihan() {
            if (!jenisSelect || !totalTagihanInput) return;
            const selectedOption = jenisSelect.options[jenisSelect.selectedIndex];
            const harga = parseFloat(selectedOption ? (selectedOption.getAttribute('data-harga') || '0') : '0') || 0;
            const teksLayanan = (selectedOption ? selectedOption.text : '').toLowerCase();
            const ketDipilih = (keteranganJumlahSelect ? keteranganJumlahSelect.value : '').toLowerCase();
            const isKiloan = ketDipilih === 'kg' || teksLayanan.includes('kiloan') || teksLayanan.includes('kg');
            const isSatuan = !isKiloan && (
                ['pcs', 'pasang', 'helai', 'set', 'item'].includes(ketDipilih) ||
                teksLayanan.includes('satuan') ||
                teksLayanan.includes('sepatu') ||
                teksLayanan.includes('sandal') ||
                teksLayanan.includes('bed cover') ||
                teksLayanan.includes('karpet') ||
                teksLayanan.includes('jas')
            );

            let pengali = 1;
            if (isSatuan) {
                pengali = jumlahItemInput ? (parseFloat(jumlahItemInput.value || '1') || 1) : 1;
            } else if (isKiloan) {
                pengali = beratQtyInput ? (parseFloat(beratQtyInput.value || '1') || 1) : 1;
            } else {
                pengali = jumlahItemInput ? (parseFloat(jumlahItemInput.value || '1') || 1) : 1;
            }

            const total = Math.round(harga * pengali);
            totalTagihanInput.value = total;
            updatePreviewHarga();
        }

        function resetSearch() {
            const input = document.getElementById('searchInput');
            if (input) {
                input.value = '';
                window.location.href = 'pelanggan.php';
            }
        }

        if (jenisSelect) {
            jenisSelect.addEventListener('change', function () {
                sinkronSatuanOtomatis();
                hitungOtomatisTagihan();
            });
        }
        if (jumlahItemInput) {
            jumlahItemInput.addEventListener('input', hitungOtomatisTagihan);
        }
        if (keteranganJumlahSelect) {
            keteranganJumlahSelect.addEventListener('change', hitungOtomatisTagihan);
        }
        if (beratQtyInput) {
            beratQtyInput.addEventListener('input', hitungOtomatisTagihan);
        }
        if (totalTagihanInput) {
            totalTagihanInput.addEventListener('input', updatePreviewHarga);
        }

        const searchInput = document.getElementById('searchInput');
        const clearSearchBtn = document.getElementById('clearSearchBtn');
        const emptyInstantRow = document.getElementById('emptyInstantRow');

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                if (clearSearchBtn) {
                    clearSearchBtn.classList.toggle('d-none', q.length === 0);
                }

                const rows = document.querySelectorAll('#tabelPelanggan tbody tr.pelanggan-row');
                let visibleCount = 0;

                rows.forEach((tr) => {
                    const text = tr.textContent.toLowerCase();
                    const match = q === '' || text.includes(q);
                    tr.style.display = match ? '' : 'none';
                    if (match) {
                        visibleCount++;
                        const numCell = tr.querySelector('.row-number');
                        if (numCell) {
                            numCell.textContent = visibleCount;
                        }
                    }
                });

                if (emptyInstantRow) {
                    emptyInstantRow.classList.toggle('d-none', visibleCount > 0 || rows.length === 0);
                }
            });
        }

        updatePreviewHarga();
    </script>
</body>
</html>