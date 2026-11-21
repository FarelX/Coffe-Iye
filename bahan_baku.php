<?php
session_start();
include 'koneksi.php';
include 'komponen_ui.php';

// 1. Aksi Tambah Bahan Baku Baru
if (isset($_POST['tambah_bahan'])) {
    $nama_bahan = mysqli_real_escape_string($koneksi, $_POST['nama_bahan']);
    $stok_awal = (float)$_POST['stok_awal'];
    $satuan = mysqli_real_escape_string($koneksi, $_POST['satuan']);

    if (!empty($nama_bahan)) {
        mysqli_query($koneksi, "INSERT INTO bahan_baku (nama_bahan, stok_bahan, satuan) VALUES ('$nama_bahan', '$stok_awal', '$satuan')");
        echo "<script>alert('Bahan baku berhasil ditambahkan!'); window.location='bahan_baku.php';</script>";
        exit;
    }
}

// 2. Aksi Ubah Stok Bahan Baku (+ / - Manual)
if (isset($_POST['ubah_stok'])) {
    $id_bahan = (int)$_POST['id_bahan'];
    $jumlah = (float)$_POST['jumlah'];
    $aksi = $_POST['aksi'];

    if ($jumlah > 0) {
        if ($aksi == 'tambah') {
            mysqli_query($koneksi, "UPDATE bahan_baku SET stok_bahan = stok_bahan + $jumlah WHERE id_bahan = '$id_bahan'");
        } else if ($aksi == 'kurang') {
            mysqli_query($koneksi, "UPDATE bahan_baku SET stok_bahan = GREATEST(0, stok_bahan - $jumlah) WHERE id_bahan = '$id_bahan'");
        }
        header("Location: bahan_baku.php");
        exit;
    }
}

// 3. Aksi Hapus Bahan Baku
if (isset($_GET['hapus_bahan'])) {
    $id_hapus = (int)$_GET['hapus_bahan'];
    mysqli_query($koneksi, "DELETE FROM bahan_baku WHERE id_bahan = '$id_hapus'");
    mysqli_query($koneksi, "DELETE FROM resep WHERE id_bahan = '$id_hapus'");
    header("Location: bahan_baku.php");
    exit;
}

// 4. Aksi Simpan Resep Single (Form Manual)
if (isset($_POST['simpan_resep'])) {
    $id_menu = (int)$_POST['id_menu'];
    $id_bahan = (int)$_POST['id_bahan'];
    $jumlah_pakai = (float)$_POST['jumlah_pakai'];

    if ($id_menu > 0 && $id_bahan > 0 && $jumlah_pakai > 0) {
        $cek = mysqli_query($koneksi, "SELECT id_resep FROM resep WHERE id_menu = '$id_menu' AND id_bahan = '$id_bahan'");
        if (mysqli_num_rows($cek) > 0) {
            mysqli_query($koneksi, "UPDATE resep SET jumlah_pakai = '$jumlah_pakai' WHERE id_menu = '$id_menu' AND id_bahan = '$id_bahan'");
        } else {
            mysqli_query($koneksi, "INSERT INTO resep (id_menu, id_bahan, jumlah_pakai) VALUES ('$id_menu', '$id_bahan', '$jumlah_pakai')");
        }
        echo "<script>alert('Resep BOM berhasil diperbarui!'); window.location='bahan_baku.php';</script>";
        exit;
    }
}

// 4b. Aksi Hapus Takaran Resep Single
if (isset($_GET['hapus_resep'])) {
    $id_del_resep = (int)$_GET['hapus_resep'];
    mysqli_query($koneksi, "DELETE FROM resep WHERE id_resep = '$id_del_resep'");
    echo "<script>alert('Takaran resep berhasil dihapus!'); window.location='bahan_baku.php';</script>";
    exit;
}

// 5. FITUR AUTO: Aksi Setup Otomatis Semua Resep Minuman BOM
if (isset($_GET['auto_setup_bom'])) {
    $bahan_needed = [
        'Coklat' => 'gram',
        'Redvelvet' => 'gram',
        'Matcha' => 'gram',
        'Taro' => 'gram',
        'SKM (Susu Kental Manis)' => 'gram',
        'Susu Full Cream' => 'ml',
        'Gula Aren' => 'gram',
        'Ekstrak Kopi Espresso' => 'ml'
    ];

    foreach ($bahan_needed as $b_nama => $b_satuan) {
        $cek_b = mysqli_query($koneksi, "SELECT id_bahan FROM bahan_baku WHERE LOWER(nama_bahan) = LOWER('$b_nama')");
        if (mysqli_num_rows($cek_b) == 0) {
            mysqli_query($koneksi, "INSERT INTO bahan_baku (nama_bahan, stok_bahan, satuan) VALUES ('$b_nama', 1000, '$b_satuan')");
        }
    }

    function getIdMenu($koneksi, $nama) {
        $q = mysqli_query($koneksi, "SELECT id_menu FROM menu WHERE LOWER(nama_menu) LIKE LOWER('%$nama%') LIMIT 1");
        $d = mysqli_fetch_assoc($q);
        return $d['id_menu'] ?? 0;
    }

    function getIdBahan($koneksi, $nama) {
        $q = mysqli_query($koneksi, "SELECT id_bahan FROM bahan_baku WHERE LOWER(nama_bahan) LIKE LOWER('%$nama%') LIMIT 1");
        $d = mysqli_fetch_assoc($q);
        return $d['id_bahan'] ?? 0;
    }

    function setResepItem($koneksi, $id_m, $id_b, $jumlah) {
        if ($id_m > 0 && $id_b > 0) {
            $cek = mysqli_query($koneksi, "SELECT id_resep FROM resep WHERE id_menu = '$id_m' AND id_bahan = '$id_b'");
            if (mysqli_num_rows($cek) > 0) {
                mysqli_query($koneksi, "UPDATE resep SET jumlah_pakai = '$jumlah' WHERE id_menu = '$id_m' AND id_bahan = '$id_b'");
            } else {
                mysqli_query($koneksi, "INSERT INTO resep (id_menu, id_bahan, jumlah_pakai) VALUES ('$id_m', '$id_b', '$jumlah')");
            }
        }
    }

    $id_skm = getIdBahan($koneksi, 'SKM');
    $id_fullcream = getIdBahan($koneksi, 'Susu Full Cream');

    $id_m_coklat = getIdMenu($koneksi, 'Coklat');
    $id_b_coklat = getIdBahan($koneksi, 'Coklat');
    setResepItem($koneksi, $id_m_coklat, $id_b_coklat, 25);
    setResepItem($koneksi, $id_m_coklat, $id_skm, 25);
    setResepItem($koneksi, $id_m_coklat, $id_fullcream, 80);

    $id_m_red = getIdMenu($koneksi, 'Redvelvet');
    $id_b_red = getIdBahan($koneksi, 'Redvelvet');
    setResepItem($koneksi, $id_m_red, $id_b_red, 25);
    setResepItem($koneksi, $id_m_red, $id_skm, 25);
    setResepItem($koneksi, $id_m_red, $id_fullcream, 80);

    $id_m_matcha = getIdMenu($koneksi, 'Matcha');
    $id_b_matcha = getIdBahan($koneksi, 'Matcha');
    setResepItem($koneksi, $id_m_matcha, $id_b_matcha, 25);
    setResepItem($koneksi, $id_m_matcha, $id_skm, 25);
    setResepItem($koneksi, $id_m_matcha, $id_fullcream, 80);

    $id_m_taro = getIdMenu($koneksi, 'Taro');
    $id_b_taro = getIdBahan($koneksi, 'Taro');
    setResepItem($koneksi, $id_m_taro, $id_b_taro, 25);
    setResepItem($koneksi, $id_m_taro, $id_skm, 25);
    setResepItem($koneksi, $id_m_taro, $id_fullcream, 80);

    $id_m_kopisusu = getIdMenu($koneksi, 'Kopi Susu');
    $id_b_espresso = getIdBahan($koneksi, 'Espresso');
    $id_b_gulaaren = getIdBahan($koneksi, 'Gula Aren');
    setResepItem($koneksi, $id_m_kopisusu, $id_b_gulaaren, 10);
    setResepItem($koneksi, $id_m_kopisusu, $id_b_espresso, 50);
    setResepItem($koneksi, $id_m_kopisusu, $id_skm, 25);
    setResepItem($koneksi, $id_m_kopisusu, $id_fullcream, 80);

    echo "<script>alert('Semua resep minuman (Coklat, Redvelvet, Matcha, Taro, Kopi Susu) berhasil disinkronisasi!'); window.location='bahan_baku.php';</script>";
    exit;
}

// 6. Aksi Update Stok Manual untuk Menu Makanan
if (isset($_POST['update_stok_menu_manual'])) {
    $id_m = (int)$_POST['id_menu_manual'];
    $stok_baru = (int)$_POST['stok_manual'];
    
    if ($id_m > 0 && $stok_baru >= 0) {
        mysqli_query($koneksi, "UPDATE menu SET stok = '$stok_baru' WHERE id_menu = '$id_m'");
        echo "<script>alert('Stok porsi makanan berhasil diperbarui!'); window.location='bahan_baku.php';</script>";
        exit;
    }
}

// Fetch Data Bahan Baku into array for KPIs & Table
$q_bahan = mysqli_query($koneksi, "SELECT * FROM bahan_baku ORDER BY id_bahan DESC");
$bahan_rows = [];
$cnt_aman = 0;
$cnt_kritis = 0;
while ($b = mysqli_fetch_assoc($q_bahan)) {
    $bahan_rows[] = $b;
    if ((float)$b['stok_bahan'] > 100) {
        $cnt_aman++;
    } else {
        $cnt_kritis++;
    }
}

// Fetch Data Menu & Bahan Minuman
$q_menu_list = mysqli_query($koneksi, "SELECT MIN(id_menu) as id_menu, nama_menu FROM menu WHERE id_kategori IN (SELECT id_kategori FROM kategori_menu WHERE LOWER(nama_kategori) LIKE '%minuman%') GROUP BY nama_menu ORDER BY nama_menu ASC");
$q_bahan_list = mysqli_query($koneksi, "SELECT * FROM bahan_baku ORDER BY nama_bahan ASC");

// Fetch Data Tabel Resep Aktif
$q_resep_detail = mysqli_query($koneksi, "SELECT r.*, m.nama_menu, b.nama_bahan, b.satuan 
                                          FROM resep r 
                                          JOIN menu m ON r.id_menu = m.id_menu 
                                          JOIN bahan_baku b ON r.id_bahan = b.id_bahan 
                                          ORDER BY m.nama_menu ASC, b.nama_bahan ASC");
$total_resep_aktif = mysqli_num_rows($q_resep_detail);

// Kelompokkan data resep per Menu Minuman (Distinct Menu Minuman)
$resep_grouped = [];
while ($r = mysqli_fetch_assoc($q_resep_detail)) {
    $nama_m = $r['nama_menu'];
    if (!isset($resep_grouped[$nama_m])) {
        $resep_grouped[$nama_m] = [
            'id_menu'   => $r['id_menu'],
            'nama_menu' => $r['nama_menu'],
            'bahan'     => []
        ];
    }
    $resep_grouped[$nama_m]['bahan'][] = [
        'id_resep'     => $r['id_resep'],
        'id_bahan'     => $r['id_bahan'],
        'nama_bahan'   => $r['nama_bahan'],
        'jumlah_pakai' => $r['jumlah_pakai'],
        'satuan'       => $r['satuan']
    ];
}

// Fetch Khusus Menu Makanan untuk Tabel Set Manual
$q_menu_makanan = mysqli_query($koneksi, "SELECT menu.*, kategori_menu.nama_kategori 
                                           FROM menu 
                                           LEFT JOIN kategori_menu ON menu.id_kategori = kategori_menu.id_kategori
                                           WHERE LOWER(kategori_menu.nama_kategori) LIKE '%makanan%'
                                           ORDER BY menu.nama_menu ASC");

$open_orders_count = kopi_iye_get_open_count($koneksi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOPI IYE — Dapur, Stok Bahan Baku &amp; Resep (BOM)</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
</head>
<body>

<div class="app-shell">
    <!-- Left Sidebar -->
    <?php kopi_iye_sidebar('dapur', $open_orders_count); ?>

    <!-- Main Workspace -->
    <div class="app-main">
        <?php kopi_iye_topbar('Dapur & Bahan Baku', 'Bill of Materials (BOM)', $open_orders_count); ?>

        <main class="app-content">

            <!-- KPI Summary Row -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Total Bahan Baku</div>
                            <h3 class="kpi-value"><?= count($bahan_rows); ?> <span class="fs-6 fw-semibold text-muted">Item</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-red">
                            <i class="fa-solid fa-boxes-stacked"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Stok Aman</div>
                            <h3 class="kpi-value text-success"><?= $cnt_aman; ?> <span class="fs-6 fw-semibold text-muted">Bahan</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-emerald">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Perlu Restock (&le;100)</div>
                            <h3 class="kpi-value" style="color: var(--brand-red);"><?= $cnt_kritis; ?> <span class="fs-6 fw-semibold text-muted">Bahan</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-amber">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                    </div>
                </div>
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Komposisi BOM Aktif</div>
                            <h3 class="kpi-value"><?= count($resep_grouped); ?> <span class="fs-6 fw-semibold text-muted">Menu (<?= $total_resep_aktif; ?> Takaran)</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-slate">
                            <i class="fa-solid fa-flask"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ROW 1: TAMBAH BAHAN BAKU & TABEL STOK BAHAN BAKU -->
            <div class="row g-4 mb-4">
                <!-- Form Tambah Bahan Baku -->
                <div class="col-lg-4">
                    <div class="saas-card h-100">
                        <div class="saas-card-header">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-circle-plus"></i>
                                <span>Tambah Bahan Baku Baru</span>
                            </h6>
                        </div>
                        <div class="p-4">
                            <form method="POST" action="">
                                <div class="mb-3">
                                    <label class="field-label-clean">Nama Bahan Baku</label>
                                    <input type="text" name="nama_bahan" class="input-clean" placeholder="Contoh: Powder Coklat / Susu" required>
                                </div>
                                <div class="mb-3">
                                    <label class="field-label-clean">Stok Awal Masuk</label>
                                    <input type="number" step="0.01" name="stok_awal" class="input-clean" placeholder="1000" required>
                                </div>
                                <div class="mb-4">
                                    <label class="field-label-clean">Satuan Takaran</label>
                                    <select name="satuan" class="select-clean fw-bold" required>
                                        <option value="gram">gram (Gram)</option>
                                        <option value="ml">ml (Mililiter)</option>
                                        <option value="pcs">pcs (Pieces)</option>
                                    </select>
                                </div>
                                <button type="submit" name="tambah_bahan" class="btn-primary-red">
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    <span>Simpan Bahan Baru</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Tabel Stok Bahan Baku -->
                <div class="col-lg-8">
                    <div class="saas-card h-100">
                        <div class="saas-card-header flex-wrap">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-warehouse"></i>
                                <span>Inventaris Stok Bahan Baku Dapur</span>
                            </h6>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <div class="search-box-modern" style="min-width: 180px;">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                    <input type="text" id="searchBahanInput" placeholder="Cari bahan...">
                                </div>
                                <a href="bahan_baku.php?auto_setup_bom=1" class="btn btn-sm fw-bold rounded-3 px-3 py-2" style="background: var(--brand-red-soft); color: var(--brand-red); border: 1px solid var(--brand-red-border);" onclick="return confirm('Generate otomatis resep BOM lengkap (Coklat, Redvelvet, Matcha, Taro, Kopi Susu)?');">
                                    <i class="fa-solid fa-wand-magic-sparkles me-1"></i> Auto-Setup BOM
                                </a>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-saas align-middle" id="tabelBahanBaku">
                                <thead>
                                    <tr>
                                        <th class="ps-4">No</th>
                                        <th>Nama Bahan</th>
                                        <th class="text-center">Sisa Stok</th>
                                        <th class="text-center">Tambah / Kurang Stok</th>
                                        <th class="text-center pe-4">Hapus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($bahan_rows)):
                                        $no = 1;
                                        foreach ($bahan_rows as $b):
                                            $stok_num = (float)$b['stok_bahan'];
                                            $badge_class = ($stok_num > 500) ? "stock-safe" : (($stok_num > 100) ? "stock-warning" : "stock-danger");
                                    ?>
                                    <tr class="bahan-row-item" data-nama="<?= htmlspecialchars(strtolower($b['nama_bahan'])); ?>">
                                        <td class="ps-4 fw-bold text-muted"><?= $no++; ?></td>
                                        <td class="fw-bold text-dark"><?= htmlspecialchars($b['nama_bahan']); ?></td>
                                        <td class="text-center">
                                            <span class="stock-badge-pill <?= $badge_class; ?>">
                                                <?= number_format($stok_num, 0, ',', '.'); ?> <?= htmlspecialchars($b['satuan']); ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <form method="POST" action="" class="d-inline-block">
                                                <input type="hidden" name="id_bahan" value="<?= $b['id_bahan']; ?>">
                                                <div class="stepper-group">
                                                    <button type="submit" name="ubah_stok" value="1" onclick="this.form.aksi.value='kurang'" class="btn-stepper btn-stepper-minus" title="Kurangi Stok"><i class="fa-solid fa-minus"></i></button>
                                                    <input type="number" step="0.01" name="jumlah" class="stepper-input" placeholder="0" required>
                                                    <button type="submit" name="ubah_stok" value="1" onclick="this.form.aksi.value='tambah'" class="btn-stepper btn-stepper-plus" title="Tambah Stok"><i class="fa-solid fa-plus"></i></button>
                                                </div>
                                                <input type="hidden" name="aksi" value="tambah">
                                            </form>
                                        </td>
                                        <td class="text-center pe-4">
                                            <a href="bahan_baku.php?hapus_bahan=<?= $b['id_bahan']; ?>" class="topbar-icon-btn text-danger" style="width: 32px; height: 32px;" onclick="return confirm('Hapus bahan baku ini beserta resep terkait?');" title="Hapus Bahan">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center py-5 text-muted small">Belum ada data bahan baku dapur.</td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ROW 2: STOK PORSI MAKANAN MANUAL & PENGATURAN RESEP BOM -->
            <div class="row g-4">
                <!-- Panel Makanan Manual -->
                <div class="col-lg-5">
                    <div class="saas-card h-100">
                        <div class="saas-card-header">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-utensils"></i>
                                <span>Stok Porsi Makanan (Set Manual)</span>
                            </h6>
                            <span class="topbar-subtitle-pill">Non-BOM</span>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-saas align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Menu Makanan</th>
                                        <th class="text-center">Sisa Porsi</th>
                                        <th class="text-center pe-4" style="width: 155px;">Atur Stok</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($q_menu_makanan) > 0): 
                                        while ($mb = mysqli_fetch_assoc($q_menu_makanan)):
                                            $vis_m = kopi_iye_menu_visual($mb['nama_menu'], 'makanan');
                                    ?>
                                    <tr>
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="order-item-thumb" style="width: 36px; height: 36px; border-radius: 9px;">
                                                    <?= $vis_m['svg']; ?>
                                                </div>
                                                <span class="fw-bold text-dark"><?= htmlspecialchars($mb['nama_menu']); ?></span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <span class="stock-pill-mini <?= ((int)$mb['stok'] > 0) ? 'available' : 'empty'; ?>">
                                                <?= (int)$mb['stok']; ?> pcs
                                            </span>
                                        </td>
                                        <td class="text-center pe-4">
                                            <form method="POST" action="" class="d-flex justify-content-center gap-1">
                                                <input type="hidden" name="id_menu_manual" value="<?= $mb['id_menu']; ?>">
                                                <input type="number" name="stok_manual" class="input-clean text-center fw-bold px-2" value="<?= (int)$mb['stok']; ?>" min="0" style="width: 68px; height: 34px;" required>
                                                <button type="submit" name="update_stok_menu_manual" class="btn btn-sm fw-bold rounded-3 px-3" style="background: var(--brand-red); color: #fff;">Set</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endwhile; else: ?>
                                    <tr>
                                        <td colspan="3" class="text-center py-5 text-muted small">Tidak ada menu kategori makanan.</td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Panel Resep Minuman (BOM Active) -->
                <div class="col-lg-7">
                    <div class="saas-card h-100">
                        <div class="saas-card-header">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-flask"></i>
                                <span>Takaran Resep Minuman (BOM Active)</span>
                            </h6>
                            <span class="stock-pill-mini available">Auto-Cut Kasir</span>
                        </div>

                        <div class="p-4">
                            <form method="POST" action="" class="row g-2 align-items-end mb-4 p-3 rounded-4" style="background: #FAFAFB; border: 1px solid var(--border-light);">
                                <div class="col-md-4">
                                    <label class="field-label-clean">Menu Minuman</label>
                                    <select name="id_menu" class="select-clean fw-bold" required>
                                        <option value="">-- Pilih Menu --</option>
                                        <?php 
                                        mysqli_data_seek($q_menu_list, 0);
                                        while ($m = mysqli_fetch_assoc($q_menu_list)): 
                                        ?>
                                            <option value="<?= $m['id_menu']; ?>"><?= htmlspecialchars($m['nama_menu']); ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="field-label-clean">Bahan Baku</label>
                                    <select name="id_bahan" class="select-clean fw-bold" required>
                                        <option value="">-- Pilih Bahan --</option>
                                        <?php 
                                        mysqli_data_seek($q_bahan_list, 0);
                                        while ($bh = mysqli_fetch_assoc($q_bahan_list)): 
                                        ?>
                                            <option value="<?= $bh['id_bahan']; ?>"><?= htmlspecialchars($bh['nama_bahan']); ?> (<?= htmlspecialchars($bh['satuan']); ?>)</option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="field-label-clean">Takaran</label>
                                    <input type="number" step="0.01" name="jumlah_pakai" class="input-clean fw-bold" placeholder="25" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" name="simpan_resep" class="btn-primary-red px-2" style="height: 40px;">
                                        <i class="fa-solid fa-link"></i>
                                        <span>Simpan</span>
                                    </button>
                                </div>
                            </form>

                            <div class="table-responsive border rounded-4 overflow-hidden" style="border-color: var(--border-light) !important;">
                                <table class="table table-saas align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th class="ps-3" style="width: 28%;">Menu Minuman</th>
                                            <th>Komposisi Bahan Baku Digunakan (BOM)</th>
                                            <th class="text-end pe-3" style="width: 16%;">Total Bahan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($resep_grouped)): 
                                            foreach ($resep_grouped as $nama_m => $rm):
                                        ?>
                                        <tr>
                                            <td class="ps-3 py-3 align-middle">
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="d-inline-flex align-items-center justify-content-center rounded-3 text-danger flex-shrink-0" style="width: 32px; height: 32px; background: var(--brand-red-soft);">
                                                        <i class="fa-solid fa-mug-hot" style="font-size: 0.85rem;"></i>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold text-dark fs-6 mb-0"><?= htmlspecialchars($rm['nama_menu']); ?></div>
                                                        <small class="text-muted" style="font-size: 0.72rem;">Racikan Minuman</small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-3">
                                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                                    <?php foreach ($rm['bahan'] as $b): ?>
                                                        <div class="note-chip m-0 d-inline-flex align-items-center gap-2 py-1 px-2 border" style="background: #FAFAFB; border-color: #E9ECEF !important;">
                                                            <span class="text-dark fw-semibold"><?= htmlspecialchars($b['nama_bahan']); ?></span>
                                                            <span class="badge rounded-pill fw-bold" style="background: var(--brand-red-soft); color: var(--brand-red); font-size: 0.72rem;">
                                                                <?= number_format($b['jumlah_pakai'], 0, ',', '.'); ?> <?= htmlspecialchars($b['satuan']); ?>
                                                            </span>
                                                            <a href="bahan_baku.php?hapus_resep=<?= $b['id_resep']; ?>" class="text-muted text-decoration-none ms-1" title="Hapus takaran ini" onclick="return confirm('Hapus takaran <?= addslashes($b['nama_bahan']); ?> dari resep <?= addslashes($rm['nama_menu']); ?>?');" style="font-size: 0.75rem; line-height: 1;">
                                                                <i class="fa-solid fa-xmark text-danger"></i>
                                                            </a>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </td>
                                            <td class="text-end pe-3 align-middle py-3">
                                                <span class="badge rounded-pill bg-light text-secondary border fw-bold px-2 py-1" style="font-size: 0.74rem;">
                                                    <?= count($rm['bahan']); ?> Bahan
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted small">
                                                Belum ada resep BOM terhubung. Klik tombol <strong>Auto-Setup BOM</strong> di atas.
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

        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php kopi_iye_layout_scripts(); ?>
<script>
    document.getElementById('searchBahanInput')?.addEventListener('input', function() {
        const q = this.value.toLowerCase().trim();
        document.querySelectorAll('.bahan-row-item').forEach(tr => {
            const nm = tr.dataset.nama || '';
            tr.classList.toggle('d-none', q !== '' && !nm.includes(q));
        });
    });
</script>
</body>
</html>
