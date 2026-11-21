<?php
session_start();
include 'koneksi.php';

if (isset($_SESSION['admin_logged_in'])) {
    header("Location: kasir.php");
    exit;
}

$error = "";

if (isset($_POST['login'])) {
    $username = mysqli_real_escape_string($koneksi, trim($_POST['username'] ?? ''));
    $password = mysqli_real_escape_string($koneksi, $_POST['password'] ?? '');
    $shift_login = trim($_POST['shift_kasir'] ?? 'Shift 1 (Pagi)');
    $nama_kasir_custom = trim($_POST['nama_kasir_shift'] ?? '');

    $query  = "SELECT * FROM users WHERE username = '$username' AND password = '$password'";
    $result = mysqli_query($koneksi, $query);

    if (mysqli_num_rows($result) === 1) {
        $row = mysqli_fetch_assoc($result);
        $nama_final = ($nama_kasir_custom !== '') ? $nama_kasir_custom : $row['nama_lengkap'];

        $_SESSION['admin_logged_in'] = true;
        $_SESSION['nama_admin']      = $nama_final;

        if (function_exists('kopi_iye_set_shift_aktif')) {
            kopi_iye_set_shift_aktif($koneksi, $shift_login, $nama_final);
        }
        
        header("Location: kasir.php");
        exit;
    } else {
        $error = "Username atau password salah!";
    }
}

$cur_shift_login = function_exists('kopi_iye_get_shift_aktif') ? kopi_iye_get_shift_aktif($koneksi) : ['shift_nama' => 'Shift 1 (Pagi)', 'nama_kasir' => ''];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin — Kopi Iye POS</title>
    <link rel="icon" type="image/jpeg" href="logo-kopi-iye.jpg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="style.css?v=<?= filemtime('style.css'); ?>" rel="stylesheet">
    <style>
        body.login-canvas {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background:
                radial-gradient(circle at 18% 20%, rgba(235, 31, 42, 0.09) 0%, transparent 45%),
                radial-gradient(circle at 85% 80%, rgba(235, 31, 42, 0.07) 0%, transparent 45%),
                #F6F7F9;
        }

        .login-wrapper {
            width: 100%;
            max-width: 420px;
        }

        .login-card-modern {
            background: #FFFFFF;
            border: 1px solid var(--border-light);
            border-radius: 24px;
            padding: 36px 32px 30px;
            box-shadow: 0 20px 45px rgba(15, 23, 42, 0.07);
            position: relative;
            overflow: hidden;
        }

        .login-card-modern::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #EB1F2A 0%, #FF5864 100%);
        }

        .login-logo-badge {
            width: 72px;
            height: 72px;
            border-radius: 20px;
            background: #EB1F2A;
            margin: 0 auto 16px;
            overflow: hidden;
            box-shadow: 0 12px 24px rgba(235, 31, 42, 0.28);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-logo-badge img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .input-icon-wrap {
            position: relative;
        }

        .input-icon-wrap .left-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 0.88rem;
            pointer-events: none;
        }

        .input-icon-wrap input {
            width: 100%;
            height: 46px;
            padding: 0 42px 0 40px;
            border-radius: 12px;
            border: 1px solid var(--border-default);
            font-size: 0.88rem;
            font-weight: 500;
            color: var(--text-primary);
            transition: all 0.16s ease;
        }

        .input-icon-wrap input:focus {
            outline: none;
            border-color: var(--brand-red);
            box-shadow: 0 0 0 3.5px rgba(235, 31, 42, 0.12);
        }

        .btn-eye-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: var(--text-muted);
            width: 30px;
            height: 30px;
            border-radius: 8px;
            cursor: pointer;
        }

        .btn-eye-toggle:hover {
            color: var(--text-primary);
            background: var(--bg-muted);
        }

        @media (max-width: 575.98px) {
            body.login-canvas {
                padding: 16px 12px;
            }
            .login-card-modern {
                padding: 26px 20px 22px;
                border-radius: 20px;
            }
            .login-logo-badge {
                width: 60px;
                height: 60px;
                border-radius: 16px;
            }
        }
    </style>
</head>
<body class="login-canvas">

    <div class="login-wrapper">
        <div class="login-card-modern">
            <div class="text-center mb-4">
                <div class="login-logo-badge">
                    <img src="logo-kopi-iye.jpg" alt="Logo Kopi Iye">
                </div>
                <span class="topbar-subtitle-pill mb-2 d-inline-block">POS &amp; Cafe Management</span>
                <h4 class="fw-extrabold m-0" style="font-weight: 800; letter-spacing: -0.02em;">Selamat Datang Kembali</h4>
                <p class="text-muted small mb-0 mt-1">Masuk ke panel operasional Kasir, Dapur &amp; Owner</p>
            </div>

            <?php if ($error != ""): ?>
                <div class="d-flex align-items-center gap-2 p-3 mb-3 rounded-3" style="background: var(--brand-red-soft); border: 1px solid var(--brand-red-border); color: var(--brand-red); font-size: 0.82rem; font-weight: 600;">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?= htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label class="field-label-clean">Username</label>
                    <div class="input-icon-wrap">
                        <i class="fa-regular fa-user left-icon"></i>
                        <input type="text" name="username" placeholder="Masukkan username admin/kasir" required autofocus>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="field-label-clean">Password</label>
                    <div class="input-icon-wrap">
                        <i class="fa-solid fa-lock left-icon"></i>
                        <input type="password" name="password" id="loginPassword" placeholder="Masukkan password" required>
                        <button type="button" class="btn-eye-toggle" onclick="togglePass()" title="Tampilkan Password">
                            <i class="fa-regular fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="p-3 rounded-4 mb-4" style="background: #FFF1F2; border: 1px solid #FECDD3;">
                    <div class="small fw-extrabold text-danger mb-2" style="font-size: 0.75rem; letter-spacing: 0.02em;">
                        <i class="fa-solid fa-id-badge me-1"></i> PILIH SHIFT &amp; NAMA KASIR (UNTUK STRUK)
                    </div>
                    <div class="mb-2">
                        <label class="field-label-clean" style="font-size: 0.74rem;">Shift Operasional</label>
                        <select name="shift_kasir" class="select-clean fw-bold" style="height: 42px;">
                            <option value="Shift 1 (Pagi)" <?= ($cur_shift_login['shift_nama'] === 'Shift 1 (Pagi)') ? 'selected' : ''; ?>>☀️ Shift 1 (Pagi)</option>
                            <option value="Shift 2 (Sore)" <?= ($cur_shift_login['shift_nama'] === 'Shift 2 (Sore)') ? 'selected' : ''; ?>>🌤️ Shift 2 (Sore)</option>
                            <option value="Shift 3 (Malam)" <?= ($cur_shift_login['shift_nama'] === 'Shift 3 (Malam)') ? 'selected' : ''; ?>>🌙 Shift 3 (Malam)</option>
                        </select>
                    </div>
                    <div>
                        <label class="field-label-clean" style="font-size: 0.74rem;">Nama Kasir yang Melayani (Tampil di Struk)</label>
                        <input type="text" name="nama_kasir_shift" class="input-clean fw-bold" style="height: 42px;" placeholder="Contoh: Farel / Andi (Kosongkan = sesuai akun)">
                    </div>
                </div>

                <button type="submit" name="login" class="btn-primary-red py-3">
                    <span>Masuk ke Sistem</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </button>
            </form>

            <div class="text-center mt-4 pt-3 border-top">
                <a href="index.php" class="text-decoration-none small fw-bold" style="color: var(--text-secondary);">
                    <i class="fa-solid fa-mug-hot me-1 text-danger"></i> Buka Halaman Self-Order Pelanggan
                </a>
            </div>
        </div>

        <p class="text-center text-muted mt-3 mb-0" style="font-size: 0.75rem;">
            &copy; <?= date('Y'); ?> <strong>Kopi Iye</strong> • Cafe &amp; Roastery POS System
        </p>
    </div>

    <script>
        function togglePass() {
            const inp = document.getElementById('loginPassword');
            const ico = document.getElementById('eyeIcon');
            if (inp.type === 'password') {
                inp.type = 'text';
                ico.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                inp.type = 'password';
                ico.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }
    </script>
</body>
</html>
