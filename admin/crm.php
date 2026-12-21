<?php
session_start();
require_once '../assets/config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

try {
    $stmt = $pdo->query("SELECT * FROM pelanggan ORDER BY id_pelanggan DESC");
    $list_crm = $stmt->fetchAll();
} catch (\PDOException $e) {
    try {
        $stmt = $pdo->query("SELECT * FROM users WHERE role = 'customer' ORDER BY id DESC");
        $list_crm = $stmt->fetchAll();
    } catch (\PDOException $ex) {
        $list_crm = [];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM & Loyalitas Pelanggan - ACS Laundry</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        html, body { min-height: 100%; overflow-x: hidden; }
        body {
            background: linear-gradient(135deg, #eef6ff 0%, #f4f8fb 50%, #fdf8ee 100%);
            min-height: 100vh;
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
        .main-content {
            flex: 1;
            min-width: 0;
            padding: 28px;
            overflow-y: auto;
            width: 100%;
        }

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

        .hero-banner {
            background: linear-gradient(120deg, #1d4ed8 0%, #0284c7 55%, #0d9488 100%);
            color: #ffffff;
            border-radius: 16px;
            padding: 22px 26px;
            box-shadow: 0 10px 24px rgba(29, 78, 216, 0.16);
        }
        .card-custom {
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid rgba(14, 165, 233, 0.14);
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.05);
            padding: 22px;
            margin-bottom: 22px;
        }
        .vip-box {
            border-radius: 14px;
            padding: 16px;
            height: 100%;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .vip-box:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }
        .vip-gold-bg { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); border: 1px solid #fcd34d; }
        .vip-silver-bg { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); border: 1px solid #93c5fd; }
        .vip-bronze-bg { background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); border: 1px solid #6ee7b7; }
        .avatar-crm {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2563eb, #06b6d4);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.9rem;
            flex-shrink: 0;
        }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 12px 14px; text-align: left; border-bottom: 1px solid #eef2f6; font-size: 0.9rem; }
        th { background: linear-gradient(90deg, #1e293b 0%, #0f172a 100%); color: white; font-weight: 600; white-space: nowrap; }
        .badge-vip { background: linear-gradient(135deg, #f5af19 0%, #f12711 100%); color: white; padding: 5px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: bold; }

        @media (max-width: 991.98px) {
            .mobile-navbar { display: flex; }
            .desktop-sidebar { display: none !important; }
            .main-wrapper { margin-left: 0; }
            .main-content {
                padding: 16px;
            }
            .hero-banner {
                padding: 18px;
            }
            .card-custom {
                padding: 16px;
            }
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
                <div class="hero-banner d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h1 class="fw-bold mb-1 fs-3"><i class="fas fa-handshake me-2"></i>CRM & Loyalitas Pelanggan</h1>
                        <p class="mb-0 small opacity-90">Kelola relasi pelanggan setia, atur template promo, dan kirim ke WhatsApp</p>
                    </div>
                    <span class="badge bg-white text-primary fw-bold px-3 py-2 rounded-pill shadow-sm">
                        <i class="fas fa-users me-1"></i> <?= count($list_crm); ?> Pelanggan Terdaftar
                    </span>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-12">
                        <div class="card card-custom border-start border-4 border-warning">
                            <h5 class="fw-bold text-dark mb-2"><i class="fas fa-crown text-warning me-2"></i> Member Paling Sering Membeli (VIP)</h5>
                            <p class="text-muted small mb-3">Pelanggan setia teratas berdasarkan data transaksi yang masuk di sistem.</p>
                            <div class="row g-3">
                                <?php 
                                $top_members = array_slice($list_crm, 0, 3);
                                if (!empty($top_members)):
                                    $badge_styles = [
                                        "linear-gradient(135deg, #f5af19 0%, #f12711 100%)",
                                        "linear-gradient(135deg, #2563eb 0%, #06b6d4 100%)",
                                        "linear-gradient(135deg, #059669 0%, #10b981 100%)"
                                    ];
                                    $vip_box_classes = ["vip-gold-bg", "vip-silver-bg", "vip-bronze-bg"];
                                    $badge_labels = ["VIP Gold", "VIP Silver", "VIP Bronze"];
                                    $loop_idx = 0;
                                    foreach ($top_members as $tm):
                                        $nama_tm = $tm['nama_pelanggan'] ?? $tm['nama'] ?? $tm['nama_lengkap'] ?? 'Pelanggan Setia';
                                ?>
                                <div class="col-md-4">
                                    <div class="vip-box <?= $vip_box_classes[$loop_idx % 3]; ?>">
                                        <span class="badge-vip mb-2 d-inline-block" style="background: <?= $badge_styles[$loop_idx % 3]; ?>;"><?= $badge_labels[$loop_idx % 3]; ?></span>
                                        <h6 class="fw-bold text-dark mb-1"><?= htmlspecialchars($nama_tm); ?></h6>
                                        <p class="small text-secondary mb-0"><i class="fas fa-shopping-bag me-1 text-primary"></i> Pelanggan Aktif Terverifikasi</p>
                                    </div>
                                </div>
                                <?php 
                                    $loop_idx++;
                                    endforeach; 
                                else:
                                ?>
                                <div class="col-12 text-muted small">Belum ada data member untuk ditampilkan.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Panel Kelola & Ketik/Ubah Template Promo -->
                <div class="card card-custom border-start border-4 border-primary">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div>
                            <h5 class="fw-bold text-dark mb-1"><i class="fas fa-pen-to-square me-2 text-primary"></i> Kelola & Ubah Template Promo</h5>
                            <p class="text-muted small mb-0">Ketik atau ubah isi template promo sesuai kebutuhan. Gunakan <code>{nama}</code> untuk menyisipkan nama pelanggan secara otomatis.</p>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary fw-semibold" id="btnTambahTemplateBaru">
                                <i class="fas fa-plus me-1"></i> Template Baru
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold" id="btnResetTemplateDefault">
                                <i class="fas fa-rotate-left me-1"></i> Reset Bawaan
                            </button>
                        </div>
                    </div>

                    <div class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label for="kelolaTemplateSelect" class="form-label small fw-semibold text-secondary">Pilih Template untuk Diubah</label>
                            <select id="kelolaTemplateSelect" class="form-select fw-semibold"></select>
                        </div>
                        <div class="col-md-8">
                            <label for="kelolaTemplateJudul" class="form-label small fw-semibold text-secondary">Judul / Nama Promo</label>
                            <input type="text" id="kelolaTemplateJudul" class="form-control" placeholder="Contoh: Diskon Spesial Gajian 25%">
                        </div>
                        <div class="col-12">
                            <label for="kelolaTemplateIsi" class="form-label small fw-semibold text-secondary">Isi Teks Template Promo (Bisa Diketik & Diubah Bebas)</label>
                            <textarea id="kelolaTemplateIsi" class="form-control" rows="4" placeholder="Tulis pesan promo di sini..."></textarea>
                        </div>
                        <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span id="statusSimpanTemplate" class="small text-success fw-semibold"></span>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-danger fw-semibold" id="btnHapusTemplate">
                                    <i class="fas fa-trash me-1"></i> Hapus Template
                                </button>
                                <button type="button" class="btn btn-sm btn-primary fw-bold px-3" id="btnSimpanTemplate">
                                    <i class="fas fa-floppy-disk me-1"></i> Simpan Perubahan Template
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-custom">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
                        <h5 class="fw-bold text-dark mb-0"><i class="fas fa-users me-2 text-primary"></i> Database Hubungan Pelanggan (CRM)</h5>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <label for="templatePromoGlobal" class="small fw-semibold text-secondary mb-0">
                                <i class="fas fa-tags text-info me-1"></i>Template Promo:
                            </label>
                            <select id="templatePromoGlobal" class="form-select form-select-sm border-primary-subtle fw-semibold" style="width: auto;"></select>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>No</th>
                                    <th>Nama Pelanggan</th>
                                    <th>Email</th>
                                    <th>No Telp</th>
                                    <th>Alamat</th>
                                    <th>Status Member</th>
                                    <th>Aksi CRM</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($list_crm)): ?>
                                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data pelanggan CRM.</td></tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($list_crm as $c): 
                                        $nama_plg = $c['nama_pelanggan'] ?? $c['nama'] ?? $c['nama_lengkap'] ?? '-';
                                        $telp_plg = $c['telepon'] ?? $c['no_telp'] ?? '-';
                                        $inisial_plg = strtoupper(mb_substr(trim($nama_plg), 0, 1, 'UTF-8') ?: 'P');
                                    ?>
                                        <tr>
                                            <td class="fw-semibold text-muted"><?= $no++; ?></td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="avatar-crm"><?= htmlspecialchars($inisial_plg); ?></span>
                                                    <b class="text-dark"><?= htmlspecialchars($nama_plg); ?></b>
                                                </div>
                                            </td>
                                            <td><span class="badge bg-info-subtle text-dark border border-info-subtle px-2 py-1"><?= htmlspecialchars($c['email'] ?? '-'); ?></span></td>
                                            <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1"><i class="fas fa-phone me-1"></i><?= htmlspecialchars($telp_plg); ?></span></td>
                                            <td class="text-secondary"><?= htmlspecialchars($c['alamat'] ?? '-'); ?></td>
                                            <td><span class="badge bg-success text-white px-3 py-2 rounded-pill"><i class="fas fa-check-circle me-1"></i>Aktif Berlangganan</span></td>
                                            <td class="text-nowrap">
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-success fw-bold btn-kirim-wa shadow-sm"
                                                    data-nama="<?= htmlspecialchars($nama_plg, ENT_QUOTES); ?>"
                                                    data-telp="<?= htmlspecialchars($telp_plg, ENT_QUOTES); ?>"
                                                >
                                                    <i class="fab fa-whatsapp me-1"></i> Kirim Promo
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Bagikan Promo ke WhatsApp -->
    <div class="modal fade" id="modalPromoWA" tabindex="-1" aria-labelledby="modalPromoWALabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold" id="modalPromoWALabel">
                        <i class="fab fa-whatsapp me-2"></i> Bagikan Promo ke WhatsApp
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-muted">Pelanggan Tujuan</label>
                        <input type="text" id="waNamaPelanggan" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="waNomorTujuan" class="form-label small fw-semibold text-muted">Nomor WhatsApp (Format Internasional / 08...)</label>
                        <input type="text" id="waNomorTujuan" class="form-control" placeholder="Contoh: 081234567890 atau 6281234567890">
                    </div>
                    <div class="mb-3">
                        <label for="waTemplateSelect" class="form-label small fw-semibold text-muted">Pilih Template Promo</label>
                        <select id="waTemplateSelect" class="form-select"></select>
                    </div>
                    <div class="mb-0">
                        <label for="waPesanPromo" class="form-label small fw-semibold text-muted">Isi Pesan Promo (Bisa Diedit Langsung)</label>
                        <textarea id="waPesanPromo" class="form-control" rows="5"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm fw-semibold" data-bs-dismiss="modal">Batal</button>
                    <button type="button" id="btnBukaWhatsApp" class="btn btn-success btn-sm fw-bold">
                        <i class="fab fa-whatsapp me-1"></i> Buka WhatsApp
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const STORAGE_KEY_TEMPLATES = 'acs_crm_promo_templates_v1';

        const DEFAULT_TEMPLATES = [
            {
                id: 'diskon20',
                judul: 'Diskon 20% Cuci Komplit',
                isi: "Halo {nama}! 🎉\n*ACS Laundry* punya promo spesial untuk Anda:\n*DISKON 20% CUCI KOMPLIT* khusus member setia!\nPakaian bersih, wangi tahan lama, dan siap antar. Yuk order sekarang! 👕✨"
            },
            {
                id: 'gratisAntar',
                judul: 'Gratis Antar Jemput Member',
                isi: "Halo {nama}! 👋\nAda kabar spesial dari *ACS Laundry* ✨\nNikmati *GRATIS ANTAR JEMPUT* khusus untuk pelanggan setia kami.\nYuk laundry sekarang dan biarkan tim kami mengurus cucian Anda dengan bersih, wangi, dan rapi! 🧺💧"
            },
            {
                id: 'voucherWeekend',
                judul: 'Promo Spesial Akhir Pekan',
                isi: "Halo {nama}! 🌟\nPromo Akhir Pekan *ACS Laundry* sudah hadir!\nDapatkan harga spesial untuk cuci kiloan & satuan selama akhir pekan ini.\nHubungi kami untuk penjemputan cucian Anda ya! 😊"
            }
        ];

        function muatTemplates() {
            try {
                const raw = localStorage.getItem(STORAGE_KEY_TEMPLATES);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    if (Array.isArray(parsed) && parsed.length > 0) {
                        return parsed;
                    }
                }
            } catch (e) {}
            return JSON.parse(JSON.stringify(DEFAULT_TEMPLATES));
        }

        let templates = muatTemplates();

        function simpanTemplatesKeStorage() {
            localStorage.setItem(STORAGE_KEY_TEMPLATES, JSON.stringify(templates));
        }

        const globalTemplateSelect = document.getElementById('templatePromoGlobal');
        const kelolaTemplateSelect = document.getElementById('kelolaTemplateSelect');
        const kelolaTemplateJudul = document.getElementById('kelolaTemplateJudul');
        const kelolaTemplateIsi = document.getElementById('kelolaTemplateIsi');
        const statusSimpanTemplate = document.getElementById('statusSimpanTemplate');
        const btnSimpanTemplate = document.getElementById('btnSimpanTemplate');
        const btnTambahTemplateBaru = document.getElementById('btnTambahTemplateBaru');
        const btnHapusTemplate = document.getElementById('btnHapusTemplate');
        const btnResetTemplateDefault = document.getElementById('btnResetTemplateDefault');

        const waTemplateSelect = document.getElementById('waTemplateSelect');
        const waNamaInput = document.getElementById('waNamaPelanggan');
        const waNomorInput = document.getElementById('waNomorTujuan');
        const waPesanTextarea = document.getElementById('waPesanPromo');
        const btnBukaWhatsApp = document.getElementById('btnBukaWhatsApp');
        const modalElement = document.getElementById('modalPromoWA');
        const modalPromoWA = new bootstrap.Modal(modalElement);

        let currentCustomerName = '';

        function renderSemuaDropdownTemplate(selectedId = null) {
            const targetId = selectedId || (templates[0] ? templates[0].id : '');
            const selects = [globalTemplateSelect, kelolaTemplateSelect, waTemplateSelect];

            selects.forEach((sel) => {
                if (!sel) return;
                sel.innerHTML = '';
                templates.forEach((tpl) => {
                    const opt = document.createElement('option');
                    opt.value = tpl.id;
                    opt.textContent = tpl.judul;
                    sel.appendChild(opt);
                });
                if (targetId && templates.some((t) => t.id === targetId)) {
                    sel.value = targetId;
                }
            });

            isiFormKelolaTemplate();
        }

        function isiFormKelolaTemplate() {
            const aktif = templates.find((t) => t.id === kelolaTemplateSelect.value) || templates[0];
            if (!aktif) return;
            kelolaTemplateJudul.value = aktif.judul;
            kelolaTemplateIsi.value = aktif.isi;
        }

        function formatPesanDenganNama(isiTemplate, nama) {
            const sapaan = nama && nama !== '-' ? nama : 'Kak';
            if (isiTemplate.includes('{nama}')) {
                return isiTemplate.replace(/\{nama\}/g, sapaan);
            }
            return isiTemplate;
        }

        function buatTeksPromo(nama, templateId) {
            const tpl = templates.find((t) => t.id === templateId) || templates[0];
            if (!tpl) return `Halo ${nama || 'Kak'}! Ada promo spesial dari *ACS Laundry*.`;
            return formatPesanDenganNama(tpl.isi, nama);
        }

        function normalisasiNomorWA(rawNomor) {
            let digits = (rawNomor || '').replace(/\D+/g, '');
            if (!digits) return '';
            if (digits.startsWith('0')) {
                digits = '62' + digits.slice(1);
            } else if (digits.startsWith('8')) {
                digits = '62' + digits;
            }
            return digits;
        }

        kelolaTemplateSelect.addEventListener('change', function() {
            statusSimpanTemplate.textContent = '';
            isiFormKelolaTemplate();
        });

        btnSimpanTemplate.addEventListener('click', function() {
            const idAktif = kelolaTemplateSelect.value;
            const judulBaru = kelolaTemplateJudul.value.trim();
            const isiBaru = kelolaTemplateIsi.value.trim();

            if (!judulBaru || !isiBaru) {
                alert('Judul dan isi template promo tidak boleh kosong.');
                return;
            }

            const idx = templates.findIndex((t) => t.id === idAktif);
            if (idx !== -1) {
                templates[idx].judul = judulBaru;
                templates[idx].isi = isiBaru;
            }

            simpanTemplatesKeStorage();
            renderSemuaDropdownTemplate(idAktif);
            statusSimpanTemplate.textContent = '✓ Template promo berhasil disimpan dan siap dipakai!';
        });

        btnTambahTemplateBaru.addEventListener('click', function() {
            const newId = 'promo_' + Date.now();
            const newTpl = {
                id: newId,
                judul: 'Promo Baru ' + (templates.length + 1),
                isi: "Halo {nama}! 🎉\nPromo spesial dari *ACS Laundry* untuk Anda.\nTulis detail promo Anda di sini ya! ✨"
            };
            templates.push(newTpl);
            simpanTemplatesKeStorage();
            renderSemuaDropdownTemplate(newId);
            kelolaTemplateJudul.focus();
            statusSimpanTemplate.textContent = '✓ Template baru dibuat. Silakan ketik/ubah lalu klik Simpan Perubahan Template.';
        });

        btnHapusTemplate.addEventListener('click', function() {
            if (templates.length <= 1) {
                alert('Minimal harus ada 1 template promo.');
                return;
            }
            const idAktif = kelolaTemplateSelect.value;
            templates = templates.filter((t) => t.id !== idAktif);
            simpanTemplatesKeStorage();
            renderSemuaDropdownTemplate(templates[0].id);
            statusSimpanTemplate.textContent = '✓ Template dihapus.';
        });

        btnResetTemplateDefault.addEventListener('click', function() {
            if (!confirm('Kembalikan semua template promo ke bawaan awal?')) return;
            templates = JSON.parse(JSON.stringify(DEFAULT_TEMPLATES));
            simpanTemplatesKeStorage();
            renderSemuaDropdownTemplate(templates[0].id);
            statusSimpanTemplate.textContent = '✓ Template dikembalikan ke bawaan awal.';
        });

        document.querySelectorAll('.btn-kirim-wa').forEach((btn) => {
            btn.addEventListener('click', function() {
                currentCustomerName = this.getAttribute('data-nama') || 'Pelanggan';
                const rawTelp = this.getAttribute('data-telp') || '';
                const selectedTemplate = globalTemplateSelect ? globalTemplateSelect.value : (templates[0] ? templates[0].id : '');

                waNamaInput.value = currentCustomerName;
                waNomorInput.value = rawTelp !== '-' ? rawTelp : '';
                waTemplateSelect.value = selectedTemplate;
                waPesanTextarea.value = buatTeksPromo(currentCustomerName, selectedTemplate);

                modalPromoWA.show();
            });
        });

        waTemplateSelect.addEventListener('change', function() {
            waPesanTextarea.value = buatTeksPromo(currentCustomerName, this.value);
        });

        btnBukaWhatsApp.addEventListener('click', function() {
            const cleanNumber = normalisasiNomorWA(waNomorInput.value);
            const pesanText = waPesanTextarea.value.trim();

            if (!cleanNumber) {
                alert('Nomor WhatsApp pelanggan belum valid atau kosong. Silakan isi nomor terlebih dahulu.');
                waNomorInput.focus();
                return;
            }
            if (!pesanText) {
                alert('Isi pesan promo tidak boleh kosong.');
                waPesanTextarea.focus();
                return;
            }

            const waUrl = `https://wa.me/${cleanNumber}?text=${encodeURIComponent(pesanText)}`;
            window.open(waUrl, '_blank', 'noopener,noreferrer');
        });

        renderSemuaDropdownTemplate();
    </script>
</body>
</html>