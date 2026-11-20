<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_coffe_iye";

$koneksi = mysqli_connect($host, $user, $pass, $db);

if (!$koneksi) {
    die("Koneksi ke database gagal: " . mysqli_connect_error());
}

// Menyamakan konfigurasi sql_mode dengan XAMPP (non-strict) agar kolom NOT NULL tanpa default value tidak memicu fatal error
mysqli_query($koneksi, "SET SESSION sql_mode = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");

// Auto-migrasi skema tabel untuk fitur Shift Kasir, Struk & Antrean Barista/Dapur
if (!function_exists('kopi_iye_ensure_schema')) {
    function kopi_iye_ensure_schema($koneksi) {
        // 1. Tabel shift_aktif untuk menyimpan sesi shift & nama kasir yang sedang bertugas
        @mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS shift_aktif (
            id INT PRIMARY KEY,
            shift_nama VARCHAR(60) NOT NULL DEFAULT 'Shift 1 (Pagi)',
            nama_kasir VARCHAR(100) NOT NULL DEFAULT 'Kasir Pagi',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $cek_shift = @mysqli_query($koneksi, "SELECT id FROM shift_aktif WHERE id = 1");
        if ($cek_shift && mysqli_num_rows($cek_shift) == 0) {
            $default_kasir = !empty($_SESSION['nama_admin']) ? mysqli_real_escape_string($koneksi, $_SESSION['nama_admin']) : 'Kasir Shift 1';
            @mysqli_query($koneksi, "INSERT INTO shift_aktif (id, shift_nama, nama_kasir, updated_at) VALUES (1, 'Shift 1 (Pagi)', '$default_kasir', NOW())");
        }

        // 2. Kolom tambahan pada tabel pesanan
        $pesanan_cols = [
            'id_closing'     => "ALTER TABLE pesanan ADD COLUMN id_closing INT DEFAULT 0",
            'status_barista' => "ALTER TABLE pesanan ADD COLUMN status_barista VARCHAR(30) DEFAULT 'menunggu'",
            'nama_kasir'     => "ALTER TABLE pesanan ADD COLUMN nama_kasir VARCHAR(100) DEFAULT ''",
            'shift_kasir'    => "ALTER TABLE pesanan ADD COLUMN shift_kasir VARCHAR(60) DEFAULT ''",
            'waktu_pesan'    => "ALTER TABLE pesanan ADD COLUMN waktu_pesan DATETIME DEFAULT CURRENT_TIMESTAMP"
        ];
        foreach ($pesanan_cols as $col => $sql) {
            $c = @mysqli_query($koneksi, "SHOW COLUMNS FROM pesanan LIKE '$col'");
            if ($c && mysqli_num_rows($c) == 0) {
                @mysqli_query($koneksi, $sql);
            }
        }

        // 3. Kolom tambahan pada tabel closing_kasir
        $closing_cols = [
            'nama_kasir'  => "ALTER TABLE closing_kasir ADD COLUMN nama_kasir VARCHAR(100) DEFAULT ''",
            'shift_kasir' => "ALTER TABLE closing_kasir ADD COLUMN shift_kasir VARCHAR(60) DEFAULT ''"
        ];
        foreach ($closing_cols as $col => $sql) {
            $c = @mysqli_query($koneksi, "SHOW COLUMNS FROM closing_kasir LIKE '$col'");
            if ($c && mysqli_num_rows($c) == 0) {
                @mysqli_query($koneksi, $sql);
            }
        }
    }
}

kopi_iye_ensure_schema($koneksi);

if (!function_exists('kopi_iye_get_shift_aktif')) {
    function kopi_iye_get_shift_aktif($koneksi) {
        $q = @mysqli_query($koneksi, "SELECT * FROM shift_aktif WHERE id = 1 LIMIT 1");
        if ($q && ($r = mysqli_fetch_assoc($q))) {
            return [
                'shift_nama' => !empty($r['shift_nama']) ? $r['shift_nama'] : 'Shift 1 (Pagi)',
                'nama_kasir' => !empty($r['nama_kasir']) ? $r['nama_kasir'] : (!empty($_SESSION['nama_admin']) ? $_SESSION['nama_admin'] : 'Kasir Pagi'),
                'updated_at' => $r['updated_at'] ?? date('Y-m-d H:i:s')
            ];
        }
        return [
            'shift_nama' => $_SESSION['shift_nama_aktif'] ?? 'Shift 1 (Pagi)',
            'nama_kasir' => $_SESSION['nama_kasir_aktif'] ?? ($_SESSION['nama_admin'] ?? 'Kasir Pagi'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
}

if (!function_exists('kopi_iye_set_shift_aktif')) {
    function kopi_iye_set_shift_aktif($koneksi, $shift_nama, $nama_kasir) {
        $s = mysqli_real_escape_string($koneksi, trim($shift_nama));
        $n = mysqli_real_escape_string($koneksi, trim($nama_kasir));
        if ($s === '') $s = 'Shift 1 (Pagi)';
        if ($n === '') $n = 'Kasir';
        $_SESSION['shift_nama_aktif'] = $s;
        $_SESSION['nama_kasir_aktif'] = $n;
        @mysqli_query($koneksi, "UPDATE shift_aktif SET shift_nama = '$s', nama_kasir = '$n', updated_at = NOW() WHERE id = 1");
    }
}
?>