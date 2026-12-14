
<?php
session_start();
require_once "koneksi.php";

if (empty($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($value) {
    return "Rp " . number_format((float)$value, 0, ',', '.');
}

$userId = (int) $_SESSION['user_id'];
$ongkir = 10000;
$error = "";

// Ambil data pelanggan
$stmtUser = mysqli_prepare(
    $conn,
    "SELECT name, phone, address FROM users WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmtUser, "i", $userId);
mysqli_stmt_execute($stmtUser);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUser));

if (!$user) {
    die("Data pelanggan tidak ditemukan.");
}

// Ambil keranjang pelanggan
$stmtCart = mysqli_prepare(
    $conn,
    "SELECT id FROM carts WHERE user_id = ? ORDER BY id DESC LIMIT 1"
);
mysqli_stmt_bind_param($stmtCart, "i", $userId);
mysqli_stmt_execute($stmtCart);
$cart = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCart));

if (!$cart) {
    header("Location: keranjang.php");
    exit;
}

$cartId = (int) $cart['id'];

// Proses checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiverName = trim($_POST['receiver_name'] ?? '');
    $receiverPhone = trim($_POST['receiver_phone'] ?? '');
    $shippingAddress = trim($_POST['shipping_address'] ?? '');
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } elseif ($receiverName === '' || $receiverPhone === '' || $shippingAddress === '') {
        $error = "Semua data penerima wajib diisi.";
    } elseif (strlen($receiverName) > 100 || strlen($receiverPhone) > 20) {
        $error = "Nama atau nomor telepon terlalu panjang.";
    } else {
        try {
            mysqli_begin_transaction($conn);

            // Ambil ulang isi keranjang dan kunci data produk
            $stmtItems = mysqli_prepare(
                $conn,
                "SELECT
                    ci.id AS cart_item_id,
                    ci.product_id,
                    ci.quantity,
                    p.name,
                    p.price,
                    p.discount_price,
                    p.stock,
                    p.status
                 FROM cart_items ci
                 INNER JOIN products p ON p.id = ci.product_id
                 WHERE ci.cart_id = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmtItems, "i", $cartId);
            mysqli_stmt_execute($stmtItems);
            $resultItems = mysqli_stmt_get_result($stmtItems);

            $items = [];
            $subtotal = 0;

            while ($item = mysqli_fetch_assoc($resultItems)) {
                $quantity = (int) $item['quantity'];
                $stock = (int) $item['stock'];

                if ($item['status'] !== 'active') {
                    throw new Exception(
                        "Produk " . $item['name'] . " sudah tidak tersedia."
                    );
                }

                if ($quantity < 1 || $quantity > $stock) {
                    throw new Exception(
                        "Stok produk " . $item['name'] . " tidak mencukupi."
                    );
                }

                $price = (float) $item['price'];
                $discountPrice = (float) $item['discount_price'];

                if ($discountPrice > 0 && $discountPrice < $price) {
                    $price = $discountPrice;
                }

                $item['final_price'] = $price;
                $item['item_subtotal'] = $price * $quantity;

                $subtotal += $item['item_subtotal'];
                $items[] = $item;
            }

            if (count($items) === 0) {
                throw new Exception("Keranjang kamu masih kosong.");
            }

            $grandTotal = $subtotal + $ongkir;

            // Buat nomor invoice
            $invoice = "SK-" . date("YmdHis") . "-" . random_int(100, 999);

            // Simpan pesanan
            $stmtOrder = mysqli_prepare(
                $conn,
                "INSERT INTO orders
                    (user_id, receiver_name, receiver_phone,
                     shipping_address, invoice_number, total_price,
                     shipping_cost, grand_total, status, payment_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'belum_bayar')"
            );

            mysqli_stmt_bind_param(
                $stmtOrder,
                "issssddd",
                $userId,
                $receiverName,
                $receiverPhone,
                $shippingAddress,
                $invoice,
                $subtotal,
                $ongkir,
                $grandTotal
            );

            mysqli_stmt_execute($stmtOrder);
            $orderId = mysqli_insert_id($conn);

            // Simpan detail pesanan dan kurangi stok
            $stmtOrderItem = mysqli_prepare(
                $conn,
                "INSERT INTO order_items
                    (order_id, product_id, quantity, price, subtotal)
                 VALUES (?, ?, ?, ?, ?)"
            );

            $stmtStock = mysqli_prepare(
                $conn,
                "UPDATE products
                 SET stock = stock - ?
                 WHERE id = ? AND stock >= ?"
            );

            $stmtHistory = mysqli_prepare(
                $conn,
                "INSERT INTO stock_histories
                    (product_id, type, quantity, description)
                 VALUES (?, 'OUT', ?, ?)"
            );

            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $quantity = (int) $item['quantity'];
                $price = (float) $item['final_price'];
                $itemSubtotal = (float) $item['item_subtotal'];

                mysqli_stmt_bind_param(
                    $stmtOrderItem,
                    "iiidd",
                    $orderId,
                    $productId,
                    $quantity,
                    $price,
                    $itemSubtotal
                );
                mysqli_stmt_execute($stmtOrderItem);

                mysqli_stmt_bind_param(
                    $stmtStock,
                    "iii",
                    $quantity,
                    $productId,
                    $quantity
                );
                mysqli_stmt_execute($stmtStock);

                if (mysqli_stmt_affected_rows($stmtStock) !== 1) {
                    throw new Exception(
                        "Stok produk " . $item['name'] . " berubah. Silakan coba lagi."
                    );
                }

                $description = "Penjualan pesanan " . $invoice;

                mysqli_stmt_bind_param(
                    $stmtHistory,
                    "iis",
                    $productId,
                    $quantity,
                    $description
                );
                mysqli_stmt_execute($stmtHistory);
            }

            // Kosongkan keranjang setelah pesanan berhasil dibuat
            $stmtDelete = mysqli_prepare(
                $conn,
                "DELETE FROM cart_items WHERE cart_id = ?"
            );
            mysqli_stmt_bind_param($stmtDelete, "i", $cartId);
            mysqli_stmt_execute($stmtDelete);

            mysqli_commit($conn);

            unset($_SESSION['csrf_token']);

            header("Location: pembayaran.php?id=" . $orderId);
            exit;

        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage();
        }
    }
}

// Ambil kembali isi keranjang untuk ditampilkan
$stmtDisplay = mysqli_prepare(
    $conn,
    "SELECT
        ci.quantity,
        p.name,
        p.price,
        p.discount_price
     FROM cart_items ci
     INNER JOIN products p ON p.id = ci.product_id
     WHERE ci.cart_id = ?"
);

mysqli_stmt_bind_param($stmtDisplay, "i", $cartId);
mysqli_stmt_execute($stmtDisplay);
$resultDisplay = mysqli_stmt_get_result($stmtDisplay);

$displayItems = [];
$subtotalDisplay = 0;

while ($item = mysqli_fetch_assoc($resultDisplay)) {
    $price = (float) $item['price'];
    $discountPrice = (float) $item['discount_price'];

    if ($discountPrice > 0 && $discountPrice < $price) {
        $price = $discountPrice;
    }

    $item['final_price'] = $price;
    $item['item_subtotal'] = $price * (int) $item['quantity'];

    $subtotalDisplay += $item['item_subtotal'];
    $displayItems[] = $item;
}

if (count($displayItems) === 0) {
    header("Location: keranjang.php");
    exit;
}

$grandTotalDisplay = $subtotalDisplay + $ongkir;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Sembako-Kita</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f7f9f9;
            color: #333;
        }

        header {
            background: #359FA0;
            color: white;
            padding: 18px 7%;
            font-size: 22px;
            font-weight: bold;
        }

        .container {
            width: 86%;
            max-width: 1100px;
            margin: 35px auto;
        }

        h2 {
            color: #187D79;
            margin-bottom: 22px;
        }

        .checkout-grid {
            display: grid;
            grid-template-columns: 1.4fr 1fr;
            gap: 25px;
            align-items: start;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
            margin-bottom: 20px;
        }

        .card h3 {
            margin-top: 0;
            color: #187D79;
        }

        label {
            display: block;
            margin: 15px 0 7px;
            font-weight: bold;
        }

        input, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
            font-size: 14px;
            font-family: inherit;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .product-row, .summary-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            margin: 15px 0;
            line-height: 1.5;
        }

        .summary-total {
            border-top: 1px solid #ddd;
            padding-top: 15px;
            font-size: 18px;
            font-weight: bold;
            color: #187D79;
        }

        .btn {
            display: block;
            width: 100%;
            border: none;
            border-radius: 8px;
            padding: 14px;
            background: #359FA0;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }

        .btn:hover {
            background: #187D79;
        }

        .back {
            display: inline-block;
            margin-top: 18px;
            color: #359FA0;
            text-decoration: none;
        }

        .error {
            background: #ffe5e5;
            color: #a40000;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        @media (max-width: 750px) {
            .container {
                width: 92%;
            }

            .checkout-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<header>Sembako-Kita</header>

<div class="container">
    <h2>Checkout</h2>

    <?php if ($error !== ''): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <div class="checkout-grid">

            <div>
                <div class="card">
                    <h3>Informasi Penerima</h3>

                    <label for="receiver_name">Nama Penerima</label>
                    <input
                        type="text"
                        id="receiver_name"
                        name="receiver_name"
                        maxlength="100"
                        value="<?= e($_POST['receiver_name'] ?? $user['name']) ?>"
                        required
                    >

                    <label for="receiver_phone">Nomor Telepon</label>
                    <input
                        type="tel"
                        id="receiver_phone"
                        name="receiver_phone"
                        maxlength="20"
                        value="<?= e($_POST['receiver_phone'] ?? $user['phone']) ?>"
                        required
                    >

                    <label for="shipping_address">Alamat Pengiriman</label>
                    <textarea
                        id="shipping_address"
                        name="shipping_address"
                        required
                    ><?= e($_POST['shipping_address'] ?? $user['address']) ?></textarea>
                </div>

                <div class="card">
                    <h3>Metode Pengiriman</h3>
                    <p>Pengiriman ke alamat tujuan.</p>
                    <p><strong>Ongkir: <?= rupiah($ongkir) ?></strong></p>
                </div>
            </div>

            <div>
                <div class="card">
                    <h3>Ringkasan Pesanan</h3>

                    <?php foreach ($displayItems as $item): ?>
                        <div class="product-row">
                            <div>
                                <?= e($item['name']) ?>
                                <br>
                                <small>
                                    <?= (int)$item['quantity'] ?> x
                                    <?= rupiah($item['final_price']) ?>
                                </small>
                            </div>

                            <strong>
                                <?= rupiah($item['item_subtotal']) ?>
                            </strong>
                        </div>
                    <?php endforeach; ?>

                    <hr>

                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span><?= rupiah($subtotalDisplay) ?></span>
                    </div>

                    <div class="summary-row">
                        <span>Ongkos Kirim</span>
                        <span><?= rupiah($ongkir) ?></span>
                    </div>

                    <div class="summary-row summary-total">
                        <span>Total</span>
                        <span><?= rupiah($grandTotalDisplay) ?></span>
                    </div>

                    <button type="submit" class="btn">
                        Buat Pesanan
                    </button>

                    <a href="keranjang.php" class="back">
                        ← Kembali ke Keranjang
                    </a>
                </div>
            </div>

        </div>
    </form>
</div>

</body>
</html>
