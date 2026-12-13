<?php
include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Jakarta');

$bulan = isset($_GET['bulan']) ? (int) $_GET['bulan'] : (int) date('m');
$tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$cari = trim($_GET['cari'] ?? '');

if ($bulan < 1 || $bulan > 12) {
    $bulan = (int) date('m');
}

if ($tahun < 2020 || $tahun > 2100) {
    $tahun = (int) date('Y');
}

$awalBulan = new DateTime(sprintf('%04d-%02d-01', $tahun, $bulan));
$akhirBulan = clone $awalBulan;
$akhirBulan->modify('last day of this month');

$hariIni = new DateTime('today');
$batas = clone $akhirBulan;

if ($batas > $hariIni) {
    $batas = clone $hariIni;
}

$awalSQL = $awalBulan->format('Y-m-d');
$akhirSQL = $batas->format('Y-m-d');

// Hitung hari efektif Senin-Jumat.
$totalHariEfektif = 0;
$periode = clone $awalBulan;

while ($periode <= $batas) {
    if ((int) $periode->format('N') <= 5) {
        $totalHariEfektif++;
    }
    $periode->modify('+1 day');
}

// Ambil siswa dan rekap absensi.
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
    WHERE s.nama_siswa LIKE ?
        OR s.nis LIKE ?
    GROUP BY s.id_siswa, s.nama_siswa, s.nis
    ORDER BY s.nama_siswa ASC
";

$like = '%' . $cari . '%';
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ssss', $awalSQL, $akhirSQL, $like, $like);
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

$totalSiswaLaporan = count($laporan);

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
    4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September',
    10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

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
}
@media print {
    .no-print, nav, aside {
        display: none !important;
    }
    .content {
        padding: 0;
        background: #fff;
    }
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">
<?php include '../sidebar_guru.php'; ?>

<div class="content flex-grow-1">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <div class="report-subtitle">Kelola Absensi</div>
            <h2 class="report-title mb-0">Laporan Absensi Bulanan</h2>
            <div class="report-subtitle">
                <?= htmlspecialchars($namaBulan[$bulan] . ' ' . $tahun); ?>
            </div>
        </div>

        <a href="index.php" class="btn btn-outline-secondary no-print">
            Kembali ke Absensi
        </a>
    </div>

    <div class="report-card no-print">
        <form method="GET" class="row g-3 align-items-end">

            <div class="col-md-3">
                <label class="form-label">Bulan</label>
                <select name="bulan" class="form-select">
                    <?php foreach ($namaBulan as $nomor => $nama): ?>
                        <option value="<?= $nomor; ?>"
                            <?= $bulan === $nomor ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($nama); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label">Tahun</label>
                <select name="tahun" class="form-select">
                    <?php for ($y = (int) date('Y'); $y >= 2020; $y--): ?>
                        <option value="<?= $y; ?>"
                            <?= $tahun === $y ? 'selected' : ''; ?>>
                            <?= $y; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label">Cari Siswa</label>
                <input type="text" name="cari"
                    class="form-control"
                    placeholder="Nama siswa atau NIS"
                    value="<?= htmlspecialchars($cari); ?>">
            </div>

            <div class="col-md-auto">
                <button type="submit" class="btn btn-primary">
                    Tampilkan
                </button>
            </div>

        </form>
    </div>

    <div class="row mb-3">
        <div class="col-md-4 mb-2">
            <div class="report-card mb-0">
                <div class="report-subtitle">Jumlah Siswa</div>
                <div class="stat-number"><?= $totalSiswaLaporan; ?></div>
            </div>
        </div>

        <div class="col-md-4 mb-2">
            <div class="report-card mb-0">
                <div class="report-subtitle">Hari Efektif</div>
                <div class="stat-number"><?= $totalHariEfektif; ?></div>
            </div>
        </div>

        <div class="col-md-4 mb-2">
            <div class="report-card mb-0">
                <div class="report-subtitle">Periode Laporan</div>
                <div class="stat-number" style="font-size:17px;">
                    <?= htmlspecialchars($namaBulan[$bulan] . ' ' . $tahun); ?>
                </div>
            </div>
        </div>
    </div>

    <div class="report-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h5 class="fw-bold mb-0">Rekap Kehadiran Siswa</h5>

            <a class="btn btn-danger no-print"
                href="cetak_pdf.php?<?= htmlspecialchars(http_build_query([
                    'bulan' => $bulan,
                    'tahun' => $tahun,
                    'cari' => $cari
                ])); ?>">
                <i class="bi bi-file-earmark-pdf"></i>
                Unduh PDF
            </a>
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
                            <td><?= $i + 1; ?></td>
                            <td class="fw-semibold">
                                <?= htmlspecialchars($row['nama_siswa'] ?? '-'); ?>
                            </td>
                            <td><?= htmlspecialchars($row['nis'] ?? '-'); ?></td>
                            <td class="text-center text-primary fw-bold"><?= $row['hadir']; ?></td>
                            <td class="text-center text-success fw-bold"><?= $row['izin']; ?></td>
                            <td class="text-center text-warning fw-bold"><?= $row['sakit']; ?></td>
                            <td class="text-center text-danger fw-bold"><?= $row['alpha']; ?></td>
                            <td class="text-center"><?= $row['belum']; ?></td>
                            <td class="text-center fw-bold"><?= $row['persentase']; ?>%</td>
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
            * Hari efektif dihitung Senin–Jumat. Hari yang belum memiliki catatan
            absensi tidak otomatis dianggap Alpha.
        </div>
    </div>

</div>
</div>

<?php include '../../templates/footer.php'; ?>
