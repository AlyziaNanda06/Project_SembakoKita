
<?php
session_start();
require_once __DIR__ . "/../koneksi.php";

// Jika admin sudah login, langsung ke dashboard
if (isset($_SESSION["admin_id"])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";

// PROSES LOGIN
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Email dan password wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, name, email, password
             FROM users
             WHERE email = ? AND role = 'admin'
             LIMIT 1"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $admin = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if ($admin && password_verify($password, $admin["password"])) {
                // Perbarui ID session untuk keamanan
                session_regenerate_id(true);

                // Simpan informasi admin
                $_SESSION["admin_id"] = $admin["id"];
                $_SESSION["admin_username"] = $admin["name"];

                // Buat token CSRF
                $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));

                header("Location: dashboard.php");
                exit;
            }
        }

        $error = "Email atau password salah.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login Admin | SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@600;700;800;900&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --teal: #0B6E6E;
            --ink: #14323A;
            --muted: #5E7378;
            --coral: #FF6B4A;
        }

        body {
            min-height: 100vh;
            padding: 20px;
            display: grid;
            place-items: center;
            background: #EEF6F5;
            color: var(--ink);
            font-family: "Nunito", "Segoe UI", sans-serif;
        }

        .wrapper {
            width: 100%;
            max-width: 920px;
            min-height: 540px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: #FFFFFF;
            border-radius: 20px;
            padding: 0;
            overflow: hidden;
            box-shadow: 0 18px 44px rgba(20,50,58,.12);
        }

        /* BAGIAN INFORMASI TOKO */

        .shop {
            background: var(--teal);
            border-radius: 0;
            padding: 48px;
            color: #FFFFFF;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .brand {
            font-size: 20px;
            font-weight: 900;
            margin-bottom: 18px;
        }

        .shop h1 {
            font-size: clamp(30px, 3.6vw, 42px);
            line-height: 1.1;
            font-weight: 900;
            max-width: 11ch;
        }

        .shop p {
            margin: 16px 0 0;
            max-width: 30ch;
            font-size: 16px;
            line-height: 1.55;
        }

        .shop small {
            font-size: 13px;
            color: #C5EAE4;
            font-weight: 700;
        }

        /* BAGIAN FORM LOGIN */

        .form-side {
            padding: 48px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-side h2 {
            font-size: 34px;
            font-weight: 900;
            color: var(--ink);
        }

        .intro {
            color: var(--muted);
            margin: 6px 0 26px;
            line-height: 1.5;
            font-size: 14px;
        }

        .error {
            background: #FFE8E3;
            color: #A52D14;
            border-radius: 12px;
            padding: 13px 16px;
            margin-bottom: 18px;
            font-weight: 800;
            font-size: 13px;
        }

        label {
            display: block;
            font-weight: 800;
            font-size: 14px;
            margin: 0 0 8px 3px;
        }

        .field {
            position: relative;
            margin-bottom: 18px;
        }

        .field input {
            width: 100%;
            height: 54px;
            border: 2px solid transparent;
            border-radius: 12px;
            background: #F0F6F6;
            padding: 0 18px;
            font: 700 14px "Nunito", sans-serif;
            color: var(--ink);
            transition: .2s;
        }

        .field input:focus {
            outline: none;
            border-color: var(--teal);
            background: #FFFFFF;
        }

        .field input#password {
            padding-right: 85px;
        }

        .toggle {
            position: absolute;
            right: 8px;
            top: 7px;
            height: 40px;
            padding: 0 14px;
            border: 0;
            border-radius: 8px;
            background: #FFFFFF;
            color: var(--teal);
            font: 800 12px "Nunito", sans-serif;
            cursor: pointer;
        }

        .btn {
            width: 100%;
            height: 56px;
            margin-top: 6px;
            border: 0;
            border-radius: 12px;
            background: var(--teal);
            color: #FFFFFF;
            font: 900 16px "Nunito", sans-serif;
            cursor: pointer;
            transition: .2s;
        }

        .btn:hover {
            background: #095A5A;
        }

        .btn:focus-visible,
        .toggle:focus-visible,
        .back:focus-visible {
            outline: 3px solid var(--ink);
            outline-offset: 3px;
        }

        .bottom {
            margin-top: 28px;
            text-align: center;
        }

        .back {
            color: var(--teal);
            font-weight: 800;
            text-decoration: none;
            font-size: 14px;
        }

        .back:hover {
            text-decoration: underline;
        }

        /* RESPONSIVE */

        @media (max-width: 820px) {
            .wrapper {
                grid-template-columns: 1fr;
                max-width: 440px;
            }

            .shop {
                padding: 28px;
                gap: 18px;
                min-height: 240px;
            }

            .shop h1 {
                max-width: 100%;
            }

            .form-side {
                padding: 32px 24px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }

            .shop {
                padding: 24px;
            }

            .form-side {
                padding: 28px 20px;
            }

            .form-side h2 {
                font-size: 28px;
            }
        }
    </style>
</head>

<body>

<main class="wrapper">

    <!-- INFORMASI TOKO -->
    <section class="shop">

        <div class="brand">
            🌱 SembakoKita
        </div>

        <div>
            <h1>Kelola toko dengan lebih mudah</h1>

            <p>
                Atur produk, pantau pesanan, dan lihat penjualan
                dari satu tempat.
            </p>
        </div>

        <small>Khusus pengelola toko</small>

    </section>

    <!-- FORM LOGIN -->
    <section class="form-side">

        <h2>Login Admin</h2>

        <p class="intro">
            Selamat datang kembali. Masukkan email dan password
            untuk membuka dashboard.
        </p>

        <?php if ($error !== ""): ?>
            <div class="error" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <label for="email">
                Email Admin
            </label>

            <div class="field">
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Masukkan email admin"
                    value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <label for="password">
                Password
            </label>

            <div class="field">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Masukkan password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle"
                    onclick="togglePassword(this)"
                >
                    Lihat
                </button>

            </div>

            <button type="submit" class="btn">
                Masuk ke Dashboard
            </button>

        </form>

        <div class="bottom">
            <a class="back" href="../index.php">
                Kembali ke toko
            </a>
        </div>

    </section>

</main>

<script>
function togglePassword(button) {
    const input = document.getElementById("password");

    const hidden = input.type === "password";

    input.type = hidden ? "text" : "password";

    button.textContent = hidden ? "Tutup" : "Lihat";
}
</script>

</body>
</html>
