<?php

include '../../config/auth.php';
include '../../config/database.php';
include 'upload_foto.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (empty($_SESSION['csrf_evaluasi_semester'])) {
    $_SESSION['csrf_evaluasi_semester'] = bin2hex(random_bytes(32));
}

/* ==========================================================
   LAPORAN PERKEMBANGAN SEMESTER (GURU)

   Menyatukan laporan perkembangan bulanan (tabel laporan_perkembangan)
   menjadi HASIL AKHIR 1 semester untuk setiap anak:
   - Capaian akhir tiap aspek = rata-rata capaian bulanan
     (BB=1, MB=2, BSH=3, BSB=4) dibulatkan ke kode terdekat.
   - Grafik perkembangan capaian per bulan, berat dan tinggi badan.
     Grafik dibuat dengan SVG langsung dari PHP (tanpa library).
========================================================== */

/* ---------- Konfigurasi ---------- */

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

/* nilai di database => [label, ikon, warna, warna latar] (urutan = urutan tampil) */
$infoAspek = [
    'kognitif'         => ['Kognitif',         'bi-lightbulb',      '#1e3a5f', '#f3f4f6'],
    'motorik'          => ['Motorik',          'bi-person-walking', '#b7791f', '#f3f4f6'],
    'sosial emosional' => ['Sosial Emosional', 'bi-emoji-smile',    '#8b5a83', '#f3f4f6'],
    'agama'            => ['Agama',            'bi-stars',          '#4d7c6f', '#f3f4f6'],
];

/* kode => [keterangan, warna, warna latar, skor] */
$infoCapaian = [
    'BSB' => ['Berkembang Sangat Baik',    '#16a34a', '#dcfce7', 4],
    'BSH' => ['Berkembang Sesuai Harapan', '#2563eb', '#dbeafe', 3],
    'MB'  => ['Mulai Berkembang',          '#d97706', '#fef3c7', 2],
    'BB'  => ['Belum Berkembang',          '#dc2626', '#fee2e2', 1],
];

$kodePerSkor = [4 => 'BSB', 3 => 'BSH', 2 => 'MB', 1 => 'BB'];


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
    global $infoCapaian;

    if (!isset($infoCapaian[$kode])) {
        return '<span class="cap-badge" style="background:#f1f3f6;color:#6b7280;">-</span>';
    }

    $c = $infoCapaian[$kode];

    return '<span class="cap-badge" title="' . htmlspecialchars($c[0]) . '" style="background:' . $c[2] . ';color:' . $c[1] . ';">'
         . htmlspecialchars($kode) . '</span>';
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

function svg_grafik($labels, $series, $yMin, $yMax, $ticks, $h = 270, $jitter = 0.0, $satuan = '')
{
    $w  = 640; $ml = 54; $mr = 18; $mt = 16; $mb = 34;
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

    foreach ($ticks as $t) {
        $yy = round($py($t[0]), 1);
        $o .= '<line x1="' . $ml . '" y1="' . $yy . '" x2="' . ($w - $mr) . '" y2="' . $yy . '" stroke="#e5eaf5" stroke-width="1" stroke-dasharray="3 3"/>';
        $o .= '<text x="' . ($ml - 8) . '" y="' . ($yy + 4) . '" text-anchor="end" font-size="11" font-weight="600" fill="#6b7280">' . htmlspecialchars($t[1]) . '</text>';
    }

    foreach ($labels as $i => $lab) {
        $o .= '<text x="' . round($px($i), 1) . '" y="' . ($h - 10) . '" text-anchor="middle" font-size="11" font-weight="700" fill="#4b5563">' . htmlspecialchars($lab) . '</text>';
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
            $teks = $s['nama'] . ' - ' . $labels[$i] . ': ' . (isset($s['teks'][$i]) ? $s['teks'][$i] : $v . $satuan);

            $o .= '<circle cx="' . round($px($i), 1) . '" cy="' . round($py($v + $geser), 1) . '" r="4.5" fill="#fff" stroke="' . $s['warna'] . '" stroke-width="2.5">'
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


/* ==========================================================
   FILTER: semester, tahun, siswa
========================================================== */

/* Default: semester & tahun dari laporan terbaru */
$terbaru = q_rows($conn, "
    SELECT semester, YEAR(bulan) AS tahun
    FROM laporan_perkembangan
    WHERE bulan IS NOT NULL AND bulan <> '0000-00-00'
    ORDER BY bulan DESC, id_laporan DESC
    LIMIT 1
");

$semesterDefault = $terbaru[0]['semester'] ?? 'Semester 1';
$tahunDefault    = (int) ($terbaru[0]['tahun'] ?? date('Y'));

$filterSemester = is_string($_GET['semester'] ?? null) ? trim($_GET['semester']) : $semesterDefault;
if (!in_array($filterSemester, $daftarSemester, true)) {
    $filterSemester = in_array($semesterDefault, $daftarSemester, true) ? $semesterDefault : 'Semester 1';
}

$tahunGet    = is_string($_GET['tahun'] ?? null) ? $_GET['tahun'] : '';
$filterTahun = (ctype_digit($tahunGet) && (int) $tahunGet >= 2000 && (int) $tahunGet <= 2100) ? (int) $tahunGet : $tahunDefault;

$daftarTahun = [];
foreach (q_rows($conn, "
    SELECT DISTINCT YEAR(bulan) AS tahun
    FROM laporan_perkembangan
    WHERE bulan IS NOT NULL AND bulan <> '0000-00-00'
    ORDER BY tahun DESC
") as $t) {
    $daftarTahun[] = (int) $t['tahun'];
}
if (!in_array($filterTahun, $daftarTahun, true)) {
    $daftarTahun[] = $filterTahun;
    rsort($daftarTahun);
}

/* ==========================================================
   DATA SISWA & LAPORAN
========================================================== */

$semuaSiswa = [];
foreach (q_rows($conn, "SELECT * FROM siswa ORDER BY nama_siswa ASC") as $s) {
    $semuaSiswa[(int) $s['id_siswa']] = $s;
}

$idDipilih = 0;
if (isset($_GET['id_siswa']) && is_string($_GET['id_siswa']) && isset($semuaSiswa[(int) $_GET['id_siswa']])) {
    $idDipilih = (int) $_GET['id_siswa'];
}

$rows = q_rows($conn, "
    SELECT l.*, DATE_FORMAT(l.bulan, '%Y-%m') AS ym
    FROM laporan_perkembangan l
    WHERE l.semester = ? AND YEAR(l.bulan) = ?
    ORDER BY l.bulan ASC, l.id_laporan DESC
", "si", [$filterSemester, $filterTahun]);

$perSiswa = [];   // id_siswa => ym => [berat, tinggi, aspek]
$bulanAda = [];

foreach ($rows as $r) {

    $id = (int) $r['id_siswa'];
    $ym = $r['ym'];

    if (empty($ym)) {
        continue;
    }

    $bulanAda[$ym] = true;
    $kunci = strtolower(trim((string) $r['aspek_perkembangan']));

    if (!isset($perSiswa[$id][$ym])) {
        $perSiswa[$id][$ym] = [
            'berat'  => $r['berat_badan'],
            'tinggi' => $r['tinggi_badan'],
            'aspek'  => [],
        ];
    }

    /* baris terbaru (id terbesar) yang dipakai jika ada data ganda */
    if (!isset($perSiswa[$id][$ym]['aspek'][$kunci])) {
        $perSiswa[$id][$ym]['aspek'][$kunci] = [
            'capaian'  => $r['capaian'],
            'catatan'  => trim((string) $r['catatan_guru']),
            'evaluasi' => trim((string) ($r['evaluasi_semester'] ?? '')),
        ];
    }
}

ksort($bulanAda);
$daftarBulan = array_keys($bulanAda);

/* Label sumbu X: "Okt", "Nov", ... */
$labelBulan = [];
foreach ($daftarBulan as $ym) {
    $labelBulan[] = $bulanPendek[(int) substr($ym, 5, 2)];
}

/* Hasil akhir tiap anak */
$hasilSiswa = [];
foreach ($perSiswa as $id => $bulanData) {
    if (isset($semuaSiswa[$id])) {
        $hasilSiswa[$id] = hitung_hasil($bulanData);
    }
}

/* Statistik kelas */
$totalSiswa = count($semuaSiswa);
$sudahAda   = count($hasilSiswa);
$belumAda   = max(0, $totalSiswa - $sudahAda);

$rataKelas = null;
if ($sudahAda > 0) {
    $jumlah = 0;
    foreach ($hasilSiswa as $h) {
        $jumlah += (float) $h['overall_rata'];
    }
    $rataKelas = $jumlah / $sudahAda;
}

/* Sebaran capaian akhir tiap aspek (untuk ringkasan kelas) */
$sebaran = [];   // kunci => [kode => jumlah]
foreach ($hasilSiswa as $h) {
    foreach ($h['aspek'] as $kunci => $a) {
        if (!isset($sebaran[$kunci])) {
            $sebaran[$kunci] = ['BSB' => 0, 'BSH' => 0, 'MB' => 0, 'BB' => 0];
        }
        $sebaran[$kunci][$a['kode']]++;
    }
}
uksort($sebaran, function ($a, $b) { return urutan_aspek($a) <=> urutan_aspek($b); });

/* Aspek yang ada di data semester ini (untuk kolom tabel) */
$kolomAspek = array_keys($sebaran);

/* Foto dokumentasi per aspek semester */
$jumlahFotoSemua = ($idDipilih === 0)
    ? ambil_jumlah_foto_semester_semua($conn, $filterSemester, $filterTahun)
    : [];
$fotoAspekSiswa = ($idDipilih > 0)
    ? ambil_foto_semester($conn, $idDipilih, $filterSemester, $filterTahun)
    : [];

function url_semester($ubah = [])
{
    global $filterSemester, $filterTahun, $idDipilih;

    $p = array_merge([
        'semester' => $filterSemester,
        'tahun'    => $filterTahun,
        'id_siswa' => $idDipilih > 0 ? $idDipilih : '',
    ], $ubah);

    if ($p['id_siswa'] === '' || $p['id_siswa'] === 0) {
        unset($p['id_siswa']);
    }

    return 'index.php?' . http_build_query($p);
}

$tahunAjaranLabel = $filterSemester . ' ' . $filterTahun;

include '../../templates/header.php';

$daftarKode = ['BSB', 'BSH', 'MB', 'BB'];
?>

<style>

.content{ background:#f6f7f9; min-height:100vh; padding:24px 28px 40px; min-width:0; }

.sm-wrap{ --garis:#e3e6eb; --teks:#1f2937; --redup:#6b7280; --utama:#1e3a5f; color:var(--teks); max-width:1180px; margin:0 auto; font-size:14px; }

.sm-judul{ margin-bottom:18px; }
.sm-judul h2{ margin:0 0 4px; font-size:21px; font-weight:600; color:var(--teks); }
.sm-judul p{ margin:0; color:var(--redup); }

.sm-panel{ background:#fff; border:1px solid var(--garis); border-radius:8px; margin-bottom:16px; }
.sm-panel-kepala{ padding:14px 18px; border-bottom:1px solid var(--garis); }
.sm-panel-kepala h5{ margin:0; font-size:15px; font-weight:600; }
.sm-panel-kepala p{ margin:3px 0 0; font-size:12.5px; color:var(--redup); }
.sm-panel-isi{ padding:16px 18px; }

/* Filter */
.sm-filter{ display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; padding:14px 18px; }
.sm-filter label{ display:block; margin-bottom:4px; font-size:12px; color:var(--redup); }
.sm-filter select{ height:36px; min-width:160px; padding:0 10px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); }

/* Tombol */
.sm-btn{ display:inline-block; padding:7px 14px; border:1px solid #cfd4dc; border-radius:6px; background:#fff; color:var(--teks); font-size:13px; font-weight:500; line-height:1.4; text-decoration:none; white-space:nowrap; cursor:pointer; }
.sm-btn:hover{ background:#f3f4f6; color:var(--teks); }
.sm-btn.utama{ background:var(--utama); border-color:var(--utama); color:#fff; }
.sm-btn.utama:hover{ background:#162c48; color:#fff; }
.sm-btn.kecil{ padding:4px 10px; font-size:12.5px; }

/* Ringkasan angka */
.sm-ringkas{ display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); }
.sm-ringkas > div{ padding:14px 18px; border-left:1px solid var(--garis); }
.sm-ringkas > div:first-child{ border-left:none; }
.sm-ringkas span{ display:block; font-size:12.5px; color:var(--redup); }
.sm-ringkas strong{ font-size:22px; font-weight:600; }

/* Tabel */
.sm-gulir{ overflow-x:auto; }
.sm-tabel{ width:100%; border-collapse:collapse; }
.sm-tabel th{ padding:9px 14px; background:#fafbfc; border-bottom:1px solid var(--garis); font-size:12px; font-weight:600; color:#4b5563; text-align:left; white-space:nowrap; }
.sm-tabel td{ padding:10px 14px; border-bottom:1px solid #eef0f3; vertical-align:middle; }
.sm-tabel tbody tr:last-child td{ border-bottom:none; }
.sm-tabel .tengah{ text-align:center; }
.sm-redup{ color:var(--redup); }

/* Kode capaian */
.cap-badge{ display:inline-block; min-width:44px; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:600; text-align:center; }

.sm-bar{ display:flex; height:10px; min-width:180px; border-radius:3px; overflow:hidden; background:#eef0f3; }

.sm-keterangan{ display:flex; flex-wrap:wrap; gap:6px 18px; padding:11px 18px; border-top:1px solid var(--garis); font-size:12.5px; color:var(--redup); }
.sm-keterangan i{ display:inline-block; width:9px; height:9px; margin-right:6px; border-radius:2px; }

/* Identitas siswa */
.sm-identitas{ display:flex; flex-wrap:wrap; gap:14px 36px; }
.sm-identitas > div > span:first-child{ display:block; font-size:12px; color:var(--redup); }
.sm-identitas strong{ font-weight:600; }

.sm-aksi{ display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px; }

.sm-dua{ display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; align-items:start; }
.grafik{ display:block; width:100%; height:auto; }
.sm-subjudul{ margin:0 0 4px; font-size:12.5px; font-weight:600; color:#4b5563; }

.sm-catatan{ white-space:pre-line; line-height:1.55; }
.sm-tabel td.sm-atas{ vertical-align:top; }

.sm-alert{ display:flex; align-items:center; gap:8px; padding:11px 14px; border-radius:6px; margin-bottom:14px; font-size:13.5px; font-weight:500; }
.sm-alert.ok{ background:#dcfce7; color:#15803d; border:1px solid #bbf7d0; }
.sm-alert.gagal{ background:#fee2e2; color:#b91c1c; border:1px solid #fecaca; }

.sm-eval-grid{ display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
.sm-eval-card{ border:1px solid var(--garis); border-radius:8px; overflow:hidden; background:#fff; }
.sm-eval-head{ display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 14px; background:#fafbfc; border-bottom:1px solid var(--garis); }
.sm-eval-title{ display:flex; align-items:center; gap:8px; font-weight:600; font-size:14px; color:var(--teks); }
.sm-eval-body{ padding:12px 14px; }
.sm-eval-body label{ display:block; margin-bottom:6px; font-size:12.5px; color:var(--redup); }
.sm-eval-textarea{ width:100%; min-height:96px; padding:9px 11px; border:1px solid #cfd4dc; border-radius:6px; font-size:13.5px; line-height:1.5; color:var(--teks); resize:vertical; }
.sm-eval-textarea:focus{ outline:none; border-color:var(--utama); box-shadow:0 0 0 2px rgba(30,58,95,.12); }
.sm-eval-footer{ display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-top:16px; padding-top:14px; border-top:1px solid var(--garis); }
.sm-eval-status{ display:inline-block; padding:2px 8px; border-radius:4px; font-size:12px; font-weight:600; }
.sm-eval-status.lengkap{ background:#dcfce7; color:#15803d; }
.sm-eval-status.sebagian{ background:#fef3c7; color:#b45309; }
.sm-eval-status.kosong{ background:#f3f4f6; color:#6b7280; }

.sm-foto-section{ margin-top:12px; padding-top:10px; border-top:1px dashed var(--garis); }
.sm-foto-list{ display:flex; flex-wrap:wrap; gap:10px; margin-bottom:10px; }
.sm-foto-item{ display:flex; flex-direction:column; align-items:center; gap:4px; width:96px; }
.sm-foto-item a{ display:block; width:96px; height:72px; border-radius:6px; overflow:hidden; border:1px solid var(--garis); background:#f3f4f6; }
.sm-foto-item img{ width:100%; height:100%; object-fit:cover; display:block; }
.sm-foto-hapus{ display:inline-flex; align-items:center; gap:4px; font-size:12px; color:#b91c1c; cursor:pointer; margin:0; }
.sm-file-input{ width:100%; font-size:12.5px; padding:6px 8px; border:1px solid #cfd4dc; border-radius:6px; background:#fafbfc; color:var(--teks); }
.sm-foto-hint{ font-size:11.5px; color:var(--redup); margin-top:4px; }
.sm-foto-preview{ display:flex; flex-wrap:wrap; gap:8px; margin-top:8px; }
.sm-foto-preview img{ width:84px; height:64px; object-fit:cover; border-radius:6px; border:1px solid #bfdbfe; }
.sm-alert.peringatan{ background:#fef3c7; color:#92400e; border:1px solid #fde68a; flex-direction:column; align-items:flex-start; }

@media(max-width:900px){
    .sm-ringkas{ grid-template-columns:repeat(2,minmax(0,1fr)); }
    .sm-ringkas > div{ border-bottom:1px solid var(--garis); }
    .sm-dua{ grid-template-columns:1fr; gap:0; }
    .sm-eval-grid{ grid-template-columns:1fr; }
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../guru/sidebar_guru.php'; ?>

<div class="content flex-grow-1">
<div class="sm-wrap">

    <div class="sm-judul">
        <h2>Laporan Perkembangan Semester</h2>
        <p>Hasil akhir perkembangan peserta didik &mdash; <?= htmlspecialchars($tahunAjaranLabel); ?></p>
    </div>

    <form method="GET" class="sm-panel sm-filter">
        <div>
            <label for="semester">Semester</label>
            <select name="semester" id="semester">
                <?php foreach ($daftarSemester as $sem): ?>
                    <option value="<?= htmlspecialchars($sem); ?>" <?= ($sem === $filterSemester) ? 'selected' : ''; ?>><?= htmlspecialchars($sem); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="tahun">Tahun</label>
            <select name="tahun" id="tahun">
                <?php foreach ($daftarTahun as $th): ?>
                    <option value="<?= (int) $th; ?>" <?= ($th === $filterTahun) ? 'selected' : ''; ?>><?= (int) $th; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="id_siswa">Siswa</label>
            <select name="id_siswa" id="id_siswa" style="min-width:240px;">
                <option value="">Semua siswa (ringkasan kelas)</option>
                <?php foreach ($semuaSiswa as $idS => $s): ?>
                    <option value="<?= (int) $idS; ?>" <?= ($idS === $idDipilih) ? 'selected' : ''; ?>><?= htmlspecialchars($s['nama_siswa']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="sm-btn utama">Tampilkan</button>
    </form>

<?php if ($idDipilih === 0): ?>

    <!-- ==================== RINGKASAN KELAS ==================== -->

    <div class="sm-panel sm-ringkas">
        <div><span>Total siswa</span><strong><?= (int) $totalSiswa; ?></strong></div>
        <div><span>Sudah ada laporan</span><strong><?= (int) $sudahAda; ?></strong></div>
        <div><span>Belum ada laporan</span><strong><?= (int) $belumAda; ?></strong></div>
        <div><span>Bulan terlapor</span><strong><?= count($daftarBulan); ?></strong></div>
    </div>

    <?php if ($sudahAda === 0): ?>

        <div class="sm-panel sm-panel-isi tengah sm-redup" style="text-align:center;padding:40px 20px;">
            Belum ada laporan pada <?= htmlspecialchars($tahunAjaranLabel); ?>.<br>
            Laporan semester dibuat otomatis dari laporan bulanan. Pilih semester atau tahun lain.
        </div>

    <?php else: ?>

        <div class="sm-panel">
            <div class="sm-panel-kepala">
                <h5>Sebaran Capaian Kelas</h5>
                <p>Jumlah siswa pada tiap tingkat capaian akhir.</p>
            </div>
            <div class="sm-gulir">
                <table class="sm-tabel">
                    <thead>
                        <tr>
                            <th>Aspek</th>
                            <th style="width:40%;">Sebaran</th>
                            <?php foreach ($daftarKode as $kode): ?>
                                <th class="tengah" title="<?= htmlspecialchars($infoCapaian[$kode][0]); ?>"><?= $kode; ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($sebaran as $kunci => $jumlah): ?>
                        <?php $total = array_sum($jumlah); ?>
                        <tr>
                            <td><?= htmlspecialchars(info_aspek($kunci)[0]); ?></td>
                            <td>
                                <div class="sm-bar">
                                    <?php foreach ($daftarKode as $kode): ?>
                                        <?php if ($jumlah[$kode] > 0 && $total > 0): ?>
                                            <span style="width:<?= round($jumlah[$kode] / $total * 100, 2); ?>%;background:<?= $infoCapaian[$kode][1]; ?>;"
                                                  title="<?= htmlspecialchars($kode . ': ' . $jumlah[$kode] . ' anak (' . round($jumlah[$kode] / $total * 100) . '%)'); ?>"></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <?php foreach ($daftarKode as $kode): ?>
                                <td class="tengah<?= $jumlah[$kode] ? '' : ' sm-redup'; ?>"><?= (int) $jumlah[$kode]; ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="sm-keterangan">
                <?php foreach ($infoCapaian as $kode => $c): ?>
                    <span><i style="background:<?= $c[1]; ?>;"></i><?= $kode; ?> = <?= htmlspecialchars($c[0]); ?></span>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="sm-panel">
            <div class="sm-panel-kepala">
                <h5>Hasil Akhir per Siswa</h5>
                <p>Pilih Detail untuk melihat grafik dan catatan guru.</p>
            </div>
            <div class="sm-gulir">
                <table class="sm-tabel">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Siswa</th>
                            <th class="tengah">Jumlah Bulan</th>
                            <?php foreach ($kolomAspek as $kunci): ?>
                                <th class="tengah"><?= htmlspecialchars(info_aspek($kunci)[0]); ?></th>
                            <?php endforeach; ?>
                            <th class="tengah">Evaluasi</th>
                            <th class="tengah">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; foreach ($semuaSiswa as $idS => $s): ?>
                        <?php $h = $hasilSiswa[$idS] ?? null; ?>
                        <tr>
                            <td class="sm-redup"><?= $no++; ?></td>
                            <td><?= htmlspecialchars($s['nama_siswa']); ?></td>
                            <?php if ($h): ?>
                                <?php
                                $totalAspekSiswa = count($h['aspek']);
                                $terisiEval = 0;
                                foreach ($h['aspek'] as $aEval) {
                                    if (($aEval['evaluasi_semester'] ?? '') !== '') {
                                        $terisiEval++;
                                    }
                                }
                                ?>
                                <td class="tengah"><?= (int) $h['bulan_terlapor']; ?></td>
                                <?php foreach ($kolomAspek as $kunci): ?>
                                    <td class="tengah"><?= isset($h['aspek'][$kunci]) ? badge_kode($h['aspek'][$kunci]['kode']) : '-'; ?></td>
                                <?php endforeach; ?>
                                <td class="tengah">
                                    <?php $jmlFotoSiswa = $jumlahFotoSemua[$idS] ?? 0; ?>
                                    <?php if ($terisiEval === 0): ?>
                                        <span class="sm-eval-status kosong">Belum</span>
                                    <?php elseif ($terisiEval < $totalAspekSiswa): ?>
                                        <span class="sm-eval-status sebagian"><?= $terisiEval . '/' . $totalAspekSiswa; ?> Aspek</span>
                                    <?php else: ?>
                                        <span class="sm-eval-status lengkap">Lengkap</span>
                                    <?php endif; ?>
                                    <?php if ($jmlFotoSiswa > 0): ?>
                                        <div style="font-size:11.5px;color:#4b5563;margin-top:2px;"><?= (int) $jmlFotoSiswa; ?> foto</div>
                                    <?php endif; ?>
                                </td>
                                <td class="tengah" style="white-space:nowrap;">
                                    <a href="<?= htmlspecialchars(url_semester(['id_siswa' => $idS])); ?>" class="sm-btn kecil">Detail</a>
                                    <a href="<?= htmlspecialchars(url_semester(['id_siswa' => $idS]) . '#evaluasi-semester'); ?>" class="sm-btn kecil <?= $terisiEval === 0 ? 'utama' : ''; ?>"><?= $terisiEval > 0 ? 'Edit Evaluasi' : 'Tambah Evaluasi'; ?></a>
                                    <a href="<?= htmlspecialchars('cetak_pdf.php?' . http_build_query(['id_siswa' => $idS, 'semester' => $filterSemester, 'tahun' => $filterTahun])); ?>" class="sm-btn kecil">PDF</a>
                                </td>
                            <?php else: ?>
                                <td class="tengah sm-redup" colspan="<?= count($kolomAspek) + 3; ?>">Belum ada laporan</td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="sm-keterangan">
                Hasil akhir = rata-rata nilai bulanan (BSB 4, BSH 3, MB 2, BB 1), dibulatkan ke kode terdekat.
            </div>
        </div>

    <?php endif; ?>

<?php else: ?>

    <!-- ==================== DETAIL SATU SISWA ==================== -->

    <?php
    $siswa = $semuaSiswa[$idDipilih];
    $h     = $hasilSiswa[$idDipilih] ?? null;
    ?>

    <div class="sm-aksi">
        <a href="<?= htmlspecialchars(url_semester(['id_siswa' => ''])); ?>" class="sm-btn">&larr; Kembali ke semua siswa</a>

        <?php if ($h !== null): ?>
            <?php $urlPdf = 'cetak_pdf.php?' . http_build_query(['id_siswa' => $idDipilih, 'semester' => $filterSemester, 'tahun' => $filterTahun]); ?>
            <div>
                <a href="#evaluasi-semester" class="sm-btn"><i class="bi bi-pencil-square"></i> Evaluasi per Aspek</a>
                <a href="<?= htmlspecialchars($urlPdf . '&preview=1'); ?>" class="sm-btn" target="_blank">Pratinjau rapor</a>
                <a href="<?= htmlspecialchars($urlPdf); ?>" class="sm-btn utama">Unduh PDF</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($h === null): ?>

        <div class="sm-panel sm-panel-isi sm-redup" style="text-align:center;padding:40px 20px;">
            Belum ada laporan <?= htmlspecialchars($siswa['nama_siswa']); ?> pada <?= htmlspecialchars($tahunAjaranLabel); ?>.
        </div>

    <?php else: ?>

        <?php
        $bulanSiswa = array_keys($perSiswa[$idDipilih]);
        sort($bulanSiswa);

        $tglLahir = '';
        foreach (['tanggal_lahir', 'tgl_lahir', 'lahir'] as $kolomLahir) {
            if (!empty($siswa[$kolomLahir])) { $tglLahir = $siswa[$kolomLahir]; break; }
        }
        $usia = hitung_usia($tglLahir, end($bulanSiswa));

        $labelTren = ['naik' => 'Meningkat', 'turun' => 'Menurun', 'tetap' => 'Stabil'];
        ?>

        <div class="sm-panel">
            <div class="sm-panel-kepala">
                <h5><?= htmlspecialchars($siswa['nama_siswa']); ?></h5>
            </div>
            <div class="sm-panel-isi sm-identitas">
                <div><span>NIS</span><strong><?= htmlspecialchars(($siswa['nis'] ?? '') !== '' ? $siswa['nis'] : '-'); ?></strong></div>
                <div><span>Usia akhir semester</span><strong><?= htmlspecialchars($usia !== '' ? $usia : '-'); ?></strong></div>
                <div><span>Bulan terlapor</span><strong><?= (int) $h['bulan_terlapor']; ?> bulan</strong></div>
                <div><span>Berat badan</span><strong><?= $h['berat'] ? angka_rapi(reset($h['berat'])) . ' &rarr; ' . angka_rapi(end($h['berat'])) . ' kg' : '-'; ?></strong></div>
                <div><span>Tinggi badan</span><strong><?= $h['tinggi'] ? angka_rapi(reset($h['tinggi'])) . ' &rarr; ' . angka_rapi(end($h['tinggi'])) . ' cm' : '-'; ?></strong></div>
                <?php if ($h['overall_kode'] !== ''): ?>
                    <div><span>Rata-rata keseluruhan</span><strong><?= angka_rapi(round($h['overall_rata'], 2)); ?> / 4</strong> <?= badge_kode($h['overall_kode']); ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="sm-panel">
            <div class="sm-panel-kepala">
                <h5>Capaian per Aspek</h5>
                <p>Perkembangan tiap bulan dan hasil akhir semester.</p>
            </div>
            <div class="sm-gulir">
                <table class="sm-tabel">
                    <thead>
                        <tr>
                            <th>Aspek</th>
                            <?php foreach ($labelBulan as $lab): ?>
                                <th class="tengah"><?= htmlspecialchars($lab); ?></th>
                            <?php endforeach; ?>
                            <th class="tengah">Rata-rata</th>
                            <th class="tengah">Hasil Akhir</th>
                            <th>Tren</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($h['aspek'] as $kunci => $a): ?>
                        <tr>
                            <td><?= htmlspecialchars(info_aspek($kunci)[0]); ?></td>
                            <?php foreach ($daftarBulan as $ym): ?>
                                <td class="tengah sm-redup"><?= isset($a['skor'][$ym]) ? $kodePerSkor[$a['skor'][$ym]] : '-'; ?></td>
                            <?php endforeach; ?>
                            <td class="tengah"><?= angka_rapi(round($a['rata'], 2)); ?></td>
                            <td class="tengah"><?= badge_kode($a['kode']); ?></td>
                            <td><?= $labelTren[$a['tren']] ?? '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="sm-keterangan">
                <?php foreach ($infoCapaian as $kode => $c): ?>
                    <span><i style="background:<?= $c[1]; ?>;"></i><?= $kode; ?> = <?= htmlspecialchars($c[0]); ?></span>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="sm-dua">

            <div class="sm-panel">
                <div class="sm-panel-kepala">
                    <h5>Grafik Capaian Bulanan</h5>
                    <p>Garis sedikit digeser agar tidak saling menutupi.</p>
                </div>
                <div class="sm-panel-isi">
                    <?php
                    $seriesCapaian = [];
                    foreach ($h['aspek'] as $kunci => $a) {
                        $g     = info_aspek($kunci);
                        $nilai = [];
                        $teks  = [];
                        foreach ($daftarBulan as $ym) {
                            $skor    = $a['skor'][$ym] ?? null;
                            $nilai[] = $skor;
                            $teks[]  = $skor !== null ? $kodePerSkor[$skor] : '-';
                        }
                        $seriesCapaian[] = ['nama' => $g[0], 'warna' => $g[2], 'nilai' => $nilai, 'teks' => $teks];
                    }
                    echo svg_grafik($labelBulan, $seriesCapaian, 0.8, 4.2, [[1, 'BB'], [2, 'MB'], [3, 'BSH'], [4, 'BSB']], 340, 0.08);
                    ?>
                </div>
                <div class="sm-keterangan">
                    <?php foreach ($seriesCapaian as $s): ?>
                        <span><i style="background:<?= htmlspecialchars($s['warna']); ?>;"></i><?= htmlspecialchars($s['nama']); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="sm-panel">
                <div class="sm-panel-kepala">
                    <h5>Pertumbuhan Fisik</h5>
                    <p>Berat dan tinggi badan per bulan.</p>
                </div>
                <div class="sm-panel-isi">
                    <?php
                    $adaFisik = false;
                    foreach ([['berat', 'Berat badan (kg)', 'kg', '#1e3a5f'], ['tinggi', 'Tinggi badan (cm)', 'cm', '#4d7c6f']] as [$kolom, $judul, $satuan, $warna]) {
                        if (empty($h[$kolom])) {
                            continue;
                        }
                        $adaFisik = true;
                        $nilai = [];
                        $teks  = [];
                        foreach ($daftarBulan as $ym) {
                            $v       = $h[$kolom][$ym] ?? null;
                            $nilai[] = $v;
                            $teks[]  = $v !== null ? angka_rapi($v) . ' ' . $satuan : '-';
                        }
                        [$yMin, $yMax, $ticks] = ticks_angka(array_values($h[$kolom]), '');
                        echo '<div class="sm-subjudul">' . $judul . '</div>';
                        echo svg_grafik($labelBulan, [['nama' => $judul, 'warna' => $warna, 'nilai' => $nilai, 'teks' => $teks]], $yMin, $yMax, $ticks, 170);
                    }
                    if (!$adaFisik) {
                        echo '<div class="sm-redup">Belum ada data berat atau tinggi badan.</div>';
                    }
                    ?>
                </div>
            </div>

        </div>

        <div class="sm-panel">
            <div class="sm-panel-kepala">
                <h5>Catatan Guru</h5>
                <p>Catatan bulanan untuk tiap aspek.</p>
            </div>
            <div class="sm-gulir">
                <table class="sm-tabel">
                    <thead>
                        <tr>
                            <th style="width:180px;">Aspek</th>
                            <th style="width:120px;">Bulan</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($h['aspek'] as $kunci => $a): ?>
                        <?php $catatan = $a['catatan_bulan'] ?: ['' => 'Belum ada catatan.']; $pertama = true; ?>
                        <?php foreach ($catatan as $ymC => $tC): ?>
                            <tr>
                                <?php if ($pertama): ?>
                                    <td class="sm-atas" rowspan="<?= count($catatan); ?>"><strong><?= htmlspecialchars(info_aspek($kunci)[0]); ?></strong></td>
                                    <?php $pertama = false; ?>
                                <?php endif; ?>
                                <td class="sm-atas sm-redup"><?= $ymC !== '' ? htmlspecialchars($daftarNamaBulan[(int) substr($ymC, 5, 2)]) : '-'; ?></td>
                                <td class="sm-catatan"><?= htmlspecialchars($tC); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php
        $statusEval = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        $fotoError  = $_SESSION['eval_foto_error'] ?? [];
        unset($_SESSION['eval_foto_error']);

        $pesanEval = [
            'evaluasi_sukses'       => ['Evaluasi dan foto dokumentasi per aspek berhasil disimpan.', 'ok'],
            'evaluasi_foto_parsial' => ['Evaluasi tersimpan, namun beberapa foto gagal diunggah:', 'peringatan'],
            'evaluasi_gagal'        => ['Gagal menyimpan evaluasi semester. Silakan coba lagi.', 'gagal'],
            'evaluasi_csrf'         => ['Sesi formulir kedaluwarsa. Silakan kirim ulang.', 'gagal'],
            'evaluasi_kosong'       => ['Data laporan semester untuk siswa ini tidak ditemukan.', 'gagal'],
        ];
        ?>
        <div class="sm-panel" id="evaluasi-semester">
            <div class="sm-panel-kepala">
                <h5>Evaluasi &amp; Foto Perkembangan per Aspek</h5>
                <p>Tambahkan atau perbarui evaluasi akhir semester dan unggah foto dokumentasi untuk setiap aspek perkembangan <?= htmlspecialchars($siswa['nama_siswa']); ?>.</p>
            </div>
            <div class="sm-panel-isi">
                <?php if (isset($pesanEval[$statusEval])): ?>
                    <div class="sm-alert <?= $pesanEval[$statusEval][1]; ?>">
                        <div style="display:flex;align-items:center;gap:8px;">
                            <i class="bi <?= $pesanEval[$statusEval][1] === 'ok' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'; ?>"></i>
                            <span><?= htmlspecialchars($pesanEval[$statusEval][0]); ?></span>
                        </div>
                        <?php if ($statusEval === 'evaluasi_foto_parsial' && !empty($fotoError)): ?>
                            <ul style="margin:6px 0 0 22px;padding:0;font-size:12.5px;">
                                <?php foreach ($fotoError as $err): ?>
                                    <li><?= htmlspecialchars($err); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <script>
                        (function () {
                            var u = new URL(location.href);
                            u.searchParams.delete('status');
                            history.replaceState(null, '', u);
                        })();
                    </script>
                <?php endif; ?>

                <form action="proses_evaluasi.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_evaluasi_semester']); ?>">
                    <input type="hidden" name="id_siswa" value="<?= (int) $idDipilih; ?>">
                    <input type="hidden" name="semester" value="<?= htmlspecialchars($filterSemester); ?>">
                    <input type="hidden" name="tahun" value="<?= (int) $filterTahun; ?>">

                    <div class="sm-eval-grid">
                        <?php foreach ($h['aspek'] as $kunci => $a): ?>
                            <?php
                            $g        = info_aspek($kunci);
                            $slug     = str_replace(' ', '_', $kunci);
                            $fotoList = $fotoAspekSiswa[$kunci] ?? [];
                            ?>
                            <div class="sm-eval-card">
                                <div class="sm-eval-head">
                                    <div class="sm-eval-title">
                                        <i class="bi <?= htmlspecialchars($g[1]); ?>" style="color:<?= htmlspecialchars($g[2]); ?>;"></i>
                                        <span><?= htmlspecialchars($g[0]); ?></span>
                                    </div>
                                    <?= badge_kode($a['kode']); ?>
                                </div>
                                <div class="sm-eval-body">
                                    <label for="eval_<?= htmlspecialchars($slug); ?>">
                                        Evaluasi Semester (Rata-rata: <?= angka_rapi(round($a['rata'], 2)); ?>)
                                    </label>
                                    <textarea
                                        name="evaluasi[<?= htmlspecialchars($slug); ?>]"
                                        id="eval_<?= htmlspecialchars($slug); ?>"
                                        class="sm-eval-textarea"
                                        placeholder="Tulis evaluasi akhir semester untuk aspek <?= htmlspecialchars($g[0]); ?>..."
                                    ><?= htmlspecialchars($a['evaluasi_semester'] ?? ''); ?></textarea>

                                    <div class="sm-foto-section">
                                        <label for="foto_<?= htmlspecialchars($slug); ?>">
                                            Foto Dokumentasi Aspek <?= htmlspecialchars($g[0]); ?>
                                        </label>

                                        <?php if (!empty($fotoList)): ?>
                                            <div class="sm-foto-list">
                                                <?php foreach ($fotoList as $f): ?>
                                                    <?php $srcFoto = '../../uploads/laporan_semester/' . rawurlencode($f['nama_file']); ?>
                                                    <div class="sm-foto-item">
                                                        <a href="<?= htmlspecialchars($srcFoto); ?>" target="_blank" title="Lihat ukuran penuh">
                                                            <img src="<?= htmlspecialchars($srcFoto); ?>" alt="Foto <?= htmlspecialchars($g[0]); ?>">
                                                        </a>
                                                        <label class="sm-foto-hapus">
                                                            <input type="checkbox" name="hapus_foto[]" value="<?= (int) $f['id_foto']; ?>"> Hapus
                                                        </label>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <input
                                            type="file"
                                            name="foto[<?= htmlspecialchars($slug); ?>][]"
                                            id="foto_<?= htmlspecialchars($slug); ?>"
                                            class="sm-file-input"
                                            accept="image/jpeg,image/png,image/webp"
                                            multiple
                                            onchange="previewFotoAspek(this, 'preview_<?= htmlspecialchars($slug); ?>')"
                                        >
                                        <div class="sm-foto-hint">Format JPG/PNG/WEBP, maks. 2 MB per foto (maks. 10 foto).</div>
                                        <div id="preview_<?= htmlspecialchars($slug); ?>" class="sm-foto-preview"></div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="sm-eval-footer">
                        <span class="sm-redup">Kosongkan teks jika ingin menghapus evaluasi; centang &ldquo;Hapus&rdquo; untuk membuang foto lama.</span>
                        <button type="submit" class="sm-btn utama">
                            <i class="bi bi-check2-circle"></i> Simpan Evaluasi &amp; Foto
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <script>
        function previewFotoAspek(input, previewId) {
            var box = document.getElementById(previewId);
            if (!box) return;
            box.innerHTML = '';

            var maksFoto = 10;
            var maksUkuran = 2 * 1024 * 1024;

            if (input.files.length > maksFoto) {
                alert('Maksimal ' + maksFoto + ' foto per aspek dalam sekali unggah.');
                input.value = '';
                return;
            }

            for (var i = 0; i < input.files.length; i++) {
                var file = input.files[i];
                if (file.size > maksUkuran) {
                    alert('Foto "' + file.name + '" melebihi 2 MB. Pilih file yang lebih kecil.');
                    input.value = '';
                    box.innerHTML = '';
                    return;
                }
                var img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.alt = file.name;
                box.appendChild(img);
            }
        }
        </script>

    <?php endif; ?>

<?php endif; ?>

</div>
</div>
</div>

<?php include '../../templates/footer.php'; ?>