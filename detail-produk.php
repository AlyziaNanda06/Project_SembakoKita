<?php
session_start();
require_once __DIR__ . '/koneksi.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($teks) {
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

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

    // Gunakan foto yang sudah tersedia di folder uploads/produk.
    // Tambahkan pasangan nama produk dan nama file di bawah jika ada foto baru.
    $pemetaanGambar = [
        'rinso' => 'uploads/produk/rinso.jpg',
        'roma' => 'uploads/produk/roma-kelapa.jpg',
        'mamy' => 'uploads/produk/mamypoko.jpg',
        'pepsodent' => 'uploads/produk/pepsodent.jpg',
    ];

    $namaProdukLower = strtolower($produk['name']);
    foreach ($pemetaanGambar as $kataKunci => $lokasiGambar) {
        if (strpos($namaProdukLower, $kataKunci) !== false && is_file(__DIR__ . '/' . $lokasiGambar)) {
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
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f8fc; color: #173b53; font-family: Arial, sans-serif; }
        .detail-page { width: min(1120px, calc(100% - 40px)); margin: 42px auto 70px; }
        .detail-card {
            display: grid; grid-template-columns: minmax(280px, .95fr) 1.15fr; gap: 34px;
            padding: 28px; background: #fff; border: 1px solid #e4edf3;
            border-radius: 24px; box-shadow: 0 12px 35px rgba(25, 73, 103, .07);
        }
        .detail-photo {
            min-height: 420px; display: flex; align-items: center; justify-content: center;
            padding: 24px; background: linear-gradient(145deg, #eef8ff, #dceffc);
            border-radius: 18px; overflow: hidden;
        }
        .detail-photo img { width: 100%; height: 370px; object-fit: contain; display: block; }
        .detail-placeholder {
            width: 150px; height: 150px; display: grid; place-items: center;
            border-radius: 28px; background: #fff; color: #1596c5; font-size: 76px;
        }
        .detail-category {
            display: inline-block; padding: 8px 13px; border-radius: 30px;
            background: #e9f6fd; color: #0786b5; font-size: 12px; font-weight: 700;
            letter-spacing: .5px; text-transform: uppercase;
        }
        .detail-info h1 { margin: 14px 0 8px; color: #173b53; font-size: clamp(27px, 3vw, 38px); line-height: 1.2; }
        .detail-sku { color: #8193a0; font-size: 14px; }
        .detail-price { margin: 22px 0; color: #078fbd; font-size: 30px; font-weight: 800; }
        .detail-price del { display: block; margin-bottom: 6px; color: #98a6b0; font-size: 16px; font-weight: 400; }
        .detail-stock { margin: 0 0 22px; color: #617989; }
        .detail-stock strong { color: #173b53; }
        .detail-info h3 { margin: 22px 0 8px; font-size: 16px; }
        .detail-description { color: #6c7f8c; line-height: 1.8; white-space: pre-line; }
        .detail-quantity { display: block; margin: 22px 0 9px; font-size: 14px; font-weight: 700; }
        .detail-quantity-input {
            width: 130px; padding: 13px 14px; border: 1px solid #dce7ee;
            border-radius: 10px; font-size: 16px; color: #173b53; background: #fbfdff;
        }
        .detail-submit {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            margin-top: 16px; padding: 15px 24px; border: 0; border-radius: 12px;
            background: linear-gradient(100deg, #0789bd, #08afd0); color: #fff;
            font-weight: 700; font-size: 15px; cursor: pointer;
            box-shadow: 0 8px 18px rgba(0, 145, 190, .18);
        }
        .detail-submit:hover { filter: brightness(.96); transform: translateY(-1px); }
        .detail-back, .detail-empty a {
            display: inline-block; margin-top: 22px; color: #0789b8; font-weight: 700;
            text-decoration: none;
        }
        .detail-back:hover { text-decoration: underline; }
        .detail-empty {
            padding: 55px 25px; background: #fff; border: 1px solid #e4edf3;
            border-radius: 22px; text-align: center; box-shadow: 0 12px 35px rgba(25,73,103,.06);
        }
        .detail-empty h1 { margin-top: 0; }
        .detail-footer { padding: 24px; text-align: center; background: #dff1fb; color: #557487; font-size: 13px; }
        @media (max-width: 760px) {
            .detail-page { width: min(100% - 24px, 560px); margin: 24px auto 45px; }
            .detail-card { grid-template-columns: 1fr; gap: 22px; padding: 17px; border-radius: 18px; }
            .detail-photo { min-height: 260px; }
            .detail-photo img { height: 230px; }
            .detail-info h1 { font-size: 27px; }
            .detail-submit { width: 100%; }
        }
    </style>
</head>
<body>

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
            <h1>Produk Tidak Ditemukan</h1>
            <p>Produk tidak tersedia atau sudah tidak aktif.</p>
            <a href="produk.php">Kembali ke Produk</a>
        </section>
    <?php else: ?>
        <section class="detail-card">
            <div class="detail-photo">
                <?php if ($gambarProduk !== ''): ?>
                    <img src="<?= e($gambarProduk) ?>" alt="<?= e($produk['name']) ?>">
                <?php else: ?>
                    <div class="detail-placeholder" aria-label="Foto produk belum tersedia">🛍️</div>
                <?php endif; ?>
            </div>

            <div class="detail-info">
                <span class="detail-category"><?= e($produk['category_name'] ?? 'Produk') ?></span>
                <h1><?= e($produk['name']) ?></h1>
                <?php if (!empty($produk['sku'])): ?>
                    <p class="detail-sku">Kode Produk: <?= e($produk['sku']) ?></p>
                <?php endif; ?>

                <div class="detail-price">
                    <?php if ($adaDiskon): ?><del><?= rupiah($hargaNormal) ?></del><?php endif; ?>
                    <?= rupiah($harga) ?>
                </div>

                <p class="detail-stock">Stok tersedia: <strong><?= (int) $produk['stock'] ?></strong></p>
                <h3>Deskripsi Produk</h3>
                <p class="detail-description"><?= !empty($produk['description']) ? e($produk['description']) : 'Belum ada deskripsi untuk produk ini.' ?></p>

                <?php if ((int) $produk['stock'] > 0): ?>
                    <form action="keranjang.php" method="POST" class="add-cart-form">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="aksi" value="tambah">
                        <input type="hidden" name="product_id" value="<?= (int) $produk['id'] ?>">

                        <label for="jumlah" class="detail-quantity">Jumlah Pembelian</label>
                        <input type="number" id="jumlah" name="jumlah" class="detail-quantity-input"
                               value="1" min="1" max="<?= (int) $produk['stock'] ?>" required>
                        <br>
                        <button type="submit" class="detail-submit">🛒 Tambah ke Keranjang</button>
                    </form>
                <?php else: ?>
                    <p><strong>Maaf, produk ini sedang habis.</strong></p>
                <?php endif; ?>

                <a href="produk.php" class="detail-back">← Kembali ke Daftar Produk</a>
            </div>
        </section>
    <?php endif; ?>
</main>

<footer class="detail-footer">
    © <?= date('Y') ?> SembakoKita. Semua hak dilindungi.
</footer>
</body>
</html>
