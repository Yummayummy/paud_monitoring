
<?php

include '../../config/auth.php';
include '../../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ==========================================================
   PENGATURAN DATABASE
   - Kolom penghubung orang tua pada tabel siswa: id_ortu
   - Session orang tua: $_SESSION['id_ortu']
   - Jika tidak tersedia, dicari melalui orang_tua.id_user
========================================================== */

$daftarNamaBulan = [
    1  => 'Januari',
    2  => 'Februari',
    3  => 'Maret',
    4  => 'April',
    5  => 'Mei',
    6  => 'Juni',
    7  => 'Juli',
    8  => 'Agustus',
    9  => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
];

$infoAspek = [
    'kognitif'         => ['Kognitif', 'bi-lightbulb', '#2563eb', '#e8f0ff'],
    'motorik'          => ['Motorik', 'bi-person-walking', '#ea580c', '#fff0e3'],
    'sosial emosional' => ['Sosial Emosional', 'bi-emoji-smile', '#db2777', '#fdeaf3'],
    'agama'            => ['Agama', 'bi-stars', '#0d9488', '#e0f7f3'],
];

$urutanAspek = array_keys($infoAspek);

/* Nama, warna, tingkat, dan penjelasan capaian */
$infoCapaian = [
    'BSB' => [
        'Berkembang Sangat Baik',
        '#16a34a',
        4,
        'Anak sudah melampaui harapan pada aspek ini.'
    ],
    'BSH' => [
        'Berkembang Sesuai Harapan',
        '#2563eb',
        3,
        'Anak berkembang sesuai tahapan usianya.'
    ],
    'MB' => [
        'Mulai Berkembang',
        '#d97706',
        2,
        'Anak mulai menunjukkan kemampuan, perlu terus dilatih.'
    ],
    'BB' => [
        'Belum Berkembang',
        '#dc2626',
        1,
        'Anak perlu bimbingan dan stimulasi lebih banyak.'
    ],
];

/* ==========================================================
   FUNGSI BANTU
========================================================== */

function label_ym($ym, $daftarNamaBulan)
{
    $nomorBulan = (int) substr($ym, 5, 2);

    return $daftarNamaBulan[$nomorBulan] . ' ' . substr($ym, 0, 4);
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

/* Menghitung usia sampai akhir bulan laporan */
function hitung_usia($tglLahir, $ym)
{
    if (
        empty($tglLahir) ||
        $tglLahir === '0000-00-00' ||
        !preg_match('/^\d{4}-\d{2}$/', $ym)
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

    $d = $lahir->diff($acuan);

    return $d->y . ' Tahun ' . $d->m . ' Bulan';
}

function url_filter($idAnak, $ym)
{
    return '?anak=' . (int) $idAnak . '&bulan=' . urlencode($ym);
}

/* ==========================================================
   IDENTIFIKASI ORANG TUA YANG LOGIN
========================================================== */

$idOrtu = (int) ($_SESSION['id_ortu'] ?? 0);

if ($idOrtu === 0 && !empty($_SESSION['id_user'])) {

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

    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    mysqli_stmt_close($stmt);

    $idOrtu = (int) ($r['id_ortu'] ?? 0);
}

/* ==========================================================
   DAFTAR ANAK MILIK ORANG TUA
========================================================== */

$anakList = [];

if ($idOrtu > 0) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT *
         FROM siswa
         WHERE id_ortu = ?
         ORDER BY nama_siswa ASC"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idOrtu);
    mysqli_stmt_execute($stmt);

    $res = mysqli_stmt_get_result($stmt);

    while ($a = mysqli_fetch_assoc($res)) {
        $anakList[(int) $a['id_siswa']] = $a;
    }

    mysqli_stmt_close($stmt);
}

/* Anak yang dipilih harus milik orang tua yang login */
$idAnak = (int) ($_GET['anak'] ?? 0);

if (!isset($anakList[$idAnak])) {
    $idAnak = $anakList
        ? (int) array_key_first($anakList)
        : 0;
}

$anak = $anakList[$idAnak] ?? null;

/* ==========================================================
   DAFTAR BULAN LAPORAN
========================================================== */

$bulanTersedia = [];

if ($anak) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT DISTINCT DATE_FORMAT(bulan, '%Y-%m') AS ym
         FROM laporan_perkembangan
         WHERE id_siswa = ?
           AND bulan IS NOT NULL
           AND bulan <> '0000-00-00'
         ORDER BY ym DESC"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idAnak);
    mysqli_stmt_execute($stmt);

    $res = mysqli_stmt_get_result($stmt);

    while ($b = mysqli_fetch_assoc($res)) {
        $bulanTersedia[] = $b['ym'];
    }

    mysqli_stmt_close($stmt);
}

/* Menentukan bulan yang dipilih */
$bulanDipilih = trim($_GET['bulan'] ?? '');

if (!in_array($bulanDipilih, $bulanTersedia, true)) {
    $bulanDipilih = $bulanTersedia[0] ?? '';
}

/* ==========================================================
   DATA FILTER BULAN DAN TAHUN
========================================================== */

$bulanPerTahun = [];

foreach ($bulanTersedia as $ym) {
    $tahun = substr($ym, 0, 4);
    $bulanPerTahun[$tahun][] = $ym;
}

$tahunDipilih = $bulanDipilih !== ''
    ? substr($bulanDipilih, 0, 4)
    : '';

$idxBulan = array_search($bulanDipilih, $bulanTersedia, true);

$bulanLebihBaru = (
    $idxBulan !== false && $idxBulan > 0
)
    ? $bulanTersedia[$idxBulan - 1]
    : '';

$bulanLebihLama = (
    $idxBulan !== false &&
    isset($bulanTersedia[$idxBulan + 1])
)
    ? $bulanTersedia[$idxBulan + 1]
    : '';

/* ==========================================================
   DATA LAPORAN BULAN TERPILIH
========================================================== */

$laporan = [];

if ($anak && $bulanDipilih !== '') {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT *
         FROM laporan_perkembangan
         WHERE id_siswa = ?
           AND DATE_FORMAT(bulan, '%Y-%m') = ?
         ORDER BY id_laporan ASC"
    );

    mysqli_stmt_bind_param($stmt, 'is', $idAnak, $bulanDipilih);
    mysqli_stmt_execute($stmt);

    $res = mysqli_stmt_get_result($stmt);

    while ($l = mysqli_fetch_assoc($res)) {
        $laporan[] = $l;
    }

    mysqli_stmt_close($stmt);

    /* Mengurutkan aspek perkembangan */
    usort($laporan, function ($a, $b) use ($urutanAspek) {

        $ia = array_search(
            strtolower(trim($a['aspek_perkembangan'])),
            $urutanAspek,
            true
        );

        $ib = array_search(
            strtolower(trim($b['aspek_perkembangan'])),
            $urutanAspek,
            true
        );

        $ia = ($ia === false) ? 99 : $ia;
        $ib = ($ib === false) ? 99 : $ib;

        return ($ia <=> $ib)
            ?: ((int) $a['id_laporan'] <=> (int) $b['id_laporan']);
    });
}

/* ==========================================================
   RINGKASAN LAPORAN BULANAN
========================================================== */

$semester = '';
$bb = '';
$tb = '';

$hitungCapaian = [
    'BSB' => 0,
    'BSH' => 0,
    'MB'  => 0,
    'BB'  => 0,
];

foreach ($laporan as $l) {

    if ($semester === '' && !empty($l['semester'])) {
        $semester = $l['semester'];
    }

    if (
        $bb === '' &&
        $l['berat_badan'] !== null &&
        $l['berat_badan'] !== ''
    ) {
        $bb = angka_rapi($l['berat_badan']);
    }

    if (
        $tb === '' &&
        $l['tinggi_badan'] !== null &&
        $l['tinggi_badan'] !== ''
    ) {
        $tb = angka_rapi($l['tinggi_badan']);
    }

    if (isset($hitungCapaian[$l['capaian']])) {
        $hitungCapaian[$l['capaian']]++;
    }
}

$totalCapaian = array_sum($hitungCapaian);

/* ==========================================================
   MENGHITUNG USIA ANAK
========================================================== */

$tglLahir = '';

if ($anak) {

    foreach (['tanggal_lahir', 'tgl_lahir', 'lahir'] as $kolom) {

        if (!empty($anak[$kolom])) {
            $tglLahir = $anak[$kolom];
            break;
        }
    }
}

$usia = (
    $anak && $bulanDipilih !== ''
)
    ? hitung_usia($tglLahir, $bulanDipilih)
    : '';

/* ==========================================================
   RIWAYAT BERAT DAN TINGGI BADAN
   Menampilkan 6 bulan terakhir
========================================================== */

$riwayat = [];

if ($anak) {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            DATE_FORMAT(bulan, '%Y-%m') AS ym,
            MAX(berat_badan) AS bb,
            MAX(tinggi_badan) AS tb
         FROM laporan_perkembangan
         WHERE id_siswa = ?
           AND bulan IS NOT NULL
           AND bulan <> '0000-00-00'
         GROUP BY ym
         ORDER BY ym DESC
         LIMIT 6"
    );

    mysqli_stmt_bind_param($stmt, 'i', $idAnak);
    mysqli_stmt_execute($stmt);

    $res = mysqli_stmt_get_result($stmt);

    while ($h = mysqli_fetch_assoc($res)) {
        $riwayat[] = $h;
    }

    mysqli_stmt_close($stmt);

    $riwayat = array_reverse($riwayat);
}

/* Inisial nama anak */
$inisial = $anak
    ? strtoupper(mb_substr(trim($anak['nama_siswa'] ?? '?'), 0, 1))
    : '?';

include '../../templates/header.php';

?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link
    href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap"
    rel="stylesheet"
>

<style>
.content.ortu-lap {
    --bg: #f7f9fc;
    --kartu: #ffffff;
    --garis: #e8edf5;
    --teks: #1f2937;
    --teks-lembut: #6b7280;
    --biru: #2563eb;
    --biru-muda: #eef4ff;

    background: var(--bg);
    min-height: 100vh;
    padding: 24px 28px 40px;
    min-width: 0;
    font-family: 'Nunito', 'Segoe UI', system-ui, sans-serif;
    color: var(--teks);
}

.ortu-lap .wrap {
    max-width: 1120px;
    margin: 0 auto;
}

/* ==========================================================
   JUDUL HALAMAN
========================================================== */

.ol-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.ol-head h2 {
    margin: 0;
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -.01em;
}

.ol-head p {
    margin: 4px 0 0;
    color: var(--teks-lembut);
    font-size: 14.5px;
}

/* Tombol PDF */
.btn-pdf {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--biru);
    color: #fff;
    border: 0;
    border-radius: 12px;
    padding: 10px 18px;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    transition: background .2s ease;
}

.btn-pdf:hover {
    background: #1d4ed8;
    color: #fff;
}

/* ==========================================================
   PILIH ANAK DAN BULAN
========================================================== */

.pilih {
    background: var(--kartu);
    border: 1px solid var(--garis);
    border-radius: 16px;
    padding: 12px 14px;
    margin-bottom: 18px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.pilih-baris {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

.pilih-label {
    flex-shrink: 0;
    width: 52px;
    font-size: 13px;
    font-weight: 700;
    color: var(--teks-lembut);
}

.pilih-daftar {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding: 2px 0;
    scrollbar-width: thin;
}

.anak-tab,
.bulan-chip {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border-radius: 999px;
    font-size: 13.5px;
    font-weight: 700;
    color: #4b5563;
    background: #f3f6fb;
    text-decoration: none;
    transition: background .2s ease, color .2s ease;
}

.anak-tab {
    padding: 4px 14px 4px 5px;
}

.bulan-chip {
    padding: 7px 16px;
}

.anak-tab:hover,
.bulan-chip:hover {
    background: var(--biru-muda);
    color: var(--biru);
}

.anak-tab.active,
.bulan-chip.active {
    background: var(--biru);
    color: #fff;
}

.anak-tab .av {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: #dbe6ff;
    color: var(--biru);
    font-size: 12px;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.anak-tab.active .av {
    background: #fff;
}

/* ==========================================================
   FILTER BULAN
========================================================== */

.filter-bulan {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.pilih-select {
    appearance: none;
    -webkit-appearance: none;

    background: #f3f6fb url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 16 16' fill='%236b7280'%3E%3Cpath d='M3.2 5.5 8 10.3l4.8-4.8-.9-.9L8 8.5 4.1 4.6z'/%3E%3C/svg%3E")
        no-repeat right 12px center;

    border: 1px solid transparent;
    border-radius: 12px;
    padding: 8px 34px 8px 14px;
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    color: var(--teks);
    cursor: pointer;
    min-width: 130px;
}

.pilih-select:hover {
    background-color: var(--biru-muda);
}

.pilih-select:focus {
    outline: 2px solid var(--biru);
    outline-offset: 1px;
}

.nav-bulan {
    width: 36px;
    height: 36px;
    border-radius: 12px;
    background: #f3f6fb;
    color: #4b5563;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    transition: background .2s ease, color .2s ease;
}

a.nav-bulan:hover {
    background: var(--biru-muda);
    color: var(--biru);
}

.nav-bulan.mati {
    opacity: .4;
}

/* ==========================================================
   PROFIL ANAK
========================================================== */

.profil {
    background: var(--kartu);
    border: 1px solid var(--garis);
    border-radius: 20px;
    padding: 20px 22px;
    margin-bottom: 18px;
}

.profil-top {
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--garis);
}

.profil-avatar {
    width: 54px;
    height: 54px;
    border-radius: 16px;
    background: var(--biru-muda);
    color: var(--biru);
    font-size: 22px;
    font-weight: 800;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.profil-nama {
    font-size: 20px;
    font-weight: 800;
    line-height: 1.25;
}

.profil-periode {
    font-size: 13.5px;
    color: var(--teks-lembut);
    margin-top: 2px;
}

.profil-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
    padding-top: 16px;
}

.stat {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 4px 6px;
    min-width: 0;
}

.stat-ikon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: var(--biru-muda);
    color: var(--biru);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
    flex-shrink: 0;
}

.stat-nilai {
    font-size: 16px;
    font-weight: 800;
    line-height: 1.25;
}

.stat-judul {
    font-size: 12.5px;
    color: var(--teks-lembut);
}

/* ==========================================================
   RINGKASAN CAPAIAN
========================================================== */

.ringkas {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid var(--garis);
}

.ringkas-bar {
    display: flex;
    height: 8px;
    border-radius: 99px;
    overflow: hidden;
    background: #eef1f6;
    gap: 2px;
}

.ringkas-bar span {
    display: block;
    height: 100%;
}

.ringkas-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 18px;
    margin-top: 10px;
}

.ringkas-item {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-size: 13px;
    color: #4b5563;
}

.ringkas-item i {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    display: inline-block;
}

.ringkas-item b {
    color: var(--teks);
}

/* ==========================================================
   LAYOUT UTAMA
========================================================== */

.ol-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 280px;
    gap: 18px;
    align-items: start;
}

.aspek-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

/* ==========================================================
   KARTU ASPEK PERKEMBANGAN
========================================================== */

.aspek-card {
    background: var(--kartu);
    border: 1px solid var(--garis);
    border-radius: 18px;
    padding: 18px;
    display: flex;
    flex-direction: column;
}

.aspek-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.aspek-judul {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.aspek-ikon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
    flex-shrink: 0;
}

.aspek-judul h5 {
    margin: 0;
    font-size: 16px;
    font-weight: 800;
}

.badge-capaian {
    flex-shrink: 0;
    font-size: 12px;
    font-weight: 800;
    padding: 4px 12px;
    border-radius: 999px;
}

.level {
    display: flex;
    gap: 4px;
    margin: 16px 0 8px;
}

.level span {
    flex: 1;
    height: 6px;
    border-radius: 99px;
    background: #eceff4;
}

.level-ket {
    font-size: 13.5px;
    font-weight: 800;
}

.level-pen {
    font-size: 13px;
    color: var(--teks-lembut);
    margin-top: 2px;
    line-height: 1.5;
}

/* ==========================================================
   CATATAN GURU
========================================================== */

.catatan {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px dashed var(--garis);
    flex: 1;
}

.catatan-label {
    font-size: 12.5px;
    font-weight: 700;
    color: var(--teks-lembut);
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.catatan-isi {
    font-size: 14px;
    line-height: 1.65;
    color: #374151;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.catatan-isi.kosong {
    color: #9ca3af;
    font-style: italic;
}

/* ==========================================================
   KOLOM INFORMASI DAN RIWAYAT
========================================================== */

.kolom-info {
    position: sticky;
    top: 14px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.info-card {
    background: var(--kartu);
    border: 1px solid var(--garis);
    border-radius: 18px;
    padding: 16px 18px;
}

.info-card h6 {
    margin: 0 0 10px;
    font-size: 14px;
    font-weight: 800;
}

.info-cap {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 0;
    font-size: 13px;
    color: #4b5563;
}

.info-cap i {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    flex-shrink: 0;
}

.info-cap strong {
    min-width: 32px;
    font-weight: 800;
    color: var(--teks);
}

/* Riwayat berat dan tinggi */
.riwayat-row {
    display: grid;
    grid-template-columns: 1fr 64px 64px;
    gap: 8px;
    padding: 8px;
    border-radius: 10px;
    font-size: 13px;
    color: #374151;
}

.riwayat-row.head {
    font-size: 12px;
    font-weight: 700;
    color: #9ca3af;
    padding-bottom: 4px;
}

.riwayat-row.aktif {
    background: var(--biru-muda);
    font-weight: 800;
    color: var(--biru);
}

.riwayat-row span:not(:first-child) {
    text-align: right;
}

/* ==========================================================
   TAMPILAN KOSONG
========================================================== */

.empty-state {
    background: var(--kartu);
    border: 1px dashed #cfd8e6;
    border-radius: 20px;
    padding: 56px 20px;
    text-align: center;
    color: var(--teks-lembut);
}

.empty-state .icon {
    font-size: 40px;
    margin-bottom: 10px;
}

.empty-state .judul {
    font-weight: 800;
    color: var(--teks);
    margin-bottom: 4px;
}

/* ==========================================================
   RESPONSIVE
========================================================== */

@media (max-width: 1000px) {

    .ol-layout {
        grid-template-columns: 1fr;
    }

    .kolom-info {
        position: static;
        order: 2;
        flex-direction: row;
        flex-wrap: wrap;
    }

    .kolom-info .info-card {
        flex: 1;
        min-width: 260px;
    }
}

@media (max-width: 700px) {

    .content.ortu-lap {
        padding: 16px;
    }

    .aspek-grid {
        grid-template-columns: 1fr;
    }

    .profil-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px 8px;
    }

    .ol-head h2 {
        font-size: 22px;
    }

    .btn-pdf {
        width: 100%;
        justify-content: center;
    }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../../orangtua/sidebar_orang_tua.php'; ?>

    <div class="content ortu-lap flex-grow-1">
        <div class="wrap">

            <!-- JUDUL HALAMAN -->
            <div class="ol-head">

                <div>
                    <h2>Laporan Perkembangan Bulanan</h2>
                    <p>Pantau perkembangan buah hati Anda setiap bulan.</p>
                </div>

                <?php if ($anak && count($bulanTersedia) > 0): ?>

                    <a
                        href="cetak_pdf.php?anak=<?= (int) $idAnak; ?>&bulan=<?= urlencode($bulanDipilih); ?>"
                        class="btn-pdf"
                        target="_blank"
                    >
                        <i class="bi bi-file-earmark-pdf"></i>
                        Unduh PDF
                    </a>

                <?php endif; ?>

            </div>

            <?php if (!$anak): ?>

                <!-- DATA ANAK BELUM TERHUBUNG -->
                <div class="empty-state">

                    <div class="icon">👨‍👩‍👧</div>

                    <div class="judul">
                        Data anak belum terhubung dengan akun Anda
                    </div>

                    <div class="small">
                        Silakan hubungi pihak sekolah untuk menghubungkan data anak Anda.
                    </div>

                </div>

            <?php else: ?>

                <?php if (count($bulanTersedia) === 0 && count($anakList) <= 1): ?>

                <?php else: ?>

                    <!-- PILIH ANAK DAN BULAN -->
                    <div class="pilih">

                        <?php if (count($anakList) > 1): ?>

                            <div class="pilih-baris">

                                <span class="pilih-label">Anak</span>

                                <div class="pilih-daftar">

                                    <?php foreach ($anakList as $idA => $a): ?>

                                        <a
                                            href="?anak=<?= (int) $idA; ?>"
                                            class="anak-tab <?= ($idA === $idAnak) ? 'active' : ''; ?>"
                                        >

                                            <span class="av">
                                                <?= htmlspecialchars(
                                                    strtoupper(
                                                        mb_substr(trim($a['nama_siswa']), 0, 1)
                                                    )
                                                ); ?>
                                            </span>

                                            <?= htmlspecialchars($a['nama_siswa']); ?>

                                        </a>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endif; ?>

                        <?php if (count($bulanTersedia) > 0): ?>

                            <div class="pilih-baris">

                                <span class="pilih-label">Bulan</span>

                                <div class="filter-bulan">

                                    <?php if ($bulanLebihLama !== ''): ?>

                                        <a
                                            class="nav-bulan"
                                            href="<?= htmlspecialchars(url_filter($idAnak, $bulanLebihLama)); ?>"
                                            title="Bulan sebelumnya"
                                            aria-label="Bulan sebelumnya"
                                        >
                                            <i class="bi bi-chevron-left"></i>
                                        </a>

                                    <?php else: ?>

                                        <span class="nav-bulan mati" aria-hidden="true">
                                            <i class="bi bi-chevron-left"></i>
                                        </span>

                                    <?php endif; ?>

                                    <!-- PILIH BULAN -->
                                    <select
                                        class="pilih-select"
                                        aria-label="Pilih bulan"
                                        onchange="if(this.value){location.href=this.value;}"
                                    >

                                        <?php foreach (($bulanPerTahun[$tahunDipilih] ?? []) as $ym): ?>

                                            <option
                                                value="<?= htmlspecialchars(url_filter($idAnak, $ym)); ?>"
                                                <?= ($ym === $bulanDipilih) ? 'selected' : ''; ?>
                                            >
                                                <?= htmlspecialchars(
                                                    $daftarNamaBulan[(int) substr($ym, 5, 2)]
                                                ); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <!-- PILIH TAHUN -->
                                    <select
                                        class="pilih-select"
                                        aria-label="Pilih tahun"
                                        onchange="if(this.value){location.href=this.value;}"
                                    >

                                        <?php foreach ($bulanPerTahun as $thn => $daftarYm): ?>

                                            <option
                                                value="<?= htmlspecialchars(url_filter($idAnak, $daftarYm[0])); ?>"
                                                <?= ((string) $thn === $tahunDipilih) ? 'selected' : ''; ?>
                                            >
                                                <?= htmlspecialchars($thn); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <?php if ($bulanLebihBaru !== ''): ?>

                                        <a
                                            class="nav-bulan"
                                            href="<?= htmlspecialchars(url_filter($idAnak, $bulanLebihBaru)); ?>"
                                            title="Bulan berikutnya"
                                            aria-label="Bulan berikutnya"
                                        >
                                            <i class="bi bi-chevron-right"></i>
                                        </a>

                                    <?php else: ?>

                                        <span class="nav-bulan mati" aria-hidden="true">
                                            <i class="bi bi-chevron-right"></i>
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

                <?php if (count($bulanTersedia) === 0): ?>

                    <!-- BELUM ADA LAPORAN -->
                    <div class="empty-state">

                        <div class="icon">📄</div>

                        <div class="judul">
                            Belum ada laporan untuk <?= htmlspecialchars($anak['nama_siswa']); ?>
                        </div>

                        <div class="small">
                            Laporan akan muncul di sini setelah guru mengisinya.
                        </div>

                    </div>

                <?php else: ?>

                    <!-- PROFIL ANAK -->
                    <div class="profil">

                        <div class="profil-top">

                            <div class="profil-avatar">
                                <?= htmlspecialchars($inisial); ?>
                            </div>

                            <div>

                                <div class="profil-nama">
                                    <?= htmlspecialchars($anak['nama_siswa']); ?>
                                </div>

                                <div class="profil-periode">

                                    Laporan
                                    <?= htmlspecialchars(
                                        label_ym($bulanDipilih, $daftarNamaBulan)
                                    ); ?>

                                    <?= $semester !== ''
                                        ? ' &middot; ' . htmlspecialchars($semester)
                                        : ''; ?>

                                </div>

                            </div>

                        </div>

                        <div class="profil-grid">

                            <!-- NIS -->
                            <div class="stat">

                                <span class="stat-ikon">
                                    <i class="bi bi-person-vcard"></i>
                                </span>

                                <div>

                                    <div class="stat-nilai">
                                        <?= htmlspecialchars(
                                            ($anak['nis'] ?? '') !== ''
                                                ? $anak['nis']
                                                : '-'
                                        ); ?>
                                    </div>

                                    <div class="stat-judul">NIS</div>

                                </div>

                            </div>

                            <!-- USIA -->
                            <div class="stat">

                                <span class="stat-ikon">
                                    <i class="bi bi-cake2"></i>
                                </span>

                                <div>

                                    <div class="stat-nilai">
                                        <?= $usia !== ''
                                            ? htmlspecialchars($usia)
                                            : '-'; ?>
                                    </div>

                                    <div class="stat-judul">Usia</div>

                                </div>

                            </div>

                            <!-- BERAT BADAN -->
                            <div class="stat">

                                <span class="stat-ikon">
                                    <i class="bi bi-speedometer2"></i>
                                </span>

                                <div>

                                    <div class="stat-nilai">
                                        <?= $bb !== ''
                                            ? htmlspecialchars($bb) . ' kg'
                                            : '-'; ?>
                                    </div>

                                    <div class="stat-judul">Berat badan</div>

                                </div>

                            </div>

                            <!-- TINGGI BADAN -->
                            <div class="stat">

                                <span class="stat-ikon">
                                    <i class="bi bi-rulers"></i>
                                </span>

                                <div>

                                    <div class="stat-nilai">
                                        <?= $tb !== ''
                                            ? htmlspecialchars($tb) . ' cm'
                                            : '-'; ?>
                                    </div>

                                    <div class="stat-judul">Tinggi badan</div>

                                </div>

                            </div>

                        </div>

                        <!-- RINGKASAN CAPAIAN -->
                        <?php if ($totalCapaian > 0): ?>

                            <div class="ringkas">

                                <div class="ringkas-bar" aria-hidden="true">

                                    <?php foreach ($hitungCapaian as $kode => $jml): ?>

                                        <?php if ($jml === 0) {
                                            continue;
                                        } ?>

                                        <span
                                            style="
                                                width:<?= round(
                                                    $jml / $totalCapaian * 100,
                                                    2
                                                ); ?>%;
                                                background:<?= $infoCapaian[$kode][1]; ?>;
                                            "
                                        ></span>

                                    <?php endforeach; ?>

                                </div>

                                <div class="ringkas-legend">

                                    <?php foreach ($hitungCapaian as $kode => $jml): ?>

                                        <?php if ($jml === 0) {
                                            continue;
                                        } ?>

                                        <span class="ringkas-item">

                                            <i style="background:<?= $infoCapaian[$kode][1]; ?>;"></i>

                                            <?= htmlspecialchars($infoCapaian[$kode][0]); ?>

                                            <b><?= $jml; ?></b>

                                        </span>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- ISI LAPORAN -->
                    <div class="ol-layout">

                        <div>

                            <?php if (count($laporan) === 0): ?>

                                <div class="empty-state">

                                    <div class="icon">📄</div>

                                    <div class="judul">
                                        Belum ada laporan pada bulan ini
                                    </div>

                                </div>

                            <?php else: ?>

                                <div class="aspek-grid">

                                    <?php foreach ($laporan as $row): ?>

                                        <?php

                                        $kunci = strtolower(
                                            trim($row['aspek_perkembangan'])
                                        );

                                        $g = $infoAspek[$kunci] ?? [
                                            (
                                                $kunci !== ''
                                                    ? ucfirst($row['aspek_perkembangan'])
                                                    : 'Aspek tidak tercatat'
                                            ),
                                            'bi-circle',
                                            '#6b7280',
                                            '#f1f3f6',
                                        ];

                                        $cap = $infoCapaian[$row['capaian']] ?? [
                                            'Belum dinilai',
                                            '#6b7280',
                                            0,
                                            ''
                                        ];

                                        $catatan = trim(
                                            (string) $row['catatan_guru']
                                        );

                                        ?>

                                        <div class="aspek-card">

                                            <div class="aspek-top">

                                                <div class="aspek-judul">

                                                    <span
                                                        class="aspek-ikon"
                                                        style="
                                                            background:<?= $g[3]; ?>;
                                                            color:<?= $g[2]; ?>;
                                                        "
                                                    >
                                                        <i class="bi <?= $g[1]; ?>"></i>
                                                    </span>

                                                    <h5>
                                                        <?= htmlspecialchars($g[0]); ?>
                                                    </h5>

                                                </div>

                                                <span
                                                    class="badge-capaian"
                                                    style="
                                                        background:<?= $cap[1]; ?>1a;
                                                        color:<?= $cap[1]; ?>;
                                                    "
                                                >
                                                    <?= htmlspecialchars(
                                                        $row['capaian'] ?: '-'
                                                    ); ?>
                                                </span>

                                            </div>

                                            <!-- INDIKATOR CAPAIAN -->
                                            <div class="level" aria-hidden="true">

                                                <?php for ($n = 1; $n <= 4; $n++): ?>

                                                    <span
                                                        style="<?= $n <= $cap[2]
                                                            ? 'background:' . $cap[1] . ';'
                                                            : ''; ?>"
                                                    ></span>

                                                <?php endfor; ?>

                                            </div>

                                            <div
                                                class="level-ket"
                                                style="color:<?= $cap[1]; ?>;"
                                            >
                                                <?= htmlspecialchars($cap[0]); ?>
                                            </div>

                                            <?php if ($cap[3] !== ''): ?>

                                                <div class="level-pen">
                                                    <?= htmlspecialchars($cap[3]); ?>
                                                </div>

                                            <?php endif; ?>

                                            <!-- CATATAN GURU -->
                                            <div class="catatan">

                                                <div class="catatan-label">
                                                    <i class="bi bi-chat-left-text"></i>
                                                    Catatan guru
                                                </div>

                                                <?php if ($catatan !== ''): ?>

                                                    <div class="catatan-isi">
                                                        <?= htmlspecialchars($catatan); ?>
                                                    </div>

                                                <?php else: ?>

                                                    <div class="catatan-isi kosong">
                                                        Belum ada catatan dari guru.
                                                    </div>

                                                <?php endif; ?>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php endif; ?>

                        </div>

                        <!-- KETERANGAN DAN RIWAYAT -->
                        <aside class="kolom-info">

                            <!-- RIWAYAT BERAT DAN TINGGI -->
                            <?php if (count($riwayat) > 0): ?>

                                <div class="info-card">

                                    <h6>Riwayat berat &amp; tinggi</h6>

                                    <div class="riwayat-row head">
                                        <span>Bulan</span>
                                        <span>BB</span>
                                        <span>TB</span>
                                    </div>

                                    <?php foreach ($riwayat as $h): ?>

                                        <div
                                            class="riwayat-row <?= (
                                                $h['ym'] === $bulanDipilih
                                            ) ? 'aktif' : ''; ?>"
                                        >

                                            <span>
                                                <?= htmlspecialchars(
                                                    substr(
                                                        $daftarNamaBulan[
                                                            (int) substr($h['ym'], 5, 2)
                                                        ],
                                                        0,
                                                        3
                                                    ) . ' ' . substr($h['ym'], 2, 2)
                                                ); ?>
                                            </span>

                                            <span>
                                                <?= angka_rapi($h['bb']) !== ''
                                                    ? htmlspecialchars(
                                                        angka_rapi($h['bb'])
                                                    ) . ' kg'
                                                    : '-'; ?>
                                            </span>

                                            <span>
                                                <?= angka_rapi($h['tb']) !== ''
                                                    ? htmlspecialchars(
                                                        angka_rapi($h['tb'])
                                                    ) . ' cm'
                                                    : '-'; ?>
                                            </span>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php endif; ?>

                            <!-- KETERANGAN CAPAIAN -->
                            <div class="info-card">

                                <h6>Keterangan capaian</h6>

                                <?php foreach ($infoCapaian as $kode => $c): ?>

                                    <div class="info-cap">

                                        <i style="background:<?= $c[1]; ?>;"></i>

                                        <strong><?= $kode; ?></strong>

                                        <span>
                                            <?= htmlspecialchars($c[0]); ?>
                                        </span>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </aside>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </div>
    </div>

</div>

<?php include '../../templates/footer.php'; ?>
