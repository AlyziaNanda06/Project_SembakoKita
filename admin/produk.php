<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once __DIR__ . '/../koneksi.php';

// Keamanan login admin
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

// Token CSRF
if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function buatSlug($teks) {
    $teks = strtolower(trim($teks));
    $teks = preg_replace('/[^a-z0-9]+/', '-', $teks);
    return trim($teks, '-');
}

$pesan = '';
$error = '';
$editProduk = null;

// Ambil kategori aktif
$sqlKategori = "SELECT id, name FROM categories
                WHERE status = 1
                ORDER BY name ASC";
$resultKategori = mysqli_query($conn, $sqlKategori);
$daftarKategori = [];

if ($resultKategori) {
    while ($row = mysqli_fetch_assoc($resultKategori)) {
        $daftarKategori[] = $row;
    }
}

// Proses tambah, edit, dan nonaktifkan produk
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['admin_csrf_token'], $token)) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $aksi = $_POST['aksi'] ?? '';

        if ($aksi === 'simpan') {
            $id = (int)($_POST['id'] ?? 0);
            $nama = trim($_POST['name'] ?? '');
            $kategoriId = (int)($_POST['category_id'] ?? 0);
            $sku = trim($_POST['sku'] ?? '');
            $hargaInput = $_POST['price'] ?? '';
            $diskonInput = trim($_POST['discount_price'] ?? '');
            $stok = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
            $beratInput = trim($_POST['weight'] ?? '');
            $deskripsi = trim($_POST['description'] ?? '');
            $pengiriman = trim($_POST['shipping_info'] ?? '');
            $retur = trim($_POST['return_policy'] ?? '');
            $status = $_POST['status'] ?? 'active';

            if (
                $nama === '' ||
                $kategoriId < 1 ||
                $hargaInput === '' ||
                !is_numeric($hargaInput) ||
                (float)$hargaInput < 0 ||
                $stok === false ||
                $stok === null ||
                $stok < 0 ||
                !in_array($status, ['active', 'inactive'], true)
            ) {
                $error = 'Periksa kembali nama, kategori, harga, stok, dan status produk.';
            } elseif (
                $diskonInput !== '' &&
                (
                    !is_numeric($diskonInput) ||
                    (float)$diskonInput < 0 ||
                    (float)$diskonInput > (float)$hargaInput
                )
            ) {
                $error = 'Harga diskon harus valid dan tidak boleh melebihi harga normal.';
            } elseif (
                $beratInput !== '' &&
                !ctype_digit($beratInput)
            ) {
                $error = 'Berat harus berupa angka bulat nol atau lebih.';
            } else {
                // Pastikan kategori masih aktif
                $stmtKategori = mysqli_prepare(
                    $conn,
                    "SELECT id FROM categories WHERE id = ? AND status = 1"
                );

                mysqli_stmt_bind_param($stmtKategori, 'i', $kategoriId);
                mysqli_stmt_execute($stmtKategori);
                $hasilKategori = mysqli_stmt_get_result($stmtKategori);
                $kategoriValid = mysqli_fetch_assoc($hasilKategori);
                mysqli_stmt_close($stmtKategori);

                if (!$kategoriValid) {
                    $error = 'Kategori tidak ditemukan atau sudah tidak aktif.';
                } else {
                    $slug = buatSlug($nama);
                    $harga = (float)$hargaInput;
                    $diskonDb = $diskonInput === '' ? null : (float)$diskonInput;
                    $beratDb = $beratInput === '' ? null : (int)$beratInput;

                    if ($id > 0) {
    // UPDATE PRODUK YANG SUDAH ADA
    $sql = "UPDATE products SET
                category_id = ?,
                name = ?,
                slug = ?,
                sku = NULLIF(?, ''),
                price = ?,
                discount_price = ?,
                weight = ?,
                stock = ?,
                description = ?,
                shipping_info = ?,
                return_policy = ?,
                status = ?
            WHERE id = ?";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        $error = 'Gagal menyiapkan perubahan produk.';
    } else {
        mysqli_stmt_bind_param(
            $stmt,
            'isssddiissssi',
            $kategoriId,
            $nama,
            $slug,
            $sku,
            $harga,
            $diskonDb,
            $beratDb,
            $stok,
            $deskripsi,
            $pengiriman,
            $retur,
            $status,
            $id
        );

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            header('Location: produk.php?berhasil=1');
            exit;
        }

        if (mysqli_stmt_errno($stmt) === 1062) {
            $error = 'Kode SKU atau slug sudah digunakan. Periksa data produk.';
        } else {
            $error = 'Produk gagal diperbarui. Periksa kembali data database.';
        }

        mysqli_stmt_close($stmt);
    }

} else {
    // TAMBAH PRODUK BARU DAN CATAT STOK AWAL
    mysqli_begin_transaction($conn);

    try {
        $sql = "INSERT INTO products (
                    category_id, name, slug, sku,
                    price, discount_price, weight, stock,
                    description, shipping_info,
                    return_policy, status
                ) VALUES (
                    ?, ?, ?, NULLIF(?, ''),
                    ?, ?, ?, ?, ?, ?, ?, ?
                )";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            throw new Exception('Gagal menyiapkan data produk.');
        }

        mysqli_stmt_bind_param(
            $stmt,
            'isssddiissss',
            $kategoriId,
            $nama,
            $slug,
            $sku,
            $harga,
            $diskonDb,
            $beratDb,
            $stok,
            $deskripsi,
            $pengiriman,
            $retur,
            $status
        );

        if (!mysqli_stmt_execute($stmt)) {
            $kodeError = mysqli_stmt_errno($stmt);
            mysqli_stmt_close($stmt);
            throw new Exception('Gagal menyimpan produk.', $kodeError);
        }

        // Ambil ID produk yang baru ditambahkan
        $productId = mysqli_insert_id($conn);

        mysqli_stmt_close($stmt);

        // Catat stok awal jika jumlah stok lebih dari 0
        if ($stok > 0) {
            $jenis = 'IN';
            $keterangan = 'Stok awal saat produk ditambahkan';

            $sqlStok = "INSERT INTO stock_histories
                        (product_id, type, quantity, description)
                        VALUES (?, ?, ?, ?)";

            $stmtStok = mysqli_prepare($conn, $sqlStok);

            if (!$stmtStok) {
                throw new Exception('Gagal menyiapkan riwayat stok.');
            }

            mysqli_stmt_bind_param(
                $stmtStok,
                'isis',
                $productId,
                $jenis,
                $stok,
                $keterangan
            );

            if (!mysqli_stmt_execute($stmtStok)) {
                $kodeError = mysqli_stmt_errno($stmtStok);
                mysqli_stmt_close($stmtStok);
                throw new Exception('Gagal menyimpan riwayat stok.', $kodeError);
            }

            mysqli_stmt_close($stmtStok);
        }

        // Simpan produk dan riwayat stok secara bersamaan
        mysqli_commit($conn);

        header('Location: produk.php?berhasil=1');
        exit;

    } catch (Throwable $e) {
        mysqli_rollback($conn);

        if ((int)$e->getCode() === 1062) {
            $error = 'Kode SKU atau slug sudah digunakan. Periksa data produk.';
        } else {
            $error = 'Produk gagal disimpan. ' . $e->getMessage();
        }
    }

                    } // Menutup else tambah produk
                }     // Menutup else validasi kategori
            }         // Menutup else validasi produk

        } elseif ($aksi === 'nonaktifkan') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id > 0) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE products SET status = 'inactive' WHERE id = ?"
                );

                mysqli_stmt_bind_param($stmt, 'i', $id);

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    header('Location: produk.php?dinonaktifkan=1');
                    exit;
                }

                mysqli_stmt_close($stmt);
                $error = 'Produk gagal dinonaktifkan.';
            } else {
                $error = 'ID produk tidak valid.';
            }
        }
    }
}

// Pesan hasil proses
if (isset($_GET['berhasil'])) {
    $pesan = 'Data produk berhasil disimpan.';
} elseif (isset($_GET['dinonaktifkan'])) {
    $pesan = 'Produk berhasil dinonaktifkan. Riwayat data tetap tersimpan.';
}

// Ambil data produk untuk diedit
if (isset($_GET['edit']) && ctype_digit($_GET['edit'])) {
    $idEdit = (int)$_GET['edit'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT * FROM products WHERE id = ? LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idEdit);
    mysqli_stmt_execute($stmt);

    $resultEdit = mysqli_stmt_get_result($stmt);
    $editProduk = mysqli_fetch_assoc($resultEdit);

    mysqli_stmt_close($stmt);

    if (!$editProduk) {
        $error = 'Produk yang ingin diedit tidak ditemukan.';
    }
}

// Ambil seluruh produk
$sqlProduk = "SELECT
                p.id,
                p.name,
                p.sku,
                p.price,
                p.discount_price,
                p.stock,
                p.status,
                c.name AS category_name
              FROM products p
              LEFT JOIN categories c ON p.category_id = c.id
              ORDER BY p.id DESC";

$resultProduk = mysqli_query($conn, $sqlProduk);

if (!$resultProduk) {
    die('Gagal mengambil data produk.');
}

$totalProduk = mysqli_num_rows($resultProduk);

// Ringkasan kondisi stok seluruh produk
$sqlRingkasanStok = "
    SELECT
        COUNT(*) AS total_produk,
        SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) AS stok_habis,
        SUM(CASE WHEN stock BETWEEN 1 AND 5 THEN 1 ELSE 0 END) AS stok_menipis,
        SUM(CASE WHEN stock > 5 THEN 1 ELSE 0 END) AS stok_aman
    FROM products
";

$resultRingkasanStok = mysqli_query($conn, $sqlRingkasanStok);

$ringkasanStok = mysqli_fetch_assoc($resultRingkasanStok);

$jumlahStokAman = (int)($ringkasanStok['stok_aman'] ?? 0);
$jumlahStokMenipis = (int)($ringkasanStok['stok_menipis'] ?? 0);
$jumlahStokHabis = (int)($ringkasanStok['stok_habis'] ?? 0);

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Produk - SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="admin.css">

    <style>
        :root {
            --teal: #25AFA5;
            --teal-dark: #187D79;
            --orange: #FF875C;
            --background: #F1F8F6;
            --dark: #263D3A;
            --muted: #829490;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Nunito Sans', sans-serif;
            background: var(--background);
            color: var(--dark);
        }

        a {
            text-decoration: none;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        
/* SIDEBAR - SAMA DENGAN DASHBOARD */
.layout > .sidebar {
    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
    min-height: 100vh !important;
    background: #103B34 !important;
    color: white !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
    flex-shrink: 0 !important;
}

/* LOGO DAN IDENTITAS TOKO */
.sidebar-brand {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    margin-bottom: 18px !important;
    padding: 8px 10px 16px !important;
    border-bottom: 1px solid rgba(255,255,255,.13) !important;
}

.brand-logo {
    width: 46px !important;
    height: 46px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: #E9F5D8 !important;
    border-radius: 14px !important;
    font-size: 23px !important;
    flex-shrink: 0 !important;
}

.brand-info h2 {
    font-size: 18px !important;
    font-weight: 900 !important;
    margin-bottom: 0 !important;
}

.brand-info span {
    display: inline-block !important;
    margin-top: 4px !important;
    font-size: 9px !important;
    letter-spacing: 1.7px !important;
    color: #B8DCCE !important;
    font-weight: 800 !important;
    background: transparent !important;
    padding: 0 !important;
    border: none !important;
    border-radius: 0 !important;
    box-shadow: none !important;
}

/* JUDUL MENU */
.menu-title {
    color: #91BCAF !important;
    font-size: 10px !important;
    font-weight: 900 !important;
    letter-spacing: 1.5px !important;
    padding: 0 13px !important;
    margin-bottom: 13px !important;
}

/* DAFTAR MENU */
.sidebar-menu {
    display: flex !important;
    flex-direction: column !important;
    gap: 6px !important;
}

.sidebar-menu a {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    padding: 13px 14px !important;
    border-radius: 11px !important;
    color: #D5E9E1 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    transition: .2s ease !important;
    background: transparent !important;
    box-shadow: none !important;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09) !important;
    color: white !important;
}

.sidebar-menu a.active {
    background: #286F5D !important;
    color: white !important;
    box-shadow: inset 3px 0 #B9E6C9 !important;
}

/* LOGOUT */
.sidebar-bottom {
    margin-top: auto !important;
    padding: 25px 14px 0 !important;
    background: transparent !important;
}

.sidebar-bottom a {
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    padding: 16px !important;
    border-radius: 15px !important;
    color: #FFE0D5 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    background: rgba(255,255,255,.13) !important;
    border: 1px solid rgba(255,255,255,.18) !important;
    transition: .2s ease !important;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.19) !important;
    color: white !important;
}

        /* KONTEN */
        .content {
            flex: 1;
            min-width: 0;
            padding: 30px 38px;
        }

       
/* HEADER - KONSISTEN DENGAN DASHBOARD */
.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.topbar > div:first-child {
    background: rgba(255,255,255,.82);
    padding: 18px 24px;
    border-radius: 18px;
    border: 1px solid #E5EFEA;
    box-shadow: 0 5px 18px rgba(34,81,68,.06);
}

.topbar h1 {
    color: #174E43;
    font-size: 25px;
    font-weight: 900;
}

.topbar p {
    color: #71877E;
    font-size: 13px;
    font-weight: 600;
    margin-top: 4px;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 12px;
    background: white;
    padding: 9px 15px;
    border-radius: 14px;
    border: 1px solid #E5EFEA;
    box-shadow: 0 4px 15px rgba(36,80,70,.05);
}

.profile-icon {
    width: 39px;
    height: 39px;
    background: #DDF5EF;
    color: #187D79;
    border-radius: 12px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 20px;
}

.profile-info strong {
    display: block;
    color: #244B40;
    font-size: 13px;
    font-weight: 900;
}

.profile-info span {
    color: #829490;
    font-size: 11px;
}


        .breadcrumb {
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 15px;
        }

        .breadcrumb a {
            color: var(--teal-dark);
            font-weight: 800;
        }

        .page-banner {
            background: linear-gradient(115deg, #25AFA5, #47C2B2);
            border-radius: 20px;
            padding: 25px 30px;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            box-shadow: 0 9px 22px rgba(37,175,165,.15);
        }

        .page-banner h2 {
            font-size: 23px;
            font-weight: 900;
            margin-bottom: 5px;
        }

        .page-banner p {
            font-size: 13px;
            color: #E8FFFC;
        }

        .banner-icon {
            font-size: 65px;
            opacity: .8;
        }

        /* NOTIFIKASI */
        .notice {
            padding: 13px 16px;
            margin-bottom: 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
        }

        .notice.success {
            color: #216b48;
            background: #e3f6ed;
            border: 1px solid #bce8d0;
        }

        .notice.failure {
            color: #a33d35;
            background: #fff0ed;
            border: 1px solid #f4c9c2;
        }

        /* FORM PRODUK */
        .form-card {
            background: white;
            border-radius: 18px;
            padding: 23px;
            margin-bottom: 25px;
            border: 1px solid #EAF1EF;
            box-shadow: 0 5px 20px rgba(40,80,70,.05);
        }

        .form-card h3 {
            font-size: 18px;
            font-weight: 900;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .form-card > p {
            color: var(--muted);
            font-size: 12px;
            margin-bottom: 20px;
        }

        .product-form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    align-items: start;
}

        .product-field {
            min-width: 0;
        }

        .product-field.full {
            grid-column: 1 / -1;
        }

        .product-field label {
            display: block;
            margin-bottom: 7px;
            color: #405b58;
            font-size: 13px;
            font-weight: 800;
        }

        .product-field input,
        .product-field select,
        .product-field textarea {
            display: block;
            width: 100%;
            min-width: 0;
            padding: 11px 13px;
            border: 1px solid #dce8e5;
            border-radius: 9px;
            background: white;
            color: #344b48;
            font-family: inherit;
            font-size: 13px;
        }

        .product-field input,
        .product-field select {
            height: 43px;
        }

        .product-field textarea {
            min-height: 85px;
            resize: vertical;
        }

        .product-field input:focus,
        .product-field select:focus,
        .product-field textarea:focus {
            outline: none;
            border-color: #359FA0;
            box-shadow: 0 0 0 3px rgba(53,159,160,.12);
        }

        .form-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .form-actions button,
        .form-actions a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 10px 18px;
            border: none;
            border-radius: 9px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
        }

        .btn-simpan {
            color: white;
            background: var(--teal-dark);
        }

        .btn-simpan:hover {
            background: #126762;
        }

        .btn-batal {
            color: #526461;
            background: #edf2f1;
        }

        /* TOOLBAR DAN TABEL */
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 18px;
        }

        .toolbar h3 {
            font-size: 18px;
            font-weight: 900;
        }

        .toolbar p {
            font-size: 12px;
            color: var(--muted);
            margin-top: 3px;
        }

        .total-badge {
            background: #DDF5EF;
            color: #168D86;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 800;
        }

        .table-card {
            background: white;
            border-radius: 18px;
            padding: 20px;
            box-shadow: 0 5px 20px rgba(40,80,70,.05);
            border: 1px solid #EAF1EF;
        }

        .table-wrapper {
            overflow-x: auto;
            border-radius: 12px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            min-width: 1050px;
        }

        th {
            background: #EAF8F5;
            color: #347D76;
            font-size: 12px;
            font-weight: 900;
            padding: 15px 13px;
            text-align: left;
            white-space: nowrap;
        }

        td {
            padding: 15px 13px;
            border-bottom: 1px solid #EDF2F0;
            font-size: 12px;
            color: #536B65;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #F8FCFB;
        }

        .nama-produk {
            color: var(--dark);
            font-weight: 800;
            min-width: 140px;
        }

        .sku {
            background: #F1F5F4;
            color: #71837E;
            padding: 5px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
        }

        .harga {
            color: var(--dark);
            font-weight: 800;
            white-space: nowrap;
        }

        .harga-diskon {
            color: #E87950;
            font-weight: 800;
            white-space: nowrap;
        }

        .stok {
            display: inline-block;
            padding: 5px 10px;
            background: #EAF8F5;
            color: #168D86;
            border-radius: 7px;
            font-weight: 800;
        }

        .stok.habis {
            background: #FFE7E3;
            color: #DC5A4B;
        }
        .stok.menipis {
    background: #FFF3D6;
    color: #B7791F;
}
        .status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 900;
            white-space: nowrap;
        }

        .status.aktif {
            background: #DDF5E8;
            color: #248454;
        }

        .status.nonaktif {
            background: #FFE7E3;
            color: #D65A4D;
        }

        .aksi {
            display: flex;
            align-items: center;
            gap: 7px;
            white-space: nowrap;
        }

        .aksi form {
            margin: 0;
        }

        .btn-edit,
        .btn-nonaktif {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 12px;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
        }

        .btn-edit {
            background: #EAE8FF;
            color: #7168CF;
        }

        .btn-nonaktif {
            background: #FFE7E3;
            color: #DC5A4B;
        }

        .kosong {
            text-align: center;
            padding: 45px 20px;
        }

        .kosong-icon {
            font-size: 42px;
            margin-bottom: 10px;
        }

        .kosong strong {
            display: block;
            color: var(--dark);
            font-size: 15px;
            margin-bottom: 5px;
        }

        .kosong p {
            color: var(--muted);
            font-size: 12px;
        }

        footer {
            text-align: center;
            color: #91A49E;
            font-size: 11px;
            padding: 25px 0 5px;
        }

        @media (max-width: 1100px) {
            .content {
                padding: 25px;
            }

            .product-form-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
    width: 100%;
    min-height: auto;
    padding: 17px;
}

.brand {
    margin-bottom: 20px;
}

.menu-label,
.sidebar-bottom {
    display: none;
}

.menu {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 7px;
}

.menu a {
    flex-direction: column;
    justify-content: center;
    text-align: center;
    gap: 5px;
    padding: 11px 4px;
    font-size: 11px;
}

.menu a:hover,
.menu a.active {
    transform: none;
}

            .content {
                padding: 20px 15px;
            }

            .topbar {
                align-items: flex-start;
            }

            .topbar h1 {
                font-size: 21px;
            }

            .profile-info {
                display: none;
            }

            .admin-profile {
                padding: 7px;
            }

            .page-banner {
                padding: 22px 18px;
            }

            .page-banner h2 {
                font-size: 19px;
            }

            .banner-icon {
                font-size: 45px;
            }

            .product-form-grid {
                grid-template-columns: 1fr;
            }

            .product-field.full {
                grid-column: auto;
            }

            .form-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .form-actions button,
            .form-actions a {
                width: 100%;
            }

            .table-card,
            .form-card {
                padding: 14px;
            }
        }

/* =========================================
   TAMPILAN KELOLA PRODUK - SEMBAKOKITA
   MENYESUAIKAN DASHBOARD
========================================= */

/* Background utama polos */
body {
    background: #F1F8F6 !important;
}

.content {
    background: transparent !important;
    padding: 30px 38px;
}

/* SIDEBAR */
.sidebar {
    background: linear-gradient(160deg, #176F68, #12564F 65%, #104B45) !important;
    box-shadow: 7px 0 25px rgba(15,65,57,.13);
}

.brand-icon {
    background: #FFF0C5;
}

.menu a.active {
    background: rgba(255,255,255,.19);
    color: white;
}

/* HEADER */
.topbar > div:first-child {
    background: rgba(255,255,255,.76);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    padding: 18px 24px;
    border-radius: 18px;
    border: 1px solid rgba(255,255,255,.8);
    box-shadow: 0 6px 20px rgba(34,81,68,.07);
}

.topbar h1 {
    color: #174D46;
    font-size: 28px;
    font-weight: 900;
}

.topbar p {
    color: #35584E;
    font-size: 14px;
    font-weight: 800;
}

.admin-profile {
    background: rgba(255,255,255,.82);
    backdrop-filter: blur(8px);
    border: 1px solid rgba(255,255,255,.8);
}

/* HILANGKAN BANNER LAMA */
.page-banner {
    display: none;
}

/* KOTAK FORM */
.form-card {
    background: rgba(255,255,255,.76) !important;
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255,255,255,.85);
    border-radius: 21px;
    box-shadow: 0 8px 25px rgba(34,81,68,.08);
}

.form-card h3 {
    color: #174D46;
    font-size: 20px;
    font-weight: 900;
}

.form-card > p {
    color: #405D55;
    font-size: 13px;
    font-weight: 700;
}

/* INPUT FORM */
.product-field label {
    color: #294D43;
    font-size: 13px;
    font-weight: 900;
}

.product-field input,
.product-field select,
.product-field textarea {
    background: rgba(255,255,255,.88);
    border: 1px solid #C9DED5;
    border-radius: 11px;
    color: #24433D;
}

.product-field input:focus,
.product-field select:focus,
.product-field textarea:focus {
    border-color: #258F83;
    box-shadow: 0 0 0 3px rgba(37,143,131,.13);
}

/* TOMBOL */
.btn-simpan {
    background: linear-gradient(135deg,#258F83,#176F68);
    border-radius: 11px;
    box-shadow: 0 5px 13px rgba(37,143,131,.18);
}

.btn-simpan:hover {
    background: #145D56;
}

.btn-batal {
    border-radius: 11px;
}

/* JUDUL DAFTAR PRODUK */
.toolbar > div {
    background: rgba(255,255,255,.78);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    padding: 14px 20px;
    border-radius: 15px;
    border: 1px solid rgba(255,255,255,.85);
    box-shadow: 0 5px 16px rgba(34,81,68,.06);
}

.toolbar h3 {
    color: #174D46;
    font-size: 20px;
    font-weight: 900;
}

.toolbar p {
    color: #405D55;
    font-size: 13px;
    font-weight: 800;
}

.total-badge {
    background: #DDF5EF;
    color: #176F68;
    padding: 9px 16px;
    font-size: 12px;
    font-weight: 900;
}

/* TABEL PRODUK */
.table-card {
    background: rgba(255,255,255,.78) !important;
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255,255,255,.9);
    border-radius: 20px;
    box-shadow: 0 8px 25px rgba(34,81,68,.08);
}

table {
    border-collapse: separate;
    border-spacing: 0;
}

th {
    background: rgba(221,245,239,.95);
    color: #176F68;
    font-size: 12px;
    font-weight: 900;
    padding: 16px 13px;
}

td {
    color: #405D55;
    font-size: 12px;
    font-weight: 600;
    border-bottom: 1px solid rgba(205,224,215,.7);
}

tbody tr:hover {
    background: rgba(221,245,239,.55);
}

.nama-produk {
    color: #174D46;
    font-weight: 900;
}

.harga {
    color: #174D46;
    font-weight: 900;
}

.harga-diskon {
    color: #E87950;
    font-weight: 900;
}

/* BADGE */
.sku {
    background: #EAF2EF;
    color: #405D55;
}

.stok {
    background: #DDF5EF;
    color: #176F68;
}

.status.aktif {
    background: #DDF5E8;
    color: #248454;
}

.status.nonaktif {
    background: #FFE7E3;
    color: #D65A4D;
}

/* TOMBOL AKSI */
.btn-edit {
    background: #EAE8FF;
    color: #7168CF;
    border-radius: 9px;
}

.btn-nonaktif {
    background: #FFE7E3;
    color: #D65A4B;
    border-radius: 9px;
}

/* FOOTER */
footer {
    color: #405D55;
    font-size: 12px;
    font-weight: 800;
}

/* RESPONSIVE */
@media (max-width:700px) {
    .content {
        padding: 20px 15px;
    }

    .topbar > div:first-child {
        padding: 14px;
    }
}.toolbar-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.btn-kembali {
    display: inline-flex;
    align-items: center;
    padding: 9px 16px;
    background: rgba(255,255,255,.85);
    color: #176F68;
    border: 1px solid rgba(255,255,255,.9);
    border-radius: 11px;
    font-size: 12px;
    font-weight: 900;
    text-decoration: none;
    transition: .2s;
}

.btn-kembali:hover {
    background: #176F68;
    color: white;
    transform: translateY(-2px);
}

@media (max-width: 700px) {
    .toolbar-actions {
        width: 100%;
        justify-content: space-between;
    }
}
.sidebar-bottom {
    margin-top: auto;
    display: flex;
    flex-direction: column;
    gap: 14px;
    background: transparent;
    padding: 0;
}

.btn-kembali {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 12px;
    border-radius: 12px;
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.25);
    color: white;
    font-size: 13px;
    font-weight: 900;
    text-decoration: none;
    transition: .2s;
}

.btn-kembali:hover {
    background: rgba(255,255,255,.28);
    transform: translateY(-2px);
}

.sidebar-info {
    background: rgba(255,255,255,.13);
    padding: 16px;
    border-radius: 15px;
}

.sidebar-info strong {
    display: block;
    font-size: 13px;
    margin-bottom: 5px;
}

.sidebar-info p {
    font-size: 11px;
    color: #D6EFEB;
    line-height: 1.6;
}

/* =========================================
   SIDEBAR KELola PRODUK - SALINAN DASHBOARD
========================================= */

.layout > .sidebar {
    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
    background: #103B34 !important;
    color: white !important;
    padding: 28px 17px !important;
    display: flex !important;
    flex-direction: column !important;
    min-height: 100vh !important;
}

/* LOGO DAN IDENTITAS TOKO */
.sidebar-brand {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    margin-bottom: 18px !important;
    padding: 8px 10px 16px !important;
    border-bottom: 1px solid rgba(255,255,255,.13) !important;
}

.brand-logo {
    width: 46px !important;
    height: 46px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: #E9F5D8 !important;
    border-radius: 14px !important;
    font-size: 23px !important;
    flex-shrink: 0 !important;
}

.brand-info h2 {
    font-size: 18px !important;
    font-weight: 900 !important;
    margin-bottom: 0 !important;
}

.brand-info span {
    display: inline-block !important;
    margin-top: 4px !important;
    font-size: 9px !important;
    letter-spacing: 1.7px !important;
    color: #B8DCCE !important;
    font-weight: 800 !important;
    background: transparent !important;
    padding: 0 !important;
    border: none !important;
    border-radius: 0 !important;
    box-shadow: none !important;
}

/* JUDUL MENU */
.menu-title {
    color: #91BCAF !important;
    font-size: 10px !important;
    font-weight: 900 !important;
    letter-spacing: 1.5px !important;
    padding: 0 13px !important;
    margin-bottom: 13px !important;
    position: static !important;
    left: auto !important;
    text-align: left !important;
}

/* DAFTAR MENU */
.sidebar-menu {
    display: flex !important;
    flex-direction: column !important;
    gap: 6px !important;
}

.sidebar-menu a {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    padding: 13px 14px !important;
    border-radius: 11px !important;
    color: #D5E9E1 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    transition: .2s ease !important;
    background: transparent !important;
    box-shadow: none !important;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09) !important;
    color: white !important;
}

.sidebar-menu a.active {
    background: #286F5D !important;
    color: white !important;
    box-shadow: inset 3px 0 #B9E6C9 !important;
}

/* TOMBOL LOGOUT */
.sidebar-bottom {
    margin-top: auto !important;
    padding: 12px 8px 0 !important;
    background: transparent !important;
}

.sidebar-bottom a {
    display: flex !important;
    align-items: center !important;
    padding: 12px !important;
    border-radius: 11px !important;
    color: #FFE0D5 !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    transition: .2s !important;
    text-decoration: none !important;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.15) !important;
}
/* =================================
   PERBAIKAN TATA LETAK KONTEN
================================= */

.layout {
    display: flex !important;
    flex-direction: row !important;
    align-items: stretch !important;
    min-height: 100vh !important;
}

.layout > .sidebar {
    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
}

.content {
    flex: 1 1 0 !important;
    min-width: 0 !important;
    width: auto !important;
    background: #F1F8F6 !important;
}

/* RINGKASAN STOK */
.stock-summary {
    display: grid !important;
    grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    gap: 18px !important;
    margin: 25px 0 !important;
}

.stock-summary-card {
    display: flex !important;
    align-items: center !important;
    gap: 15px !important;
    padding: 22px !important;
    background: white !important;
    border: 1px solid #E3EEE9 !important;
    border-radius: 17px !important;
    box-shadow: 0 5px 18px rgba(34,81,68,.06) !important;
}

.stock-summary-icon {
    font-size: 27px !important;
}

.stock-summary-info p {
    font-size: 13px !important;
    color: #60766E !important;
    margin-bottom: 5px !important;
}

.stock-summary-info h3 {
    font-size: 25px !important;
    font-weight: 900 !important;
    color: #174E43 !important;
}

/* PERINGATAN STOK */
.stock-alert {
    padding: 20px 24px !important;
    margin-bottom: 25px !important;
    background: #FFF8E8 !important;
    border: 1px solid #F1DFB5 !important;
    border-radius: 17px !important;
}

.stock-alert.safe {
    background: #EAF7EF !important;
    border-color: #CDE8D5 !important;
}

.stock-alert-title {
    font-size: 16px !important;
    font-weight: 900 !important;
    color: #456B50 !important;
    margin-bottom: 10px !important;
}

.stock-alert-list {
    display: grid !important;
    gap: 8px !important;
}

.stock-alert-item {
    display: flex !important;
    justify-content: space-between !important;
    gap: 15px !important;
    padding: 10px 13px !important;
    background: rgba(255,255,255,.8) !important;
    border-radius: 9px !important;
}

/* RESPONSIVE */
@media (max-width: 900px) {
    .stock-summary {
        grid-template-columns: 1fr !important;
    }
}

@media (max-width: 700px) {
    .layout {
        flex-direction: column !important;
    }

    .layout > .sidebar {
        width: 100% !important;
        min-width: 0 !important;
        flex: none !important;
    }

    .content {
        width: 100% !important;
        padding: 20px 15px !important;
    }
}
/* =====================================
   BANNER WELCOME KELOLA PRODUK
===================================== */

.product-welcome {
    flex: 1;
    position: relative;
    overflow: hidden;
    padding: 25px 30px !important;
    border-radius: 20px !important;
    background: linear-gradient(120deg, #176F5D, #359F83, #72C7A0) !important;
    border: none !important;
    box-shadow: 0 9px 22px rgba(23,111,93,.15) !important;
}

.product-welcome::after {
    content: "📦";
    position: absolute;
    right: 35px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 65px;
    opacity: .25;
}

.product-welcome .welcome-label,
.product-list-welcome .welcome-label {
    display: block;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 2px;
    margin-bottom: 8px;
}

.product-welcome .welcome-label {
    color: #D5F5E5;
}

.product-welcome h1 {
    color: white !important;
    font-size: 27px !important;
    font-weight: 900 !important;
}

.product-welcome p {
    color: #E4F8EC !important;
    font-size: 14px !important;
    font-weight: 600 !important;
}

/* =====================================
   BANNER DAFTAR PRODUK
===================================== */

.product-list-welcome {
    flex: 1;
    padding: 20px 25px !important;
    border-radius: 17px !important;
    background: linear-gradient(120deg, #E0F3E8, #C7E8D5) !important;
    border: 1px solid #CBE6D5 !important;
    box-shadow: 0 5px 16px rgba(34,81,68,.06) !important;
}

.product-list-welcome .welcome-label {
    color: #43866A;
}

.product-list-welcome h3 {
    color: #174D3D !important;
    font-size: 20px !important;
    font-weight: 900 !important;
}

.product-list-welcome p {
    color: #648071 !important;
    font-size: 13px !important;
    font-weight: 700 !important;
}

@media (max-width: 700px) {
    .product-welcome {
        padding: 20px !important;
    }

    .product-welcome::after {
        right: 15px;
        font-size: 42px;
    }

    .product-welcome h1 {
        font-size: 21px !important;
    }

    .product-list-welcome {
        padding: 17px !important;
    }
}

/* ==========================================
   FORM PRODUK - MODERN SEMBAKOKITA
========================================== */

.form-card {
    background: #FFFFFF !important;
    padding: 27px !important;
    border: 1px solid #E0ECE5 !important;
    border-radius: 22px !important;
    box-shadow: 0 8px 28px rgba(27, 78, 61, .07) !important;
}

/* HEADER FORM */
.form-heading {
    display: flex;
    align-items: center;
    gap: 17px;
    padding: 21px 23px;
    margin-bottom: 28px;
    border-radius: 17px;
    background: linear-gradient(115deg, #155C49, #25866A, #55AD83);
    position: relative;
    overflow: hidden;
}

.form-heading::after {
    content: "＋";
    position: absolute;
    right: 25px;
    top: -23px;
    font-size: 105px;
    font-weight: 900;
    color: rgba(255,255,255,.10);
}

.form-heading-icon {
    width: 53px;
    height: 53px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: rgba(255,255,255,.18);
    border: 1px solid rgba(255,255,255,.25);
    border-radius: 15px;
    font-size: 27px;
}

.form-eyebrow {
    display: block;
    color: #C8EBDD;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
    margin-bottom: 5px;
}

.form-heading h3 {
    color: #FFFFFF !important;
    font-size: 21px !important;
    font-weight: 900 !important;
    margin-bottom: 3px !important;
}

.form-heading p {
    color: #E0F4E9 !important;
    font-size: 12px !important;
    margin: 0 !important;
}

/* PEMBAGIAN FORM */
.form-section-title {
    display: flex;
    align-items: center;
    gap: 13px;
    margin: 27px 0 17px;
    padding-bottom: 13px;
    border-bottom: 1px solid #E8F0EB;
}

.form-section-title > span {
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #E3F3E9;
    color: #267354;
    border-radius: 11px;
    font-size: 12px;
    font-weight: 900;
}

.form-section-title h4 {
    color: #174D3D;
    font-size: 15px;
    font-weight: 900;
}

.form-section-title p {
    color: #82968B;
    font-size: 11px;
    margin-top: 2px;
}

/* GRID */
.product-form-grid {
    display: grid !important;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 19px 17px !important;
}

/* LABEL */
.product-field label {
    color: #315B49 !important;
    font-size: 12px !important;
    font-weight: 900 !important;
    margin-bottom: 8px !important;
}

.product-field label b {
    color: #E47B58;
}

/* INPUT */
.product-field input,
.product-field select,
.product-field textarea {
    width: 100%;
    min-height: 46px;
    padding: 12px 14px !important;
    background: #F9FCFA !important;
    border: 1px solid #DCE9E0 !important;
    border-radius: 11px !important;
    color: #294C3D !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 600;
    transition: .2s ease;
}

.product-field input::placeholder,
.product-field textarea::placeholder {
    color: #A6B6AC;
    font-weight: 500;
}

.product-field input:hover,
.product-field select:hover,
.product-field textarea:hover {
    border-color: #9AC9AD !important;
    background: #FFFFFF !important;
}

.product-field input:focus,
.product-field select:focus,
.product-field textarea:focus {
    outline: none !important;
    border-color: #359F75 !important;
    background: #FFFFFF !important;
    box-shadow: 0 0 0 4px rgba(53,159,117,.11) !important;
}

.product-field textarea {
    min-height: 95px !important;
    line-height: 1.7;
    resize: vertical;
}

/* TOMBOL FORM */
.form-actions {
    display: flex;
    gap: 12px;
    margin-top: 28px !important;
    padding-top: 21px;
    border-top: 1px solid #E8F0EB;
}

.form-actions button,
.form-actions a {
    min-height: 45px !important;
    padding: 11px 23px !important;
    border-radius: 11px !important;
    font-size: 13px !important;
    font-weight: 900 !important;
    transition: .2s ease;
}

.btn-simpan {
    background: linear-gradient(120deg, #237A59, #359F75) !important;
    color: white !important;
    box-shadow: 0 5px 13px rgba(35,122,89,.17);
}

.btn-simpan:hover {
    background: #185E43 !important;
    transform: translateY(-2px);
    box-shadow: 0 7px 16px rgba(35,122,89,.22);
}

.btn-batal {
    display: inline-flex;
    align-items: center;
    background: #EDF4EF !important;
    color: #527362 !important;
}

.btn-batal:hover {
    background: #DCEBE1 !important;
}

/* ==========================================
   KARTU RINGKASAN STOK
========================================== */

.stock-summary {
    display: grid !important;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px !important;
    margin: 27px 0 20px !important;
}

.stock-summary-card {
    position: relative;
    overflow: hidden;
    display: flex !important;
    align-items: center;
    gap: 17px !important;
    padding: 23px !important;
    border-radius: 18px !important;
    transition: .2s ease;
}

.stock-summary-card:hover {
    transform: translateY(-3px);
}

.stock-summary-icon {
    width: 53px;
    height: 53px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border-radius: 15px;
    font-size: 25px !important;
}

.stock-summary-info p {
    font-size: 12px !important;
    font-weight: 800;
    margin-bottom: 3px !important;
}

.stock-summary-info h3 {
    font-size: 28px !important;
    font-weight: 900 !important;
    line-height: 1.2;
}

/* STOK AMAN */
.stock-safe {
    background: linear-gradient(120deg, #E5F5E9, #F5FBF5) !important;
    border: 1px solid #CFE9D5 !important;
}

.stock-safe .stock-summary-icon {
    background: #CDEBD4;
}

.stock-safe .stock-summary-info p,
.stock-safe .stock-summary-info h3 {
    color: #26764A !important;
}

/* STOK MENIPIS */
.stock-low {
    background: linear-gradient(120deg, #FFF2D9, #FFFAF0) !important;
    border: 1px solid #F3DFB7 !important;
}

.stock-low .stock-summary-icon {
    background: #FCE5B6;
}

.stock-low .stock-summary-info p,
.stock-low .stock-summary-info h3 {
    color: #A97520 !important;
}

/* STOK HABIS */
.stock-empty {
    background: linear-gradient(120deg, #FCE9E6, #FFF7F5) !important;
    border: 1px solid #F1D2CD !important;
}

.stock-empty .stock-summary-icon {
    background: #F7D5D0;
}

.stock-empty .stock-summary-info p,
.stock-empty .stock-summary-info h3 {
    color: #B74C42 !important;
}

/* ==========================================
   NOTIFIKASI PERSEDIAAN
========================================== */

.stock-alert {
    padding: 22px 24px !important;
    margin-bottom: 27px !important;
    background: #FFF8E9 !important;
    border: 1px solid #F0DEB8 !important;
    border-radius: 17px !important;
}

.stock-alert.safe {
    background: linear-gradient(120deg, #E8F6EC, #F5FBF6) !important;
    border: 1px solid #CBE6D2 !important;
}

.stock-alert-title {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #286B49 !important;
    font-size: 15px !important;
    font-weight: 900 !important;
    margin-bottom: 8px !important;
}

.stock-alert.safe .stock-alert-title {
    color: #26764A !important;
}

.stock-alert-empty {
    color: #64816D;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.7;
}

.stock-alert-list {
    display: grid;
    gap: 9px !important;
}

.stock-alert-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 12px 15px !important;
    background: rgba(255,255,255,.85) !important;
    border: 1px solid rgba(230,220,190,.6);
    border-radius: 10px !important;
    color: #66583D;
    font-size: 12px;
    font-weight: 700;
}

.stock-alert-item strong {
    color: #B7791F;
    font-size: 11px;
}

/* RESPONSIVE */
@media (max-width: 1000px) {
    .product-form-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
}

@media (max-width: 700px) {
    .form-card {
        padding: 16px !important;
    }

    .form-heading {
        padding: 17px;
        gap: 12px;
    }

    .form-heading h3 {
        font-size: 18px !important;
    }

    .form-heading p {
        max-width: 230px;
    }

    .product-form-grid {
        grid-template-columns: 1fr !important;
    }

    .product-field.full {
        grid-column: auto !important;
    }

    .stock-summary {
        grid-template-columns: 1fr !important;
        gap: 12px !important;
    }

    .stock-summary-card {
        padding: 17px !important;
    }

    .form-actions {
        flex-direction: column;
    }

    .form-actions button,
    .form-actions a {
        width: 100%;
        justify-content: center;
    }
}
.sidebar-bottom {
    margin-top: 4px !important;
    padding: 0 !important;
    width: 100% !important;
    background: transparent !important;
}

.sidebar-bottom a {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 12px !important;
    width: 100% !important;
    box-sizing: border-box !important;
    padding: 13px 14px !important;
    margin: 0 !important;
    border: none !important;
    border-radius: 11px !important;
    background: transparent !important;
    color: #FFE0D5 !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    line-height: normal !important;
    text-align: left !important;
    transform: none !important;
}

.sidebar-bottom a:hover {
    background: rgba(255,255,255,.09) !important;
}
    </style>
</head>

<body>

<div class="layout">

<!-- SIDEBAR -->
<aside class="sidebar">

    <!-- LOGO -->
    <div class="sidebar-brand">
        <div class="brand-logo">🛒</div>
        <div class="brand-info">
            <h2>SembakoKita</h2>
            <span>ADMIN PANEL</span>
        </div>
    </div>

  <!-- MENU -->
<div class="menu-title">MENU UTAMA</div>

<nav class="sidebar-menu">
    <a href="dashboard.php">▦ Dashboard</a>
    <a href="produk.php" class="active">📦 Kelola Produk</a>
    <a href="riwayat-stok.php">📋 Riwayat Stok</a>
    <a href="kategori.php">🏷️ Kelola Kategori</a>
    <a href="pesanan.php">🛍️ Kelola Pesanan</a>
    <a href="pelanggan.php">👥 Data Pelanggan</a>
    <a href="laporan.php">📊 Laporan Penjualan</a>
    <a href="../index.php">🛒 Kembali ke Toko</a>
</nav>

   <!-- LOGOUT -->
<div class="sidebar-bottom">
    <a href="logout.php" class="logout-link">
        🚪 Logout
    </a>
</div>

</aside>
    
    <!-- KONTEN -->
    <main class="content">

        <header class="topbar">
    <div class="product-welcome">
        <span class="welcome-label">MANAJEMEN TOKO SEMBAKOKITA</span>
        <h1>Kelola Produk 📦</h1>
        <p>Atur dan pantau seluruh produk toko kamu.</p>
    </div>
        </header>

       

        <section class="page-banner">
            <div>
                <h2>Manajemen Produk 📦</h2>
                <p>Kelola produk, harga, stok, dan informasi barang toko kamu.</p>
            </div>
            <div class="banner-icon">🛍️</div>
        </section>

        <?php if ($pesan !== ''): ?>
            <div class="notice success"><?= e($pesan) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="notice failure"><?= e($error) ?></div>
        <?php endif; ?>

       
<!-- FORM TAMBAH / EDIT -->
<section class="form-card">

    <div class="form-heading">
        <div class="form-heading-icon">📦</div>
        <div>
            <span class="form-eyebrow">MANAJEMEN INVENTARIS</span>
            <h3><?= $editProduk ? 'Edit Produk' : 'Tambah Produk Baru' ?></h3>
            <p>Lengkapi informasi produk untuk mengelola katalog SembakoKita.</p>
        </div>
    </div>

    <?php if (count($daftarKategori) === 0): ?>

        <div class="notice failure">
            Belum ada kategori aktif. Tambahkan atau aktifkan kategori terlebih dahulu.
        </div>

    <?php else: ?>

        <form method="POST" action="produk.php">

            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['admin_csrf_token']) ?>">

            <input type="hidden" name="aksi" value="simpan">

            <input type="hidden" name="id"
                   value="<?= e($editProduk['id'] ?? 0) ?>">

            <div class="form-section-title">
                <span>01</span>
                <div>
                    <h4>Informasi Utama</h4>
                    <p>Identitas dan kategori produk</p>
                </div>
            </div>

            <div class="product-form-grid">

                <div class="product-field">
                    <label for="name">Nama Produk <b>*</b></label>
                    <input type="text" id="name" name="name"
                           maxlength="150" required
                           placeholder="Contoh: Beras Premium 5 Kg"
                           value="<?= e($editProduk['name'] ?? '') ?>">
                </div>

                <div class="product-field">
                    <label for="category_id">Kategori <b>*</b></label>
                    <select id="category_id" name="category_id" required>
                        <option value="">-- Pilih Kategori --</option>

                        <?php foreach ($daftarKategori as $kategori): ?>
                            <option value="<?= e($kategori['id']) ?>"
                                <?= (string)($editProduk['category_id'] ?? '') ===
                                    (string)$kategori['id'] ? 'selected' : '' ?>>
                                <?= e($kategori['name']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="product-field">
                    <label for="sku">Kode SKU</label>
                    <input type="text" id="sku" name="sku"
                           maxlength="50"
                           placeholder="Contoh: BRG001"
                           value="<?= e($editProduk['sku'] ?? '') ?>">
                </div>

            </div>

            <div class="form-section-title">
                <span>02</span>
                <div>
                    <h4>Harga & Persediaan</h4>
                    <p>Atur harga jual dan jumlah stok produk</p>
                </div>
            </div>

            <div class="product-form-grid">

                <div class="product-field">
                    <label for="price">Harga Normal (Rp) <b>*</b></label>
                    <input type="number" id="price" name="price"
                           min="0" step="0.01" required
                           placeholder="Masukkan harga normal"
                           value="<?= e($editProduk['price'] ?? '') ?>">
                </div>

                <div class="product-field">
                    <label for="discount_price">Harga Diskon (Rp)</label>
                    <input type="number" id="discount_price"
                           name="discount_price" min="0" step="0.01"
                           placeholder="Opsional"
                           value="<?= e($editProduk['discount_price'] ?? '') ?>">
                </div>

                <div class="product-field">
                    <label for="stock">Stok Produk <b>*</b></label>
                    <input type="number" id="stock" name="stock"
                           min="0" step="1" required
                           placeholder="Jumlah stok"
                           value="<?= e($editProduk['stock'] ?? 0) ?>">
                </div>

                <div class="product-field">
                    <label for="weight">Berat Produk (gram)</label>
                    <input type="number" id="weight" name="weight"
                           min="0" step="1"
                           placeholder="Contoh: 1000"
                           value="<?= e($editProduk['weight'] ?? '') ?>">
                </div>

                <div class="product-field">
                    <label for="status">Status Produk</label>
                    <select id="status" name="status">
                        <option value="active"
                            <?= ($editProduk['status'] ?? 'active') === 'active'
                                ? 'selected' : '' ?>>
                            Aktif
                        </option>

                        <option value="inactive"
                            <?= ($editProduk['status'] ?? '') === 'inactive'
                                ? 'selected' : '' ?>>
                            Tidak Aktif
                        </option>
                    </select>
                </div>

            </div>

            <div class="form-section-title">
                <span>03</span>
                <div>
                    <h4>Detail Produk</h4>
                    <p>Informasi tambahan untuk pelanggan</p>
                </div>
            </div>

            <div class="product-form-grid">

                <div class="product-field full">
                    <label for="description">Deskripsi Produk</label>
                    <textarea id="description" name="description"
                              placeholder="Jelaskan informasi dan keunggulan produk..."><?= e($editProduk['description'] ?? '') ?></textarea>
                </div>

                <div class="product-field full">
                    <label for="shipping_info">Informasi Pengiriman</label>
                    <textarea id="shipping_info" name="shipping_info"
                              placeholder="Masukkan informasi pengiriman produk..."><?= e($editProduk['shipping_info'] ?? '') ?></textarea>
                </div>

                <div class="product-field full">
                    <label for="return_policy">Kebijakan Pengembalian</label>
                    <textarea id="return_policy" name="return_policy"
                              placeholder="Masukkan kebijakan pengembalian produk..."><?= e($editProduk['return_policy'] ?? '') ?></textarea>
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="btn-simpan">
                    <?= $editProduk ? '✓ Simpan Perubahan' : '＋ Tambah Produk' ?>
                </button>

                <?php if ($editProduk): ?>
                    <a href="produk.php" class="btn-batal">Batal Edit</a>
                <?php endif; ?>
            </div>

        </form>

    <?php endif; ?>

</section>

<!-- RINGKASAN STOK PRODUK -->
<section class="stock-summary">

    <div class="stock-summary-card stock-safe">
        <div class="stock-summary-icon">📦</div>
        <div class="stock-summary-info">
            <p>Stok Aman</p>
            <h3><?= $jumlahStokAman ?></h3>
        </div>
    </div>

    <div class="stock-summary-card stock-low">
        <div class="stock-summary-icon">⚠️</div>
        <div class="stock-summary-info">
            <p>Stok Menipis</p>
            <h3><?= $jumlahStokMenipis ?></h3>
        </div>
    </div>

    <div class="stock-summary-card stock-empty">
        <div class="stock-summary-icon">🚨</div>
        <div class="stock-summary-info">
            <p>Stok Habis</p>
            <h3><?= $jumlahStokHabis ?></h3>
        </div>
    </div>

</section>

<?php
// Ambil produk yang stoknya menipis atau habis
$sqlProdukPerluRestok = "
    SELECT id, name, stock
    FROM products
    WHERE stock <= 5
    ORDER BY stock ASC, name ASC
";

$resultProdukPerluRestok = mysqli_query(
    $conn,
    $sqlProdukPerluRestok
);

$produkPerluRestok = [];

if ($resultProdukPerluRestok) {
    while ($produkRestok = mysqli_fetch_assoc($resultProdukPerluRestok)) {
        $produkPerluRestok[] = $produkRestok;
    }
}
?>

<?php if (count($produkPerluRestok) > 0): ?>

    <section class="stock-alert">

        <div class="stock-alert-title">
            ⚠️ Peringatan Persediaan Produk
        </div>

        <p style="font-size:13px; color:#7C6A45; margin-bottom:12px;">
            Terdapat <?= count($produkPerluRestok) ?>
            produk yang membutuhkan perhatian.
            Segera lakukan pengisian stok.
        </p>

        <div class="stock-alert-list">

            <?php foreach ($produkPerluRestok as $produkRestok): ?>

                <div class="stock-alert-item">

                    <span>
                        <?= e($produkRestok['name']) ?>
                    </span>

                    <strong>
                        <?php if ((int)$produkRestok['stock'] <= 0): ?>
                            HABIS
                        <?php else: ?>
                            Sisa <?= (int)$produkRestok['stock'] ?> unit
                        <?php endif; ?>
                    </strong>

                </div>

            <?php endforeach; ?>

        </div>

    </section>

<?php else: ?>

    <section class="stock-alert safe">

        <div class="stock-alert-title">
            <span>✓</span>
            Persediaan Produk Aman
        </div>

        <p class="stock-alert-empty">
            Saat ini tidak ada produk dengan stok menipis atau habis.
            Semua persediaan berada di atas batas minimum.
        </p>

    </section>

<?php endif; ?>

        <!-- DAFTAR PRODUK -->
<section class="toolbar">

    <div class="product-list-welcome">
        <span class="welcome-label">DATA PRODUK TOKO</span>
        <h3>Daftar Produk 📋</h3>
        <p>Seluruh produk yang tersimpan di database.</p>
    </div>

    <span class="total-badge">
    <?= $totalProduk ?> Produk
</span>

</section>

        <section class="table-card">

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Nama Produk</th>
                            <th>SKU</th>
                            <th>Kategori</th>
                            <th>Harga</th>
                            <th>Harga Diskon</th>
                            <th>Stok</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($totalProduk > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($p = mysqli_fetch_assoc($resultProduk)): ?>

                            <?php
                                $statusProduk = strtolower(trim($p['status'] ?? ''));
                                $classStatus = 'lain';

                                if ($statusProduk === 'active' || $statusProduk === 'aktif') {
                                    $classStatus = 'aktif';
                                } elseif ($statusProduk === 'inactive' || $statusProduk === 'nonaktif') {
                                    $classStatus = 'nonaktif';
                                }

                                $jumlahStok = (int)$p['stock'];
                                $stokHabis = $jumlahStok <= 0;
                                $stokMenipis = $jumlahStok > 0 && $jumlahStok <= 5;
                            ?>

                            <tr>
                                <td><?= $no++ ?></td>

                                <td class="nama-produk">
                                    <?= e($p['name']) ?>
                                </td>

                                <td>
                                    <span class="sku">
                                        <?= e($p['sku'] ?: '-') ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e($p['category_name'] ?? 'Tanpa kategori') ?>
                                </td>

                                <td class="harga">
                                    <?= rupiah($p['price']) ?>
                                </td>

                                <td class="harga-diskon">
                                    <?= $p['discount_price'] !== null
                                        ? rupiah($p['discount_price'])
                                        : '-' ?>
                                </td>

                                <td>
    <span class="stok <?= $stokHabis ? 'habis' : ($stokMenipis ? 'menipis' : '') ?>">
        <?= $jumlahStok ?>

        <?php if ($stokHabis): ?>
            - Habis
        <?php elseif ($stokMenipis): ?>
            - Menipis
        <?php else: ?>
            - Aman
        <?php endif; ?>
    </span>
</td>

                                <td>
                                    <span class="status <?= $classStatus ?>">
                                        <?= $classStatus === 'aktif' ? 'Aktif' : 'Tidak Aktif' ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="aksi">

                                        <a class="btn-edit"
                                           href="produk.php?edit=<?= (int)$p['id'] ?>">
                                            ✏️ Edit
                                        </a>

                                        <?php if ($p['status'] === 'active'): ?>

                                            <form method="POST" action="produk.php"
                                                  onsubmit="return confirm('Nonaktifkan produk ini? Riwayat data tetap tersimpan.');">

                                                <input type="hidden" name="csrf_token"
                                                       value="<?= e($_SESSION['admin_csrf_token']) ?>">

                                                <input type="hidden" name="aksi"
                                                       value="nonaktifkan">

                                                <input type="hidden" name="id"
                                                       value="<?= (int)$p['id'] ?>">

                                                <button type="submit" class="btn-nonaktif">
                                                    Nonaktifkan
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="kosong">
                                <div class="kosong-icon">📦</div>
                                <strong>Belum Ada Produk</strong>
                                <p>Silakan tambahkan produk pertama toko kamu.</p>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

        <footer>
            © <?= date('Y') ?> SembakoKita. All Rights Reserved.
        </footer>

    </main>

</div>

</body>
</html>
