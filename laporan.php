<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include 'koneksi.php';
include 'komponen_ui.php';

// Reset Pembukuan Demo
if (isset($_GET['reset_demo'])) {
    mysqli_query($koneksi, "TRUNCATE TABLE closing_kasir");
    mysqli_query($koneksi, "TRUNCATE TABLE pesanan");
    echo "<script>alert('Data Pembukuan & Pesanan Berhasil Di-reset!'); window.location='laporan.php';</script>";
    exit;
}

// Aksi Tambah Menu Cafe Baru
if (isset($_POST['tambah_menu'])) {
    $nama_menu = mysqli_real_escape_string($koneksi, trim($_POST['nama_menu']));
    $id_kategori = (int)$_POST['id_kategori'];
    $harga = (float)$_POST['harga'];
    $deskripsi = mysqli_real_escape_string($koneksi, trim($_POST['deskripsi'] ?? ''));

    mysqli_query($koneksi, "INSERT INTO menu (nama_menu, id_kategori, harga, deskripsi, stok) VALUES ('$nama_menu', '$id_kategori', '$harga', '$deskripsi', 100)");
    echo "<script>alert('Menu Baru Berhasil Ditambahkan!'); window.location='laporan.php';</script>";
    exit;
}

// Aksi Edit Master Menu
if (isset($_POST['edit_menu'])) {
    $id_edit = (int)$_POST['id_menu'];
    $nama_menu = mysqli_real_escape_string($koneksi, trim($_POST['nama_menu']));
    $id_kategori = (int)$_POST['id_kategori'];
    $harga = (float)$_POST['harga'];
    $deskripsi = mysqli_real_escape_string($koneksi, trim($_POST['deskripsi'] ?? ''));

    if ($id_edit > 0 && $nama_menu !== '') {
        mysqli_query($koneksi, "UPDATE menu SET nama_menu = '$nama_menu', id_kategori = '$id_kategori', harga = '$harga', deskripsi = '$deskripsi' WHERE id_menu = '$id_edit'");
        echo "<script>alert('Data Menu Berhasil Diperbarui!'); window.location='laporan.php';</script>";
        exit;
    }
}

// Aksi Hapus Menu
if (isset($_GET['hapus_menu'])) {
    $id_del = (int)$_GET['hapus_menu'];
    mysqli_query($koneksi, "DELETE FROM menu WHERE id_menu = '$id_del'");
    mysqli_query($koneksi, "DELETE FROM resep WHERE id_menu = '$id_del'");
    echo "<script>alert('Menu Berhasil Dihapus!'); window.location='laporan.php';</script>";
    exit;
}

// Stats Top Header Owner
$q_top_omzet = mysqli_query($koneksi, "SELECT SUM(total_omzet) as ak_omzet, SUM(total_porsi) as ak_porsi, COUNT(*) as ak_shift FROM closing_kasir");
$d_top = mysqli_fetch_assoc($q_top_omzet);
$ak_omzet = $d_top['ak_omzet'] ?? 0;
$ak_porsi = $d_top['ak_porsi'] ?? 0;
$ak_shift = $d_top['ak_shift'] ?? 0;

// Fetch Rekap Closing Kasir
$q_closing = mysqli_query($koneksi, "SELECT * FROM closing_kasir ORDER BY id_closing DESC");

// Fetch Master Kategori
$q_kat = mysqli_query($koneksi, "SELECT * FROM kategori_menu ORDER BY nama_kategori ASC");
$kategori_list = [];
while ($k = mysqli_fetch_assoc($q_kat)) {
    $kategori_list[$k['id_kategori']] = $k['nama_kategori'];
}

// Fetch Master Menu
$q_menu_all = mysqli_query($koneksi, "SELECT menu.*, kategori_menu.nama_kategori FROM menu LEFT JOIN kategori_menu ON menu.id_kategori = kategori_menu.id_kategori ORDER BY menu.id_menu ASC");
$menu_list_master = [];
while ($m = mysqli_fetch_assoc($q_menu_all)) {
    $menu_list_master[$m['id_menu']] = $m;
}

$open_orders_count = kopi_iye_get_open_count($koneksi);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOPI IYE — Overview Owner &amp; Laporan Pembukuan</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
</head>
<body>

<div class="app-shell">
    <!-- Left Sidebar -->
    <?php kopi_iye_sidebar('laporan', $open_orders_count); ?>

    <!-- Main Workspace -->
    <div class="app-main">
        <?php kopi_iye_topbar('Overview & Laporan', 'Dashboard Owner', $open_orders_count); ?>

        <main class="app-content">

            <!-- KPI Summary Cards Top -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Total Akumulasi Omzet</div>
                            <h3 class="kpi-value" style="color: var(--brand-red);">Rp <?= number_format($ak_omzet, 0, ',', '.'); ?></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-red">
                            <i class="fa-solid fa-sack-dollar"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Total Produk Terjual</div>
                            <h3 class="kpi-value"><?= (int)$ak_porsi; ?> <span class="fs-6 fw-semibold text-muted">Porsi</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-emerald">
                            <i class="fa-solid fa-mug-hot"></i>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="kpi-card-modern">
                        <div>
                            <div class="kpi-label">Total Closing Terekam</div>
                            <h3 class="kpi-value"><?= (int)$ak_shift; ?> <span class="fs-6 fw-semibold text-muted">Sesi Shift</span></h3>
                        </div>
                        <div class="kpi-icon-box kpi-icon-slate">
                            <i class="fa-solid fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tabel Rekap Pembukuan Closing Kasir -->
            <div class="saas-card mb-4">
                <div class="saas-card-header flex-wrap">
                    <h6 class="saas-card-title">
                        <i class="fa-solid fa-book-open"></i>
                        <span>Riwayat Pembukuan Closing Shift Kasir</span>
                    </h6>
                    <a href="laporan.php?reset_demo=1" class="btn btn-sm fw-bold rounded-3 px-3 py-2" style="background: var(--brand-red-soft); color: var(--brand-red); border: 1px solid var(--brand-red-border);" onclick="return confirm('Reset seluruh data pembukuan & transaksi demo?');">
                        <i class="fa-solid fa-rotate-left me-1"></i> Reset Pembukuan
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table table-saas align-middle">
                        <thead>
                            <tr>
                                <th class="ps-4">No</th>
                                <th>Tanggal &amp; Waktu Closing</th>
                                <th>Shift &amp; Nama Kasir</th>
                                <th class="text-center">Total Transaksi</th>
                                <th class="text-center">Total Porsi Terjual</th>
                                <th class="text-end">Total Omzet</th>
                                <th class="text-center pe-4">Rincian Shift</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if (mysqli_num_rows($q_closing) > 0):
                                $no_c = 1;
                                while ($c = mysqli_fetch_assoc($q_closing)):
                                    $id_c = $c['id_closing'] ?? 0;
                                    $tgl = $c['tanggal'] ?? ($c['tanggal_closing'] ?? '-');
                                    $shift_c = !empty($c['shift_kasir']) ? $c['shift_kasir'] : 'Shift Kasir';
                                    $kasir_c = !empty($c['nama_kasir']) ? $c['nama_kasir'] : 'Kasir Bertugas';
                                    $label_modal = date('d F Y - H:i', strtotime($tgl)) . ' WIB (' . $shift_c . ' - ' . $kasir_c . ')';
                            ?>
                            <tr>
                                <td class="ps-4 fw-bold text-muted"><?= $no_c++; ?></td>
                                <td>
                                    <span class="fw-bold text-dark d-block"><?= date('d F Y', strtotime($tgl)); ?></span>
                                    <small class="fw-semibold" style="color: var(--brand-red);"><?= date('H:i:s', strtotime($tgl)); ?> WIB</small>
                                </td>
                                <td>
                                    <span class="badge rounded-pill px-2 py-1 mb-1" style="background: var(--brand-red-soft); color: var(--brand-red); font-weight: 700; font-size: 0.7rem;">
                                        <?= htmlspecialchars($shift_c); ?>
                                    </span>
                                    <div class="fw-bold text-dark small">
                                        <i class="fa-regular fa-user me-1 text-muted"></i><?= htmlspecialchars($kasir_c); ?>
                                    </div>
                                </td>
                                <td class="text-center fw-bold"><?= (int)$c['total_transaksi']; ?> Order</td>
                                <td class="text-center">
                                    <span class="note-chip m-0"><?= (int)$c['total_porsi']; ?> Porsi</span>
                                </td>
                                <td class="text-end fw-extrabold text-success fs-6" style="font-weight: 800;">
                                    Rp <?= number_format($c['total_omzet'], 0, ',', '.'); ?>
                                </td>
                                <td class="text-center pe-4">
                                    <button type="button" class="btn btn-sm fw-bold rounded-3 px-3 py-1" style="background: #FFFFFF; border: 1px solid var(--border-default); color: var(--text-primary);" onclick="showDetailModal(<?= (int)$id_c; ?>, '<?= htmlspecialchars($label_modal, ENT_QUOTES); ?>')">
                                        <i class="fa-regular fa-eye me-1 text-danger"></i> Lihat Menu
                                    </button>
                                </td>
                            </tr>
                            <?php 
                                endwhile;
                            else:
                            ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5 small">
                                    <i class="fa-solid fa-folder-open fa-2x mb-2 opacity-25 d-block"></i>
                                    Belum ada riwayat closing kasir yang terekam.
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Kelola Master Menu Kafe -->
            <div class="row g-4">
                <!-- Form Tambah Menu Baru -->
                <div class="col-lg-4">
                    <div class="saas-card h-100">
                        <div class="saas-card-header">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-circle-plus"></i>
                                <span>Tambah Menu Kafe Baru</span>
                            </h6>
                        </div>
                        <div class="p-4">
                            <form method="POST" action="laporan.php">
                                <div class="mb-3">
                                    <label class="field-label-clean">Nama Menu</label>
                                    <input type="text" name="nama_menu" class="input-clean" placeholder="Contoh: Kopi Susu Gula Aren" required>
                                </div>
                                <div class="mb-3">
                                    <label class="field-label-clean">Kategori Menu</label>
                                    <select name="id_kategori" class="select-clean fw-bold" required>
                                        <?php foreach ($kategori_list as $id_k => $nama_k): ?>
                                            <option value="<?= $id_k; ?>"><?= htmlspecialchars($nama_k); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="field-label-clean">Harga Jual (Rp)</label>
                                    <input type="number" name="harga" class="input-clean fw-bold" placeholder="15000" required>
                                </div>
                                <div class="mb-4">
                                    <label class="field-label-clean">Deskripsi / Varian</label>
                                    <input type="text" name="deskripsi" class="input-clean" placeholder="Contoh: Signature Ice / Hot">
                                </div>
                                <button type="submit" name="tambah_menu" class="btn-primary-red">
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    <span>Simpan Menu Baru</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Daftar Master Menu Cafe -->
                <div class="col-lg-8">
                    <div class="saas-card h-100">
                        <div class="saas-card-header flex-wrap">
                            <h6 class="saas-card-title">
                                <i class="fa-solid fa-mug-saucer"></i>
                                <span>Daftar Master Menu Kafe</span>
                            </h6>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <div class="search-box-modern" style="min-width: 185px;">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                    <input type="text" id="masterMenuSearch" placeholder="Cari master menu...">
                                </div>
                                <a href="bahan_baku.php" class="btn btn-sm fw-bold rounded-3 px-3 py-2" style="background: var(--brand-red-soft); color: var(--brand-red); border: 1px solid var(--brand-red-border);">
                                    <i class="fa-solid fa-flask me-1"></i> Atur Resep (BOM)
                                </a>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-saas align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-4">No</th>
                                        <th>Menu</th>
                                        <th>Kategori</th>
                                        <th class="text-end">Harga</th>
                                        <th>Deskripsi</th>
                                        <th class="text-center pe-4">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $no_m = 1;
                                    foreach ($menu_list_master as $m): 
                                        $vis_master = kopi_iye_menu_visual($m['nama_menu'], $m['nama_kategori'] ?? 'minuman');
                                        $menu_edit_json = htmlspecialchars(json_encode([
                                            'id_menu' => (int)$m['id_menu'],
                                            'nama_menu' => $m['nama_menu'],
                                            'id_kategori' => (int)$m['id_kategori'],
                                            'harga' => (float)$m['harga'],
                                            'deskripsi' => $m['deskripsi'] ?? ''
                                        ]), ENT_QUOTES);
                                    ?>
                                    <tr class="master-menu-row" data-nama="<?= htmlspecialchars(strtolower($m['nama_menu'] . ' ' . ($m['nama_kategori'] ?? ''))); ?>">
                                        <td class="ps-4 fw-bold text-muted"><?= $no_m++; ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="order-item-thumb" style="width: 38px; height: 38px; border-radius: 10px;">
                                                    <?= $vis_master['svg']; ?>
                                                </div>
                                                <span class="fw-bold text-dark"><?= htmlspecialchars($m['nama_menu']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge rounded-pill px-2 py-1" style="background: #F1F5F9; color: #475569; font-weight: 700;">
                                                <?= htmlspecialchars($m['nama_kategori'] ?? 'Umum'); ?>
                                            </span>
                                        </td>
                                        <td class="text-end fw-extrabold" style="color: var(--brand-red); font-weight: 800;">
                                            Rp <?= number_format($m['harga'], 0, ',', '.'); ?>
                                        </td>
                                        <td class="small text-muted"><?= htmlspecialchars($m['deskripsi'] ?: '-'); ?></td>
                                        <td class="text-center pe-4">
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <button type="button" class="topbar-icon-btn text-primary" style="width: 32px; height: 32px;" onclick="openEditMenuModal(<?= $menu_edit_json; ?>)" title="Edit Menu">
                                                    <i class="fa-regular fa-pen-to-square"></i>
                                                </button>
                                                <a href="laporan.php?hapus_menu=<?= $m['id_menu']; ?>" class="topbar-icon-btn text-danger" style="width: 32px; height: 32px;" onclick="return confirm('Yakin hapus menu ini beserta resep terkait?');" title="Hapus Menu">
                                                    <i class="fa-regular fa-trash-can"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Modal Edit Master Menu -->
<div class="modal fade" id="modalEditMenu" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div class="d-flex align-items-center gap-2">
                    <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 30px; height: 30px; border-radius: 8px;">
                    <h6 class="modal-title fw-bold text-dark m-0">Edit Master Menu</h6>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="laporan.php">
                <div class="modal-body p-4">
                    <input type="hidden" name="id_menu" id="editMenuId">
                    <div class="mb-3">
                        <label class="field-label-clean">Nama Menu</label>
                        <input type="text" name="nama_menu" id="editMenuNama" class="input-clean" required>
                    </div>
                    <div class="mb-3">
                        <label class="field-label-clean">Kategori Menu</label>
                        <select name="id_kategori" id="editMenuKategori" class="select-clean fw-bold" required>
                            <?php foreach ($kategori_list as $id_k => $nama_k): ?>
                                <option value="<?= $id_k; ?>"><?= htmlspecialchars($nama_k); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="field-label-clean">Harga Jual (Rp)</label>
                        <input type="number" name="harga" id="editMenuHarga" class="input-clean fw-bold" min="0" required>
                    </div>
                    <div class="mb-1">
                        <label class="field-label-clean">Deskripsi / Varian</label>
                        <input type="text" name="deskripsi" id="editMenuDeskripsi" class="input-clean" placeholder="Contoh: Signature Ice / Hot">
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="submit" name="edit_menu" class="btn-primary-red">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Pop-Up Detail Rincian Menu Terjual Per Closing -->
<div class="modal fade" id="modalDetailClosing" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-white">
                <div class="d-flex align-items-center gap-2">
                    <img src="logo-kopi-iye.jpg" alt="Kopi Iye" style="width: 32px; height: 32px; border-radius: 8px;">
                    <div>
                        <h6 class="modal-title fw-bold text-dark m-0" id="detailModalTitle">Rincian Menu Terjual</h6>
                        <small class="text-muted" style="font-size: 0.72rem;">Laporan audit transaksi per-shift</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="detailModalBody">
                <div class="text-center py-4">
                    <div class="spinner-border text-danger" role="status"></div>
                    <p class="small text-muted mt-2">Memuat rincian item menu...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php kopi_iye_layout_scripts(); ?>
<script>
    document.getElementById('masterMenuSearch')?.addEventListener('input', function() {
        const q = this.value.toLowerCase().trim();
        document.querySelectorAll('.master-menu-row').forEach(tr => {
            const nm = tr.dataset.nama || '';
            tr.classList.toggle('d-none', q !== '' && !nm.includes(q));
        });
    });

    function openEditMenuModal(data) {
        document.getElementById('editMenuId').value = data.id_menu || '';
        document.getElementById('editMenuNama').value = data.nama_menu || '';
        document.getElementById('editMenuKategori').value = data.id_kategori || '';
        document.getElementById('editMenuHarga').value = data.harga || 0;
        document.getElementById('editMenuDeskripsi').value = data.deskripsi || '';
        var editModal = new bootstrap.Modal(document.getElementById('modalEditMenu'));
        editModal.show();
    }

    function showDetailModal(idClosing, infoTgl) {
        document.getElementById('detailModalTitle').innerText = 'Rincian Shift: ' + infoTgl;
        const modalBody = document.getElementById('detailModalBody');
        
        modalBody.innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-danger" role="status"></div>
                <p class="small text-muted mt-2">Memuat rincian item menu...</p>
            </div>
        `;

        var myModal = new bootstrap.Modal(document.getElementById('modalDetailClosing'));
        myModal.show();

        fetch('get_detail_closing.php?id_closing=' + idClosing)
            .then(response => response.text())
            .then(data => {
                modalBody.innerHTML = data;
            })
            .catch(() => {
                modalBody.innerHTML = '<div class="alert alert-danger">Gagal memuat rincian pesanan.</div>';
            });
    }
</script>
</body>
</html>
