<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once "../koneksi.php";

// Cek login admin
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// Token CSRF
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

// Helper keamanan
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Membuat slug kategori
function buatSlugKategori($teks) {
    $teks = strtolower(trim($teks));
    $teks = preg_replace('/[^a-z0-9]+/', '-', $teks);
    return trim($teks, '-');
}

$pesan = "";
$error = "";

// Proses tambah dan ubah status kategori
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["admin_csrf_token"]) ||
        !hash_equals($_SESSION["admin_csrf_token"], $token)
    ) {
        $error = "Permintaan tidak valid. Muat ulang halaman.";
    } else {
        $aksi = $_POST["aksi"] ?? "";

        // TAMBAH KATEGORI
        if ($aksi === "tambah") {
            $nama = trim($_POST["name"] ?? "");
            $deskripsi = trim($_POST["description"] ?? "");

            if ($nama === "" || mb_strlen($nama) > 100) {
                $error = "Nama kategori wajib diisi, maksimal 100 karakter.";
            } else {
                $slug = buatSlugKategori($nama);

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO categories (name, slug, description, status)
                     VALUES (?, ?, ?, 1)"
                );

                if (!$stmt) {
                    $error = "Gagal menyiapkan penambahan kategori.";
                } else {
                    mysqli_stmt_bind_param(
                        $stmt,
                        "sss",
                        $nama,
                        $slug,
                        $deskripsi
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        header("Location: kategori.php?berhasil=1");
                        exit;
                    }

                    $error = "Kategori gagal ditambahkan. Periksa apakah nama atau slug sudah digunakan.";
                    mysqli_stmt_close($stmt);
                }
            }

        // UBAH STATUS KATEGORI
        } elseif ($aksi === "status") {
            $id = (int)($_POST["id"] ?? 0);
            $status = (int)($_POST["status"] ?? -1);

            if ($id > 0 && in_array($status, [0, 1], true)) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE categories SET status = ? WHERE id = ?"
                );

                if (!$stmt) {
                    $error = "Gagal menyiapkan perubahan status kategori.";
                } else {
                    mysqli_stmt_bind_param($stmt, "ii", $status, $id);

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        header("Location: kategori.php?status_diubah=1");
                        exit;
                    }

                    $error = "Status kategori gagal diubah.";
                    mysqli_stmt_close($stmt);
                }
            } else {
                $error = "Data kategori tidak valid.";
            }
        }
    }
}

// Notifikasi
if (isset($_GET["berhasil"])) {
    $pesan = "Kategori berhasil ditambahkan.";
} elseif (isset($_GET["status_diubah"])) {
    $pesan = "Status kategori berhasil diperbarui.";
} elseif (isset($_GET["edit_berhasil"])) {
    $pesan = "Kategori berhasil diperbarui.";
} elseif (isset($_GET["hapus_berhasil"])) {
    $pesan = "Kategori berhasil dihapus.";
} elseif (isset($_GET["kategori_dipakai"])) {
    $error = "Kategori tidak bisa dihapus karena masih memiliki produk.";
} elseif (isset($_GET["hapus_gagal"])) {
    $error = "Kategori gagal dihapus atau tidak ditemukan.";
}

// Ambil data kategori dan jumlah produk
$resultKategori = mysqli_query(
    $conn,
    "SELECT
        c.id,
        c.name,
        c.slug,
        c.description,
        c.status,
        COUNT(p.id) AS jumlah_produk
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY
        c.id,
        c.name,
        c.slug,
        c.description,
        c.status
     ORDER BY c.id DESC"
);

if (!$resultKategori) {
    die("Data kategori gagal ditampilkan. Periksa tabel categories.");
}

// Statistik kategori
$totalKategori = mysqli_num_rows($resultKategori);
$kategoriAktif = 0;
$kategoriNonaktif = 0;
$totalProdukKategori = 0;

$dataKategori = [];

while ($kategori = mysqli_fetch_assoc($resultKategori)) {
    $dataKategori[] = $kategori;

    if ((int)$kategori["status"] === 1) {
        $kategoriAktif++;
    } else {
        $kategoriNonaktif++;
    }

    $totalProdukKategori += (int)$kategori["jumlah_produk"];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Kelola Kategori | SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css">

    <style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: "Nunito Sans", Arial, sans-serif;
    color: #24433D;
    background: #F3F8F5;
}

a {
    text-decoration: none;
}

/* SIDEBAR - STANDAR DASHBOARD */
.sidebar {
    width: 255px;
    min-width: 255px;
    flex: 0 0 255px;
    min-height: 100vh;
    background: #103B34;
    color: white;
    padding: 28px 17px;
    display: flex;
    flex-direction: column;
}

/* BRAND */
.sidebar-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
    padding: 8px 10px 16px;
    border-bottom: 1px solid rgba(255,255,255,.13);
}

.brand-logo {
    width: 46px;
    height: 46px;
    min-width: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #E9F5D8;
    border-radius: 14px;
    font-size: 23px;
}

.brand-info h2 {
    margin: 0;
    color: white;
    font-size: 18px;
    font-weight: 900;
}

.brand-info span {
    display: inline-block;
    margin-top: 4px;
    color: #B8DCCE;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.7px;
}

/* MENU UTAMA */
.menu-title {
    display: block;
    width: 100%;
    padding: 0 13px;
    margin-bottom: 13px;
    color: #91BCAF;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.5px;
    line-height: 1.5;
    text-align: left;
}

/* MENU */
.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 14px;
    border-radius: 11px;
    color: #D5E9E1;
    background: transparent;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    transition: .2s ease;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.09);
    color: white;
}

.sidebar-menu a.active {
    background: #286F5D;
    color: white;
    box-shadow: inset 3px 0 #B9E6C9;
}

/* KONTEN UTAMA */
.main {
    flex: 1;
    min-width: 0;
    width: auto;
    margin-left: 0 !important;
    padding: 30px 38px;
    min-height: 100vh;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 24px;
}

.topbar small {
    color: #637C74;
    font-size: 13px;
}

.admin-label {
    background: rgba(255,255,255,.88);
    padding: 11px 18px;
    border-radius: 30px;
    color: #258F83;
    font-size: 13px;
    font-weight: 900;
    box-shadow: 0 5px 18px rgba(35,90,80,.08);
    backdrop-filter: blur(12px);
}

.page-heading {
    display: inline-block;
    margin-bottom: 25px;
    padding: 20px 27px;
    background: rgba(255,255,255,.82);
    border: 1px solid rgba(255,255,255,.75);
    border-radius: 20px;
    box-shadow: 0 8px 28px rgba(35,90,80,.08);
    backdrop-filter: blur(12px);
}

.page-heading h1 {
    margin: 0 0 7px;
    color: #174D46;
    font-size: 29px;
    font-weight: 900;
}

.page-heading p {
    margin: 0;
    color: #48665E;
    font-size: 14px;
    font-weight: 700;
}

/* NOTIFIKASI */
.notice {
    padding: 13px 17px;
    border-radius: 11px;
    margin-bottom: 18px;
    font-size: 13px;
    font-weight: 700;
    backdrop-filter: blur(10px);
}

.success {
    background: #E3F7EB;
    color: #23734B;
    border: 1px solid #C7EBD6;
}

.failure {
    background: #FFF0ED;
    color: #A63329;
    border: 1px solid #F7D5CE;
}

/* STATISTIK */
.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: rgba(255,255,255,.88);
    padding: 21px;
    border: 1px solid rgba(255,255,255,.8);
    border-radius: 19px;
    box-shadow: 0 8px 25px rgba(35,90,80,.08);
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
    backdrop-filter: blur(12px);
}

.stat-icon {
    width: 52px;
    height: 52px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 15px;
    font-size: 24px;
    flex-shrink: 0;
}

.icon-purple {
    background: #EFEDFF;
}

.icon-green {
    background: #E2F7ED;
}

.icon-orange {
    background: #FFF0E8;
}

.stat-card small {
    color: #718780;
    font-size: 12px;
    font-weight: 700;
}

.stat-card h2 {
    margin: 3px 0 0;
    color: #24433D;
    font-size: 25px;
    font-weight: 900;
}

/* FORM DAN DAFTAR KATEGORI */
.content-grid {
    display: grid;
    grid-template-columns: 340px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

.panel {
    background: rgba(255,255,255,.88);
    padding: 24px;
    border: 1px solid rgba(255,255,255,.8);
    border-radius: 20px;
    box-shadow: 0 8px 28px rgba(35,90,80,.08);
    min-width: 0;
    backdrop-filter: blur(14px);
}

.panel-heading {
    margin-bottom: 20px;
}

.panel-heading h2,
.table-heading h2 {
    margin: 0 0 5px;
    color: #24433D;
    font-size: 18px;
    font-weight: 900;
}

.panel-heading p {
    margin: 0;
    color: #637C74;
    font-size: 12px;
}

label {
    display: block;
    margin: 17px 0 8px;
    color: #35584F;
    font-size: 13px;
    font-weight: 800;
}

input,
textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #D8E6E1;
    border-radius: 12px;
    outline: none;
    font: inherit;
    font-size: 13px;
    color: #263D3A;
    background: rgba(255,255,255,.94);
    transition: .2s;
}

input:focus,
textarea:focus {
    border-color: #258F83;
    box-shadow: 0 0 0 3px rgba(37,143,131,.10);
}

textarea {
    min-height: 105px;
    resize: vertical;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: none;
    border-radius: 11px;
    padding: 12px 17px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

.btn-primary {
    width: 100%;
    margin-top: 20px;
    color: white;
    background: linear-gradient(135deg, #258F83, #176F68);
    box-shadow: 0 6px 15px rgba(37,143,131,.18);
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 9px 20px rgba(37,143,131,.25);
}

.table-panel {
    overflow: hidden;
}

.table-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
}

.table-heading p {
    margin: 0;
    color: #718780;
    font-size: 12px;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

thead {
    background: #F0F7F4;
}

th {
    padding: 14px 13px;
    color: #54736A;
    font-size: 11px;
    font-weight: 900;
    text-align: left;
    letter-spacing: .5px;
    text-transform: uppercase;
    white-space: nowrap;
}

td {
    padding: 15px 13px;
    border-bottom: 1px solid #EAF1EE;
    color: #35584F;
    font-size: 13px;
    vertical-align: middle;
}

tbody tr:hover {
    background: #F8FCFA;
}

.category-name {
    color: #24433D;
    font-weight: 900;
}

.category-slug {
    color: #82958F;
    font-size: 11px;
    margin-top: 4px;
}

.description {
    max-width: 220px;
    color: #718780;
    font-size: 12px;
    line-height: 1.5;
}

.product-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    padding: 6px 10px;
    background: #EEF5F2;
    color: #477166;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 900;
}

.status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 900;
    white-space: nowrap;
}

.status-active {
    background: #E2F7EB;
    color: #23734B;
}

.status-inactive {
    background: #FFF0E8;
    color: #B66A35;
}

.action-group {
    display: flex;
    align-items: center;
    gap: 7px;
}

/* Tombol aksi pada tabel kategori */
.actions {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 6px;
    white-space: nowrap;
}

.actions form {
    display: inline-flex;
    flex-shrink: 0;
    margin: 0;
}

.actions .btn {
    padding: 8px 9px;
    font-size: 10px;
    white-space: nowrap;
}

.btn-purple {
    background: #E8F2FF;
    color: #3974B8;
}

.btn-purple:hover {
    background: #D8E9FF;
}

.btn-gray {
    background: #F0F4F2;
    color: #527168;
}

.btn-gray:hover {
    background: #E2EBE7;
}

.btn-orange {
    background: #FFF0E8;
    color: #B66A35;
}

.btn-orange:hover {
    background: #FFE4D5;
}

.slug {
    color: #718780;
    font-size: 12px;
}

.empty {
    padding: 45px 20px;
    text-align: center;
    color: #82958F;
}

.empty .empty-icon {
    display: block;
    font-size: 38px;
    margin-bottom: 10px;
}

.btn-edit,
.btn-delete,
.btn-status {
    border: none;
    padding: 8px 11px;
    border-radius: 9px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
    white-space: nowrap;
}

.btn-edit {
    background: #E8F2FF;
    color: #3974B8;
}

.btn-edit:hover {
    background: #D8E9FF;
}

.btn-delete {
    background: #FFF0ED;
    color: #B94D42;
}

.btn-delete:hover {
    background: #FFE0DA;
}

.btn-status {
    background: #F0F4F2;
    color: #527168;
}

.btn-status:hover {
    background: #E2EBE7;
}

.empty-state {
    padding: 45px 20px;
    text-align: center;
    color: #82958F;
}

.empty-state .empty-icon {
    font-size: 38px;
    margin-bottom: 10px;
}

.empty-state h3 {
    margin: 0 0 6px;
    color: #35584F;
    font-size: 16px;
}

.empty-state p {
    margin: 0;
    font-size: 12px;
}

/* MODAL EDIT */
.modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 1000;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(18, 49, 43, .48);
    backdrop-filter: blur(5px);
}

.modal-overlay.show {
    display: flex;
}

.modal {
    width: 100%;
    max-width: 460px;
    padding: 27px;
    background: white;
    border-radius: 20px;
    box-shadow: 0 20px 60px rgba(0,0,0,.18);
    animation: modalIn .2s ease;
}

@keyframes modalIn {
    from {
        opacity: 0;
        transform: translateY(12px) scale(.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.modal-header h2 {
    margin: 0;
    color: #174D46;
    font-size: 19px;
    font-weight: 900;
}

.modal-close {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 50%;
    background: #F0F5F2;
    color: #527168;
    font-size: 18px;
    cursor: pointer;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    margin-top: 22px;
}

.btn-cancel {
    background: #EEF3F0;
    color: #527168;
}

.btn-save {
    background: #258F83;
    color: white;
}

/* RESPONSIVE */
@media (max-width: 1100px) {
    .main {
        padding: 25px;
    }

    .content-grid {
        grid-template-columns: 300px minmax(0, 1fr);
        gap: 16px;
    }

    .panel {
        padding: 20px;
    }
}

@media (max-width: 850px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        min-width: 0;
        flex: none;
        min-height: auto;
        padding: 18px;
    }

    .sidebar-bottom {
        display: none;
    }

    .sidebar-menu {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .main {
        width: 100%;
        padding: 22px;
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .main {
        padding: 16px;
    }

    .topbar {
        align-items: flex-start;
    }

    .page-heading {
        width: 100%;
        padding: 17px 20px;
    }

    .page-heading h1 {
        font-size: 24px;
    }

    .stats {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .stat-card {
        padding: 16px;
    }

    .panel {
        padding: 18px;
    }

    .table-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}

/* PERBAIKAN POSISI SIDEBAR DAN KONTEN */
.layout {
    display: flex !important;
    flex-direction: row !important;
    align-items: stretch;
    width: 100%;
    min-height: 100vh;
}

.sidebar {
    position: relative !important;
    top: auto !important;
    left: auto !important;
    align-self: stretch;
    flex: 0 0 255px !important;
    width: 255px !important;
    min-width: 255px !important;
    min-height: 100vh;
}

.main {
    flex: 1 1 auto !important;
    width: calc(100% - 255px) !important;
    min-width: 0;
    margin: 0 !important;
}

@media (max-width: 850px) {
    .layout {
        flex-direction: column !important;
    }

    .sidebar {
        width: 100% !important;
        min-width: 0 !important;
        min-height: auto;
        flex: none !important;
    }

    .main {
        width: 100% !important;
    }
}
/* ==========================================
   HEADER KATEGORI - GREEN GRADIENT
========================================== */

.category-header {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 27px 30px;
    margin-bottom: 27px;
    border-radius: 20px;
    background: linear-gradient(115deg, #155C49, #25866A, #55AD83);
    box-shadow: 0 8px 22px rgba(27, 78, 61, .13);
}

.category-eyebrow {
    display: block;
    color: #C8EBDD;
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 1.8px;
    margin-bottom: 7px;
}

.category-header h1 {
    color: #FFFFFF;
    font-size: 27px;
    font-weight: 900;
    margin: 0 0 5px;
}

.category-header p {
    color: #E0F4E9;
    font-size: 13px;
    margin: 0;
}

.category-header-icon {
    width: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    background: rgba(255,255,255,.17);
    border: 1px solid rgba(255,255,255,.23);
    border-radius: 17px;
    font-size: 29px;
}

/* ==========================================
   BACKGROUND KARTU STATISTIK
========================================== */

.main .stats .stat-card:nth-child(1) {
    background: linear-gradient(120deg, #DDF3E4, #F2FAF3) !important;
    border: 1px solid #BFE2CA !important;
}

.main .stats .stat-card:nth-child(2) {
    background: linear-gradient(120deg, #FFF0D2, #FFFAEF) !important;
    border: 1px solid #F0D9A9 !important;
}

.main .stats .stat-card:nth-child(3) {
    background: linear-gradient(120deg, #E2EBFA, #F5F8FF) !important;
    border: 1px solid #C9D8F0 !important;
}

/* IKON STATISTIK */
.main .stats .icon-purple {
    background: #C5E9D0 !important;
}

.main .stats .icon-green {
    background: #F8DFAF !important;
}

.main .stats .icon-orange {
    background: #CFDDF5 !important;
}

/* ANGKA STATISTIK */
.main .stats .stat-card:nth-child(1) h2 {
    color: #26764A !important;
}

.main .stats .stat-card:nth-child(2) h2 {
    color: #A97520 !important;
}

.main .stats .stat-card:nth-child(3) h2 {
    color: #5275A5 !important;
}

/* EFEK HOVER */
.main .stats .stat-card {
    transition: .2s ease;
}

.main .stats .stat-card:hover {
    transform: translateY(-3px);
}

/* RESPONSIVE */
@media (max-width: 600px) {
    .category-header {
        padding: 21px 19px;
    }

    .category-header h1 {
        font-size: 22px;
    }

    .category-header-icon {
        width: 48px;
        height: 48px;
        font-size: 23px;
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

    <div class="sidebar-brand">
        <div class="brand-logo">🛒</div>
        <div class="brand-info">
            <h2>SembakoKita</h2>
            <span>ADMIN PANEL</span>
        </div>
    </div>

    <div class="menu-title">MENU UTAMA</div>

    <nav class="sidebar-menu">
        <a href="dashboard.php">▦ Dashboard</a>
        <a href="produk.php">📦 Kelola Produk</a>
        <a href="riwayat-stok.php">📋 Riwayat Stok</a>
        <a href="kategori.php" class="active">🏷️ Kelola Kategori</a>
        <a href="pesanan.php">🛍️ Kelola Pesanan</a>
        <a href="pelanggan.php">👥 Data Pelanggan</a>
        <a href="laporan.php">📊 Laporan Penjualan</a>
        <a href="../index.php">🛒 Kembali ke Toko</a>
</nav>

<div class="sidebar-bottom">
    <a href="logout.php">🚪 Logout</a>
</div>

</aside>
<!-- MAIN CONTENT -->
<main class="main">

    <header class="category-header">
    <div>
        <span class="category-eyebrow">MANAJEMEN TOKO SEMBAKOKITA</span>
        <h1>Kelola Kategori 🏷️</h1>
        <p>Atur dan kelompokkan produk berdasarkan kategori toko.</p>
    </div>
    <div class="category-header-icon">🏷️</div>
</header>

    <!-- NOTIFIKASI -->
    <?php if ($pesan !== ""): ?>
        <div class="notice success">
            ✓ <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="notice failure">
            ⚠ <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-icon icon-purple">🏷️</div>
            <div>
                <small>Total Kategori</small>
                <h2><?= $totalKategori ?></h2>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-green">✓</div>
            <div>
                <small>Kategori Aktif</small>
                <h2><?= $kategoriAktif ?></h2>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-orange">📦</div>
            <div>
                <small>Total Produk dalam Kategori</small>
                <h2><?= $totalProdukKategori ?></h2>
            </div>
        </div>

    </section>

    <!-- FORM DAN DAFTAR KATEGORI -->
    <section class="content-grid">

        <!-- FORM TAMBAH KATEGORI -->
        <div class="panel">

            <div class="panel-heading">
                <h2>✨ Tambah Kategori</h2>
                <p>Tambahkan kelompok produk baru ke toko.</p>
            </div>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION["admin_csrf_token"]) ?>"
                >

                <input type="hidden" name="aksi" value="tambah">

                <label for="name">Nama Kategori *</label>

                <input
                    type="text"
                    id="name"
                    name="name"
                    maxlength="100"
                    placeholder="Contoh: Bahan Pokok Utama"
                    required
                >

                <label for="description">Deskripsi Kategori</label>

                <textarea
                    id="description"
                    name="description"
                    placeholder="Jelaskan kategori produk ini..."
                ></textarea>

                <button type="submit" class="btn btn-primary btn-submit">
                    + Tambah Kategori
                </button>

            </form>

        </div>

        <!-- DAFTAR KATEGORI -->
        <div class="panel">

            <div class="table-heading">
                <h2>Daftar Kategori</h2>

                <span class="total-label">
                    <?= $totalKategori ?> Kategori
                </span>
            </div>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Kategori</th>
                            <th>Slug</th>
                            <th>Produk</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($totalKategori > 0): ?>

                            <?php foreach ($dataKategori as $kategori): ?>

                                <?php
                                    $aktif = (int)$kategori["status"] === 1;
                                ?>

                                <tr>

                                    <td>
                                        #<?= (int)$kategori["id"] ?>
                                    </td>

                                    <td>
                                        <div class="category-name">
                                            <?= e($kategori["name"]) ?>
                                        </div>

                                        <?php if (!empty($kategori["description"])): ?>
                                            <small class="description">
                                                <?= e($kategori["description"]) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="slug">
                                            <?= e($kategori["slug"] ?? "-") ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="product-count">
                                            <?= (int)$kategori["jumlah_produk"] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="status <?= $aktif ? "status-active" : "status-inactive" ?>">
                                            <?= $aktif ? "● Aktif" : "● Tidak Aktif" ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="actions">

                                            <a
                                                href="edit-kategori.php?id=<?= (int)$kategori["id"] ?>"
                                                class="btn btn-purple"
                                            >
                                                Edit
                                            </a>

                                            <form
                                                action="../proses/hapus-kategori.php"
                                                method="POST"
                                                onsubmit="return confirm('Yakin ingin menghapus kategori ini?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION["admin_csrf_token"]) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int)$kategori["id"] ?>"
                                                >

                                                <button type="submit" class="btn btn-gray">
                                                    Hapus
                                                </button>

                                            </form>

                                            <form
                                                method="POST"
                                                onsubmit="return confirm('Ubah status kategori ini?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION["admin_csrf_token"]) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="aksi"
                                                    value="status"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int)$kategori["id"] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="status"
                                                    value="<?= $aktif ? 0 : 1 ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn <?= $aktif ? "btn-orange" : "btn-primary" ?>"
                                                >
                                                    <?= $aktif ? "Nonaktifkan" : "Aktifkan" ?>
                                                </button>

                                            </form>

                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6">
                                    <div class="empty">
                                        <span class="empty-icon">🏷️</span>
                                        Belum ada kategori yang ditambahkan.
                                    </div>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </section>

</main>

</div>

</body>
</html>