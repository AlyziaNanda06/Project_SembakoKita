
<?php
session_name("SEMBAKOKITA_USER");
session_start();
require_once "koneksi.php";

// Jika pengguna sudah login, arahkan ke halaman utama
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

// Membuat token keamanan form
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";
$email = "";

// Memproses form login
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Format email tidak valid.";
        } elseif (!is_string($password) || $password === '') {
            $error = "Password wajib diisi.";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, name, email, password
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            if (!$stmt) {
                $error = "Terjadi kesalahan sistem. Coba lagi nanti.";
            } else {
                mysqli_stmt_bind_param($stmt, "s", $email);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_bind_result(
                    $stmt,
                    $id,
                    $name,
                    $db_email,
                    $hashed_password
                );

                // Verifikasi password
                if (
                    mysqli_stmt_fetch($stmt) &&
                    password_verify($password, $hashed_password)
                ) {
                    mysqli_stmt_close($stmt);

                    // Hapus sesi admin
unset(
    $_SESSION['admin_id'],
    $_SESSION['admin_username'],
    $_SESSION['admin_csrf_token']
);

// Mencegah session fixation
session_regenerate_id(true);

$_SESSION['user_id'] = $id;
                    $_SESSION['user_name'] = $name;
                    $_SESSION['user_email'] = $db_email;

                    // Perbarui token setelah login
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header("Location: index.php");
                    exit;
                } else {
                    $error = "Email atau password salah.";
                    mysqli_stmt_close($stmt);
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
    <title>Login | Sembako-Kita</title>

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

        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px 20px;
        }

        .login-wrapper {
            width: 100%;
            max-width: 1080px;
            min-height: 620px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #fff;
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 18px 55px rgba(39, 105, 99, .12);
        }

        /* PANEL KIRI */
        .login-visual {
            position: relative;
            padding: 48px;
            background: linear-gradient(145deg, #359fa0, #267e80);
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
        }

        .login-visual::before {
            content: "";
            position: absolute;
            width: 310px;
            height: 310px;
            border-radius: 50%;
            background: rgba(255,255,255,.08);
            top: -100px;
            right: -100px;
        }

        .login-visual::after {
            content: "";
            position: absolute;
            width: 250px;
            height: 250px;
            border-radius: 50%;
            background: rgba(255,255,255,.07);
            bottom: -100px;
            left: -80px;
        }

        .brand {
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
            position: relative;
            z-index: 1;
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
            position: relative;
            z-index: 1;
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
            position: relative;
            z-index: 1;
            color: #d7f0e9;
            font-size: 12px;
        }

        /* PANEL KANAN */
        .login-form-side {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 55px 65px;
            background: #fff;
        }

        .form-heading {
            margin-bottom: 30px;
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
            margin-bottom: 20px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.5;
        }

        .error {
            background: #fff0f0;
            color: #b42318;
            border: 1px solid #f8d4d4;
        }

        .success {
            background: #eaf8ef;
            color: #187443;
            border: 1px solid #c9ecd5;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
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
            font-size: 17px;
        }

        .form-group input {
            width: 100%;
            height: 49px;
            padding: 0 15px 0 45px;
            border: 1px solid #dce9e5;
            border-radius: 11px;
            outline: none;
            background: #fbfdfc;
            color: #294443;
            font-family: inherit;
            font-size: 14px;
            transition: .2s;
        }

        .form-group input:focus {
            border-color: #359fa0;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(53,159,160,.10);
        }

        /* TOMBOL LIHAT PASSWORD */
        .form-group input.password-input {
            padding-right: 75px;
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
            font-family: inherit;
            font-size: 12px;
            font-weight: 800;
            padding: 5px;
        }

        .toggle-password:hover {
            color: #287f80;
        }

        .btn-login {
            width: 100%;
            height: 50px;
            margin-top: 8px;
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

        .btn-login:hover {
            background: #287f80;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(53,159,160,.25);
        }

        .register-link {
            margin-top: 25px;
            text-align: center;
            color: #81918e;
            font-size: 13px;
        }

        .register-link a {
            color: #287f80;
            font-weight: 900;
            text-decoration: none;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        .back-link {
            display: block;
            margin-top: 28px;
            padding: 13px;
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
            .login-wrapper {
                max-width: 520px;
                grid-template-columns: 1fr;
            }

            .login-visual {
                padding: 35px;
                min-height: 350px;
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

            .login-form-side {
                padding: 40px 35px;
            }
        }

        @media (max-width: 480px) {
            .login-page {
                padding: 15px;
            }

            .login-wrapper {
                border-radius: 18px;
            }

            .login-visual {
                min-height: 280px;
                padding: 28px;
            }

            .brand-logo {
                font-size: 25px;
            }

            .visual-content h1 {
                font-size: 27px;
            }

            .login-form-side {
                padding: 32px 24px;
            }

            .form-heading h2 {
                font-size: 27px;
            }
        }

/* =====================================
   SEMBAKOKITA LOGIN - BLUE PREMIUM THEME
===================================== */

body {
    font-family: 'Nunito Sans', 'Segoe UI', Arial, sans-serif;
    background: #f1f7fb;
    color: #173b59;
}

.login-wrapper {
    box-shadow: 0 18px 55px rgba(24, 91, 135, .12);
}

/* Panel kiri */
.login-visual {
    background: linear-gradient(145deg, #159bd0, #0875b5);
    color: #fff;
}

.login-visual::before {
    background: rgba(255, 255, 255, .10);
}

.login-visual::after {
    background: rgba(255, 255, 255, .08);
}

.brand-subtitle {
    color: #dcefff;
}

.visual-badge {
    background: rgba(255, 255, 255, .18);
}

.visual-content p {
    color: #e5f5ff;
}

.visual-footer {
    color: #dcefff;
}

/* Panel kanan */
.form-heading h2 {
    color: #173b59;
}

.small-title {
    color: #0787bd;
}

.form-heading p {
    color: #7d91a0;
}

/* Label dan input */
.form-group label {
    color: #31536b;
}

.input-icon {
    color: #0787bd;
}

.form-group input {
    border-color: #dce8ef;
    background: #fbfdff;
    color: #173b59;
}

.form-group input:focus {
    border-color: #0787bd;
    box-shadow: 0 0 0 4px rgba(7, 135, 189, .10);
}

.toggle-password {
    color: #66869a;
}

.toggle-password:hover {
    color: #0787bd;
}

/* Tombol login */
.btn-login {
    background: linear-gradient(120deg, #0878bd, #08a9d8);
    box-shadow: 0 7px 15px rgba(7, 135, 189, .20);
}

.btn-login:hover {
    background: #076da8;
    box-shadow: 0 10px 20px rgba(7, 135, 189, .25);
}

/* Link daftar */
.register-link a {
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

/* Pesan sukses */
.success {
    background: #eaf8ef;
    color: #187443;
    border-color: #c9ecd5;
}

    </style>
</head>

<body>

<div class="login-page">
    <div class="login-wrapper">

        <!-- PANEL KIRI -->
        <section class="login-visual">

            <div class="brand">
                <div class="brand-logo">🌱 SembakoKita</div>
                <div class="brand-subtitle">
                    Belanja mudah, hidup lebih hemat
                </div>
            </div>

            <div class="visual-content">
                <span class="visual-badge">WELCOME BACK</span>

                <h1>Belanja Kebutuhan Harian Jadi Lebih Mudah!</h1>

                <p>
                    Temukan berbagai kebutuhan sehari-hari dengan praktis,
                    nyaman, dan harga yang bersahabat bersama Sembako-Kita.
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

        <!-- PANEL KANAN -->
        <section class="login-form-side">

            <div class="form-heading">
                <span class="small-title">AKUN PELANGGAN</span>
                <h2>Selamat Datang!</h2>
                <p>
                    Masuk ke akun kamu untuk mulai berbelanja kebutuhan harian.
                </p>
            </div>

            <?php if ($error !== ""): ?>
                <div class="message error">
                    ⚠ <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['registered'])): ?>
                <div class="message success">
                    ✓ Registrasi berhasil. Silakan login dengan akun kamu.
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST">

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
                    <label for="email">Alamat Email</label>

                    <div class="input-wrap">
                        <span class="input-icon">✉</span>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= htmlspecialchars(
                                $email,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            placeholder="nama@email.com"
                            maxlength="150"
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
                            placeholder="Masukkan password kamu"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('password', this)"
                        >Lihat</button>
                    </div>
                </div>

                <button type="submit" class="btn-login">
                    Masuk ke Akun →
                </button>

            </form>

            <div class="register-link">
                Belum punya akun?
                <a href="register.php">Daftar sekarang</a>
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
