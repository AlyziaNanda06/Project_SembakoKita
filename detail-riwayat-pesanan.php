<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . '/koneksi.php';

// Cek login pelanggan
if (!isset($_SESSION['user_id']) || isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

// Validasi ID pesanan
$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$order_id || $order_id < 1) {
    header("Location: riwayat-pesanan.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

// Fungsi keamanan output
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Format rupiah
function rupiah($angka) {
    return 'Rp' . number_format((float) $angka, 0, ',', '.');
}

// Format status pesanan
function statusPesanan($status) {
    $status = strtolower((string) $status);

    $daftar = [
        'pending' => 'Menunggu Konfirmasi',
        'diproses' => 'Diproses',
        'dikirim' => 'Dikirim',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $daftar[$status] ?? ucfirst($status);
}

// Format status pembayaran
function statusPembayaran($status) {
    $status = strtolower((string) $status);

    $daftar = [
        'belum_bayar' => 'Belum Bayar',
        'sudah_bayar' => 'Sudah Bayar',
        'menunggu_verifikasi' => 'Menunggu Verifikasi',
        'gagal' => 'Gagal'
    ];

    return $daftar[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

// Ambil data pesanan milik pelanggan yang sedang login
$sql_order = "
    SELECT
        o.id,
        o.invoice_number,
        o.total_price,
        o.shipping_cost,
        o.grand_total,
        o.status,
        o.payment_status,
        o.receiver_name,
        o.receiver_phone,
        o.shipping_address,
        o.created_at,
        (
            SELECT p.method
            FROM payments p
            WHERE p.order_id = o.id
            ORDER BY p.id DESC
            LIMIT 1
        ) AS payment_method
    FROM orders o
    WHERE o.id = ? AND o.user_id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sql_order);

if (!$stmt) {
    die("Terjadi kesalahan saat mengambil data pesanan.");
}

mysqli_stmt_bind_param($stmt, "ii", $order_id, $user_id);
mysqli_stmt_execute($stmt);

$result_order = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($result_order);

mysqli_stmt_close($stmt);

// Pesanan tidak ditemukan atau bukan milik pelanggan
if (!$order) {
    http_response_code(404);
    $pesanan_tidak_ditemukan = true;
} else {
    $pesanan_tidak_ditemukan = false;
}

// Ambil detail produk pesanan
$items = [];

if (!$pesanan_tidak_ditemukan) {
    $sql_items = "
        SELECT
            oi.id,
            oi.product_id,
            oi.quantity,
            oi.price,
            oi.subtotal,
            p.name AS product_name,
            p.sku,
            (
                SELECT pi.image
                FROM product_images pi
                WHERE pi.product_id = p.id
                ORDER BY pi.is_primary DESC, pi.id ASC
                LIMIT 1
            ) AS product_image
        FROM order_items oi
        LEFT JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = ?
        ORDER BY oi.id ASC
    ";

    $stmt_items = mysqli_prepare($conn, $sql_items);

    if (!$stmt_items) {
        die("Terjadi kesalahan saat mengambil detail produk.");
    }

    mysqli_stmt_bind_param($stmt_items, "i", $order_id);
    mysqli_stmt_execute($stmt_items);

    $result_items = mysqli_stmt_get_result($stmt_items);

    while ($row = mysqli_fetch_assoc($result_items)) {
        $items[] = $row;
    }

    mysqli_stmt_close($stmt_items);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan - Sembako-Kita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: #f5f8fb;
            color: #173b59;
            font-family: 'Nunito Sans', 'Segoe UI', sans-serif;
        }

        .detail-container {
            width: min(950px, 92%);
            margin: 38px auto 70px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 22px;
            padding: 11px 17px;
            border: 1px solid #d8edf6;
            border-radius: 12px;
            background: #e8f6fc;
            color: #087eae;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            transition: .2s ease;
        }
        .back-link:hover {
            background: #087eae;
            color: #fff;
            transform: translateX(-3px);
        }

        .detail-card, .empty-box {
            background: #fff;
            border: 1px solid #e7eef3;
            border-radius: 20px;
            padding: 27px;
            margin-bottom: 20px;
            box-shadow: 0 8px 25px rgba(20, 65, 95, .05);
        }

        .detail-card h2, .empty-box h2 {
            margin: 0 0 20px;
            color: #173b59;
            font-size: 19px;
            font-weight: 900;
        }

        .invoice {
            color: #0787b8;
            font-size: 20px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .order-date {
            margin: 8px 0 20px;
            color: #80919d;
            font-size: 13px;
            font-weight: 600;
        }

        .info-row, .total-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding: 13px 0;
            border-bottom: 1px solid #edf2f6;
            font-size: 14px;
        }
        .info-row:last-child, .total-row:last-child { border-bottom: 0; }
        .info-label { color: #81919d; font-weight: 600; }
        .info-value {
            max-width: 62%;
            color: #173b59;
            font-weight: 800;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-flex;
            align-items: center;
            padding: 7px 13px;
            border-radius: 30px;
            background: #fff4d6;
            color: #946600;
            font-size: 12px;
            font-weight: 900;
            white-space: normal;
        }

        .product-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 0;
            border-bottom: 1px solid #edf2f6;
        }
        .product-item:last-child { border-bottom: 0; }
        .product-image, .product-placeholder {
            width: 76px;
            height: 76px;
            flex: 0 0 76px;
            border-radius: 13px;
            background: #f0f7fb;
            object-fit: contain;
        }
        .product-placeholder {
            display: grid;
            place-items: center;
            font-size: 27px;
        }
        .product-info { flex: 1; min-width: 0; }
        .product-info h3 {
            margin: 0 0 6px;
            color: #173b59;
            font-size: 15px;
            font-weight: 900;
        }
        .product-info p {
            margin: 4px 0;
            color: #82929e;
            font-size: 12px;
        }
        .product-subtotal {
            color: #087eae;
            font-size: 14px;
            font-weight: 900;
            text-align: right;
        }

        .total-row { color: #718592; }
        .total-row strong { color: #173b59; }
        .grand-total {
            margin-top: 8px;
            padding-top: 19px;
            border-top: 2px solid #e8eff4;
            border-bottom: 0;
            color: #173b59;
            font-size: 16px;
            font-weight: 900;
        }
        .grand-total span:last-child {
            color: #0787b8;
            font-size: 21px;
        }

        .empty-box { text-align: center; padding: 48px 25px; }
        .empty-box p { color: #7d8f9b; line-height: 1.7; }
        .btn-back {
            display: inline-flex;
            justify-content: center;
            margin-top: 12px;
            padding: 12px 22px;
            border-radius: 12px;
            background: linear-gradient(120deg, #0878bd, #08a9d8);
            color: #fff;
            text-decoration: none;
            font-weight: 900;
        }

        @media (max-width: 600px) {
            .detail-container { width: 94%; margin: 24px auto 45px; }
            .detail-card { padding: 19px; border-radius: 16px; }
            .info-row { gap: 10px; }
            .info-value { max-width: 58%; }
            .product-item { flex-wrap: wrap; }
            .product-subtotal { width: 100%; text-align: left; padding-left: 92px; }
        }

/* =========================================
   DETAIL PESANAN - PERAPIAN LAYOUT
========================================= */

/* Kartu menggunakan susunan vertikal */
.detail-container > .detail-card {
    display: block;
    width: 100%;
    padding: 25px 28px;
    margin-bottom: 18px;
}

/* Judul setiap kartu */
.detail-container > .detail-card h2 {
    display: block;
    width: 100%;
    margin: 0 0 16px;
    font-size: 19px;
    line-height: 1.4;
}

/* Invoice dan tanggal */
.detail-container > .detail-card:first-of-type .invoice {
    display: block;
    margin: 0 0 5px;
    font-size: 19px;
}

.detail-container > .detail-card:first-of-type .order-date {
    display: block;
    margin: 0 0 14px;
}

/* Baris informasi dibuat satu per satu */
.detail-container .info-row {
    display: flex;
    width: 100%;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 12px 0;
    border-bottom: 1px solid #edf2f6;
}

.detail-container .info-label {
    flex: 0 0 35%;
}

.detail-container .info-value {
    flex: 1;
    max-width: 65%;
    text-align: right;
    line-height: 1.6;
}

/* Status lebih ringkas */
.detail-container .status {
    padding: 7px 12px;
    border-radius: 30px;
}

/* Produk */
.detail-container .product-item {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px 0;
}

.detail-container .product-image,
.detail-container .product-placeholder {
    width: 72px;
    height: 72px;
    flex: 0 0 72px;
}

/* Rincian pembayaran */
.detail-container .total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 0;
}

.detail-container .grand-total {
    margin-top: 8px;
    padding-top: 17px;
}

/* Tampilan HP */
@media (max-width: 600px) {
    .detail-container > .detail-card {
        padding: 19px;
    }

    .detail-container .info-row {
        align-items: flex-start;
        gap: 10px;
    }

    .detail-container .info-label {
        flex-basis: 38%;
    }

    .detail-container .info-value {
        max-width: 62%;
    }
}

    </style>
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
                <a href="keranjang.php" class="sk-icon-link">🛒 <span>Keranjang</span></a>
                <span class="sk-user-greeting">Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?></span>
                <a href="riwayat-pesanan.php" class="sk-account-link">Pesanan</a>
                <form action="logout.php" method="POST" class="sk-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
                    <button type="submit">Keluar</button>
                </form>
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


<div class="detail-container">

    <a href="riwayat-pesanan.php" class="back-link">
        &larr; Kembali ke Riwayat Pesanan
    </a>

    <?php if ($pesanan_tidak_ditemukan): ?>

        <div class="empty-box">
            <h2>Pesanan Tidak Ditemukan</h2>
            <p>Pesanan tidak tersedia atau kamu tidak memiliki akses ke pesanan ini.</p>
            <a href="riwayat-pesanan.php" class="btn-back">
                Kembali ke Riwayat
            </a>
        </div>

    <?php else: ?>

        <div class="detail-card">
            <h2>Detail Pesanan</h2>

            <div class="invoice">
                <?= e($order['invoice_number']) ?>
            </div>

            <p class="order-date">
                Tanggal Pesanan:
                <?= e(date('d-m-Y H:i', strtotime($order['created_at']))) ?>
            </p>

            <div class="info-row">
                <span class="info-label">Status Pesanan</span>
                <span class="info-value">
                    <span class="status">
                        <?= e(statusPesanan($order['status'])) ?>
                    </span>
                </span>
            </div>

            <div class="info-row">
                <span class="info-label">Status Pembayaran</span>
                <span class="info-value">
                    <span class="status">
                        <?= e(statusPembayaran($order['payment_status'])) ?>
                    </span>
                </span>
            </div>

            <div class="info-row">
                <span class="info-label">Metode Pembayaran</span>
                <span class="info-value">
                    <?= e($order['payment_method'] ?: '-') ?>
                </span>
            </div>
        </div>

        <div class="detail-card">
            <h2>Informasi Penerima</h2>

            <div class="info-row">
                <span class="info-label">Nama Penerima</span>
                <span class="info-value">
                    <?= e($order['receiver_name']) ?>
                </span>
            </div>

            <div class="info-row">
                <span class="info-label">Nomor Telepon</span>
                <span class="info-value">
                    <?= e($order['receiver_phone']) ?>
                </span>
            </div>

            <div class="info-row">
                <span class="info-label">Alamat Pengiriman</span>
                <span class="info-value">
                    <?= nl2br(e($order['shipping_address'])) ?>
                </span>
            </div>
        </div>

        <div class="detail-card">
            <h2>Produk yang Dipesan</h2>

            <?php if (empty($items)): ?>

                <p>Belum ada detail produk untuk pesanan ini.</p>

            <?php else: ?>

                <?php foreach ($items as $item): ?>

                    <div class="product-item">

                        <?php if (!empty($item['product_image'])): ?>
                            <img
                                src="<?= e($item['product_image']) ?>"
                                alt="<?= e($item['product_name'] ?? 'Produk') ?>"
                                class="product-image"
                            >
                        <?php else: ?>
                            <div class="product-placeholder">🛒</div>
                        <?php endif; ?>

                        <div class="product-info">
                            <h3>
                                <?= e($item['product_name'] ?? 'Produk tidak tersedia') ?>
                            </h3>

                            <p>
                                SKU: <?= e($item['sku'] ?? '-') ?>
                            </p>

                            <p>
                                <?= (int) $item['quantity'] ?> x
                                <?= rupiah($item['price']) ?>
                            </p>
                        </div>

                        <div class="product-subtotal">
                            <?= rupiah($item['subtotal']) ?>
                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>
        </div>

        <div class="detail-card">
            <h2>Rincian Pembayaran</h2>

            <div class="total-row">
                <span>Total Produk</span>
                <strong><?= rupiah($order['total_price']) ?></strong>
            </div>

            <div class="total-row">
                <span>Ongkos Kirim</span>
                <strong><?= rupiah($order['shipping_cost']) ?></strong>
            </div>

            <div class="total-row grand-total">
                <span>Total Pembayaran</span>
                <span><?= rupiah($order['grand_total']) ?></span>
            </div>
        </div>

    <?php endif; ?>

</div>

</body>
</html>