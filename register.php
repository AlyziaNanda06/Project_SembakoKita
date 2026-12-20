
<?php
session_start();
require_once "koneksi.php";

// Jika sudah login, kembali ke beranda
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

// Token keamanan form
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$name = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = "Permintaan tidak valid. Muat ulang halaman.";
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if ($name === '' || strlen($name) > 100) {
            $error = "Nama wajib diisi (maksimal 100 karakter).";
        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150
        ) {
            $error = "Format email tidak valid.";
        } elseif (
            !is_string($password) ||
            strlen($password) < 8 ||
            strlen($password) > 72 ||
            !preg_match('/[A-Za-z]/', $password) ||
            !preg_match('/[0-9]/', $password)
        ) {
            $error = "Password minimal 8 karakter dan harus berisi huruf serta angka.";
        } elseif ($password !== $confirm_password) {
            $error = "Konfirmasi password tidak cocok.";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id FROM users WHERE email = ? LIMIT 1"
            );

            if (!$stmt) {
                $error = "Terjadi kesalahan sistem.";
            } else {
                mysqli_stmt_bind_param($stmt, "s", $email);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_store_result($stmt);

                if (mysqli_stmt_num_rows($stmt) > 0) {
                    $error = "Email sudah terdaftar.";
                    mysqli_stmt_close($stmt);
                } else {
                    mysqli_stmt_close($stmt);

                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $insert = mysqli_prepare(
                        $conn,
                        "INSERT INTO users (name, email, password)
                         VALUES (?, ?, ?)"
                    );

                    if (!$insert) {
                        $error = "Gagal memproses pendaftaran.";
                    } else {
                        mysqli_stmt_bind_param(
                            $insert,
                            "sss",
                            $name,
                            $email,
                            $hashed_password
                        );

                        if (mysqli_stmt_execute($insert)) {
                            mysqli_stmt_close($insert);
                            header("Location: login.php?registered=1");
                            exit;
                        } else {
                            $error = "Pendaftaran gagal. Coba lagi.";
                            mysqli_stmt_close($insert);
                        }
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun | Sembako-Kita</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Nunito Sans', Arial, sans-serif;
            background: #f2f8f6;
            color: #294443;
        }

        .register-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px 20px;
        }

        .register-wrapper {
            width: 100%;
            max-width: 1080px;
            min-height: 680px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #fff;
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 18px 55px rgba(39, 105, 99, .12);
        }

        /* PANEL BRANDING */
        .register-visual {
            position: relative;
            padding: 48px;
            background: linear-gradient(145deg, #359fa0, #267e80);
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }

        .register-visual::before {
            content: "";
            position: absolute;
            width: 310px;
            height: 310px;
            border-radius: 50%;
            background: rgba(255,255,255,.08);
            top: -100px;
            right: -100px;
        }

        .register-visual::after {
            content: "";
            position: absolute;
            width: 250px;
            height: 250px;
            border-radius: 50%;
            background: rgba(255,255,255,.07);
            bottom: -100px;
            left: -80px;
        }

        .brand,
        .visual-content,
        .visual-illustration,
        .visual-footer {
            position: relative;
            z-index: 1;
        }

        .brand-logo {
            font-size: 30px;
            font-weight: 900;
            letter-spacing: -.8px;
        }

        .brand-subtitle {
            margin-top: 5px;
            font-size: 13px;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #d9f4ed;
        }

        .visual-content {
            margin-top: 40px;
        }

        .visual-badge {
            display: inline-block;
            padding: 8px 15px;
            border-radius: 30px;
            background: rgba(255,255,255,.17);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .visual-content h1 {
            max-width: 400px;
            margin: 22px 0 15px;
            font-size: 38px;
            line-height: 1.2;
            font-weight: 900;
        }

        .visual-content p {
            max-width: 370px;
            margin: 0;
            color: #e1f4ef;
            font-size: 15px;
            line-height: 1.8;
        }

        .visual-illustration {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 190px;
            margin-top: 20px;
        }

        .basket {
            width: 230px;
            height: 145px;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border: 9px solid #f8d99a;
            border-top: 0;
            border-radius: 10px 10px 55px 55px;
            background: #fff0c5;
            box-shadow: 0 12px 25px rgba(0,0,0,.12);
        }

        .basket::before {
            content: "";
            position: absolute;
            width: 125px;
            height: 80px;
            border: 8px solid #f8d99a;
            border-bottom: 0;
            border-radius: 90px 90px 0 0;
            top: -65px;
        }

        .basket span {
            position: relative;
            z-index: 1;
            font-size: 43px;
            margin-top: -45px;
            filter: drop-shadow(0 3px 2px rgba(0,0,0,.1));
        }

        .visual-footer {
            color: #d7f0e9;
            font-size: 12px;
        }

        /* FORM PENDAFTARAN */
        .register-form-side {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 45px 65px;
        }

        .form-heading {
            margin-bottom: 25px;
        }

        .small-title {
            color: #359fa0;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: 2px;
            text-transform: uppercase;
        }

        .form-heading h2 {
            margin: 10px 0 8px;
            color: #254b49;
            font-size: 32px;
            font-weight: 900;
        }

        .form-heading p {
            margin: 0;
            color: #82918e;
            font-size: 14px;
            line-height: 1.6;
        }

        .message {
            padding: 13px 15px;
            margin-bottom: 18px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.5;
        }

        .error {
            background: #fff0f0;
            color: #b42318;
            border: 1px solid #f8d4d4;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #355653;
            font-size: 13px;
            font-weight: 800;
        }

        .input-wrap {
            position: relative;
        }

        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #80aaa5;
            font-size: 16px;
        }

        .form-group input {
            width: 100%;
            height: 47px;
            padding: 0 15px 0 43px;
            border: 1px solid #dce9e5;
            border-radius: 11px;
            outline: none;
            background: #fbfdfc;
            color: #294443;
            font-family: inherit;
            font-size: 13px;
            transition: .2s;
        }

        .form-group input:focus {
            border-color: #359fa0;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(53,159,160,.10);
        }

        .password-input {
            padding-right: 48px !important;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #71928d;
            cursor: pointer;
            font-size: 12px;
            font-weight: 800;
            padding: 5px;
        }

        .toggle-password:hover {
            color: #287f80;
        }

        .password-note {
            margin: 7px 0 0;
            color: #91a19d;
            font-size: 11px;
        }

        .btn-register {
            width: 100%;
            height: 50px;
            margin-top: 7px;
            border: none;
            border-radius: 11px;
            background: #359fa0;
            color: white;
            font-family: inherit;
            font-size: 15px;
            font-weight: 900;
            cursor: pointer;
            transition: .2s;
            box-shadow: 0 7px 15px rgba(53,159,160,.2);
        }

        .btn-register:hover {
            background: #287f80;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(53,159,160,.25);
        }

        .login-link {
            margin-top: 23px;
            text-align: center;
            color: #81918e;
            font-size: 13px;
        }

        .login-link a {
            color: #287f80;
            font-weight: 900;
            text-decoration: none;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        .back-link {
            display: block;
            margin-top: 20px;
            padding: 12px;
            border-radius: 10px;
            background: #edf8f5;
            color: #287f80;
            text-align: center;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            transition: .2s;
        }

        .back-link:hover {
            background: #dff1ec;
        }

        /* RESPONSIVE */
        @media (max-width: 800px) {
            .register-wrapper {
                max-width: 520px;
                grid-template-columns: 1fr;
            }

            .register-visual {
                padding: 35px;
                min-height: 340px;
            }

            .visual-content {
                margin-top: 30px;
            }

            .visual-content h1 {
                font-size: 30px;
            }

            .visual-illustration {
                display: none;
            }

            .register-form-side {
                padding: 40px 35px;
            }
        }

        @media (max-width: 480px) {
            .register-page {
                padding: 15px;
            }

            .register-wrapper {
                border-radius: 18px;
            }

            .register-visual {
                min-height: 270px;
                padding: 28px;
            }

            .brand-logo {
                font-size: 25px;
            }

            .visual-content h1 {
                font-size: 27px;
            }

            .register-form-side {
                padding: 32px 24px;
            }

            .form-heading h2 {
                font-size: 27px;
            }
        }

/* =========================================
   SEMBAKOKITA REGISTER - BLUE PREMIUM THEME
========================================= */

body {
    background: #f1f7fb;
    color: #173b59;
}

/* Kartu utama */
.register-wrapper {
    box-shadow: 0 18px 55px rgba(24, 91, 135, .12);
}

/* Panel branding kiri */
.register-visual {
    background: linear-gradient(145deg, #159bd0, #0875b5);
    color: #fff;
}

.register-visual::before {
    background: rgba(255, 255, 255, .10);
}

.register-visual::after {
    background: rgba(255, 255, 255, .08);
}

.brand-subtitle,
.visual-footer {
    color: #dcefff;
}

.visual-content p {
    color: #e5f5ff;
}

.visual-badge {
    background: rgba(255, 255, 255, .18);
}

/* Keranjang ilustrasi tetap kuning */
.basket {
    border-color: #f8d99a;
    background: #fff0c5;
}

.basket::before {
    border-color: #f8d99a;
}

/* Panel formulir */
.register-form-side {
    background: #fff;
}

.small-title {
    color: #0787bd;
}

.form-heading h2 {
    color: #173b59;
}

.form-heading p {
    color: #7d91a0;
}

/* Label formulir */
.form-group label {
    color: #31536b;
}

/* Ikon input */
.input-icon {
    color: #0787bd;
}

/* Kotak input */
.form-group input {
    border-color: #dce8ef;
    background: #fbfdff;
    color: #173b59;
}

.form-group input:focus {
    border-color: #0787bd;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(7, 135, 189, .10);
}

/* Tombol lihat password */
.toggle-password {
    color: #66869a;
}

.toggle-password:hover {
    color: #0787bd;
}

/* Petunjuk password */
.password-note {
    color: #91a1ad;
}

/* Tombol daftar */
.btn-register {
    background: linear-gradient(120deg, #0878bd, #08a9d8);
    box-shadow: 0 7px 15px rgba(7, 135, 189, .20);
}

.btn-register:hover {
    background: #076da8;
    box-shadow: 0 10px 20px rgba(7, 135, 189, .25);
}

/* Link login */
.login-link a {
    color: #0787bd;
}

/* Tombol kembali */
.back-link {
    background: #eaf5fb;
    color: #087dbb;
}

.back-link:hover {
    background: #dceefa;
}

/* Pesan error tetap merah */
.message.error {
    background: #fff0f0;
    color: #b42318;
    border-color: #f8d4d4;
}

    </style>
</head>

<body>

<div class="register-page">
    <div class="register-wrapper">

        <!-- PANEL BRANDING -->
        <section class="register-visual">

            <div class="brand">
                <div class="brand-logo">🌱 SembakoKita</div>
                <div class="brand-subtitle">
                    Belanja mudah, hidup lebih hemat
                </div>
            </div>

            <div class="visual-content">
                <span class="visual-badge">JOIN OUR COMMUNITY</span>

                <h1>Mulai Belanja Lebih Praktis Bersama Kami!</h1>

                <p>
                    Buat akun Sembako-Kita dan nikmati kemudahan
                    mendapatkan berbagai kebutuhan harian dalam satu tempat.
                </p>
            </div>

            <div class="visual-illustration">
                <div class="basket">
                    <span>🥬</span>
                    <span>🥛</span>
                    <span>🍞</span>
                    <span>🥕</span>
                </div>
            </div>

            <div class="visual-footer">
                © <?= date("Y") ?> Sembako-Kita. Semua hak dilindungi.
            </div>

        </section>

        <!-- FORM REGISTER -->
        <section class="register-form-side">

            <div class="form-heading">
                <span class="small-title">AKUN PELANGGAN</span>
                <h2>Buat Akun</h2>
                <p>Gabung bersama Sembako-Kita dan mulai belanja kebutuhan harian!</p>
            </div>

            <?php if ($error !== ""): ?>
                <div class="message error">
                    ⚠ <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form action="register.php" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="form-group">
                    <label for="name">Nama Lengkap</label>

                    <div class="input-wrap">
                        <span class="input-icon">👤</span>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            maxlength="100"
                            value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="Masukkan nama lengkap"
                            autocomplete="name"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Alamat Email</label>

                    <div class="input-wrap">
                        <span class="input-icon">✉</span>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="150"
                            value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="nama@email.com"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>

                    <div class="input-wrap">
                        <span class="input-icon">🔒</span>
                        <input
                            class="password-input"
                            type="password"
                            id="password"
                            name="password"
                            minlength="8"
                            maxlength="72"
                            placeholder="Masukkan password"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('password', this)"
                        >Lihat</button>
                    </div>

                    <p class="password-note">
                        Minimal 8 karakter dan harus berisi huruf serta angka.
                    </p>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Konfirmasi Password</label>

                    <div class="input-wrap">
                        <span class="input-icon">🔒</span>
                        <input
                            class="password-input"
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            minlength="8"
                            maxlength="72"
                            placeholder="Ulangi password"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('confirm_password', this)"
                        >Lihat</button>
                    </div>
                </div>

                <button type="submit" class="btn-register">
                    Daftar Sekarang →
                </button>

            </form>

            <div class="login-link">
                Sudah punya akun?
                <a href="login.php">Login</a>
            </div>

            <a href="index.php" class="back-link">
                ← Kembali ke Beranda
            </a>

        </section>

    </div>
</div>

<script>
    function togglePassword(inputId, button) {
        const input = document.getElementById(inputId);

        if (input.type === "password") {
            input.type = "text";
            button.textContent = "Sembunyi";
        } else {
            input.type = "password";
            button.textContent = "Lihat";
        }
    }
</script>

</body>
</html>
