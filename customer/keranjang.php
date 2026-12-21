<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'customer') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user']['id'] ?? $_SESSION['user']['id_user'] ?? $_SESSION['user']['user_id'] ?? 0;
if (empty($user_id)) {
    header("Location: ../login.php");
    exit();
}

$error_checkout = '';
$pesan_keranjang = '';

// Helper deteksi kolom tabel (PDO)
function getKeranjangTableColumns(PDO $pdo, string $tableName): array {
    try {
        return $pdo->query("SHOW COLUMNS FROM `{$tableName}`")->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

// Helper deteksi satuan sesuai nama layanan (sepatu -> Pasang, dll.)
function getSatuanLayananKeranjang(string $namaLayanan, string $kategoriDb = ''): string {
    $low = strtolower(trim($namaLayanan . ' ' . $kategoriDb));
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
    if (strpos($low, 'kiloan') !== false || strpos($low, 'reguler') !== false || strpos($low, 'express') !== false || strpos($low, 'kilo') !== false || preg_match('/\bkg\b/', $low) === 1) {
        return 'Kg';
    }

    return 'Pcs';
}

// Helper normalisasi nilai jumlah & berat per item + faktor harga sesuai jenis layanan
function getJumlahDanBeratItem(array $row, array $colsKeranjang = []): array {
    $hasBeratCol = in_array('berat', $colsKeranjang) || array_key_exists('berat', $row);
    $rawJumlah = isset($row['jumlah']) ? floatval($row['jumlah']) : (isset($row['qty']) ? floatval($row['qty']) : 1);
    if ($rawJumlah <= 0) {
        $rawJumlah = 1;
    }

    if ($hasBeratCol && isset($row['berat']) && $row['berat'] !== '' && $row['berat'] !== null) {
        $berat = floatval($row['berat']);
        if ($berat <= 0) {
            $berat = 1;
        }
        $jumlah = (fmod($rawJumlah, 1.0) === 0.0) ? intval($rawJumlah) : $rawJumlah;
    } else {
        // Jika kolom berat belum ada di tabel keranjang, jumlah menyimpan berat/kuantitas utama
        $berat = $rawJumlah;
        $jumlah = 1;
    }

    $namaLayanan = (string)($row['nama_produk'] ?? $row['nama'] ?? '');
    $kategoriLayanan = (string)($row['kategori'] ?? $row['satuan'] ?? '');
    $satuan = getSatuanLayananKeranjang($namaLayanan, $kategoriLayanan);
    $isKiloan = ($satuan === 'Kg');

    if ($isKiloan) {
        $faktor = $berat > 0 ? $berat : 1.0;
    } else {
        $faktor = (float)$jumlah > 0 ? (float)$jumlah : 1.0;
    }

    return [
        'jumlah'        => $jumlah,
        'berat'         => $berat,
        'satuan'        => $satuan,
        'faktor'        => $faktor,
        'is_kiloan'     => $isKiloan,
        'has_berat_col' => $hasBeratCol,
    ];
}

// Ambil data awal profil customer (nama, email, telepon, alamat) dari session, users, atau pelanggan
function getProfilAwalCustomer(PDO $pdo, array $sessionUser): array {
    $uidSess = $sessionUser['id'] ?? $sessionUser['id_user'] ?? $sessionUser['user_id'] ?? '';
    $profil = [
        'nama'   => trim((string)($sessionUser['nama'] ?? $sessionUser['nama_pelanggan'] ?? $sessionUser['nama_lengkap'] ?? '')),
        'email'  => trim((string)($sessionUser['email'] ?? '')),
        'telepon'=> trim((string)($sessionUser['telepon'] ?? $sessionUser['no_telp'] ?? $sessionUser['no_hp'] ?? '')),
        'alamat' => trim((string)($sessionUser['alamat'] ?? '')),
    ];

    $colsUsers = getKeranjangTableColumns($pdo, 'users');
    if (!empty($colsUsers) && !empty($uidSess)) {
        $colUId = in_array('id', $colsUsers) ? 'id' : (in_array('id_user', $colsUsers) ? 'id_user' : '');
        if ($colUId !== '') {
            try {
                $stmtU = $pdo->prepare("SELECT * FROM users WHERE {$colUId} = :uid LIMIT 1");
                $stmtU->execute(['uid' => $uidSess]);
                if ($rowU = $stmtU->fetch(PDO::FETCH_ASSOC)) {
                    if ($profil['nama'] === '') {
                        $profil['nama'] = trim((string)($rowU['nama'] ?? $rowU['nama_pelanggan'] ?? $rowU['nama_lengkap'] ?? ''));
                    }
                    if ($profil['email'] === '') {
                        $profil['email'] = trim((string)($rowU['email'] ?? ''));
                    }
                    if ($profil['telepon'] === '') {
                        $profil['telepon'] = trim((string)($rowU['telepon'] ?? $rowU['no_telp'] ?? $rowU['no_hp'] ?? ''));
                    }
                    if ($profil['alamat'] === '') {
                        $profil['alamat'] = trim((string)($rowU['alamat'] ?? ''));
                    }
                }
            } catch (PDOException $e) {
                // Abaikan jika gagal membaca users
            }
        }
    }

    $colsPelanggan = getKeranjangTableColumns($pdo, 'pelanggan');
    if (!empty($colsPelanggan) && ($profil['email'] !== '' || $profil['nama'] !== '')) {
        try {
            $rowP = null;
            if ($profil['email'] !== '' && in_array('email', $colsPelanggan)) {
                $stmtP = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(email) = LOWER(:email) LIMIT 1");
                $stmtP->execute(['email' => $profil['email']]);
                $rowP = $stmtP->fetch(PDO::FETCH_ASSOC);
            }
            if (!$rowP && $profil['nama'] !== '' && in_array('nama_pelanggan', $colsPelanggan)) {
                $stmtPN = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(nama_pelanggan) = LOWER(:nama) LIMIT 1");
                $stmtPN->execute(['nama' => $profil['nama']]);
                $rowP = $stmtPN->fetch(PDO::FETCH_ASSOC);
            }
            if ($rowP) {
                if ($profil['nama'] === '') {
                    $profil['nama'] = trim((string)($rowP['nama_pelanggan'] ?? ''));
                }
                if ($profil['telepon'] === '') {
                    $profil['telepon'] = trim((string)($rowP['telepon'] ?? $rowP['no_telp'] ?? ''));
                }
                if ($profil['alamat'] === '') {
                    $profil['alamat'] = trim((string)($rowP['alamat'] ?? ''));
                }
            }
        } catch (PDOException $e) {
            // Abaikan jika gagal membaca pelanggan
        }
    }

    return $profil;
}

// Sinkronisasi customer online (beserta no HP, alamat, & jenis pesanan) ke tabel `pelanggan`
function sinkronkanPelangganCheckout(PDO $pdo, array $sessionUser, string $teleponInput, string $alamatInput, string $jenisPesanan): void {
    $colsPelanggan = getKeranjangTableColumns($pdo, 'pelanggan');
    if (empty($colsPelanggan)) {
        return;
    }

    $uidSess = $sessionUser['id'] ?? $sessionUser['id_user'] ?? $sessionUser['user_id'] ?? '';
    $namaUser = trim((string)($sessionUser['nama'] ?? $sessionUser['nama_pelanggan'] ?? $sessionUser['nama_lengkap'] ?? ''));
    $emailUser = trim((string)($sessionUser['email'] ?? ''));
    $teleponClean = trim($teleponInput);
    $alamatClean = trim($alamatInput);
    $jenisClean = trim($jenisPesanan);

    if ($namaUser === '' && $emailUser !== '') {
        $namaUser = $emailUser;
    }
    if ($namaUser === '' && $emailUser === '') {
        return;
    }

    // Update juga no HP / alamat di users & session jika kolom tersedia
    if (!empty($uidSess)) {
        $_SESSION['user']['telepon'] = $teleponClean;
        $_SESSION['user']['alamat'] = $alamatClean;

        $colsUsers = getKeranjangTableColumns($pdo, 'users');
        $colUId = in_array('id', $colsUsers) ? 'id' : (in_array('id_user', $colsUsers) ? 'id_user' : '');
        if ($colUId !== '') {
            $uSets = [];
            $uParams = ['uid' => $uidSess];
            if (in_array('telepon', $colsUsers)) {
                $uSets[] = "telepon = :telp";
                $uParams['telp'] = $teleponClean;
            } elseif (in_array('no_telp', $colsUsers)) {
                $uSets[] = "no_telp = :telp";
                $uParams['telp'] = $teleponClean;
            }
            if (in_array('alamat', $colsUsers)) {
                $uSets[] = "alamat = :alm";
                $uParams['alm'] = $alamatClean;
            }
            if (!empty($uSets)) {
                try {
                    $pdo->prepare("UPDATE users SET " . implode(', ', $uSets) . " WHERE {$colUId} = :uid")->execute($uParams);
                } catch (PDOException $e) {
                    // Abaikan jika gagal update users
                }
            }
        }
    }

    // Cek apakah pelanggan sudah terdaftar di tabel `pelanggan`
    $existing = null;
    if ($emailUser !== '' && in_array('email', $colsPelanggan)) {
        $stmtCek = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(email) = LOWER(:email) LIMIT 1");
        $stmtCek->execute(['email' => $emailUser]);
        $existing = $stmtCek->fetch(PDO::FETCH_ASSOC);
    }
    if (!$existing && $namaUser !== '' && in_array('nama_pelanggan', $colsPelanggan)) {
        $stmtCekNama = $pdo->prepare("SELECT * FROM pelanggan WHERE LOWER(nama_pelanggan) = LOWER(:nama) LIMIT 1");
        $stmtCekNama->execute(['nama' => $namaUser]);
        $existing = $stmtCekNama->fetch(PDO::FETCH_ASSOC);
    }

    $colPk = in_array('id_pelanggan', $colsPelanggan) ? 'id_pelanggan' : (in_array('id', $colsPelanggan) ? 'id' : '');

    if ($existing && $colPk !== '') {
        $updates = [];
        $params = ['id' => $existing[$colPk]];

        if ($namaUser !== '' && in_array('nama_pelanggan', $colsPelanggan) && empty($existing['nama_pelanggan'])) {
            $updates[] = "nama_pelanggan = :nama";
            $params['nama'] = $namaUser;
        }
        if ($emailUser !== '' && in_array('email', $colsPelanggan) && empty($existing['email'])) {
            $updates[] = "email = :email";
            $params['email'] = $emailUser;
        }
        if ($teleponClean !== '') {
            if (in_array('telepon', $colsPelanggan)) {
                $updates[] = "telepon = :telepon";
                $params['telepon'] = $teleponClean;
            } elseif (in_array('no_telp', $colsPelanggan)) {
                $updates[] = "no_telp = :telepon";
                $params['telepon'] = $teleponClean;
            }
        }
        if ($alamatClean !== '' && in_array('alamat', $colsPelanggan)) {
            $updates[] = "alamat = :alamat";
            $params['alamat'] = $alamatClean;
        }
        if ($jenisClean !== '') {
            if (in_array('jenis_pesanan', $colsPelanggan)) {
                $updates[] = "jenis_pesanan = :jenis";
                $params['jenis'] = $jenisClean;
            } elseif (in_array('layanan', $colsPelanggan)) {
                $updates[] = "layanan = :jenis";
                $params['jenis'] = $jenisClean;
            }
        }

        if (!empty($updates)) {
            $pdo->prepare("UPDATE pelanggan SET " . implode(', ', $updates) . " WHERE {$colPk} = :id")->execute($params);
        }
    } else {
        $insertCols = [];
        $insertVals = [];
        $params = [];

        if (in_array('nama_pelanggan', $colsPelanggan)) {
            $insertCols[] = 'nama_pelanggan';
            $insertVals[] = ':nama';
            $params['nama'] = $namaUser;
        }
        if (in_array('email', $colsPelanggan)) {
            $insertCols[] = 'email';
            $insertVals[] = ':email';
            $params['email'] = $emailUser !== '' ? $emailUser : '-';
        }
        if (in_array('telepon', $colsPelanggan)) {
            $insertCols[] = 'telepon';
            $insertVals[] = ':telepon';
            $params['telepon'] = $teleponClean !== '' ? $teleponClean : '-';
        } elseif (in_array('no_telp', $colsPelanggan)) {
            $insertCols[] = 'no_telp';
            $insertVals[] = ':telepon';
            $params['telepon'] = $teleponClean !== '' ? $teleponClean : '-';
        }
        if (in_array('alamat', $colsPelanggan)) {
            $insertCols[] = 'alamat';
            $insertVals[] = ':alamat';
            $params['alamat'] = $alamatClean !== '' ? $alamatClean : '-';
        }
        if ($jenisClean !== '') {
            if (in_array('jenis_pesanan', $colsPelanggan)) {
                $insertCols[] = 'jenis_pesanan';
                $insertVals[] = ':jenis';
                $params['jenis'] = $jenisClean;
            } elseif (in_array('layanan', $colsPelanggan)) {
                $insertCols[] = 'layanan';
                $insertVals[] = ':jenis';
                $params['jenis'] = $jenisClean;
            }
        }

        if (!empty($insertCols)) {
            $pdo->prepare("INSERT INTO pelanggan (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertVals) . ")")->execute($params);
        }
    }
}

$profilAwal = getProfilAwalCustomer($pdo, $_SESSION['user']);
$no_hp_form = $profilAwal['telepon'];
$alamat_form = $profilAwal['alamat'];

// Deteksi struktur kolom user & produk di tabel keranjang secara dinamis
try {
    $cols_k = getKeranjangTableColumns($pdo, 'keranjang');
    $col_user = in_array('id_user', $cols_k) ? 'id_user' : (in_array('user_id', $cols_k) ? 'user_id' : 'id_pelanggan');
    $col_produk = in_array('id_produk', $cols_k) ? 'id_produk' : 'produk_id';
    $col_k_pk = in_array('id', $cols_k) ? 'id' : (in_array('id_keranjang', $cols_k) ? 'id_keranjang' : '');
    $col_k_jml = in_array('jumlah', $cols_k) ? 'jumlah' : (in_array('qty', $cols_k) ? 'qty' : 'jumlah');
    $has_col_berat = in_array('berat', $cols_k);

    $cols_p = getKeranjangTableColumns($pdo, 'produk');
    $col_p_id = in_array('id', $cols_p) ? 'id' : 'id_produk';
    $col_p_nama = in_array('nama_produk', $cols_p) ? 'nama_produk' : (in_array('nama', $cols_p) ? 'nama' : 'nama_produk');
} catch (PDOException $e) {
    $error_checkout = "Tabel database belum siap: " . $e->getMessage();
}

// TAMBAH LAYANAN langsung dari halaman keranjang (Jumlah & Berat terpisah)
if (isset($_POST['tambah_layanan_keranjang']) && !empty($cols_k)) {
    $id_prod_add = intval($_POST['id_produk'] ?? 0);
    $jml_add = isset($_POST['jumlah_baru']) ? intval($_POST['jumlah_baru']) : 1;
    $berat_add = isset($_POST['berat_baru']) ? floatval($_POST['berat_baru']) : 1;
    if ($jml_add <= 0) {
        $jml_add = 1;
    }
    if ($berat_add <= 0) {
        $berat_add = 1;
    }

    try {
        if ($id_prod_add > 0) {
            $stmtCekK = $pdo->prepare("SELECT * FROM keranjang WHERE `{$col_user}` = :user AND `{$col_produk}` = :produk LIMIT 1");
            $stmtCekK->execute(['user' => $user_id, 'produk' => $id_prod_add]);
            $adaItem = $stmtCekK->fetch(PDO::FETCH_ASSOC);

            if ($has_col_berat) {
                if ($adaItem) {
                    $pdo->prepare("UPDATE keranjang SET `{$col_k_jml}` = `{$col_k_jml}` + :jml, `berat` = `berat` + :brt WHERE `{$col_user}` = :user AND `{$col_produk}` = :produk")
                        ->execute(['jml' => $jml_add, 'brt' => $berat_add, 'user' => $user_id, 'produk' => $id_prod_add]);
                } else {
                    $pdo->prepare("INSERT INTO keranjang (`{$col_user}`, `{$col_produk}`, `{$col_k_jml}`, `berat`) VALUES (:user, :produk, :jml, :brt)")
                        ->execute(['user' => $user_id, 'produk' => $id_prod_add, 'jml' => $jml_add, 'brt' => $berat_add]);
                }
            } else {
                $totalUnitAdd = $jml_add * $berat_add;
                if ($adaItem) {
                    $pdo->prepare("UPDATE keranjang SET `{$col_k_jml}` = `{$col_k_jml}` + :jml WHERE `{$col_user}` = :user AND `{$col_produk}` = :produk")
                        ->execute(['jml' => $totalUnitAdd, 'user' => $user_id, 'produk' => $id_prod_add]);
                } else {
                    $pdo->prepare("INSERT INTO keranjang (`{$col_user}`, `{$col_produk}`, `{$col_k_jml}`) VALUES (:user, :produk, :jml)")
                        ->execute(['user' => $user_id, 'produk' => $id_prod_add, 'jml' => $totalUnitAdd]);
                }
            }

            $pesan_keranjang = "<div class='alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3' role='alert'>
                                  <i class='fas fa-plus-circle me-1'></i> Layanan berhasil ditambahkan ke keranjang.
                                  <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                                </div>";
        }
    } catch (PDOException $e) {
        $pesan_keranjang = "<div class='alert alert-danger border-0 shadow-sm rounded-3'>Gagal menambah layanan: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

// EDIT jumlah dan berat item di keranjang secara terpisah
if (isset($_POST['edit_item_keranjang']) && !empty($cols_k)) {
    $id_item_edit = intval($_POST['id_item_keranjang'] ?? 0);
    $id_prod_edit = intval($_POST['id_produk_item'] ?? 0);
    $jml_edit = isset($_POST['jumlah_edit']) ? intval($_POST['jumlah_edit']) : 1;
    $berat_edit = isset($_POST['berat_edit']) ? floatval($_POST['berat_edit']) : 1;
    if ($jml_edit <= 0) {
        $jml_edit = 1;
    }
    if ($berat_edit <= 0) {
        $berat_edit = 1;
    }

    try {
        if ($has_col_berat) {
            if ($col_k_pk !== '' && $id_item_edit > 0) {
                $pdo->prepare("UPDATE keranjang SET `{$col_k_jml}` = :jml, `berat` = :brt WHERE `{$col_k_pk}` = :id_item AND `{$col_user}` = :user")
                    ->execute(['jml' => $jml_edit, 'brt' => $berat_edit, 'id_item' => $id_item_edit, 'user' => $user_id]);
            } elseif ($id_prod_edit > 0) {
                $pdo->prepare("UPDATE keranjang SET `{$col_k_jml}` = :jml, `berat` = :brt WHERE `{$col_produk}` = :produk AND `{$col_user}` = :user")
                    ->execute(['jml' => $jml_edit, 'brt' => $berat_edit, 'produk' => $id_prod_edit, 'user' => $user_id]);
            }
        } else {
            $totalUnitEdit = $jml_edit * $berat_edit;
            if ($col_k_pk !== '' && $id_item_edit > 0) {
                $pdo->prepare("UPDATE keranjang SET `{$col_k_jml}` = :jml WHERE `{$col_k_pk}` = :id_item AND `{$col_user}` = :user")
                    ->execute(['jml' => $totalUnitEdit, 'id_item' => $id_item_edit, 'user' => $user_id]);
            } elseif ($id_prod_edit > 0) {
                $pdo->prepare("UPDATE keranjang SET `{$col_k_jml}` = :jml WHERE `{$col_produk}` = :produk AND `{$col_user}` = :user")
                    ->execute(['jml' => $totalUnitEdit, 'produk' => $id_prod_edit, 'user' => $user_id]);
            }
        }

        $pesan_keranjang = "<div class='alert alert-info alert-dismissible fade show border-0 shadow-sm rounded-3' role='alert'>
                              <i class='fas fa-edit me-1'></i> Jumlah & berat layanan di keranjang berhasil diperbarui.
                              <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                            </div>";
    } catch (PDOException $e) {
        $pesan_keranjang = "<div class='alert alert-danger border-0 shadow-sm rounded-3'>Gagal mengedit item: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

// HAPUS item dari keranjang (hanya jika tombol hapus ditekan, bukan saat checkout)
if (isset($_GET['hapus']) && !isset($_POST['checkout']) && !empty($cols_k)) {
    $id_hapus = intval($_GET['hapus']);
    $prod_hapus = intval($_GET['produk'] ?? 0);

    try {
        if ($col_k_pk !== '' && $id_hapus > 0) {
            $pdo->prepare("DELETE FROM keranjang WHERE `{$col_k_pk}` = :id_item AND `{$col_user}` = :user")
                ->execute(['id_item' => $id_hapus, 'user' => $user_id]);
        } elseif ($prod_hapus > 0) {
            $pdo->prepare("DELETE FROM keranjang WHERE `{$col_produk}` = :produk AND `{$col_user}` = :user")
                ->execute(['produk' => $prod_hapus, 'user' => $user_id]);
        }

        $pesan_keranjang = "<div class='alert alert-warning alert-dismissible fade show border-0 shadow-sm rounded-3' role='alert'>
                              <i class='fas fa-trash-alt me-1'></i> Item layanan berhasil dihapus dari keranjang.
                              <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
                            </div>";
    } catch (PDOException $e) {
        $pesan_keranjang = "<div class='alert alert-danger border-0 shadow-sm rounded-3'>Gagal menghapus item: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

// Ambil daftar layanan untuk dropdown Tambah Layanan di keranjang
$daftar_produk_pilihan = [];
try {
    $daftar_produk_pilihan = $pdo->query("SELECT * FROM produk ORDER BY `{$col_p_id}` ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $daftar_produk_pilihan = [];
}

// Proses Checkout ke Pembayaran
if (isset($_POST['checkout'])) {
    $no_hp_form = trim((string)($_POST['no_hp'] ?? ''));
    $alamat_form = trim((string)($_POST['alamat'] ?? ''));

    if ($no_hp_form === '' || $alamat_form === '') {
        $error_checkout = "Nomor HP/WhatsApp dan Alamat wajib diisi sebelum melanjutkan pembayaran.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT k.*, p.nama_produk, p.harga FROM keranjang k JOIN produk p ON k.{$col_produk} = p.{$col_p_id} WHERE k.{$col_user} = :user");
            $stmt->execute(['user' => $user_id]);
            $items = $stmt->fetchAll();

            if (count($items) > 0) {
                $total_harga = 0;
                $total_berat = 0;
                $total_jumlah = 0;
                $daftar_layanan = [];
                foreach ($items as $item) {
                    $jb = getJumlahDanBeratItem($item, $cols_k ?? []);
                    $total_harga += ((float)$item['harga'] * $jb['faktor']);
                    $total_berat += (float)$jb['berat'];
                    $total_jumlah += (float)$jb['jumlah'];
                    if (!empty($item['nama_produk'])) {
                        $ketSatuan = $jb['is_kiloan'] ? ($jb['berat'] . " Kg") : ($jb['jumlah'] . " " . $jb['satuan']);
                        $daftar_layanan[] = $item['nama_produk'] . " (" . $ketSatuan . ")";
                    }
                }
                $ringkasan_layanan = implode(', ', array_unique($daftar_layanan));

                // Sinkronkan data customer online ke tabel `pelanggan` (untuk Manajemen Pelanggan & CRM)
                sinkronkanPelangganCheckout($pdo, $_SESSION['user'], $no_hp_form, $alamat_form, $ringkasan_layanan);

                // Simpan transaksi baru (sertakan kolom opsional jika tersedia di tabel transaksi)
                $colsTrans = getKeranjangTableColumns($pdo, 'transaksi');
                $trxCols = ['id_user', 'total_harga', 'status_cucian'];
                $trxVals = [':user', ':total', "'Menunggu Pembayaran'"];
                $trxParams = [
                    'user'  => $user_id,
                    'total' => $total_harga,
                ];

                if (in_array('jenis_pesanan', $colsTrans) && $ringkasan_layanan !== '') {
                    $trxCols[] = 'jenis_pesanan';
                    $trxVals[] = ':jenis';
                    $trxParams['jenis'] = $ringkasan_layanan;
                } elseif (in_array('layanan', $colsTrans) && $ringkasan_layanan !== '') {
                    $trxCols[] = 'layanan';
                    $trxVals[] = ':jenis';
                    $trxParams['jenis'] = $ringkasan_layanan;
                }

                if (in_array('berat', $colsTrans)) {
                    $trxCols[] = 'berat';
                    $trxVals[] = ':berat';
                    $trxParams['berat'] = $total_berat > 0 ? $total_berat : null;
                } elseif (in_array('berat_kg', $colsTrans)) {
                    $trxCols[] = 'berat_kg';
                    $trxVals[] = ':berat';
                    $trxParams['berat'] = $total_berat > 0 ? $total_berat : null;
                }

                if (in_array('alamat', $colsTrans)) {
                    $trxCols[] = 'alamat';
                    $trxVals[] = ':alamat';
                    $trxParams['alamat'] = $alamat_form;
                }

                if (in_array('telepon', $colsTrans)) {
                    $trxCols[] = 'telepon';
                    $trxVals[] = ':telepon';
                    $trxParams['telepon'] = $no_hp_form;
                } elseif (in_array('no_telp', $colsTrans)) {
                    $trxCols[] = 'no_telp';
                    $trxVals[] = ':telepon';
                    $trxParams['telepon'] = $no_hp_form;
                }

                $stmtTrans = $pdo->prepare("INSERT INTO transaksi (" . implode(', ', $trxCols) . ") VALUES (" . implode(', ', $trxVals) . ")");
                $stmtTrans->execute($trxParams);
                $id_transaksi_baru = $pdo->lastInsertId();

                // Kosongkan keranjang setelah transaksi berhasil dibuat
                $stmtClear = $pdo->prepare("DELETE FROM keranjang WHERE {$col_user} = :user");
                $stmtClear->execute(['user' => $user_id]);

                header("Location: pembayaran.php?id_transaksi=" . $id_transaksi_baru);
                exit();
            } else {
                $error_checkout = "Keranjang Anda kosong! Silakan pilih layanan terlebih dahulu.";
            }
        } catch (PDOException $e) {
            $error_checkout = "Gagal checkout: " . $e->getMessage();
        }
    }
}

// Ambil item keranjang untuk ditampilkan di tabel
$items_tampil = [];
$total_biaya_tampil = 0;
$total_berat_tampil = 0;
try {
    if (!empty($cols_k)) {
        $stmtT = $pdo->prepare("SELECT k.*, p.nama_produk, p.harga FROM keranjang k JOIN produk p ON k.{$col_produk} = p.{$col_p_id} WHERE k.{$col_user} = :user");
        $stmtT->execute(['user' => $user_id]);
        $items_tampil = $stmtT->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items_tampil as $it) {
            $jb = getJumlahDanBeratItem($it, $cols_k);
            $total_biaya_tampil += ((float)$it['harga'] * $jb['faktor']);
            $total_berat_tampil += (float)$jb['berat'];
        }
    }
} catch (PDOException $e) {
    $items_tampil = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Belanja - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: radial-gradient(circle at top left, #e0f2fe 0%, #f5f3ff 45%, #ecfdf5 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #0f172a;
        }
        .navbar-custom {
            background: linear-gradient(90deg, #0f172a 0%, #1d4ed8 60%, #0d9488 100%);
        }
        .hero-keranjang {
            background: linear-gradient(135deg, #2563eb 0%, #7c3aed 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 26px 30px;
            box-shadow: 0 16px 32px -12px rgba(37, 99, 235, 0.45);
            position: relative;
            overflow: hidden;
        }
        .hero-keranjang::after {
            content: "";
            position: absolute;
            right: -40px;
            top: -40px;
            width: 170px;
            height: 170px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.14);
            pointer-events: none;
        }
        .card-keranjang {
            border-radius: 20px;
            border: 1px solid #dbeafe;
            box-shadow: 0 14px 30px -10px rgba(30, 41, 59, 0.12);
            background: #ffffff;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .box-tambah-layanan {
            background: linear-gradient(120deg, #eff6ff 0%, #f5f3ff 50%, #ecfdf5 100%);
            border: 1.5px solid #93c5fd;
            border-left: 5px solid #2563eb;
            border-radius: 16px;
            padding: 18px 20px;
        }
        .table-keranjang thead th {
            background: linear-gradient(180deg, #dbeafe 0%, #c7d2fe 100%);
            color: #1e3a8a;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 2px solid #818cf8;
            white-space: nowrap;
            padding: 13px 14px;
        }
        .table-keranjang tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .table-keranjang tbody tr:hover {
            background-color: #eef2ff;
        }
        .badge-no {
            background: linear-gradient(135deg, #2563eb 0%, #6366f1 100%);
            color: #ffffff;
            font-weight: 700;
            width: 28px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
        }
        .badge-layanan {
            background-color: #ede9fe;
            color: #5b21b6;
            border: 1px solid #ddd6fe;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 8px;
            display: inline-block;
        }
        .badge-harga {
            background-color: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .badge-jml {
            background-color: #e0f2fe;
            color: #0369a1;
            border: 1px solid #bae6fd;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .badge-berat {
            background-color: #ccfbf1;
            color: #0f766e;
            border: 1px solid #99f6e4;
            font-weight: 700;
            padding: 5px 10px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .badge-subtotal {
            background-color: #dcfce7;
            color: #15803d;
            border: 1px solid #86efac;
            font-weight: 700;
            padding: 5px 11px;
            border-radius: 8px;
            white-space: nowrap;
        }
        .total-strip {
            background: linear-gradient(90deg, #dcfce7 0%, #e0f2fe 50%, #ede9fe 100%);
            border-top: 2px solid #6366f1;
        }
        .form-kontak-box {
            background: linear-gradient(135deg, #f0f9ff 0%, #fdf4ff 50%, #f0fdfa 100%);
            border: 1.5px solid #a5f3fc;
            border-left: 5px solid #0d9488;
            border-radius: 16px;
            padding: 20px;
        }
        .btn-checkout-glow {
            background: linear-gradient(135deg, #16a34a 0%, #0d9488 100%);
            border: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .btn-checkout-glow:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px -6px rgba(13, 148, 136, 0.55) !important;
        }
        @media (max-width: 576px) {
            .hero-keranjang {
                padding: 20px;
                border-radius: 16px;
            }
            .card-keranjang {
                padding: 16px !important;
                border-radius: 16px;
            }
            .box-tambah-layanan,
            .form-kontak-box {
                padding: 14px;
                border-radius: 14px;
            }
            .btn-aksi-group {
                display: flex;
                flex-direction: column;
                gap: 8px;
                width: 100%;
            }
            .btn-aksi-group .btn {
                width: 100%;
                margin-right: 0 !important;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">🏢 ACS Laundry</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navKeranjang">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navKeranjang">
                <div class="navbar-nav ms-auto">
                    <a class="nav-link" href="index.php">Beranda</a>
                    <a class="nav-link" href="produk.php">Layanan</a>
                    <a class="nav-link active fw-semibold" href="keranjang.php">Keranjang</a>
                    <a class="nav-link" href="riwayat.php">Lacak Status Cucian</a>
                    <a class="nav-link text-warning fw-semibold" href="../logout.php">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <div class="hero-keranjang mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge bg-white text-primary fw-bold mb-2 px-3 py-1 rounded-pill shadow-sm">
                    <i class="fas fa-shopping-basket me-1"></i> Ringkasan Pesanan
                </span>
                <h2 class="fw-bold mb-1">🛒 Keranjang Belanja Anda</h2>
                <p class="mb-0 text-white-50">Periksa kembali layanan, jumlah, berat, serta estimasi pembayaran sebelum checkout.</p>
            </div>
            <a href="produk.php" class="btn btn-light text-primary fw-bold px-3 py-2 rounded-3 shadow-sm">
                <i class="fas fa-plus-circle me-1"></i> Katalog Layanan
            </a>
        </div>

        <?= $pesan_keranjang; ?>

        <?php if (!empty($error_checkout)): ?>
            <div class="alert alert-danger border-0 shadow-sm rounded-3">
                <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error_checkout); ?>
            </div>
        <?php endif; ?>

        <div class="card card-keranjang bg-white p-4">
            <!-- FORM TAMBAH LAYANAN LANGSUNG DI KERANJANG (JUMLAH & BERAT TERPISAH) -->
            <?php if (!empty($daftar_produk_pilihan)): ?>
            <div class="box-tambah-layanan mb-4">
                <h6 class="fw-bold text-primary mb-2"><i class="fas fa-plus-circle me-1"></i>Tambah Layanan ke Keranjang</h6>
                <form method="POST" class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold text-secondary mb-1">Pilih Layanan</label>
                        <select name="id_produk" class="form-select form-select-sm" required>
                            <?php foreach ($daftar_produk_pilihan as $dp): ?>
                                <?php
                                    $dpId = $dp[$col_p_id] ?? ($dp['id'] ?? ($dp['id_produk'] ?? 1));
                                    $dpNama = $dp[$col_p_nama] ?? ($dp['nama_produk'] ?? ($dp['nama'] ?? 'Layanan'));
                                    $dpHarga = (float)($dp['harga'] ?? 0);
                                    $dpSatuan = getSatuanLayananKeranjang((string)$dpNama, (string)($dp['kategori'] ?? $dp['satuan'] ?? ''));
                                ?>
                                <option value="<?= htmlspecialchars((string)$dpId); ?>">
                                    <?= htmlspecialchars($dpNama); ?> (Rp <?= number_format($dpHarga, 0, ',', '.'); ?> / <?= htmlspecialchars($dpSatuan); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold text-secondary mb-1">Jumlah</label>
                        <input type="number" name="jumlah_baru" class="form-control form-control-sm" min="1" step="1" value="1" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold text-secondary mb-1">Berat (Kg)</label>
                        <input type="number" name="berat_baru" class="form-control form-control-sm" min="0.5" step="0.5" value="1" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" name="tambah_layanan_keranjang" class="btn btn-primary btn-sm w-100 fw-semibold">
                            <i class="fas fa-plus me-1"></i> Tambah
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <div class="table-responsive mb-4">
                <table class="table table-hover align-middle mb-0 table-keranjang">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Layanan</th>
                            <th>Harga</th>
                            <th>Jumlah</th>
                            <th>Berat</th>
                            <th>Subtotal</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items_tampil)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Keranjang masih kosong. Silakan pilih layanan terlebih dahulu.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($items_tampil as $idx => $item):
                                $jb = getJumlahDanBeratItem($item, $cols_k ?? []);
                                $hargaSatuan = (float)($item['harga'] ?? 0);
                                $subtotalItem = $hargaSatuan * $jb['faktor'];
                                $rowPkVal = ($col_k_pk !== '' && isset($item[$col_k_pk])) ? (int)$item[$col_k_pk] : 0;
                                $prodIdVal = (int)($item[$col_produk] ?? ($item['id_produk'] ?? ($item['produk_id'] ?? 0)));
                            ?>
                            <tr>
                                <td><span class="badge-no"><?= $idx + 1; ?></span></td>
                                <td><span class="badge-layanan"><?= htmlspecialchars($item['nama_produk'] ?? 'Layanan'); ?></span></td>
                                <td><span class="badge-harga">Rp <?= number_format($hargaSatuan, 0, ',', '.'); ?> <small class="fw-semibold">/ <?= htmlspecialchars($jb['satuan']); ?></small></span></td>
                                <td><span class="badge-jml"><?= htmlspecialchars((string)$jb['jumlah'] . ' ' . $jb['satuan']); ?></span></td>
                                <td><span class="badge-berat"><?= htmlspecialchars((string)$jb['berat']); ?> Kg</span></td>
                                <td><span class="badge-subtotal">Rp <?= number_format($subtotalItem, 0, ',', '.'); ?></span></td>
                                <td class="text-center">
                                    <div class="d-inline-flex align-items-center gap-1 btn-aksi-group">
                                        <form method="POST" class="d-inline-flex align-items-center gap-1">
                                            <input type="hidden" name="id_item_keranjang" value="<?= $rowPkVal; ?>">
                                            <input type="hidden" name="id_produk_item" value="<?= $prodIdVal; ?>">
                                            <input type="number" name="jumlah_edit" class="form-control form-control-sm" style="width: 62px;" min="1" step="1" value="<?= htmlspecialchars((string)$jb['jumlah']); ?>" title="Jumlah (<?= htmlspecialchars($jb['satuan']); ?>)">
                                            <input type="number" name="berat_edit" class="form-control form-control-sm" style="width: 72px;" min="0.5" step="0.5" value="<?= htmlspecialchars((string)$jb['berat']); ?>" title="Berat (Kg)">
                                            <button type="submit" name="edit_item_keranjang" class="btn btn-sm btn-outline-primary" title="Simpan Perubahan">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <a href="keranjang.php?hapus=<?= $rowPkVal; ?>&produk=<?= $prodIdVal; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus item ini dari keranjang?');" title="Hapus">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="total-strip">
                            <td colspan="4" class="fw-bold text-end">Total Berat: <span class="badge-berat"><?= htmlspecialchars((string)$total_berat_tampil); ?> Kg</span></td>
                            <td colspan="3" class="fw-bold text-end">Total Estimasi: <span class="badge-subtotal fs-6">Rp <?= number_format($total_biaya_tampil, 0, ',', '.'); ?></span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- FORM KONTAK & CHECKOUT -->
            <form method="POST" class="form-kontak-box">
                <h6 class="fw-bold mb-3" style="color: #0f766e;"><i class="fas fa-address-card me-1"></i>Informasi Data Customer</h6>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nomor HP / WhatsApp</label>
                        <input type="text" name="no_hp" class="form-control" value="<?= htmlspecialchars($no_hp_form); ?>" placeholder="Contoh: 081234567890" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Alamat Lengkap</label>
                        <input type="text" name="alamat" class="form-control" value="<?= htmlspecialchars($alamat_form); ?>" placeholder="Masukkan alamat penjemputan/pengantaran" required>
                    </div>
                </div>
                <div class="d-flex justify-content-end">
                    <button type="submit" name="checkout" class="btn btn-success btn-checkout-glow text-white fw-bold px-4 py-2 rounded-3 shadow-sm">
                        <i class="fas fa-credit-card me-2"></i>Lanjut ke Pembayaran
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>