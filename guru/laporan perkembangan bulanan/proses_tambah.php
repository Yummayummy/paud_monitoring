<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

/* ==========================================================
   PROSES TAMBAH LAPORAN PERKEMBANGAN BULANAN
   Satu kali submit menyimpan 4 aspek dalam 1 transaksi.
========================================================== */

/* Hanya menerima POST */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tambah.php');
    exit;
}

/* Tampilkan pesan lalu kembali ke halaman sebelumnya */
function kembali_dengan_pesan($pesan)
{
    echo "<script>
        alert(" . json_encode($pesan) . ");
        window.history.back();
    </script>";
    exit;
}

/* ==========================================================
   VALIDASI CSRF
========================================================== */

$token = (string) ($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_laporan_bulanan']) ||
    !hash_equals($_SESSION['csrf_laporan_bulanan'], $token)
) {
    kembali_dengan_pesan(
        'Permintaan tidak valid atau sesi telah kedaluwarsa. Silakan ulangi.'
    );
}

/* ==========================================================
   DAFTAR PILIHAN YANG DIIZINKAN
========================================================== */

$daftarBulan = [
    'Januari'   => 1,
    'Februari'  => 2,
    'Maret'     => 3,
    'April'     => 4,
    'Mei'       => 5,
    'Juni'      => 6,
    'Juli'      => 7,
    'Agustus'   => 8,
    'September' => 9,
    'Oktober'   => 10,
    'November'  => 11,
    'Desember'  => 12,
];

$daftarSemester = [
    'Semester 1',
    'Semester 2'
];

/* Nama aspek harus sesuai dengan nilai di database */
$daftarAspek = [
    'kognitif'         => 'Kognitif',
    'motorik'          => 'Motorik',
    'sosial emosional' => 'Sosial Emosional',
    'agama'            => 'Agama',
];

$daftarCapaian = [
    'BSB',
    'BSH',
    'MB',
    'BB'
];

/* ==========================================================
   AMBIL DAN VALIDASI DATA UMUM
========================================================== */

$id_siswa = filter_var(
    $_POST['id_siswa'] ?? null,
    FILTER_VALIDATE_INT
);

$semester  = trim($_POST['semester'] ?? '');
$namaBulan = trim($_POST['bulan'] ?? '');

$tahun = filter_var(
    $_POST['tahun'] ?? null,
    FILTER_VALIDATE_INT
);

$berat_badan = (
    ($_POST['berat_badan'] ?? '') !== ''
) ? filter_var($_POST['berat_badan'], FILTER_VALIDATE_FLOAT) : null;

$tinggi_badan = (
    ($_POST['tinggi_badan'] ?? '') !== ''
) ? filter_var($_POST['tinggi_badan'], FILTER_VALIDATE_FLOAT) : null;

/* Validasi siswa */
if ($id_siswa === false || $id_siswa === null || $id_siswa < 1) {
    kembali_dengan_pesan('Siswa belum dipilih.');
}

/* Validasi semester */
if (!in_array($semester, $daftarSemester, true)) {
    kembali_dengan_pesan('Semester tidak valid.');
}

/* Validasi bulan */
$nomorBulan = $daftarBulan[$namaBulan] ?? 0;

if ($nomorBulan === 0) {
    kembali_dengan_pesan('Bulan tidak valid.');
}

/* Validasi tahun */
if ($tahun === false || $tahun === null || $tahun < 2000 || $tahun > 2100) {
    kembali_dengan_pesan('Tahun tidak valid.');
}

/* Validasi berat badan */
if (
    $berat_badan === false ||
    ($berat_badan !== null && ($berat_badan <= 0 || $berat_badan > 200))
) {
    kembali_dengan_pesan('Berat badan tidak valid. Isi antara 0 - 200 kg.');
}

/* Validasi tinggi badan */
if (
    $tinggi_badan === false ||
    ($tinggi_badan !== null && ($tinggi_badan <= 0 || $tinggi_badan > 200))
) {
    kembali_dengan_pesan('Tinggi badan tidak valid. Isi antara 0 - 200 cm.');
}

/* ==========================================================
   AMBIL DAN VALIDASI SEMUA ASPEK
========================================================== */

$capaianPost = is_array($_POST['capaian'] ?? null)
    ? $_POST['capaian']
    : [];

$catatanPost = is_array($_POST['catatan'] ?? null)
    ? $_POST['catatan']
    : [];

$dataAspek = [];

foreach ($daftarAspek as $aspek => $label) {

    $slug = str_replace(' ', '_', $aspek);

    $capaian = is_string($capaianPost[$slug] ?? null)
        ? trim($capaianPost[$slug])
        : '';

    $catatan = is_string($catatanPost[$slug] ?? null)
        ? trim($catatanPost[$slug])
        : '';

    if (!in_array($capaian, $daftarCapaian, true)) {
        kembali_dengan_pesan(
            'Capaian untuk aspek ' . $label . ' belum dipilih.'
        );
    }

    $dataAspek[$aspek] = [
        'capaian' => $capaian,
        'catatan' => $catatan
    ];
}

/* ==========================================================
   PASTIKAN SISWA TERDAFTAR
========================================================== */

$stmtSiswa = mysqli_prepare(
    $conn,
    "SELECT id_siswa
     FROM siswa
     WHERE id_siswa = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmtSiswa, "i", $id_siswa);
mysqli_stmt_execute($stmtSiswa);

$adaSiswa = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtSiswa)
);

mysqli_stmt_close($stmtSiswa);

if (!$adaSiswa) {
    kembali_dengan_pesan('Data siswa tidak ditemukan.');
}

/* ==========================================================
   CEGAH DUPLIKAT LAPORAN
========================================================== */

$ym = sprintf('%04d-%02d', $tahun, $nomorBulan);
$bulanTanggal = $ym . '-01';

$stmtCek = mysqli_prepare(
    $conn,
    "SELECT aspek_perkembangan
     FROM laporan_perkembangan
     WHERE id_siswa = ?
     AND DATE_FORMAT(bulan, '%Y-%m') = ?"
);

mysqli_stmt_bind_param($stmtCek, "is", $id_siswa, $ym);
mysqli_stmt_execute($stmtCek);

$resCek = mysqli_stmt_get_result($stmtCek);

$sudahAda = [];

while ($r = mysqli_fetch_assoc($resCek)) {

    $kunci = strtolower(trim($r['aspek_perkembangan']));

    if (isset($daftarAspek[$kunci])) {
        $sudahAda[] = $daftarAspek[$kunci];
    }
}

mysqli_stmt_close($stmtCek);

if (count($sudahAda) > 0) {

    kembali_dengan_pesan(
        'Laporan siswa ini untuk ' . $namaBulan . ' ' . $tahun .
        ' sudah memiliki aspek: ' .
        implode(', ', array_unique($sudahAda)) .
        '. Silakan ubah melalui tombol Edit pada halaman daftar laporan.'
    );
}

/* ==========================================================
   SIMPAN SEMUA ASPEK DALAM SATU TRANSAKSI
========================================================== */

try {

    mysqli_begin_transaction($conn);

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO laporan_perkembangan
            (
                id_siswa,
                bulan,
                semester,
                berat_badan,
                tinggi_badan,
                aspek_perkembangan,
                capaian,
                catatan_guru
            )
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );

    foreach ($dataAspek as $aspek => $isi) {

        $capaian = $isi['capaian'];
        $catatan = $isi['catatan'];

        mysqli_stmt_bind_param(
            $stmt,
            "issddsss",
            $id_siswa,
            $bulanTanggal,
            $semester,
            $berat_badan,
            $tinggi_badan,
            $aspek,
            $capaian,
            $catatan
        );

        mysqli_stmt_execute($stmt);
    }

    mysqli_stmt_close($stmt);

    mysqli_commit($conn);

} catch (mysqli_sql_exception $e) {

    mysqli_rollback($conn);

    error_log('Gagal menyimpan laporan perkembangan bulanan: ' . $e->getMessage());

    kembali_dengan_pesan(
        'Gagal menyimpan laporan perkembangan. Silakan periksa kembali data dan coba lagi.'
    );
}

/* ==========================================================
   NOTIFIKASI BERHASIL
========================================================== */

/* Perbarui token setelah proses berhasil */
$_SESSION['csrf_laporan_bulanan'] = bin2hex(random_bytes(32));

header('Location: index.php?' . http_build_query([
    'status' => 'tambah_sukses',
    'bulan'  => $nomorBulan,
    'tahun'  => $tahun
]));

exit;
