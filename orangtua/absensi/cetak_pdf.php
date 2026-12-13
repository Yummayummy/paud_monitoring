<?php

include '../../config/auth.php';
include '../../config/database.php';

require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Jakarta');

$id_user = (int) ($_SESSION['id_user'] ?? 0);

// ========================================
// 1. VALIDASI FILTER
// ========================================

$id_siswa = filter_input(INPUT_GET, 'id_siswa', FILTER_VALIDATE_INT);
$bulan = $_GET['bln'] ?? date('m');
$tahun = filter_input(INPUT_GET, 'thn', FILTER_VALIDATE_INT);

if (!$id_siswa || !preg_match('/^(0[1-9]|1[0-2])$/', $bulan)) {
    die('Parameter laporan tidak valid.');
}

$tahun = $tahun ?: (int) date('Y');

if ($tahun < 2020 || $tahun > (int) date('Y')) {
    die('Tahun laporan tidak valid.');
}

$awal = sprintf('%04d-%02d-01', $tahun, (int) $bulan);
$akhirBulan = date('Y-m-t', strtotime($awal));
$hariIni = date('Y-m-d');

$batas = min($akhirBulan, $hariIni);

// ========================================
// 2. VALIDASI KEPEMILIKAN ANAK
// ========================================

$stmt = mysqli_prepare($conn, "
    SELECT s.id_siswa, s.nama_siswa, s.nis, o.nama_ortu
    FROM siswa s
    INNER JOIN orang_tua o ON o.id_ortu = s.id_ortu
    WHERE s.id_siswa = ?
      AND o.id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "ii", $id_siswa, $id_user);
mysqli_stmt_execute($stmt);

$siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$siswa) {
    http_response_code(403);
    die('Anda tidak memiliki akses ke laporan siswa ini.');
}

// ========================================
// 3. AMBIL DATA ABSENSI
// ========================================

$stmt = mysqli_prepare($conn, "
    SELECT tanggal, status_kehadiran, keterangan
    FROM absensi
    WHERE id_siswa = ?
      AND tanggal BETWEEN ? AND ?
    ORDER BY tanggal ASC
");

mysqli_stmt_bind_param($stmt, "iss", $id_siswa, $awal, $batas);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$absensi = [];

while ($row = mysqli_fetch_assoc($result)) {
    $absensi[$row['tanggal']] = $row;
}

mysqli_stmt_close($stmt);

// ========================================
// 4. HITUNG REKAP
// ========================================

$stat = [
    'hadir' => 0,
    'izin' => 0,
    'sakit' => 0,
    'alpha' => 0
];

$totalHariEfektif = 0;

if ($awal <= $batas) {
    $periode = new DatePeriod(
        new DateTime($awal),
        new DateInterval('P1D'),
        (new DateTime($batas))->modify('+1 day')
    );

    foreach ($periode as $tanggal) {
        $tgl = $tanggal->format('Y-m-d');

        // Sabtu dan Minggu Belajar Dirumah.
        if ((int) $tanggal->format('N') >= 6) {
            continue;
        }

        $totalHariEfektif++;

        if (isset($absensi[$tgl])) {
            $status = strtolower(trim(
                (string) $absensi[$tgl]['status_kehadiran']
            ));

            if (isset($stat[$status])) {
                $stat[$status]++;
            } else {
                $stat['alpha']++;
            }
        }
    }
}

$totalTercatat = array_sum($stat);

$belum = max(0, $totalHariEfektif - $totalTercatat);

$persentase = $totalHariEfektif > 0
    ? min(100, round($stat['hadir'] / $totalHariEfektif * 100, 1))
    : 0;

// ========================================
// 5. FUNGSI BANTU
// ========================================

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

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

$namaHari = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu'
];

function tanggalIndonesia($tanggal, $namaBulan)
{
    $ts = strtotime($tanggal);

    return date('j', $ts) . ' ' .
        $namaBulan[(int) date('n', $ts)] . ' ' .
        date('Y', $ts);
}

// ========================================
// 6. BANGUN HTML PDF
// ========================================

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
        border-bottom: 2px solid #333;
        padding-bottom: 12px;
    }

    .header h2 {
        margin: 0 0 6px;
        font-size: 17px;
    }

    .header p {
        margin: 3px 0;
    }

    .identitas {
        margin-bottom: 15px;
        line-height: 1.8;
    }

    .judul {
        font-weight: bold;
        font-size: 12px;
        margin: 16px 0 8px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    th, td {
        border: 1px solid #555;
        padding: 7px;
    }

    th {
        background: #e9ecef;
        text-align: center;
    }

    td.center {
        text-align: center;
    }

    .summary td:first-child {
        width: 40%;
        font-weight: bold;
    }

    .libur {
        background: #fee2e2;
        color: #991b1b;
    }

    .footer {
        margin-top: 25px;
        text-align: right;
        font-size: 9px;
    }

    .status {
        text-transform: capitalize;
        font-weight: bold;
    }
</style>
</head>

<body>

<div class="header">
    <h2>LAPORAN ABSENSI SISWA</h2>
    <p>Rekapitulasi Kehadiran Bulanan</p>
    <p>' . e($namaBulan[(int) $bulan] . ' ' . $tahun) . '</p>
</div>

<div class="identitas">
    <strong>Nama Siswa:</strong> ' . e($siswa['nama_siswa']) . '<br>
    <strong>NIS:</strong> ' . e($siswa['nis'] ?: '-') . '<br>
    <strong>Nama Orang Tua:</strong> ' . e($siswa['nama_ortu']) . '<br>
    <strong>Periode:</strong> ' . e(tanggalIndonesia($awal, $namaBulan)) . '
    sampai ' . e(tanggalIndonesia($batas, $namaBulan)) . '
</div>

<div class="judul">REKAPITULASI BULANAN</div>

<table class="summary">
    <tr>
        <td>Hari Efektif</td>
        <td class="center">' . $totalHariEfektif . ' hari</td>
    </tr>
    <tr>
        <td>Hadir</td>
        <td class="center">' . $stat['hadir'] . ' hari</td>
    </tr>
    <tr>
        <td>Izin</td>
        <td class="center">' . $stat['izin'] . ' hari</td>
    </tr>
    <tr>
        <td>Sakit</td>
        <td class="center">' . $stat['sakit'] . ' hari</td>
    </tr>
    <tr>
        <td>Alpha</td>
        <td class="center">' . $stat['alpha'] . ' hari</td>
    </tr>
    <tr>
        <td>Belum Diabsen</td>
        <td class="center">' . $belum . ' hari</td>
    </tr>
    <tr>
        <td>Persentase Kehadiran</td>
        <td class="center">' . number_format($persentase, 1, ',', '.') . '%</td>
    </tr>
</table>

<div class="judul">DETAIL ABSENSI HARIAN</div>

<table>
    <thead>
        <tr>
            <th width="15%">Tanggal</th>
            <th width="15%">Hari</th>
            <th width="20%">Status</th>
            <th>Keterangan</th>
        </tr>
    </thead>
    <tbody>
';

// ========================================
// 7. TABEL DETAIL HARIAN
// ========================================

if ($awal <= $batas) {

    $periode = new DatePeriod(
        new DateTime($awal),
        new DateInterval('P1D'),
        (new DateTime($batas))->modify('+1 day')
    );

    foreach ($periode as $tanggal) {

        $tgl = $tanggal->format('Y-m-d');
        $hari = $namaHari[(int) $tanggal->format('N')];

        if ((int) $tanggal->format('N') >= 6) {
            $html .= '
                <tr class="libur">
                    <td>' . e(tanggalIndonesia($tgl, $namaBulan)) . '</td>
                    <td>' . e($hari) . '</td>
                    <td class="center">Libur</td>
                    <td>Tidak ada pembelajaran</td>
                </tr>
            ';
            continue;
        }

        if (isset($absensi[$tgl])) {

            $data = $absensi[$tgl];

            $status = strtolower(trim(
                (string) $data['status_kehadiran']
            ));

            if (!isset($stat[$status])) {
                $status = 'alpha';
            }

            $keterangan = trim((string) $data['keterangan']);
            $keterangan = $keterangan !== '' ? $keterangan : '-';

        } else {

            $status = '-';
            $keterangan = 'Belum ada catatan';
        }

        $html .= '
            <tr>
                <td>' . e(tanggalIndonesia($tgl, $namaBulan)) . '</td>
                <td>' . e($hari) . '</td>
                <td class="center status">' . e($status) . '</td>
                <td>' . e($keterangan) . '</td>
            </tr>
        ';
    }
}

$html .= '
    </tbody>
</table>

<div class="footer">
    Dicetak pada ' . date('d-m-Y H:i') . ' WIB
</div>

</body>
</html>
';

// ========================================
// 8. GENERATE PDF
// ========================================

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$namaFile = 'laporan-absensi-' .
    preg_replace('/[^a-zA-Z0-9_-]/', '-', $siswa['nama_siswa']) .
    '-' . $tahun . '-' . $bulan . '.pdf';

$dompdf->stream($namaFile, [
    'Attachment' => true
]);

exit;
