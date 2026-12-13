<?php
date_default_timezone_set('Asia/Jakarta');
include 'koneksi.php';

$id_closing = isset($_GET['id_closing']) ? (int)$_GET['id_closing'] : 0;

// Fetch Master Menu
$q_menu = mysqli_query($koneksi, "SELECT * FROM menu");
$menu_list = [];
while ($m = mysqli_fetch_assoc($q_menu)) {
    $menu_list[$m['id_menu']] = $m;
}

// Fetch info closing_kasir jika ada
$info_closing = null;
if ($id_closing > 0) {
    $q_ic = @mysqli_query($koneksi, "SELECT * FROM closing_kasir WHERE id_closing = '$id_closing' LIMIT 1");
    if ($q_ic && mysqli_num_rows($q_ic) > 0) {
        $info_closing = mysqli_fetch_assoc($q_ic);
    }
}

// Cek apakah kolom id_closing ada di tabel pesanan
$check_col = mysqli_query($koneksi, "SHOW COLUMNS FROM pesanan LIKE 'id_closing'");
$has_id_closing = (mysqli_num_rows($check_col) > 0);

if ($has_id_closing && $id_closing > 0) {
    $q_items = mysqli_query($koneksi, "SELECT id_menu, SUM(qty) as total_qty, SUM(total_harga) as subtotal, MAX(nama_kasir) as nama_kasir, MAX(shift_kasir) as shift_kasir 
                                       FROM pesanan 
                                       WHERE id_closing = '$id_closing'
                                       GROUP BY id_menu");
} else {
    $q_items = mysqli_query($koneksi, "SELECT id_menu, SUM(qty) as total_qty, SUM(total_harga) as subtotal, MAX(nama_kasir) as nama_kasir, MAX(shift_kasir) as shift_kasir 
                                       FROM pesanan 
                                       WHERE status_closing IN ('archived', 'closed')
                                       GROUP BY id_menu");
}

if ($q_items && mysqli_num_rows($q_items) > 0):
    $nama_kasir_shift = !empty($info_closing['nama_kasir']) ? $info_closing['nama_kasir'] : 'Kasir Shift';
    $label_shift = !empty($info_closing['shift_kasir']) ? kopi_iye_normalize_shift_nama($info_closing['shift_kasir'], 'Shift Kasir') : 'Shift Kasir';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center p-3 mb-3 rounded-4" style="background: #FFF1F2; border: 1px solid #FECDD3;">
    <div>
        <span class="small text-muted d-block">Penanggung Jawab Shift &amp; Kasir Melayani:</span>
        <strong class="text-dark fs-6"><i class="fa-solid fa-id-badge me-1 text-danger"></i> <?= htmlspecialchars($nama_kasir_shift); ?></strong>
    </div>
    <span class="badge rounded-pill px-3 py-2" style="background: #EB1F2A; color: #FFFFFF; font-weight: 700;">
        <?= htmlspecialchars($label_shift); ?>
    </span>
</div>
<div class="table-responsive border rounded-4 overflow-hidden">
    <table class="table table-saas align-middle mb-0">
        <thead>
            <tr>
                <th class="text-center" style="width: 55px;">No</th>
                <th>Nama Menu &amp; Varian / Catatan</th>
                <th class="text-center">Total Terjual</th>
                <th class="text-end pe-4">Subtotal Omzet</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no = 1;
            $grand_qty = 0;
            $grand_omzet = 0;

            while ($item = mysqli_fetch_assoc($q_items)):
                $raw_id = $item['id_menu'];
                $clean_id = (int)preg_replace('/[^0-9]/', '', explode('[', $raw_id)[0]);
                
                $catatan_text = '';
                if (strpos($raw_id, '[') !== false && strpos($raw_id, ']') !== false) {
                    preg_match('/\[(.*?)\]/', $raw_id, $matches);
                    $temp_note = $matches[1] ?? '';
                    if ($temp_note !== 'KASIR_PAID') {
                        $catatan_text = str_replace('KASIR_PAID - ', '', $temp_note);
                        $catatan_text = str_replace('KASIR_PAID', '', $catatan_text);
                    }
                }

                $m_info = $menu_list[$clean_id] ?? null;
                $nama_m = $m_info ? $m_info['nama_menu'] : 'Menu ID #'.$clean_id;
                
                $qty = (int)$item['total_qty'];
                $sub = (float)$item['subtotal'];
                $grand_qty += $qty;
                $grand_omzet += $sub;
            ?>
            <tr>
                <td class="fw-bold text-center text-muted"><?= $no++; ?></td>
                <td>
                    <span class="fw-bold text-dark d-block"><?= htmlspecialchars($nama_m); ?></span>
                    <?php if (!empty($catatan_text)): ?>
                        <span class="note-chip">
                            <i class="fa-solid fa-pen" style="font-size: 0.6rem;"></i> <?= htmlspecialchars(trim($catatan_text)); ?>
                        </span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <span class="badge rounded-pill px-3 py-1" style="background: #F1F5F9; color: #334155; font-weight: 700;">
                        <?= $qty; ?> Porsi
                    </span>
                </td>
                <td class="text-end pe-4 fw-bold text-success">Rp <?= number_format($sub, 0, ',', '.'); ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
        <tfoot style="background: #FFF1F2; border-top: 2px solid #FECDD3;">
            <tr>
                <th colspan="2" class="ps-4 py-3 fw-extrabold" style="color: #18181B;">TOTAL KESELURUHAN SHIFT INI</th>
                <th class="text-center py-3 fw-extrabold" style="color: #EB1F2A;"><?= $grand_qty; ?> Porsi</th>
                <th class="text-end pe-4 py-3 fs-6 fw-extrabold" style="color: #EB1F2A;">Rp <?= number_format($grand_omzet, 0, ',', '.'); ?></th>
            </tr>
        </tfoot>
    </table>
</div>
<?php else: ?>
    <div class="text-center py-4 text-muted">
        <i class="fa-solid fa-folder-open fa-2x mb-2 opacity-50"></i>
        <p class="small mb-0">Pesanan pada shift ini belum terdata (transaksi sebelum fitur ini diaktifkan).</p>
    </div>
<?php endif; ?>
