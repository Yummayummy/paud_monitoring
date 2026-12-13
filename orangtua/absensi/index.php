
<?php
/**
 * PORTAL ORANG TUA - HALAMAN ABSENSI ANAK
 * Lokasi: /paud/orangtua/absensi/index.php
 *
 * Isi halaman:
 * 1. Absensi Hari Ini
 * 2. Rekap Bulanan
 * 3. Detail harian satu bulan
 */

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set('Asia/Jakarta');

$id_user = (int) ($_SESSION['id_user'] ?? 0);

$namaBulan = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret',
    '04' => 'April', '05' => 'Mei', '06' => 'Juni',
    '07' => 'Juli', '08' => 'Agustus', '09' => 'September',
    '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];

$namaHari = [
    1 => 'Senin', 'Selasa', 'Rabu', 'Kamis',
    'Jumat', 'Sabtu', 'Minggu'
];

// --------------------------------------------------
// FUNGSI BANTU
// --------------------------------------------------

function kelas_status($status)
{
    $status = strtolower(trim((string) $status));

    return in_array($status, ['hadir', 'izin', 'sakit'], true)
        ? $status : 'alpha';
}

function stat_kosong()
{
    return [
        'hadir' => 0,
        'izin' => 0,
        'sakit' => 0,
        'alpha' => 0,
        'total' => 0
    ];
}

function tambah_stat(&$stat, $status, $jumlah = 1)
{
    $stat[kelas_status($status)] += $jumlah;
    $stat['total'] += $jumlah;
}

function tanggal_indo($tanggal, $namaBulan)
{
    $ts = strtotime($tanggal);

    return date('j', $ts) . ' ' .
        $namaBulan[date('m', $ts)] . ' ' .
        date('Y', $ts);
}

function badge_status($status)
{
    $kelas = kelas_status($status);

    return '<span class="badge-status badge-' .
        $kelas . '">' . ucfirst($kelas) . '</span>';
}

// Sabtu dan Minggu libur
function akhir_pekan($tanggal)
{
    return (int) date('N', strtotime($tanggal)) >= 6;
}

// Menghitung hari efektif Senin-Jumat
function hitung_hari_efektif($awal, $akhir)
{
    if ($akhir < $awal) return 0;

    $jumlah = 0;

    $p = new DatePeriod(
        new DateTime($awal),
        new DateInterval('P1D'),
        (new DateTime($akhir))->modify('+1 day')
    );

    foreach ($p as $d) {
        if ((int) $d->format('N') <= 5) {
            $jumlah++;
        }
    }

    return $jumlah;
}

function ringkasan_teks($stat)
{
    return $stat['total'] . ' hari tercatat · Hadir ' .
        $stat['hadir'] . ' · Izin ' . $stat['izin'] .
        ' · Sakit ' . $stat['sakit'] .
        ' · Alpha ' . $stat['alpha'];
}

// --------------------------------------------------
// TABEL DETAIL BULANAN
// --------------------------------------------------

function tabel_detail(
    $mulai,
    $akhir,
    array $byDate,
    $namaBulan,
    $namaHari,
    $hariIni
) {
    $html = '<div style="overflow-x:auto;"><table>
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Hari</th>
                <th>Status</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>';

    $p = new DatePeriod(
        new DateTime($mulai),
        new DateInterval('P1D'),
        (new DateTime($akhir))->modify('+1 day')
    );

    foreach ($p as $d) {

        $tgl = $d->format('Y-m-d');

        $hari = $namaHari[(int) $d->format('N')];

        $teksTgl = htmlspecialchars(
            tanggal_indo($tgl, $namaBulan)
        );

        if (akhir_pekan($tgl)) {

            $html .= '<tr class="row-libur">
                <td>' . $teksTgl . '</td>
                <td>' . $hari . '</td>
                <td><span class="badge-libur">Libur</span></td>
                <td>Belajar Dirumah</td>
            </tr>';

            continue;
        }

        $r = $byDate[$tgl] ?? null;

        if ($r) {

            $status = badge_status($r['status_kehadiran']);

            $ket = !empty($r['keterangan'])
                ? htmlspecialchars($r['keterangan'])
                : '-';

        } else {

            $status = '<span class="text-muted">-</span>';

            $ket = '<span class="text-muted">' .
                ($tgl > $hariIni ? '-' : 'Belum ada catatan') .
                '</span>';
        }

        $html .= '<tr>
            <td>' . $teksTgl . '</td>
            <td>' . $hari . '</td>
            <td>' . $status . '</td>
            <td>' . $ket . '</td>
        </tr>';
    }

    return $html .
        '</tbody></table></div>' .
        '<div class="catatan-libur">
            Sabtu dan Minggu (merah) libur dan tidak ada pembelajaran.
        </div>';
}

// --------------------------------------------------
// 1. DATA ORANG TUA
// --------------------------------------------------

$stmtOrtu = mysqli_prepare(
    $conn,
    "SELECT * FROM orang_tua WHERE id_user = ?"
);

mysqli_stmt_bind_param($stmtOrtu, "i", $id_user);
mysqli_stmt_execute($stmtOrtu);

$ortu = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtOrtu)
);

mysqli_stmt_close($stmtOrtu);

if (!$ortu) {
    echo "<script>
        alert('Data orang tua tidak ditemukan untuk akun ini!');
        window.location='../dashboard.php';
    </script>";
    exit;
}

$id_ortu = (int) $ortu['id_ortu'];

// --------------------------------------------------
// 2. DATA ANAK
// --------------------------------------------------

$stmtAnak = mysqli_prepare(
    $conn,
    "SELECT id_siswa, nama_siswa
     FROM siswa
     WHERE id_ortu = ?
     ORDER BY nama_siswa"
);

mysqli_stmt_bind_param($stmtAnak, "i", $id_ortu);
mysqli_stmt_execute($stmtAnak);

$daftarAnak = mysqli_fetch_all(
    mysqli_stmt_get_result($stmtAnak),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmtAnak);

if (count($daftarAnak) === 0) {
    echo "<script>
        alert('Belum ada data anak yang terhubung dengan akun Anda!');
        window.location='../dashboard.php';
    </script>";
    exit;
}

// --------------------------------------------------
// 3. ANAK YANG DIPILIH
// --------------------------------------------------

$id_siswa_dipilih = (int) $daftarAnak[0]['id_siswa'];

$nama_anak_dipilih = $daftarAnak[0]['nama_siswa'];

if (isset($_GET['id_siswa'])) {

    $idCek = (int) $_GET['id_siswa'];

    foreach ($daftarAnak as $anak) {

        if ((int) $anak['id_siswa'] === $idCek) {

            $id_siswa_dipilih = $idCek;

            $nama_anak_dipilih = $anak['nama_siswa'];

            break;
        }
    }
}

// --------------------------------------------------
// 4. ABSENSI HARI INI
// --------------------------------------------------

$hariIni = date('Y-m-d');

$st = mysqli_prepare($conn, "
    SELECT status_kehadiran, keterangan
    FROM absensi
    WHERE id_siswa = ? AND tanggal = ?
    LIMIT 1
");

mysqli_stmt_bind_param(
    $st,
    "is",
    $id_siswa_dipilih,
    $hariIni
);

mysqli_stmt_execute($st);

$absenHariIni = mysqli_fetch_assoc(
    mysqli_stmt_get_result($st)
);

mysqli_stmt_close($st);

$statusHariIni = $absenHariIni
    ? kelas_status($absenHariIni['status_kehadiran'])
    : null;

// --------------------------------------------------
// 5. BULAN DAN TAHUN YANG DIPILIH
// --------------------------------------------------

$bln = $_GET['bln'] ?? '';
$thn = $_GET['thn'] ?? '';

if (!isset($namaBulan[$bln]) || !preg_match('/^\d{4}$/', $thn)) {

    $st = mysqli_prepare(
        $conn,
        "SELECT MAX(tanggal) AS terakhir
         FROM absensi
         WHERE id_siswa = ?"
    );

    mysqli_stmt_bind_param($st, "i", $id_siswa_dipilih);

    mysqli_stmt_execute($st);

    $terakhir = mysqli_fetch_assoc(
        mysqli_stmt_get_result($st)
    )['terakhir'] ?? null;

    mysqli_stmt_close($st);

    $bln = $terakhir
        ? date('m', strtotime($terakhir))
        : date('m');

    $thn = $terakhir
        ? date('Y', strtotime($terakhir))
        : date('Y');
}

// Rentang tahun yang dapat dipilih

$st = mysqli_prepare(
    $conn,
    "SELECT MIN(tanggal) AS pertama
     FROM absensi
     WHERE id_siswa = ?"
);

mysqli_stmt_bind_param($st, "i", $id_siswa_dipilih);

mysqli_stmt_execute($st);

$pertama = mysqli_fetch_assoc(
    mysqli_stmt_get_result($st)
)['pertama'] ?? null;

mysqli_stmt_close($st);

$tahunSekarang = (int) date('Y');

$tahunMin = min(
    $pertama
        ? (int) date('Y', strtotime($pertama))
        : $tahunSekarang,
    (int) $thn
);

$tahunMax = max($tahunSekarang, (int) $thn);

$bulanInput = $thn . '-' . $bln;

$tanggalAwal = $bulanInput . '-01';

$tanggalAkhir = date('Y-m-t', strtotime($tanggalAwal));

$labelBulan = $namaBulan[$bln] . ' ' . $thn;

// --------------------------------------------------
// 6. DATA ABSENSI BULAN YANG DIPILIH
// --------------------------------------------------

$stmtDetail = mysqli_prepare($conn, "
    SELECT tanggal, status_kehadiran, keterangan
    FROM absensi
    WHERE id_siswa = ? AND tanggal BETWEEN ? AND ?
    ORDER BY tanggal ASC
");

mysqli_stmt_bind_param(
    $stmtDetail,
    "iss",
    $id_siswa_dipilih,
    $tanggalAwal,
    $tanggalAkhir
);

mysqli_stmt_execute($stmtDetail);

$rows = mysqli_fetch_all(
    mysqli_stmt_get_result($stmtDetail),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmtDetail);

// Absensi berdasarkan tanggal

$rowsByDate = [];

foreach ($rows as $r) {
    $rowsByDate[$r['tanggal']] = $r;
}

// --------------------------------------------------
// 7. HITUNG REKAP BULANAN
// --------------------------------------------------

$statBulan = stat_kosong();

foreach ($rows as $r) {

    // Sabtu dan Minggu tidak dihitung
    if (akhir_pekan($r['tanggal'])) {
        continue;
    }

    tambah_stat(
        $statBulan,
        $r['status_kehadiran']
    );
}

// Menghitung hari efektif

$akhirHitung = $absenHariIni
    ? $hariIni
    : date('Y-m-d', strtotime('-1 day'));

$akhirHitung = min($tanggalAkhir, $akhirHitung);

$hariEfektif = hitung_hari_efektif(
    $tanggalAwal,
    $akhirHitung
);

// Persentase kehadiran

$pBulan = $hariEfektif > 0
    ? min(
        100,
        (int) round(
            $statBulan['hadir'] / $hariEfektif * 100
        )
    )
    : 0;

include '../../templates/header.php';
?>

<style>

.content{
    background:#f5f6fa;
    min-height:100vh;
    padding:25px 30px;
    min-width:0;
    overflow-x:hidden;
}

.page-header{ margin-bottom:20px; }

.page-header h2{
    margin:4px 0 0 0;
    font-weight:700;
    color:#1e2129;
}

.page-header p{
    margin:0;
    color:#8a92a6;
    font-size:14px;
}

/* Judul rekap */

.rekap-head{
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap:12px;
    margin:0 0 12px 0;
}

.rekap-head h3{
    margin:0;
    font-size:17px;
    font-weight:700;
    color:#1e2129;
}

.rekap-head span{
    font-size:13px;
    color:#6b7280;
}

.filter-inline{
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    align-items:center;
}

.filter-inline select{
    padding:8px 12px;
    border:1px solid #d1d5db;
    border-radius:8px;
    font-size:14px;
    background:#fff;
}

.btn-search{
    background-color:#2563eb;
    color:#fff;
    border:none;
    padding:9px 20px;
    border-radius:8px;
    font-size:14px;
    font-weight:600;
    cursor:pointer;
}

.btn-search:hover{
    background-color:#1d4ed8;
}

/* Judul seksi */

.seksi{
    margin-bottom:28px;
}

.section-title{
    display:flex;
    justify-content:space-between;
    align-items:baseline;
    flex-wrap:wrap;
    gap:6px;
    margin:0 0 12px 0;
}

.section-title h3{
    margin:0;
    font-size:17px;
    font-weight:700;
    color:#1e2129;
}

.section-title span{
    font-size:13px;
    color:#6b7280;
}

/* Absensi hari ini */

.today-cards{
    display:grid;
    grid-template-columns:repeat(auto-fit, minmax(140px, 1fr));
    gap:14px;
    margin-bottom:12px;
}

.today-box{
    background:#fff;
    border-radius:14px;
    padding:16px 20px;
    box-shadow:0 1px 3px rgba(0,0,0,0.06);
    border-left:5px solid #e5e7eb;
    opacity:.55;
}

.today-box h4{
    margin:0 0 6px 0;
    font-size:13px;
    font-weight:600;
    color:#6b7280;
}

.today-box .tanda{
    font-size:30px;
    font-weight:700;
    line-height:1;
    color:#9ca3af;
}

.today-box small{
    display:block;
    margin-top:6px;
    font-size:12px;
    color:#6b7280;
    min-height:16px;
}

.today-box.aktif{ opacity:1; }

.today-box.aktif .tanda{
    color:inherit;
}

.today-box.t-hadir.aktif{
    border-left-color:#2563eb;
    background:#eff6ff;
    color:#2563eb;
}

.today-box.t-izin.aktif{
    border-left-color:#16a34a;
    background:#f0fdf4;
    color:#16a34a;
}

.today-box.t-sakit.aktif{
    border-left-color:#f59e0b;
    background:#fffbeb;
    color:#d97706;
}

.today-box.t-alpha.aktif{
    border-left-color:#dc2626;
    background:#fef2f2;
    color:#dc2626;
}

.today-info{
    background:#fff;
    border-radius:14px;
    padding:14px 20px;
    box-shadow:0 1px 3px rgba(0,0,0,0.06);
    font-size:14px;
    color:#374151;
}

/* Panel dan tabel */

.panel{
    background:#fff;
    border-radius:14px;
    overflow:hidden;
    box-shadow:0 1px 3px rgba(0,0,0,0.06);
    scroll-margin-top:20px;
}

.content table{
    width:100%;
    border-collapse:collapse;
}

.content thead th{
    text-align:left;
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:0.03em;
    color:#6b7280;
    padding:12px 18px;
    border-bottom:1px solid #e5e7eb;
    white-space:nowrap;
}

.content tbody td,
.content tfoot td{
    padding:13px 18px;
    border-bottom:1px solid #f1f5f9;
    font-size:14px;
    vertical-align:middle;
}

.content tbody tr:last-child td{
    border-bottom:none;
}

.content tbody tr.baris-aktif td{
    background:#eff6ff;
}

.content tfoot td{
    background:#f9fafb;
    font-weight:700;
    border-top:1px solid #e5e7eb;
    border-bottom:none;
}

.num{ text-align:center; }

.content thead th.num{
    text-align:center;
}

.mini-bar{
    background:#e5e7eb;
    border-radius:999px;
    height:7px;
    width:90px;
    overflow:hidden;
    display:inline-block;
    vertical-align:middle;
    margin-right:8px;
}

.mini-bar > div{
    background:#2563eb;
    height:100%;
}

.link-detail{
    background:none;
    border:none;
    padding:0;
    font-family:inherit;
    cursor:pointer;
    color:#2563eb;
    text-decoration:none;
    font-weight:600;
    font-size:13px;
    white-space:nowrap;
}

.link-detail:hover{
    text-decoration:underline;
}

/* Popup detail */

.modal-overlay{
    position:fixed;
    inset:0;
    background:rgba(17,24,39,0.55);
    display:flex;
    align-items:center;
    justify-content:center;
    padding:20px;
    z-index:2000;
}

.modal-overlay[hidden]{
    display:none;
}

.modal-box{
    background:#fff;
    border-radius:16px;
    width:100%;
    max-width:680px;
    max-height:85vh;
    display:flex;
    flex-direction:column;
    box-shadow:0 20px 40px rgba(0,0,0,0.25);
    overflow:hidden;
}

.modal-head{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:12px;
    padding:18px 22px;
    border-bottom:1px solid #e5e7eb;
}

.modal-head h3{
    margin:0 0 4px 0;
    font-size:18px;
    font-weight:700;
    color:#1e2129;
}

.modal-head small{
    color:#6b7280;
    font-size:13px;
}

.modal-close{
    border:none;
    background:#f3f4f6;
    color:#374151;
    width:34px;
    height:34px;
    border-radius:8px;
    font-size:22px;
    line-height:1;
    cursor:pointer;
    flex-shrink:0;
}

.modal-close:hover{
    background:#e5e7eb;
}

.modal-body{
    overflow-y:auto;
}

.badge-status{
    display:inline-block;
    color:#fff;
    font-size:12px;
    font-weight:700;
    padding:5px 14px;
    border-radius:999px;
}

.badge-hadir{ background:#2563eb; }
.badge-izin{ background:#16a34a; }
.badge-sakit{ background:#f59e0b; }
.badge-alpha{ background:#dc2626; }

/* Sabtu dan Minggu */

.content tbody tr.row-libur td{
    background:#fef2f2;
    color:#b91c1c;
    font-weight:600;
}

.badge-libur{
    display:inline-block;
    background:#dc2626;
    color:#fff;
    font-size:12px;
    font-weight:700;
    padding:5px 14px;
    border-radius:999px;
}

.catatan-libur{
    padding:10px 22px 14px;
    font-size:12px;
    color:#b91c1c;
    border-top:1px solid #f1f5f9;
}

.empty-state{
    padding:36px 22px;
    text-align:center;
    color:#9ca3af;
    font-size:14px;
}

@media(max-width:600px){
    .content{
        padding:18px 14px;
    }
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_orang_tua.php'; ?>

<div class="content flex-grow-1">

    <div class="page-header">
        <p>Absensi</p>
        <h2>Rekap Kehadiran <?= htmlspecialchars($nama_anak_dipilih) ?></h2>
    </div>

    <!-- ABSENSI HARI INI -->

    <div class="seksi">

        <div class="section-title">
            <h3>Absensi Hari Ini</h3>

            <span>
                <?= $namaHari[(int) date('N')] . ', ' .
                    htmlspecialchars(tanggal_indo($hariIni, $namaBulan)) ?>
            </span>
        </div>

        <div class="today-cards">

            <?php foreach (
                [
                    'hadir' => 'Hadir',
                    'izin' => 'Izin',
                    'sakit' => 'Sakit',
                    'alpha' => 'Alpha'
                ] as $kode => $label
            ):

                $aktif = ($statusHariIni === $kode);

            ?>

                <div class="today-box t-<?= $kode ?> <?= $aktif ? 'aktif' : '' ?>">

                    <h4><?= $label ?></h4>

                    <div class="tanda">
                        <?= $aktif ? '&#10003;' : '&ndash;' ?>
                    </div>

                    <small>
                        <?= $aktif ? 'Hari ini' : '' ?>
                    </small>

                </div>

            <?php endforeach; ?>

        </div>

        <div class="today-info">

            <?php if (!$absenHariIni): ?>

                Belum ada catatan absensi untuk
                <?= htmlspecialchars($nama_anak_dipilih) ?> hari ini.

            <?php elseif (!empty($absenHariIni['keterangan'])): ?>

                <strong>Keterangan:</strong>
                <?= htmlspecialchars($absenHariIni['keterangan']) ?>

            <?php else: ?>

                Tidak ada keterangan tambahan.

            <?php endif; ?>

        </div>

    </div>

    <!-- REKAP BULANAN -->

    <div class="seksi">

        <div class="section-title">

            <h3>Rekap Bulan <?= htmlspecialchars($labelBulan) ?></h3>

            <span>
                Persentase = jumlah hadir ÷ hari efektif (Senin–Jumat).
                Sabtu dan Minggu tidak ada pembelajaran.
            </span>

        </div>

        <!-- FILTER BULAN DAN TAHUN -->

        <div class="rekap-head">

            <div class="filter-inline">

                <form method="GET" class="filter-inline">

                    <?php if (count($daftarAnak) > 1): ?>

                        <select name="id_siswa" aria-label="Nama Anak">

                            <?php foreach ($daftarAnak as $anak): ?>

                                <option
                                    value="<?= (int) $anak['id_siswa'] ?>"
                                    <?= ((int) $anak['id_siswa'] === $id_siswa_dipilih) ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($anak['nama_siswa']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    <?php else: ?>

                        <input
                            type="hidden"
                            name="id_siswa"
                            value="<?= $id_siswa_dipilih ?>"
                        >

                    <?php endif; ?>

                    <select name="bln" aria-label="Bulan">

                        <?php foreach ($namaBulan as $kode => $nama): ?>

                            <option
                                value="<?= $kode ?>"
                                <?= (string) $kode === (string) $bln ? 'selected' : '' ?>
                            >
                                <?= $nama ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <select name="thn" aria-label="Tahun">

                        <?php for ($y = $tahunMax; $y >= $tahunMin; $y--): ?>

                            <option
                                value="<?= $y ?>"
                                <?= (string) $y === $thn ? 'selected' : '' ?>
                            >
                                <?= $y ?>
                            </option>

                        <?php endfor; ?>

                    </select>

                    <button type="submit" class="btn-search">
                        Cari Rekap
                    </button>

                </form>

                <a
                    href="cetak_pdf.php?id_siswa=<?= $id_siswa_dipilih ?>&bln=<?= urlencode($bln) ?>&thn=<?= urlencode($thn) ?>"
                    class="btn-search"
                    style="background:#16a34a; text-decoration:none;"
                    target="_blank"
                >
                    Unduh PDF
                </a>

                <a
                    href="laporan_semester.php?id_siswa=<?= (int)$id_siswa_dipilih ?>"
                    class="btn-search"
                    style="background:#2563eb; text-decoration:none;"
                >
                    Rekap Semester
                </a>

            </div>

        </div>

        <!-- TABEL REKAP BULANAN -->

        <div class="panel">

            <div style="overflow-x:auto;">

                <table>

                    <thead>
                        <tr>
                            <th>Bulan</th>
                            <th class="num">Hari Efektif</th>
                            <th class="num">Total</th>
                            <th class="num">Hadir</th>
                            <th class="num">Izin</th>
                            <th class="num">Sakit</th>
                            <th class="num">Alpha</th>
                            <th>Persentase</th>
                            <th></th>
                        </tr>
                    </thead>

                    <tbody>

                        <tr>

                            <td>
                                <?= htmlspecialchars($labelBulan) ?>
                            </td>

                            <td class="num">
                                <?= $hariEfektif ?>
                            </td>

                            <td class="num">
                                <?= $statBulan['total'] ?>
                            </td>

                            <td class="num">
                                <?= $statBulan['hadir'] ?>
                            </td>

                            <td class="num">
                                <?= $statBulan['izin'] ?>
                            </td>

                            <td class="num">
                                <?= $statBulan['sakit'] ?>
                            </td>

                            <td class="num">
                                <?= $statBulan['alpha'] ?>
                            </td>

                            <td>

                                <?php if ($hariEfektif > 0): ?>

                                    <span class="mini-bar">
                                        <div style="width:<?= $pBulan ?>%"></div>
                                    </span>

                                    <?= $pBulan ?>%

                                <?php else: ?>

                                    <span class="text-muted">-</span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <button
                                    type="button"
                                    class="link-detail"
                                    data-target="detail-bulan"
                                    data-judul="<?= htmlspecialchars('Detail Bulan ' . $labelBulan) ?>"
                                    data-ringkasan="<?= htmlspecialchars(ringkasan_teks($statBulan)) ?>"
                                >
                                    Lihat detail
                                </button>

                            </td>

                        </tr>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- DETAIL BULAN (DISEMBUNYIKAN) -->

    <div hidden>

        <div id="detail-bulan">

            <?= tabel_detail(
                $tanggalAwal,
                $tanggalAkhir,
                $rowsByDate,
                $namaBulan,
                $namaHari,
                $hariIni
            ) ?>

        </div>

    </div>

    <!-- POPUP DETAIL -->

    <div class="modal-overlay" id="modalDetail" hidden>

        <div
            class="modal-box"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modalDetailJudul"
        >

            <div class="modal-head">

                <div>

                    <h3 id="modalDetailJudul"></h3>

                    <small id="modalDetailSub"></small>

                </div>

                <button
                    type="button"
                    class="modal-close"
                    id="modalDetailTutup"
                    aria-label="Tutup"
                >
                    &times;
                </button>

            </div>

            <div class="modal-body" id="modalDetailIsi"></div>

        </div>

    </div>

</div>

</div>

<script>

(function () {

    var modal = document.getElementById('modalDetail');

    var judul = document.getElementById('modalDetailJudul');

    var sub = document.getElementById('modalDetailSub');

    var isi = document.getElementById('modalDetailIsi');

    function tutup() {

        modal.hidden = true;

        document.body.style.overflow = '';

    }

    document.querySelectorAll('.link-detail[data-target]').forEach(function (btn) {

        btn.addEventListener('click', function () {

            var sumber = document.getElementById(
                btn.getAttribute('data-target')
            );

            judul.textContent = btn.getAttribute('data-judul') || '';

            sub.textContent = btn.getAttribute('data-ringkasan') || '';

            isi.innerHTML = sumber ? sumber.innerHTML : '';

            modal.hidden = false;

            document.body.style.overflow = 'hidden';

        });

    });

    document.getElementById('modalDetailTutup')
        .addEventListener('click', tutup);

    modal.addEventListener('click', function (e) {

        if (e.target === modal) {
            tutup();
        }

    });

    document.addEventListener('keydown', function (e) {

        if (e.key === 'Escape' && !modal.hidden) {
            tutup();
        }

    });

})();

</script>

<?php include '../../templates/footer.php'; ?>
