
<?php
session_start();
require_once "koneksi.php";

// Keranjang hanya bisa digunakan setelah login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Membuat token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}

function kembaliKeKeranjang() {
    header("Location: keranjang.php");
    exit;
}

function pesan($teks) {
    $_SESSION['cart_message'] = $teks;
}

// Mengambil keranjang pelanggan
$stmt = mysqli_prepare(
    $conn,
    "SELECT id FROM carts WHERE user_id = ? ORDER BY id DESC LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $userId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$cart = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

$cartId = $cart ? (int)$cart['id'] : 0;

// Memproses semua aksi POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Memeriksa token keamanan
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        exit("Permintaan tidak valid. Silakan muat ulang halaman.");
    }

    // 1. Tambah produk
    if (isset($_POST['product_id'])) {

        $productId = filter_var(
            $_POST['product_id'],
            FILTER_VALIDATE_INT
        );

        $quantity = filter_var(
            $_POST['quantity'] ?? 1,
            FILTER_VALIDATE_INT
        );

        if (!$productId || !$quantity || $quantity < 1) {
            pesan("Produk atau jumlah pembelian tidak valid.");
            kembaliKeKeranjang();
        }

        // Mengambil produk dan harga yang berlaku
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

        mysqli_stmt_bind_param($stmt, "i", $productId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $produk = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$produk) {
            pesan("Produk tidak ditemukan atau sudah tidak tersedia.");
            kembaliKeKeranjang();
        }

        if ($quantity > (int)$produk['stock']) {
            pesan("Jumlah pembelian melebihi stok yang tersedia.");
            kembaliKeKeranjang();
        }

        // Membuat keranjang jika belum ada
        if (!$cartId) {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO carts (user_id) VALUES (?)"
            );

            mysqli_stmt_bind_param($stmt, "i", $userId);
            mysqli_stmt_execute($stmt);
            $cartId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
        }

        // Memeriksa apakah produk sudah ada di keranjang
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, quantity
             FROM cart_items
             WHERE cart_id = ? AND product_id = ?
             LIMIT 1"
        );

        mysqli_stmt_bind_param($stmt, "ii", $cartId, $productId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $itemLama = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        $jumlahBaru = $quantity;

        if ($itemLama) {
            $jumlahBaru += (int)$itemLama['quantity'];
        }

        if ($jumlahBaru > (int)$produk['stock']) {
            pesan("Total produk di keranjang melebihi stok yang tersedia.");
            kembaliKeKeranjang();
        }

        $harga = (float)$produk['current_price'];

        if ($itemLama) {
            $itemId = (int)$itemLama['id'];

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE cart_items
                 SET quantity = ?, price = ?
                 WHERE id = ? AND cart_id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "idii",
                $jumlahBaru,
                $harga,
                $itemId,
                $cartId
            );
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO cart_items
                 (cart_id, product_id, quantity, price)
                 VALUES (?, ?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "iiid",
                $cartId,
                $productId,
                $quantity,
                $harga
            );
        }

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        pesan("Produk berhasil ditambahkan ke keranjang.");
        kembaliKeKeranjang();
    }

    // Keranjang harus sudah tersedia untuk aksi berikutnya
    if (!$cartId) {
        pesan("Keranjang masih kosong.");
        kembaliKeKeranjang();
    }

    // 2. Mengubah jumlah produk
    if (($_POST['action'] ?? '') === 'update') {

        $itemId = filter_var(
            $_POST['item_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        $quantity = filter_var(
            $_POST['quantity'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if (!$itemId || !$quantity || $quantity < 1) {
            pesan("Jumlah produk tidak valid.");
            kembaliKeKeranjang();
        }

        // Memeriksa stok dan kepemilikan barang
        $stmt = mysqli_prepare(
            $conn,
            "SELECT ci.id, p.stock
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.id = ?
             AND ci.cart_id = ?
             AND p.status = 'active'
             LIMIT 1"
        );

        mysqli_stmt_bind_param($stmt, "ii", $itemId, $cartId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $item = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if (!$item) {
            pesan("Produk tidak ditemukan.");
            kembaliKeKeranjang();
        }

        if ($quantity > (int)$item['stock']) {
            pesan("Jumlah melebihi stok yang tersedia.");
            kembaliKeKeranjang();
        }

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE cart_items
             SET quantity = ?
             WHERE id = ? AND cart_id = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "iii",
            $quantity,
            $itemId,
            $cartId
        );

        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        pesan("Jumlah produk berhasil diperbarui.");
        kembaliKeKeranjang();
    }

    // 3. Menghapus produk
    if (($_POST['action'] ?? '') === 'delete') {

        $itemId = filter_var(
            $_POST['item_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if (!$itemId) {
            pesan("Produk tidak valid.");
            kembaliKeKeranjang();
        }

        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM cart_items
             WHERE id = ? AND cart_id = ?"
        );

        mysqli_stmt_bind_param($stmt, "ii", $itemId, $cartId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        pesan("Produk berhasil dihapus dari keranjang.");
        kembaliKeKeranjang();
    }
}

// Mengambil pesan
$message = $_SESSION['cart_message'] ?? '';
unset($_SESSION['cart_message']);

// Mengambil isi keranjang
$items = [];
$total = 0;

if ($cartId) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            ci.id AS item_id,
            ci.quantity,
            ci.price AS cart_price,
            p.id AS product_id,
            p.name,
            p.stock,
            p.status,
            p.price,
            p.discount_price,
            CASE
                WHEN p.discount_price IS NOT NULL
                AND p.discount_price > 0
                AND p.discount_price < p.price
                THEN p.discount_price
                ELSE p.price
            END AS current_price
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         WHERE ci.cart_id = ?
         ORDER BY ci.id DESC"
    );

    mysqli_stmt_bind_param($stmt, "i", $cartId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $row['subtotal'] = (float)$row['current_price']
            * (int)$row['quantity'];

        $total += $row['subtotal'];
        $items[] = $row;
    }

    mysqli_stmt_close($stmt);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Keranjang Belanja | Sembako-Kita</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        body {
            background: #f5fafa;
            color: #263b3b;
        }

        .cart-page {
            max-width: 1050px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .cart-title {
            margin-bottom: 25px;
        }

        .cart-card {
            background: white;
            border-radius: 14px;
            padding: 22px;
            margin-bottom: 18px;
            box-shadow: 0 3px 14px #00000008;
        }

        .cart-item {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 18px;
            align-items: center;
            padding: 18px 0;
            border-bottom: 1px solid #edf0f0;
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .cart-name {
            font-weight: bold;
            font-size: 17px;
        }

        .cart-price {
            color: #359fa0;
            font-weight: bold;
            margin: 8px 0;
        }

        .cart-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        .cart-actions input {
            width: 75px;
            padding: 9px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .cart-actions button,
        .checkout-btn {
            border: none;
            border-radius: 7px;
            padding: 10px 15px;
            cursor: pointer;
            font-weight: bold;
        }

        .update-btn {
            background: #e6f5f4;
            color: #258b8c;
        }

        .delete-btn {
            background: #fff0ed;
            color: #d45c43;
        }

        .summary {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin: 12px 0;
        }

        .grand-total {
            border-top: 1px solid #ddd;
            padding-top: 16px;
            font-size: 20px;
            font-weight: bold;
            color: #258b8c;
        }

        .checkout-btn {
            display: block;
            text-align: center;
            background: #359fa0;
            color: white;
            text-decoration: none;
            margin-top: 20px;
        }

        .back-link {
            display: inline-block;
            margin-top: 18px;
            color: #258b8c;
            text-decoration: none;
        }

        .message {
            background: #e6f5f4;
            color: #258b8c;
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .empty {
            text-align: center;
            padding: 45px 15px;
        }

        .empty a {
            display: inline-block;
            margin-top: 15px;
            color: #258b8c;
        }

        @media (max-width: 600px) {
            .cart-item {
                grid-template-columns: 1fr;
            }

            .cart-page {
                padding: 0 12px;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">
        <span class="logo-icon">S</span>
        Sembako<span>-Kita</span>
    </a>

    <nav class="nav-menu">
        <a href="index.php">Beranda</a>
        <a href="produk.php">Produk</a>
        <a href="keranjang.php">Keranjang</a>
        <a href="logout.php">Keluar</a>
    </nav>
</header>

<main class="cart-page">

    <h1 class="cart-title">Keranjang Belanja</h1>

    <?php if ($message !== ''): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if (count($items) > 0): ?>

        <section class="cart-card">

            <?php foreach ($items as $item): ?>

                <div class="cart-item">

                    <div>
                        <div class="cart-name">
                            <?= e($item['name']) ?>
                        </div>

                        <div class="cart-price">
                            <?= rupiah($item['current_price']) ?>
                        </div>

                        <div>
                            Subtotal:
                            <strong><?= rupiah($item['subtotal']) ?></strong>
                        </div>

                        <?php if ($item['status'] !== 'active'): ?>
                            <p style="color:#d45c43">
                                Produk sudah tidak tersedia.
                            </p>
                        <?php elseif ((int)$item['stock'] < (int)$item['quantity']): ?>
                            <p style="color:#d45c43">
                                Stok tersisa <?= (int)$item['stock'] ?>.
                                Silakan sesuaikan jumlah.
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="cart-actions">

                        <form method="POST" action="keranjang.php">
                            <input type="hidden" name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>">

                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="item_id"
                                value="<?= (int)$item['item_id'] ?>">

                            <input
                                type="number"
                                name="quantity"
                                min="1"
                                max="<?= (int)$item['stock'] ?>"
                                value="<?= (int)$item['quantity'] ?>"
                                required
                                <?= $item['status'] !== 'active' || (int)$item['stock'] < 1 ? 'disabled' : '' ?>
                            >

                            <button
                                type="submit"
                                class="update-btn"
                                <?= $item['status'] !== 'active' || (int)$item['stock'] < 1 ? 'disabled' : '' ?>
                            >
                                Perbarui
                            </button>
                        </form>

                        <form method="POST" action="keranjang.php"
                            onsubmit="return confirm('Hapus produk ini dari keranjang?')">

                            <input type="hidden" name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>">

                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="item_id"
                                value="<?= (int)$item['item_id'] ?>">

                            <button type="submit" class="delete-btn">
                                Hapus
                            </button>
                        </form>

                    </div>
                </div>

            <?php endforeach; ?>

        </section>

        <section class="cart-card">

            <div class="summary">
                <span>Total Produk</span>
                <strong><?= rupiah($total) ?></strong>
            </div>

            <div class="summary grand-total">
                <span>Total Belanja</span>
                <span><?= rupiah($total) ?></span>
            </div>

            <p style="color:#718181;font-size:13px">
                Ongkos kirim akan dihitung pada halaman checkout.
            </p>

            <?php
            $bisaCheckout = true;

            foreach ($items as $item) {
                if (
                    $item['status'] !== 'active'
                    || (int)$item['stock'] < (int)$item['quantity']
                ) {
                    $bisaCheckout = false;
                    break;
                }
            }
            ?>

            <?php if ($bisaCheckout): ?>
                <a href="checkout.php" class="checkout-btn">
                    Lanjut ke Checkout
                </a>
            <?php else: ?>
                <button class="checkout-btn" disabled
                    style="opacity:.5;cursor:not-allowed">
                    Periksa Kembali Keranjang
                </button>
            <?php endif; ?>

        </section>

    <?php else: ?>

        <section class="cart-card empty">
            <h2>Keranjang Kamu Masih Kosong</h2>
            <p>Yuk, cari kebutuhan sehari-hari di Sembako-Kita.</p>
            <a href="produk.php">Mulai Belanja</a>
        </section>

    <?php endif; ?>

    <a href="produk.php" class="back-link">
        ← Kembali Belanja
    </a>

</main>

</body>
</html>