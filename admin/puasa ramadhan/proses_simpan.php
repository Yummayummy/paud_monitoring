<?php

include '../../config/auth.php';
include '../../config/database.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validasi CSRF
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_ramadan']) ||
    !hash_equals($_SESSION['csrf_ramadan'], $token)
) {
    die('Permintaan tidak valid. Silakan kembali dan coba lagi.');
}

// Validasi status
if (!isset($_POST['status_aktif'])) {
    die('Status fitur tidak ditemukan.');
}

$statusAktif = $_POST['status_aktif'];

if (!in_array($statusAktif, ['0', '1'], true)) {
    die('Status fitur tidak valid.');
}

// Simpan pengaturan
$stmt = mysqli_prepare($conn, "
    INSERT INTO pengaturan_fitur
        (nama_fitur, status_aktif)
    VALUES
        ('ramadan', ?)
    ON DUPLICATE KEY UPDATE
        status_aktif = VALUES(status_aktif)
");

mysqli_stmt_bind_param($stmt, 'i', $statusAktif);
mysqli_stmt_execute($stmt);

// Notifikasi
$_SESSION['pesan_ramadan'] =
    $statusAktif === '1'
    ? 'Fitur Ramadan berhasil diaktifkan.'
    : 'Fitur Ramadan berhasil dinonaktifkan.';

// Buat token baru
$_SESSION['csrf_ramadan'] = bin2hex(random_bytes(32));

header('Location: index.php');
exit;
