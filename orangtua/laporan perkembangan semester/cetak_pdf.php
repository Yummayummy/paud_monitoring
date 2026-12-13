<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Jakarta');

require_once '../../vendor/autoload.php';

/* ==========================================================
   PDF LAPORAN PERKEMBANGAN SEMESTER - ORANG TUA
   Mengikuti perhitungan index.php orang tua.

   - ?preview=1  -> tampil sebagai halaman web (HTML), belum diunduh
   - tanpa preview -> unduh PDF (Dompdf)
========================================================== */

function pdf_rows($conn, $sql, $types = '', $params = [])
{
    $rows = [];
    $stmt = mysqli_prepare($conn, $sql);

    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $rows;
}

function pdf_esc($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function pdf_angka($angka)
{
    if ($angka === null || $angka === '') {
        return '';
    }

    return rtrim(rtrim(number_format((float) $angka, 2, '.', ''), '0'), '.');
}

function pdf_usia($tglLahir, $ym)
{
    if (
        empty($tglLahir) ||
        $tglLahir === '0000-00-00' ||
        !preg_match('/^\d{4}-\d{2}$/', (string) $ym)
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

    return $selisih->y . ' Tahun ' . $selisih->m . ' Bulan';
}

function pdf_foto_aspek_html($files, $folder)
{
    if (empty($files)) {
        return '';
    }

    $cells = [];
    foreach ($files as $namaFile) {
        $path = realpath(rtrim($folder, '/\\') . '/' . basename((string) $namaFile));
        if (!$path || !is_file($path)) {
            continue;
        }
        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = ($ext === 'png') ? 'image/png' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg');
        $raw  = file_get_contents($path);
        if ($raw === false) {
            continue;
        }
        $src = 'data:' . $mime . ';base64,' . base64_encode($raw);
        $cells[] = '<td style="padding:3px;border:none;width:25%;text-align:left;"><img src="' . $src . '" style="width:110px;height:80px;object-fit:cover;border:1px solid #dbe2f0;border-radius:4px;"></td>';
    }

    if (!$cells) {
        return '';
    }

    $rows = '';
    foreach (array_chunk($cells, 4) as $chunk) {
        while (count($chunk) < 4) {
            $chunk[] = '<td style="padding:3px;border:none;width:25%;"></td>';
        }
        $rows .= '<tr>' . implode('', $chunk) . '</tr>';
    }

    return '<div style="margin-top:8px;"><strong>Foto Dokumentasi:</strong><table style="width:100%;border-collapse:collapse;margin-top:4px;">' . $rows . '</table></div>';
}

/* ---------- Konfigurasi sekolah ---------- */

$SEKOLAH = [
    'nama'       => 'PAUD Latansa',
    'yayasan'    => 'Yayasan Desa Bumiroso',
    'npsn'       => '69847536',
    'alamat'     => 'Desa Bumiroso, Kec. Watumalang, Kab. Wonosobo, Jawa Tengah',
    'telepon'    => '0852-2550-7604',
    'email'      => 'kblatansabumiroso01@gmail.com',
    'kurikulum'  => 'Kurikulum Merdeka',
    'kota'       => 'Wonosobo',
    'wali_kelas' => '',
    'kepsek'     => '',
];

/* Logo sekolah disematkan sebagai data URI (dompdf tidak memuat gambar dari internet) */
$logoFile = realpath(__DIR__ . '/../../assets/img/paud-logo.png');
$logoSrc  = ($logoFile && is_file($logoFile))
    ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile))
    : '';

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
    4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September',
    10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

$bulanPendek = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

$rentangSemester = [
    'Semester 1' => [1, 6],
    'Semester 2' => [7, 12],
];

$infoAspek = [
    'kognitif'         => 'Kognitif',
    'motorik'          => 'Motorik',
    'sosial emosional' => 'Sosial Emosional',
    'agama'            => 'Agama',
];

$infoCapaian = [
    'BSB' => [
        'nama' => 'Berkembang Sangat Baik',
        'skor' => 4,
        'warna' => '#16a34a'
    ],
    'BSH' => [
        'nama' => 'Berkembang Sesuai Harapan',
        'skor' => 3,
        'warna' => '#2563eb'
    ],
    'MB' => [
        'nama' => 'Mulai Berkembang',
        'skor' => 2,
        'warna' => '#d97706'
    ],
    'BB' => [
        'nama' => 'Belum Berkembang',
        'skor' => 1,
        'warna' => '#dc2626'
    ],
];

$kodePerSkor = [
    4 => 'BSB',
    3 => 'BSH',
    2 => 'MB',
    1 => 'BB',
];

/* ---------- Identifikasi orang tua ---------- */

$idOrtu = (int) ($_SESSION['id_ortu'] ?? 0);

if ($idOrtu === 0 && !empty($_SESSION['id_user'])) {
    $hasilOrtu = pdf_rows(
        $conn,
        "SELECT id_ortu FROM orang_tua WHERE id_user = ? LIMIT 1",
        'i',
        [(int) $_SESSION['id_user']]
    );

    $idOrtu = (int) ($hasilOrtu[0]['id_ortu'] ?? 0);
}

if ($idOrtu <= 0) {
    http_response_code(403);
    exit('Akses orang tua tidak valid.');
}

/* ---------- Validasi anak milik orang tua ---------- */

$idAnak = filter_input(INPUT_GET, 'anak', FILTER_VALIDATE_INT);

if (!$idAnak || $idAnak <= 0) {
    http_response_code(400);
    exit('Parameter anak tidak valid.');
}

$anakData = pdf_rows(
    $conn,
    "SELECT * FROM siswa WHERE id_siswa = ? AND id_ortu = ? LIMIT 1",
    'ii',
    [$idAnak, $idOrtu]
);

if (!$anakData) {
    http_response_code(403);
    exit('Data anak tidak ditemukan atau bukan milik akun Anda.');
}

$anak = $anakData[0];

/* ---------- Validasi semester dan tahun ---------- */

$semester = is_string($_GET['semester'] ?? null)
    ? trim($_GET['semester'])
    : '';

if (!isset($rentangSemester[$semester])) {
    http_response_code(400);
    exit('Semester tidak valid.');
}

$tahunGet = is_string($_GET['tahun'] ?? null)
    ? $_GET['tahun']
    : '';

if (
    !ctype_digit($tahunGet) ||
    (int) $tahunGet < 2000 ||
    (int) $tahunGet > 2100
) {
    http_response_code(400);
    exit('Tahun laporan tidak valid.');
}

$tahun = (int) $tahunGet;

[$bulanAwal, $bulanAkhir] = $rentangSemester[$semester];

/* ---------- Ambil laporan semester anak ---------- */

$rows = pdf_rows(
    $conn,
    "
        SELECT l.*, DATE_FORMAT(l.bulan, '%Y-%m') AS ym
        FROM laporan_perkembangan l
        WHERE l.id_siswa = ?
          AND YEAR(l.bulan) = ?
          AND MONTH(l.bulan) BETWEEN ? AND ?
        ORDER BY l.bulan ASC, l.id_laporan DESC
    ",
    'iiii',
    [$idAnak, $tahun, $bulanAwal, $bulanAkhir]
);

$perBulan = [];

foreach ($rows as $row) {

    $ym = $row['ym'];

    if (empty($ym)) {
        continue;
    }

    $kunci = strtolower(trim((string) $row['aspek_perkembangan']));

    if (!isset($perBulan[$ym])) {
        $perBulan[$ym] = [
            'berat'  => $row['berat_badan'],
            'tinggi' => $row['tinggi_badan'],
            'aspek'  => [],
        ];
    }

    /*
       Data diurutkan id_laporan DESC.
       Baris pertama per aspek adalah data terbaru.
    */
    if (!isset($perBulan[$ym]['aspek'][$kunci])) {
        $perBulan[$ym]['aspek'][$kunci] = [
            'capaian'  => $row['capaian'],
            'catatan'  => trim((string) $row['catatan_guru']),
            'evaluasi' => trim((string) ($row['evaluasi_semester'] ?? '')),
        ];
    }
}

ksort($perBulan);

if (!$perBulan) {
    http_response_code(404);
    exit('Belum ada laporan perkembangan pada semester yang dipilih.');
}

/* ---------- Hitung hasil akhir semester ---------- */

$perAspek = [];
$berat = [];
$tinggi = [];

foreach ($perBulan as $ym => $dataBulan) {

    if (
        $dataBulan['berat'] !== null &&
        $dataBulan['berat'] !== '' &&
        (float) $dataBulan['berat'] > 0
    ) {
        $berat[$ym] = (float) $dataBulan['berat'];
    }

    if (
        $dataBulan['tinggi'] !== null &&
        $dataBulan['tinggi'] !== '' &&
        (float) $dataBulan['tinggi'] > 0
    ) {
        $tinggi[$ym] = (float) $dataBulan['tinggi'];
    }

    foreach ($dataBulan['aspek'] as $kunci => $dataAspek) {

        if (!isset($perAspek[$kunci])) {
            $perAspek[$kunci] = [
                'skor' => [],
                'catatan' => '',
                'catatan_bulan' => [],
                'evaluasi' => '',
            ];
        }

        $kode = $dataAspek['capaian'];

        if (isset($infoCapaian[$kode])) {
            $perAspek[$kunci]['skor'][$ym] =
                $infoCapaian[$kode]['skor'];
        }

        if ($dataAspek['catatan'] !== '') {
            $perAspek[$kunci]['catatan'] = $dataAspek['catatan'];
            $perAspek[$kunci]['catatan_bulan'][$ym] = $dataAspek['catatan'];
        }

        if (!empty($dataAspek['evaluasi'])) {
            $perAspek[$kunci]['evaluasi'] = $dataAspek['evaluasi'];
        }
    }
}

/* Urutkan aspek mengikuti konfigurasi halaman orang tua */

uksort($perAspek, function ($a, $b) use ($infoAspek) {
    $urutan = array_keys($infoAspek);

    $ia = array_search($a, $urutan, true);
    $ib = array_search($b, $urutan, true);

    $ia = ($ia === false) ? 99 : $ia;
    $ib = ($ib === false) ? 99 : $ib;

    return $ia <=> $ib;
});

$hasilAspek = [];

foreach ($perAspek as $kunci => $isi) {

    if (count($isi['skor']) === 0) {
        continue;
    }

    $rata = array_sum($isi['skor']) / count($isi['skor']);

    $skorBulat = (int) floor($rata + 0.5);
    $skorBulat = max(1, min(4, $skorBulat));

    $kodeAkhir = $kodePerSkor[$skorBulat];

    $bulanan = [];

    foreach ($isi['skor'] as $ym => $skor) {
        $nomorBulan = (int) substr($ym, 5, 2);

        $bulanan[] = [
            'bulan' => $bulanPendek[$nomorBulan],
            'kode'  => $kodePerSkor[$skor],
        ];
    }

    $hasilAspek[] = [
        'kunci' => $kunci,
        'nama' => $infoAspek[$kunci] ?? ucfirst($kunci),
        'kode' => $kodeAkhir,
        'keterangan' => $infoCapaian[$kodeAkhir]['nama'],
        'warna' => $infoCapaian[$kodeAkhir]['warna'],
        'catatan' => $isi['catatan'],
        'catatan_bulan' => $isi['catatan_bulan'],
        'evaluasi_semester' => $isi['evaluasi'],
        'bulanan' => $bulanan,
    ];
}

/* ---------- Foto dokumentasi per aspek ---------- */

$folderFotoSem = __DIR__ . '/../../uploads/laporan_semester/';
$fotoPerAspek  = [];

foreach (pdf_rows(
    $conn,
    "SELECT aspek_perkembangan, nama_file
     FROM laporan_semester_foto
     WHERE id_siswa = ? AND semester = ? AND tahun = ?
     ORDER BY id_foto ASC",
    'isi',
    [$idAnak, $semester, $tahun]
) as $fr) {
    $kunciFoto = strtolower(trim((string) $fr['aspek_perkembangan']));
    $fotoPerAspek[$kunciFoto][] = $fr['nama_file'];
}

/* ---------- Rekap pertumbuhan ---------- */

$bbAwal = $berat ? reset($berat) : null;
$bbAkhir = $berat ? end($berat) : null;

$tbAwal = $tinggi ? reset($tinggi) : null;
$tbAkhir = $tinggi ? end($tinggi) : null;

/* ---------- Rekap absensi semester ---------- */

$tanggalAwal = sprintf('%04d-%02d-01', $tahun, $bulanAwal);

$tanggalAkhir = date(
    'Y-m-t',
    strtotime(sprintf('%04d-%02d-01', $tahun, $bulanAkhir))
);

$absensiData = pdf_rows(
    $conn,
    "
        SELECT
            COUNT(*) AS total,
            SUM(status_kehadiran = 'hadir') AS hadir,
            SUM(status_kehadiran = 'sakit') AS sakit,
            SUM(status_kehadiran = 'izin') AS izin
        FROM absensi
        WHERE id_siswa = ?
          AND tanggal BETWEEN ? AND ?
    ",
    'iss',
    [$idAnak, $tanggalAwal, $tanggalAkhir]
);

$absensi = $absensiData[0] ?? [];

$totalAbsensi = (int) ($absensi['total'] ?? 0);
$hadir = (int) ($absensi['hadir'] ?? 0);
$sakit = (int) ($absensi['sakit'] ?? 0);
$izin = (int) ($absensi['izin'] ?? 0);
$alpa = max(0, $totalAbsensi - $hadir - $sakit - $izin);

/* ---------- Identitas orang tua ---------- */

$ortuData = pdf_rows(
    $conn,
    "SELECT nama_ortu FROM orang_tua WHERE id_ortu = ? LIMIT 1",
    'i',
    [$idOrtu]
);

$namaOrtu = (string) ($ortuData[0]['nama_ortu'] ?? '');

/* ---------- Identitas rapor ---------- */

$tglLahir = '';

foreach (['tanggal_lahir', 'tgl_lahir', 'lahir'] as $kolom) {
    if (!empty($anak[$kolom])) {
        $tglLahir = $anak[$kolom];
        break;
    }
}

$bulanTerakhir = array_key_last($perBulan);

$usia = pdf_usia($tglLahir, $bulanTerakhir);

$jenisSemester = ($semester === 'Semester 1') ? 'Ganjil' : 'Genap';

$periode = $namaBulan[$bulanAwal] . ' - ' .
           $namaBulan[$bulanAkhir] . ' ' . $tahun;

$tanggalCetak = date('j') . ' ' .
                $namaBulan[(int) date('n')] . ' ' .
                date('Y');

$kelompok = (string) (
    $anak['kelompok'] ??
    $anak['kelas'] ??
    ''
);

/* ---------- Nama wali kelas & kepala sekolah (otomatis dari tabel guru) ---------- */

try {
    /* Kepala sekolah: guru aktif dengan jabatan mengandung "Kepala" */
    $kepsekData = pdf_rows(
        $conn,
        "SELECT nama_guru, nip FROM guru
         WHERE TRIM(status) = 'aktif' AND jabatan LIKE '%Kepala%'
         ORDER BY id_guru ASC LIMIT 1"
    );
    if ($kepsekData && trim((string) $kepsekData[0]['nama_guru']) !== '') {
        $SEKOLAH['kepsek']     = trim((string) $kepsekData[0]['nama_guru']);
        $SEKOLAH['kepsek_nip'] = trim((string) ($kepsekData[0]['nip'] ?? ''));
    }

    /* Wali kelas: guru aktif dengan jabatan Guru Kelas / Guru Wali Kelas */
    $waliData = pdf_rows(
        $conn,
        "SELECT nama_guru, nip FROM guru
         WHERE TRIM(status) = 'aktif'
           AND (jabatan LIKE '%Guru%Kelas%' OR jabatan LIKE '%Wali%Kelas%')
           AND jabatan NOT LIKE '%Kepala%'
         ORDER BY id_guru ASC LIMIT 1"
    );
    if ($waliData && trim((string) $waliData[0]['nama_guru']) !== '') {
        $SEKOLAH['wali_kelas']     = trim((string) $waliData[0]['nama_guru']);
        $SEKOLAH['wali_kelas_nip'] = trim((string) ($waliData[0]['nip'] ?? ''));
    }
} catch (Throwable $e) {
    /* kalau query gagal, pakai nilai bawaan di $SEKOLAH */
}

/* ---------- HTML PDF ---------- */

$html = '
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
    @page {
        margin: 28px 32px;
    }

    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 10px;
        color: #1f2937;
        line-height: 1.5;
    }

    .kop {
        border-bottom: 2px solid #4338ca;
        padding-bottom: 12px;
        margin-bottom: 16px;
    }

    .kop-tabel {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }

    .kop-logo {
        width: 120px;
        vertical-align: middle;
        text-align: left;
    }

    .kop-logo img {
        width: 64px;
        height: 64px;
    }

    .kop-teks {
        vertical-align: middle;
        text-align: center;
    }

    .kop-badge {
        width: 120px;
        white-space: nowrap;
        vertical-align: top;
        text-align: right;
    }

    .nama-sekolah {
        font-size: 22px;
        font-weight: bold;
        color: #312e81;
        text-transform: uppercase;
        text-align: center;
        line-height: 1.25;
    }

    .sub-sekolah {
        color: #4b5563;
        font-size: 10px;
        text-align: center;
    }

    .kurikulum {
        display: inline-block;
        background: #eef0ff;
        color: #4338ca;
        padding: 5px 9px;
        border-radius: 5px;
        font-weight: bold;
        font-size: 8px;
    }

    .judul {
        text-align: center;
        margin: 18px 0 15px;
    }

    .judul h2 {
        font-size: 15px;
        margin: 0 0 5px;
        color: #111827;
    }

    .judul p {
        margin: 2px 0;
        color: #6b7280;
    }

    .identitas {
        width: 100%;
        border-collapse: collapse;
        background: #f8f9fc;
        margin-bottom: 15px;
    }

    .identitas td {
        padding: 7px 9px;
        border: 1px solid #e5e7eb;
        width: 50%;
    }

    .bagian {
        font-size: 11px;
        font-weight: bold;
        color: #3730a3;
        margin: 15px 0 8px;
        border-bottom: 1px solid #dbe2f0;
        padding-bottom: 4px;
    }

    .pertumbuhan {
        width: 100%;
        border-collapse: separate;
        border-spacing: 7px 0;
    }

    .pertumbuhan td {
        width: 50%;
        padding: 10px;
        text-align: center;
        border: 1px solid #e5e7eb;
        border-radius: 6px;
    }

    .nilai {
        font-size: 15px;
        font-weight: bold;
        margin: 3px 0;
    }

    .aspek {
        border: 1px solid #dbe2f0;
        border-radius: 6px;
        padding: 10px;
        margin-bottom: 9px;
        page-break-inside: avoid;
    }

    .aspek-head {
        width: 100%;
        border-collapse: collapse;
    }

    .aspek-head td {
        padding: 0;
        vertical-align: middle;
    }

    .aspek-nama {
        font-size: 11px;
        font-weight: bold;
    }

    .predikat {
        text-align: right;
        font-weight: bold;
    }

    .catatan {
        background: #f8f9fc;
        border-radius: 4px;
        padding: 7px;
        margin-top: 8px;
        white-space: pre-line;
    }

    .bulanan {
        margin-top: 7px;
        color: #6b7280;
        font-size: 9px;
    }

    .absensi {
        width: 100%;
        border-collapse: collapse;
        text-align: center;
        margin-top: 5px;
    }

    .absensi td {
        border: 1px solid #e5e7eb;
        padding: 9px;
        width: 25%;
    }

    .absensi strong {
        display: block;
        font-size: 17px;
    }

    .hadir { color: #16a34a; }
    .sakit { color: #2563eb; }
    .izin { color: #d97706; }
    .alpa { color: #dc2626; }

    .catatan-aturan {
        background: #f8f9fc;
        border: 1px solid #e5e7eb;
        padding: 8px;
        margin-top: 12px;
        font-size: 9px;
    }

    .ttd {
        width: 100%;
        margin-top: 30px;
        text-align: center;
        page-break-inside: avoid;
    }

    .ttd td {
        width: 33.33%;
        vertical-align: top;
    }

    .ruang-ttd {
        height: 55px;
    }

    .nama-ttd {
        font-weight: bold;
        text-decoration: underline;
    }

    .footer {
        position: fixed;
        bottom: -16px;
        left: 0;
        right: 0;
        text-align: center;
        font-size: 8px;
        color: #9ca3af;
    }
</style>
</head>
<body>

<div class="footer">
    ' . pdf_esc($SEKOLAH['nama']) . ' - Laporan Perkembangan Peserta Didik
</div>

<div class="kop">
    <table class="kop-tabel">
        <tr>
            <td class="kop-logo">' . ($logoSrc !== '' ? '<img src="' . $logoSrc . '" alt="Logo">' : '') . '</td>
            <td class="kop-teks">
                <div class="sub-sekolah">' . pdf_esc($SEKOLAH['yayasan']) . '</div>
                <div class="nama-sekolah">' . pdf_esc($SEKOLAH['nama']) . '</div>
                <div class="sub-sekolah">NPSN: ' . pdf_esc($SEKOLAH['npsn']) . '</div>
                <div class="sub-sekolah">' . pdf_esc($SEKOLAH['alamat']) . '</div>
                <div class="sub-sekolah">Telp: ' . pdf_esc($SEKOLAH['telepon']) . ' | Email: ' . pdf_esc($SEKOLAH['email']) . '</div>
            </td>
            <td class="kop-badge"><span class="kurikulum">' . pdf_esc($SEKOLAH['kurikulum']) . '</span></td>
        </tr>
    </table>
</div>

<div class="judul">
    <h2>LAPORAN CAPAIAN PERKEMBANGAN PESERTA DIDIK</h2>
    <strong>' . pdf_esc($semester) . ' (' . pdf_esc($jenisSemester) . ')</strong>
    <p>Periode: ' . pdf_esc($periode) . '</p>
</div>

<table class="identitas">
<tr>
    <td><strong>Nama Siswa:</strong> ' . pdf_esc($anak['nama_siswa']) . '</td>
    <td><strong>Kelas / Kelompok:</strong> ' . pdf_esc($kelompok ?: '-') . '</td>
</tr>
<tr>
    <td><strong>NIS:</strong> ' . pdf_esc($anak['nis'] ?? '-') . '</td>
    <td><strong>Usia:</strong> ' . pdf_esc($usia ?: '-') . '</td>
</tr>
<tr>
    <td><strong>Orang Tua / Wali:</strong> ' . pdf_esc($namaOrtu ?: '-') . '</td>
    <td><strong>Wali Kelas:</strong> ' . pdf_esc($SEKOLAH['wali_kelas'] ?: '-') . '</td>
</tr>
</table>

<div class="bagian">I. PERTUMBUHAN FISIK</div>

<table class="pertumbuhan">
<tr>
    <td>
        <div>Berat Badan</div>
        <div class="nilai">' .
            ($bbAwal !== null
                ? pdf_esc(pdf_angka($bbAwal) . ' → ' . pdf_angka($bbAkhir) . ' kg')
                : '-') .
        '</div>
        <small>Awal hingga akhir semester</small>
    </td>
    <td>
        <div>Tinggi Badan</div>
        <div class="nilai">' .
            ($tbAwal !== null
                ? pdf_esc(pdf_angka($tbAwal) . ' → ' . pdf_angka($tbAkhir) . ' cm')
                : '-') .
        '</div>
        <small>Awal hingga akhir semester</small>
    </td>
</tr>
</table>

<div class="bagian">II. CAPAIAN PERKEMBANGAN PER ASPEK</div>
';

foreach ($hasilAspek as $i => $aspek) {

    $rangkaian = [];

    foreach ($aspek['bulanan'] as $bulan) {
        $rangkaian[] = $bulan['bulan'] . ' ' . $bulan['kode'];
    }

    $catatanHtml = '';

    if (!empty($aspek['catatan_bulan'])) {
        foreach ($aspek['catatan_bulan'] as $ymC => $teksC) {
            $namaBulanC = $namaBulan[(int) substr($ymC, 5, 2)] ?? $ymC;
            $catatanHtml .= '<strong>' . pdf_esc($namaBulanC) . ':</strong> '
                          . nl2br(pdf_esc($teksC)) . '<br>';
        }
    } else {
        $catatanHtml = pdf_esc('Belum ada catatan dari guru.');
    }

    $evaluasiHtml = '';
    if (!empty($aspek['evaluasi_semester'])) {
        $evaluasiHtml = '
        <div class="catatan" style="margin-top:6px;background:#eef4ff;">
            <strong>Evaluasi Semester:</strong><br>' .
            nl2br(pdf_esc($aspek['evaluasi_semester'])) . '
        </div>';
    }

    $fotoHtml = pdf_foto_aspek_html($fotoPerAspek[$aspek['kunci']] ?? [], $folderFotoSem);

    $html .= '
    <div class="aspek">
        <table class="aspek-head">
            <tr>
                <td class="aspek-nama">' .
                    chr(65 + $i) . '. ' . pdf_esc($aspek['nama']) .
                '</td>
                <td class="predikat" style="color:' . pdf_esc($aspek['warna']) . ';">
                    ' . pdf_esc($aspek['kode']) . ' - ' .
                    pdf_esc($aspek['keterangan']) . '
                </td>
            </tr>
        </table>

        <div class="catatan">
            <strong>Catatan Guru per Bulan:</strong><br>' .
            $catatanHtml . '
        </div>' . $evaluasiHtml . $fotoHtml . '

        <div class="bulanan">
            <strong>Perkembangan bulanan:</strong>
            ' . pdf_esc(implode(' | ', $rangkaian)) . '
        </div>
    </div>';
}

$html .= '
<div class="catatan-aturan">
    <strong>Keterangan capaian:</strong><br>
    BSB = Berkembang Sangat Baik |
    BSH = Berkembang Sesuai Harapan |
    MB = Mulai Berkembang |
    BB = Belum Berkembang
    <br><br>
    <strong>Cara menghitung hasil akhir:</strong>
    BSB = 4, BSH = 3, MB = 2, dan BB = 1.
    Hasil akhir setiap aspek dihitung dari rata-rata capaian bulanan,
    kemudian dibulatkan ke kode capaian terdekat.
    Setiap aspek dinilai secara terpisah.
</div>

<div class="bagian">III. REKAPITULASI KEHADIRAN</div>

<p>
    Periode absensi:
    ' . pdf_esc($tanggalAwal) . ' sampai ' . pdf_esc($tanggalAkhir) . '
</p>

<table class="absensi">
<tr>
    <td><strong class="hadir">' . $hadir . '</strong>Hadir</td>
    <td><strong class="sakit">' . $sakit . '</strong>Sakit</td>
    <td><strong class="izin">' . $izin . '</strong>Izin</td>
    <td><strong class="alpa">' . $alpa . '</strong>Alpa</td>
</tr>
</table>

<p>
    Total hari tercatat: ' . $totalAbsensi . '
    &nbsp; | &nbsp;
    Persentase hadir: ' .
    ($totalAbsensi > 0 ? round(($hadir / $totalAbsensi) * 100) : 0) . '%
</p>

<table class="ttd">
<tr>
    <td>Mengetahui,<br>Orang Tua / Wali Murid</td>
    <td>' . pdf_esc($SEKOLAH['kota'] !== '' ? $SEKOLAH['kota'] . ', ' : '') . pdf_esc($tanggalCetak) .
    '<br>Guru Wali Kelas</td>
    <td>Mengesahkan,<br>Kepala Sekolah</td>
</tr>
<tr>
    <td class="ruang-ttd"></td>
    <td class="ruang-ttd"></td>
    <td class="ruang-ttd"></td>
</tr>
<tr>
    <td class="nama-ttd">' . pdf_esc($namaOrtu ?: '........................') . '</td>
    <td class="nama-ttd">' . pdf_esc($SEKOLAH['wali_kelas'] ?: '........................') . '</td>
    <td class="nama-ttd">' . pdf_esc($SEKOLAH['kepsek'] ?: '........................') . '</td>
</tr>
<tr>
    <td></td>
    <td>' . (!empty($SEKOLAH['wali_kelas_nip']) ? 'NIP. ' . pdf_esc($SEKOLAH['wali_kelas_nip']) : '') . '</td>
    <td>' . (!empty($SEKOLAH['kepsek_nip']) ? 'NIP. ' . pdf_esc($SEKOLAH['kepsek_nip']) : '') . '</td>
</tr>
</table>

</body>
</html>
';

/* ==========================================================
   OUTPUT
   preview=1 -> tampil sebagai halaman web (HTML), belum diunduh
   lainnya   -> unduh PDF
========================================================== */

$inline = (($_GET['preview'] ?? '') === '1');

/* ---------- Pratinjau tampilan (HTML, bukan PDF) ---------- */
if ($inline) {

    $urlUnduh = 'cetak_pdf.php?' . http_build_query([
        'anak'     => $idAnak,
        'semester' => $semester,
        'tahun'    => $tahun,
    ]);

    $cssPratinjau = '
    <style>
        html { background: #e5e7eb; }
        body {
            max-width: 794px;
            margin: 70px auto 30px;
            padding: 40px 44px;
            background: #fff;
            box-shadow: 0 2px 12px rgba(0,0,0,.15);
            font-size: 12px;
        }
        .footer { display: none; }
        .bar-pratinjau {
            position: fixed; top: 0; left: 0; right: 0; z-index: 10;
            display: flex; justify-content: space-between; align-items: center;
            background: #1f2937; color: #fff; padding: 10px 18px;
            font-family: sans-serif; font-size: 14px;
        }
        .bar-pratinjau a {
            background: #2563eb; color: #fff; text-decoration: none;
            padding: 7px 14px; border-radius: 8px; font-weight: bold;
        }
        @media (max-width: 820px) {
            body { margin: 60px 0 0; padding: 20px 16px; box-shadow: none; }
        }
    </style>';

    $bar = '
    <div class="bar-pratinjau">
        <span>Pratinjau rapor (belum diunduh)</span>
        <a href="' . pdf_esc($urlUnduh) . '">Unduh PDF</a>
    </div>';

    $htmlPratinjau = str_replace('</head>', $cssPratinjau . '</head>', $html);
    $htmlPratinjau = str_replace('<body>', '<body>' . $bar, $htmlPratinjau);

    header('Content-Type: text/html; charset=UTF-8');
    echo $htmlPratinjau;
    exit;
}

/* ---------- Unduh PDF (Dompdf) ---------- */

$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$namaFile = 'Rapor_' .
    ($semester === 'Semester 1' ? 'Sem1' : 'Sem2') . '_' .
    preg_replace('/[^A-Za-z0-9_-]+/', '_', trim($anak['nama_siswa'])) .
    '_' . $tahun . '.pdf';

$dompdf->stream($namaFile, [
    'Attachment' => true
]);

exit;