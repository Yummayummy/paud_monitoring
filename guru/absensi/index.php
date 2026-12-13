<?php
include '../../config/auth.php';
include '../../config/database.php';

/* ==========================
   FILTER TANGGAL
========================== */

date_default_timezone_set('Asia/Jakarta');

$hariIni       = date('Y-m-d');
$filterTanggal = isset($_GET['tanggal']) ? trim($_GET['tanggal']) : $hariIni;

$d = DateTime::createFromFormat('Y-m-d', $filterTanggal);
$isValidDate = $d && $d->format('Y-m-d') === $filterTanggal;

if (!$isValidDate) {
    $filterTanggal = $hariIni;
}

$isHariIni = ($filterTanggal === $hariIni);

/* ==========================
   DATA ABSENSI HARIAN
========================== */

$stmt = mysqli_prepare($conn, "
    SELECT absensi.*, siswa.nama_siswa
    FROM absensi
    LEFT JOIN siswa ON absensi.id_siswa = siswa.id_siswa
    WHERE absensi.tanggal = ?
    ORDER BY siswa.nama_siswa ASC
");

mysqli_stmt_bind_param($stmt, "s", $filterTanggal);
mysqli_stmt_execute($stmt);
$query = mysqli_stmt_get_result($stmt);

$totalData = mysqli_num_rows($query);

/* ==========================
   HITUNG STATISTIK HARIAN
========================== */

$hadir = 0;
$izin  = 0;
$sakit = 0;
$alpa  = 0;
$rows  = [];

while ($data = mysqli_fetch_assoc($query)) {
    $rows[] = $data;

    if ($data['status_kehadiran'] === 'hadir') {
        $hadir++;
    } elseif ($data['status_kehadiran'] === 'izin') {
        $izin++;
    } elseif ($data['status_kehadiran'] === 'sakit') {
        $sakit++;
    } elseif ($data['status_kehadiran'] === 'alpa') {
        $alpa++;
    }
}

/* ==========================
   REKAP ABSENSI MINGGUAN
========================== */

$namaHariIndo = [
    'Sunday'    => 'Minggu',
    'Monday'    => 'Senin',
    'Tuesday'   => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday'  => 'Kamis',
    'Friday'    => 'Jumat',
    'Saturday'  => 'Sabtu'
];

$totalSiswa = 0;

$qSiswa = mysqli_query($conn, "SELECT COUNT(*) AS total FROM siswa");

if ($qSiswa) {
    $rowSiswa = mysqli_fetch_assoc($qSiswa);
    $totalSiswa = (int) ($rowSiswa['total'] ?? 0);
}

// Senin minggu berjalan
$seninIni = date('Y-m-d', strtotime('monday this week'));

// Ambil minggu pilihan
$mingguInput = isset($_GET['minggu']) ? trim($_GET['minggu']) : '';
$dm = DateTime::createFromFormat('Y-m-d', $mingguInput);

if ($dm && $dm->format('Y-m-d') === $mingguInput) {
    $senin = date(
        'Y-m-d',
        strtotime('monday this week', strtotime($mingguInput))
    );
} else {
    $senin = $seninIni;
}

// Batasi agar tidak melihat minggu depan
if ($senin > $seninIni) {
    $senin = $seninIni;
}

$isMingguIni     = ($senin === $seninIni);
$seninSebelumnya = date('Y-m-d', strtotime($senin . ' -7 days'));
$seninBerikutnya = date('Y-m-d', strtotime($senin . ' +7 days'));
$adaBerikutnya   = ($seninBerikutnya <= $seninIni);

// URL navigasi
function url_rekap($tanggal, $minggu, $anchor = '')
{
    return '?' . http_build_query([
        'tanggal' => $tanggal,
        'minggu'  => $minggu
    ]) . ($anchor !== '' ? '#' . $anchor : '');
}

// Siapkan tujuh hari
$rekap = [];

for ($i = 0; $i < 7; $i++) {
    $tgl = date('Y-m-d', strtotime($senin . " +$i days"));

    $rekap[$tgl] = [
        'hadir' => 0,
        'izin'  => 0,
        'sakit' => 0,
        'alpa'  => 0,
        'total' => 0
    ];
}

$awalRekap  = $senin;
$akhirRekap = date('Y-m-d', strtotime($senin . ' +6 days'));

/* ==========================
   QUERY REKAP MINGGUAN
========================== */

$stmtRekap = mysqli_prepare($conn, "
    SELECT
        tanggal,
        COUNT(*) AS jumlah,
        SUM(status_kehadiran = 'hadir') AS hadir,
        SUM(status_kehadiran = 'izin') AS izin,
        SUM(status_kehadiran = 'sakit') AS sakit,
        SUM(status_kehadiran = 'alpa') AS alpa
    FROM absensi
    WHERE tanggal BETWEEN ? AND ?
    GROUP BY tanggal
");

if ($stmtRekap) {
    mysqli_stmt_bind_param($stmtRekap, "ss", $awalRekap, $akhirRekap);
    mysqli_stmt_execute($stmtRekap);

    $resRekap = mysqli_stmt_get_result($stmtRekap);

    while ($r = mysqli_fetch_assoc($resRekap)) {
        if (isset($rekap[$r['tanggal']])) {
            $rekap[$r['tanggal']] = [
                'hadir' => (int) $r['hadir'],
                'izin'  => (int) $r['izin'],
                'sakit' => (int) $r['sakit'],
                'alpa'  => (int) $r['alpa'],
                'total' => (int) $r['jumlah']
            ];
        }
    }

    mysqli_stmt_close($stmtRekap);
}

/* ==========================
   DAFTAR SELURUH SISWA
========================== */

$daftarSiswa = [];

$qDaftarSiswa = mysqli_query($conn, "
    SELECT id_siswa, nama_siswa, nis
    FROM siswa
    ORDER BY nama_siswa ASC
");

while ($s = mysqli_fetch_assoc($qDaftarSiswa)) {
    $daftarSiswa[] = $s;
}

include '../../templates/header.php';
?>

<style>

.content{
    background:#f5f6fa;
    min-height:100vh;
    padding:16px 22px;
}

.page-subtitle{
    color:#8a92a6;
    font-size:12px;
    letter-spacing:.3px;
    text-transform:uppercase;
    margin-bottom:2px;
}

.page-title{
    font-weight:700;
    font-size:22px;
    color:#1e2129;
}

.card{
    border:none;
    border-radius:12px;
}

/* Kartu statistik */

.stat-card{
    box-shadow:0 3px 10px rgba(0,0,0,.06);
    transition:transform .15s ease;
}

.stat-card:hover{
    transform:translateY(-1px);
}

.stat-card .card-body{
    padding:10px 14px;
    gap:10px !important;
}

.stat-icon{
    width:36px;
    height:36px;
    border-radius:10px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:15px;
    font-weight:700;
    flex-shrink:0;
}

.stat-value{
    font-size:22px;
    font-weight:700;
    line-height:1.2;
    margin:0;
}

.stat-label{
    color:#8a92a6;
    font-size:11px;
    font-weight:600;
    text-transform:uppercase;
    letter-spacing:.4px;
}

/* Kartu tabel */

.table-card{
    box-shadow:0 3px 10px rgba(0,0,0,.06);
}

.table-card .card-header{
    padding:10px 16px !important;
}

.table-card .card-header h5{
    font-size:15px;
}

.table th{
    background:#f8f9fa;
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:.3px;
    color:#8a92a6;
    font-weight:600;
    border-bottom:1px solid #eef0f4;
}

.table td,
.table th{
    vertical-align:middle;
    padding:8px 14px;
    font-size:13px;
}

.table tbody tr:hover{
    background:#f9fafc;
}

.badge{
    padding:5px 12px;
    border-radius:20px;
    font-size:11px;
    font-weight:600;
}

.btn-primary{
    border-radius:8px;
    font-weight:600;
    font-size:13px;
    padding:7px 14px;
}

.btn-sm{
    border-radius:7px;
    font-weight:600;
    font-size:12px;
    padding:3px 10px;
}

.empty-state{
    padding:30px 20px;
    text-align:center;
    color:#8a92a6;
}

/* Search bar */

.search-bar{
    background:#fff;
    border-radius:12px;
    box-shadow:0 3px 10px rgba(0,0,0,.06);
    padding:10px 16px;
}

.search-bar .form-label{
    font-size:11px;
    font-weight:600;
    color:#8a92a6;
    text-transform:uppercase;
    letter-spacing:.3px;
    margin-bottom:3px;
}

.search-bar .form-control{
    border-radius:8px;
    font-size:13px;
    padding:5px 10px;
}

.search-bar .btn-outline-secondary{
    font-size:13px;
    padding:7px 14px;
    border-radius:8px;
}

.filter-info{
    font-size:12px;
    color:#8a92a6;
}

/* Rekap mingguan */

.rekap-card{
    box-shadow:0 3px 10px rgba(0,0,0,.06);
    margin-top:16px;
    scroll-margin-top:12px;
}

.rekap-card .card-header{
    padding:10px 16px !important;
}

.rekap-aktif{
    background:#eef5ff !important;
}

.rekap-angka{
    font-weight:700;
}

.rekap-kosong{
    color:#a0a7b8;
    font-size:12px;
}

/* Navigasi minggu */

.rekap-nav{
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:8px;
    padding:10px 16px;
    background:#fafbfd;
    border-bottom:1px solid #eef0f4;
}

.rekap-pilih{
    display:flex;
    align-items:center;
    gap:6px;
    margin:0 0 0 auto;
}

.rekap-pilih label{
    font-size:12px;
    color:#8a92a6;
    margin:0;
}

.rekap-pilih input[type=date]{
    width:auto;
    font-size:12px;
}

/* Border hitam */

.card,
.search-bar{
    border:2px solid #000;
}

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../sidebar_guru.php'; ?>

<div class="content flex-grow-1">

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">

    <div>
        <div class="page-subtitle">Kelola Absensi</div>
        <h2 class="page-title mb-0">Catat Kehadiran Siswa</h2>
    </div>

    <div class="d-flex gap-2 flex-wrap">

        <a href="rekap_mingguan.php" class="btn btn-info text-white">
            <i class="bi bi-calendar-week"></i>
            Rekap Mingguan
        </a>

        <a href="laporan_bulanan.php" class="btn btn-success">
            <i class="bi bi-file-earmark-bar-graph"></i>
            Laporan Bulanan
        </a>

        <a href="laporan_semester.php" class="btn btn-dark">
            <i class="bi bi-calendar3"></i>
            Rekap Semester
        </a>

        <a href="tambah.php" class="btn btn-primary">
            + Input Absensi
        </a>

    </div>

</div>

<!-- FILTER TANGGAL -->

<div class="search-bar mb-3">

    <form method="GET" class="row g-2 align-items-end">

        <input type="hidden" name="minggu"
            value="<?= htmlspecialchars($senin); ?>">

        <div class="col-md-4 col-sm-6">
            <label class="form-label">Cari Berdasarkan Tanggal</label>

            <input type="date"
                name="tanggal"
                class="form-control"
                value="<?= htmlspecialchars($filterTanggal); ?>">
        </div>

        <div class="col-md-auto col-sm-6 d-flex gap-2">

            <button type="submit" class="btn btn-primary">
                Cari
            </button>

            <?php if (!$isHariIni): ?>
                <a href="<?= basename($_SERVER['PHP_SELF']); ?>"
                    class="btn btn-outline-secondary">
                    Hari Ini
                </a>
            <?php endif; ?>

        </div>

        <div class="col-md-auto ms-md-auto">
            <span class="filter-info">
                Menampilkan data tanggal
                <strong>
                    <?= date('d M Y', strtotime($filterTanggal)); ?>
                </strong>
                <?= $isHariIni ? '(hari ini)' : ''; ?>
            </span>
        </div>

    </form>

</div>

<!-- STATISTIK HARIAN -->

<div class="row">

    <div class="col-md-3 mb-3">
        <div class="card stat-card">
            <div class="card-body">
                <div class="stat-label">Hadir</div>
                <h3 class="stat-value text-primary"><?= $hadir; ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3 mb-3">
        <div class="card stat-card">
            <div class="card-body">
                <div class="stat-label">Izin</div>
                <h3 class="stat-value text-success"><?= $izin; ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3 mb-3">
        <div class="card stat-card">
            <div class="card-body">
                <div class="stat-label">Sakit</div>
                <h3 class="stat-value text-warning"><?= $sakit; ?></h3>
            </div>
        </div>
    </div>

    <div class="col-md-3 mb-3">
        <div class="card stat-card">
            <div class="card-body">
                <div class="stat-label">Alpa</div>
                <h3 class="stat-value text-danger"><?= $alpa; ?></h3>
            </div>
        </div>
    </div>

</div>

<!-- DETAIL HARIAN -->

<div class="card table-card">

    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">

        <h5 class="mb-0 fw-bold">Detail Harian</h5>

        <span class="text-muted small">
            <?= (int) $totalData; ?> data
        </span>

    </div>

    <div class="card-body p-0">

        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0">

                <thead>
                    <tr>
                        <th width="18%">Tanggal</th>
                        <th width="27%">Nama Siswa</th>
                        <th width="15%">Status</th>
                        <th>Keterangan</th>
                        <th width="15%">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($totalData > 0): ?>

                    <?php foreach ($rows as $data): ?>

                        <?php
                        $status = $data['status_kehadiran'];

                        $labelStatus = [
                            'hadir' => 'Hadir',
                            'izin'  => 'Izin',
                            'sakit' => 'Sakit',
                            'alpa'  => 'Alpa'
                        ];

                        $warnaStatus = [
                            'hadir' => 'bg-primary',
                            'izin'  => 'bg-success',
                            'sakit' => 'bg-warning text-dark',
                            'alpa'  => 'bg-danger'
                        ];

                        $label = $labelStatus[$status] ?? 'Tidak diketahui';
                        $warna = $warnaStatus[$status] ?? 'bg-secondary';
                        ?>

                        <tr>

                            <td class="text-muted">

                                <?php
                                if (
                                    !empty($data['tanggal']) &&
                                    $data['tanggal'] !== '0000-00-00'
                                ) {
                                    echo date('d M Y', strtotime($data['tanggal']));
                                } else {
                                    echo '<span class="text-danger">Tanggal tidak valid</span>';
                                }
                                ?>

                            </td>

                            <td class="fw-semibold">
                                <?= htmlspecialchars($data['nama_siswa'] ?? '-'); ?>
                            </td>

                            <td>
                                <span class="badge <?= $warna; ?>">
                                    <?= htmlspecialchars($label); ?>
                                </span>
                            </td>

                            <td class="text-muted">
                                <?= htmlspecialchars($data['keterangan'] ?? '-'); ?>
                            </td>

                            <td>

                                <div class="d-flex gap-2">

                                    <a href="edit.php?id=<?= (int) $data['id_absensi']; ?>"
                                        class="btn btn-sm btn-warning">
                                        Edit
                                    </a>

                                    <a href="hapus.php?id=<?= (int) $data['id_absensi']; ?>"
                                        class="btn btn-sm btn-danger"
                                        onclick="return confirm('Apakah Anda yakin ingin menghapus data ini?')">
                                        Hapus
                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                Belum ada data absensi pada tanggal ini.
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php include '../../templates/footer.php'; ?>