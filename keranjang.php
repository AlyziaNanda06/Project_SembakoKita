<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . '/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}


// Proses tambah, ubah, dan hapus produk
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Pastikan keranjang tersedia
    if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = [];
    }

    // Validasi CSRF
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $token)
    ) {
        http_response_code(403);
        exit('Permintaan tidak valid. Silakan muat ulang halaman.');
    }

    $aksi = $_POST['aksi'] ?? '';
    $id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        $_SESSION['pesan_keranjang'] = 'Produk tidak valid.';
        header('Location: keranjang.php');
        exit;
    }

    // Hapus produk
    if ($aksi === 'hapus') {
        unset($_SESSION['keranjang'][$id]);

        $_SESSION['pesan_keranjang'] =
            'Produk berhasil dihapus dari keranjang.';

        header('Location: keranjang.php');
        exit;
    }

    // Pastikan aksi valid
    if (!in_array($aksi, ['tambah', 'ubah'], true)) {
        $_SESSION['pesan_keranjang'] = 'Aksi tidak valid.';
        header('Location: keranjang.php');
        exit;
    }

    $jumlah = filter_input(INPUT_POST, 'jumlah', FILTER_VALIDATE_INT);

    if ($jumlah === false || $jumlah === null || $jumlah < 1) {
        $_SESSION['pesan_keranjang'] =
            'Jumlah minimal pembelian adalah 1.';

        header('Location: keranjang.php');
        exit;
    }

    // Ambil data produk terbaru
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, name, stock, price, discount_price
         FROM products
         WHERE id = ? AND status = 'active'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $produk = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (!$produk) {
        unset($_SESSION['keranjang'][$id]);

        $_SESSION['pesan_keranjang'] =
            'Produk tidak ditemukan atau sudah tidak tersedia.';

        header('Location: keranjang.php');
        exit;
    }

    $stok = (int)$produk['stock'];

    if ($aksi === 'tambah') {
        $jumlahLama = (int)(
            $_SESSION['keranjang'][$id]['jumlah'] ?? 0
        );

        $jumlahBaru = $jumlahLama + $jumlah;
    } else {
        $jumlahBaru = $jumlah;
    }

    if ($stok < 1 || $jumlahBaru > $stok) {
        $_SESSION['pesan_keranjang'] =
            'Jumlah melebihi stok yang tersedia: ' . $stok . '.';

        header('Location: keranjang.php');
        exit;
    }

    // Simpan ke session
    $_SESSION['keranjang'][$id] = [
        'id' => $id,
        'jumlah' => $jumlahBaru
    ];

    if ($aksi === 'tambah') {
        $_SESSION['pesan_keranjang'] =
            $produk['name'] . ' berhasil ditambahkan ke keranjang.';
    } else {
        $_SESSION['pesan_keranjang'] =
            'Jumlah produk berhasil diperbarui.';
    }

    header('Location: keranjang.php');
    exit;
}

// Ambil notifikasi
$pesan = $_SESSION['pesan_keranjang'] ?? '';
unset($_SESSION['pesan_keranjang']);

// Ambil isi keranjang dari database
$produkKeranjang = [];
$total = 0;

foreach ($_SESSION['keranjang'] as $key => $item) {

    $id = is_array($item)
        ? (int)($item['id'] ?? $key)
        : (int)$key;

    $jumlah = is_array($item)
        ? (int)($item['jumlah'] ?? $item['qty'] ?? 1)
        : (int)$item;

    if ($id < 1 || $jumlah < 1) {
        unset($_SESSION['keranjang'][$key]);
        continue;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            id,
            name,
            price,
            discount_price,
            stock,
            CASE
                WHEN discount_price IS NOT NULL
                AND discount_price > 0
                AND discount_price < price
                THEN discount_price
                ELSE price
            END AS current_price
         FROM products
         WHERE id = ? AND status = 'active'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $dataProduk = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (!$dataProduk) {
        unset($_SESSION['keranjang'][$key]);
        continue;
    }

    $stok = (int)$dataProduk['stock'];

    if ($stok < 1) {
        unset($_SESSION['keranjang'][$key]);
        continue;
    }

    // Sesuaikan jumlah apabila stok berubah
    if ($jumlah > $stok) {
        $jumlah = $stok;

        $_SESSION['keranjang'][$id] = [
            'id' => $id,
            'jumlah' => $jumlah
        ];
    }

    $dataProduk['jumlah'] = $jumlah;
    $dataProduk['subtotal'] =
        (float)$dataProduk['current_price'] * $jumlah;

    $produkKeranjang[] = $dataProduk;
    $total += $dataProduk['subtotal'];
}

// Periksa apakah semua produk bisa di-checkout
$bisaCheckout = !empty($produkKeranjang);

foreach ($produkKeranjang as $produk) {
    if (
        (int)$produk['stock'] < 1 ||
        (int)$produk['jumlah'] > (int)$produk['stock']
    ) {
        $bisaCheckout = false;
        break;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Keranjang - Sembako-Kita</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        .sk-cart-page { min-height:100vh; background:#f5f9fc; color:#173b59; }
        .cart-container { width:min(1180px,92%); margin:38px auto 72px; padding:0; }
        .cart-page-heading { margin-bottom:22px; }
        .cart-eyebrow { color:#0784bd; font-size:10px; font-weight:900; letter-spacing:1.3px; }
        .cart-container h1 { margin:6px 0 0; color:#123c59; font-size:clamp(26px,3vw,34px); font-weight:900; }
        .cart-intro { margin-top:7px; color:#718899; font-size:13px; }
        .cart-message { padding:14px 17px; margin-bottom:18px; border:1px solid #bce5d0; border-radius:13px; background:#effaf4; color:#24734e; font-size:13px; font-weight:700; }
        .cart-card { padding:24px; border:1px solid #e3edf4; border-radius:20px; background:#fff; box-shadow:0 8px 26px rgba(19,65,96,.06); }
        .cart-table-wrapper { overflow-x:auto; }
        .cart-table-wrapper table { width:100%; border-collapse:separate; border-spacing:0; min-width:700px; }
        .cart-table-wrapper th { padding:15px 13px; background:#eaf5fc; color:#174b6b; font-size:12px; font-weight:900; text-align:left; }
        .cart-table-wrapper th:first-child { border-radius:11px 0 0 11px; }
        .cart-table-wrapper th:last-child { border-radius:0 11px 11px 0; }
        .cart-table-wrapper td { padding:17px 13px; border-bottom:1px solid #edf2f6; color:#34566d; font-size:13px; vertical-align:middle; }
        .cart-table-wrapper td strong { color:#173b59; }
        .cart-table-wrapper small { color:#8999a4; }
        .cart-quantity-input { width:76px; padding:10px; border:1px solid #d8e6ef; border-radius:9px; color:#173b59; font:inherit; font-size:13px; }
        .cart-action-form { display:inline-flex; align-items:center; gap:7px; margin:2px; }
        .cart-button { padding:10px 13px; border:0; border-radius:9px; cursor:pointer; font-size:11px; font-weight:900; transition:.18s ease; }
        .cart-button:hover { transform:translateY(-1px); filter:brightness(.96); }
        .cart-update { background:#e7f4fc; color:#087bb5; }
        .cart-delete { background:#fff0ed; color:#c44d42; }
        .cart-total { display:flex; justify-content:space-between; align-items:center; gap:15px; margin-top:22px; padding-top:20px; border-top:1px solid #e9f0f5; color:#173b59; font-size:17px; font-weight:900; }
        .cart-total span:last-child { color:#087dbb; font-size:23px; }
        .cart-actions-footer { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-top:24px; }
        .cart-link { display:inline-flex; justify-content:center; align-items:center; min-height:44px; padding:11px 18px; border-radius:11px; text-decoration:none; font-size:12px; font-weight:900; transition:.2s ease; }
        .cart-link:hover { transform:translateY(-2px); }
        .cart-back { background:#edf5fa; color:#315a73; }
        .cart-checkout { background:linear-gradient(120deg,#0878bd,#08a9d8); color:#fff; box-shadow:0 6px 16px rgba(8,137,189,.16); }
        .cart-empty { padding:55px 20px; text-align:center; }
        .cart-empty-icon { width:76px; height:76px; display:grid; place-items:center; margin:0 auto 15px; border-radius:22px; background:#eaf5fc; font-size:36px; }
        .cart-empty h2 { color:#123c59; font-size:21px; }
        .cart-empty p { margin-top:8px; color:#718899; font-size:13px; }
        .cart-empty a { margin-top:20px; }
        .sk-cart-footer { margin-top:65px; }
        @media(max-width:700px) {
            .cart-container { width:94%; margin:25px auto 48px; }
            .cart-card { padding:14px; border-radius:15px; }
            .cart-total { font-size:15px; }
            .cart-total span:last-child { font-size:19px; }
            .cart-actions-footer { flex-direction:column; align-items:stretch; }
            .cart-actions-footer a { width:100%; box-sizing:border-box; text-align:center; }
        }
    </style>
</head>

<body class="sk-home sk-cart-page">

<header class="sk-header">
    <div class="sk-header-main">
        <div class="sk-header-inner">
            <a href="index.php" class="sk-brand" aria-label="SembakoKita Beranda">
                <span class="sk-brand-icon">🛒</span>
                <span class="sk-brand-name">Sembako<span>Kita</span><small>Belanja mudah, kebutuhan lengkap</small></span>
            </a>
            <form action="produk.php" method="GET" class="sk-search">
                <input type="search" name="cari" placeholder="Cari beras, minyak, kebutuhan rumah..." aria-label="Cari produk">
                <button type="submit" aria-label="Cari">⌕</button>
            </form>
            <div class="sk-header-actions">
                <a href="keranjang.php" class="sk-icon-link">🛒 <span>Keranjang</span></a>
                <?php if (isset($_SESSION['admin_id'])): ?>
                    <span class="sk-user-greeting">Halo, Administrator</span>
                <?php elseif (isset($_SESSION['user_id'])): ?>
                    <span class="sk-user-greeting">Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?></span>
                    <a href="riwayat-pesanan.php" class="sk-account-link">Pesanan</a>
                    <form action="logout.php" method="POST" class="sk-logout-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <button type="submit">Keluar</button>
                    </form>
                <?php else: ?>
                    <a href="login.php" class="sk-account-link">Masuk</a>
                    <a href="register.php" class="sk-account-link">Daftar</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <nav class="sk-nav">
        <div class="sk-nav-inner">
            <a href="index.php">⌂ Beranda</a>
            <a href="produk.php">▣ Produk</a>
            <a href="produk.php#kategori">▦ Kategori</a>
            <a href="index.php#keunggulan">✦ Tentang Kami</a>
        </div>
    </nav>
</header>

<main class="cart-container">

    <div class="cart-page-heading">
        <span class="cart-eyebrow">BELANJA LEBIH PRAKTIS</span>
        <h1>Keranjang Belanja</h1>
        <p class="cart-intro">Periksa kembali produk pilihanmu sebelum melanjutkan ke checkout.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="cart-message">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($produkKeranjang)): ?>

        <section class="cart-card">

            <div class="cart-table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Harga</th>
                            <th>Jumlah</th>
                            <th>Subtotal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($produkKeranjang as $produk): ?>
                            <tr>
                                <td>
                                    <strong><?= e($produk['name']) ?></strong>
                                </td>

                                <td>
                                    <?= rupiah($produk['current_price']) ?>

                                    <?php if (
                                        (float)$produk['discount_price'] > 0 &&
                                        (float)$produk['discount_price'] < (float)$produk['price']
                                    ): ?>
                                        <br>
                                        <small>
                                            <del><?= rupiah($produk['price']) ?></del>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <form
                                        action="keranjang.php"
                                        method="POST"
                                        class="cart-action-form"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="ubah"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?= (int)$produk['id'] ?>"
                                        >

                                        <input
                                            type="number"
                                            name="jumlah"
                                            class="cart-quantity-input"
                                            value="<?= (int)$produk['jumlah'] ?>"
                                            min="1"
                                            max="<?= (int)$produk['stock'] ?>"
                                            required
                                        >

                                        <button
                                            type="submit"
                                            class="cart-button cart-update"
                                        >
                                            Ubah
                                        </button>
                                    </form>
                                </td>

                                <td>
                                    <strong>
                                        <?= rupiah($produk['subtotal']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <form
                                        action="keranjang.php"
                                        method="POST"
                                        class="cart-action-form"
                                        onsubmit="return confirm('Hapus produk ini dari keranjang?')"
                                    >
                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="hapus"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?= (int)$produk['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="cart-button cart-delete"
                                        >
                                            Hapus
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="cart-total">
                <span>Total Belanja</span>
                <span><?= rupiah($total) ?></span>
            </div>

            <div class="cart-actions-footer">

                <a href="produk.php" class="cart-link cart-back">
                    ← Lanjut Belanja
                </a>

                <?php if ($bisaCheckout): ?>
                    <a href="checkout.php" class="cart-link cart-checkout">
                        Lanjut ke Checkout →
                    </a>
                <?php else: ?>
                    <span>Periksa kembali stok produk.</span>
                <?php endif; ?>

            </div>

        </section>

    <?php else: ?>

        <section class="cart-card cart-empty">
            <div class="cart-empty-icon">🛒</div>
            <h2>Keranjang Kamu Masih Kosong</h2>

            <p>
                Yuk, cari kebutuhan sehari-hari di Sembako-Kita.
            </p>

            <a href="produk.php" class="cart-link cart-checkout">
                Mulai Belanja
            </a>
        </section>

    <?php endif; ?>

</main>

<footer class="sk-footer sk-cart-footer">
    <div class="sk-footer-content">
        <div class="sk-footer-about">
            <a href="index.php" class="sk-footer-brand">🛒 Sembako<span>Kita</span></a>
            <p>Teman belanja kebutuhan harian untuk rumah tangga Indonesia.</p>
        </div>
        <div>
            <h3>Navigasi</h3>
            <a href="index.php">Beranda</a>
            <a href="produk.php">Produk</a>
            <a href="keranjang.php">Keranjang</a>
            <a href="riwayat-pesanan.php">Riwayat Pesanan</a>
        </div>
        <div>
            <h3>Akun &amp; Bantuan</h3>
            <a href="login.php">Masuk Pelanggan</a>
            <a href="register.php">Daftar Akun</a>
            <a href="admin/login.php">Masuk Admin</a>
        </div>
    </div>
    <div class="sk-footer-bottom">&copy; <?= date('Y') ?> SembakoKita. Semua hak dilindungi.</div>
</footer>

</body>
</html>
