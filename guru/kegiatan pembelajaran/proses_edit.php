<?php

include '../../config/auth.php';
include '../../config/database.php';
include 'upload_foto.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$folder = __DIR__ . '/../../uploads/kegiatan/';

/* Hanya menerima POST */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/* Jika total ukuran upload melebihi post_max_size, PHP mengosongkan $_POST */
if (empty($_POST)) {
    echo "<script>
            alert('Data tidak terkirim. Total ukuran foto terlalu besar, kurangi jumlah atau ukuran foto.');
            window.history.back();
          </script>";
    exit;
}

$id = filter_var($_POST['id_kegiatan'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    header('Location: index.php');
    exit;
}

/* ==========================================================
   CEK KEPEMILIKAN: hanya guru pemilik yang boleh mengubah
========================================================== */

$id_user = (int) $_SESSION['id_user'];

$stmtGuru = mysqli_prepare($conn, "SELECT id_guru FROM guru WHERE id_user = ? LIMIT 1");
mysqli_stmt_bind_param($stmtGuru, "i", $id_user);
mysqli_stmt_execute($stmtGuru);
$guru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtGuru));
mysqli_stmt_close($stmtGuru);

$id_guru = (int) ($guru['id_guru'] ?? 0);

$stmtCek = mysqli_prepare($conn, "
    SELECT id_kegiatan FROM kegiatan_pembelajaran
    WHERE id_kegiatan = ? AND id_guru = ?
");
mysqli_stmt_bind_param($stmtCek, "ii", $id, $id_guru);
mysqli_stmt_execute($stmtCek);
$milikSendiri = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCek));
mysqli_stmt_close($stmtCek);

if (!$milikSendiri) {
    header('Location: index.php');
    exit;
}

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
            window.history.back();
          </script>";
    exit;
}

/* ==========================================================
   UPDATE DATA KEGIATAN
========================================================== */

$stmt = mysqli_prepare($conn, "
    UPDATE kegiatan_pembelajaran
    SET tanggal = ?, tema = ?, deskripsi = ?
    WHERE id_kegiatan = ? AND id_guru = ?
");
mysqli_stmt_bind_param($stmt, "sssii", $tanggal, $tema, $deskripsi, $id, $id_guru);
mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

/* ==========================================================
   HAPUS FOTO YANG DICENTANG
========================================================== */

if (!empty($_POST['hapus_foto']) && is_array($_POST['hapus_foto'])) {
    foreach ($_POST['hapus_foto'] as $id_foto) {
        hapus_foto_kegiatan($conn, (int) $id_foto, $id, $folder);
    }
}

/* ==========================================================
   TAMBAH FOTO BARU
========================================================== */

$hasil = simpan_foto_kegiatan($conn, $id, $folder);

/* ==========================================================
   SINKRONKAN FOTO UTAMA (kolom foto = foto pertama)
========================================================== */

$upd = mysqli_prepare($conn, "
    UPDATE kegiatan_pembelajaran
    SET foto = COALESCE((
        SELECT nama_file FROM kegiatan_foto
        WHERE id_kegiatan = ?
        ORDER BY id_foto ASC
        LIMIT 1
    ), '')
    WHERE id_kegiatan = ?
");
mysqli_stmt_bind_param($upd, "ii", $id, $id);
mysqli_stmt_execute($upd);
mysqli_stmt_close($upd);

/* ==========================================================
   SELESAI
========================================================== */

if (count($hasil['gagal']) > 0) {

    $pesan = "Perubahan tersimpan, tetapi beberapa foto gagal:\n- " . implode("\n- ", $hasil['gagal']);

    echo "<script>
            alert(" . json_encode($pesan) . ");
            window.location='edit.php?id=" . (int) $id . "';
          </script>";
    exit;
}

header('Location: index.php');
exit;