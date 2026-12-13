<?php
include '../../config/auth.php';
include '../../config/database.php';

require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ==========================
   VALIDASI LOGIN
========================== */

$id_user = filter_var(
    $_SESSION['id_user'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id_user) {
    http_response_code(403);
    exit('Akses ditolak. Silakan login kembali.');
}

/* ==========================
   VALIDASI PARAMETER
========================== */

$id_siswa = filter_input(
    INPUT_GET,
    'id_siswa',
    FILTER_VALIDATE_INT
);

$semester = $_GET['semester'] ?? '';

$tahun_ajaran = filter_input(
    INPUT_GET,
    'tahun_ajaran',
    FILTER_VALIDATE_INT
);

if (
    !$id_siswa ||
    !in_array($semester, ['ganjil', 'genap'], true) ||
    !$tahun_ajaran ||
    $tahun_ajaran < 2020 ||
    $tahun_ajaran > ((int)date('Y') + 1)
) {
    http_response_code(400);
    exit('Parameter laporan tidak valid.');
}

/* ==========================
   TENTUKAN PERIODE SEMESTER
========================== */

if ($semester === 'ganjil') {
    $tanggal_awal = sprintf(
        '%04d-07-01',
        $tahun_ajaran
    );

    $tanggal_akhir = sprintf(
        '%04d-12-31',
        $tahun_ajaran
    );

    $nama_semester = 'Semester Ganjil';
} else {
    $tahun_kalender = $tahun_ajaran + 1;

    $tanggal_awal = sprintf(
        '%04d-01-01',
        $tahun_kalender
    );

    $tanggal_akhir = sprintf(
        '%04d-06-30',
        $tahun_kalender
    );

    $nama_semester = 'Semester Genap';
}

$hari_ini = date('Y-m-d');

$batas_hitung = min(
    $tanggal_akhir,
    $hari_ini
);

$tahun_ajaran_label = $tahun_ajaran . '/' . ($tahun_ajaran + 1);

/* ==========================
   VALIDASI KEPEMILIKAN SISWA
========================== */

$stmt = mysqli_prepare($conn, "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        s.nis,
        o.nama_ortu
    FROM siswa s
    INNER JOIN orang_tua o
        ON o.id_ortu = s.id_ortu
    WHERE
        s.id_siswa = ?
        AND o.id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param(
    $stmt,
    "ii",
    $id_siswa,
    $id_user
);

mysqli_stmt_execute($stmt);

$result_siswa = mysqli_stmt_get_result($stmt);
$siswa = mysqli_fetch_assoc($result_siswa);

if (!$siswa) {
    http_response_code(403);
    exit('Data siswa tidak ditemukan atau bukan milik akun Anda.');
}

/* ==========================
   AMBIL DATA ABSENSI
========================== */

$stmt = mysqli_prepare($conn, "
    SELECT
        tanggal,
        status_kehadiran,
        keterangan
    FROM absensi
    WHERE
        id_siswa = ?
        AND tanggal BETWEEN ? AND ?
    ORDER BY tanggal ASC
");

mysqli_stmt_bind_param(
    $stmt,
    "iss",
    $id_siswa,
    $tanggal_awal,
    $batas_hitung
);

mysqli_stmt_execute($stmt);

$result_absensi = mysqli_stmt_get_result($stmt);

$data_absensi = [];

while ($row = mysqli_fetch_assoc($result_absensi)) {
    $data_absensi[$row['tanggal']] = $row;
}

/* ==========================
   HITUNG REKAP SEMESTER
========================== */

$total_hari_efektif = 0;

$hadir = 0;
$izin = 0;
$sakit = 0;
$alpha = 0;
$belum = 0;

$detail = [];

if ($batas_hitung >= $tanggal_awal) {
    $periode = new DatePeriod(
        new DateTime($tanggal_awal),
        new DateInterval('P1D'),
        (new DateTime($batas_hitung))->modify('+1 day')
    );

    foreach ($periode as $tanggal) {
        $tgl = $tanggal->format('Y-m-d');
        $hari = (int)$tanggal->format('N');

        // Sabtu dan Minggu adalah hari libur.
        if ($hari >= 6) {
            continue;
        }

        $total_hari_efektif++;

        if (isset($data_absensi[$tgl])) {
            $status = $data_absensi[$tgl]['status_kehadiran'];

            switch ($status) {
                case 'hadir':
                    $hadir++;
                    break;

                case 'izin':
                    $izin++;
                    break;

                case 'sakit':
                    $sakit++;
                    break;

                case 'alpha':
                    $alpha++;
                    break;

                default:
                    $belum++;
                    break;
            }

            $keterangan = $data_absensi[$tgl]['keterangan'] ?? '-';
        } else {
            $status = 'belum';
            $keterangan = '-';
            $belum++;
        }

        $detail[] = [
            'tanggal' => $tgl,
            'status' => $status,
            'keterangan' => $keterangan
        ];
    }
}

$persentase = $total_hari_efektif > 0
    ? round(($hadir / $total_hari_efektif) * 100, 2)
    : 0;

/* ==========================
   FORMAT TANGGAL
========================== */

function tanggalIndonesia($tanggal)
{
    $bulan = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];

    $waktu = strtotime($tanggal);

    return date('d', $waktu) . ' ' .
        $bulan[(int)date('n', $waktu)] . ' ' .
        date('Y', $waktu);
}

function hariIndonesia($tanggal)
{
    $hari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];

    return $hari[date('l', strtotime($tanggal))];
}

function statusIndonesia($status)
{
    $daftar = [
        'hadir' => 'Hadir',
        'izin' => 'Izin',
        'sakit' => 'Sakit',
        'alpha' => 'Alpha',
        'belum' => 'Belum Diabsen'
    ];

    return $daftar[$status] ?? 'Belum Diabsen';
}

/* ==========================
   HTML PDF
========================== */

$html = '
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">

<style>
    @page {
        margin: 25px;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 10px;
        color: #222;
    }

    h2 {
        text-align: center;
        margin-bottom: 4px;
        font-size: 16px;
    }

    .subjudul {
        text-align: center;
        margin-bottom: 20px;
        font-size: 11px;
    }

    .identitas {
        margin-bottom: 15px;
        line-height: 1.7;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 15px;
    }

    th, td {
        border: 1px solid #999;
        padding: 6px;
        text-align: center;
    }

    th {
        background: #e8eef7;
        font-weight: bold;
    }

    .keterangan {
        text-align: left;
    }

    .ringkasan th {
        background: #dce9f7;
    }

    .footer {
        margin-top: 20px;
        font-size: 9px;
        text-align: right;
    }
</style>
</head>

<body>

<h2>REKAP ABSENSI SISWA</h2>

<div class="subjudul">
    ' . htmlspecialchars($nama_semester) . '
    Tahun Ajaran ' . htmlspecialchars($tahun_ajaran_label) . '
</div>

<div class="identitas">
    <strong>Nama Siswa:</strong> ' . htmlspecialchars($siswa['nama_siswa']) . '<br>
    <strong>NIS:</strong> ' . htmlspecialchars($siswa['nis'] ?? '-') . '<br>
    <strong>Nama Orang Tua:</strong> ' . htmlspecialchars($siswa['nama_ortu'] ?? '-') . '<br>
    <strong>Periode:</strong> ' . tanggalIndonesia($tanggal_awal) . '
    s.d. ' . tanggalIndonesia($tanggal_akhir) . '
</div>

<table class="ringkasan">
    <tr>
        <th>Hari Efektif</th>
        <th>Hadir</th>
        <th>Izin</th>
        <th>Sakit</th>
        <th>Alpha</th>
        <th>Belum Diabsen</th>
        <th>Kehadiran</th>
    </tr>
    <tr>
        <td>' . $total_hari_efektif . '</td>
        <td>' . $hadir . '</td>
        <td>' . $izin . '</td>
        <td>' . $sakit . '</td>
        <td>' . $alpha . '</td>
        <td>' . $belum . '</td>
        <td>' . $persentase . '%</td>
    </tr>
</table>

<h3>Rincian Absensi Harian</h3>

<table>
    <thead>
        <tr>
            <th width="8%">No</th>
            <th width="18%">Tanggal</th>
            <th width="18%">Hari</th>
            <th width="22%">Status</th>
            <th>Keterangan</th>
        </tr>
    </thead>
    <tbody>
';

if (count($detail) > 0) {
    $no = 1;

    foreach ($detail as $item) {
        $html .= '
        <tr>
            <td>' . $no++ . '</td>
            <td>' . tanggalIndonesia($item['tanggal']) . '</td>
            <td>' . hariIndonesia($item['tanggal']) . '</td>
            <td>' . statusIndonesia($item['status']) . '</td>
            <td class="keterangan">' .
                htmlspecialchars($item['keterangan'] ?: '-') .
            '</td>
        </tr>
        ';
    }
} else {
    $html .= '
        <tr>
            <td colspan="5">Belum ada data absensi pada periode ini.</td>
        </tr>
    ';
}

$html .= '
    </tbody>
</table>

<div class="footer">
    Dicetak pada: ' . tanggalIndonesia($hari_ini) . '
</div>

</body>
</html>
';

/* ==========================
   GENERATE PDF
========================== */

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');

$dompdf->setPaper('A4', 'portrait');

$dompdf->render();

$nama_file = 'Rekap_Semester_' .
    preg_replace('/[^a-zA-Z0-9_-]/', '_', $siswa['nama_siswa']) .
    '_' . $semester . '_' . $tahun_ajaran . '.pdf';

$dompdf->stream($nama_file, [
    'Attachment' => true
]);

exit;
