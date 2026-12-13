<?php
include '../../config/auth.php';
include '../../config/database.php';

$id = $_GET['id'] ?? '';

if (!ctype_digit((string) $id)) {
    header("Location: index.php?status=invalid");
    exit;
}

$stmt = mysqli_prepare($conn, "DELETE FROM absensi WHERE id_absensi = ?");
mysqli_stmt_bind_param($stmt, "i", $id);

if (mysqli_stmt_execute($stmt)) {
    header("Location: index.php?status=deleted");
} else {
    header("Location: index.php?status=failed");
}
exit;