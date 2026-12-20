<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once "koneksi.php";

$sqlKategori = "SELECT id, name, slug, image
                FROM categories
                WHERE status = 1
                ORDER BY name ASC";
$resultKategori = mysqli_query($conn, $sqlKategori);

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
              LEFT JOIN categories c ON p.category_id = c.id
              LEFT JOIN product_images pi
                ON p.id = pi.product_id AND pi.is_primary = 1
              WHERE p.status = 'active'
              ORDER BY p.created_at DESC
              LIMIT 8";
$resultProduk = mysqli_query($conn, $sqlProduk);

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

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
    <link rel="stylesheet" href="css/home-premium.css">
</head>
<body class="sk-home">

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
                <a href="keranjang.php" class="sk-icon-link" aria-label="Keranjang">🛒 <span>Keranjang</span></a>
                <?php if (isset($_SESSION['admin_id'])): ?>
                    <span class="sk-user-greeting">Halo, Administrator</span>
                <?php elseif (isset($_SESSION['user_id'])): ?>
                    <span class="sk-user-greeting">Halo, <?= e($_SESSION['user_name'] ?? 'Pengguna') ?></span>
                    <a href="riwayat-pesanan.php" class="sk-account-link">Pesanan</a>
                    <form action="logout.php" method="POST" class="sk-logout-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                        <button type="submit">Keluar</button>
                    </form>
                <?php else: ?>
                    <div class="sk-login-wrap">
                        <button type="button" class="sk-login-button" onclick="toggleLoginMenu()" aria-expanded="false" aria-controls="skLoginMenu">Masuk / Daftar ▾</button>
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
            <a class="active" href="index.php">⌂ Beranda</a>
            <a href="produk.php">▣ Produk</a>
            <a href="produk.php">▦ Kategori</a>
            <a href="#keunggulan">✦ Tentang Kami</a>
        </div>
    </nav>
</header>

<main>
    <section class="hp-hero-wrap">
        <div class="hp-hero">
            <div class="hp-hero-content">
                <span class="hp-kicker"><span class="hp-kicker-dot"></span> BELANJA HARIAN LEBIH PRAKTIS</span>
                <h1>Semua kebutuhan rumah,<br><em>lebih mudah</em> dalam satu tempat.</h1>
                <p>Dari bahan pokok hingga kebutuhan rumah tangga, temukan pilihan produk harian dengan harga yang jelas dan proses belanja yang praktis.</p>
                <div class="hp-hero-actions">
                    <a href="produk.php" class="hp-btn-primary">Mulai Belanja <span>→</span></a>
                    <a href="#kategori" class="hp-btn-secondary">Jelajahi Kategori</a>
                </div>
                <div class="hp-trust-row">
                    <span>✓ Pilihan kebutuhan lengkap</span>
                    <span>✓ Harga dan stok transparan</span>
                </div>
            </div>
            
<div class="hp-hero-visual">
    <div class="hp-hero-photo-main">
        <img src="uploads/kategori/kategori-bahan-pokok-utama.jpeg"
             alt="Bahan pokok SembakoKita">
    </div>

    <div class="hp-hero-product hp-product-one">
        <img src="uploads/kategori/kategori-minuman.jpeg" alt="Minuman">
    </div>

    <div class="hp-hero-product hp-product-two">
        <img src="uploads/produk/rinso.jpg" alt="Rinso">
    </div>

    <div class="hp-hero-product hp-product-three">
        <img src="uploads/produk/roma-kelapa.jpg" alt="Biskuit Roma">
    </div>
</div>

    </section>

    <section class="hp-section" id="kategori">
        <div class="hp-section-heading">
            <div>
                <span class="hp-eyebrow">PILIH SESUAI KEBUTUHAN</span>
                <h2>Belanja berdasarkan kategori</h2>
                <p>Temukan kebutuhanmu dengan lebih cepat.</p>
            </div>
            <a href="produk.php" class="hp-view-all">Lihat semua kategori <span>→</span></a>
        </div>

        <div class="hp-category-grid">
            <?php if ($resultKategori && mysqli_num_rows($resultKategori) > 0): ?>
                <a href="produk.php" class="hp-category-card">
    <div class="hp-category-photo">
        <img src="uploads/kategori/semua-produk.png"
             alt="Semua Produk SembakoKita"
             loading="lazy">
        <span class="hp-category-go">↗</span>
    </div>
    <div class="hp-category-label">
        <h3>Semua Produk</h3>
        <span>Jelajahi</span>
    </div>
</a>
                <?php while ($kategori = mysqli_fetch_assoc($resultKategori)): ?>
                    <a href="kategori.php?slug=<?= urlencode($kategori['slug']) ?>" class="hp-category-card">
                        <div class="hp-category-photo">
                            <?php if (!empty($kategori['image'])): ?>
                                <img src="<?= e($kategori['image']) ?>" alt="<?= e($kategori['name']) ?>" loading="lazy"
                                     onerror="this.style.display='none'; this.nextElementSibling.style.display='grid';">
                            <?php endif; ?>
                            <span class="hp-category-fallback" <?= !empty($kategori['image']) ? 'style="display:none"' : '' ?>>🛍️</span>
                            <span class="hp-category-go">↗</span>
                        </div>
                        <div class="hp-category-label">
                            <h3><?= e($kategori['name']) ?></h3>
                            <span>Jelajahi</span>
                        </div>
                    </a>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="sk-empty-message">Kategori belum tersedia.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="hp-products-section">
        <div class="hp-section-heading">
            <div>
                <span class="hp-eyebrow">PILIHAN UNTUKMU</span>
                <h2>Produk pilihan hari ini</h2>
                <p>Lengkapi kebutuhan rumah dengan produk favorit.</p>
            </div>
            <a href="produk.php" class="hp-view-all">Lihat semua produk <span>→</span></a>
        </div>

        <div class="hp-product-grid">
            <?php if ($resultProduk && mysqli_num_rows($resultProduk) > 0): ?>
                <?php while ($produk = mysqli_fetch_assoc($resultProduk)): ?>
                    <?php
                    $punyaDiskon = $produk['discount_price'] !== null
                        && (float)$produk['discount_price'] > 0
                        && (float)$produk['discount_price'] < (float)$produk['price'];
                    $hargaTampil = $punyaDiskon ? $produk['discount_price'] : $produk['price'];
                    $persenDiskon = $punyaDiskon
                        ? round((1 - ((float)$produk['discount_price'] / (float)$produk['price'])) * 100)
                        : 0;
                    ?>
                    <article class="hp-product-card">
                        <a href="detail-produk.php?id=<?= (int)$produk['id'] ?>" class="hp-product-photo">
                            <?php if (!empty($produk['foto'])): ?>
                                <img src="<?= e($produk['foto']) ?>" alt="<?= e($produk['name']) ?>" loading="lazy"
                                     onerror="this.style.display='none'; this.nextElementSibling.style.display='grid';">
                            <?php endif; ?>
                            <span class="hp-product-fallback" <?= !empty($produk['foto']) ? 'style="display:none"' : '' ?>>🛍️</span>
                            <?php if ($punyaDiskon): ?>
                                <span class="hp-discount">HEMAT <?= $persenDiskon ?>%</span>
                            <?php endif; ?>
                            <span class="hp-quick-view">Lihat detail ↗</span>
                        </a>
                        <div class="hp-product-info">
                            <span class="hp-product-category"><?= e($produk['nama_kategori'] ?? 'Produk') ?></span>
                            <h3><a href="detail-produk.php?id=<?= (int)$produk['id'] ?>"><?= e($produk['name']) ?></a></h3>
                            <div class="hp-price-row">
                                <strong><?= rupiah($hargaTampil) ?></strong>
                                <?php if ($punyaDiskon): ?><del><?= rupiah($produk['price']) ?></del><?php endif; ?>
                            </div>
                            <div class="hp-product-bottom">
                                <span class="<?= (int)$produk['stock'] > 0 ? 'hp-stock-ok' : 'hp-stock-empty' ?>">
                                    <i></i><?= (int)$produk['stock'] > 0 ? 'Stok: ' . (int)$produk['stock'] : 'Stok habis' ?>
                                </span>
                                <a href="detail-produk.php?id=<?= (int)$produk['id'] ?>" class="hp-product-link" aria-label="Lihat <?= e($produk['name']) ?>">→</a>
                            </div>
                        </div>
                    </article>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="sk-empty-message">Belum ada produk aktif yang dapat ditampilkan.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="hp-benefits" id="keunggulan">
        <div class="hp-benefit-intro">
            <span class="hp-eyebrow">KENAPA SEMBAKOKITA?</span>
            <h2>Belanja kebutuhan harian jadi lebih nyaman.</h2>
        </div>
        <div class="hp-benefit-item"><span>🛍️</span><div><h3>Praktis</h3><p>Temukan berbagai kebutuhan dalam satu tempat.</p></div></div>
        <div class="hp-benefit-item"><span>🏷️</span><div><h3>Informasi Jelas</h3><p>Periksa harga dan ketersediaan sebelum membeli.</p></div></div>
        <div class="hp-benefit-item"><span>🏡</span><div><h3>Untuk Keluarga</h3><p>Pilihan kebutuhan untuk menemani aktivitas harian.</p></div></div>
    </section>
</main>

<footer class="sk-footer hp-footer">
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
            <h3>Akun & Bantuan</h3>
            <a href="login.php">Masuk Pelanggan</a>
            <a href="register.php">Daftar Akun</a>
            <a href="admin/login.php">Masuk Admin</a>
        </div>
    </div>
    <div class="sk-footer-bottom">&copy; <?= date('Y') ?> SembakoKita. Semua hak dilindungi.</div>
</footer>

<script>
function toggleLoginMenu() {
    const menu = document.getElementById('skLoginMenu');
    const button = document.querySelector('.sk-login-button');
    if (!menu || !button) return;
    menu.classList.toggle('show');
    button.setAttribute('aria-expanded', menu.classList.contains('show') ? 'true' : 'false');
}
document.addEventListener('click', function(event) {
    const wrap = document.querySelector('.sk-login-wrap');
    const menu = document.getElementById('skLoginMenu');
    const button = document.querySelector('.sk-login-button');
    if (wrap && menu && !wrap.contains(event.target)) {
        menu.classList.remove('show');
        if (button) button.setAttribute('aria-expanded', 'false');
    }
});
</script>
</body>
</html>
