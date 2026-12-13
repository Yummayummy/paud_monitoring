
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../../config/auth.php';
include '../../config/database.php';
include 'upload_foto.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/* Validasi CSRF */
if (
    empty($_SESSION['csrf_kegiatan']) ||
    !hash_equals(
        $_SESSION['csrf_kegiatan'],
        (string) ($_POST['csrf_token'] ?? '')
    )
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg' => 'Permintaan tidak valid. Silakan muat ulang halaman.'
    ];

    header('Location: index.php');
    exit;
}

/* Validasi ID */
$id = filter_var(
    $_POST['id_kegiatan'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg' => 'Data kegiatan tidak valid.'
    ];

    header('Location: index.php');
    exit;
}

/* Ambil guru berdasarkan akun login */
$id_user = (int) $_SESSION['id_user'];

$stmtGuru = mysqli_prepare(
    $conn,
    "SELECT id_guru FROM guru WHERE id_user = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmtGuru, "i", $id_user);
mysqli_stmt_execute($stmtGuru);

$guru = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmtGuru)
);

mysqli_stmt_close($stmtGuru);

$id_guru = (int) ($guru['id_guru'] ?? 0);

if ($id_guru < 1) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg' => 'Data guru tidak ditemukan.'
    ];

    header('Location: index.php');
    exit;
}

/* Pastikan kegiatan milik guru yang sedang login */
$stmt = mysqli_prepare(
    $conn,
    "SELECT id_kegiatan, foto
     FROM kegiatan_pembelajaran
     WHERE id_kegiatan = ? AND id_guru = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "ii", $id, $id_guru);
mysqli_stmt_execute($stmt);

$kegiatan = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

if (!$kegiatan) {
    $_SESSION['flash'] = [
        'type' => 'warning',
        'msg' => 'Kegiatan tidak ditemukan atau bukan milik akun Anda.'
    ];

    header('Location: index.php');
    exit;
}

/* Hapus seluruh foto */
$folder = __DIR__ . '/../../uploads/kegiatan/';

hapus_semua_foto_kegiatan($conn, $id, $folder);

/* Hapus foto utama lama jika masih ada */
if (!empty($kegiatan['foto'])) {
    $pathLama = rtrim($folder, '/\\')
        . '/' . basename($kegiatan['foto']);

    if (is_file($pathLama)) {
        unlink($pathLama);
    }
}

/* Hapus data kegiatan */
$del = mysqli_prepare(
    $conn,
    "DELETE FROM kegiatan_pembelajaran
     WHERE id_kegiatan = ? AND id_guru = ?"
);

mysqli_stmt_bind_param($del, "ii", $id, $id_guru);
mysqli_stmt_execute($del);

$berhasil = mysqli_stmt_affected_rows($del) > 0;

mysqli_stmt_close($del);

/* Notifikasi */
if ($berhasil) {
    $_SESSION['flash'] = [
        'type' => 'success',
        'msg' => 'Kegiatan pembelajaran berhasil dihapus.'
    ];
} else {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg' => 'Kegiatan gagal dihapus.'
    ];
}

$_SESSION['csrf_kegiatan'] = bin2hex(random_bytes(32));

header('Location: index.php');
exit;
