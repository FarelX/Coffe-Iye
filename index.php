<?php
session_start();
include 'koneksi.php';
include 'komponen_ui.php';

// Keluar dari Mode QR (untuk kembali ke tampilan POS penuh saat demo/operasional)
if (isset($_GET['exit_qr'])) {
    unset($_SESSION['is_qr_mode'], $_SESSION['qr_meja_id'], $_SESSION['qr_meja_kode'], $_SESSION['qr_meja_nama'], $_SESSION['qr_meja_area'], $_SESSION['qr_meja_kapasitas']);
    header("Location: index.php");
    exit;
}

// Deteksi Scan QR Code Meja via URL (?meja=MEJA-01 / ?meja=1 / ?meja=Meja 01)
$qr_error_notice = '';
if (isset($_GET['meja']) && trim((string)$_GET['meja']) !== '') {
    $meja_found = kopi_iye_find_meja($koneksi, $_GET['meja']);
    if ($meja_found && $meja_found['status_meja'] === 'aktif') {
        $_SESSION['is_qr_mode']        = true;
        $_SESSION['qr_meja_id']        = (int)$meja_found['id_meja'];
        $_SESSION['qr_meja_kode']      = $meja_found['kode_meja'];
        $_SESSION['qr_meja_nama']      = $meja_found['nama_meja'];
        $_SESSION['qr_meja_area']      = $meja_found['area'];
        $_SESSION['qr_meja_kapasitas'] = (int)$meja_found['kapasitas'];
        $_SESSION['no_meja']           = $meja_found['nama_meja'];
    } elseif ($meja_found && $meja_found['status_meja'] !== 'aktif') {
        $qr_error_notice = 'Meja "' . $meja_found['nama_meja'] . '" saat ini sedang nonaktif. Silakan pilih meja lain atau hubungi kasir.';
    } else {
        $qr_error_notice = 'Kode QR meja "' . trim((string)$_GET['meja']) . '" tidak terdaftar. Silakan pilih nomor meja secara manual.';
    }
}

$is_qr_mode = !empty($_SESSION['is_qr_mode']) && !empty($_SESSION['qr_meja_nama']);
$qr_meja_id = (int)($_SESSION['qr_meja_id'] ?? 0);
$qr_meja_kode = $_SESSION['qr_meja_kode'] ?? '';
$qr_meja_nama = $_SESSION['qr_meja_nama'] ?? '';
$qr_meja_area = $_SESSION['qr_meja_area'] ?? '';
$qr_meja_kapasitas = (int)($_SESSION['qr_meja_kapasitas'] ?? 4);

// Daftar meja aktif dari database
$daftar_meja = kopi_iye_get_meja_list($koneksi, true);
$default_meja_nama = !empty($daftar_meja) ? $daftar_meja[0]['nama_meja'] : 'Meja 01';

// Reset Manual via URL jika diperlukan (tetap mempertahankan sesi meja QR jika aktif)
if (isset($_GET['reset_cart'])) {
    $_SESSION['cart_pelanggan'] = [];
    header("Location: index.php");
    exit;
}

// Inisialisasi Session Keranjang & Form Pelanggan
if (!isset($_SESSION['cart_pelanggan']) || !is_array($_SESSION['cart_pelanggan'])) {
    $_SESSION['cart_pelanggan'] = [];
}

// Safeguard: Bersihkan item jika ada format array lama
foreach ($_SESSION['cart_pelanggan'] as $k => $v) {
    if (!is_array($v)) {
        unset($_SESSION['cart_pelanggan'][$k]);
    }
}

// Simpan Nama & Meja secara otomatis di Session jika diisi (AJAX)
if (isset($_POST['save_info'])) {
    $_SESSION['nama_pemesan'] = mysqli_real_escape_string($koneksi, $_POST['nama_pemesan'] ?? '');
    if ($is_qr_mode) {
        $req_meja = trim($_POST['no_meja'] ?? $qr_meja_nama);
        $_SESSION['no_meja'] = ($req_meja === 'Takeaway') ? 'Takeaway' : $qr_meja_nama;
    } else {
        $_SESSION['no_meja'] = mysqli_real_escape_string($koneksi, $_POST['no_meja'] ?? $default_meja_nama);
    }
    echo "OK";
    exit;
}

// Fetch Data Menu untuk referensi kategori
$q_menu_all = mysqli_query($koneksi, "SELECT menu.*, kategori_menu.nama_kategori 
                                      FROM menu 
                                      LEFT JOIN kategori_menu ON menu.id_kategori = kategori_menu.id_kategori");
$menu_list_all = [];
while ($ma = mysqli_fetch_assoc($q_menu_all)) {
    $menu_list_all[$ma['id_menu']] = $ma;
}

// 1. Aksi Tambah ke Keranjang Pelanggan (dengan Varian & Catatan)
if (isset($_POST['add_cart_submit'])) {
    $id_m = (int)$_POST['id_menu'];
    $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';
    
    // Cek apakah menu ini makanan atau minuman (deteksi dari kategori & nama menu seperti burger, dll)
    $nama_m_check = $menu_list_all[$id_m]['nama_menu'] ?? '';
    $kat_check = strtolower($menu_list_all[$id_m]['nama_kategori'] ?? '');
    $is_makanan_check = kopi_iye_is_makanan($nama_m_check, $kat_check);
    $is_minuman = !$is_makanan_check;
    
    // Hanya ambil varian suhu jika kategorinya minuman
    $varian = ($is_minuman && isset($_POST['varian'])) ? $_POST['varian'] : '';

    if (isset($_POST['nama_pemesan']) && $_POST['nama_pemesan'] !== '') {
        $_SESSION['nama_pemesan'] = $_POST['nama_pemesan'];
    }
    if (!empty($_POST['no_meja'])) {
        if ($is_qr_mode) {
            $_SESSION['no_meja'] = ($_POST['no_meja'] === 'Takeaway') ? 'Takeaway' : $qr_meja_nama;
        } else {
            $_SESSION['no_meja'] = $_POST['no_meja'];
        }
    }

    $item_key = (string)$id_m;
    $label_variant = [];
    if (!empty($varian)) $label_variant[] = $varian;
    if (!empty($catatan)) $label_variant[] = $catatan;
    
    if (!empty($label_variant)) {
        $item_key .= " (" . implode(" - ", $label_variant) . ")";
    }

    if (isset($_SESSION['cart_pelanggan'][$item_key]) && is_array($_SESSION['cart_pelanggan'][$item_key])) {
        $_SESSION['cart_pelanggan'][$item_key]['qty'] += 1;
    } else {
        $_SESSION['cart_pelanggan'][$item_key] = [
            'id_menu' => $id_m,
            'qty' => 1,
            'variant_label' => implode(" - ", $label_variant)
        ];
    }
    header("Location: index.php");
    exit;
}

// 2. Aksi Kurang / Hapus dari Keranjang
if (isset($_GET['reduce_cart'])) {
    $key_red = $_GET['reduce_cart'];
    if (isset($_SESSION['cart_pelanggan'][$key_red]) && is_array($_SESSION['cart_pelanggan'][$key_red])) {
        $_SESSION['cart_pelanggan'][$key_red]['qty'] -= 1;
        if ($_SESSION['cart_pelanggan'][$key_red]['qty'] <= 0) {
            unset($_SESSION['cart_pelanggan'][$key_red]);
        }
    }
    header("Location: index.php");
    exit;
}

if (isset($_GET['add_again'])) {
    $key_add = $_GET['add_again'];
    if (isset($_SESSION['cart_pelanggan'][$key_add]) && is_array($_SESSION['cart_pelanggan'][$key_add])) {
        $_SESSION['cart_pelanggan'][$key_add]['qty'] += 1;
    }
    header("Location: index.php");
    exit;
}

// 3. Aksi Kirim Pesanan Pelanggan ke Kasir
$order_success = false;
$success_nama = "";
$success_meja = "";
$success_total = 0;

if (isset($_POST['kirim_pesanan'])) {
    $raw_no_meja = trim($_POST['no_meja'] ?? $default_meja_nama);
    if ($is_qr_mode && $raw_no_meja !== 'Takeaway') {
        $raw_no_meja = $qr_meja_nama;
    }
    $no_meja = mysqli_real_escape_string($koneksi, $raw_no_meja);
    $nama_pemesan = mysqli_real_escape_string($koneksi, trim($_POST['nama_pemesan'] ?? ''));
    
    $_SESSION['nama_pemesan'] = $nama_pemesan;
    $_SESSION['no_meja'] = $no_meja;
    
    $meja_dan_nama = $no_meja . " (" . $nama_pemesan . ")";
    $meja_matched = ($raw_no_meja !== 'Takeaway') ? kopi_iye_find_meja($koneksi, $raw_no_meja) : null;
    $id_meja_order = $meja_matched ? (int)$meja_matched['id_meja'] : ($is_qr_mode && $raw_no_meja !== 'Takeaway' ? $qr_meja_id : 0);
    
    if (!empty($_SESSION['cart_pelanggan']) && !empty($nama_pemesan)) {
        $shift_info = kopi_iye_get_shift_aktif($koneksi);
        $kasir_shift_nama = mysqli_real_escape_string($koneksi, $shift_info['nama_kasir']);
        $shift_label_aktif = mysqli_real_escape_string($koneksi, $shift_info['shift_nama']);

        $grand_subtotal = 0;
        foreach ($_SESSION['cart_pelanggan'] as $item_key => $data_cart) {
            if (!is_array($data_cart)) continue;
            
            $id_m = $data_cart['id_menu'];
            $qty = $data_cart['qty'];
            $var_text = $data_cart['variant_label'];

            $q_m = mysqli_query($koneksi, "SELECT nama_menu, harga FROM menu WHERE id_menu = '$id_m'");
            $d_m = mysqli_fetch_assoc($q_m);
            $harga = $d_m['harga'];
            $total = $harga * $qty;
            $grand_subtotal += $total;

            $menu_identifier = $id_m;
            if (!empty($var_text)) {
                $menu_identifier .= " [$var_text]";
            }
            $menu_identifier_esc = mysqli_real_escape_string($koneksi, $menu_identifier);

            $q_insert = "INSERT INTO pesanan (id_meja, nama_pelanggan, nama_pemesan, no_meja, id_menu, qty, total_harga, status_closing, status_barista, nama_kasir, shift_kasir, waktu_pesan) 
                         VALUES ('$id_meja_order', '$nama_pemesan', '$nama_pemesan', '$meja_dan_nama', '$menu_identifier_esc', '$qty', '$total', 'open', 'menunggu', '$kasir_shift_nama', '$shift_label_aktif', NOW())";
            mysqli_query($koneksi, $q_insert);
        }
        
        $order_success = true;
        $success_nama = $nama_pemesan;
        $success_meja = $no_meja;
        $success_total = $grand_subtotal;

        $_SESSION['cart_pelanggan'] = [];
    } else {
        echo "<script>alert('Mohon isi Nama Pemesan dan pilih menu terlebih dahulu!'); window.location='index.php';</script>";
        exit;
    }
}

// Fetch Stok Bahan Baku Dapur (Kalkulasi BOM)
$stok_dapur = [];
$q_stok_b = mysqli_query($koneksi, "SELECT * FROM bahan_baku");
while ($b = mysqli_fetch_assoc($q_stok_b)) {
    $stok_dapur[$b['id_bahan']] = (float)$b['stok_bahan'];
}

// Fetch Menu & Resep
$q_menu = mysqli_query($koneksi, "SELECT menu.*, kategori_menu.nama_kategori 
                                  FROM menu 
                                  LEFT JOIN kategori_menu ON menu.id_kategori = kategori_menu.id_kategori 
                                  ORDER BY kategori_menu.nama_kategori ASC, menu.nama_menu ASC");

$menu_list = [];
while ($m = mysqli_fetch_assoc($q_menu)) {
    $id_m = $m['id_menu'];
    $q_resep = mysqli_query($koneksi, "SELECT * FROM resep WHERE id_menu = '$id_m'");
    $sisa_porsi = (int)$m['stok'];
    
    if (mysqli_num_rows($q_resep) > 0) {
        $porsi_max_list = [];
        while ($r = mysqli_fetch_assoc($q_resep)) {
            $id_b = $r['id_bahan'];
            $butuh = (float)$r['jumlah_pakai'];
            $ada = $stok_dapur[$id_b] ?? 0;
            if ($butuh > 0) {
                $porsi_max_list[] = floor($ada / $butuh);
            }
        }
        if (!empty($porsi_max_list)) {
            $sisa_porsi = min($porsi_max_list);
        }
    }
    
    $m['sisa_porsi_calculated'] = max(0, $sisa_porsi);
    $menu_list[$id_m] = $m;
}

$saved_nama = $_SESSION['nama_pemesan'] ?? '';
$saved_meja = $_SESSION['no_meja'] ?? ($is_qr_mode ? $qr_meja_nama : $default_meja_nama);
$is_takeaway_init = ($saved_meja === 'Takeaway');

// Hitung ringkasan keranjang untuk badge, panel & indikator kartu menu
$cart_total_qty = 0;
$cart_grand_total = 0;
$cart_by_menu = [];
foreach ($_SESSION['cart_pelanggan'] as $ck => $cv) {
    if (!is_array($cv)) continue;
    $id_cm = (int)($cv['id_menu'] ?? 0);
    $qty_cm = (int)($cv['qty'] ?? 0);
    $it = $menu_list[$id_cm] ?? null;
    if ($it && $qty_cm > 0) {
        $cart_total_qty += $qty_cm;
        $cart_grand_total += ($it['harga'] * $qty_cm);
        if (!isset($cart_by_menu[$id_cm])) {
            $cart_by_menu[$id_cm] = [
                'qty' => 0,
                'last_key' => $ck
            ];
        }
        $cart_by_menu[$id_cm]['qty'] += $qty_cm;
        $cart_by_menu[$id_cm]['last_key'] = $ck;
    }
}

$open_orders_count = kopi_iye_get_open_count($koneksi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOPI IYE — Orders &amp; Menu Digital</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
</head>
<body data-page="customer" class="<?= $is_qr_mode ? 'qr-customer-mode' : ''; ?>">

<div class="app-shell">
    <!-- Left Sidebar (Disembunyikan otomatis saat pelanggan masuk via Scan QR Meja) -->
    <?php if (!$is_qr_mode): ?>
        <?php kopi_iye_sidebar('index', $open_orders_count); ?>
    <?php endif; ?>

    <!-- Main Workspace -->
    <div class="app-main">
        <?php if ($is_qr_mode): ?>
            <?php kopi_iye_customer_qr_topbar($qr_meja_nama, $qr_meja_area, $cart_total_qty); ?>
        <?php else: ?>
            <?php kopi_iye_topbar('Orders', 'Self-Order Pelanggan', $open_orders_count); ?>
        <?php endif; ?>

        <main class="app-content">
            <?php if ($qr_error_notice !== ''): ?>
            <div class="alert alert-warning border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between py-2 px-3 mb-3 small fw-semibold">
                <div>
                    <i class="fa-solid fa-triangle-exclamation me-1 text-warning"></i>
                    <?= htmlspecialchars($qr_error_notice); ?>
                </div>
                <a href="index.php" class="btn-close" style="font-size: 0.7rem;"></a>
            </div>
            <?php endif; ?>

            <?php if ($is_qr_mode): ?>
            <!-- Banner Selamat Datang Khusus Scan QR Meja -->
            <div class="qr-welcome-banner">
                <div class="d-flex align-items-center gap-3 position-relative min-w-0 flex-grow-1" style="z-index: 1;">
                    <div class="qr-welcome-icon">
                        <i class="fa-solid fa-qrcode"></i>
                    </div>
                    <div class="min-w-0 flex-grow-1">
                        <div class="small fw-bold text-uppercase" style="letter-spacing: 0.05em; opacity: 0.9; font-size: 0.68rem;">
                            Scan QR Berhasil &bull; Self-Order Digital
                        </div>
                        <h5 class="fw-extrabold mb-0 mt-1 text-break" style="font-weight: 800;">
                            Selamat Datang di <?= htmlspecialchars($qr_meja_nama); ?>!
                        </h5>
                        <div class="small text-break" style="opacity: 0.92; font-size: 0.76rem; line-height: 1.4;">
                            Nomor meja otomatis terisi (<?= htmlspecialchars($qr_meja_area); ?> &bull; <?= $qr_meja_kapasitas; ?> org). Silakan pilih menu di bawah ini.
                        </div>
                    </div>
                </div>
                <div class="position-relative d-flex align-items-center gap-2 flex-shrink-0" style="z-index: 1;">
                    <span class="badge bg-white text-danger fw-extrabold rounded-pill px-3 py-2 shadow-sm" style="font-size: 0.76rem;">
                        <i class="fa-solid fa-chair me-1"></i> <?= htmlspecialchars($qr_meja_kode); ?>
                    </span>
                </div>
            </div>
            <?php endif; ?>

            <div class="row g-4 align-items-start">

                <!-- LEFT / CENTER COLUMN: MENU CATALOG -->
                <div class="col-xl-8 col-lg-7">
                    <!-- Filter & Search Toolbar (Matching Reference Design) -->
                    <div class="catalog-toolbar">
                        <div class="category-pills-wrap" id="categoryPills">
                            <button type="button" class="cat-pill active" data-filter="all">All</button>
                            <button type="button" class="cat-pill" data-filter="kopi">Coffee</button>
                            <button type="button" class="cat-pill" data-filter="non-kopi">Non-Coffee</button>
                            <button type="button" class="cat-pill" data-filter="minuman">Semua Minuman</button>
                            <button type="button" class="cat-pill" data-filter="makanan">Food &amp; Snack</button>
                        </div>

                        <div class="toolbar-search-group">
                            <div class="search-box-modern">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="inputCari" placeholder="Search menu...">
                            </div>
                            <select id="filterStok" class="select-modern-filter">
                                <option value="all">Semua Stok</option>
                                <option value="instock">In stock only</option>
                            </select>
                        </div>
                    </div>

                    <!-- Product Grid (3 Columns Desktop like Reference) -->
                    <div class="row g-3" id="containerMenu">
                        <?php foreach ($menu_list as $id_m => $m): 
                            $kat_clean = strtolower($m['nama_kategori'] ?? 'umum');
                            $is_makanan = kopi_iye_is_makanan($m['nama_menu'], $kat_clean);
                            $is_minuman = !$is_makanan;
                            $kat_type = $is_makanan ? 'makanan' : 'minuman';

                            $visual = kopi_iye_menu_visual($m['nama_menu'], $kat_clean, $m['gambar'] ?? '');
                            $sub_cat = $visual['sub_cat']; // kopi | non-kopi | makanan
                            $sisa = $m['sisa_porsi_calculated'];
                            $tersedia = ($sisa > 0);
                            $safe_js_name = htmlspecialchars($m['nama_menu'], ENT_QUOTES);
                            $in_cart_info = $cart_by_menu[$id_m] ?? null;
                            $qty_in_cart = $in_cart_info ? (int)$in_cart_info['qty'] : 0;
                            $is_in_cart = ($qty_in_cart > 0);
                            $last_cart_key = $in_cart_info['last_key'] ?? '';
                        ?>
                        <div class="col-xl-4 col-md-6 item-card-menu"
                             data-category="<?= $kat_type; ?>"
                             data-subcat="<?= $sub_cat; ?>"
                             data-stock="<?= $tersedia ? '1' : '0'; ?>"
                             data-nama="<?= htmlspecialchars(strtolower($m['nama_menu'] . ' ' . ($m['deskripsi'] ?? ''))); ?>">
                            <div class="tave-product-card <?= $visual['glow']; ?> <?= !$tersedia ? 'out-of-stock' : ''; ?> <?= $is_in_cart ? 'in-cart' : ''; ?>">
                                <div>
                                    <!-- Top Meta: Category + Stock & Expand Icon -->
                                    <div class="card-top-meta">
                                        <span class="card-cat-label">
                                            <?= $sub_cat === 'kopi' ? 'Coffee' : ($sub_cat === 'non-kopi' ? 'Non-Coffee' : htmlspecialchars($m['nama_kategori'] ?? 'Food')); ?>
                                        </span>
                                        <div class="card-meta-right">
                                            <span class="stock-pill-mini <?= $tersedia ? 'available' : 'empty'; ?>">
                                                <?= $tersedia ? $sisa . ' porsi' : 'Habis'; ?>
                                            </span>
                                            <?php if ($tersedia): ?>
                                            <button type="button" class="btn-expand-icon" onclick="openOrderModal(<?= $id_m; ?>, '<?= $safe_js_name; ?>', '<?= $kat_type; ?>')" title="Pilih Varian & Catatan">
                                                <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <!-- Center Visual Stage -->
                                    <div class="card-visual-stage <?= $visual['has_photo'] ? 'has-photo' : ''; ?>" <?php if ($tersedia): ?>onclick="openOrderModal(<?= $id_m; ?>, '<?= $safe_js_name; ?>', '<?= $kat_type; ?>')"<?php endif; ?>>
                                        <?= $visual['media']; ?>
                                    </div>
                                </div>

                                <!-- Bottom Title, Price & + Button -->
                                <div class="card-bottom-info">
                                    <div>
                                        <h5 class="card-title-menu"><?= htmlspecialchars($m['nama_menu']); ?></h5>
                                        <?php if (!empty($m['deskripsi']) && $m['deskripsi'] !== '-'): ?>
                                            <p class="card-desc-menu"><?= htmlspecialchars($m['deskripsi']); ?></p>
                                        <?php endif; ?>
                                        <div class="card-price-menu">Rp <?= number_format($m['harga'], 0, ',', '.'); ?></div>
                                    </div>

                                    <?php if ($is_in_cart): ?>
                                        <div class="card-qty-controls">
                                            <a href="index.php?reduce_cart=<?= urlencode($last_cart_key); ?>" class="btn-minus-square" title="Kurangi dari Keranjang">
                                                <i class="fa-solid fa-minus"></i>
                                            </a>
                                            <span class="card-qty-count" title="<?= $qty_in_cart; ?> di keranjang"><?= $qty_in_cart; ?></span>
                                            <?php if ($tersedia): ?>
                                                <button type="button" class="btn-add-square in-cart" onclick="openOrderModal(<?= $id_m; ?>, '<?= $safe_js_name; ?>', '<?= $kat_type; ?>')" title="Tambah Lagi ke Pesanan">
                                                    <i class="fa-solid fa-plus"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($tersedia): ?>
                                        <button type="button" class="btn-add-square" onclick="openOrderModal(<?= $id_m; ?>, '<?= $safe_js_name; ?>', '<?= $kat_type; ?>')" title="Tambah ke Pesanan">
                                            <i class="fa-solid fa-plus"></i>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn-add-square" disabled title="Stok Habis">
                                            <i class="fa-solid fa-ban"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Empty Filter State -->
                    <div id="emptyFilterState" class="saas-card p-5 text-center d-none mt-2">
                        <i class="fa-solid fa-mug-saucer fa-2x text-muted mb-2 opacity-50"></i>
                        <h6 class="fw-bold mb-1">Menu tidak ditemukan</h6>
                        <p class="text-muted small mb-0">Coba ubah kata kunci pencarian atau kategori menu.</p>
                    </div>
                </div>

                <!-- RIGHT COLUMN: ORDER DETAIL PANEL (Matching Reference Design) -->
                <div class="col-xl-4 col-lg-5" id="orderDetailPanel">
                    <form method="POST" action="index.php" id="mainOrderForm" class="order-detail-panel">
                        <!-- Panel Header -->
                        <div class="order-panel-header">
                            <div>
                                <span class="order-panel-title">Order Detail</span>
                                <span class="order-code-tag">#SELF-ORDER</span>
                            </div>
                            <?php if (!empty($_SESSION['cart_pelanggan'])): ?>
                                <a href="index.php?reset_cart=1" class="btn btn-sm btn-light text-danger fw-bold rounded-3 py-1 px-2" style="font-size: 0.74rem;" onclick="return confirm('Kosongkan keranjang pesanan?');" title="Kosongkan Keranjang">
                                    <i class="fa-regular fa-trash-can me-1"></i>Reset
                                </a>
                            <?php else: ?>
                                <span class="text-muted"><i class="fa-solid fa-ellipsis-vertical"></i></span>
                            <?php endif; ?>
                        </div>

                        <!-- Dine-in / Takeaway Switcher -->
                        <div class="order-mode-switch">
                            <button type="button" class="mode-switch-btn <?= !$is_takeaway_init ? 'active' : ''; ?>" id="tabDineIn" onclick="setOrderMode('dinein')">
                                <i class="fa-solid fa-chair me-1"></i> Dine-in
                            </button>
                            <button type="button" class="mode-switch-btn <?= $is_takeaway_init ? 'active' : ''; ?>" id="tabTakeaway" onclick="setOrderMode('takeaway')">
                                <i class="fa-solid fa-bag-shopping me-1"></i> Takeaway
                            </button>
                        </div>

                        <!-- Hidden Actual no_meja Field Submitted to Backend -->
                        <input type="hidden" name="no_meja" id="pilihMeja" value="<?= htmlspecialchars($saved_meja); ?>">

                        <!-- Dine-in Table Selector -->
                        <div class="mb-3 <?= $is_takeaway_init ? 'd-none' : ''; ?>" id="boxMejaSelect">
                            <label class="field-label-clean">
                                <?= $is_qr_mode ? 'Nomor Meja (Otomatis dari Scan QR)' : 'Pilih Nomor Meja'; ?>
                            </label>
                            <?php if ($is_qr_mode): ?>
                                <div class="qr-locked-table-box">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 text-white" style="width: 34px; height: 34px; background: var(--brand-red); font-size: 0.9rem;">
                                            <i class="fa-solid fa-qrcode"></i>
                                        </span>
                                        <div>
                                            <div class="fw-extrabold text-dark" style="font-size: 0.92rem; font-weight: 800;"><?= htmlspecialchars($qr_meja_nama); ?></div>
                                            <div class="text-muted" style="font-size: 0.7rem;"><?= htmlspecialchars($qr_meja_kode); ?> &bull; <?= htmlspecialchars($qr_meja_area); ?></div>
                                        </div>
                                    </div>
                                    <span class="badge rounded-pill px-2 py-1" style="background: #FFFFFF; color: var(--brand-red); border: 1px solid var(--brand-red-border); font-size: 0.68rem; font-weight: 700;">
                                        <i class="fa-solid fa-lock me-1"></i>Terkunci QR
                                    </span>
                                </div>
                                <select id="selectMejaDineIn" class="d-none">
                                    <option value="<?= htmlspecialchars($qr_meja_nama); ?>" selected><?= htmlspecialchars($qr_meja_nama); ?></option>
                                </select>
                            <?php else: ?>
                                <select id="selectMejaDineIn" class="select-clean fw-bold">
                                    <?php 
                                    if (!empty($daftar_meja)) {
                                        foreach ($daftar_meja as $dm) {
                                            $mj = $dm['nama_meja'];
                                            $sel = ($saved_meja === $mj) ? 'selected' : '';
                                            echo "<option value='" . htmlspecialchars($mj, ENT_QUOTES) . "' $sel>" . htmlspecialchars($mj . ' (' . $dm['area'] . ')') . "</option>";
                                        }
                                    } else {
                                        $mejas_dine = ['Meja 01', 'Meja 02', 'Meja 03', 'Meja 04', 'Meja 05'];
                                        foreach ($mejas_dine as $mj) {
                                            $sel = ($saved_meja === $mj) ? 'selected' : '';
                                            echo "<option value='$mj' $sel>$mj</option>";
                                        }
                                    }
                                    ?>
                                </select>
                            <?php endif; ?>
                        </div>

                        <!-- Customer Name -->
                        <div class="mb-3">
                            <label class="field-label-clean">Customer name</label>
                            <input type="text" name="nama_pemesan" id="namaPemesan" class="input-clean" value="<?= htmlspecialchars($saved_nama); ?>" placeholder="Ketik nama kamu..." required>
                        </div>

                        <!-- Detail Item Section -->
                        <div class="d-flex justify-content-between align-items-center mb-2 pt-1">
                            <span class="field-label-clean m-0">Detail Item</span>
                            <span class="badge rounded-pill" style="background: var(--brand-red-soft); color: var(--brand-red); font-weight: 700; font-size: 0.72rem;">
                                <?= $cart_total_qty; ?> Porsi
                            </span>
                        </div>

                        <?php if (!empty($_SESSION['cart_pelanggan'])): ?>
                            <div class="detail-items-wrap">
                                <?php foreach ($_SESSION['cart_pelanggan'] as $item_key => $data_cart):
                                    if (!is_array($data_cart)) continue;
                                    $id_c = $data_cart['id_menu'];
                                    $qty_c = (int)$data_cart['qty'];
                                    $var_c = $data_cart['variant_label'];
                                    $item = $menu_list[$id_c] ?? null;
                                    if (!$item) continue;

                                    $thumb_vis = kopi_iye_menu_visual($item['nama_menu'], $item['nama_kategori'] ?? 'minuman', $item['gambar'] ?? '');
                                    $subtotal_c = $item['harga'] * $qty_c;
                                ?>
                                <div class="order-item-row">
                                    <div class="order-item-thumb <?= $thumb_vis['has_photo'] ? 'has-photo' : ''; ?>">
                                        <?= $thumb_vis['thumb']; ?>
                                    </div>
                                    <div class="order-item-info">
                                        <div class="order-item-name"><?= htmlspecialchars($item['nama_menu']); ?></div>
                                        <?php if (!empty($var_c)): ?>
                                            <div class="order-item-note">
                                                <span><?= htmlspecialchars($var_c); ?></span>
                                                <i class="fa-regular fa-pen-to-square" style="font-size: 0.68rem;"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div class="order-item-price">Rp <?= number_format($subtotal_c, 0, ',', '.'); ?></div>
                                    </div>
                                    <div class="qty-stepper-clean">
                                        <a href="index.php?reduce_cart=<?= urlencode($item_key); ?>" class="qty-btn-mini">-</a>
                                        <span class="qty-num-mini"><?= $qty_c; ?></span>
                                        <a href="index.php?add_again=<?= urlencode($item_key); ?>" class="qty-btn-mini">+</a>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Payment Detail Summary -->
                            <div class="field-label-clean mb-2">Payment detail</div>
                            <div class="payment-summary-box">
                                <div class="summary-line">
                                    <span>Subtotal (<?= $cart_total_qty; ?> items)</span>
                                    <strong>Rp <?= number_format($cart_grand_total, 0, ',', '.'); ?></strong>
                                </div>
                                <div class="summary-line">
                                    <span>Pembayaran</span>
                                    <strong>Kasir / Meja</strong>
                                </div>
                                <div class="summary-divider-dashed"></div>
                                <div class="summary-total-line">
                                    <span>Total</span>
                                    <span class="total-amount">Rp <?= number_format($cart_grand_total, 0, ',', '.'); ?></span>
                                </div>
                            </div>

                            <button type="submit" name="kirim_pesanan" class="btn-primary-red">
                                <span>Process order</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>
                        <?php else: ?>
                            <div class="text-center py-4 my-2 rounded-4" style="background: #FAFAFB; border: 1px dashed var(--border-default);">
                                <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 42px; height: 42px; border-radius: 12px; opacity: 0.85;" class="mb-2">
                                <div class="fw-bold small text-dark">Belum ada menu dipilih</div>
                                <p class="text-muted mb-0 mt-1" style="font-size: 0.74rem;">Klik tombol <strong>+</strong> pada kartu menu untuk menambahkan pesanan.</p>
                            </div>
                            <button type="button" class="btn-primary-red mt-3" disabled>
                                <span>Process order</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>
                        <?php endif; ?>
                    </form>
                </div>

            </div>
        </main>
    </div>
</div>

<!-- Mobile Floating Cart Shortcut -->
<a href="#orderDetailPanel" class="mobile-cart-bar <?= $cart_total_qty > 0 ? 'has-items' : ''; ?>">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-white text-danger fw-extrabold rounded-pill px-2 py-1"><?= $cart_total_qty; ?></span>
        <span class="fw-bold small">Rp <?= number_format($cart_grand_total, 0, ',', '.'); ?></span>
    </div>
    <span class="fw-bold small">Lihat Order Detail <i class="fa-solid fa-arrow-down ms-1"></i></span>
</a>

<!-- Modal Pilihan Varian & Catatan -->
<div class="modal fade" id="modalOption" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <form method="POST" action="index.php">
                <input type="hidden" name="id_menu" id="modalIdMenu">
                <input type="hidden" name="nama_pemesan" id="modalHiddenNama">
                <input type="hidden" name="no_meja" id="modalHiddenMeja">
                
                <div class="modal-header border-bottom px-3 px-sm-4 py-3 bg-white">
                    <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1 pe-2">
                        <img src="logo-kopi-iye.jpg" alt="Kopi Iye" class="flex-shrink-0" style="width: 30px; height: 30px; border-radius: 8px;">
                        <div class="min-w-0">
                            <h6 class="modal-title fw-bold m-0 text-dark text-break" id="modalNamaMenu">Pilih Varian &amp; Catatan</h6>
                            <small class="text-muted d-block text-truncate" style="font-size: 0.72rem;">Sesuaikan pesanan kamu</small>
                        </div>
                    </div>
                    <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-3 p-sm-4">
                    <div id="boxSuhu" class="mb-3">
                        <label class="field-label-clean mb-2">Pilih Penyajian (Varian)</label>
                        <div class="d-flex gap-2">
                            <div class="variant-radio-card">
                                <input type="radio" name="varian" id="varIce" value="Ice">
                                <label class="variant-radio-label" for="varIce">
                                    <i class="fa-solid fa-snowflake"></i>
                                    <span>Ice <span class="d-none d-sm-inline">(Dingin)</span></span>
                                </label>
                            </div>
                            <div class="variant-radio-card">
                                <input type="radio" name="varian" id="varHot" value="Hot">
                                <label class="variant-radio-label" for="varHot">
                                    <i class="fa-solid fa-mug-hot"></i>
                                    <span>Hot <span class="d-none d-sm-inline">(Hangat)</span></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="field-label-clean">Catatan Khusus (Opsional)</label>
                        <input type="text" name="catatan" id="modalCatatan" class="input-clean" placeholder="Contoh: Less sugar, less ice...">
                    </div>

                    <!-- Saran Catatan Khusus Minuman -->
                    <div id="presetNotesMinuman" class="d-flex flex-wrap gap-1 mt-2">
                        <button type="button" class="note-preset-chip" onclick="appendNote('Less Sugar')">Less Sugar</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('Normal Sugar')">Normal Sugar</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('No Sugar')">No Sugar</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('Less Ice')">Less Ice</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('Normal Ice')">Normal Ice</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('Extra Ice')">Extra Ice</button>
                    </div>

                    <!-- Saran Catatan Khusus Makanan (Burger, Mie, Nasi, Snack, dll) -->
                    <div id="presetNotesMakanan" class="d-flex flex-wrap gap-1 mt-2 d-none">
                        <button type="button" class="note-preset-chip" onclick="appendNote('Tidak Pedas')">Tidak Pedas</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('Extra Pedas')">Extra Pedas</button>
                        <button type="button" class="note-preset-chip" onclick="appendNote('Saus Pisah')">Saus Pisah</button>
                    </div>
                </div>

                <div class="modal-footer border-0 px-3 px-sm-4 pb-3 pb-sm-4 pt-0">
                    <button type="submit" name="add_cart_submit" class="btn-primary-red">
                        <i class="fa-solid fa-plus"></i>
                        <span>Tambahkan ke Order Detail</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Pesanan Berhasil -->
<?php if ($order_success): 
    $shift_pel_info = kopi_iye_get_shift_aktif($koneksi);
?>
<div class="modal fade show d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(3px);">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content rounded-4 border-0 p-4 text-center shadow-lg">
            <div class="mx-auto mb-3" style="width: 64px; height: 64px; border-radius: 18px; overflow: hidden; box-shadow: 0 10px 20px rgba(235,31,42,0.25);">
                <img src="logo-kopi-iye.jpg" alt="Kopi Iye" class="w-100 h-100" style="object-fit: cover;">
            </div>
            <div class="mb-2">
                <span class="badge rounded-pill px-3 py-1" style="background: #ECFDF5; color: #059669; font-weight: 700;">
                    <i class="fa-solid fa-bell-concierge me-1"></i> Masuk ke Barista &amp; Dapur
                </span>
            </div>
            <h4 class="fw-extrabold mb-1" style="font-weight: 800;">Pesanan Terkirim!</h4>
            <p class="text-muted small mb-2">
                Atas nama <strong><?= htmlspecialchars($success_nama); ?></strong> • <strong><?= htmlspecialchars($success_meja); ?></strong>
            </p>
            <div class="small text-muted mb-3">
                Dilayani oleh: <strong><?= htmlspecialchars($shift_pel_info['nama_kasir']); ?></strong> (<?= htmlspecialchars($shift_pel_info['shift_nama']); ?>)
            </div>
            <div class="p-3 rounded-3 mb-3" style="background: #FAFAFB; border: 1px dashed var(--border-default);">
                <div class="small text-muted">Total Estimasi Tagihan</div>
                <div class="fs-5 fw-extrabold" style="color: var(--brand-red); font-weight: 800;">Rp <?= number_format($success_total, 0, ',', '.'); ?></div>
            </div>
            <a href="index.php?reset_cart=1" class="btn-primary-red">
                <span>Selesai / Pesan Lagi</span>
                <i class="fa-solid fa-check"></i>
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php kopi_iye_layout_scripts(); ?>
<script>
    const IS_QR_MODE = <?= json_encode($is_qr_mode); ?>;
    const QR_MEJA_NAMA = <?= json_encode($qr_meja_nama); ?>;

    document.addEventListener('DOMContentLoaded', function() {
        const inputNama = document.getElementById('namaPemesan');
        const hiddenMeja = document.getElementById('pilihMeja');
        const selectDineIn = document.getElementById('selectMejaDineIn');

        // Restore nama from localStorage if session empty
        if (localStorage.getItem('kopi_nama') && !inputNama.value) {
            inputNama.value = localStorage.getItem('kopi_nama');
        }
        // Jangan timpa meja dari localStorage jika sedang dalam Mode Scan QR
        if (!IS_QR_MODE && localStorage.getItem('kopi_meja') && !<?= json_encode(!empty($_SESSION['no_meja'])); ?>) {
            const storedMeja = localStorage.getItem('kopi_meja');
            hiddenMeja.value = storedMeja;
            if (storedMeja === 'Takeaway') {
                setOrderMode('takeaway', false);
            } else {
                selectDineIn.value = storedMeja;
                setOrderMode('dinein', false);
            }
        }

        let saveTimer = null;
        function syncCustomerInfo() {
            localStorage.setItem('kopi_nama', inputNama.value);
            localStorage.setItem('kopi_meja', hiddenMeja.value);

            clearTimeout(saveTimer);
            saveTimer = setTimeout(() => {
                const fd = new FormData();
                fd.append('save_info', '1');
                fd.append('nama_pemesan', inputNama.value);
                fd.append('no_meja', hiddenMeja.value);
                fetch('index.php', { method: 'POST', body: fd }).catch(() => {});
            }, 250);
        }

        inputNama.addEventListener('input', syncCustomerInfo);
        selectDineIn.addEventListener('change', function() {
            hiddenMeja.value = this.value;
            syncCustomerInfo();
        });

        window.syncCustomerInfoGlobal = syncCustomerInfo;

        // Live Category, Search & Stock Filtering
        const pills = document.querySelectorAll('#categoryPills .cat-pill');
        const searchInput = document.getElementById('inputCari');
        const stockSelect = document.getElementById('filterStok');
        const cards = document.querySelectorAll('.item-card-menu');
        const emptyState = document.getElementById('emptyFilterState');
        let activeCat = 'all';

        function applyFilters() {
            const q = (searchInput.value || '').toLowerCase().trim();
            const onlyStock = (stockSelect.value === 'instock');
            let visibleCount = 0;

            cards.forEach(card => {
                const cat = card.dataset.category;
                const subcat = card.dataset.subcat;
                const nama = card.dataset.nama || '';
                const inStock = card.dataset.stock === '1';

                let matchCat = (activeCat === 'all') || (cat === activeCat) || (subcat === activeCat);
                let matchQuery = !q || nama.includes(q);
                let matchStock = !onlyStock || inStock;

                if (matchCat && matchQuery && matchStock) {
                    card.classList.remove('d-none');
                    visibleCount++;
                } else {
                    card.classList.add('d-none');
                }
            });

            if (emptyState) {
                emptyState.classList.toggle('d-none', visibleCount > 0);
            }
        }

        pills.forEach(btn => {
            btn.addEventListener('click', function() {
                pills.forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                activeCat = this.dataset.filter;
                applyFilters();
            });
        });

        searchInput.addEventListener('input', applyFilters);
        stockSelect.addEventListener('change', applyFilters);
    });

    function setOrderMode(mode, sync = true) {
        const tabDine = document.getElementById('tabDineIn');
        const tabTake = document.getElementById('tabTakeaway');
        const boxMeja = document.getElementById('boxMejaSelect');
        const hiddenMeja = document.getElementById('pilihMeja');
        const selectDineIn = document.getElementById('selectMejaDineIn');

        if (mode === 'takeaway') {
            tabTake.classList.add('active');
            tabDine.classList.remove('active');
            boxMeja.classList.add('d-none');
            hiddenMeja.value = 'Takeaway';
        } else {
            tabDine.classList.add('active');
            tabTake.classList.remove('active');
            boxMeja.classList.remove('d-none');
            hiddenMeja.value = IS_QR_MODE ? QR_MEJA_NAMA : (selectDineIn.value || 'Meja 01');
        }

        if (sync && window.syncCustomerInfoGlobal) {
            window.syncCustomerInfoGlobal();
        }
    }

    function appendNote(text) {
        const inp = document.getElementById('modalCatatan');
        if (!inp.value.trim()) {
            inp.value = text;
        } else if (!inp.value.toLowerCase().includes(text.toLowerCase())) {
            inp.value = inp.value.trim() + ', ' + text;
        }
    }

    function openOrderModal(id, nama, type) {
        document.getElementById('modalIdMenu').value = id;
        document.getElementById('modalNamaMenu').innerText = nama;
        const inpCatatan = document.getElementById('modalCatatan');
        inpCatatan.value = '';
        
        document.getElementById('modalHiddenNama').value = document.getElementById('namaPemesan').value;
        document.getElementById('modalHiddenMeja').value = document.getElementById('pilihMeja').value;

        const boxSuhu = document.getElementById('boxSuhu');
        const varIce = document.getElementById('varIce');
        const varHot = document.getElementById('varHot');
        const presetMinuman = document.getElementById('presetNotesMinuman');
        const presetMakanan = document.getElementById('presetNotesMakanan');

        if (type === 'minuman') {
            boxSuhu.style.display = 'block';
            varIce.checked = true;
            inpCatatan.placeholder = 'Contoh: Less sugar, less ice, pisah es...';
            presetMinuman.classList.remove('d-none');
            presetMakanan.classList.add('d-none');
        } else {
            boxSuhu.style.display = 'none';
            varIce.checked = false;
            varHot.checked = false;
            inpCatatan.placeholder = 'Contoh: Tidak pedas, ekstra pedas, saus pisah...';
            presetMinuman.classList.add('d-none');
            presetMakanan.classList.remove('d-none');
        }

        var myModal = new bootstrap.Modal(document.getElementById('modalOption'));
        myModal.show();
    }
</script>
</body>
</html>
