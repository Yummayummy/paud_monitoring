<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ==========================================================
   LAPORAN PERKEMBANGAN SEMESTER (orang tua)
   - Hanya menampilkan anak milik orang tua yang login.
   - Hasil akhir semester = rata-rata capaian bulanan
     (BB=1, MB=2, BSH=3, BSB=4) dibulatkan ke kode terdekat.
   - Grafik berat & tinggi badan menampilkan riwayat 6 bulan
     sebelum s/d 6 bulan sesudah semester yang dipilih.
========================================================== */

$daftarNamaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

$bulanPendek = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
    7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

$daftarSemester = ['Semester 1', 'Semester 2'];

/* Semester 1 = Januari - Juni, Semester 2 = Juli - Desember */
$rentangSemester = [
    'Semester 1' => [1, 6],
    'Semester 2' => [7, 12],
];

/* ==========================================================
   DATA SEKOLAH UNTUK KOP & TANDA TANGAN RAPOR (PDF)
   Ubah sesuai data sekolah kamu. Kosongkan ('') jika tidak dipakai.
========================================================== */
$SEKOLAH = [
    'nama'       => 'PAUD Latansa',
    'izin'       => 'Yayasan Desa Bumiroso • NPSN: 69847536',
    'alamat'     => 'Desa Bumiroso, Kec. Watumalang, Kab. Wonosobo, Jawa Tengah | Telp: 0852-2550-7604',
    'kurikulum'  => 'Kurikulum Merdeka',
    'kota'       => 'Wonosobo',
    'wali_kelas' => '',
    'kepsek'     => '',
];

/* nilai di database => [label, ikon, warna, warna latar] (urutan = urutan tampil) */
$infoAspek = [
    'kognitif'         => ['Kognitif',         'bi-lightbulb',        '#2563eb', '#e8f0ff'],
    'motorik'          => ['Motorik',          'bi-person-walking',   '#ea580c', '#fff0e3'],
    'motorik kasar'    => ['Motorik Kasar',    'bi-person-walking',   '#ea580c', '#fff0e3'],
    'motorik halus'    => ['Motorik Halus',    'bi-hand-index-thumb', '#9333ea', '#f3e8ff'],
    'sosial emosional' => ['Sosial Emosional', 'bi-emoji-smile',      '#db2777', '#fdeaf3'],
    'agama'            => ['Agama',            'bi-stars',            '#0d9488', '#e0f7f3'],
];

/* kode => [keterangan, warna, warna latar, skor] */
$infoCapaian = [
    'BSB' => ['Berkembang Sangat Baik',    '#16a34a', '#dcfce7', 4],
    'BSH' => ['Berkembang Sesuai Harapan', '#2563eb', '#dbeafe', 3],
    'MB'  => ['Mulai Berkembang',          '#d97706', '#fef3c7', 2],
    'BB'  => ['Belum Berkembang',          '#dc2626', '#fee2e2', 1],
];

$kodePerSkor = [4 => 'BSB', 3 => 'BSH', 2 => 'MB', 1 => 'BB'];

/* kode => label ramah yang ditampilkan ke orang tua (menggantikan BB/MB/BSH/BSB) */
$labelCapaian = [
    'BSB' => 'Sangat Baik',
    'BSH' => 'Sesuai Harapan',
    'MB'  => 'Mulai Berkembang',
    'BB'  => 'Perlu Didampingi',
];


/* ---------- Fungsi bantu ---------- */

function q_rows($conn, $sql, $types = '', $params = [])
{
    $rows = [];
    $st   = mysqli_prepare($conn, $sql);

    if ($types !== '') {
        mysqli_stmt_bind_param($st, $types, ...$params);
    }
    mysqli_stmt_execute($st);
    $res = mysqli_stmt_get_result($st);

    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
    }
    mysqli_stmt_close($st);

    return $rows;
}

/* rata-rata skor => kode capaian terdekat (1.5 dibulatkan ke atas) */
function skor_ke_kode($skor)
{
    global $kodePerSkor;

    $bulat = (int) floor($skor + 0.5);
    $bulat = max(1, min(4, $bulat));

    return $kodePerSkor[$bulat];
}

function badge_kode($kode)
{
    global $infoCapaian, $labelCapaian;

    if (!isset($infoCapaian[$kode])) {
        return '<span class="cap-badge" style="background:#f1f3f6;color:#6b7280;">-</span>';
    }

    $c = $infoCapaian[$kode];

    return '<span class="cap-badge" title="' . htmlspecialchars($c[0]) . '" style="background:' . $c[2] . ';color:' . $c[1] . ';">'
         . htmlspecialchars($labelCapaian[$kode] ?? $kode) . '</span>';
}

function angka_rapi($angka)
{
    if ($angka === null || $angka === '') {
        return '';
    }
    return rtrim(rtrim(number_format((float) $angka, 2, '.', ''), '0'), '.');
}

function hitung_usia($tglLahir, $ym)
{
    if (empty($tglLahir) || $tglLahir === '0000-00-00' || !preg_match('/^\d{4}-\d{2}$/', (string) $ym)) {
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
    $d = $lahir->diff($acuan);

    return $d->y . ' Tahun ' . $d->m . ' Bulan';
}

function urutan_aspek($kunci)
{
    global $infoAspek;

    $i = array_search($kunci, array_keys($infoAspek), true);

    return ($i === false) ? 99 : $i;
}

function info_aspek($kunci)
{
    global $infoAspek;

    if (isset($infoAspek[$kunci])) {
        return $infoAspek[$kunci];
    }

    return [($kunci !== '' ? ucfirst($kunci) : 'Aspek lainnya'), 'bi-circle', '#6b7280', '#f1f3f6'];
}

/* Hasil akhir 1 semester untuk 1 anak. $bulanData: ym => ['berat','tinggi','aspek'=>[kunci=>[capaian,catatan]]] */
function hitung_hasil($bulanData)
{
    global $infoCapaian;

    ksort($bulanData);

    $perAspek = [];
    $berat    = [];
    $tinggi   = [];

    foreach ($bulanData as $ym => $b) {

        if ($b['berat']  !== null && $b['berat']  !== '' && (float) $b['berat']  > 0) { $berat[$ym]  = (float) $b['berat'];  }
        if ($b['tinggi'] !== null && $b['tinggi'] !== '' && (float) $b['tinggi'] > 0) { $tinggi[$ym] = (float) $b['tinggi']; }

        foreach ($b['aspek'] as $kunci => $a) {

            if (!isset($perAspek[$kunci])) {
                $perAspek[$kunci] = ['skor' => [], 'catatan' => '', 'catatan_bulan' => [], 'evaluasi' => ''];
            }

            if (isset($infoCapaian[$a['capaian']])) {
                $perAspek[$kunci]['skor'][$ym] = $infoCapaian[$a['capaian']][3];
            }

            if ($a['catatan'] !== '') {
                $perAspek[$kunci]['catatan'] = $a['catatan'];   // catatan terbaru
                $perAspek[$kunci]['catatan_bulan'][$ym] = $a['catatan'];   // catatan tiap bulan
            }

            if (!empty($a['evaluasi'])) {
                $perAspek[$kunci]['evaluasi'] = $a['evaluasi'];
            }
        }
    }

    uksort($perAspek, function ($a, $b) {
        return urutan_aspek($a) <=> urutan_aspek($b);
    });

    $hasilAspek = [];
    $jumlahRata = [];

    foreach ($perAspek as $kunci => $isi) {

        if (count($isi['skor']) === 0) {
            continue;
        }

        $rata  = array_sum($isi['skor']) / count($isi['skor']);
        $awal  = reset($isi['skor']);
        $akhir = end($isi['skor']);

        if (count($isi['skor']) < 2)      { $tren = '-'; }
        elseif ($akhir > $awal)           { $tren = 'naik'; }
        elseif ($akhir < $awal)           { $tren = 'turun'; }
        else                              { $tren = 'tetap'; }

        $hasilAspek[$kunci] = [
            'skor'              => $isi['skor'],
            'rata'              => $rata,
            'kode'              => skor_ke_kode($rata),
            'tren'              => $tren,
            'catatan'           => $isi['catatan'],
            'catatan_bulan'     => $isi['catatan_bulan'],
            'evaluasi_semester' => $isi['evaluasi'],
        ];

        $jumlahRata[] = $rata;
    }

    $overall = count($jumlahRata) ? array_sum($jumlahRata) / count($jumlahRata) : null;

    return [
        'aspek'          => $hasilAspek,
        'overall_rata'   => $overall,
        'overall_kode'   => ($overall !== null) ? skor_ke_kode($overall) : '',
        'bulan_terlapor' => count($bulanData),
        'berat'          => $berat,
        'tinggi'         => $tinggi,
    ];
}


/* ---------- Grafik SVG (tanpa library) ---------- */

/*
 * $labels : label sumbu X (bulan)
 * $series : [ ['nama','warna','nilai'=>[...null boleh...]], ... ]
 * $ticks  : [[nilai, 'teks'], ...] untuk sumbu Y
 * $jitter : geser kecil antar-garis supaya garis yang nilainya sama tidak saling menutupi
 * $sorot  : daftar indeks X yang termasuk semester terpilih (diberi latar biru & titik terisi)
 */
function svg_grafik($labels, $series, $yMin, $yMax, $ticks, $h = 260, $jitter = 0.0, $satuan = '', $sorot = [], $lebar = 640)
{
    $w  = $lebar; $ml = 46; $mr = 18; $mt = 14; $mb = 32;
    $pw = $w - $ml - $mr;
    $ph = $h - $mt - $mb;
    $n  = count($labels);

    $px = function ($i) use ($n, $ml, $pw) {
        return $n > 1 ? $ml + $pw * $i / ($n - 1) : $ml + $pw / 2;
    };
    $py = function ($v) use ($yMin, $yMax, $mt, $ph) {
        return $mt + $ph * (1 - ($v - $yMin) / max(0.0001, $yMax - $yMin));
    };

    $o = '<svg class="grafik" viewBox="0 0 ' . $w . ' ' . $h . '" xmlns="http://www.w3.org/2000/svg" role="img">';

    /* latar penanda bulan pada semester yang dipilih */
    if (count($sorot) > 0) {
        $langkah = $n > 1 ? $pw / ($n - 1) : $pw;
        $x1 = max($ml, $px(min($sorot)) - $langkah / 2);
        $x2 = min($w - $mr, $px(max($sorot)) + $langkah / 2);
        $o .= '<rect x="' . round($x1, 1) . '" y="' . $mt . '" width="' . round($x2 - $x1, 1) . '" height="' . $ph . '" rx="6" fill="#e6eeff" opacity="0.8"/>';
    }

    foreach ($ticks as $t) {
        $yy = round($py($t[0]), 1);
        $o .= '<line x1="' . $ml . '" y1="' . $yy . '" x2="' . ($w - $mr) . '" y2="' . $yy . '" stroke="#eef1f6" stroke-width="1"/>';
        $o .= '<text x="' . ($ml - 8) . '" y="' . ($yy + 4) . '" text-anchor="end" font-size="11" fill="#6b7280">' . htmlspecialchars($t[1]) . '</text>';
    }

    foreach ($labels as $i => $lab) {
        $tebal = in_array($i, $sorot, true) ? ' font-weight="700"' : '';
        $o .= '<text x="' . round($px($i), 1) . '" y="' . ($h - 10) . '" text-anchor="middle" font-size="10.5" fill="#6b7280"' . $tebal . '>' . htmlspecialchars($lab) . '</text>';
    }

    $jumlahSeries = count($series);

    foreach ($series as $si => $s) {

        $geser  = $jitter * ($si - ($jumlahSeries - 1) / 2);
        $segmen = [];

        $tutup = function () use (&$segmen, &$o, $s) {
            if (count($segmen) >= 2) {
                $o .= '<polyline points="' . implode(' ', $segmen) . '" fill="none" stroke="' . $s['warna'] . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
            }
            $segmen = [];
        };

        foreach ($s['nilai'] as $i => $v) {
            if ($v === null) {
                $tutup();
                continue;
            }
            $segmen[] = round($px($i), 1) . ',' . round($py($v + $geser), 1);
        }
        $tutup();

        foreach ($s['nilai'] as $i => $v) {
            if ($v === null) {
                continue;
            }
            $teks  = $s['nama'] . ' - ' . $labels[$i] . ': ' . (isset($s['teks'][$i]) ? $s['teks'][$i] : $v . $satuan);
            $isian = in_array($i, $sorot, true) ? $s['warna'] : '#fff';

            $o .= '<circle cx="' . round($px($i), 1) . '" cy="' . round($py($v + $geser), 1) . '" r="4.5" fill="' . $isian . '" stroke="' . $s['warna'] . '" stroke-width="2.5">'
                . '<title>' . htmlspecialchars($teks) . '</title></circle>';
        }
    }

    $o .= '</svg>';

    return $o;
}

/* Sumbu Y otomatis untuk berat/tinggi badan */
function ticks_angka($nilai, $satuan)
{
    $min = min($nilai);
    $max = max($nilai);

    if ($max - $min < 1) {
        $min -= 1;
        $max += 1;
    }

    $pad = ($max - $min) * 0.15;
    $min = floor($min - $pad);
    $max = ceil($max + $pad);

    $ticks = [];
    for ($i = 0; $i <= 4; $i++) {
        $v = $min + ($max - $min) * $i / 4;
        $ticks[] = [$v, angka_rapi(round($v, 1)) . $satuan];
    }

    return [$min, $max, $ticks];
}

/* siapkan label, nilai, dan indeks sorotan untuk 1 metrik riwayat */
function siapkan_riwayat($data, $daftarBulanSemester)
{
    global $bulanPendek;

    $ymList = array_keys($data);
    $labels = [];
    $nilai  = [];
    $sorot  = [];

    $tahunBeda = count(array_unique(array_map(function ($ym) { return substr($ym, 0, 4); }, $ymList))) > 1;

    foreach ($ymList as $i => $ym) {
        $lab = $bulanPendek[(int) substr($ym, 5, 2)];
        if ($tahunBeda) { $lab .= ' ' . substr($ym, 2, 2); }

        $labels[]  = $lab;
        $nilai[$i] = $data[$ym];

        if (in_array($ym, $daftarBulanSemester, true)) { $sorot[] = $i; }
    }

    return [$labels, $nilai, $sorot];
}

/* selisih nilai terakhir dengan nilai sebelumnya */
function selisih_terakhir($data)
{
    $v = array_values($data);
    $n = count($v);

    return $n >= 2 ? $v[$n - 1] - $v[$n - 2] : null;
}

/* ==========================================================
   IDENTIFIKASI ORANG TUA & ANAK
========================================================== */
$idOrtu = (int) ($_SESSION['id_ortu'] ?? 0);

if ($idOrtu === 0 && !empty($_SESSION['id_user'])) {
    $r = q_rows($conn, "SELECT id_ortu FROM orang_tua WHERE id_user = ? LIMIT 1", 'i', [(int) $_SESSION['id_user']]);
    $idOrtu = (int) ($r[0]['id_ortu'] ?? 0);
}

$anakList = [];
if ($idOrtu > 0) {
    foreach (q_rows($conn, "SELECT * FROM siswa WHERE id_ortu = ? ORDER BY nama_siswa ASC", 'i', [$idOrtu]) as $a) {
        $anakList[(int) $a['id_siswa']] = $a;
    }
}

$idAnak = (int) ($_GET['anak'] ?? 0);
if (!isset($anakList[$idAnak])) {
    $idAnak = $anakList ? (int) array_key_first($anakList) : 0;
}
$anak = $anakList[$idAnak] ?? null;

/* ==========================================================
   FILTER SEMESTER & TAHUN (hanya dari laporan anak ini)
========================================================== */
$daftarTahun = [];
$semesterDefault = 'Semester 1';
$tahunDefault = (int) date('Y');

if ($anak) {
    foreach (q_rows($conn, "
        SELECT DISTINCT YEAR(bulan) AS tahun
        FROM laporan_perkembangan
        WHERE id_siswa = ? AND bulan IS NOT NULL AND bulan <> '0000-00-00'
        ORDER BY tahun DESC
    ", 'i', [$idAnak]) as $t) {
        $daftarTahun[] = (int) $t['tahun'];
    }

    $terbaru = q_rows($conn, "
        SELECT MONTH(bulan) AS bln, YEAR(bulan) AS tahun
        FROM laporan_perkembangan
        WHERE id_siswa = ? AND bulan IS NOT NULL AND bulan <> '0000-00-00'
        ORDER BY bulan DESC, id_laporan DESC LIMIT 1
    ", 'i', [$idAnak]);

    if ($terbaru) {
        $semesterDefault = ((int) $terbaru[0]['bln'] <= 6) ? 'Semester 1' : 'Semester 2';
        $tahunDefault    = (int) $terbaru[0]['tahun'];
    }
}

$filterSemester = is_string($_GET['semester'] ?? null) ? trim($_GET['semester']) : $semesterDefault;
if (!in_array($filterSemester, $daftarSemester, true)) {
    $filterSemester = in_array($semesterDefault, $daftarSemester, true) ? $semesterDefault : 'Semester 1';
}

$tahunGet    = is_string($_GET['tahun'] ?? null) ? $_GET['tahun'] : '';
$filterTahun = (ctype_digit($tahunGet) && (int) $tahunGet >= 2000 && (int) $tahunGet <= 2100) ? (int) $tahunGet : $tahunDefault;

if (!in_array($filterTahun, $daftarTahun, true)) {
    $daftarTahun[] = $filterTahun;
    rsort($daftarTahun);
}

/* ==========================================================
   DATA LAPORAN ANAK
========================================================== */
$perBulan = [];   // ym => [berat, tinggi, aspek]
if ($anak) {
    $rows = q_rows($conn, "
        SELECT l.*, DATE_FORMAT(l.bulan, '%Y-%m') AS ym
        FROM laporan_perkembangan l
        WHERE l.id_siswa = ? AND YEAR(l.bulan) = ? AND MONTH(l.bulan) BETWEEN ? AND ?
        ORDER BY l.bulan ASC, l.id_laporan DESC
    ", 'iiii', [$idAnak, $filterTahun, $rentangSemester[$filterSemester][0], $rentangSemester[$filterSemester][1]]);

    foreach ($rows as $r) {
        $ym = $r['ym'];
        if (empty($ym)) { continue; }

        $kunci = strtolower(trim((string) $r['aspek_perkembangan']));

        if (!isset($perBulan[$ym])) {
            $perBulan[$ym] = ['berat' => $r['berat_badan'], 'tinggi' => $r['tinggi_badan'], 'aspek' => []];
        }
        if (!isset($perBulan[$ym]['aspek'][$kunci])) {
            $perBulan[$ym]['aspek'][$kunci] = [
                'capaian'  => $r['capaian'],
                'catatan'  => trim((string) $r['catatan_guru']),
                'evaluasi' => trim((string) ($r['evaluasi_semester'] ?? '')),
            ];
        }
    }
}

ksort($perBulan);
$daftarBulan = array_keys($perBulan);

$labelBulan = [];
foreach ($daftarBulan as $ym) {
    $labelBulan[] = $bulanPendek[(int) substr($ym, 5, 2)];
}

$h = $perBulan ? hitung_hasil($perBulan) : null;

/* Foto dokumentasi per aspek semester */
$fotoAspek = [];
if ($anak && $h !== null) {
    foreach (q_rows($conn, "
        SELECT aspek_perkembangan, nama_file
        FROM laporan_semester_foto
        WHERE id_siswa = ? AND semester = ? AND tahun = ?
        ORDER BY id_foto ASC
    ", 'isi', [$idAnak, $filterSemester, $filterTahun]) as $fr) {
        $kFoto = strtolower(trim((string) $fr['aspek_perkembangan']));
        $fotoAspek[$kFoto][] = (string) $fr['nama_file'];
    }
}

/* ==========================================================
   RIWAYAT BB & TB: 6 bulan sebelum s/d 6 bulan sesudah semester
========================================================== */
$riwayatBB = [];   // ym => nilai
$riwayatTB = [];

if ($anak) {
    $tglMulaiSem   = sprintf('%04d-%02d-01', $filterTahun, $rentangSemester[$filterSemester][0]);
    $tglSelesaiSem = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $filterTahun, $rentangSemester[$filterSemester][1])));

    $tglAwalR  = date('Y-m-01', strtotime($tglMulaiSem . ' -6 months'));
    $tglAkhirR = date('Y-m-t',  strtotime($tglSelesaiSem . ' +6 months'));

    $rowsR = q_rows($conn, "
        SELECT DATE_FORMAT(bulan, '%Y-%m') AS ym, berat_badan, tinggi_badan
        FROM laporan_perkembangan
        WHERE id_siswa = ? AND bulan BETWEEN ? AND ?
        ORDER BY bulan ASC, id_laporan DESC
    ", 'iss', [$idAnak, $tglAwalR, $tglAkhirR]);

    foreach ($rowsR as $r) {
        $ym = $r['ym'];
        if (empty($ym)) { continue; }

        if (!isset($riwayatBB[$ym]) && (float) $r['berat_badan']  > 0) { $riwayatBB[$ym] = (float) $r['berat_badan'];  }
        if (!isset($riwayatTB[$ym]) && (float) $r['tinggi_badan'] > 0) { $riwayatTB[$ym] = (float) $r['tinggi_badan']; }
    }
    ksort($riwayatBB);
    ksort($riwayatTB);
}

function url_sem($ubah = [])
{
    global $filterSemester, $filterTahun, $idAnak;

    return 'index.php?' . http_build_query(array_merge([
        'anak'     => $idAnak,
        'semester' => $filterSemester,
        'tahun'    => $filterTahun,
    ], $ubah));
}

$tahunAjaranLabel = $filterSemester . ' ' . $filterTahun;

/* ==========================================================
   DATA UNTUK DOWNLOAD RAPOR (PDF)
   Rekap kehadiran diambil dari menu Absensi (tabel absensi)
   pada rentang tanggal semester yang dipilih.
========================================================== */
$dataRapor = null;

if ($anak && $h !== null) {

    [$bln1, $bln2] = $rentangSemester[$filterSemester];
    $tglAwal  = sprintf('%04d-%02d-01', $filterTahun, $bln1);
    $tglAkhir = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $filterTahun, $bln2)));

    $ab = q_rows($conn, "
        SELECT COUNT(*) AS total,
               SUM(status_kehadiran = 'hadir') AS hadir,
               SUM(status_kehadiran = 'sakit') AS sakit,
               SUM(status_kehadiran = 'izin')  AS izin
        FROM absensi
        WHERE id_siswa = ? AND tanggal BETWEEN ? AND ?
    ", 'iss', [$idAnak, $tglAwal, $tglAkhir]);

    $abTotal = (int) ($ab[0]['total'] ?? 0);
    $abHadir = (int) ($ab[0]['hadir'] ?? 0);
    $abSakit = (int) ($ab[0]['sakit'] ?? 0);
    $abIzin  = (int) ($ab[0]['izin']  ?? 0);
    $abAlpa  = max(0, $abTotal - $abHadir - $abSakit - $abIzin);   // selain hadir/sakit/izin = alpa

    $namaOrtu = '';
    $ro = q_rows($conn, "SELECT nama_ortu FROM orang_tua WHERE id_ortu = ? LIMIT 1", 'i', [$idOrtu]);
    if ($ro) { $namaOrtu = (string) $ro[0]['nama_ortu']; }

    $ganjil = ($filterSemester === 'Semester 1');
    $tahunAjaran = $ganjil ? $filterTahun . '/' . ($filterTahun + 1) : ($filterTahun - 1) . '/' . $filterTahun;

    $aspekPdf = [];
    foreach ($h['aspek'] as $kunciP => $aP) {
        $bulananP = [];
        foreach ($aP['skor'] as $ymP => $skorP) {
            $bulananP[] = ['b' => $bulanPendek[(int) substr($ymP, 5, 2)], 'k' => $labelCapaian[$kodePerSkor[$skorP]]];
        }
        $catBulanP = [];
        foreach ($aP['catatan_bulan'] as $ymC => $tC) {
            $catBulanP[] = ['b' => $daftarNamaBulan[(int) substr($ymC, 5, 2)], 't' => $tC];
        }
        $aspekPdf[] = [
            'nama'    => info_aspek($kunciP)[0],
            'kode'    => $labelCapaian[$aP['kode']],
            'ket'     => $infoCapaian[$aP['kode']][0],
            'warna'   => $infoCapaian[$aP['kode']][1],
            'catatan' => $aP['catatan'],
            'catatanBulanan' => $catBulanP,
            'evaluasiSemester' => $aP['evaluasi_semester'] ?? '',
            'bulanan' => $bulananP,
        ];
    }

    $tglLahirP = '';
    foreach (['tanggal_lahir', 'tgl_lahir', 'lahir'] as $kl) {
        if (!empty($anak[$kl])) { $tglLahirP = $anak[$kl]; break; }
    }

    try {
        $kepsekR = q_rows($conn, "SELECT nama_guru FROM guru WHERE TRIM(status) = 'aktif' AND jabatan LIKE '%Kepala%' ORDER BY id_guru ASC LIMIT 1");
        if ($kepsekR && trim((string) $kepsekR[0]['nama_guru']) !== '') {
            $SEKOLAH['kepsek'] = trim((string) $kepsekR[0]['nama_guru']);
        }
        $waliR = q_rows($conn, "SELECT nama_guru FROM guru WHERE TRIM(status) = 'aktif' AND (jabatan LIKE '%Guru%Kelas%' OR jabatan LIKE '%Wali%Kelas%') AND jabatan NOT LIKE '%Kepala%' ORDER BY id_guru ASC LIMIT 1");
        if ($waliR && trim((string) $waliR[0]['nama_guru']) !== '') {
            $SEKOLAH['wali_kelas'] = trim((string) $waliR[0]['nama_guru']);
        }
    } catch (Throwable $e) {
    }

    $dataRapor = [
        'sekolah' => [
            'nama' => $SEKOLAH['nama'], 'izin' => $SEKOLAH['izin'], 'alamat' => $SEKOLAH['alamat'],
            'kurikulum' => $SEKOLAH['kurikulum'], 'kota' => $SEKOLAH['kota'],
            'wali' => $SEKOLAH['wali_kelas'], 'kepsek' => $SEKOLAH['kepsek'],
        ],
        'siswa' => [
            'nama'     => (string) $anak['nama_siswa'],
            'nis'      => (string) ($anak['nis'] ?? ''),
            'kelompok' => (string) ($anak['kelompok'] ?? $anak['kelas'] ?? ''),
            'usia'     => hitung_usia($tglLahirP, end($daftarBulan)),
            'ortu'     => $namaOrtu,
        ],
        'semester'            => $filterSemester,
        'jenis'               => $ganjil ? 'Ganjil' : 'Genap',
        'tahunAjaran'         => $tahunAjaran,
        'periode'             => $daftarNamaBulan[$bln1] . ' - ' . $daftarNamaBulan[$bln2] . ' ' . $filterTahun,
        'rentangTanggal'      => (int) date('j', strtotime($tglAwal)) . ' ' . $daftarNamaBulan[$bln1] . ' - '
                                 . (int) date('j', strtotime($tglAkhir)) . ' ' . $daftarNamaBulan[$bln2] . ' ' . $filterTahun,
        'bb'                  => $h['berat']  ? [reset($h['berat']),  end($h['berat'])]  : null,
        'tb'                  => $h['tinggi'] ? [reset($h['tinggi']), end($h['tinggi'])] : null,
        'bulanTerlapor'       => (int) $h['bulan_terlapor'],
        'jumlahBulanSemester' => 6,
        'aspek'               => $aspekPdf,
        'absensi'             => ['hadir' => $abHadir, 'sakit' => $abSakit, 'izin' => $abIzin, 'alpa' => $abAlpa, 'total' => $abTotal],
        'tanggalCetak'        => (int) date('j') . ' ' . $daftarNamaBulan[(int) date('n')] . ' ' . date('Y'),
        'namaFile'            => 'Rapor_' . ($ganjil ? 'Sem1' : 'Sem2') . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', trim($anak['nama_siswa'])) . '_' . $filterTahun . '.pdf',
    ];
}

$inisial = $anak ? strtoupper(mb_substr(trim($anak['nama_siswa'] ?? '?'), 0, 1)) : '?';

include '../../templates/header.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">

<style>
.content.ortu-lap{
    --bg:#f7f9fc;
    --kartu:#ffffff;
    --garis:#e8edf5;
    --teks:#1f2937;
    --teks-lembut:#6b7280;
    --biru:#2563eb;
    --biru-muda:#eef4ff;

    background:var(--bg);
    min-height:100vh;
    padding:24px 28px 40px;
    min-width:0;
    font-family:'Nunito','Segoe UI',system-ui,sans-serif;
    color:var(--teks);
}
.ortu-lap .wrap{ max-width:1120px; margin:0 auto; }

/* ===== Judul ===== */
.ol-head{
    display:flex;
    align-items:flex-end;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:12px;
    margin-bottom:20px;
}
.ol-head h2{ margin:0; font-size:26px; font-weight:800; letter-spacing:-.01em; }
.ol-head p{ margin:4px 0 0; color:var(--teks-lembut); font-size:14.5px; }

.btn-pdf{
    display:inline-flex;
    align-items:center;
    gap:8px;
    background:var(--biru);
    color:#fff;
    border:0;
    border-radius:12px;
    padding:10px 18px;
    font-size:14px;
    font-weight:700;
    text-decoration:none;
    transition:background .2s ease;
}
.btn-pdf:hover{ background:#1d4ed8; color:#fff; }
.aksi-pdf{ display:flex; gap:10px; flex-wrap:wrap; }
.btn-pratinjau{ background:#fff; color:var(--biru); border:1.5px solid var(--biru); }
.btn-pratinjau:hover{ background:var(--biru-muda); color:var(--biru); }

/* ===== Filter ===== */
.pilih{
    background:var(--kartu);
    border:1px solid var(--garis);
    border-radius:16px;
    padding:12px 14px;
    margin-bottom:18px;
    display:flex;
    flex-direction:column;
    gap:10px;
}
.pilih-baris{ display:flex; align-items:center; gap:12px; min-width:0; flex-wrap:wrap; }
.pilih-label{ flex-shrink:0; width:64px; font-size:13px; font-weight:700; color:var(--teks-lembut); }
.pilih-daftar{ display:flex; gap:8px; overflow-x:auto; padding:2px 0; scrollbar-width:thin; }

.anak-tab{
    flex-shrink:0;
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:4px 14px 4px 5px;
    border-radius:999px;
    font-size:13.5px;
    font-weight:700;
    color:#4b5563;
    background:#f3f6fb;
    text-decoration:none;
    transition:background .2s ease, color .2s ease;
}
.anak-tab:hover{ background:var(--biru-muda); color:var(--biru); }
.anak-tab.active{ background:var(--biru); color:#fff; }
.anak-tab .av{
    width:26px; height:26px; border-radius:50%;
    background:#dbe6ff; color:var(--biru);
    font-size:12px; font-weight:800;
    display:inline-flex; align-items:center; justify-content:center;
}
.anak-tab.active .av{ background:#fff; }

.filter-form{ display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0; }
.pilih-select{
    appearance:none;
    -webkit-appearance:none;
    background:#f3f6fb url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 16 16' fill='%236b7280'%3E%3Cpath d='M3.2 5.5 8 10.3l4.8-4.8-.9-.9L8 8.5 4.1 4.6z'/%3E%3C/svg%3E") no-repeat right 12px center;
    border:1px solid transparent;
    border-radius:12px;
    padding:8px 34px 8px 14px;
    font:inherit;
    font-size:14px;
    font-weight:700;
    color:var(--teks);
    cursor:pointer;
    min-width:130px;
}
.pilih-select:hover{ background-color:var(--biru-muda); }
.pilih-select:focus{ outline:2px solid var(--biru); outline-offset:1px; }

/* ===== Profil ===== */
.profil{
    background:var(--kartu);
    border:1px solid var(--garis);
    border-radius:20px;
    padding:20px 22px;
    margin-bottom:18px;
}
.profil-top{ display:flex; align-items:center; gap:14px; flex-wrap:wrap; padding-bottom:18px; border-bottom:1px solid var(--garis); }
.profil-avatar{
    width:54px; height:54px; border-radius:16px;
    background:var(--biru-muda); color:var(--biru);
    font-size:22px; font-weight:800;
    display:flex; align-items:center; justify-content:center; flex-shrink:0;
}
.profil-nama{ font-size:20px; font-weight:800; line-height:1.25; }
.profil-periode{ font-size:13.5px; color:var(--teks-lembut); margin-top:2px; }

.profil-grid{ display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; padding-top:16px; }
.stat{ display:flex; align-items:center; gap:12px; padding:4px 6px; min-width:0; }
.stat-ikon{
    width:38px; height:38px; border-radius:11px;
    background:var(--biru-muda); color:var(--biru);
    display:flex; align-items:center; justify-content:center;
    font-size:17px; flex-shrink:0;
}
.stat-nilai{ font-size:15px; font-weight:800; line-height:1.3; }
.stat-judul{ font-size:12.5px; color:var(--teks-lembut); }

/* ===== Judul bagian ===== */
.bagian{ margin:26px 0 12px; }
.bagian h5{ margin:0; font-size:18px; font-weight:800; }
.bagian p{ margin:3px 0 0; font-size:13.5px; color:var(--teks-lembut); }

/* ===== Kartu aspek ===== */
.aspek-grid{ display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
.aspek-card{
    background:var(--kartu);
    border:1px solid var(--garis);
    border-radius:18px;
    padding:18px;
    display:flex;
    flex-direction:column;
}
.aspek-top{ display:flex; align-items:center; justify-content:space-between; gap:10px; }
.aspek-judul{ display:flex; align-items:center; gap:11px; min-width:0; }
.aspek-ikon{
    width:40px; height:40px; border-radius:12px;
    display:flex; align-items:center; justify-content:center;
    font-size:19px; flex-shrink:0;
}
.aspek-judul h5{ margin:0; font-size:16px; font-weight:800; }

.level{ display:flex; gap:4px; margin:16px 0 8px; }
.level span{ flex:1; height:6px; border-radius:99px; background:#eceff4; }
.level-ket{ font-size:13.5px; font-weight:800; }
.level-pen{ font-size:13px; color:var(--teks-lembut); margin-top:2px; }

.tren{ font-size:12.5px; font-weight:700; margin-top:8px; }
.tren.naik{ color:#16a34a; }
.tren.turun{ color:#dc2626; }
.tren.tetap{ color:var(--teks-lembut); }

.catatan{ margin-top:14px; padding-top:14px; border-top:1px dashed var(--garis); flex:1; }
.catatan-label{
    font-size:12.5px; font-weight:700; color:var(--teks-lembut);
    margin-bottom:6px; display:flex; align-items:center; gap:6px;
}
.catatan-isi{ font-size:14px; line-height:1.65; color:#374151; white-space:pre-line; overflow-wrap:anywhere; }
.catatan-bulan{ font-size:12px; font-weight:800; color:var(--biru, #2563eb); margin:10px 0 2px; }
.catatan-bulan:first-of-type{ margin-top:2px; }
.catatan-isi.kosong{ color:#9ca3af; font-style:italic; }

/* ===== Badge ===== */
.cap-badge{
    display:inline-block;
    white-space:nowrap;
    text-align:center;
    padding:3px 12px;
    border-radius:999px;
    font-size:12px;
    font-weight:800;
}

/* ===== Kartu umum & grafik ===== */
.dua-kolom{ display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
.kartu{
    background:var(--kartu);
    border:1px solid var(--garis);
    border-radius:18px;
    padding:18px;
}
.kartu h5{ margin:0 0 3px; font-size:16px; font-weight:800; }
.kartu .ket{ margin:0 0 12px; color:var(--teks-lembut); font-size:13px; line-height:1.5; }
.grafik{ width:100%; height:auto; display:block; }
.selisih{ margin-top:8px; font-size:13px; font-weight:800; }
.selisih.naik{ color:#16a34a; }
.selisih.turun{ color:#dc2626; }

/* ===== Tabel ===== */
.tabel-wrap{ overflow-x:auto; }
.tabel{ width:100%; border-collapse:collapse; }
.tabel th{
    text-align:left;
    font-size:12.5px;
    color:var(--teks-lembut);
    font-weight:700;
    padding:10px 12px;
    border-bottom:1px solid var(--garis);
    white-space:nowrap;
}
.tabel td{ padding:11px 12px; border-bottom:1px solid #f1f4f9; font-size:14px; vertical-align:middle; color:#374151; }
.tabel tr:last-child td{ border-bottom:none; }
.tabel tbody tr:hover{ background:#fafcff; }
.tabel .nama{ font-weight:800; color:var(--teks); white-space:nowrap; }
.tabel .tengah{ text-align:center; }

/* ===== Cara membaca ===== */
.bantuan{
    margin-top:18px;
    background:var(--kartu);
    border:1px solid var(--garis);
    border-radius:16px;
    padding:4px 18px;
}
.bantuan summary{
    cursor:pointer;
    padding:12px 0;
    font-size:14px;
    font-weight:800;
    color:var(--teks);
    list-style:none;
    display:flex;
    align-items:center;
    gap:8px;
}
.bantuan summary::-webkit-details-marker{ display:none; }
.bantuan[open] summary{ border-bottom:1px solid var(--garis); margin-bottom:12px; }
.bantuan .isi{ padding-bottom:14px; font-size:13.5px; line-height:1.7; color:#4b5563; }
.bantuan .legend{ display:flex; flex-wrap:wrap; gap:6px 18px; margin:0 0 10px; }
.bantuan .legend span{ display:inline-flex; align-items:center; gap:7px; }
.bantuan .legend i{ width:9px; height:9px; border-radius:50%; display:inline-block; }

/* ===== Kosong ===== */
.empty-state{
    background:var(--kartu);
    border:1px dashed #cfd8e6;
    border-radius:20px;
    padding:56px 20px;
    text-align:center;
    color:var(--teks-lembut);
}
.empty-state .icon{ font-size:40px; margin-bottom:10px; }
.empty-state .judul{ font-weight:800; color:var(--teks); margin-bottom:4px; }

@media(max-width:900px){
    .dua-kolom, .aspek-grid{ grid-template-columns:1fr; }
    .profil-grid{ grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px 8px; }
}
@media(max-width:700px){
    .content.ortu-lap{ padding:16px; }
    .ol-head h2{ font-size:22px; }
    .aksi-pdf{ width:100%; }
    .btn-pdf{ flex:1; justify-content:center; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../orangtua/sidebar_orang_tua.php'; ?>

<div class="content ortu-lap flex-grow-1">
<div class="wrap">

    <!-- ==================== JUDUL ==================== -->
    <div class="ol-head">
        <div>
            <h2>Laporan Perkembangan Semester</h2>
            <p>Hasil akhir perkembangan buah hati Anda selama satu semester.</p>
        </div>

        <?php if ($anak && $h !== null): ?>
            <?php $urlPdf = 'cetak_pdf.php?anak=' . (int) $idAnak . '&semester=' . urlencode($filterSemester) . '&tahun=' . (int) $filterTahun; ?>
            <div class="aksi-pdf">
                <a href="<?= $urlPdf; ?>&preview=1" class="btn-pdf btn-pratinjau" target="_blank">
                    <i class="bi bi-eye"></i> Lihat Pratinjau
                </a>
                <a href="<?= $urlPdf; ?>" class="btn-pdf" target="_blank">
                    <i class="bi bi-file-earmark-pdf"></i> Unduh Rapor PDF
                </a>
            </div>
        <?php endif; ?>
    </div>

<?php if (!$anak): ?>

    <div class="empty-state">
        <div class="icon">👨‍👩‍👧</div>
        <div class="judul">Data anak belum terhubung dengan akun Anda</div>
        <div class="small">Silakan hubungi pihak sekolah untuk menghubungkan data anak Anda.</div>
    </div>

<?php else: ?>

    <!-- ==================== FILTER ==================== -->
    <div class="pilih">

        <?php if (count($anakList) > 1): ?>
            <div class="pilih-baris">
                <span class="pilih-label">Anak</span>
                <div class="pilih-daftar">
                    <?php foreach ($anakList as $idA => $a): ?>
                        <a href="<?= htmlspecialchars(url_sem(['anak' => $idA])); ?>"
                           class="anak-tab <?= ($idA === $idAnak) ? 'active' : ''; ?>">
                            <span class="av"><?= htmlspecialchars(strtoupper(mb_substr(trim($a['nama_siswa']), 0, 1))); ?></span>
                            <?= htmlspecialchars($a['nama_siswa']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="pilih-baris">
            <span class="pilih-label">Periode</span>
            <form method="GET" class="filter-form">
                <input type="hidden" name="anak" value="<?= (int) $idAnak; ?>">

                <select name="semester" class="pilih-select" aria-label="Pilih semester" onchange="this.form.submit()">
                    <?php foreach ($daftarSemester as $sem): ?>
                        <option value="<?= htmlspecialchars($sem); ?>" <?= $sem === $filterSemester ? 'selected' : ''; ?>><?= htmlspecialchars($sem); ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="tahun" class="pilih-select" aria-label="Pilih tahun" onchange="this.form.submit()">
                    <?php foreach ($daftarTahun as $th): ?>
                        <option value="<?= (int) $th; ?>" <?= $th === $filterTahun ? 'selected' : ''; ?>><?= (int) $th; ?></option>
                    <?php endforeach; ?>
                </select>

                <noscript><button type="submit" class="btn-pdf">Tampilkan</button></noscript>
            </form>
        </div>

    </div>

<?php if ($h === null): ?>

    <div class="empty-state">
        <div class="icon">📊</div>
        <div class="judul">
            Belum ada laporan <?= htmlspecialchars($anak['nama_siswa']); ?> pada <?= htmlspecialchars($tahunAjaranLabel); ?>
        </div>
        <div class="small">Coba ganti semester atau tahun di atas.</div>
    </div>

<?php else: ?>

    <?php
    $tglLahir = '';
    foreach (['tanggal_lahir', 'tgl_lahir', 'lahir'] as $kolomLahir) {
        if (!empty($anak[$kolomLahir])) { $tglLahir = $anak[$kolomLahir]; break; }
    }
    $usia = hitung_usia($tglLahir, end($daftarBulan));

    $beratAwal   = $h['berat']  ? reset($h['berat'])  : null;
    $beratAkhir  = $h['berat']  ? end($h['berat'])    : null;
    $tinggiAwal  = $h['tinggi'] ? reset($h['tinggi']) : null;
    $tinggiAkhir = $h['tinggi'] ? end($h['tinggi'])   : null;
    ?>

    <!-- ==================== PROFIL ==================== -->
    <div class="profil">

        <div class="profil-top">
            <div class="profil-avatar"><?= htmlspecialchars($inisial); ?></div>
            <div>
                <div class="profil-nama"><?= htmlspecialchars($anak['nama_siswa']); ?></div>
                <div class="profil-periode">
                    <?= htmlspecialchars($tahunAjaranLabel); ?> &middot; <?= (int) $h['bulan_terlapor']; ?> bulan terlapor
                </div>
            </div>
        </div>

        <div class="profil-grid">
            <div class="stat">
                <span class="stat-ikon"><i class="bi bi-person-vcard"></i></span>
                <div>
                    <div class="stat-nilai"><?= htmlspecialchars(($anak['nis'] ?? '') !== '' ? $anak['nis'] : '-'); ?></div>
                    <div class="stat-judul">NIS</div>
                </div>
            </div>
            <div class="stat">
                <span class="stat-ikon"><i class="bi bi-cake2"></i></span>
                <div>
                    <div class="stat-nilai"><?= $usia !== '' ? htmlspecialchars($usia) : '-'; ?></div>
                    <div class="stat-judul">Usia</div>
                </div>
            </div>
            <div class="stat">
                <span class="stat-ikon"><i class="bi bi-speedometer2"></i></span>
                <div>
                    <div class="stat-nilai">
                        <?= $beratAwal !== null ? htmlspecialchars(angka_rapi($beratAwal)) . ' → ' . htmlspecialchars(angka_rapi($beratAkhir)) . ' kg' : '-'; ?>
                    </div>
                    <div class="stat-judul">Berat badan</div>
                </div>
            </div>
            <div class="stat">
                <span class="stat-ikon"><i class="bi bi-rulers"></i></span>
                <div>
                    <div class="stat-nilai">
                        <?= $tinggiAwal !== null ? htmlspecialchars(angka_rapi($tinggiAwal)) . ' → ' . htmlspecialchars(angka_rapi($tinggiAkhir)) . ' cm' : '-'; ?>
                    </div>
                    <div class="stat-judul">Tinggi badan</div>
                </div>
            </div>
        </div>

    </div>

    <!-- ==================== HASIL PER ASPEK ==================== -->
    <div class="bagian" style="margin-top:6px;">
        <h5>Hasil akhir per aspek</h5>
        <p>Dihitung dari rata-rata capaian bulanan selama semester.</p>
    </div>

    <div class="aspek-grid">
        <?php
        $teksTren = ['naik' => '▲ Meningkat dibanding awal semester', 'turun' => '▼ Menurun dibanding awal semester', 'tetap' => '● Stabil selama semester', '-' => ''];
        foreach ($h['aspek'] as $kunci => $a):
            $g   = info_aspek($kunci);
            $inf = $infoCapaian[$a['kode']];
        ?>
            <div class="aspek-card">

                <div class="aspek-top">
                    <div class="aspek-judul">
                        <span class="aspek-ikon" style="background:<?= $g[3]; ?>;color:<?= $g[2]; ?>;"><i class="bi <?= $g[1]; ?>"></i></span>
                        <h5><?= htmlspecialchars($g[0]); ?></h5>
                    </div>
                    <?= badge_kode($a['kode']); ?>
                </div>

                <div class="level" aria-hidden="true">
                    <?php for ($n = 1; $n <= 4; $n++): ?>
                        <span style="<?= $n <= $inf[3] ? 'background:' . $inf[1] . ';' : ''; ?>"></span>
                    <?php endfor; ?>
                </div>
                <div class="level-ket" style="color:<?= $inf[1]; ?>;"><?= htmlspecialchars($inf[0]); ?></div>
                <div class="level-pen">Rata-rata nilai <?= number_format($a['rata'], 2, ',', ''); ?> dari 4</div>

                <?php if ($teksTren[$a['tren']] !== ''): ?>
                    <div class="tren <?= $a['tren']; ?>"><?= $teksTren[$a['tren']]; ?></div>
                <?php endif; ?>

                <div class="catatan">
                    <div class="catatan-label"><i class="bi bi-chat-left-text"></i> Catatan guru per bulan</div>
                    <?php if (!empty($a['catatan_bulan'])): ?>
                        <?php foreach ($a['catatan_bulan'] as $ymC => $tC): ?>
                            <div class="catatan-bulan"><?= htmlspecialchars($daftarNamaBulan[(int) substr($ymC, 5, 2)]); ?></div>
                            <div class="catatan-isi"><?= htmlspecialchars($tC); ?></div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="catatan-isi kosong">Belum ada catatan dari guru.</div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($a['evaluasi_semester'])): ?>
                    <div class="catatan" style="margin-top:8px;background:#eef4ff;border:1px solid #dbeafe;">
                        <div class="catatan-label" style="color:#1d4ed8;"><i class="bi bi-clipboard-check"></i> Evaluasi semester</div>
                        <div class="catatan-isi"><?= nl2br(htmlspecialchars($a['evaluasi_semester'])); ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($fotoAspek[$kunci])): ?>
                    <div class="catatan" style="margin-top:8px;">
                        <div class="catatan-label"><i class="bi bi-images"></i> Foto dokumentasi</div>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;">
                            <?php foreach ($fotoAspek[$kunci] as $namaFile): ?>
                                <?php $srcFoto = '../../uploads/laporan_semester/' . rawurlencode($namaFile); ?>
                                <a href="<?= htmlspecialchars($srcFoto); ?>" target="_blank" title="Lihat ukuran penuh"
                                   style="display:block;width:88px;height:66px;border-radius:10px;overflow:hidden;border:1px solid #dbe2f0;">
                                    <img src="<?= htmlspecialchars($srcFoto); ?>" alt="Foto <?= htmlspecialchars($g[0]); ?>"
                                         style="width:100%;height:100%;object-fit:cover;display:block;">
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

            </div>
        <?php endforeach; ?>
    </div>

    <!-- ==================== GRAFIK BB & TB ==================== -->
    <?php if (count($riwayatBB) > 0 || count($riwayatTB) > 0): ?>
    <div class="bagian">
        <h5>Pertumbuhan fisik</h5>
        <p>Area biru menandai bulan pada <?= htmlspecialchars($tahunAjaranLabel); ?>. Titik di luar area biru adalah bulan sebelum atau sesudahnya.</p>
    </div>

    <div class="dua-kolom">
        <?php if (count($riwayatBB) > 0): ?>
            <?php
            list($labBB, $nilBB, $sorotBB) = siapkan_riwayat($riwayatBB, $daftarBulan);
            list($bMin, $bMax, $bTicks)    = ticks_angka(array_values($riwayatBB), ' kg');
            $selBB = selisih_terakhir($riwayatBB);
            ?>
            <div class="kartu">
                <h5>Berat badan</h5>
                <p class="ket">Dalam kilogram</p>

                <?= svg_grafik($labBB, [['nama' => 'Berat badan', 'warna' => '#ea580c', 'nilai' => $nilBB]], $bMin, $bMax, $bTicks, 240, 0, ' kg', $sorotBB); ?>

                <?php if ($selBB !== null): ?>
                    <div class="selisih <?= $selBB >= 0 ? 'naik' : 'turun'; ?>">
                        <?= $selBB >= 0 ? '▲ +' : '▼ '; ?><?= htmlspecialchars(angka_rapi(round($selBB, 2))); ?> kg dibanding bulan sebelumnya
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (count($riwayatTB) > 0): ?>
            <?php
            list($labTB, $nilTB, $sorotTB) = siapkan_riwayat($riwayatTB, $daftarBulan);
            list($tMin, $tMax, $tTicks)    = ticks_angka(array_values($riwayatTB), ' cm');
            $selTB = selisih_terakhir($riwayatTB);
            ?>
            <div class="kartu">
                <h5>Tinggi badan</h5>
                <p class="ket">Dalam sentimeter</p>

                <?= svg_grafik($labTB, [['nama' => 'Tinggi badan', 'warna' => '#0d9488', 'nilai' => $nilTB]], $tMin, $tMax, $tTicks, 240, 0, ' cm', $sorotTB); ?>

                <?php if ($selTB !== null): ?>
                    <div class="selisih <?= $selTB >= 0 ? 'naik' : 'turun'; ?>">
                        <?= $selTB >= 0 ? '▲ +' : '▼ '; ?><?= htmlspecialchars(angka_rapi(round($selTB, 2))); ?> cm dibanding bulan sebelumnya
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- ==================== REKAP BULANAN ==================== -->
    <div class="bagian">
        <h5>Rekap capaian bulanan</h5>
        <p>Capaian setiap aspek pada tiap bulan dalam semester.</p>
    </div>

    <div class="kartu" style="padding:8px 10px;">
        <div class="tabel-wrap">
            <table class="tabel">
                <thead>
                    <tr>
                        <th>Bulan</th>
                        <?php foreach ($h['aspek'] as $kunci => $a): ?>
                            <th class="tengah"><?= htmlspecialchars(info_aspek($kunci)[0]); ?></th>
                        <?php endforeach; ?>
                        <th class="tengah">BB / TB</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($daftarBulan as $ym): $b = $perBulan[$ym]; ?>
                    <tr>
                        <td class="nama"><?= htmlspecialchars($daftarNamaBulan[(int) substr($ym, 5, 2)]); ?></td>
                        <?php foreach ($h['aspek'] as $kunci => $a): ?>
                            <td class="tengah"><?= isset($b['aspek'][$kunci]) ? badge_kode($b['aspek'][$kunci]['capaian']) : '-'; ?></td>
                        <?php endforeach; ?>
                        <td class="tengah">
                            <?= angka_rapi($b['berat']) !== '' ? htmlspecialchars(angka_rapi($b['berat'])) . ' kg' : '-'; ?>
                            /
                            <?= angka_rapi($b['tinggi']) !== '' ? htmlspecialchars(angka_rapi($b['tinggi'])) . ' cm' : '-'; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ==================== CARA MEMBACA ==================== -->
    <details class="bantuan">
        <summary><i class="bi bi-info-circle"></i> Cara membaca laporan ini</summary>
        <div class="isi">
            <div class="legend">
                <?php foreach ($infoCapaian as $kode => $c): ?>
                    <span><i style="background:<?= $c[1]; ?>;"></i><strong><?= htmlspecialchars($labelCapaian[$kode]); ?></strong> = <?= htmlspecialchars($c[0]); ?></span>
                <?php endforeach; ?>
            </div>
            Capaian tiap bulan diberi nilai Sangat Baik = 4, Sesuai Harapan = 3, Mulai Berkembang = 2, Perlu Didampingi = 1.
            Hasil akhir tiap aspek adalah rata-rata nilai selama semester, dibulatkan ke capaian terdekat.
            Setiap aspek dinilai sendiri-sendiri, tidak digabung menjadi satu nilai.
        </div>
    </details>

<?php endif; ?>
<?php endif; ?>

</div>
</div>

</div>

<?php if ($dataRapor !== null): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.2/jspdf.umd.min.js"></script>
<script>
/* ===== Pembuat PDF Rapor (jsPDF) ===== */
function buatRaporPdf(JsPDF, d) {

    var doc = new JsPDF({ unit: 'mm', format: 'a4' });
    var W = 210, M = 14, CW = W - 2 * M, y = 14;

    function rgb(hex) {
        return [parseInt(hex.slice(1, 3), 16), parseInt(hex.slice(3, 5), 16), parseInt(hex.slice(5, 7), 16)];
    }
    function teks(hex)  { var c = rgb(hex); doc.setTextColor(c[0], c[1], c[2]); }
    function isi(hex)   { var c = rgb(hex); doc.setFillColor(c[0], c[1], c[2]); }
    function garis(hex) { var c = rgb(hex); doc.setDrawColor(c[0], c[1], c[2]); }
    function font(gaya, ukuran) { doc.setFont('helvetica', gaya); doc.setFontSize(ukuran); }
    function ruang(h) { if (y + h > 280) { doc.addPage(); y = 14; } }
    function judulBagian(t) {
        ruang(14);
        font('bold', 9); teks('#3730a3');
        doc.text(t, M, y + 3);
        y += 6;
    }
    function angka(n) {
        return (Math.round(n * 100) / 100).toString();
    }

    var sk = d.sekolah, sw = d.siswa;

    /* ---------- Kop ---------- */
    var inisial = (sk.nama.match(/[A-Za-z]/g) || ['P']).slice(0, 2).join('').toUpperCase();
    var kata = sk.nama.split(/\s+/).filter(function (k) { return /^[A-Za-z]/.test(k); });
    if (kata.length >= 2) { inisial = (kata[0][0] + kata[1][0]).toUpperCase(); }

    isi('#4338ca'); doc.roundedRect(M, y, 13, 13, 2.5, 2.5, 'F');
    font('bold', 10); teks('#ffffff'); doc.text(inisial, M + 6.5, y + 8, { align: 'center' });

    font('bold', 14); teks('#1f2a44'); doc.text(sk.nama.toUpperCase(), M + 17, y + 5);
    font('normal', 7.5); teks('#6b7280');
    var by = y + 9.5;
    if (sk.izin)   { doc.text(sk.izin, M + 17, by); by += 3.6; }
    if (sk.alamat) { doc.text(sk.alamat, M + 17, by); }

    if (sk.kurikulum) {
        isi('#eef0ff'); doc.roundedRect(W - M - 38, y, 38, 6, 1.5, 1.5, 'F');
        font('bold', 6.5); teks('#4338ca'); doc.text(sk.kurikulum.toUpperCase(), W - M - 19, y + 4, { align: 'center' });
    }

    y += 18;
    garis('#e5e7eb'); doc.setLineWidth(0.3); doc.line(M, y, W - M, y);
    y += 8;

    /* ---------- Judul ---------- */
    font('bold', 12.5); teks('#111827');
    doc.text('LAPORAN CAPAIAN PERKEMBANGAN PESERTA DIDIK', W / 2, y, { align: 'center' });
    y += 5.5;
    font('bold', 9); teks('#4b5563');
    doc.text(d.semester + ' (' + d.jenis + ') - Tahun Ajaran ' + d.tahunAjaran, W / 2, y, { align: 'center' });
    y += 3.5;
    font('normal', 8); teks('#6b7280');
    doc.text('Periode: ' + d.periode, W / 2, y + 3, { align: 'center' });
    y += 9;

    /* ---------- Identitas ---------- */
    isi('#f8f9fc'); garis('#e5e7eb'); doc.setLineWidth(0.25);
    doc.roundedRect(M, y, CW, 24, 2, 2, 'FD');

    function baris(x, yy, label, nilai, lebar) {
        font('normal', 8.5); teks('#6b7280'); doc.text(label, x, yy);
        font('normal', 8.5); teks('#6b7280'); doc.text(':', x + 27, yy);
        font('bold', 8.5);   teks('#111827');
        var t = doc.splitTextToSize(nilai || '-', lebar);
        doc.text(t[0], x + 30, yy);
    }
    baris(M + 4,  y + 7,  'Nama Siswa',     sw.nama,    62);
    baris(M + 4,  y + 14, 'NIS',             sw.nis,     62);
    baris(M + 4,  y + 21, 'Orang Tua/Wali',  sw.ortu,    62);
    baris(M + 98, y + 7,  'Kelas / Kelompok', sw.kelompok, 52);
    baris(M + 98, y + 14, 'Usia Siswa',      sw.usia,    52);
    baris(M + 98, y + 21, 'Wali Kelas',      sk.wali,    52);
    y += 31;

    /* ---------- I. Pertumbuhan ---------- */
    judulBagian('I. PERTUMBUHAN FISIK');

    function kotak(x, lebar, label, nilai, sub, warnaSub) {
        isi('#ffffff'); garis('#e5e7eb'); doc.setLineWidth(0.25);
        doc.roundedRect(x, y, lebar, 17, 2, 2, 'FD');
        font('normal', 7.5); teks('#6b7280'); doc.text(label, x + lebar / 2, y + 5, { align: 'center' });
        font('bold', 11);    teks('#111827'); doc.text(nilai, x + lebar / 2, y + 10.5, { align: 'center' });
        if (sub) { font('normal', 7.5); teks(warnaSub || '#16a34a'); doc.text(sub, x + lebar / 2, y + 14.5, { align: 'center' }); }
    }
    var lb = (CW - 8) / 3;
    var bbT = '-', bbS = '', tbT = '-', tbS = '';
    if (d.bb) { bbT = angka(d.bb[0]) + ' -> ' + angka(d.bb[1]) + ' kg'; var sb = d.bb[1] - d.bb[0]; bbS = (sb >= 0 ? '+' : '') + angka(sb) + ' kg'; }
    if (d.tb) { tbT = angka(d.tb[0]) + ' -> ' + angka(d.tb[1]) + ' cm'; var st = d.tb[1] - d.tb[0]; tbS = (st >= 0 ? '+' : '') + angka(st) + ' cm'; }
    kotak(M,                 lb, 'Berat Badan (BB)',  bbT, bbS);
    kotak(M + lb + 4,        lb, 'Tinggi Badan (TB)', tbT, tbS);
    kotak(M + 2 * (lb + 4),  lb, 'Bulan Terlapor',    d.bulanTerlapor + ' bulan', 'dari ' + d.jumlahBulanSemester + ' bulan semester', '#6b7280');
    y += 23;

    /* ---------- II. Capaian ---------- */
    judulBagian('II. CAPAIAN PERKEMBANGAN PER ASPEK');

    d.aspek.forEach(function (a, i) {
        var huruf = String.fromCharCode(65 + i);
        font('normal', 8.5);
        var baris = [];
        if (a.catatanBulanan && a.catatanBulanan.length) {
            a.catatanBulanan.forEach(function (c) {
                baris.push('[' + c.b + ']');
                doc.splitTextToSize(c.t, CW - 12).forEach(function (l) { baris.push('   ' + l); });
            });
        } else {
            baris = doc.splitTextToSize('Belum ada catatan dari guru.', CW - 8);
        }
        if (a.evaluasiSemester) {
            baris.push('[Evaluasi Semester]');
            doc.splitTextToSize(a.evaluasiSemester, CW - 12).forEach(function (l) { baris.push('   ' + l); });
        }
        var tren = a.bulanan.map(function (b) { return b.b + ' ' + b.k; }).join('   |   ');
        var tinggi = 6.5 + baris.length * 3.8 + 4.5 + 2.5;

        ruang(tinggi + 3);

        isi('#ffffff'); garis('#e5e7eb'); doc.setLineWidth(0.25);
        doc.roundedRect(M, y, CW, tinggi, 2, 2, 'FD');

        font('bold', 9.5); teks('#111827');
        doc.text(huruf + '. ' + a.nama, M + 4, y + 5.5);

        font('bold', 8); teks(a.warna);
        doc.text('Predikat: ' + a.kode, M + CW - 4, y + 5.5, { align: 'right' });

        font('normal', 8.5); teks('#4b5563');
        doc.text(baris, M + 4, y + 10.5, { lineHeightFactor: 1.3 });

        font('normal', 7.5); teks('#6b7280');
        doc.text('Perkembangan bulanan:  ' + tren, M + 4, y + tinggi - 2.2);

        y += tinggi + 2;
    });

    y += 2;

    /* ---------- III. Presensi ---------- */
    ruang(40);
    judulBagian('III. REKAPITULASI KEHADIRAN');

    var ab = d.absensi;
    isi('#ffffff'); garis('#e5e7eb'); doc.setLineWidth(0.25);
    doc.roundedRect(M, y, CW, 25, 2, 2, 'FD');

    font('bold', 8.5); teks('#111827');
    doc.text('Rekapitulasi Kehadiran Semester (' + d.rentangTanggal + ')', M + 4, y + 5.5);

    var kol = [
        ['Hadir', ab.hadir, '#16a34a'],
        ['Sakit', ab.sakit, '#2563eb'],
        ['Izin',  ab.izin,  '#d97706'],
        ['Alpa',  ab.alpa,  '#dc2626']
    ];
    var lk = (CW - 8) / 4;
    kol.forEach(function (k, i) {
        var cx = M + 4 + lk * i + lk / 2;
        font('bold', 15); teks(k[2]); doc.text(String(k[1]), cx, y + 14, { align: 'center' });
        font('normal', 8); teks('#6b7280'); doc.text(k[0], cx, y + 18.3, { align: 'center' });
    });

    font('normal', 7.5); teks('#6b7280');
    var ket = ab.total > 0
        ? 'Total hari tercatat: ' + ab.total + '   |   Persentase hadir: ' + Math.round(ab.hadir / ab.total * 100) + '%'
        : 'Belum ada data absensi pada semester ini.';
    doc.text(ket, M + 4, y + 23);
    y += 29;

    /* ---------- Tanda tangan ---------- */
    ruang(32);
    var x1 = M + CW / 6, x2 = M + CW / 2, x3 = M + 5 * CW / 6;

    font('normal', 8.5); teks('#374151');
    doc.text('Mengetahui,', x1, y, { align: 'center' });
    doc.text((sk.kota ? sk.kota + ', ' : '') + d.tanggalCetak, x2, y, { align: 'center' });
    doc.text('Mengesahkan,', x3, y, { align: 'center' });
    y += 4;
    doc.text('Orang Tua / Wali Murid', x1, y, { align: 'center' });
    doc.text('Guru Wali Kelas', x2, y, { align: 'center' });
    doc.text('Kepala Sekolah', x3, y, { align: 'center' });

    y += 19;
    garis('#6b7280'); doc.setLineWidth(0.3);
    [x1, x2, x3].forEach(function (x) { doc.line(x - 26, y, x + 26, y); });
    y += 4.5;

    font('bold', 8.5); teks('#111827');
    doc.text('( ' + (sw.ortu || '..................') + ' )', x1, y, { align: 'center' });
    doc.text('( ' + (sk.wali || '..................') + ' )', x2, y, { align: 'center' });
    doc.text('( ' + (sk.kepsek || '..................') + ' )', x3, y, { align: 'center' });

    /* ---------- Footer tiap halaman ---------- */
    var n = doc.getNumberOfPages();
    for (var p = 1; p <= n; p++) {
        doc.setPage(p);
        font('normal', 7); teks('#9ca3af');
        doc.text(sk.nama + ' - Laporan Perkembangan Peserta Didik - Hal ' + p + ' dari ' + n, W / 2, 290, { align: 'center' });
    }

    return doc;
}


document.addEventListener('DOMContentLoaded', function () {
    var tombol = document.getElementById('btnPdf');
    if (!tombol) { return; }

    var DATA = <?= json_encode($dataRapor, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR); ?>;

    tombol.addEventListener('click', function () {
        if (!window.jspdf) {
            alert('Pustaka PDF belum termuat. Periksa koneksi internet lalu muat ulang halaman.');
            return;
        }
        tombol.disabled = true;
        try {
            var doc = buatRaporPdf(window.jspdf.jsPDF, DATA);
            doc.save(DATA.namaFile);
        } catch (e) {
            alert('Gagal membuat PDF: ' + e.message);
        }
        tombol.disabled = false;
    });
});
</script>
<?php endif; ?>

<?php include '../../templates/footer.php'; ?>