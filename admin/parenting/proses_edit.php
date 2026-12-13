<?php

include '../../config/auth.php';
include '../../config/database.php';

$id_parenting  = $_POST['id_parenting'] ?? null;
$judul         = $_POST['judul'] ?? '';
$deskripsi     = $_POST['deskripsi'] ?? '';
$nama_penulis  = $_POST['nama_penulis'] ?? '';
$kategori      = $_POST['kategori'] ?? '';
$sumber_link   = $_POST['sumber_link'] ?? '';
$tanggal_post  = $_POST['tanggal_post'] ?? '';
$status        = $_POST['status'] ?? 'Draft';

if (!$id_parenting) {
    header('Location: index.php');
    exit;
}

// Ambil data lama dulu (untuk tahu nama file foto sebelumnya)
$stmt = mysqli_prepare($conn, "SELECT foto FROM parenting WHERE id_parenting = ?");
mysqli_stmt_bind_param($stmt, "i", $id_parenting);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$dataLama = mysqli_fetch_assoc($result);

if (!$dataLama) {
    echo "<script>
            alert('Data tidak ditemukan');
            window.location='index.php';
          </script>";
    exit;
}

$foto = $dataLama['foto']; // default: pakai foto lama

// Kalau ada file baru diupload, ganti fotonya
if (isset($_FILES['foto']) && $_FILES['foto']['error'] == 0) {

    $folder = "../../uploads/parenting/";

    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }

    $namaFile = time() . "_" . basename($_FILES['foto']['name']);
    $tujuan = $folder . $namaFile;

    if (move_uploaded_file($_FILES['foto']['tmp_name'], $tujuan)) {

        // Hapus foto lama supaya tidak menumpuk file sampah
        if (!empty($dataLama['foto']) && file_exists($folder . $dataLama['foto'])) {
            unlink($folder . $dataLama['foto']);
        }

        $foto = $namaFile;
    }
}

// Update ke database pakai prepared statement
$stmt = mysqli_prepare($conn, "
    UPDATE parenting SET
        judul = ?,
        deskripsi = ?,
        nama_penulis = ?,
        kategori = ?,
        sumber_link = ?,
        tanggal_post = ?,
        foto = ?,
        status = ?
    WHERE id_parenting = ?
");

mysqli_stmt_bind_param(
    $stmt,
    "ssssssssi",
    $judul,
    $deskripsi,
    $nama_penulis,
    $kategori,
    $sumber_link,
    $tanggal_post,
    $foto,
    $status,
    $id_parenting
);

if (mysqli_stmt_execute($stmt)) {

    echo "<script>
            alert('Data Parenting berhasil diperbarui');
            window.location='index.php';
          </script>";

} else {

    echo "<script>
            alert('Gagal memperbarui data');
            window.history.back();
          </script>";

    echo mysqli_stmt_error($stmt);
}
?>