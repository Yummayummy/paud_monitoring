<?php

include '../../config/auth.php';
include '../../config/database.php';

require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$hariIni = date('Y-m-d');
$tahunSekarang = (int) date('Y');

$tahunDefault = ((int) date('n') >= 7)
    ? $tahunSekarang
    : $tahunSekarang - 1;

$tahunAjaran = filter_input(INPUT_GET, 'tahun_ajaran', FILTER_VALIDATE_INT);

if (!$tahunAjaran || $tahunAjaran < 2020 || $tahunAjaran > $tahunSekarang + 2) {
    $tahunAjaran = $tahunDefault;
}

$semester = $_GET['semester'] ?? 'ganjil';

if (!in_array($semester, ['ganjil', 'genap'], true)) {
    $semester = 'ganjil';
}

// Tentukan periode semester.
if ($semester === 'ganjil') {
    $awalSemester = sprintf('%04d-07-01', $tahunAjaran);
    $akhirSemester = sprintf('%04d-12-31', $tahunAjaran);
    $namaSemester = 'Ganjil';
} else {
    $tahunGenap = $tahunAjaran + 1;
    $awalSemester = sprintf('%04d-01-01', $tahunGenap);
    $akhirSemester = sprintf('%04d-06-30', $tahunGenap);
    $namaSemester = 'Genap';
}

$batasHitung = min($akhirSemester, $hariIni);

// Hitung hari efektif Senin-Jumat.
$totalHariEfektif = 0;

if ($awalSemester <= $batasHitung) {
    $periode = new DatePeriod(
        new DateTime($awalSemester),
        new DateInterval('P1D'),
        (new DateTime($batasHitung))->modify('+1 day')
    );

    foreach ($periode as $tanggal) {
        if ((int) $tanggal->format('N') <= 5) {
            $totalHariEfektif++;
        }
    }
}

// Ambil data siswa dan rekap absensi.
$stmt = mysqli_prepare($conn, "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        COALESCE(SUM(a.status_kehadiran = 'hadir'), 0) AS hadir,
        COALESCE(SUM(a.status_kehadiran = 'izin'), 0) AS izin,
        COALESCE(SUM(a.status_kehadiran = 'sakit'), 0) AS sakit,
        COALESCE(SUM(a.status_kehadiran = 'alpha'), 0) AS alpha
    FROM siswa s
    LEFT JOIN absensi a
        ON a.id_siswa = s.id_siswa
        AND a.tanggal BETWEEN ? AND ?
        AND DAYOFWEEK(a.tanggal) NOT IN (1, 7)
    GROUP BY s.id_siswa, s.nama_siswa
    ORDER BY s.nama_siswa ASC
");

mysqli_stmt_bind_param($stmt, 'ss', $awalSemester, $batasHitung);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$dataSiswa = [];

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

    $sudahDiabsen = $hadir + $izin + $sakit + $alpha;

    $belum = max(0, $totalHariEfektif - $sudahDiabsen);

    $persentase = $totalHariEfektif > 0
        ? round(($hadir / $totalHariEfektif) * 100, 1)
        : 0;

    $row['hadir'] = $hadir;
    $row['izin'] = $izin;
    $row['sakit'] = $sakit;
    $row['alpha'] = $alpha;
    $row['belum'] = $belum;
    $row['persentase'] = $persentase;

    $dataSiswa[] = $row;

    $totalHadir += $hadir;
    $totalIzin += $izin;
    $totalSakit += $sakit;
    $totalAlpha += $alpha;
    $totalBelum += $belum;
}

mysqli_stmt_close($stmt);

$totalSiswa = count($dataSiswa);

$totalKemungkinan = $totalSiswa * $totalHariEfektif;

$persentaseKeseluruhan = $totalKemungkinan > 0
    ? round(($totalHadir / $totalKemungkinan) * 100, 1)
    : 0;

// Escape nama siswa sebelum dimasukkan ke HTML PDF.
$html = '
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">

<style>
@page {
    margin: 25px 30px;
}

body {
    font-family: DejaVu Sans, sans-serif;
    font-size: 9px;
    color: #222;
}

h2 {
    text-align: center;
    margin: 0 0 5px;
    font-size: 16px;
}

.subtitle {
    text-align: center;
    font-size: 10px;
    margin-bottom: 18px;
}

.info {
    margin-bottom: 12px;
    line-height: 1.7;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th {
    background: #e9eef5;
    font-weight: bold;
    text-align: center;
}

th, td {
    border: 1px solid #777;
    padding: 7px 5px;
}

td.center {
    text-align: center;
}

tfoot td {
    background: #f0f0f0;
    font-weight: bold;
}

.summary {
    margin-top: 15px;
    width: 100%;
}

.summary td {
    border: none;
    padding: 4px;
}

.footer {
    margin-top: 25px;
    font-size: 8px;
    text-align: right;
    color: #666;
}
</style>
</head>

<body>

<h2>LAPORAN REKAP ABSENSI SISWA</h2>

<div class="subtitle">
    Semester ' . htmlspecialchars($namaSemester) . '
    Tahun Ajaran ' . $tahunAjaran . '/' . ($tahunAjaran + 1) . '
</div>

<div class="info">
    <strong>Periode:</strong>
    ' . date('d-m-Y', strtotime($awalSemester)) . '
    s.d.
    ' . date('d-m-Y', strtotime($akhirSemester)) . '<br>

    <strong>Batas Perhitungan:</strong>
    ' . (
        $awalSemester <= $batasHitung
            ? date('d-m-Y', strtotime($batasHitung))
            : 'Semester belum dimulai'
    ) . '<br>

    <strong>Total Siswa:</strong> ' . $totalSiswa . '<br>
    <strong>Hari Efektif:</strong> ' . $totalHariEfektif . ' hari
</div>

<table>
<thead>
<tr>
    <th width="4%">No</th>
    <th width="26%">Nama Siswa</th>
    <th width="9%">Hadir</th>
    <th width="9%">Izin</th>
    <th width="9%">Sakit</th>
    <th width="9%">Alpha</th>
    <th width="16%">Belum Diabsen</th>
    <th width="10%">Hadir (%)</th>
</tr>
</thead>

<tbody>';

if ($totalSiswa > 0) {

    foreach ($dataSiswa as $index => $siswa) {

        $html .= '
        <tr>
            <td class="center">' . ($index + 1) . '</td>

            <td>' . htmlspecialchars($siswa['nama_siswa'] ?? '-') . '</td>

            <td class="center">' . $siswa['hadir'] . '</td>

            <td class="center">' . $siswa['izin'] . '</td>

            <td class="center">' . $siswa['sakit'] . '</td>

            <td class="center">' . $siswa['alpha'] . '</td>

            <td class="center">' . $siswa['belum'] . '</td>

            <td class="center">' . $siswa['persentase'] . '%</td>
        </tr>';
    }

} else {

    $html .= '
    <tr>
        <td colspan="8" class="center">
            Belum ada data siswa.
        </td>
    </tr>';
}

$html .= '
</tbody>

<tfoot>
<tr>
    <td colspan="2">TOTAL</td>
    <td class="center">' . $totalHadir . '</td>
    <td class="center">' . $totalIzin . '</td>
    <td class="center">' . $totalSakit . '</td>
    <td class="center">' . $totalAlpha . '</td>
    <td class="center">' . $totalBelum . '</td>
    <td class="center">' . $persentaseKeseluruhan . '%</td>
</tr>
</tfoot>

</table>

<div class="footer">
    Dicetak pada ' . date('d-m-Y H:i') . ' WIB
</div>

</body>
</html>
';

// Generate PDF.
$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();

$namaFile = 'Rekap_Semester_' .
    $namaSemester . '_' .
    $tahunAjaran . '-' . ($tahunAjaran + 1) . '.pdf';

$dompdf->stream($namaFile, [
    'Attachment' => true
]);

exit;
