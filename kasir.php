<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include 'koneksi.php';
include 'komponen_ui.php';

// Inisialisasi Keranjang Kasir (Session)
if (!isset($_SESSION['cart_kasir']) || !is_array($_SESSION['cart_kasir'])) {
    $_SESSION['cart_kasir'] = [];
}

// Aksi Bersihkan Keranjang Kasir Manual
if (isset($_GET['clear_cart'])) {
    $_SESSION['cart_kasir'] = [];
    header("Location: kasir.php");
    exit;
}

// 0. Aksi Simpan / Ganti Shift & Nama Kasir Aktif
if (isset($_POST['simpan_shift_kasir'])) {
    $shift_pilih = trim($_POST['shift_nama'] ?? 'Shift 1 (Pagi)');
    $kasir_input = trim($_POST['nama_kasir'] ?? 'Kasir');
    kopi_iye_set_shift_aktif($koneksi, $shift_pilih, $kasir_input);
    header("Location: kasir.php?shift_updated=1");
    exit;
}

$shift_aktif = kopi_iye_get_shift_aktif($koneksi);
$daftar_meja = kopi_iye_get_meja_list($koneksi, true);
$default_meja_kasir = !empty($daftar_meja) ? $daftar_meja[0]['nama_meja'] : 'Meja 01';

// Fetch Master Menu + Hitung Stok Dinamis Berdasarkan Bahan Baku Dapur (BOM)
$q_menu = mysqli_query($koneksi, "SELECT menu.*, kategori_menu.nama_kategori FROM menu LEFT JOIN kategori_menu ON menu.id_kategori = kategori_menu.id_kategori ORDER BY menu.nama_menu ASC");
$menu_list = [];
while ($m = mysqli_fetch_assoc($q_menu)) {
    $id_m = $m['id_menu'];

    $q_resep = mysqli_query($koneksi, "SELECT resep.*, bahan_baku.stok_bahan 
                                       FROM resep 
                                       JOIN bahan_baku ON resep.id_bahan = bahan_baku.id_bahan 
                                       WHERE resep.id_menu = '$id_m'");
    
    $porsi_tersedia = 999;
    $punya_resep = false;

    if (mysqli_num_rows($q_resep) > 0) {
        $punya_resep = true;
        while ($r = mysqli_fetch_assoc($q_resep)) {
            $stok_b = (float)$r['stok_bahan'];
            $pakai = (float)$r['jumlah_pakai'];
            if ($pakai > 0) {
                $bisa_dibuat = floor($stok_b / $pakai);
                if ($bisa_dibuat < $porsi_tersedia) {
                    $porsi_tersedia = $bisa_dibuat;
                }
            }
        }
    }

    if (!$punya_resep) {
        $porsi_tersedia = (int)$m['stok'];
    }

    $m['stok_dinamis'] = max(0, $porsi_tersedia);
    $menu_list[$id_m] = $m;
}

// 1. Aksi Tambah ke Keranjang Kasir dengan Catatan Spesifik Item
if (isset($_POST['add_kasir_item'])) {
    $id_add = (int)$_POST['id_menu'];
    $mk_check = $menu_list[$id_add] ?? null;
    $is_makanan_item = $mk_check ? kopi_iye_is_makanan($mk_check['nama_menu'], $mk_check['nama_kategori'] ?? '') : false;

    // Hanya gunakan varian suhu (Ice/Hot) jika menu adalah minuman
    $varian_item = (!$is_makanan_item) ? trim($_POST['varian_item'] ?? '') : '';
    $note_raw = trim($_POST['catatan_item'] ?? '');

    $parts = [];
    if ($varian_item !== '') $parts[] = $varian_item;
    if ($note_raw !== '') $parts[] = $note_raw;
    $note_item = implode(' - ', $parts);

    if (!is_array($_SESSION['cart_kasir'])) {
        $_SESSION['cart_kasir'] = [];
    }

    $item_key = $id_add . ($note_item !== '' ? " [$note_item]" : "");

    if (isset($_SESSION['cart_kasir'][$item_key]) && is_array($_SESSION['cart_kasir'][$item_key])) {
        $_SESSION['cart_kasir'][$item_key]['qty'] += 1;
    } else {
        $_SESSION['cart_kasir'][$item_key] = [
            'id_menu' => $id_add,
            'qty' => 1,
            'catatan' => $note_item
        ];
    }
    header("Location: kasir.php");
    exit;
}

// 2. Aksi Kurang / Tambah Qty dari Keranjang Kasir
if (isset($_GET['reduce_key'])) {
    $key_red = $_GET['reduce_key'];
    if (isset($_SESSION['cart_kasir'][$key_red])) {
        if (is_array($_SESSION['cart_kasir'][$key_red])) {
            $_SESSION['cart_kasir'][$key_red]['qty'] -= 1;
            if ($_SESSION['cart_kasir'][$key_red]['qty'] <= 0) {
                unset($_SESSION['cart_kasir'][$key_red]);
            }
        } else {
            unset($_SESSION['cart_kasir'][$key_red]);
        }
    }
    header("Location: kasir.php");
    exit;
}

if (isset($_GET['increase_key'])) {
    $key_inc = $_GET['increase_key'];
    if (isset($_SESSION['cart_kasir'][$key_inc]) && is_array($_SESSION['cart_kasir'][$key_inc])) {
        $_SESSION['cart_kasir'][$key_inc]['qty'] += 1;
    }
    header("Location: kasir.php");
    exit;
}

// Variables untuk Pop-Up Struk Kembalian
$show_receipt_modal = false;
$receipt_nama = "";
$receipt_meja = "";
$receipt_kasir = $shift_aktif['nama_kasir'];
$receipt_shift = $shift_aktif['shift_nama'];
$receipt_metode = "Cash (Tunai)";
$receipt_total = 0;
$receipt_bayar = 0;
$receipt_kembalian = 0;
$receipt_items = [];

// 3. Aksi Transaksi Kasir Direct -> Masuk Antrean Barista & Dapur (OPEN + Tag Kasir & Note per Item)
if (isset($_POST['bayar_langsung'])) {
    $nama_pemesan = mysqli_real_escape_string($koneksi, trim($_POST['nama_pemesan'] ?? ''));
    $no_meja = mysqli_real_escape_string($koneksi, $_POST['no_meja'] ?? 'Meja 01');
    $nominal_bayar = (float)$_POST['nominal_bayar'];
    $metode_bayar = trim($_POST['metode_bayar'] ?? 'Cash (Tunai)');
    $meja_dan_nama = $no_meja . ($nama_pemesan ? " ($nama_pemesan)" : "");

    $kasir_pelayan = mysqli_real_escape_string($koneksi, $shift_aktif['nama_kasir']);
    $shift_pelayan = mysqli_real_escape_string($koneksi, $shift_aktif['shift_nama']);

    $meja_matched = ($no_meja !== 'Takeaway') ? kopi_iye_find_meja($koneksi, $no_meja) : null;
    $id_meja_val = $meja_matched ? (int)$meja_matched['id_meja'] : 0;
    $nama_pel_db = $nama_pemesan !== '' ? $nama_pemesan : 'Walk-in Customer';

    if (!empty($_SESSION['cart_kasir']) && is_array($_SESSION['cart_kasir'])) {
        $total_pembelian = 0;

        foreach ($_SESSION['cart_kasir'] as $key_c => $c_data) {
            if (!is_array($c_data)) continue;

            $id_m = $c_data['id_menu'];
            $qty = $c_data['qty'];
            $note = $c_data['catatan'];

            $mk = $menu_list[$id_m] ?? null;
            if ($mk) {
                $harga = $mk['harga'];
                $total = $harga * $qty;
                $total_pembelian += $total;

                $receipt_items[] = [
                    'nama_menu' => $mk['nama_menu'],
                    'qty' => $qty,
                    'subtotal' => $total,
                    'catatan' => $note
                ];

                if (!empty($note)) {
                    $menu_tag = $id_m . " [KASIR_PAID - " . $note . "]";
                } else {
                    $menu_tag = $id_m . " [KASIR_PAID]";
                }
                $menu_tag_esc = mysqli_real_escape_string($koneksi, $menu_tag);

                mysqli_query($koneksi, "INSERT INTO pesanan (id_meja, nama_pelanggan, nama_pemesan, no_meja, id_menu, qty, total_harga, status_closing, status_barista, nama_kasir, shift_kasir, waktu_pesan) 
                                        VALUES ('$id_meja_val', '$nama_pel_db', '$nama_pel_db', '$meja_dan_nama', '$menu_tag_esc', '$qty', '$total', 'open', 'menunggu', '$kasir_pelayan', '$shift_pelayan', NOW())");
            }
        }

        $receipt_nama = $nama_pemesan ? $nama_pemesan : 'Walk-in Customer';
        $receipt_meja = $no_meja;
        $receipt_kasir = $shift_aktif['nama_kasir'];
        $receipt_shift = $shift_aktif['shift_nama'];
        $receipt_metode = $metode_bayar;
        $receipt_total = $total_pembelian;
        $receipt_bayar = $nominal_bayar;
        $receipt_kembalian = $nominal_bayar - $total_pembelian;
        $show_receipt_modal = true;

        $_SESSION['cart_kasir'] = [];
    }
}

// 3b. Aksi Terima Pembayaran & Cetak Struk untuk Pesanan Pelanggan (Self-Order)
if (isset($_POST['bayar_pesanan_pelanggan'])) {
    $meja_bayar = mysqli_real_escape_string($koneksi, $_POST['meja_bayar']);
    $nominal_bayar_pel = (float)$_POST['nominal_bayar_pelanggan'];
    $metode_bayar_pel = trim($_POST['metode_bayar_pelanggan'] ?? 'Cash (Tunai)');

    $kasir_pelayan = mysqli_real_escape_string($koneksi, $shift_aktif['nama_kasir']);
    $shift_pelayan = mysqli_real_escape_string($koneksi, $shift_aktif['shift_nama']);

    $q_pel = mysqli_query($koneksi, "SELECT * FROM pesanan WHERE no_meja = '$meja_bayar' AND status_closing = 'open'");
    $total_pel = 0;
    while ($row_p = mysqli_fetch_assoc($q_pel)) {
        $id_pes = (int)$row_p['id_pesanan'];
        $raw_id = $row_p['id_menu'];
        $qty_p = (int)$row_p['qty'];
        $sub_p = (float)$row_p['total_harga'];
        $total_pel += $sub_p;

        $clean_id = (int)preg_replace('/[^0-9]/', '', explode('[', $raw_id)[0]);
        $catatan_text = '';
        if (strpos($raw_id, '[') !== false && strpos($raw_id, ']') !== false) {
            preg_match('/\[(.*?)\]/', $raw_id, $matches);
            $temp_note = $matches[1] ?? '';
            $catatan_text = trim(str_replace(['KASIR_PAID - ', 'KASIR_PAID'], '', $temp_note));
        }

        $mk_p = $menu_list[$clean_id] ?? null;
        $receipt_items[] = [
            'nama_menu' => $mk_p ? $mk_p['nama_menu'] : 'Menu #' . $clean_id,
            'qty' => $qty_p,
            'subtotal' => $sub_p,
            'catatan' => $catatan_text
        ];

        $new_tag = $clean_id . ($catatan_text !== '' ? " [KASIR_PAID - $catatan_text]" : " [KASIR_PAID]");
        $new_tag_esc = mysqli_real_escape_string($koneksi, $new_tag);
        mysqli_query($koneksi, "UPDATE pesanan SET id_menu = '$new_tag_esc', nama_kasir = '$kasir_pelayan', shift_kasir = '$shift_pelayan' WHERE id_pesanan = '$id_pes'");
    }

    $receipt_nama = $meja_bayar;
    $receipt_meja = $meja_bayar;
    $receipt_kasir = $shift_aktif['nama_kasir'];
    $receipt_shift = $shift_aktif['shift_nama'];
    $receipt_metode = $metode_bayar_pel;
    $receipt_total = $total_pel;
    $receipt_bayar = $nominal_bayar_pel >= $total_pel ? $nominal_bayar_pel : $total_pel;
    $receipt_kembalian = $receipt_bayar - $total_pel;
    $show_receipt_modal = true;
}

// 4. Aksi Selesaikan Pesanan (Potong Stok Bahan Baku Dapur AND Stok Menu Porsi)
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

    $kasir_pelayan = mysqli_real_escape_string($koneksi, $shift_aktif['nama_kasir']);
    $shift_pelayan = mysqli_real_escape_string($koneksi, $shift_aktif['shift_nama']);

    mysqli_query($koneksi, "UPDATE pesanan SET status_closing = 'closed', status_barista = 'selesai', nama_kasir = IF(nama_kasir = '' OR nama_kasir IS NULL, '$kasir_pelayan', nama_kasir), shift_kasir = IF(shift_kasir = '' OR shift_kasir IS NULL, '$shift_pelayan', shift_kasir) WHERE no_meja = '$meja_antrean' AND status_closing = 'open'");
    echo "<script>alert('Pesanan $meja_antrean Selesai & Stok Otomatis Berkurang!'); window.location='kasir.php';</script>";
    exit;
}

// 5. Aksi TUTUP PEMBUKUAN SHIFT (CLOSING KASIR DENGAN NAMA KASIR & SHIFT)
if (isset($_POST['tutup_pembukuan'])) {
    $shift_ditutup = mysqli_real_escape_string($koneksi, trim($_POST['shift_tutup'] ?? $shift_aktif['shift_nama']));
    $nama_kasir_tutup = mysqli_real_escape_string($koneksi, trim($_POST['nama_kasir_tutup'] ?? $shift_aktif['nama_kasir']));
    $shift_berikutnya = trim($_POST['shift_berikutnya'] ?? '');
    $nama_kasir_berikutnya = trim($_POST['nama_kasir_berikutnya'] ?? '');

    $q_closing_stat = mysqli_query($koneksi, "SELECT SUM(total_harga) as omzet, SUM(qty) as item_terjual, COUNT(DISTINCT no_meja) as total_order 
                                              FROM pesanan WHERE status_closing = 'closed'");
    $c_stat = mysqli_fetch_assoc($q_closing_stat);
    $omzet_c = $c_stat['omzet'] ?? 0;
    $item_c = $c_stat['item_terjual'] ?? 0;
    $order_c = $c_stat['total_order'] ?? 0;

    if ($omzet_c > 0 || $order_c > 0) {
        $tgl_now = date('Y-m-d H:i:s');
        
        $q_save = mysqli_query($koneksi, "INSERT INTO closing_kasir (tanggal, total_transaksi, total_porsi, total_omzet, nama_kasir, shift_kasir) 
                                          VALUES ('$tgl_now', '$order_c', '$item_c', '$omzet_c', '$nama_kasir_tutup', '$shift_ditutup')");

        if (!$q_save) {
            $q_save = mysqli_query($koneksi, "INSERT INTO closing_kasir (tanggal_closing, total_transaksi, total_porsi, total_omzet, nama_kasir, shift_kasir) 
                                    VALUES ('$tgl_now', '$order_c', '$item_c', '$omzet_c', '$nama_kasir_tutup', '$shift_ditutup')");
        }

        $id_closing_baru = mysqli_insert_id($koneksi);

        if ($id_closing_baru) {
            mysqli_query($koneksi, "UPDATE pesanan SET status_closing = 'archived', id_closing = '$id_closing_baru', nama_kasir = IF(nama_kasir = '' OR nama_kasir IS NULL, '$nama_kasir_tutup', nama_kasir), shift_kasir = IF(shift_kasir = '' OR shift_kasir IS NULL, '$shift_ditutup', shift_kasir) WHERE status_closing = 'closed'");
        } else {
            mysqli_query($koneksi, "UPDATE pesanan SET status_closing = 'archived' WHERE status_closing = 'closed'");
        }

        // Jika diisi petugas shift berikutnya (misal dari Shift Pagi ganti ke Shift Sore), otomatis aktifkan shift baru
        if ($nama_kasir_berikutnya !== '') {
            $next_s = $shift_berikutnya !== '' ? $shift_berikutnya : 'Shift 2 (Sore)';
            kopi_iye_set_shift_aktif($koneksi, $next_s, $nama_kasir_berikutnya);
        } elseif ($shift_berikutnya !== '') {
            kopi_iye_set_shift_aktif($koneksi, $shift_berikutnya, $nama_kasir_tutup);
        }

        echo "<script>alert('Pembukuan $shift_ditutup (Kasir: $nama_kasir_tutup) berhasil ditutup pada $tgl_now WIB!'); window.location='kasir.php';</script>";
        exit;
    } else {
        echo "<script>alert('Belum ada transaksi yang selesai disajikan oleh Barista/Dapur (status CLOSED) pada shift ini! Selesaikan pesanan aktif di menu Barista & Dapur terlebih dahulu.'); window.location='kasir.php';</script>";
        exit;
    }
}

// Stats Shift Aktif
$q_stat = mysqli_query($koneksi, "SELECT SUM(total_harga) as omzet, SUM(qty) as item_terjual, COUNT(DISTINCT no_meja) as total_order 
                                  FROM pesanan WHERE status_closing = 'closed'");
$stat = mysqli_fetch_assoc($q_stat);
$omzet = $stat['omzet'] ?? 0;
$item_terjual = $stat['item_terjual'] ?? 0;
$total_order = $stat['total_order'] ?? 0;

// Fetch SEMUA Pesanan Aktif (Status OPEN)
$q_antrean = mysqli_query($koneksi, "SELECT no_meja, id_menu, SUM(qty) as total_qty, SUM(total_harga) as subtotal, MAX(id_pesanan) as max_id 
                                     FROM pesanan 
                                     WHERE status_closing = 'open' 
                                     GROUP BY no_meja, id_menu 
                                     ORDER BY max_id DESC");
$antrean_list = [];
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
    $a['nama_menu'] = $item_menu ? $item_menu['nama_menu'] : 'Menu #'.$clean_id;
    $a['catatan'] = trim($catatan_text);
    $a['is_kasir_paid'] = $is_kasir_paid;

    $antrean_list[$a['no_meja']]['items'][] = $a;
    
    if (!isset($antrean_list[$a['no_meja']]['is_kasir_direct'])) {
        $antrean_list[$a['no_meja']]['is_kasir_direct'] = $is_kasir_paid;
    } elseif ($is_kasir_paid) {
        $antrean_list[$a['no_meja']]['is_kasir_direct'] = true;
    }
}

$open_count = count($antrean_list);

// Pre-compute Kasir Cart Totals
$grand_kasir = 0;
$kasir_total_qty = 0;
$is_valid_cart = false;
foreach ($_SESSION['cart_kasir'] as $kc => $ci) {
    if (!is_array($ci)) continue;
    $mk_tmp = $menu_list[$ci['id_menu']] ?? null;
    if ($mk_tmp) {
        $is_valid_cart = true;
        $kasir_total_qty += (int)$ci['qty'];
        $grand_kasir += ($mk_tmp['harga'] * (int)$ci['qty']);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOPI IYE — Point of Sale &amp; Kasir</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
</head>
<body>

<div class="app-shell">
    <!-- Left Sidebar -->
    <?php kopi_iye_sidebar('kasir', $open_count); ?>

    <!-- Main Workspace -->
    <div class="app-main">
        <?php kopi_iye_topbar('Point of Sale', $shift_aktif['shift_nama'] . ' • ' . $shift_aktif['nama_kasir'], $open_count); ?>

        <main class="app-content">

            <?php if (isset($_GET['shift_updated'])): ?>
            <div class="alert alert-success border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between py-2 px-3 mb-3 small fw-semibold">
                <div>
                    <i class="fa-solid fa-circle-check me-1 text-success"></i>
                    Shift &amp; Petugas Kasir Aktif berhasil disimpan: <strong><?= htmlspecialchars($shift_aktif['nama_kasir']); ?></strong> (<strong><?= htmlspecialchars($shift_aktif['shift_nama']); ?></strong>) — Nama ini otomatis tercetak di Struk Pembelian &amp; Pembukuan.
                </div>
                <a href="kasir.php" class="btn-close" style="font-size: 0.7rem;"></a>
            </div>
            <?php endif; ?>

            <!-- PANEL KHUSUS PILIH SHIFT & NAMA KASIR YANG MELAYANI -->
            <div class="saas-card mb-3 p-3" id="panelShiftKasir" style="background: linear-gradient(90deg, #FFF1F2 0%, #FFFFFF 65%); border: 1.5px solid var(--brand-red-border);">
                <form method="POST" action="kasir.php" class="row g-2 align-items-center">
                    <div class="col-xl-4 col-lg-12">
                        <div class="d-flex align-items-center gap-3">
                            <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 44px; height: 44px; background: var(--brand-red); color: #FFFFFF; font-size: 1.1rem; box-shadow: 0 6px 14px rgba(235,31,42,0.25);">
                                <i class="fa-solid fa-id-badge"></i>
                            </div>
                            <div>
                                <div class="fw-extrabold text-dark" style="font-size: 0.92rem; font-weight: 800;">
                                    Kasir Melayani: <span style="color: var(--brand-red);"><?= htmlspecialchars($shift_aktif['nama_kasir']); ?></span>
                                </div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    Aktif di <strong><?= htmlspecialchars($shift_aktif['shift_nama']); ?></strong> • Bisa diganti kapan saja di kanan ini &rarr;
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-4">
                        <label class="field-label-clean mb-1" style="font-size: 0.7rem;">Pilih Shift Kasir</label>
                        <select name="shift_nama" class="select-clean fw-bold" style="height: 40px; font-size: 0.83rem;">
                            <?php 
                            $opsi_shift = ['Shift 1 (Pagi)', 'Shift 2 (Sore)', 'Shift 3 (Malam)'];
                            foreach ($opsi_shift as $os):
                                $sel_s = ($shift_aktif['shift_nama'] === $os) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($os); ?>" <?= $sel_s; ?>><?= htmlspecialchars($os); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-xl-3 col-md-5">
                        <label class="field-label-clean mb-1" style="font-size: 0.7rem;">Nama Kasir (Tampil di Struk)</label>
                        <input type="text" name="nama_kasir" class="input-clean fw-bold" style="height: 40px; font-size: 0.83rem;" value="<?= htmlspecialchars($shift_aktif['nama_kasir']); ?>" placeholder="Ketik nama kasir pagi / sore..." required>
                    </div>

                    <div class="col-xl-2 col-md-3 d-flex align-items-end">
                        <button type="submit" name="simpan_shift_kasir" class="btn-primary-red py-2 px-3 w-100 mt-1 mt-md-3" style="height: 40px; font-size: 0.82rem;">
                            <i class="fa-solid fa-user-check"></i>
                            <span>Simpan Shift</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- KPI Summary Row + Closing Shift Button -->
            <div class="row g-3 mb-4 align-items-stretch">
                <div class="col-xl-3 col-md-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Omzet <?= htmlspecialchars($shift_aktif['shift_nama']); ?></div>
                            <h3 class="kpi-value" style="color: var(--brand-red);">Rp <?= number_format($omzet, 0, ',', '.'); ?></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-red">
                            <i class="fa-solid fa-wallet"></i>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Produk Terjual</div>
                            <h3 class="kpi-value"><?= (int)$item_terjual; ?> <span class="fs-6 fw-semibold text-muted">Porsi</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-amber">
                            <i class="fa-solid fa-mug-hot"></i>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Transaksi Selesai</div>
                            <h3 class="kpi-value"><?= (int)$total_order; ?> <span class="fs-6 fw-semibold text-muted">Order</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-emerald">
                            <i class="fa-solid fa-receipt"></i>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6">
                    <button type="button" class="w-100 h-100 border-0 rounded-4 p-3 d-flex align-items-center justify-content-between text-start shadow-sm" style="background: #18181B; color: #FFFFFF; cursor: pointer; transition: transform 0.16s ease;" data-bs-toggle="modal" data-bs-target="#modalTutupShift">
                        <div>
                            <div class="small fw-bold" style="color: #FDA4AF; font-size: 0.7rem; letter-spacing: 0.04em;">AKHIR SHIFT • <?= htmlspecialchars(strtoupper($shift_aktif['nama_kasir'])); ?></div>
                            <div class="fw-extrabold fs-6 mt-1">Tutup Pembukuan Shift</div>
                        </div>
                        <div class="kpi-icon-box" style="background: var(--brand-red); color: #FFFFFF;">
                            <i class="fa-solid fa-lock"></i>
                        </div>
                    </button>
                </div>
            </div>

            <!-- Section Antrean Pesanan Aktif (Terhubung ke Barista & Dapur) -->
            <?php if (!empty($antrean_list)): ?>
            <div class="saas-card mb-4" id="antreanAktif">
                <div class="saas-card-header flex-wrap" style="background: var(--brand-red-soft);">
                    <h6 class="saas-card-title">
                        <i class="fa-solid fa-bell-concierge"></i>
                        <span>Antrean Pesanan Aktif di Barista &amp; Dapur (<?= $open_count; ?> Meja)</span>
                    </h6>
                    <a href="barista.php" class="btn btn-sm fw-bold rounded-3 px-3 py-2 text-white" style="background: var(--brand-red); font-size: 0.78rem;">
                        <i class="fa-solid fa-fire-burner me-1"></i> Buka Layar Barista &amp; Dapur
                    </a>
                </div>
                <div class="p-3">
                    <div class="row g-3">
                        <?php foreach ($antrean_list as $meja_name => $data_ant): 
                            $tot_ant = 0;
                            $is_kasir_direct = $data_ant['is_kasir_direct'];
                            $items_ant = $data_ant['items'];
                        ?>
                        <div class="col-xl-4 col-md-6">
                            <div class="queue-ticket-card">
                                <div>
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 pb-2 mb-2 border-bottom">
                                        <h6 class="fw-extrabold m-0 text-break" style="font-size: 0.92rem; color: var(--text-primary);">
                                            <i class="fa-solid fa-chair me-1 text-danger"></i> <?= htmlspecialchars($meja_name); ?>
                                        </h6>
                                        <?php if ($is_kasir_direct): ?>
                                            <span class="stock-pill-mini available"><i class="fa-solid fa-circle-check me-1"></i>Lunas (Diracik Barista)</span>
                                        <?php else: ?>
                                            <span class="stock-pill-mini empty"><i class="fa-solid fa-clock me-1"></i>Self-Order (Belum Bayar)</span>
                                        <?php endif; ?>
                                    </div>

                                    <ul class="list-unstyled small mb-3">
                                        <?php foreach ($items_ant as $i_a): 
                                            $sub_a = $i_a['subtotal'];
                                            $tot_ant += $sub_a;
                                        ?>
                                        <li class="py-1 border-bottom" style="border-color: #F3F4F6 !important;">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span class="fw-semibold text-dark"><?= htmlspecialchars($i_a['nama_menu']); ?> <strong class="text-danger">x<?= $i_a['total_qty']; ?></strong></span>
                                                <span class="fw-bold">Rp <?= number_format($sub_a, 0, ',', '.'); ?></span>
                                            </div>
                                            <?php if (!empty($i_a['catatan'])): ?>
                                                <div class="note-chip"><i class="fa-solid fa-pen" style="font-size: 0.62rem;"></i> <?= htmlspecialchars($i_a['catatan']); ?></div>
                                            <?php endif; ?>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <span class="small fw-bold text-muted">Total Tagihan</span>
                                        <span class="fw-extrabold fs-6" style="color: var(--brand-red); font-weight: 800;">Rp <?= number_format($tot_ant, 0, ',', '.'); ?></span>
                                    </div>

                                    <?php if (!$is_kasir_direct): ?>
                                        <button type="button" class="btn-primary-red py-2" onclick="openBayarPelangganModal('<?= htmlspecialchars($meja_name, ENT_QUOTES); ?>', <?= (float)$tot_ant; ?>)">
                                            <i class="fa-solid fa-cash-register"></i>
                                            <span>Terima Bayar &amp; Cetak Struk</span>
                                        </button>
                                    <?php else: ?>
                                        <a href="barista.php" class="btn w-100 fw-bold py-2 rounded-3" style="background: #ECFDF5; color: #059669; border: 1px solid #A7F3D0; font-size: 0.82rem;">
                                            <i class="fa-solid fa-bell-concierge me-1"></i> Diproses di Menu Barista &amp; Dapur
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- MAIN TAVE POS SPLIT VIEW: CATALOG + ORDER DETAIL KASIR -->
            <div class="row g-4 align-items-start">

                <!-- LEFT / CENTER: MENU CATALOG -->
                <div class="col-xl-8 col-lg-7">
                    <div class="catalog-toolbar">
                        <div class="category-pills-wrap" id="posCategoryPills">
                            <button type="button" class="cat-pill active" data-filter="all">All</button>
                            <button type="button" class="cat-pill" data-filter="kopi">Coffee</button>
                            <button type="button" class="cat-pill" data-filter="non-kopi">Non-Coffee</button>
                            <button type="button" class="cat-pill" data-filter="minuman">Minuman</button>
                            <button type="button" class="cat-pill" data-filter="makanan">Food</button>
                        </div>

                        <div class="toolbar-search-group">
                            <div class="search-box-modern">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="posSearchInput" placeholder="Search menu...">
                            </div>
                            <select id="posStockFilter" class="select-modern-filter">
                                <option value="all">Semua Stok</option>
                                <option value="instock">In stock only</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3" id="posMenuGrid">
                        <?php foreach ($menu_list as $id_m => $m): 
                            $kat_clean = strtolower($m['nama_kategori'] ?? 'umum');
                            $is_makanan = kopi_iye_is_makanan($m['nama_menu'], $kat_clean);
                            $is_minuman = !$is_makanan;
                            $kat_type = $is_makanan ? 'makanan' : 'minuman';

                            $visual = kopi_iye_menu_visual($m['nama_menu'], $kat_clean);
                            $sub_cat = $visual['sub_cat'];
                            $s_dinamis = $m['stok_dinamis'];
                            $tersedia = ($s_dinamis > 0);
                            $safe_name = htmlspecialchars($m['nama_menu'], ENT_QUOTES);
                        ?>
                        <div class="col-xl-4 col-md-6 pos-menu-card-col"
                             data-category="<?= $kat_type; ?>"
                             data-subcat="<?= $sub_cat; ?>"
                             data-stock="<?= $tersedia ? '1' : '0'; ?>"
                             data-nama="<?= htmlspecialchars(strtolower($m['nama_menu'] . ' ' . ($m['deskripsi'] ?? ''))); ?>">
                            <div class="tave-product-card <?= $visual['glow']; ?> <?= !$tersedia ? 'out-of-stock' : ''; ?>">
                                <div>
                                    <div class="card-top-meta">
                                        <span class="card-cat-label">
                                            <?= $sub_cat === 'kopi' ? 'Coffee' : ($sub_cat === 'non-kopi' ? 'Non-Coffee' : htmlspecialchars($m['nama_kategori'] ?? 'Food')); ?>
                                        </span>
                                        <div class="card-meta-right">
                                            <span class="stock-pill-mini <?= $tersedia ? 'available' : 'empty'; ?>">
                                                <?= $tersedia ? $s_dinamis . ' porsi' : 'Habis'; ?>
                                            </span>
                                            <?php if ($tersedia): ?>
                                            <button type="button" class="btn-expand-icon" onclick="openNoteModal(<?= $id_m; ?>, '<?= $safe_name; ?>', '<?= $kat_type; ?>')">
                                                <i class="fa-solid fa-up-right-and-down-left-from-center"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="card-visual-stage" <?php if ($tersedia): ?>onclick="openNoteModal(<?= $id_m; ?>, '<?= $safe_name; ?>', '<?= $kat_type; ?>')"<?php endif; ?>>
                                        <?= $visual['svg']; ?>
                                    </div>
                                </div>

                                <div class="card-bottom-info">
                                    <div>
                                        <h5 class="card-title-menu"><?= htmlspecialchars($m['nama_menu']); ?></h5>
                                        <div class="card-price-menu">Rp <?= number_format($m['harga'], 0, ',', '.'); ?></div>
                                    </div>

                                    <?php if ($tersedia): ?>
                                        <button type="button" class="btn-add-square" onclick="openNoteModal(<?= $id_m; ?>, '<?= $safe_name; ?>', '<?= $kat_type; ?>')" title="Tambah ke Order Kasir">
                                            <i class="fa-solid fa-plus"></i>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn-add-square" disabled>
                                            <i class="fa-solid fa-ban"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- RIGHT COLUMN: ORDER DETAIL KASIR PANEL -->
                <div class="col-xl-4 col-lg-5">
                    <div class="order-detail-panel">
                        <div class="order-panel-header">
                            <div>
                                <span class="order-panel-title">Order Detail</span>
                                <span class="order-code-tag">#POS-KASIR</span>
                            </div>
                            <?php if ($is_valid_cart): ?>
                                <a href="kasir.php?clear_cart=1" class="btn btn-sm btn-light text-danger fw-bold rounded-3 py-1 px-2" style="font-size: 0.74rem;" onclick="return confirm('Reset keranjang kasir?');">
                                    <i class="fa-regular fa-trash-can me-1"></i>Reset
                                </a>
                            <?php else: ?>
                                <span class="text-muted"><i class="fa-solid fa-ellipsis-vertical"></i></span>
                            <?php endif; ?>
                        </div>

                        <form method="POST" action="kasir.php" id="formKasirPos">
                            <!-- Dine-in / Takeaway Switch -->
                            <div class="order-mode-switch">
                                <button type="button" class="mode-switch-btn active" id="kasirTabDine" onclick="setKasirMode('dinein')">
                                    <i class="fa-solid fa-chair me-1"></i> Dine-in
                                </button>
                                <button type="button" class="mode-switch-btn" id="kasirTabTake" onclick="setKasirMode('takeaway')">
                                    <i class="fa-solid fa-bag-shopping me-1"></i> Takeaway
                                </button>
                            </div>

                            <input type="hidden" name="no_meja" id="kasirPilihMeja" value="<?= htmlspecialchars($default_meja_kasir); ?>">

                            <div class="mb-3" id="kasirBoxMeja">
                                <label class="field-label-clean">Pilih Meja</label>
                                <select id="kasirSelectDineIn" class="select-clean fw-bold">
                                    <?php if (!empty($daftar_meja)): ?>
                                        <?php foreach ($daftar_meja as $dm): ?>
                                            <option value="<?= htmlspecialchars($dm['nama_meja']); ?>"><?= htmlspecialchars($dm['nama_meja']); ?> (<?= htmlspecialchars($dm['area']); ?>)</option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="Meja 01">Meja 01</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="field-label-clean">Customer name</label>
                                <input type="text" name="nama_pemesan" id="kasirNamaPelanggan" class="input-clean" placeholder="Walk-in / Nama pelanggan...">
                            </div>

                            <div class="p-2 px-3 rounded-3 mb-3 d-flex align-items-center justify-content-between" style="background: #FFF1F2; border: 1px solid #FECDD3; font-size: 0.76rem;">
                                <div>
                                    <span class="text-muted">Dilayani Kasir:</span>
                                    <strong class="text-danger ms-1"><?= htmlspecialchars($shift_aktif['nama_kasir']); ?></strong>
                                    <span class="text-muted">(<?= htmlspecialchars($shift_aktif['shift_nama']); ?>)</span>
                                </div>
                                <a href="#panelShiftKasir" class="text-danger fw-bold text-decoration-none" title="Ubah Shift & Nama Kasir">Ganti</a>
                            </div>

                            <!-- Detail Item -->
                            <div class="d-flex justify-content-between align-items-center mb-2 pt-1">
                                <span class="field-label-clean m-0">Detail Item</span>
                                <span class="badge rounded-pill" style="background: var(--brand-red-soft); color: var(--brand-red); font-weight: 700; font-size: 0.72rem;">
                                    <?= $kasir_total_qty; ?> Porsi
                                </span>
                            </div>

                            <?php if ($is_valid_cart): ?>
                                <div class="detail-items-wrap">
                                    <?php foreach ($_SESSION['cart_kasir'] as $key_cart => $cart_item):
                                        if (!is_array($cart_item)) continue;
                                        $id_k = $cart_item['id_menu'];
                                        $qty_k = (int)$cart_item['qty'];
                                        $note_k = $cart_item['catatan'];
                                        $mk = $menu_list[$id_k] ?? null;
                                        if (!$mk) continue;

                                        $thumb_k = kopi_iye_menu_visual($mk['nama_menu'], $mk['nama_kategori'] ?? 'minuman');
                                        $subk = $mk['harga'] * $qty_k;
                                    ?>
                                    <div class="order-item-row">
                                        <div class="order-item-thumb">
                                            <?= $thumb_k['svg']; ?>
                                        </div>
                                        <div class="order-item-info">
                                            <div class="order-item-name"><?= htmlspecialchars($mk['nama_menu']); ?></div>
                                            <?php if (!empty($note_k)): ?>
                                                <div class="order-item-note">
                                                    <span><?= htmlspecialchars($note_k); ?></span>
                                                    <i class="fa-regular fa-pen-to-square" style="font-size: 0.68rem;"></i>
                                                </div>
                                            <?php endif; ?>
                                            <div class="order-item-price">Rp <?= number_format($subk, 0, ',', '.'); ?></div>
                                        </div>
                                        <div class="qty-stepper-clean">
                                            <a href="kasir.php?reduce_key=<?= urlencode($key_cart); ?>" class="qty-btn-mini">-</a>
                                            <span class="qty-num-mini"><?= $qty_k; ?></span>
                                            <a href="kasir.php?increase_key=<?= urlencode($key_cart); ?>" class="qty-btn-mini">+</a>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 my-2 rounded-4" style="background: #FAFAFB; border: 1px dashed var(--border-default);">
                                    <i class="fa-solid fa-basket-shopping text-muted mb-2 opacity-50 fa-lg"></i>
                                    <div class="small fw-bold text-dark">Keranjang kasir kosong</div>
                                    <p class="text-muted mb-0" style="font-size: 0.73rem;">Klik tombol <strong>+</strong> pada menu di kiri.</p>
                                </div>
                            <?php endif; ?>

                            <!-- Payment Detail -->
                            <div class="field-label-clean mt-3 mb-2">Payment detail</div>

                            <div class="mb-2">
                                <select name="metode_bayar" class="select-clean fw-semibold mb-2" id="paymentMethodSelect">
                                    <option value="Cash (Tunai)">💵 Tunai (Cash)</option>
                                    <option value="QRIS">📱 QRIS Kopi Iye</option>
                                    <option value="Debit / Card">💳 Debit / Card</option>
                                </select>

                                <input type="number" name="nominal_bayar" id="inputNominalBayar" class="input-clean fw-bold" placeholder="Masukkan nominal uang diterima (Rp)" min="<?= $grand_kasir; ?>" <?= $is_valid_cart ? 'required' : 'disabled'; ?>>

                                <?php if ($is_valid_cart): ?>
                                <div class="quick-cash-grid">
                                    <button type="button" class="chip-cash" onclick="setQuickCash(<?= $grand_kasir; ?>)">Uang Pas</button>
                                    <button type="button" class="chip-cash" onclick="setQuickCash(20000)">20rb</button>
                                    <button type="button" class="chip-cash" onclick="setQuickCash(50000)">50rb</button>
                                    <button type="button" class="chip-cash" onclick="setQuickCash(100000)">100rb</button>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="payment-summary-box mt-2">
                                <div class="summary-line">
                                    <span>Subtotal (<?= $kasir_total_qty; ?> items)</span>
                                    <strong>Rp <?= number_format($grand_kasir, 0, ',', '.'); ?></strong>
                                </div>
                                <div class="summary-line">
                                    <span>Estimasi Kembalian</span>
                                    <strong id="liveKembalianText" class="text-success">Rp 0</strong>
                                </div>
                                <div class="summary-divider-dashed"></div>
                                <div class="summary-total-line">
                                    <span>Total</span>
                                    <span class="total-amount">Rp <?= number_format($grand_kasir, 0, ',', '.'); ?></span>
                                </div>
                            </div>

                            <button type="submit" name="bayar_langsung" class="btn-primary-red" <?= !$is_valid_cart ? 'disabled' : ''; ?>>
                                <span>Process order &amp; Struk</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>
                        </form>
                    </div>
                </div>

            </div>
        </main>
    </div>
</div>

<!-- Modal Pop-Up Catatan Khusus Per Produk (Kasir) -->
<div class="modal fade" id="modalNoteKasir" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div class="d-flex align-items-center gap-2">
                    <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 30px; height: 30px; border-radius: 8px;">
                    <h6 class="modal-title fw-bold text-dark m-0" id="noteModalMenuTitle">Tambah Pesanan</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="kasir.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="id_menu" id="noteModalIdMenu">

                    <div id="kasirBoxVarian" class="mb-3">
                        <label class="field-label-clean mb-2">Pilih Varian Suhu</label>
                        <div class="d-flex gap-2">
                            <div class="variant-radio-card">
                                <input type="radio" name="varian_item" id="kasirVarIce" value="Ice">
                                <label class="variant-radio-label" for="kasirVarIce">
                                    <i class="fa-solid fa-snowflake"></i> Ice
                                </label>
                            </div>
                            <div class="variant-radio-card">
                                <input type="radio" name="varian_item" id="kasirVarHot" value="Hot">
                                <label class="variant-radio-label" for="kasirVarHot">
                                    <i class="fa-solid fa-mug-hot"></i> Hot
                                </label>
                            </div>
                        </div>
                    </div>

                    <label class="field-label-clean">Catatan Khusus (Opsional)</label>
                    <input type="text" name="catatan_item" id="kasirCatatanInput" class="input-clean" placeholder="Contoh: Less sugar, less ice...">

                    <!-- Saran Catatan Khusus Minuman (Kasir) -->
                    <div id="kasirNotesMinuman" class="d-flex flex-wrap gap-1 mt-2">
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Less Sugar')">Less Sugar</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Normal Sugar')">Normal Sugar</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('No Sugar')">No Sugar</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Less Ice')">Less Ice</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Normal Ice')">Normal Ice</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Extra Ice')">Extra Ice</button>
                    </div>

                    <!-- Saran Catatan Khusus Makanan (Burger, Mie, Nasi, Snack, dll) -->
                    <div id="kasirNotesMakanan" class="d-flex flex-wrap gap-1 mt-2 d-none">
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Tidak Pedas')">Tidak Pedas</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Extra Pedas')">Extra Pedas</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Saus Pisah')">Saus Pisah</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Tanpa Sayur')">Tanpa Sayur</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Tanpa Bawang')">Tanpa Bawang</button>
                        <button type="button" class="note-preset-chip" onclick="appendKasirNote('Bungkus Rapi')">Bungkus Rapi</button>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" name="add_kasir_item" class="btn-primary-red">
                        <i class="fa-solid fa-plus"></i>
                        <span>Tambahkan ke Keranjang Kasir</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Terima Bayar & Cetak Struk untuk Pesanan Self-Order Pelanggan -->
<div class="modal fade" id="modalBayarPelanggan" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div class="d-flex align-items-center gap-2">
                    <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 30px; height: 30px; border-radius: 8px;">
                    <div>
                        <h6 class="modal-title fw-bold text-dark m-0">Terima Bayar &amp; Cetak Struk</h6>
                        <small class="text-muted" style="font-size: 0.72rem;" id="bayarPelMejaTitle"></small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="kasir.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="meja_bayar" id="bayarPelMejaInput">

                    <div class="p-3 rounded-3 mb-3 text-center" style="background: #FFF1F2; border: 1px dashed #FECDD3;">
                        <div class="small text-muted">Total Tagihan Pelanggan</div>
                        <div class="fs-4 fw-extrabold" style="color: var(--brand-red); font-weight: 800;" id="bayarPelTotalDisplay">Rp 0</div>
                        <div class="small text-muted mt-1" style="font-size: 0.72rem;">
                            Kasir Melayani: <strong><?= htmlspecialchars($shift_aktif['nama_kasir']); ?></strong> (<?= htmlspecialchars($shift_aktif['shift_nama']); ?>)
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="field-label-clean">Metode Pembayaran</label>
                        <select name="metode_bayar_pelanggan" class="select-clean fw-bold">
                            <option value="Cash (Tunai)">💵 Tunai (Cash)</option>
                            <option value="QRIS">📱 QRIS Kopi Iye</option>
                            <option value="Debit / Card">💳 Debit / Card</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="field-label-clean">Nominal Uang Diterima (Rp)</label>
                        <input type="number" name="nominal_bayar_pelanggan" id="bayarPelNominalInput" class="input-clean fw-bold" required>
                        <div class="quick-cash-grid mt-2">
                            <button type="button" class="chip-cash" onclick="setPelCashPas()">Uang Pas</button>
                            <button type="button" class="chip-cash" onclick="setPelCash(20000)">20rb</button>
                            <button type="button" class="chip-cash" onclick="setPelCash(50000)">50rb</button>
                            <button type="button" class="chip-cash" onclick="setPelCash(100000)">100rb</button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" name="bayar_pesanan_pelanggan" class="btn-primary-red">
                        <i class="fa-solid fa-print"></i>
                        <span>Proses Lunas &amp; Tampilkan Struk</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Tutup Pembukuan Shift Kasir + Pergantian Shift -->
<div class="modal fade" id="modalTutupShift" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center rounded-3" style="width: 34px; height: 34px; background: #18181B; color: #FFFFFF;">
                        <i class="fa-solid fa-lock"></i>
                    </div>
                    <div>
                        <h6 class="modal-title fw-bold text-dark m-0">Tutup Pembukuan Shift Kasir</h6>
                        <small class="text-muted" style="font-size: 0.72rem;">Rekam penutupan shift &amp; atas nama kasir yang bertugas</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="kasir.php">
                <div class="modal-body p-4">
                    <div class="p-3 rounded-3 mb-3" style="background: #FAFAFB; border: 1px solid var(--border-light);">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="text-muted">Total Transaksi Selesai:</span>
                            <strong class="text-dark"><?= (int)$total_order; ?> Order (<?= (int)$item_terjual; ?> Porsi)</strong>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-1 border-top mt-1">
                            <span class="small fw-bold text-dark">Total Omzet Shift Ini:</span>
                            <strong class="fs-6" style="color: var(--brand-red);">Rp <?= number_format($omzet, 0, ',', '.'); ?></strong>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="field-label-clean">Shift yang Ditutup Saat Ini</label>
                        <select name="shift_tutup" class="select-clean fw-bold" required>
                            <?php 
                            $opsi_shift_t = ['Shift 1 (Pagi)', 'Shift 2 (Sore)', 'Shift 3 (Malam)'];
                            foreach ($opsi_shift_t as $ost):
                                $sel_t = ($shift_aktif['shift_nama'] === $ost) ? 'selected' : '';
                            ?>
                                <option value="<?= htmlspecialchars($ost); ?>" <?= $sel_t; ?>><?= htmlspecialchars($ost); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="field-label-clean">Nama Kasir Penanggung Jawab Shift Ini</label>
                        <input type="text" name="nama_kasir_tutup" class="input-clean fw-bold" value="<?= htmlspecialchars($shift_aktif['nama_kasir']); ?>" placeholder="Nama kasir yang menutup shift..." required>
                    </div>

                    <div class="p-3 rounded-3 mt-3" style="background: #FFF1F2; border: 1px dashed #FECDD3;">
                        <div class="fw-bold text-danger small mb-2">
                            <i class="fa-solid fa-right-left me-1"></i> Pergantian ke Shift Berikutnya (Opsional)
                        </div>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="field-label-clean" style="font-size: 0.72rem;">Shift Selanjutnya</label>
                                <?php
                                $default_next_shift = ($shift_aktif['shift_nama'] === 'Shift 1 (Pagi)') ? 'Shift 2 (Sore)' : (($shift_aktif['shift_nama'] === 'Shift 2 (Sore)') ? 'Shift 3 (Malam)' : 'Shift 1 (Pagi)');
                                ?>
                                <select name="shift_berikutnya" class="select-clean fw-bold" style="height: 36px; font-size: 0.8rem;">
                                    <?php foreach ($opsi_shift_t as $osn): ?>
                                        <option value="<?= htmlspecialchars($osn); ?>" <?= ($default_next_shift === $osn) ? 'selected' : ''; ?>><?= htmlspecialchars($osn); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="field-label-clean" style="font-size: 0.72rem;">Nama Kasir Shift Berikutnya</label>
                                <input type="text" name="nama_kasir_berikutnya" class="input-clean fw-bold" style="height: 36px; font-size: 0.8rem;" placeholder="Contoh: Nama kasir sore...">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" name="tutup_pembukuan" class="btn-primary-red">
                        <i class="fa-solid fa-check-circle"></i>
                        <span>Simpan Pembukuan &amp; Tutup Shift</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Pop-Up Struk Kembalian (Print-Ready dengan Nama Kasir & Shift) -->
<?php if ($show_receipt_modal): ?>
<div class="modal fade show d-block" tabindex="-1" style="background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(3px);">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content rounded-4 border-0 p-4 shadow-lg" id="printableReceiptArea">
            <div class="text-center mb-3">
                <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 56px; height: 56px; border-radius: 14px; object-fit: cover;" class="mb-2 shadow-sm">
                <h5 class="fw-extrabold text-dark m-0" style="font-weight: 800;">KOPI IYE</h5>
                <div class="text-muted" style="font-size: 0.74rem;">Cafe &amp; Roastery • <?= date('d M Y, H:i'); ?> WIB</div>
                <div class="mt-2">
                    <span class="stock-pill-mini available"><i class="fa-solid fa-circle-check me-1"></i>Transaksi Lunas</span>
                </div>
            </div>

            <!-- Informasi Meja, Pelanggan & Nama Kasir Shift yang Melayani -->
            <div class="p-2 px-3 rounded-3 mb-2 small" style="background: #FFF1F2; border: 1px solid #FECDD3; font-size: 0.78rem;">
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Meja / Pelanggan:</span>
                    <?php
                    $receipt_label_pelanggan = ($receipt_nama !== '' && $receipt_nama !== $receipt_meja)
                        ? ($receipt_meja . ' (' . $receipt_nama . ')')
                        : $receipt_meja;
                    ?>
                    <strong class="text-dark"><?= htmlspecialchars($receipt_label_pelanggan); ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Dilayani oleh (Kasir):</span>
                    <strong style="color: var(--brand-red);"><?= htmlspecialchars($receipt_kasir); ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Shift Operasional:</span>
                    <strong class="text-dark"><?= htmlspecialchars($receipt_shift); ?></strong>
                </div>
            </div>

            <div class="p-3 rounded-3 mb-3" style="background: #FAFAFB; border: 1px dashed var(--border-default); font-size: 0.85rem;">
                <div class="fw-bold text-muted small border-bottom pb-1 mb-2">RINCIAN STRUK PEMBELIAN</div>
                <?php foreach ($receipt_items as $ri): ?>
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <span class="d-block fw-bold text-dark"><?= htmlspecialchars($ri['nama_menu']); ?> x<?= $ri['qty']; ?></span>
                        <?php if (!empty($ri['catatan'])): ?>
                            <span class="note-chip"><i class="fa-solid fa-pen" style="font-size: 0.6rem;"></i> <?= htmlspecialchars($ri['catatan']); ?></span>
                        <?php endif; ?>
                    </div>
                    <span class="fw-bold">Rp <?= number_format($ri['subtotal'], 0, ',', '.'); ?></span>
                </div>
                <?php endforeach; ?>

                <div class="summary-divider-dashed"></div>

                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Metode Bayar</span>
                    <span class="fw-semibold text-dark"><?= htmlspecialchars($receipt_metode); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Total Pembelian</span>
                    <span class="fw-bold text-dark">Rp <?= number_format($receipt_total, 0, ',', '.'); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">Nominal Dibayar</span>
                    <span class="fw-bold text-dark">Rp <?= number_format($receipt_bayar, 0, ',', '.'); ?></span>
                </div>
                <div class="d-flex justify-content-between pt-2 border-top mt-2">
                    <span class="fw-extrabold" style="color: var(--brand-red); font-weight: 800;">KEMBALIAN</span>
                    <span class="fw-extrabold text-success fs-6" style="font-weight: 800;">Rp <?= number_format($receipt_kembalian, 0, ',', '.'); ?></span>
                </div>
            </div>

            <div class="text-center text-muted mb-3" style="font-size: 0.72rem;">
                Terima kasih telah berkunjung ke <strong>Kopi Iye</strong>!<br>
                Pesanan Anda sedang disiapkan oleh Barista &amp; Dapur.
            </div>

            <div class="d-flex flex-wrap gap-2 no-print">
                <button type="button" class="btn btn-light border fw-bold py-2 px-3 rounded-3" onclick="window.print()">
                    <i class="fa-solid fa-print me-1"></i> Cetak Struk
                </button>
                <a href="barista.php" class="btn-primary-red flex-grow-1" onclick="localStorage.removeItem('pos_kasir_nama'); localStorage.removeItem('pos_kasir_meja');">
                    <i class="fa-solid fa-bell-concierge"></i>
                    <span>Ke Antrean Barista</span>
                </a>
                <button type="button" class="btn btn-dark fw-bold py-2 px-3 rounded-3" onclick="closeReceiptModal()" title="Tetap di Kasir">
                    <i class="fa-solid fa-check"></i>
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php kopi_iye_layout_scripts(); ?>
<script>
    const GRAND_KASIR_TOTAL = <?= (float)$grand_kasir; ?>;

    document.addEventListener('DOMContentLoaded', function() {
        const inputNamaKasir = document.getElementById('kasirNamaPelanggan');
        const hiddenMejaKasir = document.getElementById('kasirPilihMeja');
        const selectDineInKasir = document.getElementById('kasirSelectDineIn');
        const inputNominal = document.getElementById('inputNominalBayar');

        if (localStorage.getItem('pos_kasir_nama') && inputNamaKasir) {
            inputNamaKasir.value = localStorage.getItem('pos_kasir_nama');
        }
        if (localStorage.getItem('pos_kasir_meja') && hiddenMejaKasir) {
            const savedM = localStorage.getItem('pos_kasir_meja');
            if (savedM === 'Takeaway') {
                setKasirMode('takeaway');
            } else {
                selectDineInKasir.value = savedM;
                hiddenMejaKasir.value = savedM;
            }
        }

        if (inputNamaKasir) {
            inputNamaKasir.addEventListener('input', function() {
                localStorage.setItem('pos_kasir_nama', this.value);
            });
        }

        if (selectDineInKasir) {
            selectDineInKasir.addEventListener('change', function() {
                hiddenMejaKasir.value = this.value;
                localStorage.setItem('pos_kasir_meja', this.value);
            });
        }

        if (inputNominal) {
            inputNominal.addEventListener('input', updateLiveKembalian);
        }

        // POS Catalog Filter & Search
        const pills = document.querySelectorAll('#posCategoryPills .cat-pill');
        const searchInp = document.getElementById('posSearchInput');
        const stockSel = document.getElementById('posStockFilter');
        const cols = document.querySelectorAll('.pos-menu-card-col');
        let activeCat = 'all';

        function filterPosCatalog() {
            const q = (searchInp.value || '').toLowerCase().trim();
            const inStockOnly = (stockSel.value === 'instock');

            cols.forEach(col => {
                const cat = col.dataset.category;
                const subcat = col.dataset.subcat;
                const nama = col.dataset.nama || '';
                const hasStock = col.dataset.stock === '1';

                const matchCat = (activeCat === 'all') || (cat === activeCat) || (subcat === activeCat);
                const matchQ = !q || nama.includes(q);
                const matchSt = !inStockOnly || hasStock;

                col.classList.toggle('d-none', !(matchCat && matchQ && matchSt));
            });
        }

        pills.forEach(p => {
            p.addEventListener('click', function() {
                pills.forEach(x => x.classList.remove('active'));
                this.classList.add('active');
                activeCat = this.dataset.filter;
                filterPosCatalog();
            });
        });

        searchInp.addEventListener('input', filterPosCatalog);
        stockSel.addEventListener('change', filterPosCatalog);
    });

    function setKasirMode(mode) {
        const tabDine = document.getElementById('kasirTabDine');
        const tabTake = document.getElementById('kasirTabTake');
        const boxMeja = document.getElementById('kasirBoxMeja');
        const hiddenMeja = document.getElementById('kasirPilihMeja');
        const selectDine = document.getElementById('kasirSelectDineIn');

        if (mode === 'takeaway') {
            tabTake.classList.add('active');
            tabDine.classList.remove('active');
            boxMeja.classList.add('d-none');
            hiddenMeja.value = 'Takeaway';
        } else {
            tabDine.classList.add('active');
            tabTake.classList.remove('active');
            boxMeja.classList.remove('d-none');
            hiddenMeja.value = selectDine.value || 'Meja 01';
        }
        localStorage.setItem('pos_kasir_meja', hiddenMeja.value);
    }

    function setQuickCash(amount) {
        const inp = document.getElementById('inputNominalBayar');
        if (!inp) return;
        inp.value = amount < GRAND_KASIR_TOTAL ? GRAND_KASIR_TOTAL : amount;
        updateLiveKembalian();
    }

    function updateLiveKembalian() {
        const inp = document.getElementById('inputNominalBayar');
        const lbl = document.getElementById('liveKembalianText');
        if (!inp || !lbl) return;
        const val = parseFloat(inp.value || '0');
        const diff = val - GRAND_KASIR_TOTAL;
        if (diff >= 0 && val > 0) {
            lbl.textContent = 'Rp ' + diff.toLocaleString('id-ID');
            lbl.className = 'text-success fw-bold';
        } else {
            lbl.textContent = 'Rp 0';
            lbl.className = 'text-muted fw-bold';
        }
    }

    function appendKasirNote(txt) {
        const inp = document.getElementById('kasirCatatanInput');
        if (!inp.value.trim()) {
            inp.value = txt;
        } else if (!inp.value.toLowerCase().includes(txt.toLowerCase())) {
            inp.value = inp.value.trim() + ', ' + txt;
        }
    }

    function openNoteModal(idMenu, namaMenu, type) {
        document.getElementById('noteModalIdMenu').value = idMenu;
        document.getElementById('noteModalMenuTitle').innerText = namaMenu;
        const inpCatatan = document.getElementById('kasirCatatanInput');
        inpCatatan.value = '';

        const boxVar = document.getElementById('kasirBoxVarian');
        const rIce = document.getElementById('kasirVarIce');
        const rHot = document.getElementById('kasirVarHot');
        const notesMinuman = document.getElementById('kasirNotesMinuman');
        const notesMakanan = document.getElementById('kasirNotesMakanan');

        if (type === 'minuman') {
            boxVar.style.display = 'block';
            rIce.checked = true;
            inpCatatan.placeholder = 'Contoh: Less sugar, less ice, pisah es...';
            notesMinuman.classList.remove('d-none');
            notesMakanan.classList.add('d-none');
        } else {
            boxVar.style.display = 'none';
            rIce.checked = false;
            rHot.checked = false;
            inpCatatan.placeholder = 'Contoh: Tidak pedas, saus pisah, tanpa sayur...';
            notesMinuman.classList.add('d-none');
            notesMakanan.classList.remove('d-none');
        }
        
        var modalNote = new bootstrap.Modal(document.getElementById('modalNoteKasir'));
        modalNote.show();
    }

    let currentPelTotal = 0;
    function openBayarPelangganModal(mejaName, totalTagihan) {
        currentPelTotal = parseFloat(totalTagihan || 0);
        document.getElementById('bayarPelMejaInput').value = mejaName;
        document.getElementById('bayarPelMejaTitle').textContent = mejaName;
        document.getElementById('bayarPelTotalDisplay').textContent = 'Rp ' + currentPelTotal.toLocaleString('id-ID');
        const inp = document.getElementById('bayarPelNominalInput');
        inp.min = currentPelTotal;
        inp.value = currentPelTotal;

        var mBayar = new bootstrap.Modal(document.getElementById('modalBayarPelanggan'));
        mBayar.show();
    }

    function setPelCashPas() {
        document.getElementById('bayarPelNominalInput').value = currentPelTotal;
    }

    function setPelCash(amount) {
        document.getElementById('bayarPelNominalInput').value = amount < currentPelTotal ? currentPelTotal : amount;
    }

    function closeReceiptModal() {
        localStorage.removeItem('pos_kasir_nama');
        localStorage.removeItem('pos_kasir_meja');
        window.location = 'kasir.php';
    }
</script>
</body>
</html>
