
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

// Pastikan session keranjang tersedia
if (!isset($_SESSION['keranjang']) || !is_array($_SESSION['keranjang'])) {
    $_SESSION['keranjang'] = [];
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

// Periksa apakah semua produk bisa checkout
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

$totalItem = 0;
foreach ($produkKeranjang as $produk) {
    $totalItem += (int)$produk['jumlah'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Keranjang Belanja - SembakoKita</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        .sk-cart-page {
            min-height: 100vh;
            background: #f3f8fc;
            color: #173b59;
        }

        /* HEADER KERANJANG */
        .cart-container {
            width: min(1120px, 92%);
            margin: 38px auto 75px;
        }

        .cart-page-heading {
    position: relative;
    overflow: hidden;
    padding: 30px 32px;
    margin-bottom: 25px;
    border: 1px solid #dcecf6;
    border-radius: 20px;
    background:
        radial-gradient(circle at 95% 10%, rgba(8,175,208,.13), transparent 30%),
        linear-gradient(115deg, #ffffff 0%, #f0f9fe 100%);
    box-shadow: 0 8px 25px rgba(19,65,96,.045);
}

.cart-page-heading::after {
    content: "🛒";
    position: absolute;
    right: 45px;
    top: 50%;
    transform: translateY(-50%) rotate(-12deg);
    font-size: 76px;
    opacity: .10;
    pointer-events: none;
}

.cart-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #0789bd;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
}

.cart-eyebrow::before {
    content: "";
    width: 23px;
    height: 3px;
    border-radius: 5px;
    background: #08afd0;
}

.cart-container h1 {
    position: relative;
    z-index: 1;
    margin: 10px 0 0;
    color: #123c59;
    font-size: clamp(29px, 3.5vw, 38px);
    font-weight: 900;
    letter-spacing: -.8px;
}

.cart-intro {
    position: relative;
    z-index: 1;
    max-width: 480px;
    margin-top: 9px;
    color: #718899;
    font-size: 13px;
    line-height: 1.8;
}


.cart-count {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    width: fit-content;
    min-width: 190px;
    padding: 13px 19px;
    margin: 18px 0 25px 5px;
    border: 1px solid #cce8f5;
    border-radius: 15px;
    background: #fff;
    color: #087db5;
    box-shadow: 0 7px 20px rgba(7, 137, 189, .10);
    position: relative;
    transition: .2s ease;
}

.cart-count:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 23px rgba(7, 137, 189, .15);
}

.cart-count-icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 12px;
    background: #eaf6fd;
    font-size: 20px;
}

.cart-count strong {
    display: block;
    color: #123c59;
    font-size: 14px;
    font-weight: 900;
}

.cart-count small {
    display: block;
    margin-top: 3px;
    color: #8499a8;
    font-size: 10px;
}

@media (max-width: 560px) {
    .cart-count {
        margin: 0 0 18px;
        min-width: 175px;
    }
}


    .cart-page-heading::after {
        right: 13px;
        font-size: 53px;
        opacity: .08;
    }

    .cart-container h1 {
        font-size: 29px;
    }

    .cart-intro {
        max-width: 85%;
        font-size: 12px;
    }
}

        /* NOTIFIKASI */
        .cart-message {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 15px 18px;
            margin-bottom: 20px;
            border: 1px solid #bce5d0;
            border-radius: 13px;
            background: #effaf4;
            color: #24734e;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(30, 120, 75, .04);
        }

        .cart-message-icon {
            display: grid;
            place-items: center;
            flex-shrink: 0;
            width: 29px;
            height: 29px;
            border-radius: 50%;
            background: #d7f3e2;
            font-size: 15px;
        }

        /* LAYOUT UTAMA */
        .cart-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 315px;
            align-items: start;
            gap: 22px;
        }

        .cart-card {
            min-width: 0;
            padding: 23px;
            border: 1px solid #e3edf4;
            border-radius: 19px;
            background: #fff;
            box-shadow: 0 8px 26px rgba(19, 65, 96, .055);
        }

        .cart-section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding-bottom: 17px;
            border-bottom: 1px solid #edf2f6;
        }

        .cart-section-heading h2 {
            margin: 0;
            color: #173b59;
            font-size: 16px;
            font-weight: 900;
        }

        .cart-section-heading span {
            color: #8a9eac;
            font-size: 11px;
            font-weight: 700;
        }

        /* KARTU PRODUK */
        .cart-product-list {
            display: flex;
            flex-direction: column;
        }

        .cart-product {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 15px;
            padding: 22px 0;
            border-bottom: 1px solid #edf2f6;
        }

        .cart-product:last-child {
            border-bottom: 0;
        }

        .cart-product-info {
            display: flex;
            align-items: center;
            gap: 15px;
            min-width: 0;
        }

        .cart-product-icon {
            display: grid;
            place-items: center;
            flex-shrink: 0;
            width: 66px;
            height: 66px;
            border-radius: 15px;
            border: 1px solid #e0eef7;
            background: linear-gradient(145deg, #eaf6fd, #f5faff);
            color: #0789bd;
            font-size: 28px;
        }

        .cart-product-details {
            min-width: 0;
        }

        .cart-product-name {
            margin: 0 0 7px;
            color: #173b59;
            font-size: 14px;
            font-weight: 900;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .cart-product-price {
            color: #0789bd;
            font-size: 13px;
            font-weight: 900;
        }

        .cart-product-old-price {
            display: block;
            margin-top: 3px;
            color: #9aabb7;
            font-size: 11px;
        }

        .cart-stock {
            display: inline-block;
            margin-top: 6px;
            color: #7b909f;
            font-size: 10px;
        }

        .cart-product-right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 12px;
        }

        .cart-subtotal-label {
            color: #8a9eac;
            font-size: 10px;
            font-weight: 700;
        }

        .cart-subtotal {
            margin-top: 4px;
            color: #173b59;
            font-size: 14px;
            font-weight: 900;
            white-space: nowrap;
        }

        /* FORM JUMLAH */
        .cart-quantity-form {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .cart-quantity-input {
            width: 62px;
            height: 36px;
            padding: 5px;
            border: 1px solid #d8e6ef;
            border-radius: 8px;
            outline: none;
            background: #fff;
            color: #173b59;
            text-align: center;
            font: inherit;
            font-size: 12px;
            font-weight: 800;
        }

        .cart-quantity-input:focus {
            border-color: #0789bd;
            box-shadow: 0 0 0 3px rgba(7, 137, 189, .09);
        }

        .cart-button {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-height: 35px;
            padding: 8px 12px;
            border: 0;
            border-radius: 8px;
            cursor: pointer;
            font-size: 10px;
            font-weight: 900;
            transition: .2s ease;
        }

        .cart-button:hover {
            transform: translateY(-1px);
            filter: brightness(.96);
        }

        .cart-update {
            background: #e7f4fc;
            color: #087bb5;
        }

        .cart-delete {
            background: #fff0ed;
            color: #c44d42;
        }

        .cart-delete:hover {
            background: #ffe4df;
        }

        /* RINGKASAN */
        .cart-summary {
            position: sticky;
            top: 20px;
        }

        .cart-summary-title {
            margin: 0 0 18px;
            color: #173b59;
            font-size: 16px;
            font-weight: 900;
        }

        .cart-summary-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
            color: #718899;
            font-size: 12px;
        }

        .cart-summary-row strong {
            color: #34566d;
            font-weight: 800;
        }

        .cart-summary-divider {
            height: 1px;
            margin: 18px 0;
            background: #eaf0f5;
        }

        .cart-summary-total {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 20px;
        }

        .cart-summary-total span {
            color: #718899;
            font-size: 12px;
            font-weight: 700;
        }

        .cart-summary-total strong {
            color: #0789bd;
            font-size: 23px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .cart-checkout {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            min-height: 49px;
            padding: 12px 16px;
            border: 0;
            border-radius: 11px;
            background: linear-gradient(120deg, #0789bd, #08afd0);
            color: #fff;
            text-decoration: none;
            text-align: center;
            font-size: 12px;
            font-weight: 900;
            box-shadow: 0 6px 16px rgba(8, 137, 189, .18);
            transition: .2s ease;
        }

        .cart-checkout:hover {
            transform: translateY(-2px);
            box-shadow: 0 9px 20px rgba(8, 137, 189, .24);
        }

        .cart-back {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            min-height: 45px;
            margin-top: 10px;
            padding: 10px 15px;
            border: 1px solid #dceaf3;
            border-radius: 11px;
            background: #f4f9fc;
            color: #315a73;
            text-decoration: none;
            text-align: center;
            font-size: 11px;
            font-weight: 900;
            transition: .2s ease;
        }

        .cart-back:hover {
            border-color: #b9dceb;
            background: #eaf5fc;
        }

        
.cart-summary-note {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    width: 100%;
    margin-top: 17px;
    padding: 12px;
    border: 1px solid #e1edf5;
    border-radius: 10px;
    background: #f1f8fc;
    color: #718899;
    font-size: 10px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.cart-summary-note span:first-child {
    flex: 0 0 16px;
    width: 16px;
    text-align: center;
    line-height: 1.6;
}

.cart-summary-note span:last-child {
    flex: 1;
    min-width: 0;
}


        .cart-stock-warning {
            margin-top: 12px;
            padding: 11px;
            border-radius: 9px;
            background: #fff8e9;
            color: #a16c18;
            font-size: 11px;
            line-height: 1.6;
        }

        /* KERANJANG KOSONG */
        .cart-empty {
            padding: 65px 20px;
            text-align: center;
        }

        .cart-empty-icon {
            display: grid;
            place-items: center;
            width: 82px;
            height: 82px;
            margin: 0 auto 18px;
            border: 1px solid #dceefa;
            border-radius: 25px;
            background: #eaf5fc;
            font-size: 37px;
        }

        .cart-empty h2 {
            margin: 0;
            color: #123c59;
            font-size: 21px;
            font-weight: 900;
        }

        .cart-empty p {
            margin: 9px 0 22px;
            color: #718899;
            font-size: 13px;
        }

        .cart-empty .cart-checkout {
            width: min(220px, 100%);
            margin: auto;
        }

        /* FOOTER */
        .sk-cart-footer {
            margin-top: 65px;
        }

        /* RESPONSIVE */
        @media (max-width: 850px) {
            .cart-layout {
                grid-template-columns: 1fr;
            }

            .cart-summary {
                position: static;
            }
        }

        @media (max-width: 560px) {
            .cart-container {
                width: 93%;
                margin: 25px auto 48px;
            }

            .cart-card {
                padding: 16px;
                border-radius: 15px;
            }

            .cart-section-heading h2 {
                font-size: 14px;
            }

            .cart-product {
                grid-template-columns: 1fr;
                gap: 13px;
                padding: 18px 0;
            }

            .cart-product-info {
                align-items: flex-start;
                gap: 11px;
            }

            .cart-product-icon {
                width: 55px;
                height: 55px;
                border-radius: 12px;
                font-size: 24px;
            }

            .cart-product-name {
                font-size: 13px;
            }

            .cart-product-right {
                display: grid;
                grid-template-columns: 1fr auto;
                align-items: center;
                gap: 10px;
                padding-left: 66px;
            }

            .cart-subtotal {
                font-size: 13px;
            }

            .cart-quantity-input {
                width: 55px;
            }

            .cart-summary-total strong {
                font-size: 21px;
            }

            .cart-empty {
                padding: 48px 15px;
            }

            .sk-cart-footer {
                margin-top: 45px;
            }
        }
    </style>
</head>

<body class="sk-home sk-cart-page">

<header class="sk-header">
    <div class="sk-header-main">
        <div class="sk-header-inner">

            <a href="index.php" class="sk-brand" aria-label="SembakoKita Beranda">
                <span class="sk-brand-icon">🛒</span>
                <span class="sk-brand-name">
                    Sembako<span>Kita</span>
                    <small>Belanja mudah, kebutuhan lengkap</small>
                </span>
            </a>

            <form action="produk.php" method="GET" class="sk-search">
                <input
                    type="search"
                    name="cari"
                    placeholder="Cari beras, minyak, kebutuhan rumah..."
                    aria-label="Cari produk"
                >
                <button type="submit" aria-label="Cari">⌕</button>
            </form>

            <div class="sk-header-actions">
                <a href="keranjang.php" class="sk-icon-link">
                    🛒 <span>Keranjang</span>
                </a>

                <?php if (isset($_SESSION['admin_id'])): ?>
                    <span class="sk-user-greeting">Halo, Administrator</span>

                <?php elseif (isset($_SESSION['user_id'])): ?>
                    <span class="sk-user-greeting">
                        Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?>
                    </span>

                    <a href="riwayat-pesanan.php" class="sk-account-link">
                        Pesanan
                    </a>

                    <form action="logout.php" method="POST" class="sk-logout-form">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >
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

        <p class="cart-intro">
            Periksa kembali produk pilihanmu sebelum melanjutkan ke checkout.
        </p>

        <?php if (!empty($produkKeranjang)): ?>
    <div class="cart-count">
        <span class="cart-count-icon">🛒</span>
        <span>
            <strong><?= $totalItem ?> item</strong>
            <small>Siap untuk checkout</small>
        </span>
    </div>
<?php endif; ?>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="cart-message">
            <span class="cart-message-icon">✓</span>
            <span><?= e($pesan) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($produkKeranjang)): ?>

        <div class="cart-layout">

            <!-- DAFTAR PRODUK -->
            <section class="cart-card">

                <div class="cart-section-heading">
                    <h2>Produk Pilihanmu</h2>
                    <span><?= count($produkKeranjang) ?> produk</span>
                </div>

                <div class="cart-product-list">

                    <?php foreach ($produkKeranjang as $produk): ?>

                        <article class="cart-product">

                            <div class="cart-product-info">

                                <div class="cart-product-icon">
                                    🛍️
                                </div>

                                <div class="cart-product-details">

                                    <h3 class="cart-product-name">
                                        <?= e($produk['name']) ?>
                                    </h3>

                                    <div class="cart-product-price">
                                        <?= rupiah($produk['current_price']) ?>
                                    </div>

                                    <?php if (
                                        (float)$produk['discount_price'] > 0 &&
                                        (float)$produk['discount_price'] < (float)$produk['price']
                                    ): ?>
                                        <span class="cart-product-old-price">
                                            <del><?= rupiah($produk['price']) ?></del>
                                        </span>
                                    <?php endif; ?>

                                    <span class="cart-stock">
                                        Stok tersedia: <?= (int)$produk['stock'] ?>
                                    </span>

                                </div>
                            </div>

                            <div class="cart-product-right">

                                <div>
                                    <div class="cart-subtotal-label">
                                        Subtotal
                                    </div>

                                    <div class="cart-subtotal">
                                        <?= rupiah($produk['subtotal']) ?>
                                    </div>
                                </div>

                                <div class="cart-product-controls">

                                    <form
                                        action="keranjang.php"
                                        method="POST"
                                        class="cart-quantity-form"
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
                                            aria-label="Jumlah produk"
                                        >

                                        <button
                                            type="submit"
                                            class="cart-button cart-update"
                                        >
                                            Ubah
                                        </button>
                                    </form>

                                    <form
                                        action="keranjang.php"
                                        method="POST"
                                        style="margin-top:6px;"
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
                                            Hapus produk
                                        </button>
                                    </form>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            </section>

            <!-- RINGKASAN BELANJA -->
            <aside class="cart-card cart-summary">

                <h2 class="cart-summary-title">
                    Ringkasan Belanja
                </h2>

                <div class="cart-summary-row">
                    <span>Total produk</span>
                    <strong><?= count($produkKeranjang) ?> produk</strong>
                </div>

                <div class="cart-summary-row">
                    <span>Total jumlah barang</span>
                    <strong><?= $totalItem ?> item</strong>
                </div>

                <div class="cart-summary-divider"></div>

                <div class="cart-summary-total">
                    <span>Total Belanja</span>
                    <strong><?= rupiah($total) ?></strong>
                </div>

                <?php if ($bisaCheckout): ?>

                    <a href="checkout.php" class="cart-checkout">
                        Lanjut ke Checkout →
                    </a>

                <?php else: ?>

                    <div class="cart-stock-warning">
                        Stok produk perlu diperiksa kembali sebelum checkout.
                    </div>

                <?php endif; ?>

                <a href="produk.php" class="cart-back">
                    ← Lanjut Belanja
                </a>

                <div class="cart-summary-note">
                    <span>🔒</span>
                    <span>
                        Periksa kembali jumlah dan produk sebelum menyelesaikan
                        pesananmu.
                    </span>
                </div>

            </aside>

        </div>

    <?php else: ?>

        <section class="cart-card cart-empty">

            <div class="cart-empty-icon">🛒</div>

            <h2>Keranjang Kamu Masih Kosong</h2>

            <p>
                Yuk, cari kebutuhan sehari-hari di Sembako-Kita.
            </p>

            <a href="produk.php" class="cart-checkout">
                Mulai Belanja
            </a>

        </section>

    <?php endif; ?>

</main>

<footer class="sk-footer sk-cart-footer">

    <div class="sk-footer-content">

        <div class="sk-footer-about">
            <a href="index.php" class="sk-footer-brand">
                🛒 Sembako<span>Kita</span>
            </a>

            <p>
                Teman belanja kebutuhan harian untuk rumah tangga Indonesia.
            </p>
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

    <div class="sk-footer-bottom">
        &copy; <?= date('Y') ?> SembakoKita. Semua hak dilindungi.
    </div>

</footer>

</body>
</html>
