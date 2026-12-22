
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . '/koneksi.php';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Helper
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

// Mengambil slug kategori
$slug = trim($_GET['slug'] ?? '');

// Mengambil data kategori
$stmtKategori = mysqli_prepare(
    $conn,
    "SELECT id, name, slug, image
     FROM categories
     WHERE slug = ? AND status = 1
     LIMIT 1"
);

mysqli_stmt_bind_param($stmtKategori, "s", $slug);
mysqli_stmt_execute($stmtKategori);

$resultKategori = mysqli_stmt_get_result($stmtKategori);
$kategori = mysqli_fetch_assoc($resultKategori);

// Mengambil produk kategori
$resultProduk = false;
$totalProduk = 0;

if ($kategori) {
    $stmtProduk = mysqli_prepare(
        $conn,
        "SELECT
            p.id,
            p.name,
            p.sku,
            p.price,
            p.discount_price,
            p.stock,
            p.description,
            c.name AS category_name,
            pi.image AS foto
         FROM products p
         LEFT JOIN categories c
            ON p.category_id = c.id
         LEFT JOIN product_images pi
            ON p.id = pi.product_id
            AND pi.is_primary = 1
         WHERE p.category_id = ?
            AND p.status = 'active'
         ORDER BY p.created_at DESC"
    );

    mysqli_stmt_bind_param(
        $stmtProduk,
        "i",
        $kategori['id']
    );

    mysqli_stmt_execute($stmtProduk);
    $resultProduk = mysqli_stmt_get_result($stmtProduk);

    if ($resultProduk) {
        $totalProduk = mysqli_num_rows($resultProduk);
    }
}

// Gambar hero kategori
$gambarKategori = !empty($kategori['image'])
    ? $kategori['image']
    : 'uploads/kategori/semua-produk.png';

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#a9d5f7">

    <title>
        <?= $kategori ? e($kategori['name']) : 'Kategori Tidak Ditemukan' ?>
        | SembakoKita
    </title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/home-premium.css">

    <style>
        .sk-products-page {
            background: #f5f8fb;
            color: #173b59;
            min-height: 100vh;
        }

        .sk-catalog-wrap {
            width: min(1240px, 94%);
            margin: 30px auto 65px;
        }

        /* HERO KATEGORI */
        .sk-catalog-hero {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 30px;
            padding: 34px 5%;
            border-radius: 22px;
            overflow: hidden;
            background: linear-gradient(
                110deg,
                #e9f5fc 0%,
                #d9efff 65%,
                #c3e5fa 100%
            );
            box-shadow: 0 5px 18px rgba(17,64,95,.07);
        }

        .sk-catalog-hero-copy {
            flex: 1;
            max-width: 55%;
        }

        .sk-catalog-kicker {
            display: inline-flex;
            align-items: center;
            margin-bottom: 20px;
            padding: 9px 16px;
            border: 1px solid #d5eafa;
            border-radius: 30px;
            background: #fff;
            color: #0784bd;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: 1.1px;
            box-shadow: 0 4px 12px rgba(20,100,150,.06);
        }

        .sk-catalog-hero h1 {
            margin: 0 0 17px;
            color: #123c59;
            font-size: clamp(34px, 3.5vw, 44px);
            line-height: 1.2;
            letter-spacing: -1.2px;
            font-weight: 900;
        }

        .sk-catalog-hero h1 span {
            color: #078bc7;
        }

        .sk-catalog-hero p {
            max-width: 520px;
            margin: 0;
            color: #617f92;
            font-size: 14px;
            line-height: 1.8;
        }

        .sk-catalog-hero-art {
            flex: 0 0 42%;
            width: 42%;
            height: 300px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border-radius: 22px;
        }

        .sk-catalog-hero-art img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
            border-radius: 18px;
        }

        /* JUDUL KATALOG */
        .sk-catalog-section {
            margin-top: 38px;
        }

        .sk-catalog-heading {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 18px;
            margin-bottom: 18px;
        }

        .sk-catalog-heading h2 {
            margin-top: 4px;
            color: #123c59;
            font-size: 25px;
            font-weight: 900;
        }

        .sk-catalog-heading p {
            color: #718899;
            font-size: 12px;
            margin-top: 5px;
        }

        .sk-catalog-eyebrow {
            color: #0782bd;
            font-size: 10px;
            font-weight: 900;
            letter-spacing: 1.3px;
        }

        /* TOOLBAR */
        .sk-catalog-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 15px 18px;
            margin-bottom: 16px;
            border: 1px solid #e5edf3;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 4px 15px rgba(15,60,90,.04);
        }

        .sk-catalog-toolbar h3 {
            color: #123c59;
            font-size: 16px;
            font-weight: 900;
        }

        .sk-catalog-toolbar p {
            margin-top: 3px;
            color: #718899;
            font-size: 11px;
        }

        .sk-catalog-toolbar strong {
            color: #087dbb;
        }

        .sk-clear-filter {
            color: #087dbb;
            font-size: 11px;
            font-weight: 900;
            text-decoration: none;
        }

        /* GRID PRODUK */
        .sk-catalog-products {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .sk-catalog-product {
            min-width: 0;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            border: 1px solid #e5edf3;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 5px 16px rgba(20,60,90,.05);
            transition: .22s ease;
        }

        .sk-catalog-product:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(20,60,90,.11);
        }

        .sk-catalog-product-photo {
            position: relative;
            height: 180px;
            display: grid;
            place-items: center;
            overflow: hidden;
            background: linear-gradient(145deg,#f7fbfd,#edf6fb);
            text-decoration: none;
        }

        .sk-catalog-product-photo img {
            display: none;
        }

        .sk-catalog-product-photo .fallback {
            width: 76px;
            height: 76px;
            display: grid;
            place-items: center;
            border-radius: 22px;
            background: #e2f2fc;
            color: #1686bd;
            font-size: 36px;
        }

        .sk-catalog-product-photo::after {
            content: "Foto produk segera hadir";
            position: absolute;
            bottom: 16px;
            left: 0;
            right: 0;
            color: #8aa3b4;
            text-align: center;
            font-size: 11px;
            font-weight: 700;
        }

        .sk-catalog-discount {
            position: absolute;
            top: 10px;
            left: 10px;
            padding: 5px 8px;
            border-radius: 7px;
            background: #e34e42;
            color: #fff;
            font-size: 10px;
            font-weight: 900;
        }

        .sk-catalog-product-info {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: stretch;
            padding: 14px;
        }

        .sk-catalog-product-category {
            color: #0784bd;
            font-size: 9px;
            font-weight: 900;
            letter-spacing: .5px;
            text-transform: uppercase;
        }

        .sk-catalog-product-info h3 {
            min-height: 42px;
            margin: 6px 0 9px;
            color: #233e54;
            font-size: 13px;
            line-height: 1.45;
            font-weight: 900;
        }

        .sk-catalog-product-info h3 a {
            color: inherit;
            text-decoration: none;
        }

        .sk-catalog-product-info h3 a:hover {
            color: #0784c4;
        }

        .sk-catalog-price {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 7px;
        }

        .sk-catalog-price strong {
            color: #087bb5;
            font-size: 17px;
            font-weight: 900;
        }

        .sk-catalog-price del {
            color: #8999a4;
            font-size: 10px;
        }

        .sk-catalog-stock {
            margin: 9px 0 12px;
            font-size: 10px;
            font-weight: 800;
        }

        .sk-catalog-stock.ok {
            color: #27845b;
        }

        .sk-catalog-stock.empty {
            color: #c34c42;
        }

        .sk-add-cart-form {
            margin-top: auto;
        }

        .sk-add-cart-button {
            width: 100%;
            padding: 10px 12px;
            border: 0;
            border-radius: 10px;
            background: linear-gradient(120deg,#0878bd,#08a9d8);
            color: #fff;
            font: inherit;
            font-size: 11px;
            font-weight: 900;
            cursor: pointer;
            transition: .2s ease;
        }

        .sk-add-cart-button:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px #087dbb30;
        }

        .sk-add-cart-button:disabled {
            background: #b9cbd6;
            cursor: not-allowed;
        }

        .sk-detail-link {
            display: block;
            margin-top: 7px;
            padding: 8px;
            border-radius: 9px;
            background: #edf6fc;
            color: #087ab5;
            text-align: center;
            font-size: 10px;
            font-weight: 900;
            text-decoration: none;
        }

        /* KATEGORI KOSONG */
        .sk-catalog-empty {
            grid-column: 1 / -1;
            padding: 48px 20px;
            border: 1px dashed #b7d8eb;
            border-radius: 18px;
            background: #fff;
            text-align: center;
        }

        .sk-catalog-empty span {
            font-size: 42px;
        }

        .sk-catalog-empty h3 {
            margin: 9px 0 4px;
            color: #123c59;
        }

        .sk-catalog-empty p {
            color: #718899;
            font-size: 12px;
        }

        /* KATEGORI TIDAK DITEMUKAN */
        .sk-category-not-found {
            margin-top: 30px;
            padding: 55px 25px;
            border: 1px solid #e5edf3;
            border-radius: 20px;
            background: #fff;
            text-align: center;
        }

        .sk-category-not-found span {
            font-size: 48px;
        }

        .sk-category-not-found h2 {
            margin: 15px 0 8px;
            color: #123c59;
        }

        .sk-category-not-found p {
            color: #718899;
            font-size: 13px;
        }

        .sk-category-not-found a {
            display: inline-block;
            margin-top: 20px;
            padding: 11px 20px;
            border-radius: 10px;
            background: linear-gradient(120deg,#0878bd,#08a9d8);
            color: #fff;
            font-size: 12px;
            font-weight: 900;
            text-decoration: none;
        }

        /* RESPONSIVE */
        @media(max-width:1000px) {
            .sk-catalog-products {
                grid-template-columns: repeat(2,minmax(0,1fr));
            }
        }

        @media(max-width:720px) {
            .sk-catalog-wrap {
                margin-top: 18px;
            }

            .sk-catalog-hero {
                flex-direction: column;
                align-items: flex-start;
                padding: 25px 22px;
            }

            .sk-catalog-hero-copy {
                max-width: 100%;
            }

            .sk-catalog-hero-art {
                flex: none;
                width: 100%;
                height: 190px;
                margin-top: 10px;
            }

            .sk-catalog-hero h1 {
                font-size: 29px;
            }

            .sk-catalog-heading h2 {
                font-size: 21px;
            }

            .sk-catalog-products {
                gap: 11px;
            }

            .sk-catalog-product-photo {
                height: 145px;
            }

            .sk-catalog-product-info {
                padding: 11px;
            }

            .sk-catalog-product-info h3 {
                font-size: 12px;
            }

            .sk-catalog-price strong {
                font-size: 14px;
            }
        }

        @media(max-width:480px) {
            .sk-catalog-toolbar {
                padding: 12px;
            }

            .sk-catalog-product-photo {
                height: 125px;
            }

            .sk-catalog-product-info {
                padding: 9px;
            }

            .sk-add-cart-button {
                padding: 9px 6px;
                font-size: 10px;
            }
        }
    </style>
</head>

<body class="sk-home sk-products-page">

<!-- HEADER -->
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

                    <span class="sk-user-greeting">
                        Halo, Administrator
                    </span>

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
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <button type="submit">Keluar</button>

                    </form>

                <?php else: ?>

                    <div class="sk-login-wrap">

                        <button
                            type="button"
                            class="sk-login-button"
                            onclick="toggleLoginMenu()"
                            aria-expanded="false"
                            aria-controls="skLoginMenu"
                        >
                            Masuk / Daftar ▾
                        </button>

                        <div class="sk-login-menu" id="skLoginMenu">
                            <a href="login.php">👤 Masuk sebagai Pelanggan</a>
                            <a href="admin/login.php">🛡️ Masuk sebagai Admin</a>
                            <a href="register.php">✚ Buat Akun</a>
                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>
    </div>

    <nav class="sk-nav">
        <div class="sk-nav-inner">

            <a href="index.php">⌂ Beranda</a>

            <a class="active" href="produk.php">▣ Produk</a>

            <a href="produk.php#kategori">▦ Kategori</a>

            <a href="index.php#keunggulan">✦ Tentang Kami</a>

        </div>
    </nav>

</header>

<main class="sk-catalog-wrap">

    <?php if (!$kategori): ?>

        <!-- KATEGORI TIDAK DITEMUKAN -->

        <section class="sk-category-not-found">

            <span>🔎</span>

            <h2>Kategori tidak ditemukan</h2>

            <p>
                Maaf, kategori yang kamu cari tidak tersedia
                atau sudah tidak aktif.
            </p>

            <a href="produk.php">
                Lihat Semua Produk →
            </a>

        </section>

    <?php else: ?>

        <!-- HERO KATEGORI -->

        <section class="sk-catalog-hero">

            <div class="sk-catalog-hero-copy">

                <span class="sk-catalog-kicker">
                    🛍️ KATEGORI SEMBAKOKITA
                </span>

                <h1>
                    <?= e($kategori['name']) ?>,<br>
                    <span>belanja jadi praktis.</span>
                </h1>

                <p>
                    Temukan berbagai kebutuhan harianmu
                    dalam kategori <?= e($kategori['name']) ?>.
                    Pilih produk favoritmu dengan mudah dan praktis.
                </p>

            </div>

            <div class="sk-catalog-hero-art">

                <img
                    src="<?= e($gambarKategori) ?>"
                    alt="Kategori <?= e($kategori['name']) ?>"
                    onerror="this.src='uploads/kategori/semua-produk.png';"
                >

            </div>

        </section>

        <!-- DAFTAR PRODUK -->

        <section class="sk-catalog-section" id="katalog">

            <div class="sk-catalog-heading">

                <div>

                    <span class="sk-catalog-eyebrow">
                        PILIHAN UNTUKMU
                    </span>

                    <h2>
                        Produk <?= e($kategori['name']) ?>
                    </h2>

                    <p>
                        Temukan produk yang kamu butuhkan hari ini.
                    </p>

                </div>

            </div>

            <div class="sk-catalog-toolbar">

                <div>

                    <h3>
                        <?= e($kategori['name']) ?>
                    </h3>

                    <p>
                        Ditemukan
                        <strong><?= $totalProduk ?></strong>
                        produk
                    </p>

                </div>

                <a href="produk.php" class="sk-clear-filter">
                    Semua Produk →
                </a>

            </div>

            <div class="sk-catalog-products">

                <?php if ($totalProduk > 0): ?>

                    <?php while ($produk = mysqli_fetch_assoc($resultProduk)): ?>

                        <?php
                        $harga = (float)$produk['price'];

                        $diskon = (float)($produk['discount_price'] ?? 0);

                        $adaDiskon =
                            $diskon > 0 &&
                            $diskon < $harga;

                        $hargaFinal = $adaDiskon
                            ? $diskon
                            : $harga;

                        $stok = (int)$produk['stock'];

                        $persenDiskon =
                            ($adaDiskon && $harga > 0)
                            ? round((($harga - $diskon) / $harga) * 100)
                            : 0;
                        ?>

                        <article class="sk-catalog-product">

                            <a
                                class="sk-catalog-product-photo"
                                href="detail-produk.php?id=<?= (int)$produk['id'] ?>"
                                aria-label="Lihat detail <?= e($produk['name']) ?>"
                            >

                                <span class="fallback" aria-hidden="true">
                                    🛍️
                                </span>

                                <?php if ($adaDiskon): ?>

                                    <span class="sk-catalog-discount">
                                        HEMAT <?= $persenDiskon ?>%
                                    </span>

                                <?php endif; ?>

                            </a>

                            <div class="sk-catalog-product-info">

                                <span class="sk-catalog-product-category">
                                    <?= e($produk['category_name'] ?? 'Produk') ?>
                                </span>

                                <h3>
                                    <a href="detail-produk.php?id=<?= (int)$produk['id'] ?>">
                                        <?= e($produk['name']) ?>
                                    </a>
                                </h3>

                                <div class="sk-catalog-price">

                                    <strong>
                                        <?= rupiah($hargaFinal) ?>
                                    </strong>

                                    <?php if ($adaDiskon): ?>

                                        <del>
                                            <?= rupiah($harga) ?>
                                        </del>

                                    <?php endif; ?>

                                </div>

                                <p class="sk-catalog-stock <?= $stok > 0 ? 'ok' : 'empty' ?>">

                                    <?= $stok > 0
                                        ? '● Stok tersedia: ' . $stok
                                        : '● Stok habis'
                                    ?>

                                </p>

                                <form
                                    action="keranjang.php"
                                    method="POST"
                                    class="sk-add-cart-form"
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
                                        value="<?= (int)$produk['id'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="jumlah"
                                        value="1"
                                    >

                                    <button
                                        type="submit"
                                        class="sk-add-cart-button"
                                        <?= $stok < 1 ? 'disabled' : '' ?>
                                    >

                                        <?= $stok > 0
                                            ? '+ Tambah ke Keranjang'
                                            : 'Stok Habis'
                                        ?>

                                    </button>

                                </form>

                                <a
                                    class="sk-detail-link"
                                    href="detail-produk.php?id=<?= (int)$produk['id'] ?>"
                                >
                                    Lihat detail produk →
                                </a>

                            </div>

                        </article>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="sk-catalog-empty">

                        <span>🔎</span>

                        <h3>Produk belum tersedia</h3>

                        <p>
                            Belum ada produk aktif dalam kategori
                            <?= e($kategori['name']) ?>.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php endif; ?>

</main>

<!-- FOOTER -->

<footer class="sk-footer">

    <div class="sk-footer-content">

        <div class="sk-footer-about">

            <a href="index.php" class="sk-footer-brand">
                🛒 Sembako<span>Kita</span>
            </a>

            <p>
                Teman belanja kebutuhan harian
                untuk rumah tangga Indonesia.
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

            <h3>Akun & Bantuan</h3>

            <a href="login.php">Masuk Pelanggan</a>

            <a href="register.php">Daftar Akun</a>

            <a href="admin/login.php">Masuk Admin</a>

        </div>

    </div>

    <div class="sk-footer-bottom">

        &copy; <?= date('Y') ?> SembakoKita.
        Semua hak dilindungi.

    </div>

</footer>

<script>

function toggleLoginMenu() {

    const menu = document.getElementById('skLoginMenu');

    const button = document.querySelector('.sk-login-button');

    if (!menu || !button) return;

    menu.classList.toggle('show');

    button.setAttribute(
        'aria-expanded',
        menu.classList.contains('show') ? 'true' : 'false'
    );

}

document.addEventListener('click', function(event) {

    const wrap = document.querySelector('.sk-login-wrap');

    const menu = document.getElementById('skLoginMenu');

    const button = document.querySelector('.sk-login-button');

    if (wrap && menu && !wrap.contains(event.target)) {

        menu.classList.remove('show');

        if (button) {
            button.setAttribute('aria-expanded', 'false');
        }

    }

});

</script>

</body>
</html>