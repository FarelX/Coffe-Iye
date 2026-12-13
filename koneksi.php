<?php
date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_OFF);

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

// Auto-migrasi skema tabel untuk fitur Shift Kasir, Struk, Antrean Barista/Dapur & Master Meja QR
if (!function_exists('kopi_iye_ensure_schema')) {
    function kopi_iye_ensure_schema($koneksi) {
        // 1. Tabel shift_aktif untuk menyimpan sesi shift & nama kasir yang sedang bertugas
        @mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS shift_aktif (
            id INT PRIMARY KEY,
            shift_nama VARCHAR(60) NOT NULL DEFAULT 'Shift 1 (08:00 - 16:00)',
            nama_kasir VARCHAR(100) NOT NULL DEFAULT 'Kasir Pagi',
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $cek_shift = @mysqli_query($koneksi, "SELECT id FROM shift_aktif WHERE id = 1");
        if ($cek_shift && mysqli_num_rows($cek_shift) == 0) {
            $default_kasir = !empty($_SESSION['nama_admin']) ? mysqli_real_escape_string($koneksi, $_SESSION['nama_admin']) : 'Kasir Shift 1';
            @mysqli_query($koneksi, "INSERT INTO shift_aktif (id, shift_nama, nama_kasir, updated_at) VALUES (1, 'Shift 1 (08:00 - 16:00)', '$default_kasir', NOW())");
        } else {
            @mysqli_query($koneksi, "UPDATE shift_aktif SET shift_nama = 'Shift 1 (08:00 - 16:00)' WHERE id = 1 AND (shift_nama LIKE '%Shift 1%' OR shift_nama LIKE '%Pagi%') AND shift_nama != 'Shift 1 (08:00 - 16:00)'");
            @mysqli_query($koneksi, "UPDATE shift_aktif SET shift_nama = 'Shift 2 (16:00 - 23:00)' WHERE id = 1 AND (shift_nama LIKE '%Shift 2%' OR shift_nama LIKE '%Shift 3%' OR shift_nama LIKE '%Sore%' OR shift_nama LIKE '%Malam%') AND shift_nama != 'Shift 2 (16:00 - 23:00)'");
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

        // 2b. Pastikan enum status_closing pada tabel pesanan mendukung nilai 'archived'
        $c_sc = @mysqli_query($koneksi, "SHOW COLUMNS FROM pesanan LIKE 'status_closing'");
        if ($c_sc && ($sc_row = mysqli_fetch_assoc($c_sc))) {
            $sc_type = strtolower($sc_row['Type'] ?? '');
            if (strpos($sc_type, 'enum') !== false && strpos($sc_type, 'archived') === false) {
                @mysqli_query($koneksi, "ALTER TABLE pesanan MODIFY COLUMN status_closing ENUM('open','closed','archived') DEFAULT 'open'");
                @mysqli_query($koneksi, "UPDATE pesanan SET status_closing = 'archived' WHERE status_closing = '' AND id_closing > 0");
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

        // 4. Tabel Master Meja untuk QR Menu Self-Order
        @mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS meja (
            id_meja INT AUTO_INCREMENT PRIMARY KEY,
            kode_meja VARCHAR(30) NOT NULL UNIQUE,
            nama_meja VARCHAR(60) NOT NULL,
            kapasitas INT NOT NULL DEFAULT 4,
            area VARCHAR(60) NOT NULL DEFAULT 'Indoor',
            status_meja ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $cek_meja = @mysqli_query($koneksi, "SELECT COUNT(*) AS cnt FROM meja");
        if ($cek_meja && ($rm = mysqli_fetch_assoc($cek_meja)) && (int)$rm['cnt'] === 0) {
            $seed_meja = [
                ['MEJA-01', 'Meja 01', 2, 'Indoor'],
                ['MEJA-02', 'Meja 02', 4, 'Indoor'],
                ['MEJA-03', 'Meja 03', 4, 'Indoor'],
                ['MEJA-04', 'Meja 04', 4, 'Outdoor'],
                ['MEJA-05', 'Meja 05', 6, 'Outdoor'],
            ];
            foreach ($seed_meja as $sm) {
                $km = mysqli_real_escape_string($koneksi, $sm[0]);
                $nm = mysqli_real_escape_string($koneksi, $sm[1]);
                $kp = (int)$sm[2];
                $ar = mysqli_real_escape_string($koneksi, $sm[3]);
                @mysqli_query($koneksi, "INSERT IGNORE INTO meja (kode_meja, nama_meja, kapasitas, area, status_meja) VALUES ('$km', '$nm', $kp, '$ar', 'aktif')");
            }
        }
    }
}

kopi_iye_ensure_schema($koneksi);

if (!function_exists('kopi_iye_get_meja_list')) {
    function kopi_iye_get_meja_list($koneksi, $only_active = true) {
        $where = $only_active ? "WHERE status_meja = 'aktif'" : "";
        $q = @mysqli_query($koneksi, "SELECT * FROM meja $where ORDER BY kode_meja ASC, id_meja ASC");
        $list = [];
        if ($q) {
            while ($r = mysqli_fetch_assoc($q)) {
                $list[] = $r;
            }
        }
        return $list;
    }
}

if (!function_exists('kopi_iye_find_meja')) {
    /**
     * Cari data meja berdasarkan parameter QR (?meja=MEJA-01, ?meja=Meja 01, ?meja=01, ?meja=1)
     */
    function kopi_iye_find_meja($koneksi, $param) {
        $raw = trim((string)$param);
        if ($raw === '') return null;

        $esc = mysqli_real_escape_string($koneksi, $raw);
        $q = @mysqli_query($koneksi, "SELECT * FROM meja WHERE UPPER(kode_meja) = UPPER('$esc') OR UPPER(nama_meja) = UPPER('$esc') LIMIT 1");
        if ($q && ($r = mysqli_fetch_assoc($q))) {
            return $r;
        }

        // Jika parameter berupa angka saja (misal ?meja=1 atau ?meja=03)
        if (ctype_digit($raw)) {
            $num_int = (int)$raw;
            $num_pad = str_pad((string)$num_int, 2, '0', STR_PAD_LEFT);
            $kode_try = mysqli_real_escape_string($koneksi, "MEJA-" . $num_pad);
            $nama_try = mysqli_real_escape_string($koneksi, "Meja " . $num_pad);
            $q2 = @mysqli_query($koneksi, "SELECT * FROM meja WHERE id_meja = $num_int OR UPPER(kode_meja) = UPPER('$kode_try') OR UPPER(nama_meja) = UPPER('$nama_try') LIMIT 1");
            if ($q2 && ($r2 = mysqli_fetch_assoc($q2))) {
                return $r2;
            }
        }
        return null;
    }
}

if (!function_exists('kopi_iye_base_url')) {
    function kopi_iye_base_url() {
        $fwd_proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') == 443)
            || ($fwd_proto === 'https');
        $scheme = $is_https ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $script_dir = rtrim($script_dir, '/');
        return $scheme . '://' . $host . ($script_dir !== '' ? $script_dir : '');
    }
}

if (!function_exists('kopi_iye_get_shift_options')) {
    function kopi_iye_get_shift_options() {
        return [
            'Shift 1 (08:00 - 16:00)',
            'Shift 2 (16:00 - 23:00)'
        ];
    }
}

if (!function_exists('kopi_iye_normalize_shift_nama')) {
    function kopi_iye_normalize_shift_nama($shift_nama, $fallback = 'Shift 1 (08:00 - 16:00)') {
        $raw = trim((string)$shift_nama);
        if ($raw === '') return $fallback;
        $low = strtolower($raw);
        if (strpos($low, 'shift 1') !== false || strpos($low, 'pagi') !== false || strpos($low, '08:00') !== false) {
            return 'Shift 1 (08:00 - 16:00)';
        }
        if (strpos($low, 'shift 2') !== false || strpos($low, 'shift 3') !== false || strpos($low, 'sore') !== false || strpos($low, 'malam') !== false || strpos($low, '16:00') !== false || strpos($low, '23:00') !== false) {
            return 'Shift 2 (16:00 - 23:00)';
        }
        return $fallback;
    }
}

if (!function_exists('kopi_iye_get_shift_aktif')) {
    function kopi_iye_get_shift_aktif($koneksi) {
        $nama_session = !empty($_SESSION['nama_admin']) ? trim((string)$_SESSION['nama_admin']) : '';
        $q = @mysqli_query($koneksi, "SELECT * FROM shift_aktif WHERE id = 1 LIMIT 1");
        if ($q && ($r = mysqli_fetch_assoc($q))) {
            $nama_db = !empty($r['nama_kasir']) ? $r['nama_kasir'] : 'Kasir Pagi';
            return [
                'shift_nama' => kopi_iye_normalize_shift_nama($r['shift_nama'] ?? '', 'Shift 1 (08:00 - 16:00)'),
                'nama_kasir' => ($nama_session !== '') ? $nama_session : $nama_db,
                'updated_at' => $r['updated_at'] ?? date('Y-m-d H:i:s')
            ];
        }
        return [
            'shift_nama' => kopi_iye_normalize_shift_nama($_SESSION['shift_nama_aktif'] ?? '', 'Shift 1 (08:00 - 16:00)'),
            'nama_kasir' => ($nama_session !== '') ? $nama_session : ($_SESSION['nama_kasir_aktif'] ?? 'Kasir Pagi'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
    }
}

if (!function_exists('kopi_iye_set_shift_aktif')) {
    function kopi_iye_set_shift_aktif($koneksi, $shift_nama, $nama_kasir) {
        $s_norm = kopi_iye_normalize_shift_nama($shift_nama, 'Shift 1 (08:00 - 16:00)');
        $s = mysqli_real_escape_string($koneksi, $s_norm);
        $n = mysqli_real_escape_string($koneksi, trim($nama_kasir));
        if ($n === '') $n = 'Kasir';
        $_SESSION['shift_nama_aktif'] = $s_norm;
        $_SESSION['nama_kasir_aktif'] = $n;
        @mysqli_query($koneksi, "UPDATE shift_aktif SET shift_nama = '$s', nama_kasir = '$n', updated_at = NOW() WHERE id = 1");
    }
}
?>