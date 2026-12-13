
<?php
include '../../config/auth.php';
include '../../config/database.php';

date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$hariIni = date('Y-m-d');
$tahunSekarang = (int) date('Y');

// Default tahun ajaran mengikuti tahun ajaran yang sedang berjalan.
$tahunDefault = ((int) date('n') >= 7)
    ? $tahunSekarang
    : $tahunSekarang - 1;

$tahunAjaran = filter_input(INPUT_GET, 'tahun_ajaran', FILTER_VALIDATE_INT);
if (!$tahunAjaran || $tahunAjaran < 2020 || $tahunAjaran > $tahunSekarang + 2) {
    $tahunAjaran = $tahunDefault;
}

$semester = $_GET['semester'] ?? (
    ((int) date('n') >= 7) ? 'ganjil' : 'genap'
);

if (!in_array($semester, ['ganjil', 'genap'], true)) {
    $semester = 'ganjil';
}

// Tentukan rentang tanggal semester.
if ($semester === 'ganjil') {
    $awalSemester = sprintf('%04d-07-01', $tahunAjaran);
    $akhirSemester = sprintf('%04d-12-31', $tahunAjaran);
    $namaSemester = 'Ganjil';
} else {
    $tahunGenap = $tahunAjaran + 1;
    $awalSemester = sprintf('%04d-01-01', $tahunGenap);
    $akhirSemester = sprintf('%04d-06-30', $tahunGenap);
    $namaSemester = 'Genap';
}

// Jangan menghitung tanggal yang belum berlangsung.
$batasHitung = min($akhirSemester, $hariIni);

// Hitung hari efektif Senin-Jumat.
$totalHariEfektif = 0;

if ($awalSemester <= $batasHitung) {
    $periode = new DatePeriod(
        new DateTime($awalSemester),
        new DateInterval('P1D'),
        (new DateTime($batasHitung))->modify('+1 day')
    );

    foreach ($periode as $tanggal) {
        if ((int) $tanggal->format('N') <= 5) {
            $totalHariEfektif++;
        }
    }
}

// Ambil seluruh siswa beserta rekap absensinya.
// Absensi Sabtu dan Minggu tidak dimasukkan.
$stmt = mysqli_prepare($conn, "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        COUNT(a.id_absensi) AS total_data,
        COALESCE(SUM(a.status_kehadiran = 'hadir'), 0) AS hadir,
        COALESCE(SUM(a.status_kehadiran = 'izin'), 0) AS izin,
        COALESCE(SUM(a.status_kehadiran = 'sakit'), 0) AS sakit,
        COALESCE(SUM(a.status_kehadiran = 'alpha'), 0) AS alpha
    FROM siswa s
    LEFT JOIN absensi a
        ON a.id_siswa = s.id_siswa
        AND a.tanggal BETWEEN ? AND ?
        AND DAYOFWEEK(a.tanggal) NOT IN (1, 7)
    GROUP BY s.id_siswa, s.nama_siswa
    ORDER BY s.nama_siswa ASC
");

mysqli_stmt_bind_param($stmt, 'ss', $awalSemester, $batasHitung);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$dataSiswa = [];

$totalHadir = 0;
$totalIzin = 0;
$totalSakit = 0;
$totalAlpha = 0;
$totalBelum = 0;

while ($row = mysqli_fetch_assoc($result)) {
    $hadir = (int) $row['hadir'];
    $izin = (int) $row['izin'];
    $sakit = (int) $row['sakit'];
    $alpha = (int) $row['alpha'];

    // Belum diabsen dihitung dari hari efektif yang belum memiliki catatan.
    $sudahDiabsen = $hadir + $izin + $sakit + $alpha;
    $belum = max(0, $totalHariEfektif - $sudahDiabsen);

    $persentase = $totalHariEfektif > 0
        ? round(($hadir / $totalHariEfektif) * 100, 1)
        : 0;

    $row['hadir'] = $hadir;
    $row['izin'] = $izin;
    $row['sakit'] = $sakit;
    $row['alpha'] = $alpha;
    $row['belum'] = $belum;
    $row['persentase'] = $persentase;

    $dataSiswa[] = $row;

    $totalHadir += $hadir;
    $totalIzin += $izin;
    $totalSakit += $sakit;
    $totalAlpha += $alpha;
    $totalBelum += $belum;
}

mysqli_stmt_close($stmt);

$totalSiswa = count($dataSiswa);

$totalKemungkinan = $totalSiswa * $totalHariEfektif;
$totalTercatat = $totalHadir + $totalIzin + $totalSakit + $totalAlpha;

$persentaseKeseluruhan = $totalKemungkinan > 0
    ? round(($totalHadir / $totalKemungkinan) * 100, 1)
    : 0;

include '../../templates/header.php';
?>

<style>
.content {
    background: #f5f6fa;
    min-height: 100vh;
    padding: 16px 22px;
}

.page-subtitle {
    color: #8a92a6;
    font-size: 12px;
    letter-spacing: .3px;
    text-transform: uppercase;
}

.page-title {
    font-weight: 700;
    font-size: 22px;
    color: #1e2129;
}

.card,
.filter-card {
    border: 2px solid #000;
    border-radius: 12px;
}

.card {
    box-shadow: 0 3px 10px rgba(0,0,0,.06);
}

.filter-card {
    background: #fff;
    padding: 16px;
    margin-bottom: 16px;
}

.filter-card label {
    font-size: 12px;
    font-weight: 600;
    color: #687086;
    margin-bottom: 5px;
}

.filter-card .form-control,
.filter-card .form-select {
    font-size: 13px;
    border-radius: 8px;
}

.stat-card .card-body {
    padding: 14px;
}

.stat-label {
    color: #8a92a6;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.stat-value {
    font-size: 24px;
    font-weight: 700;
    margin: 3px 0 0;
}

.table th {
    background: #f8f9fa;
    color: #8a92a6;
    font-size: 11px;
    text-transform: uppercase;
    white-space: nowrap;
}

.table td,
.table th {
    vertical-align: middle;
    padding: 10px 12px;
    font-size: 13px;
}

.badge {
    padding: 5px 10px;
    border-radius: 20px;
}

.info-periode {
    font-size: 12px;
    color: #687086;
}

.empty-state {
    padding: 30px;
    text-align: center;
    color: #8a92a6;
}
</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../sidebar_guru.php'; ?>

    <div class="content flex-grow-1">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <div class="page-subtitle">Laporan Absensi</div>
                <h2 class="page-title mb-0">Rekap Absensi Semester</h2>
            </div>

            <a href="index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Kembali
            </a>
        </div>

        <!-- FILTER SEMESTER -->

        <div class="filter-card">

            <form method="GET" class="row g-3 align-items-end">

                <div class="col-md-4">
                    <label for="semester">Semester</label>
                    <select name="semester" id="semester" class="form-select">
                        <option value="ganjil" <?= $semester === 'ganjil' ? 'selected' : ''; ?>>
                            Semester Ganjil (Juli–Desember)
                        </option>
                        <option value="genap" <?= $semester === 'genap' ? 'selected' : ''; ?>>
                            Semester Genap (Januari–Juni)
                        </option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label for="tahun_ajaran">Tahun Ajaran</label>
                    <select name="tahun_ajaran" id="tahun_ajaran" class="form-select">
                        <?php for ($tahun = $tahunSekarang + 1; $tahun >= 2020; $tahun--): ?>
                            <option value="<?= $tahun; ?>" <?= $tahunAjaran === $tahun ? 'selected' : ''; ?>>
                                <?= $tahun . '/' . ($tahun + 1); ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="col-md-auto">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search"></i> Tampilkan
                    </button>

                    <a href="cetak_pdf_semester.php?semester=<?= urlencode($semester); ?>&tahun_ajaran=<?= (int) $tahunAjaran; ?>"
                        target="_blank"
                        class="btn btn-success">
                            <i class="bi bi-file-earmark-pdf"></i>
                            Unduh PDF
                    </a>
                </div>

            </form>

            <div class="info-periode mt-3">
                Periode:
                <strong>
                    <?= date('d M Y', strtotime($awalSemester)); ?>
                    –
                    <?= date('d M Y', strtotime($akhirSemester)); ?>
                </strong>
                <br>
                Hari efektif sampai:
                <strong>
                    <?= $awalSemester <= $batasHitung
                        ? date('d M Y', strtotime($batasHitung))
                        : 'Belum dimulai'; ?>
                </strong>
                (<?= $totalHariEfektif; ?> hari)
            </div>

        </div>

        <!-- STATISTIK -->

        <div class="row">

            <div class="col-md-3 col-6 mb-3">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="stat-label">Total Siswa</div>
                        <h3 class="stat-value"><?= $totalSiswa; ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-6 mb-3">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="stat-label">Total Hadir</div>
                        <h3 class="stat-value text-primary"><?= $totalHadir; ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-6 mb-3">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="stat-label">Total Izin</div>
                        <h3 class="stat-value text-success"><?= $totalIzin; ?></h3>
                    </div>
                </div>
            </div>

            <div class="col-md-3 col-6 mb-3">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="stat-label">Total Sakit</div>
                        <h3 class="stat-value text-warning"><?= $totalSakit; ?></h3>
                    </div>
                </div>
            </div>

        </div>

        <!-- TABEL REKAP -->

        <div class="card">

            <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-0 fw-bold">
                        Rekap Semester <?= htmlspecialchars($namaSemester); ?>
                        <?= $tahunAjaran . '/' . ($tahunAjaran + 1); ?>
                    </h5>
                    <small class="text-muted">
                        Rekap seluruh siswa berdasarkan hari efektif
                    </small>
                </div>

                <span class="badge bg-primary">
                    <?= $totalHariEfektif; ?> Hari Efektif
                </span>
            </div>

            <div class="card-body p-0">

                <div class="table-responsive">

                    <table class="table table-hover mb-0">

                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Siswa</th>
                                <th class="text-center">Hadir</th>
                                <th class="text-center">Izin</th>
                                <th class="text-center">Sakit</th>
                                <th class="text-center">Alpha</th>
                                <th class="text-center">Belum Diabsen</th>
                                <th class="text-center">% Hadir</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if ($totalSiswa > 0): ?>

                            <?php foreach ($dataSiswa as $index => $siswa): ?>

                                <tr>
                                    <td><?= $index + 1; ?></td>

                                    <td class="fw-semibold">
                                        <?= htmlspecialchars($siswa['nama_siswa'] ?? '-'); ?>
                                    </td>

                                    <td class="text-center text-primary fw-bold">
                                        <?= $siswa['hadir']; ?>
                                    </td>

                                    <td class="text-center text-success fw-bold">
                                        <?= $siswa['izin']; ?>
                                    </td>

                                    <td class="text-center text-warning fw-bold">
                                        <?= $siswa['sakit']; ?>
                                    </td>

                                    <td class="text-center text-danger fw-bold">
                                        <?= $siswa['alpha']; ?>
                                    </td>

                                    <td class="text-center">
                                        <?= $siswa['belum']; ?>
                                    </td>

                                    <td class="text-center fw-bold">
                                        <?= $siswa['persentase']; ?>%
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        Belum ada data siswa.
                                    </div>
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                        <?php if ($totalSiswa > 0): ?>
                        <tfoot>
                            <tr class="table-light fw-bold">
                                <td colspan="2">Total</td>
                                <td class="text-center text-primary"><?= $totalHadir; ?></td>
                                <td class="text-center text-success"><?= $totalIzin; ?></td>
                                <td class="text-center text-warning"><?= $totalSakit; ?></td>
                                <td class="text-center text-danger"><?= $totalAlpha; ?></td>
                                <td class="text-center"><?= $totalBelum; ?></td>
                                <td class="text-center"><?= $persentaseKeseluruhan; ?>%</td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>

                    </table>

                </div>

            </div>

        </div>

        <div class="text-muted small mt-3">
            Catatan: Sabtu dan Minggu tidak dihitung sebagai hari efektif.
            Tanggal setelah hari ini tidak dihitung sebagai belum diabsen.
        </div>

    </div>
</div>

<?php include '../../templates/footer.php'; ?>
