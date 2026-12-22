
<?php
// Session pengguna
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . '/koneksi.php';

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($teks) {
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

// Ambil ID produk
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$produk = null;

if ($id && $id > 0) {
    $stmt = $conn->prepare(
        "SELECT p.id, p.name, p.sku, p.price, p.discount_price,
                p.stock, p.description, c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON p.category_id = c.id
         WHERE p.id = ? AND p.status = 'active'
         LIMIT 1"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();
    $produk = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Variabel produk
$hargaNormal = 0;
$hargaDiskon = 0;
$harga = 0;
$adaDiskon = false;
$gambarProduk = '';

if ($produk) {
    $hargaNormal = (float) $produk['price'];
    $hargaDiskon = (float) ($produk['discount_price'] ?? 0);

    $adaDiskon = $hargaDiskon > 0 && $hargaDiskon < $hargaNormal;
    $harga = $adaDiskon ? $hargaDiskon : $hargaNormal;

    $pemetaanGambar = [
        'rinso' => 'uploads/produk/rinso.jpg',
        'roma' => 'uploads/produk/roma-kelapa.jpg',
        'mamy' => 'uploads/produk/mamypoko.jpg',
        'pepsodent' => 'uploads/produk/pepsodent.jpg',
    ];

    $namaProdukLower = strtolower($produk['name']);

    foreach ($pemetaanGambar as $kataKunci => $lokasiGambar) {
        if (
            strpos($namaProdukLower, $kataKunci) !== false &&
            is_file(__DIR__ . '/' . $lokasiGambar)
        ) {
            $gambarProduk = $lokasiGambar;
            break;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $produk ? 'Detail ' . e($produk['name']) : 'Produk Tidak Ditemukan' ?> - SembakoKita</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f3f8fc;
            color: #173b53;
            font-family: Arial, sans-serif;
        }

        /* AREA DETAIL PRODUK */

        .detail-page {
            width: min(1160px, calc(100% - 48px));
            margin: 38px auto 65px;
        }

        .detail-breadcrumb {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 20px;
            color: #8297a6;
            font-size: 13px;
        }

        .detail-breadcrumb a {
            color: #0789bd;
            text-decoration: none;
            font-weight: 600;
        }

        .detail-breadcrumb a:hover {
            text-decoration: underline;
        }

        /* KARTU UTAMA */

        .detail-card {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr);
            gap: 42px;
            padding: 34px;
            background: #ffffff;
            border: 1px solid #e3edf4;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(25, 73, 103, 0.06);
        }

        /* FOTO PRODUK */

        .detail-photo-wrapper {
            min-width: 0;
        }

        .detail-photo {
            position: relative;
            min-height: 460px;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px;
            overflow: hidden;
            background: #eef7fc;
            border: 1px solid #e4f0f7;
            border-radius: 16px;
        }

        .detail-photo img {
            display: block;
            width: 100%;
            height: 390px;
            object-fit: contain;
        }

        .detail-placeholder {
            width: 155px;
            height: 155px;
            display: grid;
            place-items: center;
            border-radius: 25px;
            background: #ffffff;
            color: #0789bd;
            font-size: 72px;
            box-shadow: 0 8px 25px rgba(25, 73, 103, 0.07);
        }

        .detail-photo-label {
            position: absolute;
            bottom: 18px;
            left: 0;
            right: 0;
            text-align: center;
            color: #8297a6;
            font-size: 12px;
        }

        /* INFORMASI PRODUK */

        .detail-info {
            display: flex;
            flex-direction: column;
            min-width: 0;
            padding: 5px 0;
        }

        .detail-category {
            display: inline-flex;
            align-items: center;
            align-self: flex-start;
            padding: 8px 13px;
            border-radius: 7px;
            background: #e8f5fc;
            color: #0789bd;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }

        .detail-info h1 {
            margin: 18px 0 10px;
            color: #173b53;
            font-size: clamp(26px, 3vw, 35px);
            line-height: 1.3;
            font-weight: 750;
        }

        .detail-sku {
            margin: 0;
            color: #8a9ba7;
            font-size: 13px;
        }

        /* HARGA */

        .detail-price-box {
            margin-top: 26px;
            padding: 19px 20px;
            background: #f2f9fd;
            border: 1px solid #e4f1f8;
            border-radius: 12px;
        }

        .detail-price-label {
            display: block;
            margin-bottom: 7px;
            color: #738b9b;
            font-size: 12px;
            font-weight: 600;
        }

        .detail-price {
            color: #0789bd;
            font-size: 30px;
            font-weight: 800;
            line-height: 1.2;
        }

        .detail-price del {
            display: block;
            margin-bottom: 7px;
            color: #9aaab5;
            font-size: 15px;
            font-weight: 400;
        }

        .detail-discount {
            display: inline-block;
            margin-top: 9px;
            padding: 5px 9px;
            border-radius: 5px;
            background: #e0f3fa;
            color: #0789bd;
            font-size: 11px;
            font-weight: 700;
        }

        /* INFORMASI STOK */

        .detail-meta {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin: 19px 0 22px;
        }

        .detail-meta-item {
            padding: 13px 15px;
            background: #ffffff;
            border: 1px solid #e7eef3;
            border-radius: 10px;
        }

        .detail-meta-item span {
            display: block;
            margin-bottom: 6px;
            color: #8496a2;
            font-size: 12px;
        }

        .detail-meta-item strong {
            color: #173b53;
            font-size: 14px;
        }

        .stock-available {
            color: #078fbd !important;
        }

        .stock-empty {
            color: #d66b59 !important;
        }

        /* DESKRIPSI */

        .detail-section-title {
            margin: 0 0 10px;
            color: #173b53;
            font-size: 16px;
            font-weight: 700;
        }

        .detail-description {
            margin: 0;
            color: #6f8492;
            font-size: 14px;
            line-height: 1.8;
            white-space: pre-line;
        }

        .detail-divider {
            height: 1px;
            margin: 22px 0;
            background: #eaf0f4;
            border: 0;
        }

        /* FORM KERANJANG */

        .add-cart-form {
            margin-top: 0;
        }

        .detail-quantity {
            display: block;
            margin-bottom: 11px;
            color: #173b53;
            font-size: 14px;
            font-weight: 700;
        }

        .quantity-control {
            display: flex;
            align-items: center;
            width: 150px;
            height: 46px;
            overflow: hidden;
            border: 1px solid #dce7ee;
            border-radius: 9px;
            background: #ffffff;
        }

        .quantity-btn {
            width: 42px;
            height: 100%;
            border: 0;
            background: #f0f8fc;
            color: #0789bd;
            font-size: 20px;
            cursor: pointer;
            transition: 0.2s;
        }

        .quantity-btn:hover {
            background: #dceffa;
        }

        .detail-quantity-input {
            width: 66px;
            height: 100%;
            padding: 0;
            border: 0;
            outline: none;
            background: #ffffff;
            color: #173b53;
            text-align: center;
            font-size: 15px;
            font-weight: 700;
            appearance: textfield;
            -moz-appearance: textfield;
        }

        .detail-quantity-input::-webkit-inner-spin-button,
        .detail-quantity-input::-webkit-outer-spin-button {
            margin: 0;
            -webkit-appearance: none;
        }

        .detail-submit {
            width: 100%;
            min-height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 17px;
            padding: 14px 20px;
            border: 0;
            border-radius: 10px;
            background: linear-gradient(100deg, #0789bd, #08afd0);
            color: #ffffff;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 6px 16px rgba(0, 145, 190, 0.16);
            transition: 0.2s ease;
        }

        .detail-submit:hover {
            filter: brightness(0.96);
            transform: translateY(-2px);
            box-shadow: 0 9px 20px rgba(0, 145, 190, 0.22);
        }

        .detail-submit:active {
            transform: translateY(0);
        }

        .detail-out-stock {
            padding: 13px;
            border-radius: 9px;
            background: #fff4f1;
            color: #c45d4c;
            font-size: 14px;
            font-weight: 600;
        }

        /* TOMBOL KEMBALI */

       .detail-back {
    width: 100%;
    min-height: 50px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-top: 12px;
    padding: 14px 20px;
    border: 1px solid #0789bd;
    border-radius: 10px;
    background: #ffffff;
    color: #0789bd;
    font-size: 15px;
    font-weight: 700;
    text-decoration: none;
    transition: 0.2s ease;
}

.detail-back:hover {
    background: #eaf5fc;
    transform: translateY(-2px);
}

        /* PRODUK TIDAK DITEMUKAN */

        .detail-empty {
            padding: 65px 25px;
            background: #ffffff;
            border: 1px solid #e4edf3;
            border-radius: 18px;
            text-align: center;
            box-shadow: 0 8px 25px rgba(25, 73, 103, 0.05);
        }

        .detail-empty-icon {
            margin-bottom: 15px;
            color: #0789bd;
            font-size: 55px;
        }

        .detail-empty h1 {
            margin: 0 0 10px;
            color: #173b53;
            font-size: 25px;
        }

        .detail-empty p {
            color: #8193a0;
            font-size: 14px;
        }

        .detail-empty a {
            display: inline-block;
            margin-top: 15px;
            padding: 12px 22px;
            border-radius: 8px;
            background: #0789bd;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
        }

        /* FOOTER */

        .detail-footer {
            padding: 24px;
            background: #dff1fb;
            color: #557487;
            text-align: center;
            font-size: 13px;
        }

        /* RESPONSIVE */

        @media (max-width: 850px) {
            .detail-card {
                gap: 25px;
                padding: 24px;
            }

            .detail-photo {
                min-height: 390px;
            }

            .detail-photo img {
                height: 320px;
            }
        }

        @media (max-width: 650px) {
            .detail-page {
                width: calc(100% - 24px);
                margin: 23px auto 40px;
            }

            .detail-breadcrumb {
                margin-bottom: 14px;
                font-size: 12px;
            }

            .detail-card {
                grid-template-columns: 1fr;
                gap: 23px;
                padding: 15px;
                border-radius: 15px;
            }

            .detail-photo {
                min-height: 270px;
                padding: 20px;
            }

            .detail-photo img {
                height: 235px;
            }

            .detail-placeholder {
                width: 120px;
                height: 120px;
                font-size: 58px;
            }

            .detail-info {
                padding: 2px 3px 5px;
            }

            .detail-info h1 {
                margin-top: 14px;
                font-size: 26px;
            }

            .detail-price-box {
                margin-top: 20px;
            }

            .detail-price {
                font-size: 27px;
            }

            .detail-meta {
                gap: 9px;
            }

            .detail-meta-item {
                padding: 12px;
            }

            .detail-submit {
                min-height: 48px;
            }
        }

        @media (max-width: 360px) {
            .detail-meta {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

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

                <a href="keranjang.php" class="sk-icon-link" aria-label="Keranjang">
                    🛒 <span>Keranjang</span>
                </a>

                <?php if (isset($_SESSION['admin_id'])): ?>

                    <span class="sk-user-greeting">Halo, Administrator</span>

                <?php elseif (isset($_SESSION['user_id'])): ?>

                    <span class="sk-user-greeting">
                        Halo, <?= e($_SESSION['user_name'] ?? 'Pengguna') ?>
                    </span>

                    <a href="riwayat-pesanan.php" class="sk-account-link">
                        Pesanan
                    </a>

                    <form action="logout.php" method="POST" class="sk-logout-form">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token'] ?? '') ?>"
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
            <a class="active" href="produk.php">▣ Produk</a>
            <a href="produk.php">▦ Kategori</a>
            <a href="index.php#keunggulan">✦ Tentang Kami</a>
        </div>
    </nav>
</header>

<main class="detail-page">

    <?php if (!$produk): ?>

        <section class="detail-empty">
            <div class="detail-empty-icon">🛍️</div>
            <h1>Produk Tidak Ditemukan</h1>
            <p>Produk tidak tersedia atau sudah tidak aktif.</p>
            <a href="produk.php">Kembali ke Produk</a>
        </section>

    <?php else: ?>

        <section class="detail-card">

            <!-- FOTO PRODUK -->
            <div class="detail-photo-wrapper">
                <div class="detail-photo">

                    <?php if ($gambarProduk !== ''): ?>

                        <img
                            src="<?= e($gambarProduk) ?>"
                            alt="<?= e($produk['name']) ?>"
                        >

                    <?php else: ?>

                        <div class="detail-placeholder" aria-label="Foto produk belum tersedia">
                            🛍️
                        </div>

                    <?php endif; ?>

                    <span class="detail-photo-label">
                        SembakoKita - Produk Pilihan
                    </span>

                </div>
            </div>

            <!-- INFORMASI PRODUK -->
            <div class="detail-info">

                <span class="detail-category">
                    <?= e($produk['category_name'] ?? 'Produk') ?>
                </span>

                <h1><?= e($produk['name']) ?></h1>

                <?php if (!empty($produk['sku'])): ?>
                    <p class="detail-sku">
                        Kode Produk: <?= e($produk['sku']) ?>
                    </p>
                <?php endif; ?>

                <!-- HARGA -->
                <div class="detail-price-box">

                    <span class="detail-price-label">Harga Produk</span>

                    <div class="detail-price">

                        <?php if ($adaDiskon): ?>
                            <del><?= rupiah($hargaNormal) ?></del>
                        <?php endif; ?>

                        <?= rupiah($harga) ?>

                    </div>

                    <?php if ($adaDiskon): ?>
                        <span class="detail-discount">
                            Harga Spesial
                        </span>
                    <?php endif; ?>

                </div>

                <!-- STOK DAN SKU -->
                <div class="detail-meta">

                    <div class="detail-meta-item">
                        <span>Ketersediaan Stok</span>

                        <?php if ((int) $produk['stock'] > 0): ?>
                            <strong class="stock-available">
                                Tersedia (<?= (int) $produk['stock'] ?>)
                            </strong>
                        <?php else: ?>
                            <strong class="stock-empty">
                                Stok Habis
                            </strong>
                        <?php endif; ?>
                    </div>

                    <div class="detail-meta-item">
                        <span>Kategori Produk</span>
                        <strong>
                            <?= e($produk['category_name'] ?? 'Produk') ?>
                        </strong>
                    </div>

                </div>

                <!-- DESKRIPSI -->
                <h3 class="detail-section-title">Deskripsi Produk</h3>

                <p class="detail-description">
                    <?= !empty($produk['description'])
                        ? e($produk['description'])
                        : 'Belum ada deskripsi untuk produk ini.' ?>
                </p>

                <hr class="detail-divider">

                <!-- FORM TAMBAH KERANJANG -->
                <?php if ((int) $produk['stock'] > 0): ?>

                    <form
                        action="keranjang.php"
                        method="POST"
                        class="add-cart-form"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="aksi"
                            value="tambah"
                        >

                        <input
                            type="hidden"
                            name="product_id"
                            value="<?= (int) $produk['id'] ?>"
                        >

                        <label for="jumlah" class="detail-quantity">
                            Jumlah Pembelian
                        </label>

                        <div class="quantity-control">

                            <button
                                type="button"
                                class="quantity-btn"
                                onclick="ubahJumlah(-1)"
                                aria-label="Kurangi jumlah"
                            >−</button>

                            <input
                                type="number"
                                id="jumlah"
                                name="jumlah"
                                class="detail-quantity-input"
                                value="1"
                                min="1"
                                max="<?= (int) $produk['stock'] ?>"
                                required
                            >

                            <button
                                type="button"
                                class="quantity-btn"
                                onclick="ubahJumlah(1)"
                                aria-label="Tambah jumlah"
                            >+</button>

                        </div>

                        <button type="submit" class="detail-submit">
                            <span>🛒</span>
                            Tambah ke Keranjang
                        </button>

                    </form>

                <?php else: ?>

                    <p class="detail-out-stock">
                        Maaf, produk ini sedang habis.
                    </p>

                <?php endif; ?>

                <a href="produk.php" class="detail-back">
                    ← Kembali ke Daftar Produk
                </a>

            </div>
        </section>

    <?php endif; ?>

</main>

<footer class="detail-footer">
    © <?= date('Y') ?> SembakoKita. Semua hak dilindungi.
</footer>

<script>
function ubahJumlah(perubahan) {
    const input = document.getElementById('jumlah');

    if (!input) return;

    const minimum = parseInt(input.min) || 1;
    const maksimum = parseInt(input.max) || 1;
    let jumlah = parseInt(input.value) || minimum;

    jumlah += perubahan;

    if (jumlah < minimum) {
        jumlah = minimum;
    }

    if (jumlah > maksimum) {
        jumlah = maksimum;
    }

    input.value = jumlah;
}
</script>

</body>
</html>
