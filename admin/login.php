<?php
session_start();

// Jika admin sudah login, langsung ke dashboard
if (isset($_SESSION["admin_id"])) {
    header("Location: dashboard.php");
    exit;
}

// Panggil koneksi database
require_once __DIR__ . "/../koneksi.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Username dan password wajib diisi.";
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, username, password
             FROM admins
             WHERE username = ?
             LIMIT 1"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $admin = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if ($admin && password_verify($password, $admin["password"])) {
                session_regenerate_id(true);

                $_SESSION["admin_id"] = $admin["id"];
                $_SESSION["admin_username"] = $admin["username"];
                $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));

                header("Location: dashboard.php");
                exit;
            }
        }

        $error = "Username atau password salah.";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login Admin | Sembako-Kita</title>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@600;700;800;900&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
:root { --teal:#0FA3A3; --ink:#14323A; --muted:#5E7378; --yellow:#FFD23F; --coral:#FF6B4A; }
body { min-height:100vh; padding:20px; display:grid; place-items:center; background:var(--yellow);
    color:var(--ink); font-family:'Nunito','Segoe UI',sans-serif; }
.wrapper { width:100%; max-width:1040px; min-height:600px; display:grid; grid-template-columns:1.1fr .9fr;
    background:#fff; border-radius:36px; padding:14px; box-shadow:0 20px 50px rgba(120,80,0,.22); }
.shop { background:var(--teal); border-radius:26px; padding:36px; color:#fff; display:flex; flex-direction:column; justify-content:center; }
.brand { font-size:20px; font-weight:900; margin-bottom:18px; }
.shop h1 { font-size:clamp(30px,3.6vw,44px); line-height:1.1; font-weight:900; }
.shop p { margin:12px 0 26px; font-size:16px; line-height:1.55; }
.tiles { list-style:none; display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
.tiles li { background:#fff; color:var(--ink); border-radius:22px; padding:16px 6px; text-align:center; font-size:14px; font-weight:800; }
.tiles span { display:grid; place-items:center; width:64px; height:64px; margin:0 auto 8px; border-radius:50%; font-size:34px; background:#FFF0BD; }
.tiles li:nth-child(even) span { background:#FFE0D9; }
.form-side { padding:40px; display:flex; flex-direction:column; justify-content:center; }
.form-side h2 { font-size:34px; font-weight:900; }
.intro { color:var(--muted); margin:6px 0 26px; line-height:1.5; }
.error { background:#FFE8E3; color:#A52D14; border-radius:16px; padding:13px 18px; margin-bottom:18px; font-weight:800; font-size:14px; }
label { display:block; font-weight:800; font-size:14px; margin:0 0 8px 6px; }
.field { position:relative; margin-bottom:18px; }
.field input { width:100%; height:56px; border:2px solid transparent; border-radius:30px; background:#F0F6F6;
    padding:0 22px; font:700 15px 'Nunito',sans-serif; color:var(--ink); }
.field input#password { padding-right:90px; }
.field input:focus { outline:none; border-color:var(--teal); background:#fff; }
.toggle { position:absolute; right:8px; top:8px; height:40px; padding:0 16px; border:0; border-radius:24px;
    background:#fff; color:#08706F; font:800 13px 'Nunito',sans-serif; cursor:pointer; }
.btn { width:100%; height:58px; margin-top:6px; border:0; border-radius:30px; background:var(--coral); color:#2B0A03;
    font:900 17px 'Nunito',sans-serif; cursor:pointer; }
.btn:hover { background:#FF8166; }
.btn:focus-visible, .toggle:focus-visible, .back:focus-visible { outline:3px solid var(--ink); outline-offset:3px; }
.bottom { margin-top:28px; text-align:center; }
.back { color:#08706F; font-weight:800; text-decoration:none; font-size:14px; }
@media (max-width:820px) {
    .wrapper { grid-template-columns:1fr; max-width:460px; }
    .form-side { order:-1; padding:28px 14px; }
    .shop { padding:24px 18px; }
}

/* Versi tulisan saja */
body { background:#EEF6F5; }
.wrapper { max-width:920px; min-height:540px; grid-template-columns:1fr 1fr; padding:0; overflow:hidden;
    border-radius:20px; box-shadow:0 18px 44px rgba(20,50,58,.12); }
.shop { border-radius:0; padding:48px; background:#0B6E6E; justify-content:space-between; }
.shop h1 { font-size:clamp(30px,3.6vw,42px); max-width:11ch; }
.shop p { margin:16px 0 0; max-width:30ch; }
.form-side { padding:48px; }
.field input, .btn { border-radius:12px; }
.toggle { border-radius:8px; }
.btn { background:#0B6E6E; color:#fff; }
.btn:hover { background:#095A5A; }
@media (max-width:820px) {
    .wrapper { grid-template-columns:1fr; max-width:440px; }
    .shop { padding:28px; gap:18px; }
    .form-side { padding:32px 24px; }
}
</style>
</head>
<body>
<main class="wrapper">
    <section class="shop">
        <div class="brand">Sembako-Kita</div>
        <div>
            <h1>Kelola toko dengan lebih mudah</h1>
            <p>Atur produk, pantau pesanan, dan lihat penjualan dari satu tempat.</p>
        </div>
        <small>Khusus pengelola toko</small>
    </section>

    <section class="form-side">
        <h2>Login Admin</h2>
        <p class="intro">Selamat datang kembali. Masukkan username dan password untuk membuka dashboard.</p>

        <?php if ($error !== ""): ?>
            <div class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?></div>
        <?php endif; ?>

        <form method="POST">
            <label for="username">Username admin</label>
            <div class="field">
                <input type="text" id="username" name="username" placeholder="Masukkan username"
                       value="<?= htmlspecialchars($_POST["username"] ?? "", ENT_QUOTES, "UTF-8") ?>"
                       autocomplete="username" required autofocus>
            </div>

            <label for="password">Password</label>
            <div class="field">
                <input type="password" id="password" name="password" placeholder="Masukkan password"
                       autocomplete="current-password" required>
                <button type="button" class="toggle" onclick="togglePassword(this)">Lihat</button>
            </div>

            <button type="submit" class="btn">Masuk ke Dashboard</button>
        </form>

        <div class="bottom">
            <a class="back" href="../index.php">Kembali ke toko</a>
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