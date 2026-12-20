<?php
ob_start();
session_name("SEMBAKOKITA_ADMIN");
session_start();

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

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

$sql = "SELECT
            sh.id,
            sh.product_id,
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

// Buat file Excel
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Riwayat Stok');

// Judul
$sheet->mergeCells('A1:F1');
$sheet->setCellValue('A1', 'LAPORAN RIWAYAT STOK SEMBAKOKITA');
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
$sheet->getStyle('A1')->getAlignment()
    ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

// Header tabel
$headers = [
    'No',
    'Tanggal',
    'Nama Produk',
    'Jenis Transaksi',
    'Jumlah',
    'Keterangan'
];

$kolom = 'A';
foreach ($headers as $header) {
    $sheet->setCellValue($kolom . '3', $header);
    $kolom++;
}

$sheet->getStyle('A3:F3')->getFont()->setBold(true);
$sheet->getStyle('A3:F3')->getAlignment()
    ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

// Isi data
$no = 1;
$baris = 4;

while ($data = mysqli_fetch_assoc($result)) {
    $sheet->setCellValue('A' . $baris, $no++);
    $sheet->setCellValue('B' . $baris, $data['created_at']);

    $sheet->setCellValueExplicit(
        'C' . $baris,
        $data['nama_produk'] ?? '-',
        DataType::TYPE_STRING
    );

    $sheet->setCellValue('D' . $baris, $data['type']);
    $sheet->setCellValue('E' . $baris, $data['quantity']);

    $sheet->setCellValueExplicit(
        'F' . $baris,
        $data['description'] ?? '-',
        DataType::TYPE_STRING
    );

    $baris++;
}

// Atur lebar kolom
foreach (range('A', 'F') as $kolom) {
    $sheet->getColumnDimension($kolom)->setAutoSize(true);
}

// Beri border pada tabel
if ($baris > 4) {
    $sheet->getStyle('A3:F' . ($baris - 1))
        ->getBorders()->getAllBorders()
        ->setBorderStyle(
            \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN
        );
}
// Unduh Excel
$namaFile = 'laporan-riwayat-stok-' . date('Y-m-d') . '.xlsx';

$tempFile = tempnam(sys_get_temp_dir(), 'excel_');

$writer = new Xlsx($spreadsheet);
$writer->save($tempFile);

// Bersihkan output sebelum mengirim file
if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');
header('Cache-Control: max-age=0');
header('Content-Length: ' . filesize($tempFile));

readfile($tempFile);
unlink($tempFile);
exit;