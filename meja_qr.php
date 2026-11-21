<?php
session_start();
include 'koneksi.php';
include 'komponen_ui.php';

$flash_msg = '';
$flash_type = 'success';

// 1. Tambah Meja Baru
if (isset($_POST['tambah_meja'])) {
    $kode_raw  = strtoupper(trim($_POST['kode_meja'] ?? ''));
    $kode_meja = preg_replace('/[^A-Z0-9_-]/', '', str_replace(' ', '-', $kode_raw));
    $nama_meja = trim($_POST['nama_meja'] ?? '');
    $kapasitas = max(1, (int)($_POST['kapasitas'] ?? 4));
    $area      = trim($_POST['area'] ?? 'Indoor');

    if ($kode_meja === '' || $nama_meja === '') {
        $flash_msg = 'Kode meja dan nama meja wajib diisi.';
        $flash_type = 'danger';
    } else {
        $km_esc = mysqli_real_escape_string($koneksi, $kode_meja);
        $nm_esc = mysqli_real_escape_string($koneksi, $nama_meja);
        $ar_esc = mysqli_real_escape_string($koneksi, $area);

        $cek = mysqli_query($koneksi, "SELECT id_meja FROM meja WHERE UPPER(kode_meja) = UPPER('$km_esc') LIMIT 1");
        if ($cek && mysqli_num_rows($cek) > 0) {
            $flash_msg = "Kode meja '$kode_meja' sudah digunakan. Silakan gunakan kode lain.";
            $flash_type = 'danger';
        } else {
            mysqli_query($koneksi, "INSERT INTO meja (kode_meja, nama_meja, kapasitas, area, status_meja) VALUES ('$km_esc', '$nm_esc', $kapasitas, '$ar_esc', 'aktif')");
            header("Location: meja_qr.php?msg=added");
            exit;
        }
    }
}

// 2. Edit Meja
if (isset($_POST['edit_meja'])) {
    $id_meja   = (int)($_POST['id_meja'] ?? 0);
    $kode_raw  = strtoupper(trim($_POST['kode_meja'] ?? ''));
    $kode_meja = preg_replace('/[^A-Z0-9_-]/', '', str_replace(' ', '-', $kode_raw));
    $nama_meja = trim($_POST['nama_meja'] ?? '');
    $kapasitas = max(1, (int)($_POST['kapasitas'] ?? 4));
    $area      = trim($_POST['area'] ?? 'Indoor');
    $status    = ($_POST['status_meja'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';

    if ($id_meja > 0 && $kode_meja !== '' && $nama_meja !== '') {
        $km_esc = mysqli_real_escape_string($koneksi, $kode_meja);
        $nm_esc = mysqli_real_escape_string($koneksi, $nama_meja);
        $ar_esc = mysqli_real_escape_string($koneksi, $area);
        $cek = mysqli_query($koneksi, "SELECT id_meja FROM meja WHERE UPPER(kode_meja) = UPPER('$km_esc') AND id_meja != $id_meja LIMIT 1");
        if ($cek && mysqli_num_rows($cek) > 0) {
            $flash_msg = "Kode meja '$kode_meja' sudah digunakan oleh meja lain.";
            $flash_type = 'danger';
        } else {
            mysqli_query($koneksi, "UPDATE meja SET kode_meja = '$km_esc', nama_meja = '$nm_esc', kapasitas = $kapasitas, area = '$ar_esc', status_meja = '$status' WHERE id_meja = $id_meja");
            header("Location: meja_qr.php?msg=updated");
            exit;
        }
    }
}

// 3. Toggle Status Aktif/Nonaktif
if (isset($_GET['toggle_status'])) {
    $id_t = (int)$_GET['toggle_status'];
    if ($id_t > 0) {
        mysqli_query($koneksi, "UPDATE meja SET status_meja = IF(status_meja = 'aktif', 'nonaktif', 'aktif') WHERE id_meja = $id_t");
    }
    header("Location: meja_qr.php?msg=toggled");
    exit;
}

// 4. Hapus Meja
if (isset($_GET['hapus_meja'])) {
    $id_h = (int)$_GET['hapus_meja'];
    if ($id_h > 0) {
        mysqli_query($koneksi, "DELETE FROM meja WHERE id_meja = $id_h");
    }
    header("Location: meja_qr.php?msg=deleted");
    exit;
}

if (isset($_GET['msg'])) {
    $map_msg = [
        'added'   => 'Meja baru & QR Code berhasil dibuat!',
        'updated' => 'Data meja berhasil diperbarui!',
        'toggled' => 'Status aktif meja berhasil diubah!',
        'deleted' => 'Data meja berhasil dihapus!'
    ];
    if (isset($map_msg[$_GET['msg']])) {
        $flash_msg = $map_msg[$_GET['msg']];
        $flash_type = 'success';
    }
}

// Fetch semua data meja
$meja_list = kopi_iye_get_meja_list($koneksi, false);
$total_meja = count($meja_list);
$meja_aktif_cnt = 0;
foreach ($meja_list as $mj) {
    if ($mj['status_meja'] === 'aktif') $meja_aktif_cnt++;
}

// Deteksi meja yang sedang memiliki pesanan aktif (status_closing = 'open')
$occupied_names = [];
$occupied_ids = [];
$q_occ = @mysqli_query($koneksi, "SELECT DISTINCT id_meja, no_meja FROM pesanan WHERE status_closing = 'open'");
if ($q_occ) {
    while ($oc = mysqli_fetch_assoc($q_occ)) {
        if (!empty($oc['id_meja'])) {
            $occupied_ids[(int)$oc['id_meja']] = true;
        }
        $nm_raw = strtolower(trim((string)($oc['no_meja'] ?? '')));
        if ($nm_raw !== '') {
            $occupied_names[] = $nm_raw;
        }
    }
}

$meja_terisi_cnt = 0;
foreach ($meja_list as &$mj) {
    $is_occ = isset($occupied_ids[(int)$mj['id_meja']]);
    if (!$is_occ) {
        $target_low = strtolower($mj['nama_meja']);
        foreach ($occupied_names as $on) {
            if (strpos($on, $target_low) === 0) {
                $is_occ = true;
                break;
            }
        }
    }
    $mj['is_occupied'] = $is_occ;
    if ($is_occ) $meja_terisi_cnt++;
}
unset($mj);

// Saran kode & nama meja berikutnya
$next_num = $total_meja + 1;
$next_pad = str_pad((string)$next_num, 2, '0', STR_PAD_LEFT);
$suggest_kode = "MEJA-" . $next_pad;
$suggest_nama = "Meja " . $next_pad;

$default_base_url = kopi_iye_base_url();
$open_orders_count = kopi_iye_get_open_count($koneksi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOPI IYE — Master Meja &amp; QR Menu Self-Order</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
</head>
<body>

<div class="app-shell">
    <!-- Left Sidebar -->
    <?php kopi_iye_sidebar('meja_qr', $open_orders_count); ?>

    <!-- Main Workspace -->
    <div class="app-main">
        <?php
        $extra_print_btn = '
            <button type="button" class="btn btn-sm fw-bold rounded-3 px-3 py-1 d-inline-flex align-items-center gap-2 text-white" style="background: var(--brand-red); font-size: 0.78rem;" onclick="printAllQrCards()">
                <i class="fa-solid fa-print"></i>
                <span class="d-none d-sm-inline">Cetak Semua QR</span>
            </button>
        ';
        kopi_iye_topbar('Meja & QR Menu', 'Master Meja & QR Generator', $open_orders_count, $extra_print_btn);
        ?>

        <main class="app-content">

            <?php if ($flash_msg !== ''): ?>
            <div class="alert alert-<?= $flash_type; ?> border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between py-2 px-3 mb-3 small fw-semibold">
                <div>
                    <i class="fa-solid <?= $flash_type === 'success' ? 'fa-circle-check text-success' : 'fa-circle-exclamation text-danger'; ?> me-1"></i>
                    <?= htmlspecialchars($flash_msg); ?>
                </div>
                <a href="meja_qr.php" class="btn-close" style="font-size: 0.7rem;"></a>
            </div>
            <?php endif; ?>

            <!-- KPI Summary Row -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Total Meja Terdaftar</div>
                            <h3 class="kpi-value"><?= $total_meja; ?> <span class="fs-6 fw-semibold text-muted">Meja</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-red">
                            <i class="fa-solid fa-chair"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">QR Meja Aktif</div>
                            <h3 class="kpi-value text-success"><?= $meja_aktif_cnt; ?> <span class="fs-6 fw-semibold text-muted">Aktif</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-emerald">
                            <i class="fa-solid fa-qrcode"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Meja Ada Pesanan</div>
                            <h3 class="kpi-value" style="color: var(--brand-red);"><?= $meja_terisi_cnt; ?> <span class="fs-6 fw-semibold text-muted">Terisi</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-amber">
                            <i class="fa-solid fa-utensils"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern" style="background: #18181B; color: #FFFFFF;">
                        <div>
                            <div class="kpi-label" style="color: #FDA4AF;">Cara Pakai Pelanggan</div>
                            <div class="fw-extrabold small mt-1">Scan QR &rarr; Menu Terbuka</div>
                            <small class="text-white-50" style="font-size: 0.7rem;">Nomor meja terisi otomatis</small>
                        </div>
                        <div class="kpi-icon-box" style="background: var(--brand-red); color: #FFFFFF;">
                            <i class="fa-solid fa-mobile-screen-button"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panel Konfigurasi Base URL untuk Scan dari HP (Wi-Fi / Hosting) -->
            <div class="saas-card mb-4 p-3" style="background: linear-gradient(90deg, #FFF1F2 0%, #FFFFFF 65%); border: 1.5px solid var(--brand-red-border);">
                <div class="row g-2 align-items-center">
                    <div class="col-xl-5">
                        <div class="d-flex align-items-center gap-3">
                            <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 44px; height: 44px; background: var(--brand-red); color: #FFFFFF; font-size: 1.15rem; box-shadow: 0 6px 14px rgba(235,31,42,0.25);">
                                <i class="fa-solid fa-wifi"></i>
                            </div>
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-extrabold text-dark" style="font-size: 0.9rem; font-weight: 800;">
                                    Alamat URL Tujuan QR Code
                                </div>
                                <div class="text-muted text-break" style="font-size: 0.74rem;">
                                    Agar bisa di-scan langsung pakai HP saat demo di Wi-Fi yang sama, ganti <code>localhost</code> dengan IP LAN laptop kamu (misal <code>http://192.168.1.10/coffe_iye</code>).
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-5 col-md-8">
                        <input type="text" id="qrBaseUrlInput" class="input-clean fw-bold" style="height: 40px; font-size: 0.82rem;" value="<?= htmlspecialchars($default_base_url); ?>" placeholder="http://192.168.1.10/coffe_iye">
                    </div>
                    <div class="col-xl-2 col-md-4 d-flex gap-2">
                        <button type="button" class="btn-primary-red py-2 px-3 flex-fill" style="height: 40px; font-size: 0.8rem;" onclick="applyQrBaseUrl()">
                            <i class="fa-solid fa-arrows-rotate"></i>
                            <span>Update QR</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="row g-4 align-items-start">
                <!-- FORM TAMBAH MEJA BARU -->
                <div class="col-xl-4 col-lg-5">
                    <div class="saas-card">
                        <div class="saas-card-header">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-circle-plus"></i>
                                <span>Tambah Meja Baru</span>
                            </h6>
                            <span class="topbar-subtitle-pill">Auto QR</span>
                        </div>
                        <div class="p-4">
                            <form method="POST" action="meja_qr.php">
                                <div class="mb-3">
                                    <label class="field-label-clean">Kode Meja (Parameter QR)</label>
                                    <input type="text" name="kode_meja" class="input-clean fw-bold text-uppercase" value="<?= htmlspecialchars($suggest_kode); ?>" placeholder="Contoh: MEJA-06" required>
                                    <small class="text-muted" style="font-size: 0.7rem;">URL QR akan otomatis: <code>index.php?meja=KODE</code></small>
                                </div>

                                <div class="mb-3">
                                    <label class="field-label-clean">Nama Tampilan Meja</label>
                                    <input type="text" name="nama_meja" class="input-clean fw-bold" value="<?= htmlspecialchars($suggest_nama); ?>" placeholder="Contoh: Meja 06" required>
                                </div>

                                <div class="row g-2 mb-4">
                                    <div class="col-6">
                                        <label class="field-label-clean">Kapasitas (Orang)</label>
                                        <input type="number" name="kapasitas" class="input-clean fw-bold" value="4" min="1" max="30" required>
                                    </div>
                                    <div class="col-6">
                                        <label class="field-label-clean">Area / Zona</label>
                                        <select name="area" class="select-clean fw-bold">
                                            <option value="Indoor">Indoor</option>
                                            <option value="Outdoor">Outdoor</option>
                                            <option value="VIP / Meeting">VIP / Meeting</option>
                                            <option value="Bar Area">Bar Area</option>
                                        </select>
                                    </div>
                                </div>

                                <button type="submit" name="tambah_meja" class="btn-primary-red">
                                    <i class="fa-solid fa-qrcode"></i>
                                    <span>Simpan &amp; Buat QR Meja</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- GRID KARTU QR MEJA -->
                <div class="col-xl-8 col-lg-7">
                    <div class="catalog-toolbar mb-3">
                        <div class="category-pills-wrap" id="areaFilterPills">
                            <button type="button" class="cat-pill active" data-area="all">Semua Meja</button>
                            <button type="button" class="cat-pill" data-area="indoor">Indoor</button>
                            <button type="button" class="cat-pill" data-area="outdoor">Outdoor</button>
                            <button type="button" class="cat-pill" data-area="occupied">Sedang Terisi</button>
                        </div>
                        <div class="search-box-modern" style="min-width: 190px;">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="searchMejaInput" placeholder="Cari meja...">
                        </div>
                    </div>

                    <?php if (!empty($meja_list)): ?>
                    <div class="row g-3" id="qrMejaGrid">
                        <?php foreach ($meja_list as $m):
                            $is_aktif = ($m['status_meja'] === 'aktif');
                            $is_occ   = $m['is_occupied'];
                            $edit_json = htmlspecialchars(json_encode([
                                'id_meja' => (int)$m['id_meja'],
                                'kode_meja' => $m['kode_meja'],
                                'nama_meja' => $m['nama_meja'],
                                'kapasitas' => (int)$m['kapasitas'],
                                'area' => $m['area'],
                                'status_meja' => $m['status_meja']
                            ]), ENT_QUOTES);
                        ?>
                        <div class="col-xl-4 col-md-6 qr-meja-col"
                             data-area="<?= htmlspecialchars(strtolower($m['area'])); ?>"
                             data-occupied="<?= $is_occ ? '1' : '0'; ?>"
                             data-nama="<?= htmlspecialchars(strtolower($m['nama_meja'] . ' ' . $m['kode_meja'] . ' ' . $m['area'])); ?>">
                            <div class="qr-table-card <?= !$is_aktif ? 'inactive-table' : ''; ?>"
                                 data-kode="<?= htmlspecialchars($m['kode_meja']); ?>"
                                 data-namameja="<?= htmlspecialchars($m['nama_meja']); ?>"
                                 data-area="<?= htmlspecialchars($m['area']); ?>"
                                 data-kapasitas="<?= (int)$m['kapasitas']; ?>"
                                 data-aktif="<?= $is_aktif ? '1' : '0'; ?>">
                                <div>
                                    <!-- Top Row -->
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div>
                                            <div class="fw-extrabold text-dark" style="font-size: 1rem; font-weight: 800;">
                                                <i class="fa-solid fa-chair text-danger me-1"></i><?= htmlspecialchars($m['nama_meja']); ?>
                                            </div>
                                            <div class="text-muted" style="font-size: 0.72rem;">
                                                <code><?= htmlspecialchars($m['kode_meja']); ?></code> &bull; <?= htmlspecialchars($m['area']); ?> &bull; <?= (int)$m['kapasitas']; ?> org
                                            </div>
                                        </div>

                                        <div class="d-flex flex-column align-items-end gap-1">
                                            <?php if (!$is_aktif): ?>
                                                <span class="badge rounded-pill bg-secondary" style="font-size: 0.65rem;">Nonaktif</span>
                                            <?php elseif ($is_occ): ?>
                                                <span class="stock-pill-mini empty" style="font-size: 0.65rem;"><i class="fa-solid fa-circle-dot me-1"></i>Terisi</span>
                                            <?php else: ?>
                                                <span class="stock-pill-mini available" style="font-size: 0.65rem;"><i class="fa-solid fa-check me-1"></i>Tersedia</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- QR Code Render Stage -->
                                    <div class="qr-canvas-stage">
                                        <div class="qr-code-box" id="qrBox_<?= (int)$m['id_meja']; ?>" data-kode="<?= htmlspecialchars($m['kode_meja']); ?>"></div>
                                    </div>

                                    <div class="text-center mb-2">
                                        <div class="text-muted text-truncate qr-url-preview" style="font-size: 0.68rem;" id="qrUrlText_<?= (int)$m['id_meja']; ?>"></div>
                                    </div>
                                </div>

                                <!-- Action Buttons -->
                                <div>
                                    <div class="d-grid gap-2 mb-2">
                                        <a href="index.php?meja=<?= urlencode($m['kode_meja']); ?>" target="_blank" class="btn btn-sm fw-bold rounded-3 py-2 text-white qr-sim-link" data-kode="<?= htmlspecialchars($m['kode_meja']); ?>" style="background: var(--brand-red); font-size: 0.76rem;">
                                            <i class="fa-solid fa-mobile-screen me-1"></i> Simulasi Scan QR
                                        </a>
                                    </div>

                                    <div class="d-flex gap-1 justify-content-between">
                                        <button type="button" class="btn btn-sm btn-light border fw-bold rounded-3 flex-fill" style="font-size: 0.72rem;" onclick="downloadQrPng(<?= (int)$m['id_meja']; ?>, '<?= htmlspecialchars($m['kode_meja'], ENT_QUOTES); ?>', '<?= htmlspecialchars($m['nama_meja'], ENT_QUOTES); ?>', '<?= htmlspecialchars($m['area'], ENT_QUOTES); ?>')" title="Download Kartu QR (PNG)">
                                            <i class="fa-solid fa-download text-danger"></i> PNG
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light border fw-bold rounded-3 flex-fill" style="font-size: 0.72rem;" onclick="printSingleQrCard(<?= (int)$m['id_meja']; ?>)" title="Cetak Kartu Meja Ini">
                                            <i class="fa-solid fa-print text-dark"></i> Print
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light border rounded-3 px-2 text-primary" onclick="openEditMejaModal(<?= $edit_json; ?>)" title="Edit Meja">
                                            <i class="fa-regular fa-pen-to-square"></i>
                                        </button>
                                        <a href="meja_qr.php?toggle_status=<?= (int)$m['id_meja']; ?>" class="btn btn-sm btn-light border rounded-3 px-2 <?= $is_aktif ? 'text-warning' : 'text-success'; ?>" title="<?= $is_aktif ? 'Nonaktifkan Meja' : 'Aktifkan Meja'; ?>">
                                            <i class="fa-solid <?= $is_aktif ? 'fa-power-off' : 'fa-circle-check'; ?>"></i>
                                        </a>
                                        <a href="meja_qr.php?hapus_meja=<?= (int)$m['id_meja']; ?>" class="btn btn-sm btn-light border rounded-3 px-2 text-danger" onclick="return confirm('Hapus <?= htmlspecialchars($m['nama_meja'], ENT_QUOTES); ?> dari daftar meja?');" title="Hapus Meja">
                                            <i class="fa-regular fa-trash-can"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="saas-card p-5 text-center">
                        <i class="fa-solid fa-qrcode fa-2x text-muted mb-2 opacity-50"></i>
                        <h6 class="fw-bold mb-1">Belum ada data meja</h6>
                        <p class="text-muted small mb-0">Tambahkan meja baru pada formulir di sebelah kiri untuk membuat QR Code.</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Area Khusus Print Kartu Meja (Tent Card) -->
<div id="printableQrSheet"></div>

<!-- Modal Edit Meja -->
<div class="modal fade" id="modalEditMeja" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div class="d-flex align-items-center gap-2">
                    <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 30px; height: 30px; border-radius: 8px;">
                    <h6 class="modal-title fw-bold text-dark m-0">Edit Data Meja</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="meja_qr.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="id_meja" id="editMejaId">
                    <div class="mb-3">
                        <label class="field-label-clean">Kode Meja (QR)</label>
                        <input type="text" name="kode_meja" id="editMejaKode" class="input-clean fw-bold text-uppercase" required>
                    </div>
                    <div class="mb-3">
                        <label class="field-label-clean">Nama Meja</label>
                        <input type="text" name="nama_meja" id="editMejaNama" class="input-clean fw-bold" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="field-label-clean">Kapasitas (Orang)</label>
                            <input type="number" name="kapasitas" id="editMejaKapasitas" class="input-clean fw-bold" min="1" max="30" required>
                        </div>
                        <div class="col-6">
                            <label class="field-label-clean">Area</label>
                            <select name="area" id="editMejaArea" class="select-clean fw-bold">
                                <option value="Indoor">Indoor</option>
                                <option value="Outdoor">Outdoor</option>
                                <option value="VIP / Meeting">VIP / Meeting</option>
                                <option value="Bar Area">Bar Area</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="field-label-clean">Status Meja</label>
                        <select name="status_meja" id="editMejaStatus" class="select-clean fw-bold">
                            <option value="aktif">Aktif (Bisa di-scan)</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" name="edit_meja" class="btn-primary-red">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span>Simpan Perubahan Meja</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<?php kopi_iye_layout_scripts(); ?>
<script>
    const DEFAULT_BASE_URL = <?= json_encode($default_base_url); ?>;

    function getQrBaseUrl() {
        const inp = document.getElementById('qrBaseUrlInput');
        let val = (inp ? inp.value : DEFAULT_BASE_URL).trim();
        if (!val) val = DEFAULT_BASE_URL;
        return val.replace(/\/+$/, '');
    }

    function buildMejaUrl(kode) {
        return getQrBaseUrl() + '/index.php?meja=' + encodeURIComponent(kode);
    }

    function renderAllQrCodes() {
        const boxes = document.querySelectorAll('.qr-code-box');
        boxes.forEach(box => {
            const kode = box.dataset.kode;
            const idNum = box.id.replace('qrBox_', '');
            const url = buildMejaUrl(kode);

            box.innerHTML = '';
            new QRCode(box, {
                text: url,
                width: 152,
                height: 152,
                colorDark: '#18181B',
                colorLight: '#FFFFFF',
                correctLevel: QRCode.CorrectLevel.H
            });

            const previewEl = document.getElementById('qrUrlText_' + idNum);
            if (previewEl) {
                previewEl.textContent = url;
                previewEl.title = url;
            }
        });
    }

    function applyQrBaseUrl() {
        const cleanUrl = getQrBaseUrl();
        document.getElementById('qrBaseUrlInput').value = cleanUrl;
        localStorage.setItem('kopi_iye_qr_base_url', cleanUrl);
        renderAllQrCodes();
    }

    function getQrDataUrlFromBox(idMeja) {
        const box = document.getElementById('qrBox_' + idMeja);
        if (!box) return null;
        const canvas = box.querySelector('canvas');
        if (canvas) return canvas.toDataURL('image/png');
        const img = box.querySelector('img');
        if (img && img.src) return img.src;
        return null;
    }

    // Download Kartu Meja QR Siap Cetak sebagai PNG (Canvas Branded Kopi Iye)
    function downloadQrPng(idMeja, kode, namaMeja, area) {
        const qrSrc = getQrDataUrlFromBox(idMeja);
        if (!qrSrc) return;

        const qrImg = new Image();
        qrImg.onload = function() {
            const c = document.createElement('canvas');
            c.width = 520;
            c.height = 680;
            const ctx = c.getContext('2d');

            // Background putih
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, c.width, c.height);

            // Header merah Kopi Iye
            ctx.fillStyle = '#EB1F2A';
            ctx.fillRect(0, 0, c.width, 130);

            ctx.fillStyle = '#FFFFFF';
            ctx.textAlign = 'center';
            ctx.font = '800 36px "Plus Jakarta Sans", Arial, sans-serif';
            ctx.fillText('KOPI IYE', c.width / 2, 62);
            ctx.font = '600 18px "Plus Jakarta Sans", Arial, sans-serif';
            ctx.fillText('SCAN QR UNTUK PESAN MENU DIGITAL', c.width / 2, 100);

            // Border halus luar
            ctx.strokeStyle = '#EB1F2A';
            ctx.lineWidth = 8;
            ctx.strokeRect(4, 4, c.width - 8, c.height - 8);

            // Kotak QR
            const qrSize = 310;
            const qrX = (c.width - qrSize) / 2;
            const qrY = 170;
            ctx.fillStyle = '#FFF1F2';
            ctx.fillRect(qrX - 18, qrY - 18, qrSize + 36, qrSize + 36);
            ctx.drawImage(qrImg, qrX, qrY, qrSize, qrSize);

            // Nama Meja
            ctx.fillStyle = '#18181B';
            ctx.font = '800 42px "Plus Jakarta Sans", Arial, sans-serif';
            ctx.fillText(namaMeja.toUpperCase(), c.width / 2, 565);

            ctx.fillStyle = '#EB1F2A';
            ctx.font = '700 18px "Plus Jakarta Sans", Arial, sans-serif';
            ctx.fillText(kode + '  •  ' + area, c.width / 2, 602);

            ctx.fillStyle = '#71717A';
            ctx.font = '500 15px "Plus Jakarta Sans", Arial, sans-serif';
            ctx.fillText('Buka Kamera HP / Scan QR -> Pilih Menu -> Langsung Diproses', c.width / 2, 642);

            const link = document.createElement('a');
            link.download = 'QR-' + kode + '-KopiIye.png';
            link.href = c.toDataURL('image/png');
            link.click();
        };
        qrImg.src = qrSrc;
    }

    function buildTentCardHtml(idMeja, cardEl) {
        const qrSrc = getQrDataUrlFromBox(idMeja);
        const nama = cardEl.dataset.namameja || '';
        const kode = cardEl.dataset.kode || '';
        const area = cardEl.dataset.area || '';
        const url = buildMejaUrl(kode);

        return `
            <div class="qr-tent-card">
                <div style="background: #EB1F2A; color: #FFFFFF; border-radius: 12px; padding: 10px 14px; margin-bottom: 14px;">
                    <div style="font-size: 1.15rem; font-weight: 800; letter-spacing: 0.04em;">KOPI IYE</div>
                    <div style="font-size: 0.72rem; opacity: 0.92;">SCAN QR UNTUK PESAN MENU DIGITAL</div>
                </div>
                <div style="display: inline-block; padding: 12px; border: 2px dashed #FECDD3; border-radius: 14px; background: #FFF1F2; margin-bottom: 12px;">
                    <img src="${qrSrc}" alt="QR ${kode}" style="width: 185px; height: 185px; display: block;">
                </div>
                <div style="font-size: 1.45rem; font-weight: 800; color: #18181B; line-height: 1.15;">${nama}</div>
                <div style="font-size: 0.78rem; font-weight: 700; color: #EB1F2A; margin-top: 4px;">${kode} &bull; ${area}</div>
                <div style="font-size: 0.65rem; color: #71717A; margin-top: 8px; word-break: break-all;">${url}</div>
            </div>
        `;
    }

    function triggerQrPrint(htmlCards) {
        const sheet = document.getElementById('printableQrSheet');
        sheet.innerHTML = `<div class="qr-tent-grid">${htmlCards}</div>`;
        document.body.classList.add('printing-qr-sheet');
        setTimeout(() => {
            window.print();
            setTimeout(() => {
                document.body.classList.remove('printing-qr-sheet');
            }, 300);
        }, 120);
    }

    function printSingleQrCard(idMeja) {
        const box = document.getElementById('qrBox_' + idMeja);
        const cardEl = box ? box.closest('.qr-table-card') : null;
        if (!cardEl) return;
        triggerQrPrint(buildTentCardHtml(idMeja, cardEl));
    }

    function printAllQrCards() {
        const cards = document.querySelectorAll('.qr-table-card[data-aktif="1"]');
        if (!cards.length) {
            alert('Tidak ada meja aktif untuk dicetak.');
            return;
        }
        let html = '';
        cards.forEach(card => {
            const box = card.querySelector('.qr-code-box');
            if (!box) return;
            const idMeja = box.id.replace('qrBox_', '');
            html += buildTentCardHtml(idMeja, card);
        });
        triggerQrPrint(html);
    }

    function openEditMejaModal(data) {
        document.getElementById('editMejaId').value = data.id_meja || '';
        document.getElementById('editMejaKode').value = data.kode_meja || '';
        document.getElementById('editMejaNama').value = data.nama_meja || '';
        document.getElementById('editMejaKapasitas').value = data.kapasitas || 4;
        document.getElementById('editMejaArea').value = data.area || 'Indoor';
        document.getElementById('editMejaStatus').value = data.status_meja || 'aktif';
        const m = new bootstrap.Modal(document.getElementById('modalEditMeja'));
        m.show();
    }

    document.addEventListener('DOMContentLoaded', function() {
        const savedBase = localStorage.getItem('kopi_iye_qr_base_url');
        const inp = document.getElementById('qrBaseUrlInput');
        if (savedBase && inp && savedBase.startsWith('http')) {
            inp.value = savedBase;
        }
        renderAllQrCodes();

        // Filter Area & Search
        const pills = document.querySelectorAll('#areaFilterPills .cat-pill');
        const searchInp = document.getElementById('searchMejaInput');
        const cols = document.querySelectorAll('.qr-meja-col');
        let activeArea = 'all';

        function applyMejaFilter() {
            const q = (searchInp.value || '').toLowerCase().trim();
            cols.forEach(col => {
                const area = col.dataset.area || '';
                const occ = col.dataset.occupied === '1';
                const nama = col.dataset.nama || '';

                let matchArea = true;
                if (activeArea === 'occupied') matchArea = occ;
                else if (activeArea !== 'all') matchArea = area.includes(activeArea);

                const matchQ = !q || nama.includes(q);
                col.classList.toggle('d-none', !(matchArea && matchQ));
            });
        }

        pills.forEach(btn => {
            btn.addEventListener('click', function() {
                pills.forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                activeArea = this.dataset.area;
                applyMejaFilter();
            });
        });

        if (searchInp) {
            searchInp.addEventListener('input', applyMejaFilter);
        }
    });
</script>
</body>
</html>
