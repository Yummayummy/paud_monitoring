<?php

include '../../config/auth.php';
include '../../config/database.php';
include 'upload_foto.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

function redirect_evaluasi($idSiswa, $semester, $tahun, $status)
{
    $params = [
        'semester' => $semester,
        'tahun'    => $tahun,
        'id_siswa' => $idSiswa,
        'status'   => $status,
    ];

    header('Location: index.php?' . http_build_query($params) . '#evaluasi-semester');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/* Jika total upload melebihi post_max_size, PHP mengosongkan $_POST */
if (empty($_POST)) {
    echo "<script>
        alert('Data tidak terkirim. Total ukuran foto terlalu besar, kurangi jumlah atau ukuran foto.');
        window.history.back();
    </script>";
    exit;
}

$daftarSemester = ['Semester 1', 'Semester 2'];
$daftarAspek    = [
    'kognitif'         => 'Kognitif',
    'motorik'          => 'Motorik',
    'sosial emosional' => 'Sosial Emosional',
    'agama'            => 'Agama',
];

$idSiswa  = filter_var($_POST['id_siswa'] ?? null, FILTER_VALIDATE_INT);
$semester = is_string($_POST['semester'] ?? null) ? trim($_POST['semester']) : '';
$tahun    = filter_var($_POST['tahun'] ?? null, FILTER_VALIDATE_INT);

if (
    $idSiswa === false || $idSiswa === null || $idSiswa < 1 ||
    !in_array($semester, $daftarSemester, true) ||
    $tahun === false || $tahun === null || $tahun < 2000 || $tahun > 2100
) {
    header('Location: index.php');
    exit;
}

$token = (string) ($_POST['csrf_token'] ?? '');
if (
    empty($_SESSION['csrf_evaluasi_semester']) ||
    !hash_equals($_SESSION['csrf_evaluasi_semester'], $token)
) {
    redirect_evaluasi($idSiswa, $semester, $tahun, 'evaluasi_csrf');
}

/* Pastikan siswa terdaftar */
$stmtSiswa = mysqli_prepare($conn, "SELECT id_siswa FROM siswa WHERE id_siswa = ? LIMIT 1");
mysqli_stmt_bind_param($stmtSiswa, 'i', $idSiswa);
mysqli_stmt_execute($stmtSiswa);
$adaSiswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtSiswa));
mysqli_stmt_close($stmtSiswa);

if (!$adaSiswa) {
    header('Location: index.php');
    exit;
}

/* Pastikan ada data laporan semester siswa ini */
$stmtCek = mysqli_prepare(
    $conn,
    "SELECT 1 FROM laporan_perkembangan
     WHERE id_siswa = ? AND semester = ? AND YEAR(bulan) = ?
     LIMIT 1"
);
mysqli_stmt_bind_param($stmtCek, 'isi', $idSiswa, $semester, $tahun);
mysqli_stmt_execute($stmtCek);
$adaLaporan = mysqli_fetch_row(mysqli_stmt_get_result($stmtCek));
mysqli_stmt_close($stmtCek);

if (!$adaLaporan) {
    redirect_evaluasi($idSiswa, $semester, $tahun, 'evaluasi_kosong');
}

$evaluasiPost = is_array($_POST['evaluasi'] ?? null) ? $_POST['evaluasi'] : [];
$folder       = __DIR__ . '/../../uploads/laporan_semester/';

try {
    mysqli_begin_transaction($conn);

    $stmtUpdate = mysqli_prepare(
        $conn,
        "UPDATE laporan_perkembangan
         SET evaluasi_semester = ?
         WHERE id_siswa = ?
           AND semester = ?
           AND YEAR(bulan) = ?
           AND LOWER(TRIM(aspek_perkembangan)) = ?"
    );

    foreach ($daftarAspek as $aspek => $label) {
        $slug = str_replace(' ', '_', $aspek);

        if (!array_key_exists($slug, $evaluasiPost)) {
            continue;
        }

        $teks  = trim((string) $evaluasiPost[$slug]);
        $nilai = ($teks !== '') ? $teks : null;

        mysqli_stmt_bind_param($stmtUpdate, 'sisis', $nilai, $idSiswa, $semester, $tahun, $aspek);
        mysqli_stmt_execute($stmtUpdate);
    }

    mysqli_stmt_close($stmtUpdate);
    mysqli_commit($conn);
} catch (mysqli_sql_exception $e) {
    mysqli_rollback($conn);
    error_log('Gagal menyimpan evaluasi semester: ' . $e->getMessage());
    redirect_evaluasi($idSiswa, $semester, $tahun, 'evaluasi_gagal');
}

/* Hapus foto yang dicentang */
if (!empty($_POST['hapus_foto']) && is_array($_POST['hapus_foto'])) {
    foreach ($_POST['hapus_foto'] as $idFoto) {
        hapus_foto_aspek_semester($conn, (int) $idFoto, $idSiswa, $semester, $tahun, $folder);
    }
}

/* Simpan foto baru per aspek */
$gagalFoto = [];
foreach ($daftarAspek as $aspek => $label) {
    $slug  = str_replace(' ', '_', $aspek);
    $hasil = simpan_foto_aspek_semester($conn, $idSiswa, $semester, $tahun, $aspek, $slug, $folder);
    foreach ($hasil['gagal'] as $err) {
        $gagalFoto[] = $label . ' - ' . $err;
    }
}

$_SESSION['csrf_evaluasi_semester'] = bin2hex(random_bytes(32));

if (count($gagalFoto) > 0) {
    $_SESSION['eval_foto_error'] = $gagalFoto;
    redirect_evaluasi($idSiswa, $semester, $tahun, 'evaluasi_foto_parsial');
}

redirect_evaluasi($idSiswa, $semester, $tahun, 'evaluasi_sukses');
