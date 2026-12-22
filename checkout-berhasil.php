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

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$orderId || $orderId <= 0) {
    header('Location: index.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT id, invoice_number, total_price, shipping_cost,
            grand_total, status, payment_status, created_at
     FROM orders
     WHERE id = ? AND user_id = ?
     LIMIT 1"
);
$stmt->bind_param('ii', $orderId, $userId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    header('Location: index.php');
    exit;
}

// Ambil metode pembayaran pesanan.
$stmt = $conn->prepare(
    "SELECT method, status, proof_image
     FROM payments
     WHERE order_id = ?
     ORDER BY id DESC
     LIMIT 1"
);
$stmt->bind_param('i', $orderId);
$stmt->execute();
$payment = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Daftar rekening resmi SembakoKita.
$daftarRekening = [
    'BCA' => [
        'nomor' => '8832169314',
        'nama' => 'RIRIN NURAENI'
    ],
    'BTN' => [
        'nomor' => '16501580042061',
        'nama' => 'APRILIA DWI HAPSARI'
    ],
    'Mandiri' => [
        'nomor' => '1760006582314',
        'nama' => 'ALYZIA NANDA MUTIA D'
    ]
];

$bankDipilih = '';

if ($payment && strpos($payment['method'], 'Transfer Bank - ') === 0) {
    $bankDipilih = substr($payment['method'], strlen('Transfer Bank - '));
}

$rekeningDipilih = $daftarRekening[$bankDipilih] ?? null;

$stmt = $conn->prepare(
    "SELECT oi.quantity, oi.price, oi.subtotal, p.name
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ?"
);
$stmt->bind_param('i', $orderId);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Terjemahan status untuk pelanggan */
$statusPesanan = [
    'pending' => 'Menunggu Pembayaran',
    'diproses' => 'Sedang Diproses',
    'dikirim' => 'Sedang Dikirim',
    'selesai' => 'Selesai',
    'dibatalkan' => 'Dibatalkan'
];

$statusPembayaran = [
    'belum_bayar' => 'Belum Bayar',
    'sudah_bayar' => 'Sudah Dibayar',
    'pending' => 'Menunggu Pembayaran',
    'success' => 'Berhasil',
    'failed' => 'Gagal'
];

$labelPesanan = $statusPesanan[$order['status']]
    ?? ucfirst(str_replace('_', ' ', $order['status']));

$labelPembayaran = $statusPembayaran[$order['payment_status']]
    ?? ucfirst(str_replace('_', ' ', $order['payment_status']));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Berhasil - SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Nunito Sans', sans-serif;
            background: #f5f8fb;
            color: #173b59;
        }

        .success-page {
            width: min(850px, 92%);
            margin: 45px auto 70px;
        }

        .success-card {
            padding: 35px;
            background: #fff;
            border: 1px solid #e5edf3;
            border-radius: 22px;
            box-shadow: 0 10px 30px rgba(20, 65, 95, .06);
        }

        .success-heading {
            text-align: center;
            padding-bottom: 26px;
            border-bottom: 1px solid #edf2f6;
        }

        .success-icon {
            width: 76px;
            height: 76px;
            display: grid;
            place-items: center;
            margin: 0 auto 17px;
            border-radius: 50%;
            background: #e4f7ee;
            color: #15965b;
            font-size: 40px;
            font-weight: 900;
        }

        .success-heading h1 {
            margin: 0 0 9px;
            color: #123c59;
            font-size: clamp(25px, 4vw, 34px);
            font-weight: 900;
        }

        .success-heading p {
            margin: 0;
            color: #718899;
            font-size: 14px;
        }

        .invoice-box {
            margin-top: 23px;
            padding: 17px;
            border: 1px dashed #9bcde5;
            border-radius: 14px;
            background: #f0f8fd;
            text-align: center;
        }

        .invoice-box span {
            display: block;
            margin-bottom: 6px;
            color: #718899;
            font-size: 12px;
            font-weight: 700;
        }

        .invoice-box strong {
            color: #087dbb;
            font-size: 17px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .success-section {
            margin-top: 27px;
        }

        .success-section h2 {
            margin: 0 0 14px;
            color: #123c59;
            font-size: 18px;
            font-weight: 900;
        }

        .success-item,
        .success-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            padding: 14px 0;
            border-bottom: 1px solid #edf2f6;
            font-size: 13px;
        }

        .success-item strong {
            color: #173b59;
        }

        .success-muted {
            margin-top: 5px;
            color: #8294a1;
            font-size: 12px;
        }

        .success-total {
            padding-top: 19px;
            border-bottom: 0;
            color: #123c59;
            font-size: 16px;
            font-weight: 900;
        }

        .success-total strong {
            color: #0787bd;
            font-size: 21px;
        }

        .success-status {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-top: 23px;
        }

        .status-box {
            padding: 16px;
            border-radius: 13px;
            background: #f1f7fb;
        }

        .status-box span {
            display: block;
            margin-bottom: 8px;
            color: #7b8e9b;
            font-size: 12px;
            font-weight: 700;
        }

        .status-box strong {
            color: #087dbb;
            font-size: 13px;
            font-weight: 900;
        }

        .success-actions {
            display: flex;
            gap: 12px;
            margin-top: 28px;
        }

        .success-button {
            display: inline-flex;
            flex: 1;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 12px 18px;
            border-radius: 12px;
            background: linear-gradient(120deg, #0878bd, #08a9d8);
            color: white;
            text-decoration: none;
            text-align: center;
            font-size: 13px;
            font-weight: 900;
            transition: .2s ease;
        }

        .success-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 16px rgba(8, 137, 189, .18);
        }

        .success-button.secondary {
            background: #edf5fa;
            color: #315a73;
        }

        @media(max-width: 550px) {
            .success-page {
                margin: 25px auto 45px;
            }

            .success-card {
                padding: 20px;
                border-radius: 17px;
            }

            .success-status {
                grid-template-columns: 1fr;
            }

            .success-actions {
                flex-direction: column;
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
                <span class="sk-brand-name">
                    Sembako<span>Kita</span>
                    <small>Belanja mudah, kebutuhan lengkap</small>
                </span>
            </a>

            <form action="produk.php" method="GET" class="sk-search">
                <input type="search" name="cari"
                    placeholder="Cari beras, minyak, kebutuhan rumah..."
                    aria-label="Cari produk">
                <button type="submit" aria-label="Cari">⌕</button>
            </form>

            <div class="sk-header-actions">
                <a href="keranjang.php" class="sk-icon-link">
                    🛒 <span>Keranjang</span>
                </a>

                <span class="sk-user-greeting">
                    Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?>
                </span>

                <a href="riwayat-pesanan.php" class="sk-account-link">
                    Pesanan
                </a>

                <form action="logout.php" method="POST" class="sk-logout-form">
                    <input type="hidden" name="csrf_token"
                        value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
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

<main class="success-page">
    <section class="success-card">

<?php if (!empty($_SESSION['checkout_pesan'])): ?>
    <div style="margin-bottom:20px;padding:14px 16px;border-radius:12px;background:#eaf7f0;color:#187448;font-size:13px;font-weight:800;">
        <?= e($_SESSION['checkout_pesan']) ?>
    </div>
    <?php unset($_SESSION['checkout_pesan']); ?>
<?php endif; ?>

        <div class="success-heading">
            <div class="success-icon">✓</div>
            <h1>Pesanan Berhasil Dibuat!</h1>
            <p>Terima kasih sudah berbelanja di SembakoKita.</p>

            <div class="invoice-box">
                <span>Nomor Invoice</span>
                <strong><?= e($order['invoice_number']) ?></strong>
            </div>
        </div>

        <div class="success-section">
            <h2>Rincian Pesanan</h2>

            <?php if (empty($items)): ?>
                <p>Rincian produk tidak ditemukan.</p>
            <?php else: ?>
                <?php foreach ($items as $item): ?>
                    <div class="success-item">
                        <div>
                            <strong><?= e($item['name'] ?? 'Produk') ?></strong>
                            <div class="success-muted">
                                <?= (int)$item['quantity'] ?> ×
                                <?= rupiah($item['price']) ?>
                            </div>
                        </div>
                        <strong><?= rupiah($item['subtotal']) ?></strong>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="success-section">
            <h2>Ringkasan Pembayaran</h2>

            <div class="success-row">
                <span>Total Produk</span>
                <span><?= rupiah($order['total_price']) ?></span>
            </div>

            <div class="success-row">
                <span>Ongkos Kirim</span>
                <span><?= rupiah($order['shipping_cost']) ?></span>
            </div>

            <div class="success-row success-total">
                <span>Total Pembayaran</span>
                <strong><?= rupiah($order['grand_total']) ?></strong>
            </div>
        </div>

<?php if ($rekeningDipilih): ?>
    <div class="success-section">
        <h2>Instruksi Pembayaran Transfer Bank</h2>

        <div class="status-box" style="margin-bottom:15px;">
            <span>Bank Tujuan</span>
            <strong><?= e($bankDipilih) ?></strong>
        </div>

        <div class="status-box" style="margin-bottom:15px;">
            <span>Nomor Rekening</span>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                <strong id="nomor-rekening" style="font-size:20px;">
                    <?= e($rekeningDipilih['nomor']) ?>
                </strong>
                <button type="button"
                    class="success-button"
                    style="flex:0 0 auto;min-height:38px;padding:8px 14px;border:0;cursor:pointer;"
                    onclick="salinRekening()">
                    Salin Rekening
                </button>
            </div>
        </div>

        <div class="status-box">
            <span>Atas Nama</span>
            <strong><?= e($rekeningDipilih['nama']) ?></strong>
        </div>

        <div class="checkout-summary-note" style="margin-top:15px;">
            Silakan transfer tepat sesuai total pembayaran
            sebesar <strong><?= rupiah($order['grand_total']) ?></strong>.
            Setelah transfer, unggah bukti pembayaran untuk diperiksa admin.
        </div>
    </div>


    <?php elseif ($payment && strtolower($payment['method']) === 'midtrans'): ?>

    <div class="success-section">
        <h2>Informasi Pembayaran</h2>

        <?php if (
            $payment['status'] === 'success' ||
            $order['payment_status'] === 'sudah_bayar'
        ): ?>

            <div class="checkout-summary-note">
                Pembayaran berhasil diterima. Terima kasih sudah
                berbelanja di SembakoKita!
            </div>

        <?php else: ?>

            <div class="checkout-summary-note">
                Pesanan berhasil dibuat, tetapi pembayaran belum
                diselesaikan. Silakan tekan tombol di bawah.
            </div>

            <a
                href="bayar-midtrans.php?id=<?= (int)$orderId ?>"
                style="
                    display: inline-block;
                    margin-top: 18px;
                    padding: 13px 25px;
                    background: #168D86;
                    color: white;
                    text-decoration: none;
                    border-radius: 9px;
                    font-weight: bold;
                "
            >
                Bayar Sekarang
            </a>

        <?php endif; ?>
    </div>
    
<?php elseif ($payment && $payment['method'] === 'COD'): ?>
    <div class="success-section">
        <h2>Informasi Pembayaran</h2>
        <div class="checkout-summary-note">
            Pembayaran dilakukan secara tunai kepada kurir
            saat pesanan diterima.
        </div>
    </div>
<?php endif; ?>

<?php if ($rekeningDipilih && $payment): ?>

    <div class="success-section">
        <h2>Bukti Pembayaran</h2>

        <?php if ($payment['status'] === 'success'): ?>

            <div class="checkout-summary-note">
                Pembayaran kamu sudah dikonfirmasi oleh admin. Terima kasih!
            </div>

        <?php elseif (!empty($payment['proof_image']) && $payment['status'] === 'pending'): ?>

            <div class="checkout-summary-note">
                <strong>Bukti transfer sudah diterima!</strong><br>
                Admin sedang memeriksa pembayaran kamu.
            </div>

        <?php else: ?>

            <div class="checkout-summary-note" style="margin-bottom:15px;">
                Silakan unggah bukti transfer setelah melakukan pembayaran.
                Format JPG, PNG, atau WEBP. Maksimal 5 MB.
            </div>

            <form action="upload-bukti.php"
                  method="POST"
                  enctype="multipart/form-data">

                <input type="hidden" name="order_id"
                       value="<?= (int)$orderId ?>">

                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <label for="bukti_transfer"
                       style="display:block;margin-bottom:9px;font-weight:800;color:#244b66;">
                    Pilih Foto Bukti Transfer
                </label>

                <input
                    type="file"
                    id="bukti_transfer"
                    name="bukti_transfer"
                    accept=".jpg,.jpeg,.png,.webp"
                    required
                    style="width:100%;padding:13px;border:1px solid #dce8f0;border-radius:10px;background:#fbfdff;"
                >

                <button type="submit"
                        class="success-button"
                        style="width:100%;border:0;margin-top:15px;cursor:pointer;">
                    Kirim Bukti Transfer
                </button>
            </form>

        <?php endif; ?>
    </div>

<?php endif; ?>

        <div class="success-status">
            <div class="status-box">
                <span>Status Pesanan</span>
                <strong><?= e($labelPesanan) ?></strong>
            </div>

            <div class="status-box">
                <span>Status Pembayaran</span>
                <strong><?= e($labelPembayaran) ?></strong>
            </div>
        </div>

        <div class="success-actions">
            <a href="riwayat-pesanan.php" class="success-button secondary">
                Lihat Riwayat Pesanan
            </a>

            <a href="produk.php" class="success-button">
                Lanjut Belanja →
            </a>
        </div>

    </section>
</main>

<script>
function salinRekening() {
    const nomor = document.getElementById('nomor-rekening').textContent.trim();

    navigator.clipboard.writeText(nomor)
        .then(() => alert('Nomor rekening berhasil disalin!'))
        .catch(() => alert('Gagal menyalin. Silakan salin nomor rekening secara manual.'));
}
</script>

</body>
</html>
