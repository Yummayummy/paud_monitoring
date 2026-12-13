<?php
/**
 * ========================================================================
 * PORTAL GURU - JURNAL HARIAN + MONITORING (UI REVISI)
 * ========================================================================
 * - Guru hanya melihat jurnal berstatus terkirim
 * - Guru tidak dapat melihat jurnal draft
 * - Monitoring hanya menampilkan Sudah Mengirim / Belum Mengirim / Libur
 * - Tidak ada fitur edit / hapus
 */

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Pastikan guru sudah login
if (!isset($_SESSION['id_user'])) {
    echo "<script>
        alert('Anda harus login terlebih dahulu!');
        window.location='../../login.php';
    </script>";
    exit;
}

$id_user = (int) $_SESSION['id_user'];

// Validasi akun guru
$stmtGuru = mysqli_prepare($conn, "
    SELECT id_user
    FROM guru
    WHERE id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmtGuru, "i", $id_user);
mysqli_stmt_execute($stmtGuru);

$guru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtGuru));
mysqli_stmt_close($stmtGuru);

if (!$guru) {
    echo "<script>
        alert('Data guru tidak ditemukan!');
        window.location='../dashboard.php';
    </script>";
    exit;
}

// ======================================================
// DAFTAR SISWA UNTUK FILTER
// ======================================================

$resultSiswa = mysqli_query($conn, "
    SELECT id_siswa, nama_siswa
    FROM siswa
    ORDER BY nama_siswa
");

$daftarSiswa = [];

while ($row = mysqli_fetch_assoc($resultSiswa)) {
    $daftarSiswa[] = $row;
}

// Filter siswa
$id_siswa_dipilih = 0;
$nama_siswa_dipilih = 'Semua Siswa';

if (isset($_GET['id_siswa'])) {
    $idCek = (int) $_GET['id_siswa'];

    foreach ($daftarSiswa as $siswa) {
        if ((int) $siswa['id_siswa'] === $idCek) {
            $id_siswa_dipilih = $idCek;
            $nama_siswa_dipilih = $siswa['nama_siswa'];
            break;
        }
    }
}

// ======================================================
// FILTER BULAN JURNAL
// ======================================================

$bulanInput = isset($_GET['bulan']) && $_GET['bulan'] !== ''
    ? $_GET['bulan']
    : date('Y-m');

if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulanInput)) {
    $bulanInput = date('Y-m');
}

list($tahunDipilih, $bulanDipilih) = explode('-', $bulanInput);

$tanggalAwal = $bulanInput . '-01';
$tanggalAkhir = date('Y-m-t', strtotime($tanggalAwal));

$daftarNamaBulan = [
    '01' => 'Januari',
    '02' => 'Februari',
    '03' => 'Maret',
    '04' => 'April',
    '05' => 'Mei',
    '06' => 'Juni',
    '07' => 'Juli',
    '08' => 'Agustus',
    '09' => 'September',
    '10' => 'Oktober',
    '11' => 'November',
    '12' => 'Desember',
];

$labelBulan = $daftarNamaBulan[$bulanDipilih] . ' ' . $tahunDipilih;

// ======================================================
// AMBIL JURNAL TERKIRIM
// ======================================================

$sql = "
    SELECT
        j.id_jurnal,
        j.tanggal,
        j.kegiatan_belajar,
        j.jam_tidur,
        j.jam_bangun,
        j.ibadah,
        j.catatan_ortu,
        j.status_puasa,
        j.baca_quran,
        j.catatan_ramadan,
        j.sahur,
        j.tarawih,
        j.waktu_kirim,
        s.nama_siswa
    FROM jurnal_harian j
    INNER JOIN siswa s ON s.id_siswa = j.id_siswa
    WHERE j.status = 'terkirim'
      AND j.tanggal BETWEEN ? AND ?
";

if ($id_siswa_dipilih > 0) {
    $sql .= "
        AND j.id_siswa = ?
        ORDER BY j.tanggal DESC, s.nama_siswa
    ";

    $stmtJurnal = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param(
        $stmtJurnal,
        "ssi",
        $tanggalAwal,
        $tanggalAkhir,
        $id_siswa_dipilih
    );
} else {
    $sql .= " ORDER BY j.tanggal DESC, s.nama_siswa";

    $stmtJurnal = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param(
        $stmtJurnal,
        "ss",
        $tanggalAwal,
        $tanggalAkhir
    );
}

mysqli_stmt_execute($stmtJurnal);
$resultJurnal = mysqli_stmt_get_result($stmtJurnal);

$totalEntri = mysqli_num_rows($resultJurnal);

// ======================================================
// MONITORING PENGIRIMAN JURNAL
// ======================================================

$tanggalMonitoring = $_GET['tanggal_monitoring'] ?? date('Y-m-d');

$cekTanggal = DateTime::createFromFormat('!Y-m-d', $tanggalMonitoring);

if (
    !$cekTanggal ||
    $cekTanggal->format('Y-m-d') !== $tanggalMonitoring
) {
    $tanggalMonitoring = date('Y-m-d');
}

$nomorHari = (int) date('N', strtotime($tanggalMonitoring));
$hariLibur = ($nomorHari >= 6);

// Draft dan tidak adanya jurnal sama-sama dianggap Belum Mengirim.
$sqlMonitoring = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        o.nama_ortu,
        j.id_jurnal,
        j.status,
        j.waktu_kirim
    FROM siswa s
    LEFT JOIN orang_tua o
        ON s.id_ortu = o.id_ortu
    LEFT JOIN jurnal_harian j
        ON s.id_siswa = j.id_siswa
        AND j.tanggal = ?
        AND j.status = 'terkirim'
    WHERE s.status_siswa = 'Aktif'
";

if ($id_siswa_dipilih > 0) {
    $sqlMonitoring .= " AND s.id_siswa = ?";
}

$sqlMonitoring .= " ORDER BY s.nama_siswa ASC";

$stmtMonitoring = mysqli_prepare($conn, $sqlMonitoring);

if ($id_siswa_dipilih > 0) {
    mysqli_stmt_bind_param(
        $stmtMonitoring,
        "si",
        $tanggalMonitoring,
        $id_siswa_dipilih
    );
} else {
    mysqli_stmt_bind_param(
        $stmtMonitoring,
        "s",
        $tanggalMonitoring
    );
}

mysqli_stmt_execute($stmtMonitoring);

$resultMonitoring = mysqli_stmt_get_result($stmtMonitoring);

$dataMonitoring = [];

$totalMonitoringTerkirim = 0;
$totalMonitoringBelum = 0;
$totalMonitoringLibur = 0;

while ($data = mysqli_fetch_assoc($resultMonitoring)) {

    if (!empty($data['id_jurnal'])) {
        $statusMonitoring = 'Sudah Mengirim';
        $totalMonitoringTerkirim++;

    } elseif ($hariLibur) {
        $statusMonitoring = 'Libur';
        $totalMonitoringLibur++;

    } else {
        $statusMonitoring = 'Belum Mengirim';
        $totalMonitoringBelum++;
    }

    $data['status_monitoring'] = $statusMonitoring;

    $dataMonitoring[] = $data;
}

$totalMonitoringSiswa = count($dataMonitoring);

mysqli_stmt_close($stmtMonitoring);

// Persentase pengiriman (untuk progress bar)
$persenTerkirim = $totalMonitoringSiswa > 0
    ? (int) round(($totalMonitoringTerkirim / $totalMonitoringSiswa) * 100)
    : 0;

$namaHariMonitoring = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu',
];

$labelTanggalMonitoring =
    $namaHariMonitoring[$nomorHari] . ', ' .
    date('d-m-Y', strtotime($tanggalMonitoring));

// ======================================================
// FUNGSI FORMAT
// ======================================================

function format_jam($jam)
{
    if (empty($jam) || $jam === '00:00:00') {
        return '-';
    }

    return date('H:i', strtotime($jam));
}

function format_status_puasa($status)
{
    $label = [
        'berpuasa' => 'Berpuasa',
        'belajar_berpuasa' => 'Belajar Berpuasa',
        'tidak_berpuasa' => 'Tidak Berpuasa',
    ];

    return $label[$status] ?? '-';
}

function format_sahur($status)
{
    $label = [
        'ya' => 'Sahur',
        'tidak' => 'Tidak Sahur',
    ];

    return $label[$status] ?? '-';
}

function format_tarawih($status)
{
    $label = [
        'masjid' => 'Di Masjid',
        'rumah' => 'Di Rumah',
        'tidak' => 'Tidak Tarawih',
    ];

    return $label[$status] ?? '-';
}

function format_waktu_kirim($waktu, $dengan_tanggal = true)
{
    if (empty($waktu) || strpos($waktu, '0000-00-00') === 0) {
        return '-';
    }

    $ts = strtotime($waktu);

    return $dengan_tanggal
        ? date('d M Y, H:i', $ts) . ' WIB'
        : date('H:i', $ts) . ' WIB';
}

function inisial_nama($nama)
{
    $kata = preg_split('/\s+/', trim((string) $nama));
    $hasil = '';

    foreach (array_slice($kata, 0, 2) as $k) {
        $hasil .= mb_strtoupper(mb_substr($k, 0, 1));
    }

    return $hasil !== '' ? $hasil : '?';
}

include '../../templates/header.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
.jh {
    --ink: #0f2342;
    --muted: #5b6b85;
    --line: #dbe4f1;
    --bg: #f2f6fc;
    --surface: #ffffff;
    --primary: #2563eb;
    --primary-dark: #1e40af;
    --primary-soft: #e3ecff;
    --ok: #15803d;
    --ok-soft: #dcfce7;
    --bad: #b91c1c;
    --bad-soft: #fee2e2;
    --rest: #475569;
    --rest-soft: #e8edf2;
    --gold: #b45309;
    --gold-soft: #fef3c7;

    background: var(--bg);
    min-height: 100vh;
    padding: 28px 32px 48px;
    min-width: 0;
    overflow-x: hidden;
    color: var(--ink);
    font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
}

.jh *, .jh *::before, .jh *::after { box-sizing: border-box; }

.jh-wrap { max-width: 1180px; margin: 0 auto; }

/* ---------- HEADER SEDERHANA ---------- */
.jh-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.jh-head h2 {
    margin: 0 0 4px;
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.2;
    color: var(--ink);
}

.jh-head p {
    margin: 0;
    font-size: 14px;
    color: var(--muted);
}

.jh-head-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.jh-pill {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 7px 12px;
    font-size: 13px;
    color: var(--muted);
}

.jh-pill b {
    color: var(--ink);
    font-weight: 700;
}

/* ---------- FILTER ---------- */
.jh-filter {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 16px 20px;
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    align-items: flex-end;
    margin-bottom: 18px;
}

.jh-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    flex: 1 1 200px;
}

.jh-field label {
    font-size: 13px;
    font-weight: 600;
    color: var(--ink);
}

.jh-field select,
.jh-field input {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #c7d3e6;
    border-radius: 10px;
    font: inherit;
    font-size: 14px;
    background: #fbfcff;
    color: var(--ink);
}

.jh-field select:focus,
.jh-field input:focus {
    outline: 3px solid rgba(37,99,235,.25);
    border-color: var(--primary);
}

.jh-btn {
    background: var(--primary);
    color: #fff;
    border: 0;
    padding: 11px 22px;
    border-radius: 10px;
    font: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: background .15s;
}

.jh-btn:hover { background: var(--primary-dark); }
.jh-btn:focus-visible { outline: 3px solid rgba(37,99,235,.35); outline-offset: 2px; }

/* ---------- SECTION ---------- */
.jh-section { margin-top: 34px; }

.jh-section-head { margin-bottom: 14px; }

.jh-section-head h3 {
    margin: 0 0 4px;
    font-size: 19px;
    font-weight: 800;
    letter-spacing: -0.01em;
}

.jh-section-head p {
    margin: 0;
    font-size: 14px;
    color: var(--muted);
}

/* ---------- MONITORING ---------- */
.jh-mon-grid {
    display: grid;
    grid-template-columns: 1.1fr 1fr 1fr 1fr;
    gap: 14px;
    margin-bottom: 16px;
}

.jh-stat {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 16px;
    padding: 18px 20px;
}

.jh-stat span {
    display: block;
    font-size: 13px;
    color: var(--muted);
    font-weight: 500;
}

.jh-stat strong {
    display: block;
    font-size: 30px;
    font-weight: 800;
    margin-top: 6px;
    line-height: 1.1;
}

.jh-stat.ok strong { color: var(--ok); }
.jh-stat.bad strong { color: var(--bad); }
.jh-stat.rest strong { color: var(--rest); }

.jh-progress-card {
    background: var(--ink);
    color: #fff;
    border-radius: 16px;
    padding: 18px 20px;
}

.jh-progress-card span { font-size: 13px; opacity: .75; }

.jh-progress-card strong {
    display: block;
    font-size: 30px;
    font-weight: 800;
    margin: 6px 0 12px;
    line-height: 1.1;
}

.jh-bar {
    height: 8px;
    background: rgba(255,255,255,.18);
    border-radius: 99px;
    overflow: hidden;
}

.jh-bar i {
    display: block;
    height: 100%;
    background: #93c5fd;
    border-radius: 99px;
}

.jh-date-note {
    display: flex;
    align-items: center;
    gap: 10px;
    background: var(--primary-soft);
    color: var(--primary-dark);
    border-radius: 12px;
    padding: 12px 16px;
    font-size: 14px;
    margin-bottom: 16px;
}

.jh-date-note.libur {
    background: var(--rest-soft);
    color: var(--rest);
}

.jh-panel {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 16px;
    overflow: hidden;
}

.jh-panel-head {
    padding: 16px 20px;
    border-bottom: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}

.jh-panel-head h4 { margin: 0; font-size: 15px; font-weight: 700; }
.jh-panel-head p { margin: 0; font-size: 13px; color: var(--muted); }

.jh-scroll { overflow-x: auto; }

.jh-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 560px;
}

.jh-table th {
    background: #f5f8fd;
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
    text-align: left;
    padding: 12px 20px;
    white-space: nowrap;
}

.jh-table td {
    padding: 13px 20px;
    border-top: 1px solid #ebf0f8;
    font-size: 14px;
    vertical-align: middle;
}

.jh-table tbody tr:hover { background: #f9fbff; }

.jh-person {
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 600;
}

.jh-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: var(--primary-soft);
    color: var(--primary-dark);
    font-size: 13px;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 36px;
}

.jh-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 5px 12px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.jh-badge::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

.jh-badge.ok { background: var(--ok-soft); color: var(--ok); }
.jh-badge.bad { background: var(--bad-soft); color: var(--bad); }
.jh-badge.rest { background: var(--rest-soft); color: var(--rest); }

.jh-empty {
    padding: 44px 22px;
    text-align: center;
    color: var(--muted);
    font-size: 14px;
}

/* ---------- DAFTAR JURNAL ---------- */
.jh-list { display: grid; gap: 14px; }

.jh-entry {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 16px;
    display: grid;
    grid-template-columns: 96px 1fr;
    overflow: hidden;
}

.jh-date {
    background: var(--primary-soft);
    color: var(--primary-dark);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 16px 8px;
    text-align: center;
}

.jh-date b { font-size: 30px; font-weight: 800; line-height: 1; }
.jh-date span { font-size: 13px; font-weight: 600; margin-top: 4px; }
.jh-date small { font-size: 12px; opacity: .8; }

.jh-entry-body { padding: 18px 22px; min-width: 0; }

.jh-entry-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.jh-entry-top .jh-person { font-size: 16px; }

.jh-tags { display: flex; gap: 8px; flex-wrap: wrap; }

.jh-tag {
    display: inline-block;
    padding: 4px 11px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 600;
}

.jh-tag.ibadah { background: var(--ok-soft); color: var(--ok); }
.jh-tag.puasa { background: var(--gold-soft); color: var(--gold); }

.jh-times {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.jh-time {
    background: #f5f8fd;
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 8px 14px;
    font-size: 13px;
    color: var(--muted);
}

.jh-time b {
    display: block;
    color: var(--ink);
    font-size: 16px;
    font-weight: 700;
}

.jh-notes {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 24px;
}

.jh-note.full { grid-column: 1 / -1; }

.jh-note h5 {
    margin: 0 0 4px;
    font-size: 13px;
    font-weight: 700;
    color: var(--primary-dark);
}

.jh-note p {
    margin: 0;
    font-size: 14px;
    line-height: 1.6;
    color: #2f4468;
    overflow-wrap: anywhere;
}

.jh-note p.kosong { color: #9aa8c0; }

.jh-sent {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px dashed var(--line);
    font-size: 13px;
    color: var(--muted);
}

.jh-sent b { color: var(--ink); font-weight: 700; }

.jh-sent-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--ok);
    flex: 0 0 8px;
}

.jh-sent-cell { white-space: nowrap; color: var(--muted); }

/* ---------- RESPONSIVE ---------- */
@media (max-width: 960px) {
    .jh-mon-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 720px) {
    .jh { padding: 16px 12px 36px; }
    .jh-head h2 { font-size: 22px; }
    .jh-entry { grid-template-columns: 1fr; }
    .jh-date {
        flex-direction: row;
        gap: 8px;
        justify-content: flex-start;
        padding: 10px 18px;
    }
    .jh-date b { font-size: 20px; }
    .jh-notes { grid-template-columns: 1fr; }
    .jh-btn { width: 100%; }
}

@media (max-width: 480px) {
    .jh-mon-grid { grid-template-columns: 1fr; }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../sidebar_guru.php'; ?>

    <div class="content jh flex-grow-1">
    <div class="jh-wrap">

        <!-- ================================================== -->
        <!-- HEADER SEDERHANA -->
        <!-- ================================================== -->
        <div class="jh-head">
            <div>
                <h2>Jurnal Harian — <?= htmlspecialchars($nama_siswa_dipilih) ?></h2>
                <p>Pantau pengiriman jurnal dan rekap aktivitas harian siswa berstatus terkirim.</p>
            </div>

            <div class="jh-head-meta">
                <span class="jh-pill">Bulan: <b><?= htmlspecialchars($labelBulan) ?></b></span>
                <span class="jh-pill">Terkirim: <b><?= (int) $totalEntri ?></b></span>
            </div>
        </div>

        <!-- ================================================== -->
        <!-- FILTER JURNAL HARIAN -->
        <!-- ================================================== -->
        <form method="GET" class="jh-filter">

            <input
                type="hidden"
                name="tanggal_monitoring"
                value="<?= htmlspecialchars($tanggalMonitoring) ?>"
            >

            <div class="jh-field">
                <label for="id_siswa">Nama siswa</label>

                <select name="id_siswa" id="id_siswa">
                    <option value="0">Semua Siswa</option>

                    <?php foreach ($daftarSiswa as $siswa): ?>
                        <option
                            value="<?= (int) $siswa['id_siswa'] ?>"
                            <?= (
                                (int) $siswa['id_siswa'] ===
                                (int) $id_siswa_dipilih
                            ) ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($siswa['nama_siswa']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="jh-field">
                <label for="bulan">Bulan</label>

                <input
                    type="month"
                    name="bulan"
                    id="bulan"
                    value="<?= htmlspecialchars($bulanInput) ?>"
                >
            </div>

            <button type="submit" class="jh-btn">Tampilkan rekap</button>

        </form>

        <!-- ================================================== -->
        <!-- MONITORING PENGIRIMAN JURNAL -->
        <!-- ================================================== -->
        <div class="jh-section">

            <div class="jh-section-head">
                <h3>Monitoring pengisian jurnal</h3>
                <p>Pantau siswa yang sudah dan belum mengirim jurnal pada tanggal tertentu.</p>
            </div>

            <form method="GET" class="jh-filter">

                <input type="hidden" name="id_siswa" value="<?= (int) $id_siswa_dipilih ?>">
                <input type="hidden" name="bulan" value="<?= htmlspecialchars($bulanInput) ?>">

                <div class="jh-field">
                    <label for="tanggal_monitoring">Tanggal monitoring</label>

                    <input
                        type="date"
                        name="tanggal_monitoring"
                        id="tanggal_monitoring"
                        value="<?= htmlspecialchars($tanggalMonitoring) ?>"
                        required
                    >
                </div>

                <button type="submit" class="jh-btn">Cek monitoring</button>

            </form>

            <div class="jh-date-note <?= $hariLibur ? 'libur' : '' ?>">
                <span>
                    Tanggal pemantauan:
                    <strong><?= htmlspecialchars($labelTanggalMonitoring) ?></strong>
                    <?php if ($hariLibur): ?>
                        — Hari libur, belum mengirim tidak dihitung sebagai keterlambatan.
                    <?php endif; ?>
                </span>
            </div>

            <!-- KARTU RINGKASAN -->
            <div class="jh-mon-grid">

                <div class="jh-progress-card">
                    <span>Tingkat pengiriman</span>
                    <strong><?= $persenTerkirim ?>%</strong>
                    <div class="jh-bar"><i style="width: <?= $persenTerkirim ?>%"></i></div>
                </div>

                <div class="jh-stat">
                    <span>Total siswa aktif</span>
                    <strong><?= $totalMonitoringSiswa ?></strong>
                </div>

                <div class="jh-stat ok">
                    <span>Sudah mengirim</span>
                    <strong><?= $totalMonitoringTerkirim ?></strong>
                </div>

                <div class="jh-stat <?= $hariLibur ? 'rest' : 'bad' ?>">
                    <span><?= $hariLibur ? 'Hari libur' : 'Belum mengirim' ?></span>
                    <strong>
                        <?= $hariLibur ? $totalMonitoringLibur : $totalMonitoringBelum ?>
                    </strong>
                </div>

            </div>

            <!-- TABEL MONITORING -->
            <div class="jh-panel">

                <div class="jh-panel-head">
                    <h4>Status pengiriman jurnal siswa</h4>
                    <p><?= htmlspecialchars($labelTanggalMonitoring) ?></p>
                </div>

                <div class="jh-scroll">

                    <table class="jh-table">

                        <thead>
                            <tr>
                                <th style="width:60px;">No</th>
                                <th>Nama siswa</th>
                                <th>Nama orang tua</th>
                                <th>Status pengiriman</th>
                                <th>Waktu kirim</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (count($dataMonitoring) > 0): ?>

                                <?php
                                $noMonitoring = 1;

                                $statusClass = [
                                    'Sudah Mengirim' => 'ok',
                                    'Belum Mengirim' => 'bad',
                                    'Libur' => 'rest',
                                ];
                                ?>

                                <?php foreach ($dataMonitoring as $monitor): ?>

                                    <?php $status = $monitor['status_monitoring']; ?>

                                    <tr>
                                        <td><?= $noMonitoring++ ?></td>

                                        <td>
                                            <div class="jh-person">
                                                <span class="jh-avatar">
                                                    <?= htmlspecialchars(inisial_nama($monitor['nama_siswa'])) ?>
                                                </span>
                                                <?= htmlspecialchars($monitor['nama_siswa'] ?? '-') ?>
                                            </div>
                                        </td>

                                        <td><?= htmlspecialchars($monitor['nama_ortu'] ?? '-') ?></td>

                                        <td>
                                            <span class="jh-badge <?= $statusClass[$status] ?>">
                                                <?= htmlspecialchars($status) ?>
                                            </span>
                                        </td>

                                        <td class="jh-sent-cell">
                                            <?= htmlspecialchars(
                                                format_waktu_kirim($monitor['waktu_kirim'] ?? null, false)
                                            ) ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="5" class="jh-empty">
                                        Tidak ada data siswa aktif.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <!-- ================================================== -->
        <!-- DAFTAR JURNAL HARIAN TERKIRIM -->
        <!-- ================================================== -->
        <div class="jh-section">

            <div class="jh-section-head">
                <h3>Daftar jurnal harian</h3>
                <p>
                    <?= (int) $totalEntri ?> jurnal yang dikirim orang tua pada
                    <?= htmlspecialchars($labelBulan) ?>.
                </p>
            </div>

            <?php if ($totalEntri === 0): ?>

                <div class="jh-panel">
                    <div class="jh-empty">
                        Belum ada jurnal terkirim pada bulan ini.
                    </div>
                </div>

            <?php else: ?>

                <div class="jh-list">

                    <?php while ($row = mysqli_fetch_assoc($resultJurnal)): ?>

                        <?php $ts = strtotime($row['tanggal']); ?>

                        <article class="jh-entry">

                            <div class="jh-date">
                                <b><?= date('d', $ts) ?></b>
                                <span><?= date('M', $ts) ?></span>
                                <small><?= date('Y', $ts) ?></small>
                            </div>

                            <div class="jh-entry-body">

                                <div class="jh-entry-top">

                                    <div class="jh-person">
                                        <span class="jh-avatar">
                                            <?= htmlspecialchars(inisial_nama($row['nama_siswa'])) ?>
                                        </span>
                                        <?= htmlspecialchars($row['nama_siswa']) ?>
                                    </div>

                                    <div class="jh-tags">
                                        <?php if (!empty($row['ibadah'])): ?>
                                            <span class="jh-tag ibadah">
                                                <?= htmlspecialchars($row['ibadah']) ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($row['status_puasa'])): ?>
                                            <span class="jh-tag puasa">
                                                <?= htmlspecialchars(
                                                    format_status_puasa($row['status_puasa'])
                                                ) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                </div>

                                <div class="jh-times">
                                    <div class="jh-time">
                                        Jam tidur
                                        <b><?= format_jam($row['jam_tidur']) ?></b>
                                    </div>
                                    <div class="jh-time">
                                        Jam bangun
                                        <b><?= format_jam($row['jam_bangun']) ?></b>
                                    </div>
                                    <div class="jh-time">
                                        Sahur
                                        <b><?= htmlspecialchars(format_sahur($row['sahur'] ?? '')) ?></b>
                                    </div>
                                    <div class="jh-time">
                                        Salat tarawih
                                        <b><?= htmlspecialchars(format_tarawih($row['tarawih'] ?? '')) ?></b>
                                    </div>
                                </div>

                                <div class="jh-notes">

                                    <div class="jh-note full">
                                        <h5>Kegiatan belajar</h5>
                                        <?php if (!empty($row['kegiatan_belajar'])): ?>
                                            <p><?= nl2br(htmlspecialchars($row['kegiatan_belajar'])) ?></p>
                                        <?php else: ?>
                                            <p class="kosong">-</p>
                                        <?php endif; ?>
                                    </div>

                                    <div class="jh-note">
                                        <h5>Baca Al-Qur'an / Iqra</h5>
                                        <?php if (!empty($row['baca_quran'])): ?>
                                            <p><?= nl2br(htmlspecialchars($row['baca_quran'])) ?></p>
                                        <?php else: ?>
                                            <p class="kosong">-</p>
                                        <?php endif; ?>
                                    </div>

                                    <div class="jh-note">
                                        <h5>Catatan Ramadan</h5>
                                        <?php if (!empty($row['catatan_ramadan'])): ?>
                                            <p><?= nl2br(htmlspecialchars($row['catatan_ramadan'])) ?></p>
                                        <?php else: ?>
                                            <p class="kosong">-</p>
                                        <?php endif; ?>
                                    </div>

                                    <div class="jh-note full">
                                        <h5>Catatan orang tua</h5>
                                        <?php if (!empty($row['catatan_ortu'])): ?>
                                            <p><?= nl2br(htmlspecialchars($row['catatan_ortu'])) ?></p>
                                        <?php else: ?>
                                            <p class="kosong">-</p>
                                        <?php endif; ?>
                                    </div>

                                </div>

                                <div class="jh-sent">
                                    <span class="jh-sent-dot"></span>
                                    <span>Dikirim pada <b><?= htmlspecialchars(format_waktu_kirim($row['waktu_kirim'] ?? null, true)) ?></b></span>
                                </div>

                            </div>

                        </article>

                    <?php endwhile; ?>

                </div>

            <?php endif; ?>

            <?php mysqli_stmt_close($stmtJurnal); ?>

        </div>

    </div>
    </div>

</div>

<?php include '../../templates/footer.php'; ?>