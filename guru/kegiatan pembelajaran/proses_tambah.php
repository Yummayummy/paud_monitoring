<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include '../../config/auth.php';
include '../../config/database.php';
include 'upload_foto.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tambah.php');
    exit;
}

if (
    empty($_SESSION['csrf_kegiatan']) ||
    !hash_equals(
        $_SESSION['csrf_kegiatan'],
        (string) ($_POST['csrf_token'] ?? '')
    )
) {
    $_SESSION['flash'] = [
        'type' => 'danger',
        'msg' => 'Sesi formulir tidak valid. Silakan muat ulang halaman.'
    ];

    header('Location: tambah.php');
    exit;
}

/* ==========================================================
   AMBIL ID GURU DARI USER YANG LOGIN
========================================================== */

$id_user = (int) $_SESSION['id_user'];

$stmtGuru = mysqli_prepare($conn, "SELECT id_guru FROM guru WHERE id_user = ? LIMIT 1");
mysqli_stmt_bind_param($stmtGuru, "i", $id_user);
mysqli_stmt_execute($stmtGuru);
$guru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtGuru));
mysqli_stmt_close($stmtGuru);

if (!$guru) {
    echo "<script>
            alert('Data guru tidak ditemukan untuk akun ini.');
            window.location='index.php';
          </script>";
    exit;
}

$id_guru = (int) $guru['id_guru'];

/* ==========================================================
   VALIDASI INPUT
========================================================== */

$tanggal   = trim($_POST['tanggal'] ?? '');
$tema      = trim($_POST['tema'] ?? '');
$deskripsi = trim($_POST['deskripsi'] ?? '');

$d = DateTime::createFromFormat('Y-m-d', $tanggal);
$tanggalValid = $d && $d->format('Y-m-d') === $tanggal;

if (!$tanggalValid || $tema === '' || $deskripsi === '') {
    echo "<script>
            alert('Tanggal, tema, dan deskripsi wajib diisi dengan benar.');
            window.location='tambah.php';
          </script>";
    exit;
}

/* ==========================================================
   SIMPAN KEGIATAN
   Kolom foto diisi kosong dulu, nanti diisi foto pertama
   supaya halaman lain yang masih memakai kolom foto tetap jalan.
========================================================== */

$stmt = mysqli_prepare($conn, "
    INSERT INTO kegiatan_pembelajaran (id_guru, tanggal, tema, deskripsi, foto)
    VALUES (?, ?, ?, ?, '')
");
mysqli_stmt_bind_param($stmt, "isss", $id_guru, $tanggal, $tema, $deskripsi);
mysqli_stmt_execute($stmt);
$id_kegiatan = mysqli_insert_id($conn);
mysqli_stmt_close($stmt);

/* ==========================================================
   SIMPAN FOTO (BANYAK)
========================================================== */

$hasil = simpan_foto_kegiatan(
    $conn,
    $id_kegiatan,
    __DIR__ . '/../../uploads/kegiatan/'
);

/* Foto pertama dijadikan foto utama di kolom foto */
if ($hasil['tersimpan'] > 0) {
    $upd = mysqli_prepare($conn, "
        UPDATE kegiatan_pembelajaran
        SET foto = (
            SELECT nama_file FROM kegiatan_foto
            WHERE id_kegiatan = ?
            ORDER BY id_foto ASC
            LIMIT 1
        )
        WHERE id_kegiatan = ?
    ");
    mysqli_stmt_bind_param($upd, "ii", $id_kegiatan, $id_kegiatan);
    mysqli_stmt_execute($upd);
    mysqli_stmt_close($upd);
}

/* ==========================================================
   NOTIFIKASI HASIL SIMPAN
========================================================== */

if (count($hasil['gagal']) > 0) {

    $_SESSION['flash'] = [
        'type' => 'warning',
        'msg' => 'Kegiatan berhasil disimpan, tetapi beberapa foto gagal diunggah: '
            . implode(', ', $hasil['gagal'])
    ];

} else {

    $_SESSION['flash'] = [
        'type' => 'success',
        'msg' => 'Kegiatan pembelajaran berhasil ditambahkan.'
    ];

}

$_SESSION['csrf_kegiatan'] = bin2hex(random_bytes(32));

header('Location: index.php');
exit;