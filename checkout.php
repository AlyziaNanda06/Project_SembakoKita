
<?php
session_start();
require_once __DIR__ . '/koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Pastikan keranjang tidak kosong.
if (empty($_SESSION['keranjang'])) {
    header("Location: keranjang.php");
    exit;
}

function e($teks) {
    return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return "Rp " . number_format((float)$angka, 0, ',', '.');
}

$items = [];
$total = 0;
$error = $_SESSION['checkout_pesan'] ?? '';
unset($_SESSION['checkout_pesan']);

// Ambil data produk terbaru dari database.
foreach ($_SESSION['keranjang'] as $item) {
    $id = (int)($item['id'] ?? 0);
    $jumlah = (int)($item['jumlah'] ?? 0);

    if ($id <= 0 || $jumlah <= 0) {
        continue;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, name, price, discount_price, stock
         FROM products
         WHERE id = ? AND status = 'active'
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_stmt_get_result($stmt);
    $produk = mysqli_fetch_assoc($hasil);

    mysqli_stmt_close($stmt);

    if (!$produk || $jumlah > (int)$produk['stock']) {
        continue;
    }

    $hargaNormal = (float)$produk['price'];
    $hargaDiskon = $produk['discount_price'];

    $harga = (
        $hargaDiskon !== null &&
        (float)$hargaDiskon > 0 &&
        (float)$hargaDiskon < $hargaNormal
    ) ? (float)$hargaDiskon : $hargaNormal;

    $produk['harga_checkout'] = $harga;
    $produk['jumlah'] = $jumlah;
    $produk['subtotal'] = $harga * $jumlah;

    $items[] = $produk;
    $total += $produk['subtotal'];
}

if (empty($items)) {
    header("Location: keranjang.php");
    exit;
}

// Sesuai dengan proses-checkout.php.
$ongkir = 0;
$grandTotal = $total + $ongkir;

// Ambil data pelanggan untuk nilai awal formulir.
$userId = (int)$_SESSION['user_id'];

$stmtUser = mysqli_prepare(
    $conn,
    "SELECT name, phone, address
     FROM users
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmtUser, "i", $userId);
mysqli_stmt_execute($stmtUser);

$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUser));

mysqli_stmt_close($stmtUser);

$user = $user ?: [
    'name' => '',
    'phone' => '',
    'address' => ''
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Sembako-Kita</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        * { box-sizing:border-box; }
        body {
    margin: 0;
    font-family: 'Nunito Sans', 'Segoe UI', sans-serif;
    background: #f5f9fc;
    color: #173b59;
}
        .sk-checkout-main { width:min(1180px,92%); margin:34px auto 70px; }
        .checkout-heading { margin-bottom:22px; }
        .checkout-eyebrow { color:#0784bd; font-size:10px; font-weight:900; letter-spacing:1.3px; }
        .checkout-heading h1 { margin:7px 0 6px; color:#123c59; font-size:clamp(27px,3vw,35px); font-weight:900; }
        .checkout-heading p { margin:0; color:#718899; font-size:13px; }
        .checkout-grid { display:grid; grid-template-columns:minmax(0,1.2fr) minmax(320px,.9fr); gap:22px; align-items:start; }
        .checkout-card { padding:24px; margin-bottom:20px; border:1px solid #e3edf4; border-radius:19px; background:#fff; box-shadow:0 8px 26px rgba(19,65,96,.055); }
        .checkout-card h2 { margin:0 0 19px; padding-bottom:14px; border-bottom:1px solid #edf2f6; color:#123c59; font-size:18px; font-weight:900; }
        .checkout-card label { display:block; margin:16px 0 7px; color:#244b66; font-size:12px; font-weight:800; }
        .checkout-card input,.checkout-card textarea,.checkout-card select { display:block; width:100%; padding:12px 13px; border:1px solid #dce8f0; border-radius:10px; outline:none; background:#fbfdff; color:#173b59; font:inherit; font-size:13px; transition:.18s ease; }
        .checkout-card input:focus,.checkout-card textarea:focus,.checkout-card select:focus { border-color:#0784c4; box-shadow:0 0 0 3px #0784c418; }
        .checkout-card textarea { min-height:112px; resize:vertical; }
        .checkout-product-row,.checkout-summary-row { display:flex; justify-content:space-between; align-items:flex-start; gap:14px; margin:0; padding:14px 0; border-bottom:1px solid #edf2f6; color:#34566d; font-size:13px; line-height:1.5; }
        .checkout-product-row strong { color:#173b59; }
        .checkout-product-row small { color:#8497a5; font-size:11px; }
        .checkout-summary-row { border:0; padding:9px 0; }
        .checkout-grand-total { margin-top:10px; padding-top:17px; border-top:1px solid #e4edf3; color:#123c59; font-size:16px; font-weight:900; }
        .checkout-grand-total strong { color:#087dbb; font-size:22px; }
        .checkout-error { margin-bottom:18px; padding:14px 16px; border:1px solid #f1c7c3; border-radius:12px; background:#fff1ef; color:#a83d35; font-size:13px; font-weight:700; }
        .checkout-actions { display:flex; gap:10px; margin-top:22px; }
        .checkout-button { display:inline-flex; justify-content:center; align-items:center; flex:1; min-height:45px; padding:11px 15px; border:0; border-radius:11px; background:linear-gradient(120deg,#0878bd,#08a9d8); color:#fff; text-decoration:none; text-align:center; font:inherit; font-size:12px; font-weight:900; cursor:pointer; transition:.2s ease; box-shadow:0 6px 16px rgba(8,137,189,.13); }
        .checkout-button:hover { transform:translateY(-2px); filter:brightness(.97); }
        .checkout-button-secondary { background:#edf5fa; color:#315a73; box-shadow:none; }
        .checkout-summary-note { margin-top:17px; padding:13px; border-radius:12px; background:#edf7fd; color:#55758b; font-size:11px; line-height:1.6; }
        .checkout-footer { margin-top:55px; }
        @media(max-width:800px) { .checkout-grid { grid-template-columns:1fr; } }
        @media(max-width:520px) {
            .sk-checkout-main { width:94%; margin:24px auto 45px; }
            .checkout-card { padding:17px; border-radius:15px; }
            .checkout-actions { flex-direction:column-reverse; }
            .checkout-button { width:100%; }
        }
    </style>
</head>

<body class="sk-home sk-checkout-page">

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

<main class="sk-checkout-main">

    <div class="checkout-heading">
        <span class="checkout-eyebrow">LANGKAH TERAKHIR BELANJA</span>
        <h1>Checkout Pesanan</h1>
        <p>Lengkapi data pengiriman dan pilih metode pembayaran untuk menyelesaikan pesanan.</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form action="proses-checkout.php" method="POST">

        <div class="checkout-grid">

            <div>
                <section class="checkout-card">
                    <h2>Data Pengiriman</h2>

                    <label for="nama">Nama Penerima</label>
                    <input
                        type="text"
                        id="nama"
                        name="nama"
                        maxlength="100"
                        value="<?= e($_POST['nama'] ?? $user['name']) ?>"
                        required
                    >

                    <label for="telepon">Nomor Telepon</label>
                    <input
                        type="tel"
                        id="telepon"
                        name="telepon"
                        maxlength="20"
                        placeholder="Masukkan nomor telepon"
                        value="<?= e($_POST['telepon'] ?? $user['phone']) ?>"
                        required
                    >

                    <label for="alamat">Alamat Lengkap</label>
                    <textarea
                        id="alamat"
                        name="alamat"
                        placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, kecamatan, dan kota"
                        required
                    ><?= e($_POST['alamat'] ?? $user['address']) ?></textarea>

                   
<label for="metode">Metode Pembayaran</label>
<select id="metode" name="metode_pembayaran" required>
    <option value="">-- Pilih Pembayaran --</option>
    <option value="COD">Bayar di Tempat (COD)</option>
    <option value="Transfer Bank">Transfer Bank</option>
</select>

<div id="pilihan-bank" style="display:none;">
    <label for="bank">Pilih Bank Tujuan</label>
    <select id="bank" name="bank_tujuan">
        <option value="">-- Pilih Bank --</option>
        <option value="BCA">BCA</option>
        <option value="BTN">BTN</option>
        <option value="Mandiri">Mandiri</option>
    </select>
    <small style="display:block;margin-top:7px;color:#718899;">
        Nomor rekening tujuan akan ditampilkan setelah pesanan dibuat.
    </small>
</div>

                </section>
            </div>

            <div>
                <section class="checkout-card">
                    <h2>Ringkasan Pesanan</h2>

                    <?php foreach ($items as $produk): ?>
                        <div class="checkout-product-row">
                            <div>
                                <strong><?= e($produk['name']) ?></strong>
                                <br>
                                <small>
                                    <?= (int)$produk['jumlah'] ?>
                                    x <?= rupiah($produk['harga_checkout']) ?>
                                </small>
                            </div>

                            <strong>
                                <?= rupiah($produk['subtotal']) ?>
                            </strong>
                        </div>
                    <?php endforeach; ?>

                    <div class="checkout-summary-row">
                        <span>Subtotal</span>
                        <span><?= rupiah($total) ?></span>
                    </div>

                    <div class="checkout-summary-row">
                        <span>Ongkos Kirim</span>
                        <span><?= rupiah($ongkir) ?></span>
                    </div>

                    <div class="checkout-summary-row checkout-grand-total">
                        <span>Total</span>
                        <span><?= rupiah($grandTotal) ?></span>
                    </div>

                    <div class="checkout-actions">
                        <a href="keranjang.php" class="checkout-button checkout-button-secondary">
                            Kembali
                        </a>

                        <button type="submit" class="checkout-button">
                            Buat Pesanan
                        </button>
                    </div>
                    <div class="checkout-summary-note">💙 Pastikan nama penerima, nomor telepon, dan alamat sudah benar sebelum membuat pesanan.</div>
                </section>
            </div>

        </div>
    </form>
</main>

<footer class="sk-footer checkout-footer">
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

<script>
const metodePembayaran = document.getElementById('metode');
const pilihanBank = document.getElementById('pilihan-bank');
const bankTujuan = document.getElementById('bank');

metodePembayaran.addEventListener('change', function () {
    const transfer = this.value === 'Transfer Bank';

    pilihanBank.style.display = transfer ? 'block' : 'none';
    bankTujuan.required = transfer;

    if (!transfer) {
        bankTujuan.value = '';
    }
});
</script>

</body>
</html>
