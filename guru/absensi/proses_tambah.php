<?php

include '../../config/database.php';

$id_siswa = $_POST['id_siswa'];
$tanggal = $_POST['tanggal'];
$status = $_POST['status'];
$keterangan = $_POST['keterangan'];

$query = "INSERT INTO absensi
          (id_siswa, tanggal, status_kehadiran, keterangan)
          VALUES (?, ?, ?, ?)";

$stmt = mysqli_prepare($conn, $query);

mysqli_stmt_bind_param(
    $stmt,
    "isss",
    $id_siswa,
    $tanggal,
    $status,
    $keterangan
);

mysqli_stmt_execute($stmt);

mysqli_stmt_close($stmt);

header('Location: index.php');
exit;

?>