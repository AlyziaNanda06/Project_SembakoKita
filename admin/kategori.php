
<?php
session_start();
require_once "../koneksi.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function buatSlugKategori($teks) {
    $teks = strtolower(trim($teks));
    $teks = preg_replace('/[^a-z0-9]+/', '-', $teks);
    return trim($teks, '-');
}

$pesan = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["admin_csrf_token"], $token)) {
        $error = "Permintaan tidak valid. Muat ulang halaman.";
    } else {
        $aksi = $_POST["aksi"] ?? "";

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
        } elseif ($aksi === "status") {
            $id = (int) ($_POST["id"] ?? 0);
            $status = (int) ($_POST["status"] ?? -1);

            if ($id > 0 && in_array($status, [0, 1], true)) {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE categories SET status = ? WHERE id = ?"
                );

                mysqli_stmt_bind_param($stmt, "ii", $status, $id);

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    header("Location: kategori.php?status_diubah=1");
                    exit;
                }

                $error = "Status kategori gagal diubah.";
                mysqli_stmt_close($stmt);
            } else {
                $error = "Data kategori tidak valid.";
            }
        }
    }
}

if (isset($_GET["berhasil"])) {
    $pesan = "Kategori berhasil ditambahkan.";
} elseif (isset($_GET["status_diubah"])) {
    $pesan = "Status kategori berhasil diperbarui.";
}

$resultKategori = mysqli_query(
    $conn,
    "SELECT c.id, c.name, c.slug, c.description, c.status,
            COUNT(p.id) AS jumlah_produk
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.slug, c.description, c.status
     ORDER BY c.id DESC"
);

if (!$resultKategori) {
    die("Data kategori gagal ditampilkan. Periksa tabel categories.");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kelola Kategori | Sembako-Kita</title>
    <link rel="stylesheet" href="admin.css">

    <style>
        /* SIDEBAR DAN KONTEN ADMIN */
        .admin-layout {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            flex: 0 0 260px;
            width: 260px;
            min-height: 100vh;
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
        }

        .sidebar-menu {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 10px;
            white-space: nowrap;
        }

        .sidebar-menu a.active {
            background: rgba(255,255,255,.17);
            color: white;
        }

        .sidebar-bottom {
            margin-top: auto;
        }

        .admin-content {
            flex: 1;
            min-width: 0;
            padding: 30px;
        }

        .admin-content > header {
            background: white;
            color: #263B3B;
            padding: 18px 24px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .admin-content > main {
            max-width: none;
            margin: 0;
            padding: 0;
        }

        /* KONTEN KATEGORI */
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Nunito Sans', sans-serif;
            background: #F4F8F7;
            color: #263B3B;
        }

        .admin-content h1 {
            margin-top: 0;
        }

        .admin-content .panel {
            background: white;
            padding: 24px;
            margin-bottom: 24px;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(0,0,0,.04);
        }

        .admin-content label {
            display: block;
            margin: 15px 0 7px;
            font-weight: bold;
            font-size: 14px;
        }

        .admin-content input,
        .admin-content textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #D5DFDD;
            border-radius: 7px;
            font: inherit;
        }

        .admin-content textarea {
            min-height: 85px;
            resize: vertical;
        }

        .admin-content button,
        .admin-content .button {
            display: inline-block;
            padding: 10px 14px;
            border: none;
            border-radius: 7px;
            background: #359FA0;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-weight: bold;
            font-family: inherit;
        }

        .admin-content .orange {
            background: #FF8C52;
        }

        .admin-content .gray {
            background: #687776;
        }

        .admin-content .notice {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .admin-content .success {
            background: #E3F6ED;
            color: #216B48;
        }

        .admin-content .failure {
            background: #FFF0ED;
            color: #A63329;
        }

        .admin-content .table-wrap {
            overflow-x: auto;
        }

        .admin-content table {
            width: 100%;
            min-width: 700px;
            border-collapse: collapse;
        }

        .admin-content th,
        .admin-content td {
            padding: 13px;
            border-bottom: 1px solid #E7EEEC;
            text-align: left;
            font-size: 14px;
        }

        .admin-content th {
            background: #F1F8F7;
        }

        .admin-content .status {
            padding: 5px 8px;
            border-radius: 5px;
            background: #E3F6ED;
            color: #216B48;
            font-size: 12px;
        }

        .admin-content .inactive {
            background: #EEE;
            color: #666;
        }

        .admin-content .inline-form {
            margin: 0;
        }
        /* FORM TAMBAH KATEGORI */
.category-form-grid {
    display: grid;
    grid-template-columns: 1fr 1.5fr;
    gap: 20px;
    align-items: start;
}

.category-form-grid .form-field {
    min-width: 0;
}

.category-form-grid label {
    margin-top: 0;
}

.category-form-grid textarea {
    min-height: 46px;
    height: 46px;
}

.category-form-action {
    margin-top: 18px;
}

.category-form-action button {
    min-width: 170px;
}

/* RESPONSIVE */
@media (max-width: 600px) {
    .category-form-grid {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .category-form-action button {
        width: 100%;
    }
}
        @media (max-width: 760px) {
            .sidebar {
                flex-basis: 190px;
                width: 190px;
            }

            .admin-content {
                padding: 15px;
            }
        }

        @media (max-width: 600px) {
            .admin-layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                min-width: 0;
                height: auto;
                min-height: auto;
                position: relative;
            }

            .admin-content .panel {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <h2>🌱 SembakoKita</h2>
            <p>Admin Panel</p>
        </div>

        <nav class="sidebar-menu">

            <a href="dashboard.php">
                <span class="menu-icon">▦</span>
                Dashboard
            </a>

            <a href="produk.php">
                <span class="menu-icon">📦</span>
                Kelola Produk
            </a>

            <a href="kategori.php" class="active">
                <span class="menu-icon">🧾</span>
                Kelola Kategori
            </a>

            <a href="pesanan.php">
                <span class="menu-icon">🛒</span>
                Kelola Pesanan
            </a>

            <a href="pelanggan.php">
                <span class="menu-icon">👥</span>
                Data Pelanggan
            </a>

            <a href="laporan.php">
                <span class="menu-icon">📊</span>
                Laporan Penjualan
            </a>

            <a href="../index.php">
                <span class="menu-icon">🌐</span>
                Lihat Website
            </a>

        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php">
                <span class="menu-icon">↪</span>
                Logout
            </a>
        </div>

    </aside>

    <!-- KONTEN UTAMA -->
    <main class="admin-content">

        <h1>Kelola Kategori</h1>
        <p>Atur kategori untuk mengelompokkan produk toko.</p>

        <?php if ($pesan !== ""): ?>
            <div class="notice success">
                <?= e($pesan) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="notice failure">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <section class="panel">
            <h2>Tambah Kategori Baru</h2>

            
            
                
<form method="POST">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= e($_SESSION["admin_csrf_token"]) ?>"
    >

    <input type="hidden" name="aksi" value="tambah">

    <div class="category-form-grid">

        <div class="form-field">
            <label for="name">Nama Kategori *</label>

            <input
                type="text"
                id="name"
                name="name"
                maxlength="100"
                placeholder="Contoh: Bahan Pokok Utama"
                required
            >
        </div>

        <div class="form-field">
            <label for="description">Deskripsi Kategori</label>

            <textarea
                id="description"
                name="description"
                placeholder="Jelaskan kategori produk ini..."
            ></textarea>
        </div>

    </div>

    <div class="category-form-action">
        <button type="submit">Tambah Kategori</button>
    </div>

</form>
        </section>

        <section class="panel">

            <h2>Daftar Kategori</h2>

            <div class="table-wrap">
                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama Kategori</th>
                            <th>Slug</th>
                            <th>Jumlah Produk</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (mysqli_num_rows($resultKategori) > 0): ?>

                            <?php while ($kategori = mysqli_fetch_assoc($resultKategori)): ?>

                                <tr>
                                    <td><?= e($kategori["id"]) ?></td>

                                    <td>
                                        <strong>
                                            <?= e($kategori["name"]) ?>
                                        </strong>

                                        <?php if (!empty($kategori["description"])): ?>
                                            <br>
                                            <small>
                                                <?= e($kategori["description"]) ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>

                                    <td><?= e($kategori["slug"] ?? "-") ?></td>

                                    <td><?= e($kategori["jumlah_produk"]) ?></td>

                                    <td>
                                        <span class="status <?= (int)$kategori["status"] === 1 ? "" : "inactive" ?>">
                                            <?= (int)$kategori["status"] === 1 ? "Aktif" : "Tidak Aktif" ?>
                                        </span>
                                    </td>

                                    <td>
                                        <form
                                            method="POST"
                                            class="inline-form"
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
                                                value="<?= e($kategori["id"]) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="status"
                                                value="<?= (int)$kategori["status"] === 1 ? 0 : 1 ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="<?= (int)$kategori["status"] === 1 ? "orange" : "gray" ?>"
                                            >
                                                <?= (int)$kategori["status"] === 1 ? "Nonaktifkan" : "Aktifkan" ?>
                                            </button>

                                        </form>
                                    </td>
                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6">Belum ada kategori.</td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>
            </div>

        </section>

    </main>

</div>

</body>
</html>
