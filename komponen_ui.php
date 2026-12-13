<?php
/**
 * Komponen UI & Ilustrasi Visual Menu — KOPI IYE POS
 * Mengusung desain modern POS (referensi Tave) dengan identitas Merah Kopi Iye (#EB1F2A)
 */

if (!function_exists('kopi_iye_get_open_count')) {
    function kopi_iye_get_open_count($koneksi) {
        $q = @mysqli_query($koneksi, "SELECT COUNT(DISTINCT no_meja) AS cnt FROM pesanan WHERE status_closing = 'open'");
        if ($q && ($r = mysqli_fetch_assoc($q))) {
            return (int)($r['cnt'] ?? 0);
        }
        return 0;
    }
}

if (!function_exists('kopi_iye_is_makanan')) {
    /**
     * Deteksi cerdas apakah suatu menu termasuk Makanan/Snack (berdasarkan kategori maupun nama menu seperti Burger, Mie, Nasi, dll)
     */
    function kopi_iye_is_makanan($nama_menu, $kategori = '') {
        $n = strtolower(trim($nama_menu));
        $k = strtolower(trim($kategori));
        if (strpos($k, 'makanan') !== false || strpos($k, 'food') !== false || strpos($k, 'snack') !== false || strpos($k, 'cemilan') !== false) {
            return true;
        }
        if (preg_match('/(mie|nasi|burger|pizza|kentang|roti|toast|croissant|pisang|sosis|cireng|dimsum|rice|bowl|snack|kue|cake|fries|ayam|chicken|beef|steak|spaghetti|pasta|waffle|pancake|tahu|tempe|risol|pastel|donat|donut|cookies|brownies|sandwich|kebab|hotdog)/i', $n)) {
            return true;
        }
        return false;
    }
}

if (!function_exists('kopi_iye_sidebar')) {
    function kopi_iye_sidebar($active_page = 'index', $open_orders_count = 0) {
        global $koneksi;
        $is_logged_in = !empty($_SESSION['admin_logged_in']);
        $shift_info = function_exists('kopi_iye_get_shift_aktif') && isset($koneksi) ? kopi_iye_get_shift_aktif($koneksi) : [
            'shift_nama' => 'Shift 1 (08:00 - 16:00)',
            'nama_kasir' => $_SESSION['nama_admin'] ?? 'Kopi Iye Crew'
        ];
        $admin_name = $shift_info['nama_kasir'];
        $admin_sub  = $shift_info['shift_nama'];
        ?>
        <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleMobileSidebar(false)"></div>

        <aside class="app-sidebar" id="appSidebar">
            <!-- Brand Top Header -->
            <div class="sidebar-brand-header">
                <a href="index.php" class="brand-link">
                    <div class="brand-logo-box">
                        <img src="logo-kopi-iye.jpg" alt="Logo Kopi Iye">
                    </div>
                    <div class="brand-title-wrap">
                        <span class="brand-title">Kopi Iye</span>
                        <span class="brand-subtitle">POS &amp; Cafe System</span>
                    </div>
                </a>
                <button type="button" class="btn-sidebar-toggle" onclick="toggleSidebarCollapse()" title="Sembunyikan / Tampilkan Sidebar">
                    <i class="fa-solid fa-table-columns"></i>
                </button>
            </div>

            <!-- Navigation Menu -->
            <div class="sidebar-scroll">
                <div class="nav-section-label">
                    <span>Main Menu</span>
                    <i class="fa-solid fa-chevron-down" style="font-size: 0.62rem;"></i>
                </div>

                <a href="index.php" class="side-nav-link <?= $active_page === 'index' ? 'active' : ''; ?>">
                    <span class="nav-icon"><i class="fa-solid fa-cart-shopping"></i></span>
                    <span>Orders (Pelanggan)</span>
                </a>

                <a href="kasir.php" class="side-nav-link <?= $active_page === 'kasir' ? 'active' : ''; ?>">
                    <span class="nav-icon"><i class="fa-solid fa-cash-register"></i></span>
                    <span>Point of Sale (Kasir)</span>
                </a>

                <a href="meja_qr.php" class="side-nav-link <?= $active_page === 'meja_qr' ? 'active' : ''; ?>">
                    <span class="nav-icon"><i class="fa-solid fa-qrcode"></i></span>
                    <span>Meja &amp; QR Menu</span>
                </a>

                <div class="nav-section-label mt-2">
                    <span>Barista &amp; Dapur</span>
                    <i class="fa-solid fa-chevron-down" style="font-size: 0.62rem;"></i>
                </div>

                <a href="barista.php" class="side-nav-link <?= $active_page === 'barista' ? 'active' : ''; ?>">
                    <span class="nav-icon"><i class="fa-solid fa-bell-concierge"></i></span>
                    <span>Antrean Barista &amp; Dapur</span>
                    <span class="nav-badge-count <?= $open_orders_count > 0 ? '' : 'd-none'; ?>" id="sidebarOpenBadge"><?= $open_orders_count; ?></span>
                </a>

                <a href="bahan_baku.php" class="side-nav-link <?= $active_page === 'dapur' ? 'active' : ''; ?>">
                    <span class="nav-icon"><i class="fa-solid fa-layer-group"></i></span>
                    <span>Stok &amp; Resep (BOM)</span>
                </a>

                <div class="nav-section-label mt-2">
                    <span>Finance &amp; Owner</span>
                    <i class="fa-solid fa-chevron-down" style="font-size: 0.62rem;"></i>
                </div>

                <a href="laporan.php" class="side-nav-link <?= $active_page === 'laporan' ? 'active' : ''; ?>">
                    <span class="nav-icon"><i class="fa-solid fa-chart-simple"></i></span>
                    <span>Overview &amp; Laporan</span>
                </a>
            </div>

            <!-- Sidebar Footer -->
            <div class="sidebar-footer">
                <a href="javascript:void(0)" onclick="toggleSidebarCollapse()" class="side-nav-link d-none d-lg-flex">
                    <span class="nav-icon"><i class="fa-solid fa-expand"></i></span>
                    <span>Layar Penuh</span>
                </a>

                <?php if ($is_logged_in): ?>
                    <a href="logout.php" class="side-nav-link logout-link" onclick="return confirm('Keluar dari sesi Admin/Kasir?');">
                        <span class="nav-icon"><i class="fa-solid fa-arrow-right-from-bracket"></i></span>
                        <span>Logout</span>
                    </a>
                <?php else: ?>
                    <a href="login.php" class="side-nav-link logout-link">
                        <span class="nav-icon"><i class="fa-solid fa-right-to-bracket"></i></span>
                        <span>Login Admin</span>
                    </a>
                <?php endif; ?>

                <a href="kasir.php#panelShiftKasir" class="sidebar-profile-card text-decoration-none" title="Klik untuk atur Shift Operasional">
                    <div class="profile-avatar">
                        <img src="logo-kopi-iye.jpg" alt="Kopi Iye">
                    </div>
                    <div class="profile-meta">
                        <div class="profile-name">Kasir: <?= htmlspecialchars($admin_name); ?></div>
                        <div class="profile-role"><?= htmlspecialchars($admin_sub); ?></div>
                    </div>
                    <i class="fa-solid fa-clock text-muted" style="font-size: 0.75rem;"></i>
                </a>
            </div>
        </aside>
        <?php
    }
}

if (!function_exists('kopi_iye_topbar')) {
    function kopi_iye_topbar($page_title, $subtitle_pill = '', $open_orders_count = 0, $extra_right_html = '') {
        global $koneksi;
        $shift_info = function_exists('kopi_iye_get_shift_aktif') && isset($koneksi) ? kopi_iye_get_shift_aktif($koneksi) : [
            'shift_nama' => 'Shift 1 (08:00 - 16:00)',
            'nama_kasir' => 'Kasir'
        ];
        ?>
        <header class="app-topbar">
            <div class="topbar-left">
                <!-- Mobile Drawer Button -->
                <button type="button" class="topbar-icon-btn d-lg-none" onclick="toggleMobileSidebar(true)" aria-label="Buka Menu">
                    <i class="fa-solid fa-bars"></i>
                </button>

                <!-- Desktop Expand Button (visible when sidebar collapsed) -->
                <button type="button" class="topbar-icon-btn topbar-expand-btn d-none" onclick="toggleSidebarCollapse()" title="Tampilkan Sidebar">
                    <i class="fa-solid fa-table-columns"></i>
                </button>

                <h1 class="topbar-page-title"><?= htmlspecialchars($page_title); ?></h1>
                <?php if (!empty($subtitle_pill)): ?>
                    <span class="topbar-subtitle-pill d-none d-sm-inline-block"><?= htmlspecialchars($subtitle_pill); ?></span>
                <?php endif; ?>
            </div>

            <div class="topbar-right">
                <?= $extra_right_html; ?>

                <a href="kasir.php#panelShiftKasir" class="topbar-cafe-pill d-none d-md-inline-flex" title="Petugas Shift Kasir Aktif">
                    <span class="cafe-status-tag"><i class="fa-solid fa-id-badge me-1"></i><?= htmlspecialchars($shift_info['shift_nama']); ?></span>
                    <span class="cafe-pill-name"><?= htmlspecialchars($shift_info['nama_kasir']); ?></span>
                </a>

                <a href="barista.php" class="topbar-icon-btn" title="Antrean Barista & Dapur">
                    <i class="fa-solid fa-bell-concierge"></i>
                    <span class="topbar-dot-badge <?= $open_orders_count > 0 ? '' : 'd-none'; ?>" id="topbarOpenBadge"><?= $open_orders_count; ?></span>
                </a>

                <a href="bahan_baku.php" class="topbar-icon-btn d-none d-sm-inline-flex" title="Cek Stok Bahan Baku Dapur">
                    <i class="fa-solid fa-flask"></i>
                </a>

                <div class="topbar-divider d-none d-sm-block"></div>

                <div class="topbar-cafe-pill">
                    <span class="cafe-status-tag d-none d-sm-inline-block">Open</span>
                    <span class="cafe-pill-name d-none d-lg-inline">Kopi Iye</span>
                    <img src="logo-kopi-iye.jpg" alt="Logo" style="width: 22px; height: 22px; border-radius: 6px; object-fit: cover;">
                </div>
            </div>
        </header>
        <?php
    }
}

if (!function_exists('kopi_iye_customer_qr_topbar')) {
    /**
     * Topbar bersih khusus Pelanggan yang masuk melalui Scan QR Code di Meja
     * (Menyembunyikan menu internal Kasir/Barista/Owner agar fokus ke pemesanan)
     */
    function kopi_iye_customer_qr_topbar($meja_nama, $meja_area = '', $cart_total_qty = 0) {
        ?>
        <header class="app-topbar qr-customer-topbar">
            <div class="topbar-left">
                <a href="index.php" class="brand-link">
                    <div class="brand-logo-box">
                        <img src="logo-kopi-iye.jpg" alt="Logo Kopi Iye">
                    </div>
                    <div class="brand-title-wrap">
                        <span class="brand-title">Kopi Iye</span>
                        <span class="brand-subtitle d-none d-sm-block">QR Digital Menu</span>
                    </div>
                </a>
                <span class="qr-table-pill-top">
                    <i class="fa-solid fa-qrcode"></i>
                    <span class="text-truncate"><?= htmlspecialchars($meja_nama); ?></span>
                    <?php if (!empty($meja_area)): ?>
                        <span class="d-none d-md-inline opacity-75">&bull; <?= htmlspecialchars($meja_area); ?></span>
                    <?php endif; ?>
                </span>
            </div>

            <div class="topbar-right">
                <a href="#orderDetailPanel" class="btn btn-sm fw-bold rounded-3 px-2 px-sm-3 py-2 d-inline-flex align-items-center gap-2 text-white flex-shrink-0" style="background: var(--brand-red); font-size: 0.78rem;">
                    <i class="fa-solid fa-bag-shopping"></i>
                    <span class="d-none d-sm-inline">Keranjang</span>
                    <span class="badge bg-white text-danger rounded-pill"><?= (int)$cart_total_qty; ?></span>
                </a>
                <a href="index.php?exit_qr=1" class="topbar-icon-btn flex-shrink-0" title="Keluar dari Mode QR Meja (Kembali ke Panel POS)">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i>
                </a>
            </div>
        </header>
        <?php
    }
}

if (!function_exists('kopi_iye_menu_photo_url')) {
    /**
     * Validasi & hasilkan URL relatif aman untuk foto menu yang tersimpan di folder images/
     */
    function kopi_iye_menu_photo_url($gambar = '') {
        $raw = trim((string)$gambar);
        if ($raw === '') return '';
        $rel = (strpos($raw, '/') === false && strpos($raw, '\\') === false)
            ? 'images/' . $raw
            : str_replace('\\', '/', $raw);
        $rel = ltrim($rel, '/');
        if (strpos($rel, '..') !== false) return '';

        $abs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($abs)) return '';

        $segments = array_map('rawurlencode', explode('/', $rel));
        return implode('/', $segments);
    }
}

if (!function_exists('kopi_iye_menu_visual')) {
    /**
     * Menghasilkan foto produk (jika tersedia di DB & file ada) atau fallback ilustrasi SVG Cup / Food
     */
    function kopi_iye_menu_visual($nama_menu, $kategori = 'minuman', $gambar = '') {
        static $svg_seq = 0;
        $svg_seq++;
        $gid = 'ki_grad_' . $svg_seq;

        $photo_url = kopi_iye_menu_photo_url($gambar);
        $has_photo = ($photo_url !== '');
        $alt_safe = htmlspecialchars($nama_menu, ENT_QUOTES);
        $img_card = $has_photo ? '<img src="' . $photo_url . '" alt="' . $alt_safe . '" class="card-menu-photo" loading="lazy">' : '';
        $img_thumb = $has_photo ? '<img src="' . $photo_url . '" alt="' . $alt_safe . '" class="thumb-menu-photo" loading="lazy">' : '';

        $n = strtolower($nama_menu);
        $k = strtolower($kategori);
        $is_food = kopi_iye_is_makanan($nama_menu, $kategori);

        // Makanan Visuals
        if ($is_food) {
            if (preg_match('/(burger|sandwich|roti|toast|croissant)/', $n)) {
                $svg = '
                <svg viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <ellipse cx="60" cy="96" rx="44" ry="12" fill="#F3F4F6"/>
                    <ellipse cx="60" cy="93" rx="40" ry="10" fill="#FFFFFF" stroke="#E5E7EB" stroke-width="1.5"/>
                    <path d="M28 74C28 79.5 36 84 60 84C84 84 92 79.5 92 74H28Z" fill="#D97706"/>
                    <rect x="26" y="65" width="68" height="9" rx="4.5" fill="#78350F"/>
                    <path d="M25 65L35 70L48 64L62 71L76 64L95 66" stroke="#FBBF24" stroke-width="4" stroke-linecap="round"/>
                    <path d="M24 61C30 57 38 63 45 60C52 57 60 63 68 60C76 57 86 62 96 59" stroke="#16A34A" stroke-width="4.5" stroke-linecap="round"/>
                    <path d="M28 57C28 38 41 28 60 28C79 28 92 38 92 57H28Z" fill="url(#' . $gid . ')"/>
                    <ellipse cx="50" cy="38" rx="2.2" ry="1.2" fill="#FEF3C7"/>
                    <ellipse cx="62" cy="35" rx="2.2" ry="1.2" fill="#FEF3C7"/>
                    <ellipse cx="72" cy="40" rx="2.2" ry="1.2" fill="#FEF3C7"/>
                    <ellipse cx="56" cy="44" rx="2.2" ry="1.2" fill="#FEF3C7"/>
                    <defs>
                        <linearGradient id="' . $gid . '" x1="60" y1="28" x2="60" y2="57" gradientUnits="userSpaceOnUse">
                            <stop stop-color="#F59E0B"/>
                            <stop offset="1" stop-color="#D97706"/>
                        </linearGradient>
                    </defs>
                </svg>';
                return [
                    'svg' => $svg,
                    'media' => $has_photo ? $img_card : $svg,
                    'thumb' => $has_photo ? $img_thumb : $svg,
                    'has_photo' => $has_photo,
                    'photo_url' => $photo_url,
                    'glow' => 'glow-food',
                    'sub_cat' => 'makanan'
                ];
            }

            // Default Food Bowl / Gourmet Dish
            $svg = '
            <svg viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg">
                <ellipse cx="60" cy="96" rx="44" ry="11" fill="#F1F5F9"/>
                <ellipse cx="60" cy="60" rx="40" ry="17" fill="#FFFBEB" stroke="#FDE68A" stroke-width="2"/>
                <path d="M32 58C38 46 50 42 62 44C74 46 84 50 88 58" fill="#F59E0B"/>
                <circle cx="48" cy="54" r="9" fill="#FEF3C7"/>
                <circle cx="48" cy="54" r="4.5" fill="#EA580C"/>
                <path d="M63 50C68 47 76 49 79 55" stroke="#16A34A" stroke-width="4" stroke-linecap="round"/>
                <path d="M58 57C64 55 72 56 77 60" stroke="#DC2626" stroke-width="3.5" stroke-linecap="round"/>
                <path d="M20 60C20 82 36 93 60 93C84 93 100 82 100 60H20Z" fill="url(#' . $gid . ')"/>
                <path d="M24 66H96" stroke="#FCA5A5" stroke-opacity="0.45" stroke-width="1.5"/>
                <rect x="49" y="72" width="22" height="10" rx="5" fill="#FFFFFF" fill-opacity="0.92"/>
                <text x="60" y="79.5" text-anchor="middle" fill="#EB1F2A" font-size="6.5" font-weight="800" font-family="sans-serif">IYE</text>
                <defs>
                    <linearGradient id="' . $gid . '" x1="60" y1="60" x2="60" y2="93" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#EB1F2A"/>
                        <stop offset="1" stop-color="#991B1B"/>
                    </linearGradient>
                </defs>
            </svg>';
            return [
                'svg' => $svg,
                'media' => $has_photo ? $img_card : $svg,
                'thumb' => $has_photo ? $img_thumb : $svg,
                'has_photo' => $has_photo,
                'photo_url' => $photo_url,
                'glow' => 'glow-food',
                'sub_cat' => 'makanan'
            ];
        }

        // Determine Drink Flavor Palette
        $grad_id = $gid;
        $top_color = '#C69C72';
        $mid_color = '#8C583A';
        $bot_color = '#F5EBE0';
        $glow = 'glow-kopi';
        $sub_cat = 'non-kopi';

        if (strpos($n, 'americano') !== false || strpos($n, 'espresso') !== false || strpos($n, 'cold brew') !== false || strpos($n, 'hitam') !== false || strpos($n, 'black') !== false) {
            $top_color = '#78350F';
            $mid_color = '#291306';
            $bot_color = '#451A03';
            $glow = 'glow-kopi';
            $sub_cat = 'kopi';
        } elseif (strpos($n, 'kopi') !== false || strpos($n, 'coffee') !== false || strpos($n, 'latte') !== false || strpos($n, 'cappuccino') !== false || strpos($n, 'macchiato') !== false || strpos($n, 'butterscotch') !== false || strpos($n, 'caramel') !== false) {
            $top_color = '#9A5B37';
            $mid_color = '#C89B7B';
            $bot_color = '#F7EFE6';
            $glow = 'glow-kopi';
            $sub_cat = 'kopi';
        } elseif (strpos($n, 'matcha') !== false || strpos($n, 'green') !== false) {
            $top_color = '#86EFAC';
            $mid_color = '#16A34A';
            $bot_color = '#F0FDF4';
            $glow = 'glow-matcha';
            $sub_cat = 'non-kopi';
        } elseif (strpos($n, 'red') !== false || strpos($n, 'velvet') !== false || strpos($n, 'strawberry') !== false || strpos($n, 'berry') !== false) {
            $top_color = '#FDA4AF';
            $mid_color = '#E11D48';
            $bot_color = '#FFF1F2';
            $glow = 'glow-red';
            $sub_cat = 'non-kopi';
        } elseif (strpos($n, 'taro') !== false || strpos($n, 'ube') !== false) {
            $top_color = '#D8B4FE';
            $mid_color = '#9333EA';
            $bot_color = '#FAF5FF';
            $glow = 'glow-taro';
            $sub_cat = 'non-kopi';
        } elseif (strpos($n, 'coklat') !== false || strpos($n, 'choco') !== false || strpos($n, 'milo') !== false || strpos($n, 'mocha') !== false) {
            $top_color = '#A16247';
            $mid_color = '#4A2511';
            $bot_color = '#EFE5DC';
            $glow = 'glow-choco';
            $sub_cat = (strpos($n, 'mocha') !== false) ? 'kopi' : 'non-kopi';
        } elseif (strpos($n, 'mango') !== false || strpos($n, 'teh') !== false || strpos($n, 'tea') !== false || strpos($n, 'lemon') !== false || strpos($n, 'milk') !== false || strpos($n, 'vanilla') !== false) {
            $top_color = '#FDBA74';
            $mid_color = '#C2410C';
            $bot_color = '#FFEDD5';
            $glow = 'glow-food';
            $sub_cat = 'non-kopi';
        } else {
            // Default Signature Kopi Susu / Latte
            $top_color = '#9A5B37';
            $mid_color = '#C89B7B';
            $bot_color = '#F7EFE6';
            $glow = 'glow-kopi';
            $sub_cat = 'kopi';
        }

        // Realistic Cafe Iced Cup SVG with Ice Cubes, Milk Swirl, Lid & Red Kopi Iye Badge
        $svg = '
        <svg viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg">
            <ellipse cx="60" cy="105" rx="28" ry="6" fill="#0F172A" fill-opacity="0.08"/>
            <!-- Straw -->
            <path d="M67 12L62 34" stroke="#EB1F2A" stroke-width="4.5" stroke-linecap="round"/>
            <!-- Cup Body Liquid -->
            <path d="M35 34H85L78 100C77.6 103.2 74.9 105.5 71.7 105.5H48.3C45.1 105.5 42.4 103.2 42 100L35 34Z" fill="url(#' . $grad_id . ')"/>
            <!-- Ice Cubes -->
            <rect x="42" y="40" width="13" height="11" rx="3" transform="rotate(-8 42 40)" fill="#FFFFFF" fill-opacity="0.65"/>
            <rect x="57" y="42" width="13" height="11" rx="3" transform="rotate(10 57 42)" fill="#FFFFFF" fill-opacity="0.58"/>
            <rect x="66" y="38" width="11" height="10" rx="2.5" transform="rotate(-5 66 38)" fill="#FFFFFF" fill-opacity="0.5"/>
            <!-- Specular Glass Highlight -->
            <path d="M39 37L45 101" stroke="#FFFFFF" stroke-opacity="0.45" stroke-width="3" stroke-linecap="round"/>
            <!-- Cup Outline -->
            <path d="M35 34H85L78 100C77.6 103.2 74.9 105.5 71.7 105.5H48.3C45.1 105.5 42.4 103.2 42 100L35 34Z" stroke="#E2E8F0" stroke-width="1.6"/>
            <!-- Signature Red Kopi Iye Cup Sticker -->
            <circle cx="60" cy="69" r="11.5" fill="#EB1F2A" stroke="#FFFFFF" stroke-width="1.5"/>
            <text x="60" y="68" text-anchor="middle" fill="#FFFFFF" font-size="5.6" font-weight="800" font-family="sans-serif">Kopi</text>
            <text x="60" y="74.2" text-anchor="middle" fill="#FFFFFF" font-size="6.2" font-weight="800" font-family="sans-serif">iye</text>
            <!-- Flat Cafe Lid -->
            <rect x="31" y="29" width="58" height="6" rx="3" fill="#F8FAFC" stroke="#CBD5E1" stroke-width="1.4"/>
            <path d="M36 29C38 23 47 20 60 20C73 20 82 23 84 29H36Z" fill="#FFFFFF" fill-opacity="0.82" stroke="#CBD5E1" stroke-width="1.3"/>
            <defs>
                <linearGradient id="' . $grad_id . '" x1="60" y1="34" x2="60" y2="105" gradientUnits="userSpaceOnUse">
                    <stop offset="0" stop-color="' . $top_color . '"/>
                    <stop offset="0.52" stop-color="' . $mid_color . '"/>
                    <stop offset="1" stop-color="' . $bot_color . '"/>
                </linearGradient>
            </defs>
        </svg>';

        return [
            'svg' => $svg,
            'media' => $has_photo ? $img_card : $svg,
            'thumb' => $has_photo ? $img_thumb : $svg,
            'has_photo' => $has_photo,
            'photo_url' => $photo_url,
            'glow' => $glow,
            'sub_cat' => $sub_cat
        ];
    }
}

if (!function_exists('kopi_iye_layout_scripts')) {
    function kopi_iye_layout_scripts() {
        ?>
        <!-- Container Toast Notifikasi Pesanan Baru (Barista & Dapur) -->
        <div id="kopiIyeToastWrap" style="position: fixed; top: 76px; right: 20px; z-index: 2050; max-width: 380px; width: calc(100% - 40px); pointer-events: none; display: flex; flex-direction: column; gap: 10px;"></div>

        <script>
            (function() {
                if (localStorage.getItem('kopiiye_sidebar_collapsed') === '1' && window.innerWidth >= 992) {
                    document.body.classList.add('sidebar-collapsed');
                }
            })();

            function toggleSidebarCollapse() {
                if (window.innerWidth < 992) {
                    toggleMobileSidebar(false);
                    return;
                }
                document.body.classList.toggle('sidebar-collapsed');
                const isCollapsed = document.body.classList.contains('sidebar-collapsed');
                localStorage.setItem('kopiiye_sidebar_collapsed', isCollapsed ? '1' : '0');
            }

            function toggleMobileSidebar(open) {
                const sb = document.getElementById('appSidebar');
                const bd = document.getElementById('sidebarBackdrop');
                if (!sb || !bd) return;
                if (open) {
                    sb.classList.add('mobile-open');
                    bd.classList.add('show');
                } else {
                    sb.classList.remove('mobile-open');
                    bd.classList.remove('show');
                }
            }

            // =========================================================================
            // WEB AUDIO API CAFE BELL & VOICE NOTIFICATION ENGINE
            // =========================================================================
            let kopiIyeAudioCtx = null;

            function getKopiIyeAudioCtx() {
                const AudioContextClass = window.AudioContext || window.webkitAudioContext;
                if (!AudioContextClass) return null;
                if (!kopiIyeAudioCtx) {
                    kopiIyeAudioCtx = new AudioContextClass();
                }
                if (kopiIyeAudioCtx.state === 'suspended') {
                    kopiIyeAudioCtx.resume().catch(() => {});
                }
                return kopiIyeAudioCtx;
            }

            // Unlock AudioContext on first user interaction
            ['click', 'touchstart', 'keydown'].forEach(evt => {
                document.addEventListener(evt, function unlockAudio() {
                    getKopiIyeAudioCtx();
                }, { passive: true });
            });

            function playKopiIyeBell(voiceMessage = '') {
                try {
                    const ctx = getKopiIyeAudioCtx();
                    if (ctx) {
                        const playChimePair = (startOffset) => {
                            const now = ctx.currentTime + startOffset;
                            // Nada 1: Ding (C6 / G5 Harmonik)
                            const osc1 = ctx.createOscillator();
                            const gain1 = ctx.createGain();
                            osc1.type = 'sine';
                            osc1.frequency.setValueAtTime(880, now); // A5
                            osc1.frequency.exponentialRampToValueAtTime(1046.5, now + 0.08); // C6
                            gain1.gain.setValueAtTime(0.001, now);
                            gain1.gain.linearRampToValueAtTime(0.45, now + 0.02);
                            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.45);
                            osc1.connect(gain1);
                            gain1.connect(ctx.destination);
                            osc1.start(now);
                            osc1.stop(now + 0.46);

                            // Nada 2: Dong (F5 / A5 Bell)
                            const osc2 = ctx.createOscillator();
                            const gain2 = ctx.createGain();
                            osc2.type = 'triangle';
                            osc2.frequency.setValueAtTime(659.25, now + 0.22); // E5
                            gain2.gain.setValueAtTime(0.001, now + 0.22);
                            gain2.gain.linearRampToValueAtTime(0.5, now + 0.25);
                            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.95);
                            osc2.connect(gain2);
                            gain2.connect(ctx.destination);
                            osc2.start(now + 0.22);
                            osc2.stop(now + 0.96);
                        };

                        // Bunyikan 2x chime bel kafe
                        playChimePair(0);
                        playChimePair(0.95);
                    }
                } catch (e) {
                    console.warn('Audio chime error:', e);
                }

                // Suara pengumuman Bahasa Indonesia (Web Speech API)
                if (voiceMessage && 'speechSynthesis' in window) {
                    setTimeout(() => {
                        try {
                            window.speechSynthesis.cancel();
                            const utter = new SpeechSynthesisUtterance(voiceMessage);
                            utter.lang = 'id-ID';
                            utter.rate = 1.02;
                            utter.pitch = 1.05;
                            utter.volume = 1.0;
                            window.speechSynthesis.speak(utter);
                        } catch (err) {}
                    }, 1200);
                }
            }

            function showKopiIyeOrderToast(orderData) {
                const wrap = document.getElementById('kopiIyeToastWrap');
                if (!wrap) return;

                const meja = orderData.latest_meja || 'Meja / Pelanggan';
                const source = orderData.latest_source || 'Pesanan Baru';
                const items = orderData.latest_items || 'Menu pesanan baru';
                const isBaristaPage = window.location.pathname.toLowerCase().includes('barista.php');

                const toast = document.createElement('div');
                toast.style.cssText = 'pointer-events: auto; background: #FFFFFF; border: 2px solid #EB1F2A; border-radius: 16px; padding: 14px 16px; box-shadow: 0 16px 36px rgba(235, 31, 42, 0.24); animation: slideInToastRight 0.3s ease forwards;';
                toast.innerHTML = `
                    <div class="d-flex align-items-start gap-3">
                        <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 42px; height: 42px; background: #EB1F2A; color: #FFFFFF; font-size: 1.1rem; box-shadow: 0 6px 14px rgba(235,31,42,0.3);">
                            <i class="fa-solid fa-bell fa-shake"></i>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge rounded-pill px-2 py-1" style="background: #FFF1F2; color: #EB1F2A; font-weight: 800; font-size: 0.68rem;">
                                    🔔 ORDER MASUK • ${source}
                                </span>
                                <button type="button" class="btn-close" style="font-size: 0.65rem;" onclick="this.closest('.kopiiye-toast-item')?.remove()"></button>
                            </div>
                            <div class="fw-extrabold text-dark" style="font-size: 0.92rem; font-weight: 800;">${meja}</div>
                            <div class="text-muted small mt-1" style="font-size: 0.78rem; line-height: 1.35;">${items}</div>
                            <div class="d-flex gap-2 mt-2 pt-1">
                                ${!isBaristaPage ? `
                                <a href="barista.php" class="btn btn-sm fw-bold rounded-3 px-3 py-1 text-white" style="background: #EB1F2A; font-size: 0.75rem;">
                                    <i class="fa-solid fa-bell-concierge me-1"></i> Buka Barista & Dapur
                                </a>` : `
                                <button type="button" class="btn btn-sm fw-bold rounded-3 px-3 py-1 text-white" style="background: #EB1F2A; font-size: 0.75rem;" onclick="playKopiIyeBell(); this.closest('.kopiiye-toast-item')?.remove();">
                                    <i class="fa-solid fa-check me-1"></i> Diterima Barista
                                </button>`}
                                <button type="button" class="btn btn-sm btn-light border fw-bold rounded-3 px-2 py-1" style="font-size: 0.74rem;" onclick="playKopiIyeBell('Pesanan baru untuk ' + ${JSON.stringify(meja)})" title="Bunyikan Ulang">
                                    <i class="fa-solid fa-volume-high text-danger"></i> Bunyikan
                                </button>
                            </div>
                        </div>
                    </div>
                `;
                toast.classList.add('kopiiye-toast-item');
                wrap.prepend(toast);

                setTimeout(() => {
                    if (toast && toast.parentNode) {
                        toast.remove();
                    }
                }, 12000);
            }

            // Live Polling untuk halaman operasional (Barista, Kasir, Dapur, Laporan)
            (function initKopiIyeLiveOrderPoll() {
                const path = window.location.pathname.toLowerCase();
                const isCustomerPage = document.body.dataset.page === 'customer' || path.includes('index.php') || path.endsWith('/coffe_iye/') || path.endsWith('/coffe_iye') || path === '/';
                if (isCustomerPage) return;

                let currentHash = window.INITIAL_BARISTA_HASH || null;

                function pollOrders() {
                    fetch('barista.php?ajax_poll=1&_t=' + Date.now())
                        .then(r => r.json())
                        .then(data => {
                            if (!data || typeof data.open_count === 'undefined') return;

                            // Update badge di sidebar & topbar
                            const sbBadge = document.getElementById('sidebarOpenBadge');
                            const tbBadge = document.getElementById('topbarOpenBadge');
                            if (sbBadge) {
                                sbBadge.textContent = data.open_count;
                                sbBadge.classList.toggle('d-none', data.open_count <= 0);
                            }
                            if (tbBadge) {
                                tbBadge.textContent = data.open_count;
                                tbBadge.classList.toggle('d-none', data.open_count <= 0);
                            }

                            const lastNotified = parseInt(localStorage.getItem('kopiiye_last_notified_order_id') || '0', 10);
                            const latestId = parseInt(data.latest_id || '0', 10);

                            if (data.open_count > 0 && latestId > lastNotified) {
                                localStorage.setItem('kopiiye_last_notified_order_id', String(latestId));
                                const cleanMeja = (data.latest_meja || 'Pelanggan').replace(/[()]/g, ' ');
                                playKopiIyeBell('Pesanan baru masuk, ' + cleanMeja);
                                showKopiIyeOrderToast(data);
                            }

                            // Jika sedang di halaman barista.php dan ada perubahan daftar antrean, update otomatis
                            if (typeof window.refreshBaristaQueueDOM === 'function') {
                                if (currentHash !== null && currentHash !== data.tickets_hash) {
                                    window.refreshBaristaQueueDOM();
                                }
                                currentHash = data.tickets_hash;
                            }
                        })
                        .catch(() => {});
                }

                // Jalankan saat halaman selesai dimuat & tiap 3 detik
                setTimeout(pollOrders, 600);
                setInterval(pollOrders, 3000);
            })();
        </script>
        <?php
    }
}
?>
