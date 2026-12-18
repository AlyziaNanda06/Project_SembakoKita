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
                    } else {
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
                    }

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        header('Location: produk.php?berhasil=1');
                        exit;
                    }

                    if (mysqli_stmt_errno($stmt) === 1062) {
                        $error = 'Kode SKU atau slug sudah digunakan. Periksa data produk.';
                    } else {
                        $error = 'Produk gagal disimpan. Periksa kembali data database.';
                    }

                    mysqli_stmt_close($stmt);
                }
            }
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

        /* SIDEBAR */
        .sidebar {
            width: 255px;
            min-height: 100vh;
            background: linear-gradient(180deg, #219F97, #187D79);
            color: white;
            padding: 28px 18px;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px;
            margin-bottom: 42px;
        }

        .brand-icon {
            width: 45px;
            height: 45px;
            background: white;
            color: var(--teal-dark);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .brand h2 {
            font-size: 20px;
            font-weight: 900;
        }

        .brand span {
            font-size: 10px;
            letter-spacing: 2px;
            opacity: .8;
        }

        .menu-label {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            color: #C3E9E4;
            padding: 0 13px;
            margin-bottom: 13px;
        }

        .menu {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 13px 15px;
            color: #E0F5F1;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            transition: .25s;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.19);
            color: white;
            transform: translateX(3px);
        }

        .menu-icon {
            width: 25px;
            font-size: 19px;
            text-align: center;
        }

        .sidebar-bottom {
            margin-top: auto;
            background: rgba(255,255,255,.13);
            padding: 16px;
            border-radius: 15px;
        }

        .sidebar-bottom strong {
            display: block;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .sidebar-bottom p {
            font-size: 11px;
            color: #D6EFEB;
            line-height: 1.6;
        }

        /* KONTEN */
        .content {
            flex: 1;
            min-width: 0;
            padding: 30px 38px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }

        .topbar h1 {
            font-size: 25px;
            font-weight: 900;
        }

        .topbar p {
            color: var(--muted);
            font-size: 13px;
            margin-top: 4px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            background: white;
            padding: 9px 15px;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(36,80,70,.05);
        }

        .profile-icon {
            width: 39px;
            height: 39px;
            background: #DDF5EF;
            color: var(--teal-dark);
            border-radius: 12px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .profile-info strong {
            display: block;
            font-size: 13px;
        }

        .profile-info span {
            color: var(--muted);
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
            gap: 17px;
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

/* BACKGROUND */
body {
    background:
        linear-gradient(rgba(239,250,244,.18), rgba(239,250,244,.18)),
        url("../static/sembako.png") center center / cover fixed no-repeat !important;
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


/* ==========================================
   SIDEBAR FINAL - SAMA PERSIS DENGAN DASHBOARD
========================================== */

.sidebar {
    background: linear-gradient(
        160deg,
        #176F68 0%,
        #12564F 65%,
        #104B45 100%
    ) !important;

    width: 255px !important;
    min-width: 255px !important;
    flex: 0 0 255px !important;
    min-height: 100vh;
    padding: 28px 17px !important;

    color: #FFFFFF;
    display: flex;
    flex-direction: column;

    box-shadow: 7px 0 25px rgba(15, 65, 57, .13);
}

/* LOGO DAN NAMA TOKO */

.sidebar-brand {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px;
    margin-bottom: 38px;
}

.brand-logo {
    width: 48px;
    height: 48px;
    min-width: 48px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: #FFF0C5;
    border-radius: 16px;

    font-size: 25px;

    box-shadow: 0 5px 13px rgba(0,0,0,.12);
}

.brand-info h2 {
    color: white;
    font-size: 19px;
    font-weight: 900;
    line-height: 1.3;
}

.brand-info span {
    display: inline-block;
    margin-top: 3px;
    color: #C5E9DF;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
}

/* JUDUL MENU */

.menu-title {
    color: #BDE6DC;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1.6px;
    padding: 0 13px;
    margin-bottom: 13px;
}

/* DAFTAR MENU */

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;

    width: 100%;
    padding: 13px 14px;

    border-radius: 12px;
    color: #E2F4EF;

    font-size: 13px;
    font-weight: 700;

    text-decoration: none;
    white-space: nowrap;

    transition: .25s ease;
}

/* MENU AKTIF DAN HOVER */

.sidebar-menu a:hover,
.sidebar-menu a.active {
    background: rgba(255,255,255,.19);
    color: #FFFFFF;
    transform: translateX(4px);
}

/* BAGIAN BAWAH SIDEBAR */

.sidebar-bottom {
    margin-top: auto;
    padding: 12px 8px 0;

    display: flex;
    flex-direction: column;
    gap: 14px;

    background: transparent;
}

.btn-kembali {
    display: flex;
    align-items: center;
    justify-content: center;

    padding: 12px;

    border-radius: 11px;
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

/* INFORMASI TOKO */

.sidebar-info {
    background: rgba(255,255,255,.13);
    padding: 16px;
    border-radius: 15px;
}

.sidebar-info strong {
    display: block;
    font-size: 13px;
    margin-bottom: 5px;
    color: white;
}

.sidebar-info p {
    font-size: 11px;
    color: #D6EFEB;
    line-height: 1.6;
}

/* RESPONSIVE */

@media (max-width: 700px) {
    .layout {
        flex-direction: column !important;
    }

    .sidebar {
        width: 100% !important;
        min-width: 0 !important;
        min-height: auto;
        flex: none !important;
    }

    .sidebar-menu {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 7px;
    }

    .sidebar-menu a {
        justify-content: center;
        text-align: center;
        white-space: normal;
        padding: 11px 4px;
        font-size: 11px;
    }

    .sidebar-menu a:hover,
    .sidebar-menu a.active {
        transform: none;
    }
}
/* MEMPERBAIKI POSISI SIDEBAR DAN KONTEN */
body .layout {
    display: flex !important;
    flex-direction: row !important;
    align-items: stretch;
    min-height: 100vh;
    width: 100%;
}

body .layout > .sidebar {
    flex: 0 0 255px !important;
    width: 255px !important;
}

body .layout > .content {
    flex: 1 1 0 !important;
    min-width: 0 !important;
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
    <div class="sidebar-menu">
        <div class="menu-title">MENU UTAMA</div>

        <a href="dashboard.php">▦ Dashboard</a>
        <a href="produk.php" class="active">📦 Kelola Produk</a>
        <a href="kategori.php">🏷️ Kelola Kategori</a>
        <a href="pesanan.php">🛍️ Kelola Pesanan</a>
        <a href="pelanggan.php">👥 Data Pelanggan</a>
        <a href="laporan.php">📊 Laporan Penjualan</a>
        <a href="../index.php">🛒 Kembali ke Toko</a>
    </div>

    <!-- INFORMASI TOKO -->
    <div class="sidebar-bottom">
        <div class="sidebar-info">
            <strong>🌱 SembakoKita</strong>
            <p>Belanja kebutuhan sehari-hari jadi lebih mudah dan hemat.</p>
        </div>
    </div>

</aside>
    
    <!-- KONTEN -->
    <main class="content">

        <header class="topbar">
            <div>
                <h1>Kelola Produk</h1>
                <p>Atur dan pantau seluruh produk toko kamu.</p>
            </div>

            <div class="admin-profile">
                <div class="profile-icon">👤</div>
                <div class="profile-info">
                    <strong>Administrator</strong>
                    <span>Admin SembakoKita</span>
                </div>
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

            <h3>
                <?= $editProduk ? '✏️ Edit Produk' : '➕ Tambah Produk Baru' ?>
            </h3>

            <p>Isi informasi produk yang ingin ditambahkan atau diperbarui.</p>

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

                    <div class="product-form-grid">

                        <div class="product-field">
                            <label for="name">Nama Produk *</label>
                            <input type="text" id="name" name="name"
                                   maxlength="150" required
                                   value="<?= e($editProduk['name'] ?? '') ?>">
                        </div>

                        <div class="product-field">
                            <label for="category_id">Kategori *</label>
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
                                   value="<?= e($editProduk['sku'] ?? '') ?>">
                        </div>

                        <div class="product-field">
                            <label for="price">Harga Normal (Rp) *</label>
                            <input type="number" id="price" name="price"
                                   min="0" step="0.01" required
                                   value="<?= e($editProduk['price'] ?? '') ?>">
                        </div>

                        <div class="product-field">
                            <label for="discount_price">Harga Diskon (Rp)</label>
                            <input type="number" id="discount_price"
                                   name="discount_price" min="0" step="0.01"
                                   value="<?= e($editProduk['discount_price'] ?? '') ?>">
                        </div>

                        <div class="product-field">
                            <label for="stock">Stok *</label>
                            <input type="number" id="stock" name="stock"
                                   min="0" step="1" required
                                   value="<?= e($editProduk['stock'] ?? 0) ?>">
                        </div>

                        <div class="product-field">
                            <label for="weight">Berat (gram)</label>
                            <input type="number" id="weight" name="weight"
                                   min="0" step="1"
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

                        <div class="product-field full">
                            <label for="description">Deskripsi Produk</label>
                            <textarea id="description" name="description"><?= e($editProduk['description'] ?? '') ?></textarea>
                        </div>

                        <div class="product-field full">
                            <label for="shipping_info">Informasi Pengiriman</label>
                            <textarea id="shipping_info" name="shipping_info"><?= e($editProduk['shipping_info'] ?? '') ?></textarea>
                        </div>

                        <div class="product-field full">
                            <label for="return_policy">Kebijakan Pengembalian</label>
                            <textarea id="return_policy" name="return_policy"><?= e($editProduk['return_policy'] ?? '') ?></textarea>
                        </div>

                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-simpan">
                            <?= $editProduk ? 'Simpan Perubahan' : 'Tambah Produk' ?>
                        </button>

                        <?php if ($editProduk): ?>
                            <a href="produk.php" class="btn-batal">Batal Edit</a>
                        <?php endif; ?>
                    </div>

                </form>

            <?php endif; ?>

        </section>

        <!-- DAFTAR PRODUK -->
<section class="toolbar">

    <div>
        <h3>Daftar Produk</h3>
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

                                $stokHabis = (int)$p['stock'] <= 0;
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
                                    <span class="stok <?= $stokHabis ? 'habis' : '' ?>">
                                        <?= (int)$p['stock'] ?>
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
