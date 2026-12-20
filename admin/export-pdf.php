
<?php
ob_start();

session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit;
}

// Ambil filter
$cari = trim($_GET['cari'] ?? '');
$jenis = $_GET['jenis'] ?? '';
$tanggal_awal = $_GET['tanggal_awal'] ?? '';
$tanggal_akhir = $_GET['tanggal_akhir'] ?? '';

$where = [];

if ($cari !== '') {
    $cariAman = mysqli_real_escape_string($conn, $cari);
    $where[] = "(p.name LIKE '%$cariAman%' OR sh.description LIKE '%$cariAman%')";
}

if (in_array($jenis, ['IN', 'OUT'], true)) {
    $where[] = "sh.type = '$jenis'";
}

if ($tanggal_awal !== '' &&
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_awal)) {
    $awalAman = mysqli_real_escape_string($conn, $tanggal_awal);
    $where[] = "DATE(sh.created_at) >= '$awalAman'";
}

if ($tanggal_akhir !== '' &&
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_akhir)) {
    $akhirAman = mysqli_real_escape_string($conn, $tanggal_akhir);
    $where[] = "DATE(sh.created_at) <= '$akhirAman'";
}

// Ambil seluruh data sesuai filter
$sql = "SELECT
            sh.id,
            p.name AS nama_produk,
            sh.type,
            sh.quantity,
            sh.description,
            sh.created_at
        FROM stock_histories sh
        LEFT JOIN products p ON p.id = sh.product_id";

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY sh.created_at DESC, sh.id DESC";

$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Gagal mengambil data: " . mysqli_error($conn));
}

// Siapkan isi tabel PDF
$barisTabel = '';
$no = 1;

while ($data = mysqli_fetch_assoc($result)) {
    $tanggal = date('d-m-Y H:i', strtotime($data['created_at']));
    $namaProduk = htmlspecialchars($data['nama_produk'] ?? '-', ENT_QUOTES, 'UTF-8');
    $jenisTransaksi = htmlspecialchars($data['type'], ENT_QUOTES, 'UTF-8');
    $jumlah = (int) $data['quantity'];
    $keterangan = htmlspecialchars($data['description'] ?? '-', ENT_QUOTES, 'UTF-8');

    $barisTabel .= "
        <tr>
            <td>{$no}</td>
            <td>{$tanggal}</td>
            <td>{$namaProduk}</td>
            <td>{$jenisTransaksi}</td>
            <td>{$jumlah}</td>
            <td>{$keterangan}</td>
        </tr>
    ";

    $no++;
}

if ($no === 1) {
    $barisTabel = '
        <tr>
            <td colspan="6" style="text-align:center;">
                Tidak ada data riwayat stok.
            </td>
        </tr>
    ';
}

// HTML laporan
$html = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 10px;
        color: #333;
    }

    h2 {
        text-align: center;
        color: #14532d;
        margin-bottom: 5px;
    }

    .tanggal-cetak {
        text-align: center;
        margin-bottom: 20px;
        color: #666;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th {
        background-color: #166534;
        color: white;
        padding: 8px 5px;
        border: 1px solid #ccc;
    }

    td {
        padding: 7px 5px;
        border: 1px solid #ccc;
    }

    tr:nth-child(even) {
        background-color: #f0fdf4;
    }

    .footer {
        margin-top: 20px;
        text-align: right;
        font-size: 9px;
        color: #666;
    }
</style>
</head>
<body>

<h2>LAPORAN RIWAYAT STOK</h2>
<h2>SEMBAKOKITA</h2>

<div class="tanggal-cetak">
    Dicetak pada: ' . date('d-m-Y H:i') . '
</div>

<table>
    <thead>
        <tr>
            <th>No</th>
            <th>Tanggal</th>
            <th>Nama Produk</th>
            <th>Jenis</th>
            <th>Jumlah</th>
            <th>Keterangan</th>
        </tr>
    </thead>
    <tbody>
        ' . $barisTabel . '
    </tbody>
</table>

<div class="footer">
    SembakoKita - Laporan Riwayat Stok
</div>

</body>
</html>
';

// Buat PDF
$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

// Bersihkan output sebelum mengirim PDF
if (ob_get_length()) {
    ob_end_clean();
}

$dompdf->stream(
    'laporan-riwayat-stok-' . date('Y-m-d') . '.pdf',
    ['Attachment' => true]
);

exit;