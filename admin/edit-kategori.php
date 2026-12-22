
<?php
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once "../koneksi.php";

// Cek login admin
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

// Helper keamanan
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, "UTF-8");
}

// Ambil ID kategori
$id = (int)($_GET["id"] ?? 0);

if ($id <= 0) {
    header("Location: kategori.php");
    exit;
}

// Ambil data kategori
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, name, description
     FROM categories
     WHERE id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$kategori = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$kategori) {
    header("Location: kategori.php");
    exit;
}

// Token keamanan form
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Kategori - SembakoKita</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin.css">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Nunito Sans', sans-serif;
            background: #F1F8F6;
            color: #263B3B;
        }

        a {
            text-decoration: none;
        }

        /* SIDEBAR - STANDAR DASHBOARD */
.layout {
    display: flex;
    flex-direction: row;
    align-items: stretch;
    width: 100%;
    min-height: 100vh;
}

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
    flex-shrink: 0;
}

.brand-info h2 {
    margin: 0;
    color: white;
    font-size: 18px;
    font-weight: 900;
    line-height: 1.2;
}

.brand-info span {
    display: inline-block;
    margin-top: 4px;
    color: #B8DCCE;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.7px;
}

.menu-title {
    display: block !important;
    width: 100% !important;
    padding: 0 13px !important;
    margin: 0 0 13px !important;
    color: #91BCAF !important;
    font-size: 10px !important;
    font-weight: 900 !important;
    letter-spacing: 1.5px !important;
    line-height: 1.5 !important;
    text-align: left !important;
}

.sidebar-menu {
    display: flex !important;
    flex-direction: column !important;
    gap: 6px !important;
}

.sidebar-menu a {
    display: flex !important;
    align-items: center !important;
    gap: 12px !important;
    width: 100% !important;
    padding: 13px 14px !important;
    margin: 0 !important;
    border-radius: 11px !important;
    color: #D5E9E1 !important;
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    line-height: normal !important;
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

.menu-icon {
    width: 25px !important;
    min-width: 25px !important;
    font-size: 19px !important;
    text-align: center !important;
    flex-shrink: 0 !important;
}

.sidebar-bottom {
    margin-top: 4px !important;
    padding: 0 !important;
    width: 100% !important;
    background: transparent !important;
}

.sidebar-bottom form {
    width: 100% !important;
    margin: 0 !important;
}

.sidebar-bottom .logout-btn {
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
    font-family: 'Nunito Sans', sans-serif !important;
    font-size: 13px !important;
    font-weight: 700 !important;
    text-align: left !important;
    cursor: pointer;
    transform: none !important;
}

.sidebar-bottom .logout-btn:hover {
    background: rgba(255,255,255,.09) !important;
    color: white !important;
}

        /* =====================================
           MAIN CONTENT
        ===================================== */

       .main {
    flex: 1 1 0;
    width: auto;
    min-width: 0;
    padding: 32px 38px;
    min-height: 100vh;
    background: #F1F8F6;
}

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin: 0;
            font-size: 27px;
            font-weight: 900;
            color: #263B3B;
        }

        .page-header p {
            margin: 5px 0 0;
            color: #81918F;
            font-size: 14px;
        }

        /* TOMBOL */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 11px 17px;
            border-radius: 9px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            border: none;
            cursor: pointer;
            transition: .2s;
            font-family: inherit;
        }

        .btn-back {
            background: #E5EFEC;
            color: #45615C;
        }

        .btn-back:hover {
            background: #D6E7E2;
        }

        .btn-save {
            background: #187D79;
            color: white;
        }

        .btn-save:hover {
            background: #126762;
        }

        /* KARTU FORM */
        .card {
            background: white;
            padding: 28px;
            border-radius: 15px;
            box-shadow: 0 4px 18px rgba(24, 75, 70, .05);
            border: 1px solid #EAF1EF;
            max-width: 850px;
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 25px;
            padding-bottom: 18px;
            border-bottom: 1px solid #EDF2F0;
        }

        .section-icon {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: #E7F5F2;
            color: #187D79;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .card-header h2 {
            margin: 0;
            font-size: 18px;
            font-weight: 900;
        }

        .card-header p {
            margin: 3px 0 0;
            color: #81918F;
            font-size: 12px;
        }

        /* FORM */
        .field {
            margin-bottom: 21px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: 800;
            color: #405653;
        }

        .required {
            color: #F07858;
        }

        input,
        textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #DCE7E3;
            border-radius: 9px;
            font-family: inherit;
            font-size: 13px;
            color: #263B3B;
            background: #FCFEFD;
            outline: none;
            transition: .2s;
        }

        input:focus,
        textarea:focus {
            border-color: #25AFA5;
            box-shadow: 0 0 0 3px rgba(37,175,165,.10);
            background: white;
        }

        textarea {
            min-height: 140px;
            resize: vertical;
        }

        /* AKSI FORM */
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            border-top: 1px solid #EDF2F0;
            padding-top: 22px;
            margin-top: 25px;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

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
}

@media (max-width: 600px) {
    .main {
        padding: 16px;
    }

    .page-header h1 {
        font-size: 23px;
    }

    .card {
        padding: 19px;
    }

    .form-actions {
        flex-direction: column-reverse;
    }

    .form-actions .btn {
        width: 100%;
    }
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
    <a href="kategori.php">🏷️ Kelola Kategori</a>
    <a href="pesanan.php">🛍️ Kelola Pesanan</a>
    <a href="pelanggan.php">👥 Data Pelanggan</a>
    <a href="laporan.php">📊 Laporan Penjualan</a>
    <a href="../index.php">🛒 Kembali ke Toko</a>
</nav>

        <div class="sidebar-bottom">
    <form action="logout.php" method="POST">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION["admin_csrf_token"]) ?>"
        >
        <button type="submit" class="logout-btn">
            🚪 Logout
        </button>
    </form>
</div>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="main">

        <div class="page-header">

            <div>
                <h1>Edit Kategori</h1>
                <p>Perbarui informasi kategori produk SembakoKita.</p>
            </div>

            <a href="kategori.php" class="btn btn-back">
                ← Kembali ke Kategori
            </a>

        </div>

        <section class="card">

            <div class="card-header">

                <div class="section-icon">🏷️</div>

                <div>
                    <h2>Formulir Edit Kategori</h2>
                    <p>Ubah nama dan deskripsi kategori, lalu simpan perubahan.</p>
                </div>

            </div>

            <form action="../proses/edit-kategori.php" method="POST">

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

                <div class="field">

                    <label for="name">
                        Nama Kategori <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        id="name"
                        name="name"
                        maxlength="100"
                        value="<?= e($kategori["name"]) ?>"
                        placeholder="Masukkan nama kategori"
                        required
                    >

                </div>

                <div class="field">

                    <label for="description">Deskripsi Kategori</label>

                    <textarea
                        id="description"
                        name="description"
                        placeholder="Masukkan deskripsi kategori"
                    ><?= e($kategori["description"]) ?></textarea>

                </div>

                <div class="form-actions">

                    <a href="kategori.php" class="btn btn-back">
                        Batal
                    </a>

                    <button type="submit" class="btn btn-save">
                        ✓ Simpan Perubahan
                    </button>

                </div>

            </form>

        </section>

    </main>

</div>

</body>
</html>
