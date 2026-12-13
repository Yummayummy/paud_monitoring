<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ==========================================================
   HAPUS LAPORAN PERKEMBANGAN BULANAN (PHP native)

   GET  hapus.php?id=..  -> tampil halaman konfirmasi
   POST hapus.php        -> proses hapus, lalu kembali ke index.php
========================================================== */

$daftarNamaBulan = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

/* Token keamanan (anti CSRF) */

if (empty($_SESSION['csrf_hapus'])) {
    $_SESSION['csrf_hapus'] = bin2hex(random_bytes(32));
}

$metode = $_SERVER['REQUEST_METHOD'];
$sumber = ($metode === 'POST') ? $_POST : $_GET;

/* Filter bulan & tahun dibawa supaya tampilan kembali seperti semula */

$filterBulan = (isset($sumber['bulan']) && ctype_digit((string) $sumber['bulan'])) ? $sumber['bulan'] : '';
$filterTahun = (isset($sumber['tahun']) && ctype_digit((string) $sumber['tahun'])) ? $sumber['tahun'] : '';

function url_kembali($status, $bulan, $tahun)
{
    $param = [];

    if ($status !== '') { $param['status'] = $status; }
    if ($bulan  !== '') { $param['bulan']  = $bulan; }
    if ($tahun  !== '') { $param['tahun']  = $tahun; }

    return 'index.php' . (count($param) ? '?' . http_build_query($param) : '');
}

$id = filter_var($sumber['id'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    header('Location: ' . url_kembali('gagal', $filterBulan, $filterTahun));
    exit;
}


/* ==========================================================
   PROSES HAPUS (POST)
========================================================== */

if ($metode === 'POST') {

    $token = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_hapus'], $token)) {
        header('Location: ' . url_kembali('gagal', $filterBulan, $filterTahun));
        exit;
    }

    $status = 'gagal';

    try {
        $stmt = mysqli_prepare($conn, "
            DELETE FROM laporan_perkembangan
            WHERE id_laporan = ?
        ");
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);

        $status = (mysqli_stmt_affected_rows($stmt) > 0)
            ? 'hapus_sukses'
            : 'tidak_ditemukan';

        mysqli_stmt_close($stmt);

    } catch (mysqli_sql_exception $e) {
        $status = 'gagal';
    }

    header('Location: ' . url_kembali($status, $filterBulan, $filterTahun));
    exit;
}


/* ==========================================================
   HALAMAN KONFIRMASI (GET)
========================================================== */

$stmt = mysqli_prepare($conn, "
    SELECT laporan_perkembangan.*, siswa.nama_siswa
    FROM laporan_perkembangan
    LEFT JOIN siswa ON laporan_perkembangan.id_siswa = siswa.id_siswa
    WHERE laporan_perkembangan.id_laporan = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$laporan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$laporan) {
    header('Location: ' . url_kembali('tidak_ditemukan', $filterBulan, $filterTahun));
    exit;
}

$labelBulan = '-';
if (!empty($laporan['bulan']) && $laporan['bulan'] !== '0000-00-00') {
    $ts = strtotime($laporan['bulan']);
    $labelBulan = $daftarNamaBulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

$urlBatal = url_kembali('', $filterBulan, $filterTahun);

include '../../templates/header.php';
?>

<style>

.content{
    background:#f5f6fa;
    min-height:100vh;
    padding:25px 30px;
    min-width:0;
}

.konfirmasi-card{
    max-width:520px;
    margin:40px auto;
    background:#fff;
    border:2px solid #000;
    border-radius:18px;
    padding:28px 30px;
    text-align:center;
}

.konfirmasi-ikon{
    width:64px;
    height:64px;
    margin:0 auto 14px;
    border-radius:50%;
    background:#fef3c7;
    color:#d97706;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:30px;
}

.konfirmasi-card h3{
    margin:0 0 8px;
    font-weight:700;
    color:#1e2129;
    font-size:22px;
}

.konfirmasi-card p{
    color:#6b7280;
    font-size:14px;
    margin:0 0 18px;
}

.konfirmasi-detail{
    background:#f8f9fc;
    border-radius:12px;
    padding:12px 16px;
    margin-bottom:22px;
    text-align:left;
    font-size:14px;
}

.konfirmasi-detail div{
    display:flex;
    justify-content:space-between;
    gap:12px;
    padding:5px 0;
    border-bottom:1px solid #eef0f4;
}

.konfirmasi-detail div:last-child{ border-bottom:none; }
.konfirmasi-detail span{ color:#8a92a6; }
.konfirmasi-detail strong{ color:#1e2129; text-align:right; }

.konfirmasi-aksi{
    display:flex;
    gap:10px;
    justify-content:center;
    flex-wrap:wrap;
}

.konfirmasi-aksi form{ margin:0; }

.btn-ya-hapus{
    background:#dc2626;
    color:#fff;
    border:none;
    border-radius:10px;
    padding:10px 24px;
    font-weight:600;
    font-size:14px;
    cursor:pointer;
}

.btn-ya-hapus:hover{ background:#b91c1c; }

.btn-batal{
    display:inline-block;
    background:#f1f3f6;
    color:#374151;
    border-radius:10px;
    padding:10px 24px;
    font-weight:600;
    font-size:14px;
    text-decoration:none;
}

.btn-batal:hover{ background:#e5e7eb; color:#1e2129; }

</style>

<?php include '../../templates/navbar.php'; ?>

<div class="d-flex">

<?php include '../../guru/sidebar_guru.php'; ?>

<div class="content flex-grow-1">

    <div class="konfirmasi-card">

        <div class="konfirmasi-ikon">⚠</div>

        <h3>Hapus laporan ini?</h3>

        <p>
            Data yang dihapus tidak dapat dikembalikan.
            Apakah Anda yakin ingin menghapusnya?
        </p>

        <div class="konfirmasi-detail">
            <div>
                <span>Nama Siswa</span>
                <strong><?= htmlspecialchars($laporan['nama_siswa'] ?? '-'); ?></strong>
            </div>
            <div>
                <span>Bulan</span>
                <strong><?= htmlspecialchars($labelBulan); ?></strong>
            </div>
            <div>
                <span>Semester</span>
                <strong><?= htmlspecialchars($laporan['semester'] ?? '-'); ?></strong>
            </div>
            <div>
                <span>Aspek Perkembangan</span>
                <strong><?= htmlspecialchars(ucfirst($laporan['aspek_perkembangan'] ?? '-')); ?></strong>
            </div>
            <div>
                <span>Capaian</span>
                <strong><?= htmlspecialchars($laporan['capaian'] ?? '-'); ?></strong>
            </div>
        </div>

        <div class="konfirmasi-aksi">

            <a href="<?= htmlspecialchars($urlBatal); ?>" class="btn-batal">
                Batal
            </a>

            <form method="POST" action="hapus.php">
                <input type="hidden" name="id" value="<?= (int) $laporan['id_laporan']; ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_hapus']); ?>">
                <input type="hidden" name="bulan" value="<?= htmlspecialchars($filterBulan); ?>">
                <input type="hidden" name="tahun" value="<?= htmlspecialchars($filterTahun); ?>">

                <button type="submit" class="btn-ya-hapus">
                    Ya, Hapus
                </button>
            </form>

        </div>

    </div>

</div>

</div>

<?php include '../../templates/footer.php'; ?>