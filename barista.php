<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include 'koneksi.php';
include 'komponen_ui.php';

$shift_aktif = kopi_iye_get_shift_aktif($koneksi);

// Fetch Master Menu untuk referensi nama, harga & kategori
$q_menu = mysqli_query($koneksi, "SELECT menu.*, kategori_menu.nama_kategori 
                                  FROM menu 
                                  LEFT JOIN kategori_menu ON menu.id_kategori = kategori_menu.id_kategori");
$menu_list = [];
while ($m = mysqli_fetch_assoc($q_menu)) {
    $menu_list[$m['id_menu']] = $m;
}

// Helper: Ambil semua data antrean aktif (status_closing = 'open')
function get_barista_queue_data($koneksi, $menu_list, $shift_aktif) {
    $q_antrean = mysqli_query($koneksi, "SELECT no_meja, id_menu, SUM(qty) as total_qty, SUM(total_harga) as subtotal,
                                                MAX(id_pesanan) as max_id,
                                                CASE
                                                    WHEN MIN(CASE status_barista
                                                        WHEN 'menunggu' THEN 1
                                                        WHEN 'diproses' THEN 2
                                                        WHEN 'siap' THEN 3
                                                        WHEN 'diantar' THEN 4
                                                        ELSE 1 END) = 1 THEN 'menunggu'
                                                    WHEN MIN(CASE status_barista
                                                        WHEN 'menunggu' THEN 1
                                                        WHEN 'diproses' THEN 2
                                                        WHEN 'siap' THEN 3
                                                        WHEN 'diantar' THEN 4
                                                        ELSE 1 END) = 2 THEN 'diproses'
                                                    WHEN MIN(CASE status_barista
                                                        WHEN 'menunggu' THEN 1
                                                        WHEN 'diproses' THEN 2
                                                        WHEN 'siap' THEN 3
                                                        WHEN 'diantar' THEN 4
                                                        ELSE 1 END) = 3 THEN 'siap'
                                                    ELSE 'diantar'
                                                END as status_barista,
                                                MAX(nama_kasir) as nama_kasir,
                                                MAX(shift_kasir) as shift_kasir,
                                                MIN(waktu_pesan) as waktu_masuk
                                         FROM pesanan 
                                         WHERE status_closing = 'open' 
                                         GROUP BY no_meja, id_menu 
                                         ORDER BY max_id DESC");
    $antrean_list = [];
    $latest_global_id = 0;
    $latest_meja_name = '';
    $total_porsi_aktif = 0;
    $count_menunggu = 0;
    $count_diproses = 0;
    $count_siap = 0;

    if ($q_antrean) {
        while ($a = mysqli_fetch_assoc($q_antrean)) {
            $raw_id = $a['id_menu'];
            $clean_id = (int)preg_replace('/[^0-9]/', '', explode('[', $raw_id)[0]);
            $is_kasir_paid = (strpos($raw_id, 'KASIR_PAID') !== false);

            $catatan_text = '';
            if (strpos($raw_id, '[') !== false && strpos($raw_id, ']') !== false) {
                preg_match('/\[(.*?)\]/', $raw_id, $matches);
                $temp_note = $matches[1] ?? '';
                if ($temp_note !== 'KASIR_PAID') {
                    $catatan_text = str_replace('KASIR_PAID - ', '', $temp_note);
                    $catatan_text = str_replace('KASIR_PAID', '', $catatan_text);
                }
            }

            $item_menu = $menu_list[$clean_id] ?? null;
            $nama_m = $item_menu ? $item_menu['nama_menu'] : 'Menu #' . $clean_id;
            $kat_m = $item_menu ? ($item_menu['nama_kategori'] ?? 'Minuman') : 'Minuman';
            $is_makanan = kopi_iye_is_makanan($nama_m, $kat_m);
            $item_status = !empty($a['status_barista']) ? $a['status_barista'] : 'menunggu';

            $a['nama_menu'] = $nama_m;
            $a['is_makanan'] = $is_makanan;
            $a['jenis_label'] = $is_makanan ? 'Makanan' : 'Minuman';
            $a['catatan'] = trim($catatan_text);
            $a['is_kasir_paid'] = $is_kasir_paid;
            $a['item_status'] = $item_status;

            $meja_key = $a['no_meja'];
            if (!isset($antrean_list[$meja_key])) {
                $antrean_list[$meja_key] = [
                    'items' => [],
                    'is_kasir_direct' => $is_kasir_paid,
                    'status_barista' => 'menunggu',
                    'nama_kasir' => !empty($a['nama_kasir']) ? $a['nama_kasir'] : $shift_aktif['nama_kasir'],
                    'shift_kasir' => !empty($a['shift_kasir']) ? kopi_iye_normalize_shift_nama($a['shift_kasir'], $shift_aktif['shift_nama']) : $shift_aktif['shift_nama'],
                    'waktu_masuk' => !empty($a['waktu_masuk']) ? $a['waktu_masuk'] : date('Y-m-d H:i:s'),
                    'max_id' => (int)$a['max_id'],
                    'has_minuman' => false,
                    'has_makanan' => false,
                    'has_siap' => false,
                    'has_menunggu' => false,
                    'has_diproses' => false,
                    'items_total' => 0,
                    'items_siap' => 0,
                    'items_diantar' => 0,
                    'total_tagihan' => 0,
                    'total_qty_meja' => 0
                ];
            }

            if ($is_kasir_paid) {
                $antrean_list[$meja_key]['is_kasir_direct'] = true;
            }
            if ((int)$a['max_id'] > $antrean_list[$meja_key]['max_id']) {
                $antrean_list[$meja_key]['max_id'] = (int)$a['max_id'];
            }
            if ($is_makanan) {
                $antrean_list[$meja_key]['has_makanan'] = true;
            } else {
                $antrean_list[$meja_key]['has_minuman'] = true;
            }

            $antrean_list[$meja_key]['items_total']++;
            if ($item_status === 'diantar') {
                $antrean_list[$meja_key]['items_diantar']++;
            } elseif ($item_status === 'siap') {
                $antrean_list[$meja_key]['items_siap']++;
                $antrean_list[$meja_key]['has_siap'] = true;
            } elseif ($item_status === 'diproses') {
                $antrean_list[$meja_key]['has_diproses'] = true;
            } else {
                $antrean_list[$meja_key]['has_menunggu'] = true;
            }

            $antrean_list[$meja_key]['items'][] = $a;
            $antrean_list[$meja_key]['total_tagihan'] += (float)$a['subtotal'];
            $antrean_list[$meja_key]['total_qty_meja'] += (int)$a['total_qty'];
            $total_porsi_aktif += (int)$a['total_qty'];

            if ((int)$a['max_id'] > $latest_global_id) {
                $latest_global_id = (int)$a['max_id'];
                $latest_meja_name = $meja_key;
            }
        }
    }

    // Tentukan status agregat tiap tiket meja berdasarkan status per item
    foreach ($antrean_list as $mk => &$dt) {
        if ($dt['items_total'] > 0 && $dt['items_diantar'] === $dt['items_total']) {
            $dt['status_barista'] = 'diantar';
            $count_siap++;
        } elseif ($dt['has_siap'] || $dt['items_diantar'] > 0) {
            $dt['status_barista'] = $dt['has_siap'] ? 'siap' : 'diproses';
            if ($dt['has_siap']) {
                $count_siap++;
            } else {
                $count_diproses++;
            }
        } elseif ($dt['has_diproses']) {
            $dt['status_barista'] = 'diproses';
            $count_diproses++;
        } else {
            $dt['status_barista'] = 'menunggu';
            $count_menunggu++;
        }
    }
    unset($dt);

    // Ringkasan pesanan terbaru untuk toast notifikasi
    $latest_items_arr = [];
    $latest_source = 'Pelanggan (Self-Order)';
    if ($latest_meja_name !== '' && isset($antrean_list[$latest_meja_name])) {
        $latest_source = $antrean_list[$latest_meja_name]['is_kasir_direct'] ? 'Kasir POS (Lunas)' : 'Pelanggan (Self-Order)';
        foreach ($antrean_list[$latest_meja_name]['items'] as $li) {
            $note_str = !empty($li['catatan']) ? ' (' . $li['catatan'] . ')' : '';
            $latest_items_arr[] = $li['nama_menu'] . ' x' . $li['total_qty'] . $note_str;
        }
    }

    $hash_payload = json_encode(array_map(function($t) {
        $item_statuses = array_map(function($it) {
            return $it['id_menu'] . ':' . $it['item_status'] . ':' . $it['total_qty'];
        }, $t['items']);
        return [$t['max_id'], $t['status_barista'], $t['total_qty_meja'], $t['is_kasir_direct'], $item_statuses];
    }, $antrean_list));

    return [
        'antrean_list' => $antrean_list,
        'open_count' => count($antrean_list),
        'count_menunggu' => $count_menunggu,
        'count_diproses' => $count_diproses,
        'count_siap' => $count_siap,
        'total_porsi_aktif' => $total_porsi_aktif,
        'latest_id' => $latest_global_id,
        'latest_meja' => $latest_meja_name,
        'latest_source' => $latest_source,
        'latest_items' => implode(', ', $latest_items_arr),
        'tickets_hash' => md5($hash_payload)
    ];
}

// 1. Endpoint JSON Live Polling Notifikasi Pesanan Baru
if (isset($_GET['ajax_poll'])) {
    header('Content-Type: application/json');
    $qdata = get_barista_queue_data($koneksi, $menu_list, $shift_aktif);
    echo json_encode([
        'open_count' => $qdata['open_count'],
        'count_menunggu' => $qdata['count_menunggu'],
        'count_diproses' => $qdata['count_diproses'],
        'total_porsi_aktif' => $qdata['total_porsi_aktif'],
        'latest_id' => $qdata['latest_id'],
        'latest_meja' => $qdata['latest_meja'],
        'latest_source' => $qdata['latest_source'],
        'latest_items' => $qdata['latest_items'],
        'tickets_hash' => $qdata['tickets_hash']
    ]);
    exit;
}

// 2. Aksi Barista: Mulai Racik / Masak Pesanan (hanya item yang masih menunggu)
if (isset($_POST['mulai_racik'])) {
    $meja_racik = mysqli_real_escape_string($koneksi, $_POST['meja_antrean']);
    mysqli_query($koneksi, "UPDATE pesanan SET status_barista = 'diproses' WHERE no_meja = '$meja_racik' AND status_closing = 'open' AND (status_barista = 'menunggu' OR status_barista = '' OR status_barista IS NULL)");
    if (!empty($_POST['ajax_action'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }
    header("Location: barista.php");
    exit;
}

// 2b. Aksi Barista per Item: Ubah Status Item (diproses / siap / diantar)
if (isset($_POST['update_item_status'])) {
    $meja_item = mysqli_real_escape_string($koneksi, $_POST['meja_antrean'] ?? '');
    $raw_id_item = mysqli_real_escape_string($koneksi, $_POST['raw_id_menu'] ?? '');
    $target_status = $_POST['target_status'] ?? '';
    $allowed_statuses = ['menunggu', 'diproses', 'siap', 'diantar'];

    if ($meja_item !== '' && $raw_id_item !== '' && in_array($target_status, $allowed_statuses, true)) {
        $st_esc = mysqli_real_escape_string($koneksi, $target_status);
        mysqli_query($koneksi, "UPDATE pesanan 
                                SET status_barista = '$st_esc' 
                                WHERE no_meja = '$meja_item' 
                                  AND id_menu = '$raw_id_item' 
                                  AND status_closing = 'open'");
    }
    if (!empty($_POST['ajax_action'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }
    header("Location: barista.php");
    exit;
}

// 3. Aksi Barista: Selesaikan Pesanan & Potong Stok Otomatis (BOM + Menu)
if (isset($_POST['proses_antrean'])) {
    $meja_antrean = mysqli_real_escape_string($koneksi, $_POST['meja_antrean']);

    $q_ant = mysqli_query($koneksi, "SELECT * FROM pesanan WHERE no_meja = '$meja_antrean' AND status_closing = 'open'");
    while ($item = mysqli_fetch_assoc($q_ant)) {
        $raw_id = $item['id_menu'];
        $qty = (int)$item['qty'];
        $clean_id = (int)preg_replace('/[^0-9]/', '', explode('[', $raw_id)[0]);

        // Potong Stok Menu Statis
        mysqli_query($koneksi, "UPDATE menu SET stok = GREATEST(0, stok - $qty) WHERE id_menu = '$clean_id'");

        // Potong Stok Bahan Baku Dapur (BOM)
        $q_resep = mysqli_query($koneksi, "SELECT * FROM resep WHERE id_menu = '$clean_id'");
        while ($r = mysqli_fetch_assoc($q_resep)) {
            $id_b = $r['id_bahan'];
            $pakai = (float)$r['jumlah_pakai'] * $qty;
            mysqli_query($koneksi, "UPDATE bahan_baku SET stok_bahan = GREATEST(0, stok_bahan - $pakai) WHERE id_bahan = '$id_b'");
        }
    }

    $kasir_aktif = mysqli_real_escape_string($koneksi, $shift_aktif['nama_kasir']);
    $shift_nama_aktif = mysqli_real_escape_string($koneksi, $shift_aktif['shift_nama']);

    mysqli_query($koneksi, "UPDATE pesanan 
                            SET status_closing = 'closed', 
                                status_barista = 'selesai',
                                nama_kasir = IF(nama_kasir = '' OR nama_kasir IS NULL, '$kasir_aktif', nama_kasir),
                                shift_kasir = IF(shift_kasir = '' OR shift_kasir IS NULL, '$shift_nama_aktif', shift_kasir)
                            WHERE no_meja = '$meja_antrean' AND status_closing = 'open'");
    header("Location: barista.php?done=" . urlencode($meja_antrean));
    exit;
}

$qdata = get_barista_queue_data($koneksi, $menu_list, $shift_aktif);
$antrean_list = $qdata['antrean_list'];
$open_count = $qdata['open_count'];

// Helper Render Kartu Antrean Barista (digunakan saat load awal & saat AJAX refresh)
function render_barista_cards_html($antrean_list) {
    ob_start();
    if (!empty($antrean_list)):
        ?>
        <div class="row g-3" id="baristaCardsGrid">
            <?php foreach ($antrean_list as $meja_name => $data_ant):
                $tot_ant = $data_ant['total_tagihan'];
                $is_kasir_direct = $data_ant['is_kasir_direct'];
                $status_b = $data_ant['status_barista'];
                $items_ant = $data_ant['items'];
                $has_minuman = $data_ant['has_minuman'];
                $has_makanan = $data_ant['has_makanan'];
                $has_siap = !empty($data_ant['has_siap']);
                $has_menunggu = !empty($data_ant['has_menunggu']);
                $items_total = (int)($data_ant['items_total'] ?? count($items_ant));
                $items_siap = (int)($data_ant['items_siap'] ?? 0);
                $items_diantar = (int)($data_ant['items_diantar'] ?? 0);
                $all_diantar = ($items_total > 0 && $items_diantar === $items_total);
                $progress_pct = $items_total > 0 ? round(($items_diantar / $items_total) * 100) : 0;
                $waktu_jam = !empty($data_ant['waktu_masuk']) ? date('H:i', strtotime($data_ant['waktu_masuk'])) : date('H:i');
                $nama_kasir_tiket = $data_ant['nama_kasir'];
                $shift_kasir_tiket = $data_ant['shift_kasir'];

                if ($all_diantar) {
                    $ticket_border = '#10B981';
                } elseif ($has_siap) {
                    $ticket_border = '#3B82F6';
                } elseif ($status_b === 'diproses') {
                    $ticket_border = '#F59E0B';
                } else {
                    $ticket_border = '#FECDD3';
                }

                $receipt_json = htmlspecialchars(json_encode([
                    'meja' => $meja_name,
                    'kasir' => $nama_kasir_tiket,
                    'shift' => $shift_kasir_tiket,
                    'waktu' => date('d M Y, H:i'),
                    'status_bayar' => $is_kasir_direct ? 'Lunas (Kasir)' : 'Bayar di Kasir',
                    'total' => $tot_ant,
                    'items' => array_map(function($it) {
                        return [
                            'nama_menu' => $it['nama_menu'],
                            'qty' => (int)$it['total_qty'],
                            'subtotal' => (float)$it['subtotal'],
                            'catatan' => $it['catatan'],
                            'jenis' => $it['jenis_label']
                        ];
                    }, $items_ant)
                ]), ENT_QUOTES);
            ?>
            <div class="col-xl-4 col-md-6 barista-ticket-col"
                 data-status="<?= htmlspecialchars($status_b); ?>"
                 data-siap="<?= ($has_siap || $all_diantar) ? '1' : '0'; ?>"
                 data-minuman="<?= $has_minuman ? '1' : '0'; ?>"
                 data-makanan="<?= $has_makanan ? '1' : '0'; ?>">
                <div class="queue-ticket-card" style="border-width: 2px; border-color: <?= $ticket_border; ?>;">
                    <div>
                        <!-- Top Ticket Header -->
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 pb-2 mb-2 border-bottom">
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex align-items-center gap-2">
                                    <h6 class="fw-extrabold m-0 text-break" style="font-size: 0.96rem; color: var(--text-primary);">
                                        <i class="fa-solid <?= strpos(strtolower($meja_name), 'takeaway') !== false ? 'fa-bag-shopping' : 'fa-chair'; ?> me-1 text-danger"></i>
                                        <?= htmlspecialchars($meja_name); ?>
                                    </h6>
                                </div>
                                <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                    <i class="fa-regular fa-clock me-1"></i>Masuk <?= $waktu_jam; ?> WIB • Kasir: <strong><?= htmlspecialchars($nama_kasir_tiket); ?></strong> (<?= htmlspecialchars($shift_kasir_tiket); ?>)
                                </div>
                            </div>

                            <div class="text-end d-flex flex-column align-items-end gap-1">
                                <?php if ($all_diantar): ?>
                                    <span class="badge rounded-pill px-2 py-1" style="background: #ECFDF5; color: #059669; font-weight: 800; font-size: 0.7rem;">
                                        <i class="fa-solid fa-circle-check me-1"></i>Semua Diantar
                                    </span>
                                <?php elseif ($has_siap): ?>
                                    <span class="badge rounded-pill px-2 py-1" style="background: #EFF6FF; color: #2563EB; font-weight: 800; font-size: 0.7rem;">
                                        <i class="fa-solid fa-bell-concierge me-1"></i><?= $items_siap; ?> Siap Antar
                                    </span>
                                <?php elseif ($status_b === 'diproses'): ?>
                                    <span class="badge rounded-pill px-2 py-1" style="background: #FEF3C7; color: #D97706; font-weight: 800; font-size: 0.7rem;">
                                        <i class="fa-solid fa-fire-burner me-1"></i><?= $items_diantar > 0 ? 'Sebagian Diantar' : 'Sedang Diracik'; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge rounded-pill px-2 py-1" style="background: #FFF1F2; color: #EB1F2A; font-weight: 800; font-size: 0.7rem;">
                                        <i class="fa-solid fa-bell me-1"></i>Pesanan Baru
                                    </span>
                                <?php endif; ?>

                                <?php if ($is_kasir_direct): ?>
                                    <span class="stock-pill-mini available" style="font-size: 0.65rem;"><i class="fa-solid fa-circle-check me-1"></i>Lunas (Kasir)</span>
                                <?php else: ?>
                                    <span class="stock-pill-mini empty" style="font-size: 0.65rem;"><i class="fa-solid fa-user-tag me-1"></i>Self-Order Pelanggan</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Progress Penyajian per Item -->
                        <div class="barista-progress-wrap mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-1" style="font-size: 0.7rem;">
                                <span class="fw-bold text-muted">
                                    Progress Antar: <strong class="<?= $all_diantar ? 'text-success' : 'text-dark'; ?>"><?= $items_diantar; ?>/<?= $items_total; ?> menu</strong>
                                </span>
                                <?php if ($items_siap > 0): ?>
                                    <span class="fw-bold text-primary"><?= $items_siap; ?> siap diantar</span>
                                <?php elseif ($all_diantar): ?>
                                    <span class="fw-bold text-success">Lengkap ✓</span>
                                <?php else: ?>
                                    <span class="text-muted"><?= $progress_pct; ?>%</span>
                                <?php endif; ?>
                            </div>
                            <div class="barista-progress-track">
                                <div class="barista-progress-fill <?= $all_diantar ? 'complete' : ''; ?>" style="width: <?= $progress_pct; ?>%;"></div>
                            </div>
                        </div>

                        <!-- Daftar Menu yang Harus Dibuat Barista / Dapur -->
                        <ul class="list-unstyled small mb-3">
                            <?php foreach ($items_ant as $i_a):
                                $ist = $i_a['item_status'] ?? 'menunggu';
                                $is_item_siap = ($ist === 'siap');
                                $is_item_diantar = ($ist === 'diantar');
                            ?>
                            <li class="barista-item-row py-2 border-bottom <?= $is_item_diantar ? 'is-delivered' : ($is_item_siap ? 'is-ready' : ''); ?>" style="border-color: #F3F4F6 !important;">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div class="d-flex align-items-start gap-2 min-w-0 flex-grow-1">
                                        <span class="badge rounded-2 px-2 py-1 mt-1 flex-shrink-0" style="background: <?= $i_a['is_makanan'] ? '#FFFBEB' : '#EFF6FF'; ?>; color: <?= $i_a['is_makanan'] ? '#D97706' : '#2563EB'; ?>; font-size: 0.66rem;">
                                            <i class="fa-solid <?= $i_a['is_makanan'] ? 'fa-burger' : 'fa-mug-hot'; ?>"></i>
                                            <?= $i_a['jenis_label']; ?>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="fw-bold barista-item-title <?= $is_item_diantar ? 'text-muted text-decoration-line-through' : 'text-dark'; ?>" style="font-size: 0.88rem;">
                                                <?= htmlspecialchars($i_a['nama_menu']); ?>
                                            </div>
                                            <?php if (!empty($i_a['catatan'])): ?>
                                                <div class="note-chip mt-1" style="font-size: 0.72rem; padding: 2px 8px;">
                                                    <i class="fa-solid fa-clipboard-check" style="font-size: 0.66rem;"></i>
                                                    <strong>Catatan:</strong> <?= htmlspecialchars($i_a['catatan']); ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-muted" style="font-size: 0.69rem;">Penyajian Standar / Normal</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <span class="badge rounded-pill px-2 py-1 fw-extrabold flex-shrink-0" style="background: <?= $is_item_diantar ? '#059669' : 'var(--brand-red)'; ?>; color: #FFFFFF; font-size: 0.8rem;">
                                        x<?= (int)$i_a['total_qty']; ?>
                                    </span>
                                </div>

                                <!-- Status & Tombol Aksi per Item -->
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mt-2 pt-1">
                                    <div>
                                        <?php if ($is_item_diantar): ?>
                                            <span class="barista-item-pill pill-diantar">
                                                <i class="fa-solid fa-check-double"></i> Sudah Diantar
                                            </span>
                                        <?php elseif ($is_item_siap): ?>
                                            <span class="barista-item-pill pill-siap">
                                                <i class="fa-solid fa-bell-concierge"></i> Selesai Diracik • Siap Antar
                                            </span>
                                        <?php elseif ($ist === 'diproses'): ?>
                                            <span class="barista-item-pill pill-diproses">
                                                <i class="fa-solid fa-fire-burner"></i> <?= $i_a['is_makanan'] ? 'Sedang Dimasak' : 'Sedang Diracik'; ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="barista-item-pill pill-menunggu">
                                                <i class="fa-regular fa-clock"></i> Menunggu
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="d-flex align-items-center gap-1">
                                        <?php if ($is_item_diantar): ?>
                                            <button type="button"
                                                    class="btn-item-action btn-item-undo"
                                                    data-meja="<?= htmlspecialchars($meja_name, ENT_QUOTES); ?>"
                                                    data-raw-id="<?= htmlspecialchars($i_a['id_menu'], ENT_QUOTES); ?>"
                                                    data-status="siap"
                                                    onclick="updateBaristaItemStatus(this)"
                                                    title="Batalkan status diantar">
                                                <i class="fa-solid fa-rotate-left"></i> Batal
                                            </button>
                                        <?php elseif ($is_item_siap): ?>
                                            <button type="button"
                                                    class="btn-item-action btn-item-antar"
                                                    data-meja="<?= htmlspecialchars($meja_name, ENT_QUOTES); ?>"
                                                    data-raw-id="<?= htmlspecialchars($i_a['id_menu'], ENT_QUOTES); ?>"
                                                    data-status="diantar"
                                                    onclick="updateBaristaItemStatus(this)">
                                                <i class="fa-solid fa-person-walking-arrow-right"></i> Sudah Diantar
                                            </button>
                                        <?php else: ?>
                                            <button type="button"
                                                    class="btn-item-action btn-item-siap"
                                                    data-meja="<?= htmlspecialchars($meja_name, ENT_QUOTES); ?>"
                                                    data-raw-id="<?= htmlspecialchars($i_a['id_menu'], ENT_QUOTES); ?>"
                                                    data-status="siap"
                                                    onclick="updateBaristaItemStatus(this)">
                                                <i class="fa-solid fa-check"></i> <?= $i_a['is_makanan'] ? 'Selesai Masak' : 'Selesai Racik'; ?>
                                            </button>
                                            <button type="button"
                                                    class="btn-item-action btn-item-antar-soft"
                                                    data-meja="<?= htmlspecialchars($meja_name, ENT_QUOTES); ?>"
                                                    data-raw-id="<?= htmlspecialchars($i_a['id_menu'], ENT_QUOTES); ?>"
                                                    data-status="diantar"
                                                    onclick="updateBaristaItemStatus(this)"
                                                    title="Langsung tandai sudah diantar ke customer">
                                                <i class="fa-solid fa-check-double"></i> Diantar
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <!-- Footer Aksi Tiket Barista -->
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-3 px-1">
                            <span class="small fw-bold text-muted">Total (<?= (int)$data_ant['total_qty_meja']; ?> Porsi)</span>
                            <div class="d-flex align-items-center gap-2">
                                <span class="fw-extrabold fs-6" style="color: var(--brand-red); font-weight: 800;">Rp <?= number_format($tot_ant, 0, ',', '.'); ?></span>
                                <button type="button" class="btn btn-sm btn-light border rounded-3 py-1 px-2 fw-bold" style="font-size: 0.72rem;" onclick="openBaristaReceipt(<?= $receipt_json; ?>)" title="Cetak Struk Pesanan">
                                    <i class="fa-solid fa-print text-secondary"></i> Struk
                                </button>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($has_menunggu): ?>
                            <form method="POST" action="barista.php" class="flex-fill">
                                <input type="hidden" name="meja_antrean" value="<?= htmlspecialchars($meja_name); ?>">
                                <button type="submit" name="mulai_racik" class="btn w-100 fw-bold py-2 rounded-3" style="background: #FFFBEB; color: #D97706; border: 1.5px solid #FDE68A; font-size: 0.82rem;">
                                    <i class="fa-solid fa-fire-burner me-1"></i> Mulai Racik
                                </button>
                            </form>
                            <?php endif; ?>

                            <form method="POST" action="barista.php" class="flex-fill">
                                <input type="hidden" name="meja_antrean" value="<?= htmlspecialchars($meja_name); ?>">
                                <button type="submit" name="proses_antrean" class="btn-primary-red py-2" style="background: linear-gradient(135deg, #059669 0%, #047857 100%); box-shadow: 0 6px 16px rgba(5,150,105,0.22); font-size: 0.82rem;">
                                    <i class="fa-solid fa-check-double"></i>
                                    <span><?= $all_diantar ? 'Tutup Tiket (Selesai)' : 'Selesai Semua &amp; Sajikan'; ?></span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php
    else:
        ?>
        <div class="saas-card p-5 text-center my-2">
            <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle" style="width: 68px; height: 68px; background: #ECFDF5; color: #059669; font-size: 1.6rem;">
                <i class="fa-solid fa-mug-hot"></i>
            </div>
            <h5 class="fw-extrabold text-dark mb-1" style="font-weight: 800;">Semua Antrean Pesanan Selesai!</h5>
            <p class="text-muted small mb-0">Layar Barista &amp; Dapur sedang memantau pesanan baru secara otomatis. Jika ada pesanan masuk dari Pelanggan atau Kasir, notifikasi &amp; suara bel akan langsung berbunyi.</p>
        </div>
        <?php
    endif;
    return ob_get_clean();
}

// Jika request AJAX untuk refresh kartu antrean tanpa reload halaman
if (isset($_GET['ajax_cards'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'html' => render_barista_cards_html($antrean_list),
        'open_count' => $qdata['open_count'],
        'count_menunggu' => $qdata['count_menunggu'],
        'count_diproses' => $qdata['count_diproses'],
        'total_porsi_aktif' => $qdata['total_porsi_aktif']
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOPI IYE — Antrean Barista &amp; Dapur (KDS)</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
</head>
<body>

<div class="app-shell">
    <!-- Left Sidebar -->
    <?php kopi_iye_sidebar('barista', $open_count); ?>

    <!-- Main Workspace -->
    <div class="app-main">
        <?php 
        $extra_btn = '
            <button type="button" class="btn btn-sm fw-bold rounded-3 px-2 px-sm-3 py-1 d-inline-flex align-items-center gap-2 flex-shrink-0" style="background: var(--brand-red-soft); color: var(--brand-red); border: 1px solid var(--brand-red-border); font-size: 0.78rem;" onclick="playKopiIyeBell(\'Tes suara notifikasi Barista dan Dapur Kopi Iye aktif\')" title="Tes Suara Notifikasi">
                <i class="fa-solid fa-volume-high"></i>
                <span class="d-none d-sm-inline">Tes Suara Notif</span>
            </button>
        ';
        kopi_iye_topbar('Barista & Dapur', 'Kitchen & Barista Display', $open_count, $extra_btn); 
        ?>

        <main class="app-content">

            <?php if (isset($_GET['done'])): ?>
            <div class="alert alert-success border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between py-3 px-4 mb-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-circle-check fs-5 text-success"></i>
                    <span>Pesanan <strong><?= htmlspecialchars($_GET['done']); ?></strong> telah selesai disajikan &amp; stok bahan baku/menu otomatis dipotong!</span>
                </div>
                <a href="barista.php" class="btn-close"></a>
            </div>
            <?php endif; ?>

            <!-- KPI Summary Row Barista & Dapur -->
            <div class="row g-3 mb-4">
                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Pesanan Baru Masuk</div>
                            <h3 class="kpi-value" style="color: var(--brand-red);" id="kpiMenunggu"><?= (int)$qdata['count_menunggu']; ?> <span class="fs-6 fw-semibold text-muted">Meja</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-red">
                            <i class="fa-solid fa-bell"></i>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Sedang Diracik / Masak</div>
                            <h3 class="kpi-value text-warning" id="kpiDiproses"><?= (int)$qdata['count_diproses']; ?> <span class="fs-6 fw-semibold text-muted">Meja</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-amber">
                            <i class="fa-solid fa-fire-burner"></i>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Total Porsi Aktif</div>
                            <h3 class="kpi-value" id="kpiTotalPorsi"><?= (int)$qdata['total_porsi_aktif']; ?> <span class="fs-6 fw-semibold text-muted">Item</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-emerald">
                            <i class="fa-solid fa-mug-hot"></i>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-sm-6">
                    <div class="kpi-card-modern" style="background: #18181B; color: #FFFFFF;">
                        <div>
                            <div class="kpi-label" style="color: #FDA4AF;">Notifikasi Suara Otomatis</div>
                            <div class="fw-extrabold fs-6 mt-1 d-flex align-items-center gap-2">
                                <span class=" d-inline-block rounded-circle bg-success" style="width: 9px; height: 9px;"></span>
                                <span>Live Radar Aktif</span>
                            </div>
                            <small class="text-white-50" style="font-size: 0.7rem;">Bunyi otomatis saat order masuk</small>
                        </div>
                        <button type="button" class="kpi-icon-box border-0" style="background: var(--brand-red); color: #FFFFFF; cursor: pointer;" onclick="playKopiIyeBell('Ada pesanan baru masuk ke Barista Kopi Iye')" title="Klik untuk Tes Suara Bel">
                            <i class="fa-solid fa-volume-high"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Filter Barista vs Dapur -->
            <div class="catalog-toolbar mb-3">
                <div class="category-pills-wrap" id="baristaFilterPills">
                    <button type="button" class="cat-pill active" data-filter="all">
                        <i class="fa-solid fa-layer-group"></i> Semua Antrean
                    </button>
                    <button type="button" class="cat-pill" data-filter="menunggu">
                        <i class="fa-solid fa-bell"></i> Baru Masuk
                    </button>
                    <button type="button" class="cat-pill" data-filter="diproses">
                        <i class="fa-solid fa-fire-burner"></i> Sedang Diracik
                    </button>
                    <button type="button" class="cat-pill" data-filter="siap">
                        <i class="fa-solid fa-bell-concierge"></i> Siap / Diantar
                    </button>
                    <button type="button" class="cat-pill" data-filter="minuman">
                        <i class="fa-solid fa-mug-hot"></i> Minuman (Barista)
                    </button>
                    <button type="button" class="cat-pill" data-filter="makanan">
                        <i class="fa-solid fa-burger"></i> Makanan (Dapur)
                    </button>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted fw-semibold">
                        <i class="fa-solid fa-rotate fa-spin me-1 text-danger"></i> Sinkronisasi Real-Time Pelanggan &amp; Kasir
                    </span>
                </div>
            </div>

            <!-- Container Kartu Antrean Aktif -->
            <div id="baristaQueueContainer">
                <?= render_barista_cards_html($antrean_list); ?>
            </div>

        </main>
    </div>
</div>

<!-- Modal Cetak Struk dari Halaman Barista -->
<div class="modal fade" id="modalBaristaReceipt" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content rounded-4 border-0 p-4 shadow-lg" id="printableReceiptArea">
            <div class="text-center mb-3">
                <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 56px; height: 56px; border-radius: 14px; object-fit: cover;" class="mb-2 shadow-sm">
                <h5 class="fw-extrabold text-dark m-0" style="font-weight: 800;">KOPI IYE</h5>
                <div class="text-muted" style="font-size: 0.74rem;">Cafe &amp; Roastery • <span id="brWaktu"></span> WIB</div>
                <div class="mt-2">
                    <span class="stock-pill-mini available" id="brStatusBayar"></span>
                </div>
                <div class="small text-muted mt-2">
                    <div>Meja / Pelanggan: <strong class="text-dark" id="brMeja"></strong></div>
                    <div>Dilayani oleh: <strong class="text-danger" id="brKasir"></strong> (<span id="brShift"></span>)</div>
                </div>
            </div>

            <div class="p-3 rounded-3 mb-3" style="background: #FAFAFB; border: 1px dashed var(--border-default); font-size: 0.85rem;">
                <div class="fw-bold text-muted small border-bottom pb-1 mb-2">RINCIAN PESANAN</div>
                <div id="brItemsList"></div>
                <div class="summary-divider-dashed"></div>
                <div class="d-flex justify-content-between pt-1">
                    <span class="fw-extrabold text-dark">TOTAL TAGIHAN</span>
                    <span class="fw-extrabold fs-6" style="color: var(--brand-red);" id="brTotal"></span>
                </div>
            </div>

            <div class="d-flex gap-2 no-print">
                <button type="button" class="btn btn-light border fw-bold py-2 px-3 rounded-3 flex-fill" onclick="window.print()">
                    <i class="fa-solid fa-print me-1"></i> Cetak Struk
                </button>
                <button type="button" class="btn-primary-red flex-fill" data-bs-dismiss="modal">
                    <span>Tutup</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    window.INITIAL_BARISTA_HASH = <?= json_encode($qdata['tickets_hash']); ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php kopi_iye_layout_scripts(); ?>
<script>
    let activeBaristaFilter = 'all';

    function applyBaristaFilter() {
        const cols = document.querySelectorAll('.barista-ticket-col');
        cols.forEach(col => {
            const st = col.dataset.status;
            const isSiap = col.dataset.siap === '1';
            const hasMinuman = col.dataset.minuman === '1';
            const hasMakanan = col.dataset.makanan === '1';

            let show = true;
            if (activeBaristaFilter === 'menunggu') show = (st === 'menunggu');
            else if (activeBaristaFilter === 'diproses') show = (st === 'diproses');
            else if (activeBaristaFilter === 'siap') show = isSiap;
            else if (activeBaristaFilter === 'minuman') show = hasMinuman;
            else if (activeBaristaFilter === 'makanan') show = hasMakanan;

            col.classList.toggle('d-none', !show);
        });
    }

    function updateBaristaItemStatus(btn) {
        if (!btn || btn.disabled) return;
        const meja = btn.dataset.meja || '';
        const rawId = btn.dataset.rawId || '';
        const status = btn.dataset.status || '';
        if (!meja || !rawId || !status) return;

        btn.disabled = true;
        btn.style.opacity = '0.65';

        const fd = new FormData();
        fd.append('update_item_status', '1');
        fd.append('ajax_action', '1');
        fd.append('meja_antrean', meja);
        fd.append('raw_id_menu', rawId);
        fd.append('target_status', status);

        fetch('barista.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(() => {
                if (typeof window.refreshBaristaQueueDOM === 'function') {
                    window.refreshBaristaQueueDOM();
                } else {
                    window.location.reload();
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.style.opacity = '1';
            });
    }

    document.querySelectorAll('#baristaFilterPills .cat-pill').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('#baristaFilterPills .cat-pill').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            activeBaristaFilter = this.dataset.filter;
            applyBaristaFilter();
        });
    });

    window.refreshBaristaQueueDOM = function() {
        fetch('barista.php?ajax_cards=1&_t=' + Date.now())
            .then(r => r.json())
            .then(data => {
                if (!data) return;
                const container = document.getElementById('baristaQueueContainer');
                if (container && typeof data.html === 'string') {
                    container.innerHTML = data.html;
                    applyBaristaFilter();
                }
                const elM = document.getElementById('kpiMenunggu');
                const elD = document.getElementById('kpiDiproses');
                const elP = document.getElementById('kpiTotalPorsi');
                if (elM) elM.innerHTML = `${data.count_menunggu} <span class="fs-6 fw-semibold text-muted">Meja</span>`;
                if (elD) elD.innerHTML = `${data.count_diproses} <span class="fs-6 fw-semibold text-muted">Meja</span>`;
                if (elP) elP.innerHTML = `${data.total_porsi_aktif} <span class="fs-6 fw-semibold text-muted">Item</span>`;
            })
            .catch(() => {});
    };

    function openBaristaReceipt(data) {
        document.getElementById('brWaktu').textContent = data.waktu || '';
        document.getElementById('brStatusBayar').textContent = data.status_bayar || '';
        document.getElementById('brMeja').textContent = data.meja || '';
        document.getElementById('brKasir').textContent = data.kasir || '';
        document.getElementById('brShift').textContent = data.shift || '';
        document.getElementById('brTotal').textContent = 'Rp ' + Number(data.total || 0).toLocaleString('id-ID');

        const listEl = document.getElementById('brItemsList');
        listEl.innerHTML = '';
        (data.items || []).forEach(it => {
            const div = document.createElement('div');
            div.className = 'd-flex justify-content-between align-items-start mb-2';
            div.innerHTML = `
                <div>
                    <span class="d-block fw-bold text-dark">${it.nama_menu} x${it.qty}</span>
                    ${it.catatan ? `<span class="note-chip"><i class="fa-solid fa-pen" style="font-size:0.6rem;"></i> ${it.catatan}</span>` : ''}
                </div>
                <span class="fw-bold">Rp ${Number(it.subtotal || 0).toLocaleString('id-ID')}</span>
            `;
            listEl.appendChild(div);
        });

        const modal = new bootstrap.Modal(document.getElementById('modalBaristaReceipt'));
        modal.show();
    }
</script>
</body>
</html>

