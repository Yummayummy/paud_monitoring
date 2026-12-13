<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Jakarta');

$id_user = (int) ($_SESSION['id_user'] ?? 0);
$hariIni = date('Y-m-d');
$tahunSekarang = (int) date('Y');

$namaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
    4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September',
    10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];

// =====================================================
// 1. VALIDASI AKUN ORANG TUA
// =====================================================

$stmt = mysqli_prepare($conn, "
    SELECT id_ortu, nama_ortu
    FROM orang_tua
    WHERE id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($stmt, "i", $id_user);
mysqli_stmt_execute($stmt);

$ortu = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$ortu) {
    die('Data orang tua tidak ditemukan.');
}

$id_ortu = (int) $ortu['id_ortu'];

// =====================================================
// 2. AMBIL DAFTAR ANAK
// =====================================================

$stmt = mysqli_prepare($conn, "
    SELECT id_siswa, nama_siswa
    FROM siswa
    WHERE id_ortu = ?
    ORDER BY nama_siswa ASC
");

mysqli_stmt_bind_param($stmt, "i", $id_ortu);
mysqli_stmt_execute($stmt);

$daftarAnak = mysqli_fetch_all(
    mysqli_stmt_get_result($stmt),
    MYSQLI_ASSOC
);

mysqli_stmt_close($stmt);

if (empty($daftarAnak)) {
    die('Belum ada anak yang terhubung dengan akun Anda.');
}

// =====================================================
// 3. VALIDASI PILIHAN ANAK
// =====================================================

$id_siswa = (int) $daftarAnak[0]['id_siswa'];
$nama_anak = $daftarAnak[0]['nama_siswa'];

if (isset($_GET['id_siswa'])) {
    $idPilihan = filter_var(
        $_GET['id_siswa'],
        FILTER_VALIDATE_INT
    );

    foreach ($daftarAnak as $anak) {
        if (
            $idPilihan &&
            (int) $anak['id_siswa'] === $idPilihan
        ) {
            $id_siswa = $idPilihan;
            $nama_anak = $anak['nama_siswa'];
            break;
        }
    }
}

// =====================================================
// 4. FILTER SEMESTER DAN TAHUN AJARAN
// =====================================================

$tahunDefault = ((int) date('n') >= 7)
    ? $tahunSekarang
    : $tahunSekarang - 1;

$semesterDefault = ((int) date('n') >= 7)
    ? 'ganjil'
    : 'genap';

$tahunAjaran = filter_input(
    INPUT_GET,
    'tahun_ajaran',
    FILTER_VALIDATE_INT
);

if (
    !$tahunAjaran ||
    $tahunAjaran < 2020 ||
    $tahunAjaran > $tahunSekarang + 2
) {
    $tahunAjaran = $tahunDefault;
}

$semester = $_GET['semester'] ?? $semesterDefault;

if (!in_array($semester, ['ganjil', 'genap'], true)) {
    $semester = $semesterDefault;
}

// Tentukan periode semester.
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

// Batas perhitungan sampai hari ini.
$batasHitung = min($akhirSemester, $hariIni);

// =====================================================
// 5. HITUNG HARI EFEKTIF SENIN-JUMAT
// =====================================================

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

// =====================================================
// 6. AMBIL DATA ABSENSI ANAK
// =====================================================

$stmt = mysqli_prepare($conn, "
    SELECT
        status_kehadiran,
        COUNT(*) AS jumlah
    FROM absensi
    WHERE id_siswa = ?
      AND tanggal BETWEEN ? AND ?
      AND DAYOFWEEK(tanggal) NOT IN (1, 7)
    GROUP BY status_kehadiran
");

mysqli_stmt_bind_param(
    $stmt,
    "iss",
    $id_siswa,
    $awalSemester,
    $batasHitung
);

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$hadir = 0;
$izin = 0;
$sakit = 0;
$alpha = 0;

while ($row = mysqli_fetch_assoc($result)) {

    $jumlah = (int) $row['jumlah'];
    $status = strtolower(trim((string) $row['status_kehadiran']));

    if ($status === 'hadir') {
        $hadir += $jumlah;
    } elseif ($status === 'izin') {
        $izin += $jumlah;
    } elseif ($status === 'sakit') {
        $sakit += $jumlah;
    } else {
        $alpha += $jumlah;
    }
}

mysqli_stmt_close($stmt);

// =====================================================
// 7. HITUNG REKAP
// =====================================================

$totalTercatat = $hadir + $izin + $sakit + $alpha;

$belum = max(
    0,
    $totalHariEfektif - $totalTercatat
);

$persentase = $totalHariEfektif > 0
    ? min(100, round($hadir / $totalHariEfektif * 100, 1))
    : 0;

$totalSemua = $totalTercatat + $belum;

include '../../templates/header.php';

?>

<style>

.content {
    background: #f5f6fa;
    min-height: 100vh;
    padding: 25px 30px;
    min-width: 0;
}

.page-header {
    margin-bottom: 20px;
}

.page-header h2 {
    font-weight: 700;
    color: #1e2129;
    margin: 4px 0;
}

.page-header p {
    color: #8a92a6;
    margin: 0;
    font-size: 13px;
}

.filter-card {
    background: #fff;
    border-radius: 14px;
    padding: 18px;
    margin-bottom: 18px;
    box-shadow: 0 1px 3px rgba(0,0,0,.06);
}

.filter-card label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #6b7280;
    margin-bottom: 6px;
}

.filter-card select {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    background: #fff;
    font-size: 14px;
}

.btn-search {
    background: #2563eb;
    color: #fff;
    border: none;
    padding: 9px 18px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    display: inline-block;
}

.btn-pdf {
    background: #16a34a;
}

.btn-search:hover {
    color: #fff;
    opacity: .9;
}

.info-periode {
    font-size: 13px;
    color: #6b7280;
    line-height: 1.8;
}

.panel {
    background: #fff;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 1px 3px rgba(0,0,0,.06);
    margin-bottom: 18px;
}

.panel-header {
    padding: 17px 20px;
    border-bottom: 1px solid #e5e7eb;
}

.panel-header h3 {
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.stat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}

.stat-box {
    background: #fff;
    border-radius: 13px;
    padding: 17px;
    box-shadow: 0 1px 3px rgba(0,0,0,.06);
    border-left: 4px solid #d1d5db;
}

.stat-box small {
    color: #6b7280;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.stat-box h3 {
    font-size: 26px;
    font-weight: 700;
    margin: 5px 0 0;
}

.stat-hadir { border-color: #2563eb; }
.stat-izin { border-color: #16a34a; }
.stat-sakit { border-color: #f59e0b; }
.stat-alpha { border-color: #dc2626; }
.stat-belum { border-color: #64748b; }

.content table {
    width: 100%;
    border-collapse: collapse;
}

.content th {
    background: #f8fafc;
    color: #6b7280;
    font-size: 11px;
    text-transform: uppercase;
    padding: 13px 12px;
    white-space: nowrap;
}

.content td {
    padding: 14px 12px;
    border-top: 1px solid #f1f5f9;
    font-size: 13px;
}

.num {
    text-align: center;
}

.progress {
    height: 9px;
    background: #e5e7eb;
    border-radius: 20px;
    overflow: hidden;
    margin-top: 8px;
}

.progress-bar {
    height: 100%;
    background: #2563eb;
}

.catatan {
    color: #6b7280;
    font-size: 12px;
    line-height: 1.7;
    margin-top: 15px;
}

@media(max-width:600px) {
    .content {
        padding: 18px 14px;
    }
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

    <?php include '../sidebar_orang_tua.php'; ?>

    <div class="content flex-grow-1">

        <div class="page-header">
            <p>Absensi Anak</p>
            <h2>Rekap Absensi Semester</h2>
            <div class="text-muted">
                <?= htmlspecialchars($nama_anak); ?>
            </div>
        </div>

        <!-- FILTER -->

        <div class="filter-card">

            <form method="GET" class="row g-3 align-items-end">

                <div class="col-md-4">
                    <label>Nama Anak</label>

                    <select name="id_siswa">
                        <?php foreach ($daftarAnak as $anak): ?>
                            <option
                                value="<?= (int) $anak['id_siswa']; ?>"
                                <?= (int) $anak['id_siswa'] === $id_siswa ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($anak['nama_siswa']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label>Semester</label>

                    <select name="semester">
                        <option value="ganjil" <?= $semester === 'ganjil' ? 'selected' : ''; ?>>
                            Ganjil (Juli–Desember)
                        </option>

                        <option value="genap" <?= $semester === 'genap' ? 'selected' : ''; ?>>
                            Genap (Januari–Juni)
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label>Tahun Ajaran</label>

                    <select name="tahun_ajaran">
                        <?php for ($tahun = $tahunSekarang + 1; $tahun >= 2020; $tahun--): ?>
                            <option
                                value="<?= $tahun; ?>"
                                <?= $tahunAjaran === $tahun ? 'selected' : ''; ?>>
                                <?= $tahun . '/' . ($tahun + 1); ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="col-md-2 d-flex gap-2 flex-wrap">
                    <button type="submit" class="btn-search">
                        Cari
                    </button>

                    <a href="cetak_pdf_semester.php?id_siswa=<?= $id_siswa; ?>&semester=<?= urlencode($semester); ?>&tahun_ajaran=<?= $tahunAjaran; ?>"
                       target="_blank"
                       class="btn-search btn-pdf">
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
                        : 'Semester belum dimulai'; ?>
                </strong>

                (<?= $totalHariEfektif; ?> hari)
            </div>

        </div>

        <!-- STATISTIK -->

        <div class="stat-grid">

            <div class="stat-box stat-hadir">
                <small>Hadir</small>
                <h3 style="color:#2563eb"><?= $hadir; ?></h3>
            </div>

            <div class="stat-box stat-izin">
                <small>Izin</small>
                <h3 style="color:#16a34a"><?= $izin; ?></h3>
            </div>

            <div class="stat-box stat-sakit">
                <small>Sakit</small>
                <h3 style="color:#d97706"><?= $sakit; ?></h3>
            </div>

            <div class="stat-box stat-alpha">
                <small>Alpha</small>
                <h3 style="color:#dc2626"><?= $alpha; ?></h3>
            </div>

            <div class="stat-box stat-belum">
                <small>Belum Diabsen</small>
                <h3><?= $belum; ?></h3>
            </div>

        </div>

        <!-- RINGKASAN -->

        <div class="panel">

            <div class="panel-header">
                <h3>
                    Ringkasan Semester <?= htmlspecialchars($namaSemester); ?>
                    <?= $tahunAjaran . '/' . ($tahunAjaran + 1); ?>
                </h3>
            </div>

            <div style="overflow-x:auto">

                <table>

                    <thead>
                        <tr>
                            <th>Keterangan</th>
                            <th class="num">Jumlah</th>
                        </tr>
                    </thead>

                    <tbody>

                        <tr>
                            <td>Hari Efektif</td>
                            <td class="num"><?= $totalHariEfektif; ?> hari</td>
                        </tr>

                        <tr>
                            <td>Total Hari Tercatat</td>
                            <td class="num"><?= $totalTercatat; ?> hari</td>
                        </tr>

                        <tr>
                            <td>Total Hadir</td>
                            <td class="num text-primary fw-bold"><?= $hadir; ?></td>
                        </tr>

                        <tr>
                            <td>Total Izin</td>
                            <td class="num text-success fw-bold"><?= $izin; ?></td>
                        </tr>

                        <tr>
                            <td>Total Sakit</td>
                            <td class="num text-warning fw-bold"><?= $sakit; ?></td>
                        </tr>

                        <tr>
                            <td>Total Alpha</td>
                            <td class="num text-danger fw-bold"><?= $alpha; ?></td>
                        </tr>

                        <tr>
                            <td>Belum Diabsen</td>
                            <td class="num fw-bold"><?= $belum; ?></td>
                        </tr>

                    </tbody>

                </table>

            </div>

            <div style="padding:18px 20px">

                <div class="d-flex justify-content-between align-items-center">
                    <strong>Persentase Kehadiran</strong>
                    <strong class="text-primary"><?= $persentase; ?>%</strong>
                </div>

                <div class="progress">
                    <div class="progress-bar"
                         style="width:<?= $persentase; ?>%">
                    </div>
                </div>

            </div>

        </div>

        <div class="catatan">
            <strong>Catatan:</strong><br>
            Persentase kehadiran dihitung dari jumlah hadir dibagi hari efektif.
            Sabtu dan Minggu tidak dihitung sebagai hari pembelajaran.
            Tanggal setelah hari ini tidak dimasukkan dalam perhitungan.
        </div>

        <div class="mt-3">
            <a href="index.php?id_siswa=<?= $id_siswa; ?>"
               class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i>
                Kembali ke Absensi
            </a>
        </div>

    </div>

</div>

<?php include '../../templates/footer.php'; ?>
