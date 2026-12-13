<?php

include '../../config/auth.php';
include '../../config/database.php';

require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Jakarta');

// =====================================
// 1. VALIDASI FILTER
// =====================================

$bulan = filter_input(INPUT_GET, 'bulan', FILTER_VALIDATE_INT);
$tahun = filter_input(INPUT_GET, 'tahun', FILTER_VALIDATE_INT);

$bulan = $bulan ?: (int) date('m');
$tahun = $tahun ?: (int) date('Y');

if ($bulan < 1 || $bulan > 12 || $tahun < 2020 || $tahun > (int) date('Y')) {
    die('Periode laporan tidak valid.');
}

$cari = trim($_GET['cari'] ?? '');

$awalBulan = sprintf('%04d-%02d-01', $tahun, $bulan);
$akhirBulan = date('Y-m-t', strtotime($awalBulan));

// Jangan menghitung tanggal yang belum terjadi.
$batasTanggal = min($akhirBulan, date('Y-m-d'));

// =====================================
// 2. HITUNG HARI EFEKTIF (SENIN-JUMAT)
// =====================================

$totalHariEfektif = 0;

$tanggalMulai = new DateTime($awalBulan);
$tanggalBatas = new DateTime($batasTanggal);

if ($tanggalMulai <= $tanggalBatas) {
    $periode = new DatePeriod(
        $tanggalMulai,
        new DateInterval('P1D'),
        (clone $tanggalBatas)->modify('+1 day')
    );

    foreach ($periode as $tanggal) {
        if ((int) $tanggal->format('N') <= 5) {
            $totalHariEfektif++;
        }
    }
}

// =====================================
// 3. AMBIL DATA ABSENSI
// =====================================

$like = "%{$cari}%";

$sql = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        s.nis,

        COALESCE(SUM(a.status_kehadiran = 'hadir'), 0) AS hadir,
        COALESCE(SUM(a.status_kehadiran = 'izin'), 0) AS izin,
        COALESCE(SUM(a.status_kehadiran = 'sakit'), 0) AS sakit,
        COALESCE(SUM(a.status_kehadiran = 'alpha'), 0) AS alpha

    FROM siswa s

    LEFT JOIN absensi a
        ON a.id_siswa = s.id_siswa
        AND a.tanggal BETWEEN ? AND ?

    WHERE
        s.nama_siswa LIKE ?
        OR s.nis LIKE ?

    GROUP BY
        s.id_siswa,
        s.nama_siswa,
        s.nis

    ORDER BY s.nama_siswa ASC
";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "ssss",
    $awalBulan,
    $batasTanggal,
    $like,
    $like
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

// =====================================
// 4. SIAPKAN DATA PDF
// =====================================

$namaBulan = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

$daftarSiswa = [];

$totalHadir = 0;
$totalIzin = 0;
$totalSakit = 0;
$totalAlpha = 0;
$totalBelum = 0;

while ($row = mysqli_fetch_assoc($result)) {

    $hadir = (int) $row['hadir'];
    $izin = (int) $row['izin'];
    $sakit = (int) $row['sakit'];
    $alpha = (int) $row['alpha'];

    $tercatat = $hadir + $izin + $sakit + $alpha;

    $belum = max(0, $totalHariEfektif - $tercatat);

    $persentase = $totalHariEfektif > 0
        ? ($hadir / $totalHariEfektif) * 100
        : 0;

    $row['hadir'] = $hadir;
    $row['izin'] = $izin;
    $row['sakit'] = $sakit;
    $row['alpha'] = $alpha;
    $row['belum'] = $belum;
    $row['persentase'] = $persentase;

    $daftarSiswa[] = $row;

    $totalHadir += $hadir;
    $totalIzin += $izin;
    $totalSakit += $sakit;
    $totalAlpha += $alpha;
    $totalBelum += $belum;
}

// =====================================
// 5. BUAT HTML PDF
// =====================================

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$html = '
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">

<style>
    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 10px;
        color: #222;
    }

    .header {
        text-align: center;
        margin-bottom: 20px;
    }

    .header h2 {
        margin: 0 0 5px;
        font-size: 18px;
    }

    .header p {
        margin: 3px 0;
    }

    .info {
        margin-bottom: 12px;
        line-height: 1.7;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th, td {
        border: 1px solid #555;
        padding: 6px 5px;
        text-align: center;
    }

    th {
        background: #e9ecef;
        font-weight: bold;
    }

    td.nama {
        text-align: left;
    }

    .summary {
        margin-top: 18px;
        width: 100%;
    }

    .summary td {
        text-align: left;
    }

    .footer {
        margin-top: 25px;
        text-align: right;
        font-size: 9px;
    }
</style>
</head>

<body>

<div class="header">
    <h2>LAPORAN ABSENSI SISWA</h2>
    <p>Laporan Rekapitulasi Kehadiran Bulanan</p>
    <p>Periode ' . e($namaBulan[$bulan] . ' ' . $tahun) . '</p>
</div>

<div class="info">
    <strong>Periode:</strong> ' . e(date('d-m-Y', strtotime($awalBulan))) . '
    s.d. ' . e(date('d-m-Y', strtotime($batasTanggal))) . '<br>

    <strong>Hari Efektif:</strong> ' . $totalHariEfektif . ' hari<br>

    <strong>Pencarian:</strong> ' . ($cari !== '' ? e($cari) : 'Semua siswa') . '
</div>

<table>
    <thead>
        <tr>
            <th>No</th>
            <th>Nama Siswa</th>
            <th>NIS</th>
            <th>Hadir</th>
            <th>Izin</th>
            <th>Sakit</th>
            <th>Alpha</th>
            <th>Belum Diabsen</th>
            <th>% Hadir</th>
        </tr>
    </thead>

    <tbody>
';

if (count($daftarSiswa) > 0) {

    $no = 1;

    foreach ($daftarSiswa as $siswa) {

        $html .= '
        <tr>
            <td>' . $no++ . '</td>
            <td class="nama">' . e($siswa['nama_siswa']) . '</td>
            <td>' . e($siswa['nis']) . '</td>
            <td>' . $siswa['hadir'] . '</td>
            <td>' . $siswa['izin'] . '</td>
            <td>' . $siswa['sakit'] . '</td>
            <td>' . $siswa['alpha'] . '</td>
            <td>' . $siswa['belum'] . '</td>
            <td>' . number_format($siswa['persentase'], 1, ',', '.') . '%</td>
        </tr>
        ';
    }

} else {

    $html .= '
        <tr>
            <td colspan="9">Tidak ada data siswa.</td>
        </tr>
    ';
}

$html .= '
    </tbody>
</table>

<table class="summary">
    <tr>
        <th colspan="2">Ringkasan Absensi Seluruh Siswa</th>
    </tr>
    <tr>
        <td>Total Hadir</td>
        <td>' . $totalHadir . '</td>
    </tr>
    <tr>
        <td>Total Izin</td>
        <td>' . $totalIzin . '</td>
    </tr>
    <tr>
        <td>Total Sakit</td>
        <td>' . $totalSakit . '</td>
    </tr>
    <tr>
        <td>Total Alpha</td>
        <td>' . $totalAlpha . '</td>
    </tr>
    <tr>
        <td>Total Belum Diabsen</td>
        <td>' . $totalBelum . '</td>
    </tr>
</table>

<div class="footer">
    Dicetak pada ' . date('d-m-Y H:i') . ' WIB
</div>

</body>
</html>
';

// =====================================
// 6. GENERATE PDF
// =====================================

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

$namaFile = 'laporan-absensi-' . $tahun . '-' . str_pad($bulan, 2, '0', STR_PAD_LEFT) . '.pdf';

$dompdf->stream($namaFile, [
    'Attachment' => true
]);

exit;
