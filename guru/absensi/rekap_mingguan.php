
<?php
include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Jakarta');

// ========================================
// FILTER TANGGAL DAN PENCARIAN
// ========================================

$tanggalInput = trim($_GET['tanggal'] ?? date('Y-m-d'));
$cari = trim($_GET['cari'] ?? '');

function tanggalValidMingguan($tanggal)
{
    $d = DateTime::createFromFormat('!Y-m-d', $tanggal);
    return $d && $d->format('Y-m-d') === $tanggal;
}

$hariIni = new DateTime('today');

if (!tanggalValidMingguan($tanggalInput)) {
    $tanggalInput = $hariIni->format('Y-m-d');
}

$tanggalDipilih = new DateTime($tanggalInput);

// Tanggal masa depan tidak diperbolehkan.
if ($tanggalDipilih > $hariIni) {
    $tanggalDipilih = clone $hariIni;
    $tanggalInput = $hariIni->format('Y-m-d');
}

// ========================================
// MENENTUKAN PERIODE MINGGUAN
// Senin sampai Minggu
// ========================================

$awalMinggu = clone $tanggalDipilih;
$awalMinggu->modify('monday this week');

$akhirMinggu = clone $awalMinggu;
$akhirMinggu->modify('+6 days');

// Jika minggu berjalan, batasi sampai hari ini.
$batasTanggal = clone $akhirMinggu;

if ($batasTanggal > $hariIni) {
    $batasTanggal = clone $hariIni;
}

$awalSQL = $awalMinggu->format('Y-m-d');
$akhirSQL = $batasTanggal->format('Y-m-d');

// ========================================
// HITUNG HARI EFEKTIF SENIN-JUMAT
// ========================================

$totalHariEfektif = 0;
$periode = clone $awalMinggu;

while ($periode <= $batasTanggal) {
    if ((int) $periode->format('N') <= 5) {
        $totalHariEfektif++;
    }

    $periode->modify('+1 day');
}

// ========================================
// AMBIL DATA REKAP ABSENSI
// ========================================

$sql = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        s.nis,

        COUNT(a.id_absensi) AS total_catatan,

        SUM(a.status_kehadiran = 'hadir') AS hadir,
        SUM(a.status_kehadiran = 'izin') AS izin,
        SUM(a.status_kehadiran = 'sakit') AS sakit,
        SUM(a.status_kehadiran = 'alpha') AS alpha

    FROM siswa s

    LEFT JOIN absensi a
        ON a.id_siswa = s.id_siswa
        AND a.tanggal BETWEEN ? AND ?

    WHERE (
        s.nama_siswa LIKE ?
        OR s.nis LIKE ?
    )

    GROUP BY
        s.id_siswa,
        s.nama_siswa,
        s.nis

    ORDER BY s.nama_siswa ASC
";

$like = '%' . $cari . '%';

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    'ssss',
    $awalSQL,
    $akhirSQL,
    $like,
    $like
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$laporan = [];

while ($row = mysqli_fetch_assoc($result)) {

    $hadir = (int) ($row['hadir'] ?? 0);
    $izin = (int) ($row['izin'] ?? 0);
    $sakit = (int) ($row['sakit'] ?? 0);
    $alpha = (int) ($row['alpha'] ?? 0);

    $tercatat = $hadir + $izin + $sakit + $alpha;

    $belum = max(0, $totalHariEfektif - $tercatat);

    $row['hadir'] = $hadir;
    $row['izin'] = $izin;
    $row['sakit'] = $sakit;
    $row['alpha'] = $alpha;
    $row['belum'] = $belum;

    $row['persentase'] = $totalHariEfektif > 0
        ? round(($hadir / $totalHariEfektif) * 100, 1)
        : 0;

    $laporan[] = $row;
}

mysqli_stmt_close($stmt);

$totalSiswaLaporan = count($laporan);

// ========================================
// FORMAT TANGGAL INDONESIA
// ========================================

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

function tanggalIndonesia($tanggal, $namaBulan)
{
    return (int) $tanggal->format('d') . ' ' .
        $namaBulan[(int) $tanggal->format('m')] . ' ' .
        $tanggal->format('Y');
}

$labelAwal = tanggalIndonesia($awalMinggu, $namaBulan);
$labelAkhir = tanggalIndonesia($akhirMinggu, $namaBulan);
$labelBatas = tanggalIndonesia($batasTanggal, $namaBulan);

include '../../templates/header.php';
?>

<style>
.content {
    background: #f5f6fa;
    min-height: 100vh;
    padding: 20px 22px;
}

.report-card {
    background: #fff;
    border: 2px solid #000;
    border-radius: 12px;
    padding: 18px;
    margin-bottom: 16px;
}

.report-title {
    font-size: 22px;
    font-weight: 700;
    color: #1e2129;
}

.report-subtitle {
    color: #8a92a6;
    font-size: 13px;
}

.report-table th {
    background: #f8f9fa;
    font-size: 11px;
    text-transform: uppercase;
    color: #6b7280;
}

.report-table td,
.report-table th {
    padding: 11px 12px;
    vertical-align: middle;
    font-size: 13px;
}

.stat-number {
    font-size: 22px;
    font-weight: 700;
    color: #2563eb;
}

.filter-tanggal {
    border: 1.5px solid #d5d9e2;
    border-radius: 9px;
    padding: 9px 12px;
    width: 100%;
}

@media print {
    .no-print,
    nav,
    aside,
    .sidebar {
        display: none !important;
    }

    .content {
        padding: 0;
        background: #fff;
    }

    .report-card {
        border: 1px solid #999;
        break-inside: avoid;
    }

    body {
        background: #fff !important;
    }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../sidebar_guru.php'; ?>

    <div class="content flex-grow-1">

        <!-- JUDUL -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

            <div>
                <div class="report-subtitle">Kelola Absensi</div>

                <h2 class="report-title mb-0">
                    Laporan Absensi Mingguan
                </h2>

                <div class="report-subtitle">
                    <?= htmlspecialchars($labelAwal); ?>
                    -
                    <?= htmlspecialchars($labelAkhir); ?>
                </div>
            </div>

            <a href="index.php" class="btn btn-outline-secondary no-print">
                <i class="bi bi-arrow-left"></i>
                Kembali ke Absensi
            </a>

        </div>

        <!-- FILTER -->
        <div class="report-card no-print">

            <form method="GET" class="row g-3 align-items-end">

                <div class="col-md-4">

                    <label class="form-label fw-semibold">
                        Pilih Tanggal dalam Minggu
                    </label>

                    <input
                        type="date"
                        name="tanggal"
                        class="filter-tanggal"
                        value="<?= htmlspecialchars($tanggalInput); ?>"
                        max="<?= $hariIni->format('Y-m-d'); ?>"
                    >

                </div>

                <div class="col-md-5">

                    <label class="form-label fw-semibold">
                        Cari Siswa
                    </label>

                    <input
                        type="text"
                        name="cari"
                        class="form-control"
                        placeholder="Nama siswa atau NIS"
                        value="<?= htmlspecialchars($cari); ?>"
                    >

                </div>

                <div class="col-md-auto">

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search"></i>
                        Tampilkan
                    </button>

                </div>

            </form>

        </div>

        <!-- RINGKASAN -->
        <div class="row mb-3">

            <div class="col-md-4 mb-2">

                <div class="report-card mb-0">

                    <div class="report-subtitle">
                        Jumlah Siswa
                    </div>

                    <div class="stat-number">
                        <?= $totalSiswaLaporan; ?>
                    </div>

                </div>

            </div>

            <div class="col-md-4 mb-2">

                <div class="report-card mb-0">

                    <div class="report-subtitle">
                        Hari Efektif
                    </div>

                    <div class="stat-number">
                        <?= $totalHariEfektif; ?>
                    </div>

                </div>

            </div>

            <div class="col-md-4 mb-2">

                <div class="report-card mb-0">

                    <div class="report-subtitle">
                        Periode Laporan
                    </div>

                    <div class="stat-number" style="font-size:16px;">
                        <?= htmlspecialchars($labelAwal); ?>
                        -
                        <?= htmlspecialchars($labelBatas); ?>
                    </div>

                </div>

            </div>

        </div>

        <!-- TABEL REKAP -->
        <div class="report-card">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                <h5 class="fw-bold mb-0">
                    Rekap Kehadiran Siswa
                </h5>
            </div>

            <div class="table-responsive">

                <table class="table table-bordered report-table">

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Nama Siswa</th>
                            <th>NIS</th>
                            <th>Hadir</th>
                            <th>Izin</th>
                            <th>Sakit</th>
                            <th>Alpha</th>
                            <th>Belum Diabsen</th>
                            <th>% Hadir</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($totalSiswaLaporan > 0): ?>

                        <?php foreach ($laporan as $i => $row): ?>

                            <tr>

                                <td>
                                    <?= $i + 1; ?>
                                </td>

                                <td class="fw-semibold">
                                    <?= htmlspecialchars($row['nama_siswa'] ?? '-'); ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['nis'] ?? '-'); ?>
                                </td>

                                <td class="text-center text-primary fw-bold">
                                    <?= $row['hadir']; ?>
                                </td>

                                <td class="text-center text-success fw-bold">
                                    <?= $row['izin']; ?>
                                </td>

                                <td class="text-center text-warning fw-bold">
                                    <?= $row['sakit']; ?>
                                </td>

                                <td class="text-center text-danger fw-bold">
                                    <?= $row['alpha']; ?>
                                </td>

                                <td class="text-center">
                                    <?= $row['belum']; ?>
                                </td>

                                <td class="text-center fw-bold">
                                    <?= $row['persentase']; ?>%
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                Data siswa tidak ditemukan.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="small text-muted mt-2">
                * Periode mingguan dihitung Senin–Minggu.
                Hari efektif dihitung Senin–Jumat.
                Hari yang belum memiliki catatan absensi tidak otomatis dianggap Alpha.
            </div>

        </div>

    </div>

</div>

<?php include '../../templates/footer.php'; ?>
