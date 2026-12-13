<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

// Validasi CSRF
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    die('Permintaan tidak valid. Silakan kembali dan coba lagi.');
}

// Validasi input
$id = filter_input(INPUT_POST, 'id_absensi', FILTER_VALIDATE_INT);
$status = $_POST['status_kehadiran'] ?? '';
$keterangan = trim($_POST['keterangan'] ?? '');

$statusDiizinkan = ['hadir', 'izin', 'sakit', 'alpha'];

if (!$id || !in_array($status, $statusDiizinkan, true)) {
    die('Data absensi tidak valid.');
}

if (strlen($keterangan) > 255) {
    die('Keterangan maksimal 255 karakter.');
}

// Update data
$stmt = mysqli_prepare($conn, "
    UPDATE absensi
    SET status_kehadiran = ?, keterangan = ?
    WHERE id_absensi = ?
");

mysqli_stmt_bind_param($stmt, "ssi", $status, $keterangan, $id);
mysqli_stmt_execute($stmt);

// Rotasi token
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

header("Location: index.php");
exit;
