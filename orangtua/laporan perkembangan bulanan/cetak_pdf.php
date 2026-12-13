
<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

date_default_timezone_set('Asia/Jakarta');

/* ==========================================================
   IDENTIFIKASI ORANG TUA
========================================================== */

$idOrtu = (int) ($_SESSION['id_ortu'] ?? 0);

if ($idOrtu <= 0 && !empty($_SESSION['id_user'])) {

    $idUser = (int) $_SESSION['id_user'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_ortu
         FROM orang_tua
         WHERE id_user = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idUser);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $dataOrtu = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    $idOrtu = (int) ($dataOrtu['id_ortu'] ?? 0);
}

if ($idOrtu <= 0) {
    http_response_code(403);
    exit('Akses ditolak. Akun orang tua tidak ditemukan.');
}

/* ==========================================================
   VALIDASI PARAMETER
========================================================== */

$idAnak = filter_input(INPUT_GET, 'anak', FILTER_VALIDATE_INT);
$bulan = $_GET['bulan'] ?? '';

if (
    !$idAnak ||
    !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)
) {
    http_response_code(400);
    exit('Parameter laporan tidak valid.');
}

/* ==========================================================
   VALIDASI KEPEMILIKAN ANAK
========================================================== */

$stmt = mysqli_prepare(
    $conn,
    "SELECT *
     FROM siswa
     WHERE id_siswa = ?
       AND id_ortu = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, 'ii', $idAnak, $idOrtu);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$anak = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$anak) {
    http_response_code(403);
    exit('Akses ditolak. Data anak tidak ditemukan atau bukan milik akun Anda.');
}

/* ==========================================================
   KONFIGURASI LAPORAN
========================================================== */

$daftarNamaBulan = [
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
    12 => 'Desember',
];

$infoAspek = [
    'kognitif'         => 'Kognitif',
    'motorik'          => 'Motorik',
    'sosial emosional' => 'Sosial Emosional',
    'agama'            => 'Agama',
];

$aspekAktif = array_keys($infoAspek);

$infoCapaian = [
    'BB'  => 'Belum Berkembang',
    'MB'  => 'Mulai Berkembang',
    'BSH' => 'Berkembang Sesuai Harapan',
    'BSB' => 'Berkembang Sangat Baik',
];

/* ==========================================================
   FUNGSI BANTU
========================================================== */

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function angka_rapi($angka)
{
    if ($angka === null || $angka === '') {
        return '';
    }

    return rtrim(
        rtrim(number_format((float) $angka, 2, '.', ''), '0'),
        '.'
    );
}

function hitung_usia($tglLahir, $ym)
{
    if (
        empty($tglLahir) ||
        $tglLahir === '0000-00-00'
    ) {
        return '';
    }

    try {
        $lahir = new DateTime($tglLahir);
        $acuan = new DateTime($ym . '-01');

        $acuan->modify('last day of this month');

    } catch (Exception $e) {
        return '';
    }

    if ($lahir > $acuan) {
        return '';
    }

    $selisih = $lahir->diff($acuan);

    return $selisih->y . ' Tahun ' .
           $selisih->m . ' Bulan';
}

/* ==========================================================
   PERIODE LAPORAN
========================================================== */

$nomorBulan = (int) substr($bulan, 5, 2);

$labelBulan = $daftarNamaBulan[$nomorBulan] .
              ' ' . substr($bulan, 0, 4);

/* ==========================================================
   AMBIL LAPORAN BULAN TERPILIH
========================================================== */

$stmt = mysqli_prepare(
    $conn,
    "SELECT *
     FROM laporan_perkembangan
     WHERE id_siswa = ?
       AND DATE_FORMAT(bulan, '%Y-%m') = ?
     ORDER BY id_laporan ASC"
);

mysqli_stmt_bind_param($stmt, 'is', $idAnak, $bulan);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$barisPerAspek = [];
$barisPertama = null;

while ($row = mysqli_fetch_assoc($result)) {

    if ($barisPertama === null) {
        $barisPertama = $row;
    }

    $kunci = strtolower(
        trim((string) $row['aspek_perkembangan'])
    );

    /*
       Data terakhir per aspek akan menggantikan
       data sebelumnya.
    */
    $barisPerAspek[$kunci] = $row;
}

mysqli_stmt_close($stmt);

if (!$barisPertama) {
    http_response_code(404);
    exit('Laporan perkembangan pada bulan tersebut belum tersedia.');
}

/* ==========================================================
   SUSUN URUTAN ASPEK
========================================================== */

$urutBaris = $aspekAktif;

foreach (array_keys($barisPerAspek) as $kunci) {

    if (!in_array($kunci, $urutBaris, true)) {
        $urutBaris[] = $kunci;
    }
}

/* ==========================================================
   IDENTITAS ANAK
========================================================== */

$tglLahir = '';

foreach (['tanggal_lahir', 'tgl_lahir', 'lahir'] as $kolom) {

    if (!empty($anak[$kolom])) {
        $tglLahir = $anak[$kolom];
        break;
    }
}

$usia = hitung_usia($tglLahir, $bulan);

$bb = angka_rapi($barisPertama['berat_badan'] ?? '');
$tb = angka_rapi($barisPertama['tinggi_badan'] ?? '');

$semester = $barisPertama['semester'] ?? '';

/* ==========================================================
   REKAP ABSENSI BULANAN
========================================================== */

// Tanggal awal dan akhir bulan laporan
$tanggalAwal = $bulan . '-01';
$tanggalAkhir = date(
    'Y-m-t',
    strtotime($tanggalAwal)
);

// Mengambil jumlah kehadiran berdasarkan status
$stmt = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(CASE
            WHEN status_kehadiran = 'hadir' THEN 1
        END) AS hadir,

        COUNT(CASE
            WHEN status_kehadiran = 'izin' THEN 1
        END) AS izin,

        COUNT(CASE
            WHEN status_kehadiran = 'sakit' THEN 1
        END) AS sakit,

        COUNT(CASE
            WHEN status_kehadiran = 'alpa' THEN 1
        END) AS alpa

     FROM absensi

     WHERE id_siswa = ?
       AND tanggal BETWEEN ? AND ?"
);

mysqli_stmt_bind_param(
    $stmt,
    'iss',
    $idAnak,
    $tanggalAwal,
    $tanggalAkhir
);

mysqli_stmt_execute($stmt);

$resultAbsensi = mysqli_stmt_get_result($stmt);

$rekapAbsensi = mysqli_fetch_assoc($resultAbsensi);

mysqli_stmt_close($stmt);

// Menyiapkan hasil rekap
$jumlahHadir = (int) ($rekapAbsensi['hadir'] ?? 0);
$jumlahIzin  = (int) ($rekapAbsensi['izin'] ?? 0);
$jumlahSakit = (int) ($rekapAbsensi['sakit'] ?? 0);
$jumlahAlpa  = (int) ($rekapAbsensi['alpa'] ?? 0);

$totalAbsensi = $jumlahHadir +
                $jumlahIzin +
                $jumlahSakit +
                $jumlahAlpa;

/* ==========================================================
   SUSUN HTML PDF
========================================================== */

$html = '
<!DOCTYPE html>
<html>
<head>

<meta charset="UTF-8">

<style>

    @page {
        size: A4 portrait;
        margin: 25px 30px;
    }

    body {
        font-family: "DejaVu Sans", sans-serif;
        color: #111;
        font-size: 10px;
    }

    .judul {
        text-align: center;
        border-bottom: 3px double #111;
        padding-bottom: 13px;
        margin-bottom: 18px;
    }

    .instansi {
        font-size: 11px;
        letter-spacing: 2px;
        margin-bottom: 5px;
    }

    .judul h2 {
        font-size: 16px;
        margin: 0;
    }

    .subjudul {
        font-size: 10px;
        margin-top: 5px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    .identitas {
        margin-bottom: 14px;
    }

    .identitas td {
        padding: 4px 3px;
        vertical-align: top;
    }

    .identitas .label {
        width: 85px;
    }

    .identitas .nilai {
        font-weight: bold;
    }

    /* REKAP ABSENSI */

    .judul-bagian {
        font-size: 11px;
        font-weight: bold;
        margin-top: 10px;
        margin-bottom: 7px;
    }

    .absensi {
        margin-bottom: 16px;
    }

    .absensi th,
    .absensi td {
        border: 1px solid #222;
        padding: 7px;
        text-align: center;
    }

    .absensi th {
        background: #f0f0f0;
    }

    .absensi .total {
        font-weight: bold;
        background: #f7f7f7;
    }

    /* TABEL PERKEMBANGAN */

    .raport th,
    .raport td {
        border: 1px solid #222;
        padding: 7px 5px;
        vertical-align: top;
    }

    .raport th {
        background: #f0f0f0;
        text-align: center;
    }

    .raport .no {
        width: 25px;
        text-align: center;
    }

    .raport .aspek {
        width: 110px;
        font-weight: bold;
    }

    .raport .cek {
        width: 32px;
        text-align: center;
        font-size: 13px;
    }

    .raport .catatan {
        line-height: 1.6;
    }

    .keterangan {
        margin-top: 12px;
        font-size: 9px;
        line-height: 1.8;
    }

    .tanggal {
        text-align: right;
        margin-top: 25px;
        margin-bottom: 10px;
    }

    .ttd {
        width: 100%;
        text-align: center;
        margin-top: 10px;
    }

    .ttd td {
        width: 50%;
        padding: 5px;
    }

    .ruang {
        height: 65px;
    }

    .garis {
        border-top: 1px solid #111;
        width: 75%;
        margin: 0 auto;
        padding-top: 5px;
        font-weight: bold;
    }

</style>

</head>

<body>

<!-- JUDUL LAPORAN -->

<div class="judul">

    <div class="instansi">
        PAUD LATANSA
    </div>

    <h2>
        LAPORAN PERKEMBANGAN ANAK DIDIK BULANAN
    </h2>

    <div class="subjudul">
        Penilaian Bulan ' . e($labelBulan) . '
    </div>

</div>

<!-- IDENTITAS ANAK -->

<table class="identitas">

    <tr>

        <td class="label">Nama Anak</td>
        <td width="10">:</td>
        <td class="nilai">' . e($anak['nama_siswa']) . '</td>

        <td class="label">Bulan</td>
        <td width="10">:</td>
        <td class="nilai">' . e($labelBulan) . '</td>

    </tr>

    <tr>

        <td class="label">NIS</td>
        <td>:</td>
        <td class="nilai">' . e(($anak['nis'] ?? '') ?: '-') . '</td>

        <td class="label">Semester</td>
        <td>:</td>
        <td class="nilai">' . e($semester ?: '-') . '</td>

    </tr>

    <tr>

        <td class="label">Usia</td>
        <td>:</td>
        <td class="nilai">' . e($usia ?: '-') . '</td>

        <td class="label">BB / TB</td>
        <td>:</td>

        <td class="nilai">' .
            e($bb !== '' ? $bb . ' kg' : '-') . ' / ' .
            e($tb !== '' ? $tb . ' cm' : '-') . '
        </td>

    </tr>

</table>

<!-- REKAPITULASI KEHADIRAN -->

<div class="judul-bagian">
    REKAPITULASI KEHADIRAN
</div>

<table class="absensi">

    <thead>

        <tr>
            <th>Hadir</th>
            <th>Izin</th>
            <th>Sakit</th>
            <th>Alpa</th>
            <th>Total</th>
        </tr>

    </thead>

    <tbody>

        <tr>

            <td>' . $jumlahHadir . ' Hari</td>

            <td>' . $jumlahIzin . ' Hari</td>

            <td>' . $jumlahSakit . ' Hari</td>

            <td>' . $jumlahAlpa . ' Hari</td>

            <td class="total">
                ' . $totalAbsensi . ' Hari
            </td>

        </tr>

    </tbody>

</table>

<!-- TABEL PERKEMBANGAN -->

<table class="raport">

    <thead>

        <tr>

            <th rowspan="2">No</th>

            <th rowspan="2">
                Aspek Perkembangan
            </th>

            <th colspan="4">
                Capaian
            </th>

            <th rowspan="2">
                Catatan Guru
            </th>

        </tr>

        <tr>';

/* Header capaian */

foreach ($infoCapaian as $kode => $ket) {

    $html .= '<th>' . e($kode) . '</th>';
}

$html .= '
        </tr>

    </thead>

    <tbody>';

/* Isi tabel perkembangan */

$nomor = 0;

foreach ($urutBaris as $kunci) {

    $nomor++;

    $row = $barisPerAspek[$kunci] ?? null;

    $labelAspek = $infoAspek[$kunci] ?? (
        $kunci !== ''
            ? ucfirst($kunci)
            : 'Aspek tidak tercatat'
    );

    $capaian = $row['capaian'] ?? '';

    $catatan = $row
        ? trim((string) $row['catatan_guru'])
        : '';

    $html .= '
        <tr>

            <td class="no">
                ' . $nomor . '
            </td>

            <td class="aspek">
                ' . e($labelAspek) . '
            </td>';

    foreach ($infoCapaian as $kode => $ket) {

        $tanda = ($capaian === $kode) ? '✓' : '';

        $html .= '
            <td class="cek">
                ' . $tanda . '
            </td>';
    }

    $html .= '
            <td class="catatan">' .

                (
                    $catatan !== ''
                        ? nl2br(e($catatan))
                        : '<span style="color:#777;">' .
                            (
                                $row
                                    ? 'Belum ada catatan.'
                                    : 'Belum dinilai.'
                            ) .
                          '</span>'
                ) .

            '</td>

        </tr>';
}

$html .= '
    </tbody>

</table>

<!-- KETERANGAN CAPAIAN -->

<div class="keterangan">

    <strong>Keterangan:</strong> ';

$i = 0;

foreach ($infoCapaian as $kode => $ket) {

    $i++;

    $html .= '<strong>' . e($kode) . '</strong> = ' . e($ket);

    if ($i < count($infoCapaian)) {
        $html .= ' &nbsp; | &nbsp; ';
    }
}

$html .= '
</div>

<!-- TANGGAL CETAK -->

<div class="tanggal">

    ' . date('j') . ' ' .
    e($daftarNamaBulan[(int) date('n')]) . ' ' .
    date('Y') . '

</div>

<!-- TANDA TANGAN -->

<table class="ttd">

    <tr>

        <td>

            Orang Tua / Wali

            <div class="ruang"></div>

            <div class="garis">
                (............................)
            </div>

        </td>

        <td>

            Guru Kelas

            <div class="ruang"></div>

            <div class="garis">
                (............................)
            </div>

        </td>

    </tr>

</table>

</body>
</html>';

/* ==========================================================
   GENERATE PDF
========================================================== */

$options = new Options();

$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);

$dompdf->loadHtml($html, 'UTF-8');

$dompdf->setPaper('A4', 'portrait');

$dompdf->render();

/* Nama file PDF */

$namaFile = 'Laporan-Perkembangan-' .
    preg_replace(
        '/[^A-Za-z0-9_-]/',
        '-',
        $anak['nama_siswa']
    ) .
    '-' . $bulan . '.pdf';

/* Tampilkan PDF */

$dompdf->stream($namaFile, [
    'Attachment' => true
]);

exit;
