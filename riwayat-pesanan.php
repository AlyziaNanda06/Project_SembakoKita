<?php
if (session_status() === PHP_SESSION_NONE) {
    session_name("SEMBAKOKITA_USER");
    session_start();
}

require_once __DIR__ . '/koneksi.php';

if (!isset($_SESSION['user_id']) || isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Token CSRF untuk konfirmasi pesanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Proses konfirmasi pesanan diterima
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['konfirmasi_pesanan'])) {

    $token = $_POST['csrf_token'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $_SESSION['pesan_konfirmasi'] = 'Permintaan tidak valid.';
    } elseif ($orderId <= 0) {
        $_SESSION['pesan_konfirmasi'] = 'Pesanan tidak ditemukan.';
    } else {
        $update = $conn->prepare("
            UPDATE orders
            SET status = 'selesai'
            WHERE id = ?
              AND user_id = ?
              AND status = 'dikirim'
        ");

        $update->bind_param('ii', $orderId, $userId);
        $update->execute();

        if ($update->affected_rows > 0) {
            $_SESSION['pesan_konfirmasi'] = 'Pesanan berhasil dikonfirmasi. Terima kasih sudah berbelanja!';
        } else {
            $_SESSION['pesan_konfirmasi'] = 'Pesanan tidak dapat dikonfirmasi.';
        }

        $update->close();
    }

    header('Location: riwayat-pesanan.php');
    exit;
}


$sql = "
    SELECT
        o.id,
        o.invoice_number,
        o.grand_total,
        o.status,
        o.payment_status,
        o.created_at,
        COUNT(oi.id) AS jumlah_item
    FROM orders o
    LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE o.user_id = ?
    GROUP BY
        o.id, o.invoice_number, o.grand_total,
        o.status, o.payment_status, o.created_at
    ORDER BY o.created_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatRupiah($amount) {
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function statusPesanan($status) {
    $labels = [
        'pending' => 'Menunggu Konfirmasi',
        'diproses' => 'Sedang Diproses',
        'dikirim' => 'Dalam Pengiriman',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan'
    ];
    return $labels[$status] ?? ucfirst((string) $status);
}

function statusPembayaran($status) {
    $labels = [
        'belum_bayar' => 'Belum Bayar',
        'sudah_bayar' => 'Sudah Bayar',
        'pending' => 'Menunggu Pembayaran',
        'gagal' => 'Pembayaran Gagal'
    ];
    return $labels[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
}

function kelasStatusPesanan($status) {
    $classes = [
        'pending' => 'waiting',
        'diproses' => 'processing',
        'dikirim' => 'shipping',
        'selesai' => 'done',
        'dibatalkan' => 'cancelled'
    ];
    return $classes[$status] ?? 'waiting';
}

function kelasStatusPembayaran($status) {
    return $status === 'sudah_bayar' ? 'paid' : 'unpaid';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pesanan - SembakoKita</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .history-page {
            min-height: 65vh;
            padding: 42px 20px 64px;
            background: #f4f9fc;
        }
        .history-wrap {
            width: min(1100px, 100%);
            margin: 0 auto;
        }
        .history-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
            color: #087eae;
            font-weight: 700;
            text-decoration: none;
        }
        .history-heading { margin-bottom: 26px; }
        .history-eyebrow {
            margin: 0 0 9px;
            color: #0787b8;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.4px;
            text-transform: uppercase;
        }
        .history-heading h1 {
            margin: 0 0 9px;
            color: #123e56;
            font-size: clamp(27px, 4vw, 36px);
            line-height: 1.2;
        }
        .history-heading p {
            margin: 0;
            color: #718493;
            font-size: 15px;
        }
        .order-card {
            margin-bottom: 18px;
            padding: 23px 24px;
            border: 1px solid #e5edf2;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 8px 24px rgba(23, 67, 91, .055);
        }
        .order-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            padding-bottom: 17px;
            border-bottom: 1px solid #edf1f4;
        }
        .invoice {
            margin-bottom: 5px;
            color: #087eae;
            font-size: 16px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }
        .order-date { color: #7b8c98; font-size: 13px; }
        .status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 7px 13px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }
        .waiting { background: #fff3cf; color: #8b6500; }
        .processing { background: #e4f2ff; color: #1768a3; }
        .shipping { background: #e9e7ff; color: #5144a5; }
        .done, .paid { background: #def6eb; color: #16734a; }
        .cancelled { background: #ffe8e8; color: #b33a3a; }
        .unpaid { background: #e7f5fb; color: #14769a; }
        .order-info {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            padding: 20px 0;
        }
        .info-label {
            margin-bottom: 7px;
            color: #84929c;
            font-size: 13px;
        }
        .info-value {
            color: #173f56;
            font-size: 16px;
            font-weight: 800;
        }
        .order-actions {
            display: flex;
            justify-content: flex-end;
            padding-top: 16px;
            border-top: 1px solid #edf1f4;
        }
        .detail-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 20px;
            border-radius: 11px;
            background: linear-gradient(135deg, #087fba, #08a8cf);
            color: #fff;
            font-size: 14px;
            font-weight: 800;
            text-decoration: none;
            box-shadow: 0 5px 12px rgba(8, 127, 186, .15);
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .detail-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(8, 127, 186, .2);
        }
        .empty-order {
            padding: 54px 24px;
            border: 1px solid #e5edf2;
            border-radius: 20px;
            background: #fff;
            text-align: center;
            box-shadow: 0 8px 24px rgba(23, 67, 91, .055);
        }
        .empty-icon {
            display: grid;
            width: 66px;
            height: 66px;
            margin: 0 auto 16px;
            place-items: center;
            border-radius: 20px;
            background: #e8f5fb;
            font-size: 30px;
        }
        .empty-order h2 { margin: 0 0 8px; color: #173f56; }
        .empty-order p { margin: 0 0 20px; color: #7b8c98; }
        .empty-order a {
            display: inline-flex;
            align-items: center;
            min-height: 42px;
            padding: 0 20px;
            border-radius: 11px;
            background: #0789bd;
            color: #fff;
            font-weight: 800;
            text-decoration: none;
        }
        @media (max-width: 650px) {
            .history-page { padding: 28px 14px 44px; }
            .order-card { padding: 18px 16px; border-radius: 16px; }
            .order-top { flex-direction: column; }
            .order-info { grid-template-columns: 1fr 1fr; gap: 16px 12px; }
            .order-actions { justify-content: stretch; }
            .detail-button { width: 100%; }
        }
        @media (max-width: 380px) {
            .order-info { grid-template-columns: 1fr; }
        }


.history-page h1,
.history-page h2,
.history-page h3,
.history-page p,
.history-page a,
.history-page span,
.history-page strong,
.history-page small {
    font-family: 'Nunito Sans', sans-serif;
}

/* =====================================
   SEMBAKOKITA - PREMIUM TYPOGRAPHY
===================================== */

.history-page {
    font-family: 'Nunito Sans', sans-serif;
    color: #173b59;
}

.history-page * {
    font-family: 'Nunito Sans', sans-serif;
}

/* Tombol kembali */
.history-back {
    font-size: 14px;
    font-weight: 800;
    letter-spacing: .1px;
}

/* Judul halaman */
.history-heading {
    margin-bottom: 30px;
}

.history-eyebrow {
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 2px;
}

.history-heading h1 {
    font-size: clamp(30px, 4vw, 38px);
    font-weight: 900;
    letter-spacing: -1.2px;
    color: #173b59;
    line-height: 1.2;
}

.history-heading p:last-child {
    font-size: 14px;
    font-weight: 500;
    color: #7b8c98;
}

/* Kartu pesanan */
.order-card {
    border-radius: 22px;
    padding: 25px 26px;
}

/* Nomor invoice */
.invoice {
    font-size: 17px;
    font-weight: 900;
    letter-spacing: -.3px;
    color: #0787b8;
}

/* Tanggal pesanan */
.order-date {
    font-size: 12px;
    font-weight: 600;
    color: #8a9aa5;
}

/* Status pesanan */
.status {
    font-size: 11px;
    font-weight: 900;
    letter-spacing: .1px;
    padding: 8px 15px;
}

/* Label informasi */
.info-label {
    font-size: 12px;
    font-weight: 600;
    color: #8796a0;
    margin-bottom: 8px;
}

/* Nilai informasi */
.info-value {
    font-size: 17px;
    font-weight: 900;
    letter-spacing: -.3px;
    color: #173b59;
}

/* Tombol detail */
.detail-button {
    font-size: 13px;
    font-weight: 900;
    letter-spacing: .2px;
    padding: 0 22px;
}

/* Tampilan kosong */
.empty-order h2 {
    font-size: 22px;
    font-weight: 900;
}

.empty-order p {
    font-size: 14px;
    line-height: 1.7;
}

/* Tombol kembali ke beranda - premium */
.history-back {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 28px;
    padding: 11px 17px;
    border: 1px solid #d8edf6;
    border-radius: 12px;
    background: #e8f6fc;
    color: #087eae;
    font-size: 13px;
    font-weight: 800;
    text-decoration: none;
    transition: all .25s ease;
}

.history-back:hover {
    background: #087eae;
    color: #ffffff;
    border-color: #087eae;
    transform: translateX(-3px);
    box-shadow: 0 6px 15px rgba(8, 126, 174, .15);
}
.confirm-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    padding: 0 20px;
    border: none;
    border-radius: 11px;
    background: #24865f;
    color: white;
    font-family: 'Nunito Sans', sans-serif;
    font-size: 13px;
    font-weight: 900;
    cursor: pointer;
    transition: .2s ease;
}

.confirm-button:hover {
    background: #176b4a;
    transform: translateY(-2px);
}

.order-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding-top: 16px;
    border-top: 1px solid #edf1f4;
}

@media (max-width: 650px) {
    .confirm-button {
        width: 100%;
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
            <a href="index.php">⌂ Beranda</a>
            <a href="produk.php">▣ Produk</a>
            <a href="produk.php">▦ Kategori</a>
            <a href="index.php#keunggulan">✦ Tentang Kami</a>
        </div>
    </nav>
</header>

<?php
// Header global disertakan jika proyek memiliki file header bersama.
// Jika header.php belum digunakan, stylesheet global tetap memuat gaya dasar.
if (file_exists(__DIR__ . '/header.php')) {
    include __DIR__ . '/header.php';
}
?>

<main class="history-page">
    <div class="history-wrap">
        <a href="index.php" class="history-back">&larr; Kembali ke Beranda</a>

        <header class="history-heading">
            <p class="history-eyebrow">AKUN PELANGGAN</p>
            <h1>Riwayat Pesanan</h1>
            <p>Halo, <?= e($_SESSION['user_name'] ?? 'Pelanggan') ?>! Berikut daftar pesanan kamu.</p>
        </header>

        <?php if (!empty($_SESSION['pesan_konfirmasi'])): ?>
    <div style="
        padding: 14px 18px;
        margin-bottom: 20px;
        border-radius: 12px;
        background: #def6eb;
        color: #16734a;
        font-weight: 800;
    ">
        <?= e($_SESSION['pesan_konfirmasi']) ?>
    </div>
    <?php unset($_SESSION['pesan_konfirmasi']); ?>
<?php endif; ?>

        <?php if ($result->num_rows > 0): ?>
            <?php while ($pesanan = $result->fetch_assoc()): ?>
                <article class="order-card">
                    <div class="order-top">
                        <div>
                            <div class="invoice"><?= e($pesanan['invoice_number']) ?></div>
                            <div class="order-date">
                                <?= e(date('d-m-Y H:i', strtotime($pesanan['created_at']))) ?>
                            </div>
                        </div>
                        <span class="status <?= e(kelasStatusPesanan($pesanan['status'])) ?>">
                            <?= e(statusPesanan($pesanan['status'])) ?>
                        </span>
                    </div>

                    <div class="order-info">
                        <div>
                            <div class="info-label">Jumlah Item</div>
                            <div class="info-value"><?= (int) $pesanan['jumlah_item'] ?> jenis produk</div>
                        </div>
                        <div>
                            <div class="info-label">Total Pembayaran</div>
                            <div class="info-value"><?= formatRupiah($pesanan['grand_total']) ?></div>
                        </div>
                        <div>
                            <div class="info-label">Status Pembayaran</div>
                            <span class="status <?= e(kelasStatusPembayaran($pesanan['payment_status'])) ?>">
                                <?= e(statusPembayaran($pesanan['payment_status'])) ?>
                            </span>
                        </div>
                    </div>

                    
<div class="order-actions">

    <?php if ($pesanan['status'] === 'dikirim'): ?>
        <form method="POST" action="riwayat-pesanan.php"
              onsubmit="return confirm('Apakah kamu yakin pesanan sudah diterima?')">

            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="order_id"
                   value="<?= (int) $pesanan['id'] ?>">

            <button type="submit" name="konfirmasi_pesanan"
                    value="1" class="confirm-button">
                ✓ Pesanan Diterima
            </button>
        </form>
    <?php endif; ?>

    <a href="detail-riwayat-pesanan.php?id=<?= (int) $pesanan['id'] ?>"
       class="detail-button">
        Lihat Detail &rarr;
    </a>

</div>

                </article>
            <?php endwhile; ?>
        <?php else: ?>
            <section class="empty-order">
                <div class="empty-icon">🛒</div>
                <h2>Belum Ada Pesanan</h2>
                <p>Kamu belum memiliki riwayat pesanan. Yuk, mulai belanja kebutuhan harianmu.</p>
                <a href="produk.php">Mulai Belanja</a>
            </section>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
<?php
$stmt->close();
?>
