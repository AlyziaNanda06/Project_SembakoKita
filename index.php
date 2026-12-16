
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "koneksi.php";

// Mengambil kategori yang aktif
$sqlKategori = "SELECT id, name, slug, image
                FROM categories
                WHERE status = 1
                ORDER BY name ASC";

$resultKategori = mysqli_query($conn, $sqlKategori);

// Mengambil produk aktif dan foto utamanya
$sqlProduk = "SELECT
                p.id,
                p.name,
                p.slug,
                p.price,
                p.discount_price,
                p.stock,
                p.description,
                c.name AS nama_kategori,
                pi.image AS foto
              FROM products p
              LEFT JOIN categories c
                ON p.category_id = c.id
              LEFT JOIN product_images pi
                ON p.id = pi.product_id
                AND pi.is_primary = 1
              WHERE p.status = 'active'
              ORDER BY p.created_at DESC
              LIMIT 8";

$resultProduk = mysqli_query($conn, $sqlProduk);

// Format harga ke Rupiah
function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

// Menghindari HTML yang tidak aman
function e($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>SembakoKita | Belanja Kebutuhan Harian</title>

    <link rel="stylesheet" href="css/style.css">

<style>
/* PERBAIKAN NAVBAR SEMBAKO-KITA */

header.navbar {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 20px !important;
    padding: 15px 4% !important;
    background: #FFFFFF !important;
    position: sticky;
    top: 0;
    z-index: 1000;
}

header.navbar .logo {
    flex-shrink: 0;
}

header.navbar .search-form {
    display: flex;
    flex: 1;
    max-width: 350px;
    min-width: 150px;
}

header.navbar nav.nav-menu {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-end !important;
    flex: 0 0 auto;
    gap: 22px !important;
}

header.navbar .nav-menu > a {
    display: inline-flex;
    align-items: center;
    color: #243D3B;
    font-size: 14px;
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
}

header.navbar .login-dropdown {
    position: relative;
    display: inline-flex;
    align-items: center;
}

header.navbar .login-dropdown button.login-link {
    appearance: none;
    border: none !important;
    outline: none;
    background: transparent !important;
    color: #243D3B !important;
    padding: 9px 4px !important;
    font-family: 'Nunito Sans', sans-serif;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    white-space: nowrap;
}

header.navbar .login-dropdown .login-dropdown-menu {
    display: none !important;
    position: absolute;
    top: calc(100% + 8px);
    right: 0;
    width: 190px;
    padding: 8px;
    flex-direction: column;
    gap: 4px;
    background: #FFFFFF;
    border: 1px solid #E8EFEB;
    border-radius: 12px;
    box-shadow: 0 8px 25px rgba(36,61,59,.14);
    z-index: 9999;
}

header.navbar .login-dropdown .login-dropdown-menu.show {
    display: flex !important;
}

header.navbar .login-dropdown .login-dropdown-menu a {
    display: block;
    padding: 11px 12px;
    border-radius: 8px;
    color: #243D3B;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
}

header.navbar .login-dropdown .login-dropdown-menu a:hover {
    background: #EAF8F5;
    color: #359FA0;
}

header.navbar .nav-menu > a.register-link {
    padding: 11px 20px;
    border-radius: 11px;
    background: #359FA0;
    color: #FFFFFF !important;
}

@media (max-width: 900px) {
    header.navbar {
        flex-wrap: wrap;
    }

    header.navbar .search-form {
        order: 3;
        flex-basis: 100%;
        max-width: none;
    }

    header.navbar nav.nav-menu {
        flex-wrap: wrap;
        gap: 13px !important;
    }
}
</style>
</head>
<body>

<!-- NAVBAR -->
<header class="navbar">
    <a href="index.php" class="logo">
        <span class="logo-icon">S</span>
        Sembako<span>-Kita</span>
    </a>

    <form action="produk.php" method="GET" class="search-form">
        <input
            type="search"
            name="cari"
            placeholder="Cari beras, minyak, gula..."
            aria-label="Cari produk"
        >
        <button type="submit">Cari</button>
    </form>

    <nav class="nav-menu">
        <a href="index.php">Beranda</a>
        <a href="produk.php">Produk</a>
        <a href="keranjang.php">Keranjang</a>

        <?php if (isset($_SESSION['user_id'])): ?>

            <a href="riwayat-pesanan.php">Riwayat Pesanan</a>

            <span class="user-greeting">
                Halo, <?= e($_SESSION['user_name'] ?? 'Pengguna') ?>
            </span>

            <form action="logout.php" method="POST" class="logout-form">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token'] ?? '') ?>"
                >

                <button type="submit" class="logout-link">
                    Logout
                </button>
            </form>

        <?php else: ?>

            <!-- DROPDOWN LOGIN -->
            <div class="login-dropdown">
                <button
                    type="button"
                    class="login-link"
                    onclick="toggleLoginMenu()"
                    aria-expanded="false"
                    aria-controls="loginMenu"
                >
                    Masuk <span>▾</span>
                </button>

                <div class="login-dropdown-menu" id="loginMenu">
                    <a href="login.php">
                        👤 Pelanggan
                    </a>

                    <a href="admin/login.php">
                        🛡️ Admin
                    </a>
                </div>
            </div>

            <!-- DAFTAR KHUSUS PELANGGAN -->
            <a href="register.php" class="register-link">
                Daftar
            </a>

        <?php endif; ?>
    </nav>
</header>

<main>

    <!-- BANNER UTAMA -->
    <section class="hero">
        <div class="hero-content">
            <span class="hero-label">BELANJA LEBIH MUDAH</span>

            <h1>
                Kebutuhan Harianmu,<br>
                Ada di <span>Sembako-Kita!</span>
            </h1>

            <p>
                Belanja sembako dan kebutuhan rumah tangga
                dengan mudah, praktis, dan nyaman.
            </p>

            <a href="produk.php" class="btn-primary">
                Belanja Sekarang →
            </a>
        </div>

        <div class="hero-decoration">
            <div class="hero-circle">🛒</div>
            <span class="floating-item item-one">🌾</span>
            <span class="floating-item item-two">🥬</span>
            <span class="floating-item item-three">🥛</span>
        </div>
    </section>

    <!-- KATEGORI -->
    <section class="section">
        <div class="section-heading">
            <div>
                <p class="eyebrow">PILIH SESUAI KEBUTUHAN</p>
                <h2>Kategori Produk</h2>
            </div>

            <a href="produk.php" class="see-all">
                Lihat semua →
            </a>
        </div>

        <div class="category-grid">
            <?php if ($resultKategori && mysqli_num_rows($resultKategori) > 0): ?>

                <?php while ($kategori = mysqli_fetch_assoc($resultKategori)): ?>

                    <a
                        href="kategori.php?slug=<?= urlencode($kategori['slug']) ?>"
                        class="category-card"
                    >
                        <div class="category-image">
                            <?php if (!empty($kategori['image'])): ?>
                                <img
                                    src="<?= e($kategori['image']) ?>"
                                    alt="<?= e($kategori['name']) ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >
                            <?php endif; ?>

                            <span
                                class="category-fallback"
                                <?= !empty($kategori['image']) ? 'style="display:none"' : '' ?>
                            >🛍️</span>
                        </div>

                        <h3><?= e($kategori['name']) ?></h3>
                    </a>

                <?php endwhile; ?>

            <?php else: ?>

                <p>Kategori belum tersedia.</p>

            <?php endif; ?>
        </div>
    </section>

    <!-- PRODUK TERBARU -->
    <section class="section products-section">
        <div class="section-heading">
            <div>
                <p class="eyebrow">PILIHAN UNTUKMU</p>
                <h2>Produk Terbaru</h2>

                <p class="section-description">
                    Temukan kebutuhan favoritmu di sini.
                </p>
            </div>

            <a href="produk.php" class="see-all">
                Lihat semua →
            </a>
        </div>

        <div class="product-grid">
            <?php if ($resultProduk && mysqli_num_rows($resultProduk) > 0): ?>

                <?php while ($produk = mysqli_fetch_assoc($resultProduk)): ?>

                    <?php
                    $punyaDiskon = $produk['discount_price'] !== null
                        && (float)$produk['discount_price'] > 0
                        && (float)$produk['discount_price'] < (float)$produk['price'];

                    $hargaTampil = $punyaDiskon
                        ? $produk['discount_price']
                        : $produk['price'];

                    $persenDiskon = $punyaDiskon
                        ? round(
                            (1 - (
                                (float)$produk['discount_price'] /
                                (float)$produk['price']
                            )) * 100
                        )
                        : 0;
                    ?>

                    <article class="product-card">
                        <a
                            href="detail-produk.php?id=<?= (int)$produk['id'] ?>"
                            class="product-image"
                        >
                            <?php if (!empty($produk['foto'])): ?>
                                <img
                                    src="<?= e($produk['foto']) ?>"
                                    alt="<?= e($produk['name']) ?>"
                                    loading="lazy"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >
                            <?php endif; ?>

                            <span
                                class="product-fallback"
                                <?= !empty($produk['foto']) ? 'style="display:none"' : '' ?>
                            >🛍️</span>

                            <?php if ($punyaDiskon): ?>
                                <span class="discount-badge">
                                    -<?= $persenDiskon ?>%
                                </span>
                            <?php endif; ?>
                        </a>

                        <div class="product-info">
                            <p class="product-category">
                                <?= e($produk['nama_kategori'] ?? 'Produk') ?>
                            </p>

                            <h3>
                                <a href="detail-produk.php?id=<?= (int)$produk['id'] ?>">
                                    <?= e($produk['name']) ?>
                                </a>
                            </h3>

                            <div class="product-prices">
                                <strong><?= rupiah($hargaTampil) ?></strong>

                                <?php if ($punyaDiskon): ?>
                                    <del><?= rupiah($produk['price']) ?></del>
                                <?php endif; ?>
                            </div>

                            <p class="stock-info">
                                <?php if ((int)$produk['stock'] > 0): ?>
                                    Stok: <?= (int)$produk['stock'] ?>
                                <?php else: ?>
                                    Stok habis
                                <?php endif; ?>
                            </p>

                            <a
                                href="detail-produk.php?id=<?= (int)$produk['id'] ?>"
                                class="btn-product"
                            >
                                Lihat Produk
                            </a>
                        </div>
                    </article>

                <?php endwhile; ?>

            <?php else: ?>

                <p>Belum ada produk aktif yang dapat ditampilkan.</p>

            <?php endif; ?>
        </div>
    </section>

    <!-- INFORMASI KEUNGGULAN -->
    <section class="benefits">
        <div class="benefit-item">
            <span>🛒</span>
            <div>
                <h3>Belanja Praktis</h3>
                <p>Pilih kebutuhan dari rumah.</p>
            </div>
        </div>

        <div class="benefit-item">
            <span>📦</span>
            <div>
                <h3>Informasi Jelas</h3>
                <p>Lihat harga dan stok produk.</p>
            </div>
        </div>

        <div class="benefit-item">
            <span>🏠</span>
            <div>
                <h3>Kebutuhan Harian</h3>
                <p>Berbagai produk dalam satu tempat.</p>
            </div>
        </div>
    </section>

</main>

<!-- FOOTER -->
<footer class="footer">
    <div class="footer-content">
        <div>
            <a href="index.php" class="logo footer-logo">
                Sembako<span>-Kita</span>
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
            <a href="login.php">Masuk</a>
            <a href="riwayat-pesanan.php">Riwayat Pesanan</a>
        </div>

        <div>
            <h3>Bantuan</h3>
            <p>Informasi pengiriman</p>
            <p>Kebijakan pengembalian</p>
        </div>
    </div>

    <div class="footer-bottom">
        &copy; <?= date('Y') ?> Sembako-Kita. Semua hak dilindungi.
    </div>
</footer>

<script src="js/script.js"></script>

<!-- SCRIPT DROPDOWN LOGIN -->
<script>
function toggleLoginMenu() {
    const menu = document.getElementById("loginMenu");
    const button = document.querySelector(".login-dropdown .login-link");

    if (!menu) return;

    menu.classList.toggle("show");

    if (button) {
        button.setAttribute(
            "aria-expanded",
            menu.classList.contains("show") ? "true" : "false"
        );
    }
}

document.addEventListener("click", function(event) {
    const dropdown = document.querySelector(".login-dropdown");
    const menu = document.getElementById("loginMenu");
    const button = document.querySelector(".login-dropdown .login-link");

    if (dropdown && menu && !dropdown.contains(event.target)) {
        menu.classList.remove("show");

        if (button) {
            button.setAttribute("aria-expanded", "false");
        }
    }
});
</script>

</body>
</html>
